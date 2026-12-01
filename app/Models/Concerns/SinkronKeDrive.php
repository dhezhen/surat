<?php

namespace App\Models\Concerns;

use App\Services\Drive\SinkronSurat;

/**
 * Dipasang pada model agar semua jalur yang menyimpan, menghapus, atau memulihkan surat ikut
 * memperbarui salinannya di Google Drive.
 */
trait SinkronKeDrive
{
    protected static function bootSinkronKeDrive(): void
    {
        static::saved(fn (self $surat) => SinkronSurat::jadwalkan($surat));
        static::deleted(fn (self $surat) => SinkronSurat::jadwalkan($surat));
    }
}
