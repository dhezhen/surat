<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Keadaan salinan satu surat di Google Drive. */
class SinkronDrive extends Model
{
    public const MASUK = 'masuk';
    public const KELUAR = 'keluar';

    public const MENUNGGU = 'menunggu';
    public const TERSINKRON = 'tersinkron';
    public const GAGAL = 'gagal';

    protected $fillable = [
        'jenis', 'surat_id', 'drive_file_id', 'nama', 'folder', 'sidik', 'status', 'galat', 'disinkron_at',
    ];

    protected function casts(): array
    {
        return ['disinkron_at' => 'datetime'];
    }

    public static function jenisDari(SuratMasuk|SuratKeluar $surat): string
    {
        return $surat instanceof SuratMasuk ? self::MASUK : self::KELUAR;
    }

    public static function untuk(SuratMasuk|SuratKeluar $surat): ?self
    {
        return static::where('jenis', self::jenisDari($surat))->where('surat_id', $surat->getKey())->first();
    }

    public static function catatGagal(string $jenis, int $suratId, string $galat): void
    {
        static::updateOrCreate(
            ['jenis' => $jenis, 'surat_id' => $suratId],
            ['status' => self::GAGAL, 'galat' => Str::limit($galat, 500)],
        );
    }

    public function tautan(): ?string
    {
        return $this->drive_file_id ? 'https://drive.google.com/file/d/'.rawurlencode($this->drive_file_id).'/view' : null;
    }

    public function suratMasuk()
    {
        return $this->belongsTo(SuratMasuk::class, 'surat_id');
    }

    public function suratKeluar()
    {
        return $this->belongsTo(SuratKeluar::class, 'surat_id')->withTrashed();
    }

    /** Nomor untuk ditampilkan; surat masuk yang sudah dihapus hanya tersisa namanya di Drive. */
    public function label(): string
    {
        $nomor = $this->jenis === self::MASUK ? $this->suratMasuk?->nomor_agenda : $this->suratKeluar?->nomor_surat_resmi;

        return $nomor ?? $this->nama ?? 'Surat '.$this->jenis.' #'.$this->surat_id;
    }
}
