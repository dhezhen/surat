<?php

use App\Models\SinkronDrive;
use App\Models\SuratKeluar;
use App\Services\ArsipSurat;
use App\Services\Drive\SinkronSurat;
use App\Support\PengaturanDrive;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('surat:arsipkan', function () {
    $surats = SuratKeluar::withTrashed()->with(['jenisSurat', 'penyetuju'])->where('status', SuratKeluar::TERBIT)->get();
    $surats->each(fn ($surat) => ArsipSurat::ambil($surat));
    $this->info($surats->count().' surat terbit sudah memiliki arsip.');
})->purpose('Membekukan isi surat terbit yang belum punya arsip');

Artisan::command('surat:sinkron-drive {--langsung : Kerjakan sekarang tanpa antrean}', function () {
    if (! PengaturanDrive::aktif()) {
        $this->error('Google Drive belum terhubung atau sinkronisasi dimatikan.');

        return 1;
    }

    $daftar = SinkronSurat::daftarSemua();
    if (! $this->option('langsung')) {
        $daftar->each(fn (array $s) => SinkronSurat::antrekan(...$s));
        $this->info($daftar->count().' surat dimasukkan ke antrean. Pastikan "php artisan queue:work" berjalan.');

        return 0;
    }

    $sinkron = app(SinkronSurat::class);
    $gagal = 0;
    $this->withProgressBar($daftar, function (array $s) use ($sinkron, &$gagal) {
        try {
            $sinkron->proses(...$s);
        } catch (Throwable $e) {
            SinkronDrive::catatGagal($s[0], $s[1], $e->getMessage());
            $gagal++;
        }
    });
    $this->newLine();
    $this->info(($daftar->count() - $gagal).' surat tersinkron, '.$gagal.' gagal.');

    return $gagal ? 1 : 0;
})->purpose('Menyalin semua surat ke Google Drive');
