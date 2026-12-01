<?php

namespace App\Services;

use App\Models\Pengaturan;
use App\Models\SuratKeluar;
use App\Models\User;
use App\Support\Identitas;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PenomoranService
{
    private const ROMAWI = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /**
     * Nomor yang akan dipakai jika surat disetujui sekarang. Hanya perkiraan untuk ditampilkan saat
     * surat disusun: tidak dikunci, dan berubah bila surat lain terbit lebih dulu.
     */
    public static function perkiraan(): string
    {
        $sekarang = now();

        return self::nomorBebas(max(self::urutTerpakai($sekarang->year) + 1, self::nomorAwal($sekarang->year)), $sekarang)[1];
    }

    /**
     * Mulai dari $urut, mencari nomor yang teksnya belum dipakai surat lain. Nomor bisa sudah terpakai
     * karena diketik manual lewat koreksi nomor atau arsip, termasuk pada surat yang kemudian dihapus.
     *
     * @return array{0: int, 1: string} nomor urut dan teks nomor surat
     */
    private static function nomorBebas(int $urut, \Illuminate\Support\Carbon $waktu): array
    {
        // Dibatasi agar format tanpa {urut} tidak membuat perulangan tanpa akhir.
        for ($batas = $urut + 1000; $urut < $batas; $urut++) {
            $nomor = self::susun($urut, $waktu);
            if (! SuratKeluar::withTrashed()->where('nomor_surat_resmi', $nomor)->exists()) {
                return [$urut, $nomor];
            }
        }

        throw new \DomainException('Tidak ada nomor surat yang tersedia. Periksa format nomor di Pengaturan Surat.');
    }

    /** Nomor urut tertinggi pada tahun itu. Surat terhapus tetap dihitung agar nomornya tidak dipakai ulang. */
    public static function urutTerpakai(int $tahun): int
    {
        return (int) SuratKeluar::withTrashed()->where('tahun_terbit', $tahun)->max('nomor_urut');
    }

    /** Batas bawah nomor urut, mis. untuk melanjutkan buku agenda manual. Hanya berlaku pada tahun diaturnya. */
    public static function nomorAwal(int $tahun): int
    {
        [$untuk, $awal] = array_pad(explode(':', (string) Pengaturan::ambil('nomor.awal')), 2, 0);

        return (int) $untuk === $tahun ? max(1, (int) $awal) : 1;
    }

    public static function aturNomorAwal(int $tahun, ?int $awal): void
    {
        Pengaturan::simpan('nomor.awal', $awal === null ? null : "{$tahun}:{$awal}");
    }

    private static function susun(int $urut, \Illuminate\Support\Carbon $waktu): string
    {
        $identitas = Identitas::semua();

        return strtr($identitas['format_nomor'], [
            '{urut}' => str_pad((string) $urut, (int) $identitas['nomor_pad'], '0', STR_PAD_LEFT),
            '{fakultas}' => $identitas['kode_fakultas'],
            '{prodi}' => $identitas['kode_prodi'],
            '{bulan}' => self::ROMAWI[(int) $waktu->month],
            '{tahun}' => $waktu->year,
        ]);
    }

    /**
     * Menerbitkan surat: memberi nomor urut berikutnya pada tahun berjalan dan mengunci dokumen.
     * Surat yang pernah ditarik untuk revisi terbit kembali dengan nomor dan tanggal semula.
     * Persetujuan diantrekan dengan kunci cache karena lockForUpdate saja berakhir deadlock di MySQL
     * saat beberapa surat disetujui bersamaan.
     */
    public function terbitkan(SuratKeluar $surat, User $penyetuju, ?string $metodeTtd = null, ?bool $tampilPdfPublik = null): SuratKeluar
    {
        return Cache::lock('nomor-surat-keluar', 10)->block(10, fn () => DB::transaction(function () use ($surat, $penyetuju, $metodeTtd, $tampilPdfPublik) {
            $surat = SuratKeluar::with('jenisSurat')->lockForUpdate()->findOrFail($surat->id);

            if ($surat->status !== SuratKeluar::MENUNGGU) {
                throw new \DomainException('Surat tidak berstatus menunggu persetujuan.');
            }

            $metode = $metodeTtd ?? $surat->metodeTtd($penyetuju);
            if ($metode === SuratKeluar::TTD_DIGITAL && ! $penyetuju->punyaTandaTangan()) {
                throw new \DomainException('TTD digital memerlukan gambar tanda tangan. Unggah di menu Profil, atau pilih metode tanda tangan lain.');
            }

            if (! $surat->ditarik()) {
                $sekarang = now();
                $tahun = (int) $sekarang->year;

                $terakhir = SuratKeluar::withTrashed()->where('tahun_terbit', $tahun)
                    ->lockForUpdate()
                    ->max('nomor_urut');
                [$urut, $nomor] = self::nomorBebas(max(((int) $terakhir) + 1, self::nomorAwal($tahun)), $sekarang);

                $surat->forceFill([
                    'nomor_urut' => $urut,
                    'nomor_surat_resmi' => $nomor,
                    'tahun_terbit' => $tahun,
                    'tanggal_surat' => $sekarang->toDateString(),
                ]);
            }

            $surat->forceFill([
                'penyetuju_id' => $penyetuju->id,
                'status' => SuratKeluar::TERBIT,
                'metode_ttd' => $metode,
                'tampil_pdf_publik' => $tampilPdfPublik ?? $surat->tampilPdfPublik(),
                'catatan_revisi' => null,
            ])->save();

            return $surat;
        }));
    }

    /**
     * Menarik surat terbit kembali ke status revisi. Nomornya tetap melekat, sedangkan kode validasi
     * diganti agar QR pada cetakan lama tidak mengesahkan isi hasil revisi. Arsip isi yang lama tetap
     * tersimpan di bawah kode sebelumnya.
     */
    public function tarik(SuratKeluar $surat, User $oleh, string $alasan): SuratKeluar
    {
        return DB::transaction(function () use ($surat, $oleh, $alasan) {
            $surat = SuratKeluar::lockForUpdate()->findOrFail($surat->id);

            if (! $surat->isTerbit() || $surat->isManual()) {
                throw new \DomainException('Hanya surat terbit dari sistem yang dapat ditarik untuk revisi.');
            }

            $surat->forceFill([
                'status' => SuratKeluar::REVISI,
                'catatan_revisi' => "Surat terbit ditarik oleh {$oleh->name}: {$alasan}",
                'uuid_validasi' => (string) Str::uuid(),
                'penyetuju_id' => null,
                'disetujui_at' => null,
            ])->save();

            return $surat;
        });
    }
}
