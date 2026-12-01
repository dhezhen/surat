<?php

namespace App\Services\Drive;

use App\Support\PengaturanDrive;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Pemanggilan Google Drive API v3 seperlunya untuk menyalin berkas surat. */
class GoogleDrive
{
    /** Hanya menjangkau berkas dan folder yang dibuat aplikasi ini, bukan seluruh isi Drive. */
    public const CAKUPAN = 'https://www.googleapis.com/auth/drive.file';

    private const OTORISASI = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN = 'https://oauth2.googleapis.com/token';
    private const CABUT = 'https://oauth2.googleapis.com/revoke';
    private const API = 'https://www.googleapis.com/drive/v3';
    private const UNGGAH = 'https://www.googleapis.com/upload/drive/v3';
    private const FOLDER = 'application/vnd.google-apps.folder';
    private const KOLOM = 'id,name,parents,trashed';

    public function urlOtorisasi(string $redirectUri, string $state): string
    {
        return self::OTORISASI.'?'.http_build_query([
            'client_id' => PengaturanDrive::clientId(),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => self::CAKUPAN,
            // Keduanya diperlukan agar Google selalu mengirim refresh token.
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * Menukar kode dari halaman persetujuan Google dengan token.
     *
     * @return array{token: string, akun: ?string}
     */
    public function tukarKode(string $kode, string $redirectUri): array
    {
        $respons = Http::asForm()->timeout(20)->post(self::TOKEN, [
            'client_id' => PengaturanDrive::clientId(),
            'client_secret' => PengaturanDrive::clientSecret(),
            'code' => $kode,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);

        if ($respons->failed()) {
            throw new DriveException('Google menolak sambungan: '.($respons->json('error_description') ?? $respons->json('error') ?? 'HTTP '.$respons->status()), true);
        }
        if (! str_contains((string) $respons->json('scope'), self::CAKUPAN)) {
            throw new DriveException('Izin Google Drive tidak dicentang. Hubungkan ulang dan izinkan akses Drive.', true);
        }
        if (! $respons->json('refresh_token')) {
            throw new DriveException('Google tidak mengirim token jangka panjang. Cabut akses aplikasi di akun Google, lalu hubungkan ulang.', true);
        }

        // Alamat akun hanya untuk ditampilkan, jadi kegagalannya tidak membatalkan sambungan.
        $akun = Http::withToken($respons->json('access_token'))->timeout(20)
            ->get(self::API.'/about', ['fields' => 'user(emailAddress)']);

        return ['token' => $respons->json('refresh_token'), 'akun' => $akun->successful() ? $akun->json('user.emailAddress') : null];
    }

    public function cabut(string $token): void
    {
        Http::asForm()->timeout(10)->post(self::CABUT, ['token' => $token]);
    }

    /** @return ?array{id: string, name: string, parents?: list<string>, trashed: bool} null bila tidak ditemukan */
    public function info(string $id): ?array
    {
        $respons = $this->klien()->get(self::API.'/files/'.rawurlencode($id), ['fields' => self::KOLOM]);

        return $respons->status() === 404 ? null : $this->periksa($respons)->json();
    }

    /** ID dipesan lebih dulu agar unggahan yang terputus bisa dikenali dan tidak menjadi berkas ganda. */
    public function idBaru(): string
    {
        return $this->periksa($this->klien()->get(self::API.'/files/generateIds', ['count' => 1]))->json('ids.0');
    }

    public function buatFolder(string $nama, ?string $induk): string
    {
        $data = ['name' => $nama, 'mimeType' => self::FOLDER] + ($induk ? ['parents' => [$induk]] : []);

        return $this->periksa($this->klien()->post(self::API.'/files?fields=id', $data))->json('id');
    }

    public function unggah(string $id, string $nama, string $induk, string $isi, string $mime): void
    {
        $this->kirimIsi('post', self::UNGGAH.'/files?uploadType=resumable', ['id' => $id, 'name' => $nama, 'parents' => [$induk]], $isi, $mime);
    }

    /** Mengganti isi berkas yang sudah ada, sekaligus nama dan letaknya. */
    public function ganti(array $berkas, string $nama, string $induk, string $isi, string $mime): void
    {
        $query = http_build_query(['uploadType' => 'resumable'] + $this->pindahan($berkas, $induk));

        $this->kirimIsi('patch', self::UNGGAH.'/files/'.rawurlencode($berkas['id']).'?'.$query, ['name' => $nama], $isi, $mime);
    }

    /** Mengubah nama atau letak tanpa mengunggah ulang isinya. */
    public function pindahkan(array $berkas, string $nama, string $induk): void
    {
        $query = http_build_query(['fields' => 'id'] + $this->pindahan($berkas, $induk));

        $this->periksa($this->klien()->patch(self::API.'/files/'.rawurlencode($berkas['id']).'?'.$query, ['name' => $nama]));
    }

    private function pindahan(array $berkas, string $induk): array
    {
        $sekarang = $berkas['parents'] ?? [];
        if (in_array($induk, $sekarang, true)) {
            return [];
        }

        return array_filter(['addParents' => $induk, 'removeParents' => implode(',', $sekarang)]);
    }

    /** Unggahan "resumable": metadata dulu untuk mendapat alamat, lalu isinya. Batas multipart hanya 5 MB. */
    private function kirimIsi(string $metode, string $url, array $metadata, string $isi, string $mime): void
    {
        $awal = $this->periksa($this->klien()
            ->withHeaders(['X-Upload-Content-Type' => $mime, 'X-Upload-Content-Length' => (string) strlen($isi)])
            ->{$metode}($url, $metadata));

        $alamat = $awal->header('Location');
        if (! $alamat) {
            throw new DriveException('Google Drive tidak memberi alamat unggahan.');
        }

        $this->periksa($this->klien()->withBody($isi, $mime)->put($alamat));
    }

    private function klien(): PendingRequest
    {
        return Http::withToken($this->tokenAkses())->acceptJson()->connectTimeout(10)->timeout(60);
    }

    private function periksa(Response $respons): Response
    {
        if ($respons->successful()) {
            return $respons;
        }
        if ($respons->status() === 401) {
            Cache::forget($this->kunciCache());
        }

        $pesan = $respons->json('error.message') ?? 'HTTP '.$respons->status();
        // 403 juga dipakai Google untuk pembatasan laju, yang boleh dicoba lagi.
        $penuh = $respons->json('error.errors.0.reason') === 'storageQuotaExceeded';

        throw new DriveException($penuh ? 'Penyimpanan Google Drive penuh.' : 'Google Drive: '.$pesan, $penuh);
    }

    private function tokenAkses(): string
    {
        if ($tersimpan = Cache::get($this->kunciCache())) {
            return $tersimpan;
        }

        $respons = Http::asForm()->timeout(20)->post(self::TOKEN, [
            'client_id' => PengaturanDrive::clientId(),
            'client_secret' => PengaturanDrive::clientSecret(),
            'refresh_token' => PengaturanDrive::token(),
            'grant_type' => 'refresh_token',
        ]);

        if (in_array($respons->json('error'), ['invalid_grant', 'invalid_client', 'unauthorized_client'], true)) {
            throw new DriveException('Sambungan Google Drive sudah tidak berlaku. Hubungkan ulang di menu Google Drive.', true);
        }
        if ($respons->failed()) {
            throw new DriveException('Gagal meminta token Google: HTTP '.$respons->status());
        }

        $token = $respons->json('access_token');
        Cache::put($this->kunciCache(), $token, max(60, (int) $respons->json('expires_in', 3600) - 120));

        return $token;
    }

    private function kunciCache(): string
    {
        return 'drive.akses.'.sha1((string) PengaturanDrive::token());
    }
}
