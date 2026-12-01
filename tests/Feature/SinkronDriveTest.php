<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\Pengaturan;
use App\Models\SinkronDrive;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Support\PengaturanDrive;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SinkronDriveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;
    private User $kaprodi;

    /** Isi Drive tiruan: id => {name, parents, trashed, isi, folder} */
    private array $drive = [];
    private array $sesiUnggah = [];
    private int $urut = 0;
    private int $jumlahUnggah = 0;
    /** Bila diisi, semua panggilan Drive API gagal dengan pesan ini. */
    private ?string $galatDrive = null;
    private ?string $galatToken = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
        $this->admin = User::where('email', 'ti@uniku.ac.id')->first();
        $this->staff = User::where('role', 'staff_prodi')->first();
        $this->kaprodi = User::where('role', 'kaprodi')->first();
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => $this->jawab($r));
    }

    private function jawab(Request $r)
    {
        $url = parse_url($r->url());
        parse_str($url['query'] ?? '', $query);
        $path = $url['path'] ?? '';

        if ($url['host'] === 'oauth2.googleapis.com') {
            if ($path === '/revoke') {
                return Http::response([]);
            }

            return $this->galatToken
                ? Http::response(['error' => $this->galatToken], 400)
                : Http::response(['access_token' => 'akses', 'refresh_token' => 'segar-baru', 'expires_in' => 3600, 'scope' => 'https://www.googleapis.com/auth/drive.file']);
        }
        if ($this->galatDrive) {
            return Http::response(['error' => ['message' => $this->galatDrive]], 500);
        }
        if ($path === '/drive/v3/about') {
            return Http::response(['user' => ['emailAddress' => 'arsip@example.com']]);
        }
        if ($path === '/drive/v3/files/generateIds') {
            return Http::response(['ids' => ['berkas-'.++$this->urut]]);
        }
        if ($path === '/drive/v3/files' && $r->method() === 'POST') {
            $id = 'folder-'.++$this->urut;
            $this->drive[$id] = ['name' => $r['name'], 'parents' => $r['parents'] ?? ['root'], 'trashed' => false, 'folder' => true];

            return Http::response(['id' => $id]);
        }
        if (str_starts_with($path, '/sesi/')) {
            ['id' => $id, 'meta' => $meta] = $this->sesiUnggah[basename($path)];
            $this->drive[$id] = array_merge($this->drive[$id] ?? ['trashed' => false, 'folder' => false, 'parents' => []], $meta, ['isi' => $r->body()]);
            $this->jumlahUnggah++;

            return Http::response(['id' => $id]);
        }
        if (str_starts_with($path, '/upload/drive/v3/files')) {
            $id = $r->method() === 'POST' ? $r['id'] : basename($path);
            $meta = array_diff_key($r->data(), ['id' => 1]);
            if (isset($query['addParents'])) {
                $meta['parents'] = [$query['addParents']];
            }
            $kunci = (string) ++$this->urut;
            $this->sesiUnggah[$kunci] = ['id' => $id, 'meta' => $meta];

            return Http::response([], 200, ['Location' => 'https://www.googleapis.com/sesi/'.$kunci]);
        }

        $id = basename($path);
        if (! isset($this->drive[$id])) {
            return Http::response(['error' => ['message' => 'File not found']], 404);
        }
        if ($r->method() === 'PATCH') {
            $this->drive[$id] = array_merge($this->drive[$id], $r->data(), isset($query['addParents']) ? ['parents' => [$query['addParents']]] : []);
        }

        return Http::response(['id' => $id] + array_diff_key($this->drive[$id], ['isi' => 1, 'folder' => 1]));
    }

    private function aktifkan(): void
    {
        PengaturanDrive::simpan('klien.apps.googleusercontent.com', 'Arsip Surat', true);
        PengaturanDrive::simpanClientSecret('rahasia-klien');
        PengaturanDrive::hubungkan('segar', 'arsip@example.com');
    }

    /** @return array<string, array> berkas (bukan folder) di Drive tiruan */
    private function berkas(): array
    {
        return array_filter($this->drive, fn ($b) => ! $b['folder']);
    }

    private function jalur(string $id): string
    {
        $induk = $this->drive[$id]['parents'][0] ?? 'root';

        return ($induk === 'root' ? '' : $this->jalur($induk).'/').$this->drive[$id]['name'];
    }

    private function dataMasuk(array $ubah = []): array
    {
        return $ubah + [
            'nomor_surat_asal' => '12/FK/2026', 'tanggal_surat' => '2026-03-01', 'tanggal_diterima' => '2026-03-02',
            'pengirim' => 'Fakultas', 'perihal' => 'Undangan Rapat', 'kategori' => 'Undangan',
            'file_scan' => UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\nisi pertama"),
        ];
    }

    private function catatMasuk(): SuratMasuk
    {
        $this->actingAs($this->staff)->post(route('surat-masuk.store'), $this->dataMasuk())->assertSessionHasNoErrors();

        return SuratMasuk::latest('id')->firstOrFail();
    }

    private function terbit(): SuratKeluar
    {
        $s = SuratKeluar::create([
            'jenis_surat_id' => JenisSurat::where('nama_surat', 'Surat Baru (Isi Saja)')->value('id'),
            'pembuat_id' => $this->staff->id, 'tanggal_surat' => now(), 'tujuan_surat' => 'Dekan',
            'perihal' => 'Permohonan Data', 'data_dinamis' => ['isi_surat' => '<p>x</p>'], 'status' => 'menunggu_approval',
        ]);
        $this->actingAs($this->kaprodi)->post(route('surat-keluar.setujui', $s))->assertSessionHasNoErrors();

        return $s->fresh();
    }

    public function test_tidak_ada_yang_dikirim_selama_belum_diaktifkan(): void
    {
        $surat = $this->catatMasuk();
        $this->terbit();

        Http::assertNothingSent();
        $this->assertSame(0, SinkronDrive::count());
        $this->actingAs($this->staff)->get(route('surat-masuk.show', $surat))->assertOk()->assertDontSee('Sinkronkan ulang');
    }

    public function test_surat_masuk_disalin_diperbarui_dan_dipindahkan_saat_dihapus(): void
    {
        $this->aktifkan();
        $surat = $this->catatMasuk();

        $this->assertCount(1, $this->berkas());
        $id = array_key_first($this->berkas());
        $this->assertSame("Arsip Surat/Surat Masuk/2026/{$surat->nomor_agenda} - Fakultas - Undangan Rapat.pdf", $this->jalur($id));
        $this->assertSame("%PDF-1.4\nisi pertama", $this->drive[$id]['isi']);
        $this->assertSame(SinkronDrive::TERSINKRON, SinkronDrive::untuk($surat)->status);

        // Ganti metadata saja: nama berubah tanpa mengunggah ulang.
        $tanpaBerkas = array_diff_key($this->dataMasuk(['perihal' => 'Rapat/Koordinasi']), ['file_scan' => 1]);
        $this->actingAs($this->staff)->put(route('surat-masuk.update', $surat), $tanpaBerkas)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->jumlahUnggah);
        $this->assertStringEndsWith('Fakultas - Rapat-Koordinasi.pdf', $this->drive[$id]['name']);

        // Ganti berkas dan tahun: berkas yang sama diperbarui dan dipindahkan.
        $this->actingAs($this->staff)->put(route('surat-masuk.update', $surat), $this->dataMasuk([
            'tanggal_surat' => '2025-12-30', 'tanggal_diterima' => '2025-12-31',
            'file_scan' => UploadedFile::fake()->createWithContent('baru.pdf', "%PDF-1.4\nisi kedua"),
        ]))->assertSessionHasNoErrors();
        $this->assertCount(1, $this->berkas());
        $this->assertSame("%PDF-1.4\nisi kedua", $this->drive[$id]['isi']);
        $this->assertStringStartsWith('Arsip Surat/Surat Masuk/2025/', $this->jalur($id));

        $this->actingAs($this->staff)->delete(route('surat-masuk.destroy', $surat));
        $this->assertStringStartsWith('Arsip Surat/Dihapus-Ditarik/', $this->jalur($id));
        $this->assertFalse($this->drive[$id]['trashed']);
        $this->assertSame(0, SinkronDrive::count());
    }

    public function test_surat_keluar_terbit_ditarik_lalu_terbit_lagi_memakai_berkas_yang_sama(): void
    {
        $this->aktifkan();
        $surat = $this->terbit();

        $this->assertCount(1, $this->berkas());
        $id = array_key_first($this->berkas());
        $this->assertStringStartsWith('%PDF', $this->drive[$id]['isi']);
        $this->assertStringStartsWith("Arsip Surat/Surat Keluar/{$surat->tahun_terbit}/", $this->jalur($id));
        $this->assertStringContainsString(str_replace('/', '-', $surat->nomor_surat_resmi).' - Permohonan Data.pdf', $this->drive[$id]['name']);

        // Penyimpanan yang tidak mengubah dokumen tidak mengunggah ulang.
        $this->actingAs($this->admin)->put(route('surat-keluar.pdf-publik', $surat), ['tampil_pdf_publik' => 1]);
        $this->assertSame(1, $this->jumlahUnggah);

        $this->actingAs($this->admin)->put(route('surat-keluar.nomor', $surat), ['nomor_surat_resmi' => '900/KOREKSI']);
        $this->assertSame(2, $this->jumlahUnggah);
        $this->assertStringStartsWith('900-KOREKSI', $this->drive[$id]['name']);

        $this->actingAs($this->admin)->post(route('surat-keluar.tarik', $surat), ['alasan_tarik' => 'Salah isi'])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('Arsip Surat/Dihapus-Ditarik/', $this->jalur($id));

        $this->actingAs($this->staff)->post(route('surat-keluar.ajukan', $surat));
        $this->actingAs($this->kaprodi)->post(route('surat-keluar.setujui', $surat))->assertSessionHasNoErrors();
        $this->assertCount(1, $this->berkas());
        $this->assertSame(3, $this->jumlahUnggah);
        $this->assertStringStartsWith("Arsip Surat/Surat Keluar/{$surat->tahun_terbit}/", $this->jalur($id));
    }

    public function test_draf_tidak_disalin(): void
    {
        $this->aktifkan();
        $draf = SuratKeluar::create([
            'jenis_surat_id' => JenisSurat::value('id'), 'pembuat_id' => $this->staff->id, 'tanggal_surat' => now(),
            'tujuan_surat' => 'Dekan', 'perihal' => 'Draf', 'data_dinamis' => [], 'status' => 'draft',
        ]);
        $draf->delete();

        Http::assertNothingSent();
        $this->assertSame(0, SinkronDrive::count());
    }

    public function test_arsip_manual_dihapus_dan_dipulihkan(): void
    {
        $this->aktifkan();
        $this->actingAs($this->admin)->post(route('arsip.store'), [
            'nomor_surat_resmi' => '087/TI/III/2024', 'tanggal_surat' => '2024-03-12',
            'jenis_surat_id' => JenisSurat::value('id'), 'perihal' => 'Keterangan Aktif', 'tujuan_surat' => 'Mahasiswa',
            'penyetuju_id' => $this->kaprodi->id, 'tampil_pdf_publik' => '0',
            'berkas' => UploadedFile::fake()->createWithContent('pindai.pdf', "%PDF-1.4\nmanual"),
        ])->assertSessionHasNoErrors();
        $surat = SuratKeluar::latest('id')->firstOrFail();

        $id = array_key_first($this->berkas());
        $this->assertSame("%PDF-1.4\nmanual", $this->drive[$id]['isi']);
        $this->assertStringStartsWith('Arsip Surat/Surat Keluar/2024/', $this->jalur($id));

        $this->actingAs($this->admin)->delete(route('arsip.destroy', $surat), ['alasan_hapus' => 'Ganda']);
        $this->assertStringStartsWith('Arsip Surat/Dihapus-Ditarik/', $this->jalur($id));

        $this->actingAs($this->admin)->post(route('arsip.pulihkan', $surat));
        $this->assertStringStartsWith('Arsip Surat/Surat Keluar/2024/', $this->jalur($id));
        $this->assertSame(1, $this->jumlahUnggah);
    }

    public function test_kegagalan_drive_tidak_menggagalkan_pencatatan_dan_bisa_diulang(): void
    {
        $this->aktifkan();
        $this->galatDrive = 'Backend Error';
        $surat = $this->catatMasuk();

        $catatan = SinkronDrive::untuk($surat);
        $this->assertSame(SinkronDrive::GAGAL, $catatan->status);
        $this->assertStringContainsString('Backend Error', $catatan->galat);
        $this->actingAs($this->staff)->get(route('surat-masuk.show', $surat))->assertSee('Backend Error');
        $this->actingAs($this->admin)->get(route('pengaturan.drive'))->assertSee($surat->nomor_agenda);

        $this->galatDrive = null;
        $this->actingAs($this->staff)->post(route('drive.ulang', ['masuk', $surat->id]))->assertSessionHasNoErrors();
        $this->assertSame(SinkronDrive::TERSINKRON, $catatan->fresh()->status);
        $this->assertCount(1, $this->berkas());
    }

    public function test_izin_yang_dicabut_dijelaskan(): void
    {
        $this->aktifkan();
        $this->galatToken = 'invalid_grant';
        $surat = $this->catatMasuk();

        $this->assertStringContainsString('Hubungkan ulang', SinkronDrive::untuk($surat)->galat);
    }

    public function test_berkas_yang_dibuang_di_drive_diunggah_lagi(): void
    {
        $this->aktifkan();
        $surat = $this->catatMasuk();
        foreach ($this->drive as &$b) {
            $b['trashed'] = true;
        }
        unset($b);

        $this->actingAs($this->staff)->post(route('drive.ulang', ['masuk', $surat->id]));

        $hidup = array_filter($this->berkas(), fn ($b) => ! $b['trashed']);
        $this->assertCount(1, $hidup);
        $this->assertStringStartsWith('Arsip Surat/Surat Masuk/2026/', $this->jalur(array_key_first($hidup)));
    }

    public function test_surat_lama_disalin_lewat_perintah_dan_tombol(): void
    {
        $this->catatMasuk();
        $this->terbit();
        $this->aktifkan();

        $this->artisan('surat:sinkron-drive', ['--langsung' => true])->assertSuccessful();
        $this->assertCount(2, $this->berkas());

        $this->actingAs($this->admin)->post(route('pengaturan.drive.sinkron'))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->jumlahUnggah);
        // Folder dipakai ulang, bukan dibuat kembar.
        $nama = array_map(fn ($id) => $this->jalur($id), array_keys(array_filter($this->drive, fn ($b) => $b['folder'])));
        $this->assertSame($nama, array_unique($nama));
    }

    public function test_penghapusan_saat_sinkron_dimatikan_tertangani_saat_sinkron_semua(): void
    {
        $this->aktifkan();
        $surat = $this->catatMasuk();
        Pengaturan::simpan('drive.aktif', '0');
        $this->actingAs($this->staff)->delete(route('surat-masuk.destroy', $surat));
        Pengaturan::simpan('drive.aktif', '1');

        $this->actingAs($this->admin)->post(route('pengaturan.drive.sinkron'));

        $this->assertStringStartsWith('Arsip Surat/Dihapus-Ditarik/', $this->jalur(array_key_first($this->berkas())));
    }

    public function test_surat_masuk_antrean_dikirim_ke_queue(): void
    {
        $this->aktifkan();
        Queue::fake();
        $surat = $this->catatMasuk();

        Queue::assertPushed(\App\Jobs\SinkronSuratKeDrive::class, fn ($job) => $job->suratId === $surat->id && $job->jenis === 'masuk');
        $this->assertSame(SinkronDrive::MENUNGGU, SinkronDrive::untuk($surat)->status);
    }

    public function test_menghubungkan_akun_memeriksa_state_dan_menyimpan_rahasia_terenkripsi(): void
    {
        $this->actingAs($this->admin)->put(route('pengaturan.drive.update'), [
            'client_id' => 'klien.apps.googleusercontent.com', 'client_secret' => 'rahasia-klien', 'folder_utama' => 'Arsip Prodi',
        ])->assertSessionHasNoErrors();

        $respons = $this->post(route('pengaturan.drive.hubungkan'));
        parse_str(parse_url($respons->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('https://www.googleapis.com/auth/drive.file', $query['scope']);
        $this->assertSame('offline', $query['access_type']);

        $this->get(route('pengaturan.drive.callback', ['code' => 'kode', 'state' => 'palsu']))->assertSessionHasErrors('drive');
        $this->assertFalse(PengaturanDrive::terhubung());

        // State hanya berlaku sekali, jadi diminta lagi.
        $respons = $this->post(route('pengaturan.drive.hubungkan'));
        parse_str(parse_url($respons->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get(route('pengaturan.drive.callback', ['code' => 'kode', 'state' => $query['state']]))->assertSessionHasNoErrors();

        $this->assertTrue(PengaturanDrive::aktif());
        $this->assertSame('arsip@example.com', PengaturanDrive::akun());
        $this->assertSame('segar-baru', PengaturanDrive::token());
        $this->assertNotSame('segar-baru', Pengaturan::ambil('drive.refresh_token'));
        $this->assertNotSame('rahasia-klien', Pengaturan::ambil('drive.client_secret'));
        $this->get(route('pengaturan.drive'))->assertOk()->assertSee('arsip@example.com')
            ->assertDontSee('rahasia-klien')->assertDontSee('segar-baru');

        $this->delete(route('pengaturan.drive.putuskan'));
        $this->assertFalse(PengaturanDrive::terhubung());
        $this->assertNull(PengaturanDrive::token());
        $this->assertNull(PengaturanDrive::akun());
    }

    public function test_hak_akses(): void
    {
        $this->aktifkan();
        $surat = $this->catatMasuk();

        foreach ([$this->staff, $this->kaprodi] as $user) {
            $this->actingAs($user)->get(route('pengaturan.drive'))->assertForbidden();
            $this->actingAs($user)->post(route('pengaturan.drive.sinkron'))->assertForbidden();
        }
        $this->actingAs($this->kaprodi)->post(route('drive.ulang', ['masuk', $surat->id]))->assertForbidden();
        $this->actingAs($this->kaprodi)->get(route('surat-masuk.show', $surat))->assertDontSee('Sinkronkan ulang');
        $this->actingAs($this->staff)->get(route('surat-masuk.show', $surat))->assertSee('Sinkronkan ulang')->assertDontSee('Buka di Drive');
        $this->actingAs($this->admin)->get(route('surat-masuk.show', $surat))->assertSee('Buka di Drive');
        $keluar = $this->terbit();
        $this->actingAs($this->admin)->get(route('surat-keluar.show', $keluar))->assertOk()->assertSee('Sinkronkan ulang');
    }
}
