<?php

namespace App\Services\Drive;

use App\Jobs\SinkronSuratKeDrive;
use App\Models\SinkronDrive;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Services\SuratRenderer;
use App\Support\PengaturanDrive;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Menyamakan salinan di Google Drive dengan keadaan surat di aplikasi (satu arah). Semua peristiwa
 * (catat, ubah, terbit, hapus, tarik, pulihkan) memakai jalur yang sama: keadaan terbaru dibaca,
 * lalu Drive disesuaikan.
 */
class SinkronSurat
{
    private const DIKELUARKAN = 'Dihapus-Ditarik';

    private const MIME = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public function __construct(private GoogleDrive $drive) {}

    /** Dipanggil saat surat berubah. Tidak boleh menggagalkan penyimpanan surat. */
    public static function jadwalkan(SuratMasuk|SuratKeluar $surat): void
    {
        try {
            if (! PengaturanDrive::aktif()) {
                return;
            }
            // Draf yang belum pernah terbit tidak punya apa pun untuk disalin atau dipindahkan.
            if (! self::berlaku($surat) && ! SinkronDrive::untuk($surat)) {
                return;
            }
            self::antrekan(SinkronDrive::jenisDari($surat), (int) $surat->getKey());
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function antrekan(string $jenis, int $suratId): void
    {
        SinkronDrive::updateOrCreate(
            ['jenis' => $jenis, 'surat_id' => $suratId],
            ['status' => SinkronDrive::MENUNGGU, 'galat' => null],
        );
        SinkronSuratKeDrive::dispatch($jenis, $suratId)->afterCommit();
    }

    /**
     * Semua surat yang perlu diperiksa, termasuk yang pernah disalin lalu dihapus atau ditarik.
     *
     * @return Collection<int, array{0: string, 1: int}>
     */
    public static function daftarSemua(): Collection
    {
        return SuratMasuk::orderBy('id')->pluck('id')->map(fn ($id) => [SinkronDrive::MASUK, $id])
            ->concat(SuratKeluar::where('status', SuratKeluar::TERBIT)->orderBy('id')->pluck('id')->map(fn ($id) => [SinkronDrive::KELUAR, $id]))
            ->concat(SinkronDrive::orderBy('id')->get()->map(fn (SinkronDrive $c) => [$c->jenis, (int) $c->surat_id]))
            ->unique(fn (array $s) => $s[0].'-'.$s[1])
            ->values();
    }

    public function proses(string $jenis, int $suratId): void
    {
        Cache::lock("drive-surat-{$jenis}-{$suratId}", 180)->block(10, function () use ($jenis, $suratId) {
            $surat = $jenis === SinkronDrive::MASUK ? SuratMasuk::find($suratId) : SuratKeluar::withTrashed()->find($suratId);
            $catatan = SinkronDrive::firstOrNew(['jenis' => $jenis, 'surat_id' => $suratId]);

            $surat && self::berlaku($surat)
                ? $this->salin($surat, $catatan)
                : $this->keluarkan($surat, $catatan);
        });
    }

    private static function berlaku(SuratMasuk|SuratKeluar $surat): bool
    {
        return $surat instanceof SuratMasuk
            ? $surat->exists
            : $surat->exists && $surat->isTerbit() && ! $surat->trashed();
    }

    private function salin(SuratMasuk|SuratKeluar $surat, SinkronDrive $catatan): void
    {
        $tujuan = $surat instanceof SuratMasuk ? $this->rancanganMasuk($surat) : $this->rancanganKeluar($surat);
        $induk = $this->folder($tujuan['folder']);
        $berkas = $catatan->drive_file_id ? $this->drive->info($catatan->drive_file_id) : null;

        if (! $berkas || $berkas['trashed']) {
            $isi = $tujuan['isi']();
            $id = $this->drive->idBaru();
            $catatan->fill(['drive_file_id' => $id, 'sidik' => null])->save();
            $this->drive->unggah($id, $tujuan['nama'], $induk, $isi, $tujuan['mime']);
        } elseif ($catatan->sidik !== $tujuan['sidik']) {
            $this->drive->ganti($berkas, $tujuan['nama'], $induk, $tujuan['isi'](), $tujuan['mime']);
        } elseif ($berkas['name'] !== $tujuan['nama'] || ! in_array($induk, $berkas['parents'] ?? [], true)) {
            $this->drive->pindahkan($berkas, $tujuan['nama'], $induk);
        }

        $this->selesai($catatan, $tujuan['nama'], $tujuan['folder'], $tujuan['sidik']);
    }

    /** Surat yang dihapus atau ditarik: salinannya dipindahkan, tidak dibuang. */
    private function keluarkan(SuratMasuk|SuratKeluar|null $surat, SinkronDrive $catatan): void
    {
        $berkas = $catatan->drive_file_id ? $this->drive->info($catatan->drive_file_id) : null;
        if (! $berkas || $berkas['trashed']) {
            $catatan->exists && $catatan->delete();

            return;
        }

        $folder = [PengaturanDrive::folderUtama(), self::DIKELUARKAN];
        $induk = $this->folder($folder);
        if (! in_array($induk, $berkas['parents'] ?? [], true)) {
            $this->drive->pindahkan($berkas, $berkas['name'], $induk);
        }

        // Surat yang sudah tidak ada di database tidak akan berubah lagi.
        $surat ? $this->selesai($catatan, $berkas['name'], $folder, $catatan->sidik) : $catatan->delete();
    }

    private function selesai(SinkronDrive $catatan, string $nama, array $folder, ?string $sidik): void
    {
        $catatan->fill([
            'nama' => $nama,
            'folder' => implode('/', $folder),
            'sidik' => $sidik,
            'status' => SinkronDrive::TERSINKRON,
            'galat' => null,
            'disinkron_at' => now(),
        ])->save();
    }

    /** ID folder tujuan; folder yang belum ada atau sudah dibuang pengguna dibuat lagi. */
    private function folder(array $bagian): string
    {
        // Dikunci agar dua proses bersamaan tidak membuat folder kembar.
        return Cache::lock('drive-folder', 120)->block(30, function () use ($bagian) {
            $induk = null;
            $jalur = [];
            foreach ($bagian as $nama) {
                $jalur[] = $nama;
                $kunci = implode('/', $jalur);
                $id = PengaturanDrive::idFolder($kunci);
                $info = $id ? $this->drive->info($id) : null;
                if (! $info || $info['trashed']) {
                    $id = $this->drive->buatFolder($nama, $induk);
                    PengaturanDrive::simpanIdFolder($kunci, $id);
                }
                $induk = $id;
            }

            return $induk;
        });
    }

    /** @return array{folder: list<string>, nama: string, mime: string, sidik: string, isi: \Closure(): string} */
    private function rancanganMasuk(SuratMasuk $surat): array
    {
        $ekstensi = strtolower(pathinfo((string) $surat->file_scan_path, PATHINFO_EXTENSION));

        return [
            'folder' => [PengaturanDrive::folderUtama(), 'Surat Masuk', $surat->tanggal_diterima->format('Y')],
            'nama' => self::namaBerkas([$surat->nomor_agenda, $surat->pengirim, $surat->perihal], $ekstensi),
            'mime' => self::MIME[$ekstensi] ?? 'application/octet-stream',
            // Berkas pengganti selalu disimpan dengan nama acak baru.
            'sidik' => sha1((string) $surat->file_scan_path),
            'isi' => fn () => $this->baca('public', $surat->file_scan_path),
        ];
    }

    private function rancanganKeluar(SuratKeluar $surat): array
    {
        $surat->loadMissing(['jenisSurat', 'penyetuju']);

        return [
            'folder' => [PengaturanDrive::folderUtama(), 'Surat Keluar', (string) ($surat->tahun_terbit ?: $surat->tanggal_surat->format('Y'))],
            'nama' => self::namaBerkas([$surat->nomor_surat_resmi, $surat->perihal], 'pdf'),
            'mime' => self::MIME['pdf'],
            // PDF buatan sistem tidak disimpan dan byte-nya selalu berbeda, jadi yang dibandingkan bahan penyusunnya.
            'sidik' => sha1($surat->isManual() ? (string) $surat->berkas_path : implode('|', [
                $surat->uuid_validasi, $surat->nomor_surat_resmi,
                // Penanda baru agar salinan lama yang memuat QR sekaligus tanda tangan ikut diganti.
                $surat->metode_ttd === SuratKeluar::TTD_DIGITAL ? 'digital-tanpa-qr' : $surat->metode_ttd,
                $surat->tanggal_surat->toDateString(), route('validasi', $surat->uuid_validasi),
            ])),
            'isi' => fn () => $surat->isManual()
                ? $this->baca('local', $surat->berkas_path)
                : SuratRenderer::dokumen($surat)->output(),
        ];
    }

    private function baca(string $disk, ?string $path): string
    {
        $isi = $path ? Storage::disk($disk)->get($path) : null;

        return $isi ?? throw new DriveException('Berkas surat tidak ditemukan di server.', true);
    }

    private static function namaBerkas(array $bagian, string $ekstensi): string
    {
        $nama = implode(' - ', array_filter($bagian));
        $nama = preg_replace(['/[\/\\\\]+/', '/[\x00-\x1F\x7F]+/u', '/\s+/u'], ['-', ' ', ' '], $nama);

        return trim(Str::substr($nama, 0, 180)).'.'.$ekstensi;
    }
}
