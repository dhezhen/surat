<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HalamanPublikTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_membuka_beranda_privasi_dan_ketentuan(): void
    {
        $this->get('/')->assertOk()->assertSee('Tentang SIP-TI')->assertSee('drive.file')
            ->assertSee(url('/privacy'))->assertSee(url('/tor'))->assertSee(route('login'));
        $this->get('/privacy')->assertOk()->assertSee('Kebijakan Privasi')
            ->assertSee('Limited Use requirements')->assertSee('https://www.googleapis.com/auth/drive.file');
        $this->get('/tor')->assertOk()->assertSee('Ketentuan Layanan');
        $this->get(route('login'))->assertSee(url('/privacy'))->assertSee(url('/tor'));
    }

    public function test_pengguna_yang_sudah_masuk_diarahkan_ke_dasbor(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->actingAs(User::first())->get('/')->assertRedirect(route('dashboard'));
        $this->get('/privacy')->assertOk();
    }

    public function test_email_kontak_diatur_super_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->get('/privacy')->assertDontSee('mailto:');

        $isian = ['nama_aplikasi' => 'SIP-TI', 'nama_unit' => 'Teknik Informatika', 'kategori_surat_masuk' => 'Undangan'];
        $admin = User::where('role', User::ROLE_SUPER_ADMIN)->first();
        $this->actingAs($admin)->put(route('pengaturan.aplikasi.update'), $isian + ['kontak_email' => 'bukan-email'])
            ->assertSessionHasErrors('kontak_email');
        $this->put(route('pengaturan.aplikasi.update'), $isian + ['kontak_email' => 'kontak@example.com'])
            ->assertSessionHasNoErrors();

        auth()->logout();
        foreach (['/', '/privacy', '/tor'] as $alamat) {
            $this->get($alamat)->assertSee('mailto:kontak@example.com');
        }
    }
}
