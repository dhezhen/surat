<?php

namespace App\Http\Controllers;

use App\Support\Identitas;
use Illuminate\Support\Str;

/**
 * Beranda, kebijakan privasi, dan ketentuan layanan. Harus bisa dibuka tanpa login karena
 * alamatnya didaftarkan pada layar persetujuan OAuth Google.
 */
class HalamanPublikController extends Controller
{
    /** Ubah bersamaan dengan isi kebijakan atau ketentuan. */
    private const BERLAKU = '2 Desember 2026';

    public function beranda()
    {
        return auth()->check() ? redirect()->route('dashboard') : $this->halaman('beranda');
    }

    public function privasi()
    {
        return $this->halaman('privacy');
    }

    public function ketentuan()
    {
        return $this->halaman('tor');
    }

    private function halaman(string $nama)
    {
        $identitas = Identitas::semua();

        return view('publik.'.$nama, [
            'identitas' => $identitas,
            'aplikasi' => $identitas['nama_aplikasi'],
            // Nama lembaga di pengaturan ditulis kapital untuk kop surat.
            'pengelola' => $identitas['nama_unit'].', '.Str::title(Str::lower($identitas['nama_fakultas'])).', '.Str::title(Str::lower($identitas['nama_universitas'])),
            'berlaku' => self::BERLAKU,
        ]);
    }
}
