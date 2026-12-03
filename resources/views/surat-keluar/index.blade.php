@php
    $pengguna = Auth::user();
    // Kolom aksi hanya memakan tempat bila ada surat di halaman ini yang boleh dihapus.
    $adaAksi = $surats->contains(fn ($s) => $s->bolehDihapusOleh($pengguna));
@endphp

<x-app-layout>
    <x-slot name="title">Surat Keluar</x-slot>
    <x-slot name="lebar">max-w-[100rem]</x-slot>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-slate-900">Surat Keluar</h1>
        @if (Auth::user()->isStaff())
            <a href="{{ route('surat-keluar.create') }}" class="inline-flex min-h-11 lg:min-h-0 items-center rounded-md bg-indigo-800 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">+ Buat Surat</a>
        @endif
        @if (Auth::user()->isSuperAdmin())
            <a href="{{ route('surat-keluar.terhapus') }}" class="inline-flex min-h-11 lg:min-h-0 items-center rounded-md border border-slate-300 bg-white px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">Surat Terhapus</a>
        @endif
    </x-slot>

    <form method="get" class="saring mb-4 flex flex-wrap gap-2">
        <input name="q" aria-label="Cari surat" value="{{ request('q') }}" placeholder="Cari nomor, perihal, tujuan, nama…" class="w-full sm:w-auto sm:grow sm:basis-48 rounded-md border-slate-300 text-sm">
        <select name="status" aria-label="Status surat" class="min-w-0 grow basis-32 sm:grow-0 sm:basis-auto rounded-md border-slate-300 text-sm">
            <option value="">Semua status</option>
            @foreach (['draft' => 'Draf', 'menunggu_approval' => 'Menunggu Persetujuan', 'revisi' => 'Perlu Revisi', 'terbit' => 'Terbit'] as $v => $l)
                @continue(Auth::user()->isKaprodi() && $v === 'draft')
                <option value="{{ $v }}" @selected(request('status') === $v)>{{ $l }}</option>
            @endforeach
        </select>
        <input name="tahun" type="number" aria-label="Tahun surat" value="{{ request('tahun') }}" placeholder="Tahun" class="w-28 rounded-md border-slate-300 text-sm">
        <button class="grow sm:grow-0 rounded-md bg-indigo-800 px-4 py-2 text-sm text-white hover:bg-indigo-700">Terapkan</button>
        @if (request()->hasAny(['q', 'status', 'tahun']))
            <a href="{{ route('surat-keluar.index') }}" class="self-center text-sm text-slate-600 underline">Reset</a>
        @endif
    </form>

    <div class="daftar relative bg-white border border-slate-200 rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th scope="col" class="px-3 py-2 font-medium">Nomor</th>
                    <th scope="col" class="px-3 py-2 font-medium">Perihal dan jenis</th>
                    <th scope="col" class="px-3 py-2 font-medium">Tujuan</th>
                    <th scope="col" class="px-3 py-2 font-medium">Tanggal</th>
                    <th scope="col" class="px-3 py-2 font-medium">Status</th>
                    @if ($adaAksi)<th scope="col" class="px-3 py-2 font-medium"><span class="sr-only">Aksi</span></th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($surats as $s)
                    <tr class="hover:bg-slate-50">
                        <td class="daftar-nomor px-3 py-2 whitespace-nowrap text-xs">
                            @if ($s->nomor_surat_resmi)<span class="font-mono">{{ $s->nomor_surat_resmi }}</span>@else<span class="text-slate-600">Belum bernomor</span>@endif
                        </td>
                        <td class="daftar-utama min-w-48 p-0">
                            <a href="{{ route('surat-keluar.show', $s) }}" class="group block px-3 py-2">
                                <span class="block font-medium text-indigo-800 group-hover:underline">{{ $s->perihal }}</span>
                                <span class="block text-xs text-slate-600">{{ $s->jenisSurat->nama_surat }}</span>
                            </a>
                        </td>
                        <td class="daftar-pihak min-w-32 px-3 py-2">{{ $s->tujuan_surat }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ \App\Services\SuratRenderer::tanggalSingkat($s->tanggal_surat) }}</td>
                        <td class="daftar-akhir px-3 py-2"><x-status-badge :surat="$s" /></td>
                        @if ($adaAksi)
                            <td class="px-3 py-0 whitespace-nowrap text-right {{ $s->bolehDihapusOleh($pengguna) ? '' : 'daftar-hampa' }}">
                                @if ($s->bolehDihapusOleh($pengguna))
                                    @php $tanya = $s->nomor_surat_resmi ? 'Hapus surat bernomor '.$s->nomor_surat_resmi."?\n\n".'Nomornya tidak dipakai ulang dan QR Code menjadi tidak valid. Surat dapat dipulihkan dari menu Surat Terhapus.' : 'Hapus surat ini?'; @endphp
                                    <form method="post" action="{{ route('surat-keluar.destroy', $s) }}" onsubmit="return confirm(@js($tanya))">
                                        @csrf @method('delete')
                                        <button aria-label="Hapus surat {{ $s->perihal }}" class="inline-flex min-h-11 items-center text-red-700 hover:underline">Hapus</button>
                                    </form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $adaAksi ? 6 : 5 }}" class="daftar-kosong px-4 py-8 text-center text-slate-600">
                        @if (request()->hasAny(['q', 'status', 'tahun']))
                            Tidak ada surat yang cocok dengan filter ini. <a href="{{ route('surat-keluar.index') }}" class="text-indigo-800 underline">Hapus filter</a>.
                        @elseif (Auth::user()->isStaff())
                            Belum ada surat keluar. <a href="{{ route('surat-keluar.create') }}" class="text-indigo-800 underline">Buat surat pertama</a>.
                        @else
                            Belum ada surat yang diajukan oleh Staff Prodi.
                        @endif
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="halaman mt-4">{{ $surats->links() }}</div>
</x-app-layout>
