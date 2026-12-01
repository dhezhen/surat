<?php

namespace App\Jobs;

use App\Models\SinkronDrive;
use App\Services\Drive\DriveException;
use App\Services\Drive\SinkronSurat;
use App\Support\PengaturanDrive;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Hanya membawa identitas surat; keadaannya dibaca saat dijalankan, jadi satu antrean per surat sudah cukup. */
class SinkronSuratKeDrive implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** Harus lebih kecil dari retry_after antrean (90 detik). */
    public int $timeout = 80;

    public int $uniqueFor = 600;

    public function __construct(public string $jenis, public int $suratId) {}

    public function uniqueId(): string
    {
        return $this->jenis.'-'.$this->suratId;
    }

    public function handle(SinkronSurat $sinkron): void
    {
        if (! PengaturanDrive::aktif()) {
            return;
        }

        try {
            $sinkron->proses($this->jenis, $this->suratId);
        } catch (Throwable $e) {
            // Tidak dilempar ulang: pada antrean "sync" galatnya akan menggagalkan penyimpanan surat.
            SinkronDrive::catatGagal($this->jenis, $this->suratId, $e->getMessage());
            Log::warning('Sinkron Google Drive gagal', ['jenis' => $this->jenis, 'surat_id' => $this->suratId, 'galat' => $e->getMessage()]);

            $permanen = $e instanceof DriveException && $e->permanen;
            if (! $permanen && $this->attempts() < $this->tries) {
                $this->release([60, 300, 900][$this->attempts() - 1] ?? 900);
            }
        }
    }

    /** Dipanggil bila proses dihentikan paksa, mis. melewati batas waktu. */
    public function failed(?Throwable $e): void
    {
        SinkronDrive::catatGagal($this->jenis, $this->suratId, $e?->getMessage() ?? 'Proses sinkron terhenti.');
    }
}
