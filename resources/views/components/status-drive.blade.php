{{-- Status salinan satu surat di Google Drive, hanya saat sinkronisasi aktif. --}}
@props(['surat'])

@php
    $user = Auth::user();
    $tampil = ($user->isStaff() || $user->isSuperAdmin()) && \App\Support\PengaturanDrive::aktif();
    $catatan = $tampil ? \App\Models\SinkronDrive::untuk($surat) : null;
    // Surat keluar yang belum pernah terbit tidak disalin.
    $tampil = $tampil && ($catatan || $surat instanceof \App\Models\SuratMasuk || $surat->isTerbit());
@endphp

@if ($tampil)
    <section class="bg-white border border-slate-200 rounded-lg p-4 text-sm space-y-2" aria-label="Google Drive">
        <h2 class="font-semibold">Google Drive</h2>
        @if (! $catatan)
            <p class="text-slate-600">Belum disalin.</p>
        @elseif ($catatan->status === \App\Models\SinkronDrive::TERSINKRON)
            <p class="text-slate-700">Tersimpan di <span class="break-words">{{ $catatan->folder }}</span></p>
            <p class="text-xs text-slate-600">Disinkronkan {{ $catatan->disinkron_at?->locale('id')->diffForHumans() }}.</p>
            {{-- Tautan hanya berfungsi bagi yang punya akses ke akun Drive tersebut. --}}
            @if ($user->isSuperAdmin() && $catatan->tautan())
                <a href="{{ $catatan->tautan() }}" target="_blank" rel="noopener" class="text-indigo-800 underline">Buka di Drive</a>
            @endif
        @elseif ($catatan->status === \App\Models\SinkronDrive::GAGAL)
            <p class="text-red-700 break-words">Gagal disalin: {{ $catatan->galat }}</p>
        @else
            <p class="text-slate-600">Menunggu giliran disalin.</p>
        @endif
        @error('drive')<p class="text-red-700">{{ $message }}</p>@enderror
        <form method="post" action="{{ route('drive.ulang', [\App\Models\SinkronDrive::jenisDari($surat), $surat->id]) }}">
            @csrf
            <button class="w-full rounded-md border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Sinkronkan ulang</button>
        </form>
    </section>
@endif
