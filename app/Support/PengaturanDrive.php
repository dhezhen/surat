<?php

namespace App\Support;

use App\Models\Pengaturan;

/** Pengaturan sinkronisasi Google Drive. Client secret dan token disimpan terenkripsi. */
class PengaturanDrive
{
    public const FOLDER_BAWAAN = 'Arsip Surat';

    public static function clientId(): ?string
    {
        return Pengaturan::ambil('drive.client_id');
    }

    public static function clientSecret(): ?string
    {
        return Pengaturan::ambilRahasia('drive.client_secret');
    }

    public static function token(): ?string
    {
        return Pengaturan::ambilRahasia('drive.refresh_token');
    }

    public static function akun(): ?string
    {
        return Pengaturan::ambil('drive.akun');
    }

    public static function folderUtama(): string
    {
        return Pengaturan::ambil('drive.folder_utama', self::FOLDER_BAWAAN);
    }

    public static function siapDihubungkan(): bool
    {
        return self::clientId() !== null && self::clientSecret() !== null;
    }

    public static function terhubung(): bool
    {
        return self::siapDihubungkan() && self::token() !== null;
    }

    /** Dipilih Super Admin; belum tentu sedang terhubung. */
    public static function dinyalakan(): bool
    {
        return Pengaturan::ambil('drive.aktif') === '1';
    }

    public static function aktif(): bool
    {
        return self::dinyalakan() && self::terhubung();
    }

    public static function simpan(?string $clientId, string $folderUtama, bool $aktif): void
    {
        // Token hanya berlaku untuk client yang menerbitkannya.
        if ($clientId !== self::clientId()) {
            self::putuskan();
        }
        Pengaturan::simpan('drive.client_id', $clientId);
        Pengaturan::simpan('drive.folder_utama', $folderUtama);
        Pengaturan::simpan('drive.aktif', $aktif ? '1' : '0');
    }

    public static function simpanClientSecret(?string $secret): void
    {
        Pengaturan::simpanRahasia('drive.client_secret', $secret);
    }

    public static function hubungkan(string $token, ?string $akun): void
    {
        // ID folder milik akun lama tidak bisa dipakai di akun lain.
        if ($akun !== self::akun()) {
            self::lupakanFolder();
        }
        Pengaturan::simpanRahasia('drive.refresh_token', $token);
        Pengaturan::simpan('drive.akun', $akun);
        Pengaturan::simpan('drive.aktif', '1');
    }

    public static function putuskan(): void
    {
        Pengaturan::simpan('drive.refresh_token', null);
        Pengaturan::simpan('drive.aktif', '0');
    }

    public static function idFolder(string $jalur): ?string
    {
        return Pengaturan::ambil('drive.folder.'.md5($jalur));
    }

    public static function simpanIdFolder(string $jalur, string $id): void
    {
        Pengaturan::simpan('drive.folder.'.md5($jalur), $id);
    }

    public static function lupakanFolder(): void
    {
        Pengaturan::where('kunci', 'like', 'drive.folder.%')->delete();
    }
}
