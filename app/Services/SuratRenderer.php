<?php

namespace App\Services;

use App\Models\JenisSurat;
use App\Models\SuratKeluar;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SuratRenderer
{
    /** Data yang dipakai bersama oleh tampilan kertas (layar) dan PDF. */
    public static function kertas(SuratKeluar $surat): array
    {
        if (! $surat->isTerbit()) {
            return self::bagian($surat) + ['penandatangan' => self::penandatangan($surat), 'ttd' => null, 'qr' => null, 'kop' => null];
        }

        $arsip = ArsipSurat::ambil($surat);
        $penandatangan = $arsip['penandatangan'] ? new User($arsip['penandatangan']) : null;

        // QR dan gambar tanda tangan tidak pernah tampil bersamaan. Surat lama bermetode digital yang arsipnya
        // tidak memuat gambar tetap memakai QR. QR tidak ikut dibekukan: alamatnya mengikuti domain yang dipakai.
        $qr = null;
        if ($surat->metodeTtd($penandatangan) !== SuratKeluar::TTD_BASAH && empty($arsip['ttd'])) {
            $svg = QrCode::format('svg')->size(90)->margin(0)->generate(route('validasi', $surat->uuid_validasi));
            $qr = 'data:image/svg+xml;base64,'.base64_encode($svg);
        }

        return ['penandatangan' => $penandatangan, 'qr' => $qr] + $arsip;
    }

    /** PDF surat terbit. Salinan untuk halaman publik diberi watermark agar tidak dipakai sebagai surat asli. */
    public static function pdf(SuratKeluar $surat, bool $unduh, bool $salinan = false): SymfonyResponse
    {
        if ($surat->isManual()) {
            return self::berkasManual($surat, $unduh);
        }

        $isi = self::dokumen($surat, $salinan);
        $nama = ($salinan ? 'Salinan-' : 'Surat-').str_replace(['/', '\\'], '-', $surat->nomor_surat_resmi).'.pdf';

        return new Response($isi, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($unduh ? 'attachment' : 'inline', $nama, str_replace('%', '', Str::ascii($nama))),
            'Content-Length' => strlen($isi),
        ]);
    }

    /** Isi berkas PDF surat yang disusun sistem (bukan arsip manual). */
    public static function dokumen(SuratKeluar $surat, bool $salinan = false): string
    {
        $surat->loadMissing(['jenisSurat', 'penyetuju']);
        $kertas = self::kertas($surat);
        if ($salinan && $kertas['ttd']) {
            $kertas['ttd'] = self::capSalinan($kertas['ttd']);
        }
        $data = ['surat' => $surat, 'pdf' => true, 'salinan' => $salinan] + $kertas;

        if ($kertas['lampiran'] === '' || empty($kertas['lampiran_landscape'])) {
            return Pdf::loadView('pdf.surat', $data)->setPaper('a4')->output();
        }

        // DomPDF hanya mengenal satu ukuran kertas per dokumen, jadi lampiran landscape dirender terpisah lalu digabung.
        return self::gabung([
            Pdf::loadView('pdf.surat', ['lampiran' => ''] + $data)->setPaper('a4')->output(),
            Pdf::loadView('pdf.surat', ['hanyaLampiran' => true] + $data)->setPaper('a4', 'landscape')->output(),
        ], 'Surat '.$surat->nomor_surat_resmi);
    }

    /** @param list<string> $berkas isi PDF yang digabung berurutan, tiap halaman mempertahankan ukuran dan orientasinya. */
    private static function gabung(array $berkas, string $judul): string
    {
        $gabungan = new Fpdi;
        $gabungan->SetTitle($judul, true);
        $gabungan->SetCreator('Sistem Surat');
        $gabungan->SetAutoPageBreak(false);

        foreach ($berkas as $isi) {
            $jumlah = $gabungan->setSourceFile(StreamReader::createByString($isi));
            for ($i = 1; $i <= $jumlah; $i++) {
                $halaman = $gabungan->importPage($i);
                $ukuran = $gabungan->getTemplateSize($halaman);
                $gabungan->AddPage($ukuran['orientation'], [$ukuran['width'], $ukuran['height']]);
                $gabungan->useTemplate($halaman);
            }
        }

        return $gabungan->Output('S');
    }

    /** Berkas arsip manual adalah hasil pindai surat asli, jadi diberikan apa adanya tanpa cap salinan. */
    private static function berkasManual(SuratKeluar $surat, bool $unduh): SymfonyResponse
    {
        $disk = Storage::disk('local');
        abort_unless($surat->berkas_path && $disk->exists($surat->berkas_path), 404, 'Berkas arsip tidak ditemukan.');
        $nama = 'Surat-'.str_replace(['/', '\\'], '-', $surat->nomor_surat_resmi).'.pdf';

        return $unduh
            ? $disk->download($surat->berkas_path, $nama)
            : $disk->response($surat->berkas_path, $nama, ['Content-Type' => 'application/pdf']);
    }

    /**
     * Watermark halaman tidak cukup karena gambar tanda tangan bisa diekstrak utuh dari berkas PDF,
     * jadi capnya digambar langsung pada piksel. Gambar yang tidak terbaca tidak disertakan.
     */
    public static function capSalinan(string $dataUri): ?string
    {
        $gambar = @imagecreatefromstring((string) base64_decode(substr($dataUri, strpos($dataUri, ',') + 1)));
        if (! $gambar) {
            return null;
        }

        $teks = 'SALINAN VERIFIKASI';
        $cap = imagecreatetruecolor(imagefontwidth(5) * strlen($teks), imagefontheight(5));
        imagealphablending($cap, false);
        imagefill($cap, 0, 0, imagecolorallocatealpha($cap, 255, 255, 255, 127));
        imagestring($cap, 5, 0, 0, $teks, imagecolorallocatealpha($cap, 185, 28, 28, 20));

        imagealphablending($gambar, true);
        imagesavealpha($gambar, true);
        [$lebar, $tinggi] = [imagesx($gambar), imagesy($gambar)];
        foreach ([0.15, 0.6] as $posisi) {
            imagecopyresampled($gambar, $cap, 0, (int) ($tinggi * $posisi), 0, 0, $lebar, max(1, (int) ($tinggi * 0.25)), imagesx($cap), imagesy($cap));
        }

        ob_start();
        imagepng($gambar);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    /** Nomor untuk surat yang belum terbit, diberi tanda agar tidak dikira nomor resmi. */
    public static function nomorPerkiraan(): string
    {
        return '<span title="Nomor final ditetapkan saat disetujui Ketua Prodi">'
            .e(PenomoranService::perkiraan())
            .' <em style="color:#92400e">(perkiraan)</em></span>';
    }

    public static function tanggal(null|string|\DateTimeInterface $tgl): string
    {
        return $tgl ? Carbon::parse($tgl)->locale('id')->translatedFormat('j F Y') : '';
    }

    /** Untuk daftar yang padat, mis. "3 Des 2026". */
    public static function tanggalSingkat(null|string|\DateTimeInterface $tgl): string
    {
        return $tgl ? Carbon::parse($tgl)->locale('id')->translatedFormat('j M Y') : '';
    }

    /** Peta placeholder => nilai (sudah di-escape HTML) untuk sebuah surat. */
    public static function variabel(SuratKeluar $surat): array
    {
        $vars = [
            'nomor_surat' => $surat->nomor_surat_resmi
                ? e($surat->nomor_surat_resmi).($surat->ditarik() ? ' <em style="color:#92400e">(dalam revisi)</em>' : '')
                : self::nomorPerkiraan(),
            'tanggal_surat' => e(self::tanggal($surat->tanggal_surat)),
            'tujuan_surat' => self::tujuan($surat->tujuan_surat),
            'perihal' => e($surat->perihal),
        ];

        foreach (($surat->jenisSurat->form_schema ?? []) as $field) {
            $name = $field['name'] ?? null;
            if (! $name) {
                continue;
            }
            $val = $surat->data_dinamis[$name] ?? '';
            $type = $field['type'] ?? 'text';
            if ($type === 'date') {
                // {nama}_lengkap menyertakan nama hari, mis. "Kamis, 30 Juli 2026".
                $vars[$name.'_lengkap'] = $val ? e(Carbon::parse($val)->locale('id')->translatedFormat('l, j F Y')) : '';
                $val = self::tanggal($val ?: null);
            }
            $vars[$name] = match ($type) {
                'textarea' => nl2br(e($val)),
                'list' => self::daftar((string) $val),
                'richtext' => HtmlSanitizer::bersihkan((string) $val),
                'tabel' => self::tabel(is_array($val) ? $val : []),
                default => e($val),
            };
        }

        return $vars;
    }

    public static function isi(SuratKeluar $surat): string
    {
        return self::bagian($surat)['isi'];
    }

    public static function lampiran(SuratKeluar $surat): string
    {
        return self::bagian($surat)['lampiran'];
    }

    /**
     * Template dibagi dua pada penanda {{halaman_baru}}: bagian pertama menjadi isi surat, bagian sesudahnya
     * menjadi halaman lampiran yang dicetak setelah tanda tangan. Penanda {{halaman_baru_landscape}} mencetak
     * lampiran pada A4 landscape, untuk tabel yang lebar. Lampiran kosong dibuang.
     *
     * @return array{isi: string, lampiran: string, lampiran_landscape: bool}
     */
    public static function bagian(SuratKeluar $surat): array
    {
        $vars = self::variabel($surat);
        $template = $surat->jenisSurat->template_html;
        [$depan, $belakang, $landscape] = [$template, '', false];
        if (preg_match('/\{\{\s*halaman_baru(_landscape)?\s*\}\}/', $template, $m, PREG_OFFSET_CAPTURE)) {
            $depan = substr($template, 0, $m[0][1]);
            $belakang = substr($template, $m[0][1] + strlen($m[0][0]));
            $landscape = ($m[1][1] ?? -1) !== -1;
        }

        $isi = self::isiTemplate($depan, $vars);
        $lampiran = self::isiTemplate($belakang, $vars);
        if (trim(strip_tags($lampiran)) === '' && ! str_contains($lampiran, '<table')) {
            $lampiran = '';
        }

        return ['isi' => $isi, 'lampiran' => $lampiran, 'lampiran_landscape' => $lampiran !== '' && $landscape];
    }

    private static function isiTemplate(string $template, array $vars): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', fn ($m) => $vars[$m[1]] ?? '', $template);
    }

    /** Tujuan surat: baris pertama tebal (jabatan/instansi), baris berikutnya biasa, seperti surat dinas prodi. */
    private static function tujuan(?string $teks): string
    {
        $baris = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $teks)), fn ($b) => $b !== ''));
        if (! $baris) {
            return '';
        }

        return '<strong>'.e($baris[0]).'</strong>'
            .implode('', array_map(fn ($b) => '<br>'.e($b), array_slice($baris, 1)));
    }

    /** @param array{kolom?: array, baris?: array} $nilai */
    public static function tabel(array $nilai): string
    {
        $kolom = array_values($nilai['kolom'] ?? []);
        $baris = array_values($nilai['baris'] ?? []);
        if (! $kolom || ! $baris) {
            return '';
        }

        $sel = 'border:1px solid #000; padding:3px 6px; vertical-align:top;';
        $html = '<table style="width:100%; border-collapse:collapse; margin-bottom:8px"><thead><tr>'
            .'<th style="'.$sel.' width:1.2cm; text-align:center; background:#e5e7eb">No</th>';
        foreach ($kolom as $k) {
            $html .= '<th style="'.$sel.' text-align:left; background:#e5e7eb">'.e($k).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($baris as $i => $b) {
            $html .= '<tr><td style="'.$sel.' text-align:center">'.($i + 1).'</td>';
            foreach ($kolom as $j => $_) {
                $html .= '<td style="'.$sel.'">'.e($b[$j] ?? '').'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
    }

    /** Satu baris isian menjadi satu butir daftar bernomor. */
    private static function daftar(string $teks): string
    {
        $baris = array_filter(array_map('trim', preg_split('/\R/', $teks)), fn ($b) => $b !== '');
        if (! $baris) {
            return '';
        }

        return '<ol style="margin:0 0 8px 0; padding-left:1.2cm">'
            .implode('', array_map(fn ($b) => '<li>'.e($b).'</li>', $baris)).'</ol>';
    }

    public static function penandatangan(?SuratKeluar $surat = null): ?User
    {
        return $surat?->penyetuju ?? User::where('role', User::ROLE_KAPRODI)->aktif()->first();
    }
}
