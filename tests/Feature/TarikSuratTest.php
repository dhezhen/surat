<?php

namespace Tests\Feature;

use App\Models\JenisSurat;
use App\Models\SuratKeluar;
use App\Models\User;
use App\Services\PenomoranService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TarikSuratTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;
    private User $kaprodi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->admin = User::where('email', 'ti@uniku.ac.id')->first();
        $this->staff = User::where('role', 'staff_prodi')->first();
        $this->kaprodi = User::where('role', 'kaprodi')->first();
    }

    private function jenisId(): int
    {
        return JenisSurat::where('nama_surat', 'Surat Baru (Isi Saja)')->first()->id;
    }

    private function surat(string $status = 'menunggu_approval'): SuratKeluar
    {
        return SuratKeluar::create([
            'jenis_surat_id' => $this->jenisId(), 'pembuat_id' => $this->staff->id, 'tanggal_surat' => now(),
            'tujuan_surat' => 'Dekan', 'perihal' => 'Uji tarik', 'data_dinamis' => ['isi_surat' => '<p>Isi lama</p>'],
            'status' => $status,
        ]);
    }

    private function setujui(SuratKeluar $s): SuratKeluar
    {
        $this->actingAs($this->kaprodi)->post(route('surat-keluar.setujui', $s))->assertSessionHasNoErrors()->assertRedirect();

        return $s->fresh();
    }

    private function tarik(SuratKeluar $s): SuratKeluar
    {
        $this->actingAs($this->admin)->post(route('surat-keluar.tarik', $s), ['alasan_tarik' => 'Salah nama'])
            ->assertSessionHasNoErrors()->assertRedirect(route('surat-keluar.show', $s));

        return $s->fresh();
    }

    private function isian(array $ubah = []): array
    {
        return $ubah + [
            'jenis_surat_id' => $this->jenisId(), 'tanggal_surat' => now()->toDateString(), 'tujuan_surat' => 'Dekan',
            'perihal' => 'Uji tarik', 'dinamis' => ['isi_surat' => '<p>Isi baru</p>'], 'aksi' => 'ajukan',
        ];
    }

    public function test_nomor_yang_diketik_manual_dilewati_saat_penerbitan(): void
    {
        $a = $this->setujui($this->surat());
        $bentrok = PenomoranService::perkiraan();
        $this->actingAs($this->staff)->put(route('surat-keluar.nomor', $a), ['nomor_surat_resmi' => $bentrok])->assertSessionHasNoErrors();

        $this->assertNotSame($bentrok, PenomoranService::perkiraan());
        $b = $this->setujui($this->surat());

        $this->assertTrue($b->isTerbit());
        $this->assertSame($a->nomor_urut + 2, $b->nomor_urut);
        $this->assertNotSame($bentrok, $b->nomor_surat_resmi);
    }

    public function test_nomor_milik_surat_terhapus_juga_dilewati(): void
    {
        $a = $this->setujui($this->surat());
        $bentrok = PenomoranService::perkiraan();
        $this->actingAs($this->staff)->put(route('surat-keluar.nomor', $a), ['nomor_surat_resmi' => $bentrok]);
        $a->delete();

        $this->assertNotSame($bentrok, $this->setujui($this->surat())->nomor_surat_resmi);
    }

    public function test_surat_ditarik_diedit_lalu_terbit_kembali_dengan_nomor_dan_tanggal_semula(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 10));
        $s = $this->setujui($this->surat());
        $lama = $s->only(['nomor_urut', 'nomor_surat_resmi', 'tahun_terbit', 'uuid_validasi']);

        $this->travelTo(now()->setDate(2027, 1, 5));
        $s = $this->tarik($s);
        $this->assertSame('revisi', $s->status);
        $this->assertSame($lama['nomor_surat_resmi'], $s->nomor_surat_resmi);
        $this->assertStringContainsString('Salah nama', $s->catatan_revisi);
        $this->assertNull($s->penyetuju_id);
        $this->assertNull($s->disetujui_at);

        // Kode lama tidak berlaku, dan kode baru belum sah sebelum disetujui ulang.
        $this->get(route('validasi', $lama['uuid_validasi']))->assertNotFound();
        $this->get(route('validasi', $s->uuid_validasi))->assertNotFound();
        $this->actingAs($this->staff)->get(route('surat-keluar.pdf', $s))->assertForbidden();

        $this->actingAs($this->staff)->get(route('surat-keluar.show', $s))->assertOk()->assertSee('dalam revisi')->assertSee('Salah nama');
        $this->actingAs($this->staff)->get(route('surat-keluar.edit', $s))->assertOk()->assertSee('tidak dapat diubah');
        $this->actingAs($this->staff)->put(route('surat-keluar.update', $s), $this->isian(['tanggal_surat' => '2027-01-05']))
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-03-10', $s->fresh()->tanggal_surat->toDateString());

        $s = $this->setujui($s->fresh());
        $this->assertTrue($s->isTerbit());
        $this->assertSame($lama['nomor_urut'], $s->nomor_urut);
        $this->assertSame($lama['nomor_surat_resmi'], $s->nomor_surat_resmi);
        $this->assertSame($lama['tahun_terbit'], $s->tahun_terbit);
        $this->assertSame('2026-03-10', $s->tanggal_surat->toDateString());
        $this->assertNotSame($lama['uuid_validasi'], $s->uuid_validasi);

        $this->actingAs($this->staff)->get(route('surat-keluar.show', $s))->assertSee('Isi baru')->assertDontSee('Isi lama')->assertDontSee('dalam revisi');
        $this->get(route('validasi', $s->uuid_validasi))->assertOk()->assertSee('DOKUMEN SAH');
        $this->get(route('validasi', $lama['uuid_validasi']))->assertNotFound();
        // Isi versi lama tetap tersimpan sebagai riwayat.
        Storage::disk('local')->assertExists('arsip-surat/'.$lama['uuid_validasi'].'.json');
    }

    public function test_nomor_surat_ditarik_tidak_diberikan_ke_surat_lain(): void
    {
        $a = $this->tarik($this->setujui($this->surat()));
        $b = $this->setujui($this->surat());

        $this->assertSame($a->nomor_urut + 1, $b->nomor_urut);
        $this->assertNotSame($a->nomor_surat_resmi, $b->nomor_surat_resmi);
    }

    public function test_hanya_super_admin_yang_menarik_dan_alasan_wajib(): void
    {
        $s = $this->setujui($this->surat());

        foreach ([$this->staff, $this->kaprodi] as $user) {
            $this->actingAs($user)->post(route('surat-keluar.tarik', $s), ['alasan_tarik' => 'x'])->assertForbidden();
            $this->actingAs($user)->get(route('surat-keluar.show', $s))->assertDontSee('Tarik untuk revisi');
        }
        $this->actingAs($this->admin)->get(route('surat-keluar.show', $s))->assertSee('Tarik untuk revisi');
        $this->actingAs($this->admin)->post(route('surat-keluar.tarik', $s), ['alasan_tarik' => ''])->assertSessionHasErrors('alasan_tarik');
        $this->assertTrue($s->fresh()->isTerbit());

        $draf = $this->surat('draft');
        $this->actingAs($this->admin)->post(route('surat-keluar.tarik', $draf), ['alasan_tarik' => 'x'])->assertForbidden();
    }

    public function test_staff_tidak_boleh_menghapus_surat_yang_ditarik(): void
    {
        $s = $this->tarik($this->setujui($this->surat()));

        $this->actingAs($this->staff)->get(route('surat-keluar.show', $s))->assertDontSee('Hapus surat');
        $this->actingAs($this->staff)->get(route('surat-keluar.index'))->assertDontSee('action="'.route('surat-keluar.destroy', $s).'"', false);
        $this->actingAs($this->staff)->delete(route('surat-keluar.destroy', $s))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('surat-keluar.destroy', $s))->assertRedirect();
        $this->assertSoftDeleted($s);
    }

    public function test_pembuat_dan_penyetuju_diberi_tahu(): void
    {
        $this->tarik($this->setujui($this->surat()));

        foreach ([$this->staff, $this->kaprodi] as $user) {
            $this->assertTrue($user->notifications()->get()->contains(fn ($n) => $n->data['peristiwa'] === 'ditarik'));
            $this->actingAs($user)->get(route('notifikasi.index'))->assertSee('Surat terbit ditarik untuk revisi');
        }
    }
}
