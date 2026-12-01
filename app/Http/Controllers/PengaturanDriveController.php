<?php

namespace App\Http\Controllers;

use App\Models\SinkronDrive;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Services\Drive\DriveException;
use App\Services\Drive\GoogleDrive;
use App\Services\Drive\SinkronSurat;
use App\Support\PengaturanDrive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PengaturanDriveController extends Controller
{
    private const SESI_STATE = 'drive.state';

    public function edit(Request $request)
    {
        $jumlah = SinkronDrive::selectRaw('status, count(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');

        return view('pengaturan.drive', [
            'clientId' => PengaturanDrive::clientId(),
            // Client secret tidak pernah dikirim ke browser; cukup penanda sudah tersimpan.
            'secretTersimpan' => PengaturanDrive::clientSecret() !== null,
            'folderUtama' => PengaturanDrive::folderUtama(),
            'dinyalakan' => PengaturanDrive::dinyalakan(),
            'siap' => PengaturanDrive::siapDihubungkan(),
            'terhubung' => PengaturanDrive::terhubung(),
            'aktif' => PengaturanDrive::aktif(),
            'akun' => PengaturanDrive::akun(),
            'redirectUri' => route('pengaturan.drive.callback'),
            // Google hanya menerima HTTPS, kecuali untuk localhost.
            'alamatDitolak' => ! $request->isSecure() && ! in_array($request->getHost(), ['localhost', '127.0.0.1'], true),
            'appUrl' => config('app.url'),
            'appUrlLokal' => in_array(parse_url((string) config('app.url'), PHP_URL_HOST), ['localhost', '127.0.0.1'], true),
            'jumlah' => $jumlah,
            'antreanMacet' => SinkronDrive::where('status', SinkronDrive::MENUNGGU)->where('updated_at', '<', now()->subMinutes(5))->exists(),
            'gagal' => SinkronDrive::with(['suratMasuk', 'suratKeluar'])->where('status', SinkronDrive::GAGAL)->latest('updated_at')->limit(10)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-_]+$/'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'folder_utama' => ['required', 'string', 'max:100', 'regex:/^[^\/\\\\\x00-\x1F]+$/u'],
        ], [
            'client_id.regex' => 'Client ID berisi karakter yang tidak lazim. Salin ulang dari Google Cloud Console.',
            'folder_utama.regex' => 'Nama folder tidak boleh memuat garis miring.',
        ], ['client_id' => 'Client ID', 'client_secret' => 'Client secret', 'folder_utama' => 'nama folder']);

        PengaturanDrive::simpan(
            trim((string) ($data['client_id'] ?? '')) ?: null,
            trim($data['folder_utama']),
            $request->boolean('aktif'),
        );
        if (trim((string) ($data['client_secret'] ?? '')) !== '') {
            PengaturanDrive::simpanClientSecret(trim($data['client_secret']));
        }
        Log::info('Pengaturan Google Drive diubah', ['oleh' => $request->user()->id]);

        return back()->with('status', 'Pengaturan Google Drive disimpan.');
    }

    public function hubungkan(Request $request, GoogleDrive $drive): RedirectResponse
    {
        if (! PengaturanDrive::siapDihubungkan()) {
            return back()->withErrors(['drive' => 'Simpan Client ID dan Client secret terlebih dahulu.']);
        }

        $state = Str::random(40);
        $request->session()->put(self::SESI_STATE, $state);

        return redirect()->away($drive->urlOtorisasi(route('pengaturan.drive.callback'), $state));
    }

    /** Alamat kembali dari halaman persetujuan Google. */
    public function callback(Request $request, GoogleDrive $drive): RedirectResponse
    {
        $halaman = redirect()->route('pengaturan.drive');
        $state = (string) $request->session()->pull(self::SESI_STATE);

        if ($state === '' || ! hash_equals($state, (string) $request->query('state'))) {
            return $halaman->withErrors(['drive' => 'Sesi penyambungan tidak cocok atau kedaluwarsa. Klik Hubungkan sekali lagi.']);
        }
        if ($request->query('error') || ! $request->query('code')) {
            return $halaman->withErrors(['drive' => 'Penyambungan dibatalkan di halaman Google.']);
        }

        try {
            $hasil = $drive->tukarKode((string) $request->query('code'), route('pengaturan.drive.callback'));
        } catch (DriveException $e) {
            return $halaman->withErrors(['drive' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return $halaman->withErrors(['drive' => 'Server tidak dapat menghubungi Google. Periksa koneksi internet server.']);
        }

        PengaturanDrive::hubungkan($hasil['token'], $hasil['akun']);
        Log::info('Google Drive dihubungkan', ['oleh' => $request->user()->id]);

        return $halaman->with('status', 'Google Drive terhubung. Surat baru disalin otomatis; surat lama disalin lewat tombol Sinkronkan semua surat.');
    }

    public function putuskan(Request $request, GoogleDrive $drive): RedirectResponse
    {
        if ($token = PengaturanDrive::token()) {
            try {
                $drive->cabut($token);
            } catch (Throwable $e) {
                // Token tetap dihapus dari aplikasi walau Google tidak bisa dihubungi.
                report($e);
            }
        }
        PengaturanDrive::putuskan();
        Log::info('Google Drive diputuskan', ['oleh' => $request->user()->id]);

        return back()->with('status', 'Sambungan Google Drive diputus. Berkas yang sudah ada di Drive tidak dihapus.');
    }

    public function sinkronSemua(Request $request): RedirectResponse
    {
        if (! PengaturanDrive::aktif()) {
            return back()->withErrors(['drive' => 'Hubungkan dan aktifkan Google Drive terlebih dahulu.']);
        }

        $daftar = SinkronSurat::daftarSemua();
        $daftar->each(fn (array $s) => SinkronSurat::antrekan(...$s));
        Log::info('Sinkron semua surat diminta', ['oleh' => $request->user()->id, 'jumlah' => $daftar->count()]);

        return back()->with('status', $daftar->count().' surat dimasukkan ke antrean sinkron.');
    }

    /** Sinkron ulang satu surat dari halaman detailnya. */
    public function ulang(string $jenis, int $id): RedirectResponse
    {
        $surat = $jenis === SinkronDrive::MASUK ? SuratMasuk::findOrFail($id) : SuratKeluar::withTrashed()->findOrFail($id);

        if (! PengaturanDrive::aktif()) {
            return back()->withErrors(['drive' => 'Sinkronisasi Google Drive sedang tidak aktif.']);
        }
        SinkronSurat::jadwalkan($surat);

        return back()->with('status', 'Surat dimasukkan ke antrean sinkron Google Drive.');
    }
}
