<x-app-layout>
    <x-slot name="title">Surat Masuk</x-slot>
    <x-slot name="lebar">max-w-[100rem]</x-slot>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-slate-900">Arsip Surat Masuk</h1>
        @if (Auth::user()->isStaff())
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('surat-masuk.pindai') }}" class="inline-flex min-h-[44px] items-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-800 hover:bg-slate-50">Pindai banyak surat</a>
                <a href="{{ route('surat-masuk.create') }}" class="inline-flex min-h-[44px] items-center rounded-md bg-indigo-800 px-4 text-sm font-medium text-white hover:bg-indigo-700">+ Arsipkan Surat</a>
            </div>
        @endif
    </x-slot>

    <form method="get" class="saring mb-4 flex flex-wrap gap-2">
        <input name="q" aria-label="Cari surat masuk" value="{{ request('q') }}" placeholder="Cari agenda, nomor asal, pengirim, perihal…" class="w-full sm:w-auto sm:grow sm:basis-48 rounded-md border-slate-300 text-sm">
        <select name="kategori" aria-label="Kategori surat" class="min-w-0 grow basis-32 sm:grow-0 sm:basis-auto rounded-md border-slate-300 text-sm">
            <option value="">Semua kategori</option>
            @foreach (\App\Models\SuratMasuk::kategoriUntukSaring() as $k)
                <option @selected(request('kategori') === $k)>{{ $k }}</option>
            @endforeach
        </select>
        <input name="tahun" type="number" aria-label="Tahun diterima" value="{{ request('tahun') }}" placeholder="Tahun" class="w-28 rounded-md border-slate-300 text-sm">
        <button class="grow sm:grow-0 rounded-md bg-indigo-800 px-4 py-2 text-sm text-white hover:bg-indigo-700">Terapkan</button>
        @if (request()->hasAny(['q', 'kategori', 'tahun']))
            <a href="{{ route('surat-masuk.index') }}" class="self-center text-sm text-slate-600 underline">Reset</a>
        @endif
        <a href="{{ route('ekspor.surat-masuk', request()->only('tahun')) }}" class="ms-auto self-center text-sm text-indigo-800 underline">Ekspor CSV</a>
    </form>

    <div class="daftar relative bg-white border border-slate-200 rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th scope="col" class="px-3 py-2 font-medium">No. Agenda</th>
                    <th scope="col" class="px-3 py-2 font-medium">Perihal dan kategori</th>
                    <th scope="col" class="px-3 py-2 font-medium">Pengirim</th>
                    <th scope="col" class="px-3 py-2 font-medium">No. Surat Asal</th>
                    <th scope="col" class="px-3 py-2 font-medium">Diterima</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($surats as $s)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono text-xs whitespace-nowrap">{{ $s->nomor_agenda }}</td>
                        <td class="daftar-utama min-w-48 p-0">
                            <a href="{{ route('surat-masuk.show', $s) }}" class="group block px-3 py-2">
                                <span class="block font-medium text-indigo-800 group-hover:underline">{{ $s->perihal }}</span>
                                <span class="block text-xs text-slate-600">{{ $s->kategori }}</span>
                            </a>
                        </td>
                        <td class="daftar-pihak min-w-32 px-3 py-2">{{ $s->pengirim }}</td>
                        <td class="daftar-tambahan px-3 py-2" data-label="No. asal:">{{ $s->nomor_surat_asal }}</td>
                        <td class="daftar-akhir px-3 py-2 whitespace-nowrap">{{ \App\Services\SuratRenderer::tanggalSingkat($s->tanggal_diterima) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="daftar-kosong px-4 py-8 text-center text-slate-600">
                        @if (request()->hasAny(['q', 'kategori', 'tahun']))
                            Tidak ada arsip yang cocok dengan filter ini. <a href="{{ route('surat-masuk.index') }}" class="text-indigo-800 underline">Hapus filter</a>.
                        @elseif (Auth::user()->isStaff())
                            Belum ada arsip. <a href="{{ route('surat-masuk.create') }}" class="text-indigo-800 underline">Arsipkan surat masuk pertama</a>.
                        @else
                            Belum ada surat masuk yang diarsipkan.
                        @endif
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="halaman mt-4">{{ $surats->links() }}</div>
</x-app-layout>
