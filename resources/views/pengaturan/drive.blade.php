<x-app-layout>
    <x-slot name="title">Google Drive</x-slot>
    <x-slot name="header">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Google Drive</h1>
            <p class="text-sm text-slate-600">Menyalin berkas surat masuk dan surat keluar terbit ke Google Drive, satu arah.</p>
        </div>
    </x-slot>

    @php
        $kelas = 'mt-1 block w-full rounded-md border-slate-300 text-sm';
        $tombol = 'rounded-md bg-indigo-800 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700';
        $tombolPutih = 'rounded-md border border-slate-300 bg-white px-4 py-2 text-sm hover:bg-slate-50';
    @endphp

    <div class="max-w-3xl space-y-6">
        @error('drive')<div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

        <section class="bg-white border border-slate-200 rounded-lg p-5 space-y-3" aria-labelledby="judul-sambungan">
            <h2 id="judul-sambungan" class="font-semibold text-slate-900">Sambungan</h2>
            @if ($terhubung)
                <p class="text-sm text-slate-700">Terhubung{{ $akun ? ' ke '.$akun : '' }}. Sinkronisasi otomatis {{ $aktif ? 'aktif' : 'dimatikan' }}.</p>
            @else
                <p class="text-sm text-slate-700">Belum terhubung. {{ $siap ? 'Klik tombol di bawah, lalu izinkan akses di halaman Google.' : 'Isi Client ID dan Client secret terlebih dahulu.' }}</p>
            @endif
            <div class="flex flex-wrap gap-2">
                @if ($siap)
                    <form method="post" action="{{ route('pengaturan.drive.hubungkan') }}">
                        @csrf
                        <button class="{{ $terhubung ? $tombolPutih : $tombol }}">{{ $terhubung ? 'Hubungkan ulang' : 'Hubungkan Google Drive' }}</button>
                    </form>
                @endif
                @if ($terhubung)
                    <form method="post" action="{{ route('pengaturan.drive.putuskan') }}" onsubmit="return confirm('Putuskan Google Drive? Berkas di Drive tidak dihapus, tetapi surat tidak lagi disalin.')">
                        @csrf @method('delete')
                        <button class="rounded-md border border-red-300 px-4 py-2 text-sm text-red-700 hover:bg-red-50">Putuskan sambungan</button>
                    </form>
                @endif
            </div>
        </section>

        <section class="bg-white border border-slate-200 rounded-lg p-5 space-y-4" aria-labelledby="judul-isian">
            <h2 id="judul-isian" class="font-semibold text-slate-900">Pengaturan</h2>
            <form method="post" action="{{ route('pengaturan.drive.update') }}" autocomplete="off" class="grid gap-4">
                @csrf @method('put')
                <div>
                    <label for="client_id" class="block text-sm font-medium text-slate-700">Client ID</label>
                    <input id="client_id" name="client_id" value="{{ old('client_id', $clientId) }}" maxlength="255" spellcheck="false" placeholder="xxxx.apps.googleusercontent.com" class="{{ $kelas }}">
                    @error('client_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="client_secret" class="block text-sm font-medium text-slate-700">Client secret</label>
                    <input id="client_secret" name="client_secret" type="password" maxlength="255" autocomplete="new-password" aria-describedby="bantuan-secret"
                           placeholder="{{ $secretTersimpan ? '•••••••• (tersimpan)' : '' }}" class="{{ $kelas }}">
                    <p id="bantuan-secret" class="mt-1 text-xs text-slate-600">{{ $secretTersimpan ? 'Kosongkan bila tidak diganti. ' : '' }}Disimpan terenkripsi. Mengganti Client ID memutus sambungan.</p>
                    @error('client_secret')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="folder_utama" class="block text-sm font-medium text-slate-700">Nama folder utama di Drive</label>
                    <input id="folder_utama" name="folder_utama" value="{{ old('folder_utama', $folderUtama) }}" required maxlength="100" aria-describedby="bantuan-folder" class="{{ $kelas }}">
                    <p id="bantuan-folder" class="mt-1 text-xs text-slate-600">Dibuat otomatis di Drive. Setelah namanya diganti, klik Sinkronkan semua surat untuk memindahkan berkas; folder lama tetap ada dalam keadaan kosong.</p>
                    @error('folder_utama')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <label class="inline-flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" name="aktif" value="1" @checked(old('aktif', $dinyalakan)) class="rounded border-slate-300 text-indigo-800">
                    Salin surat ke Drive secara otomatis
                </label>
                <button class="{{ $tombol }} justify-self-start">Simpan pengaturan</button>
            </form>
        </section>

        <section class="bg-white border border-slate-200 rounded-lg p-5 space-y-4" aria-labelledby="judul-status">
            <h2 id="judul-status" class="font-semibold text-slate-900">Status sinkron</h2>
            <dl class="flex gap-3 text-sm">
                @foreach (['tersinkron' => 'Tersinkron', 'menunggu' => 'Menunggu', 'gagal' => 'Gagal'] as $kode => $nama)
                    <div class="flex-1 rounded-md border border-slate-200 p-3">
                        <dt class="text-slate-600">{{ $nama }}</dt>
                        <dd class="text-xl font-semibold text-slate-900">{{ $jumlah[$kode] ?? 0 }}</dd>
                    </div>
                @endforeach
            </dl>

            @if ($antreanMacet)
                <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    Ada surat yang menunggu lebih dari 5 menit. Pastikan <code class="font-mono">php artisan queue:work</code> berjalan di server.
                </div>
            @endif

            @if ($gagal->isNotEmpty())
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">Kegagalan terbaru</h3>
                    <ul class="mt-2 divide-y divide-slate-100 rounded-md border border-slate-200 text-sm">
                        @foreach ($gagal as $catatan)
                            <li class="flex flex-wrap items-start justify-between gap-2 px-3 py-2">
                                <div class="min-w-0">
                                    <div class="font-medium text-slate-900 break-words">{{ $catatan->label() }}</div>
                                    <div class="text-red-700 break-words">{{ $catatan->galat }}</div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($aktif)
                <form method="post" action="{{ route('pengaturan.drive.sinkron') }}" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <button class="{{ $tombolPutih }}">Sinkronkan semua surat</button>
                    <span class="text-sm text-slate-600">Untuk surat lama dan mengulang yang gagal. Berkas yang sudah sesuai tidak diunggah ulang.</span>
                </form>
            @endif
        </section>

        <section class="bg-white border border-slate-200 rounded-lg p-5 space-y-3 text-sm text-slate-700" aria-labelledby="judul-panduan">
            <h2 id="judul-panduan" class="font-semibold text-slate-900">Cara menyiapkan</h2>
            <ol class="space-y-2 ps-5" style="list-style: decimal">
                <li>Buka <a href="https://console.cloud.google.com/" target="_blank" rel="noopener" class="text-indigo-800 underline">Google Cloud Console</a>, buat proyek, lalu aktifkan <strong>Google Drive API</strong>.</li>
                <li>Di <strong>Google Auth Platform</strong> (layar persetujuan OAuth), pilih pengguna <em>External</em>, lalu ubah status publikasi menjadi <strong>In production</strong>. Pada status <em>Testing</em>, sambungan putus setiap 7 hari.</li>
                <li>Buat <strong>OAuth Client</strong> berjenis <em>Web application</em>, dan tambahkan alamat berikut pada <em>Authorized redirect URIs</em>:
                    <code class="mt-1 block break-all rounded bg-slate-100 px-2 py-1 font-mono text-xs">{{ $redirectUri }}</code>
                </li>
                <li>Salin Client ID dan Client secret ke form di atas, simpan, lalu klik <strong>Hubungkan Google Drive</strong>.</li>
                <li>Jalankan <code class="font-mono">php artisan queue:work</code> di server agar surat benar-benar diunggah.</li>
            </ol>
            @if ($alamatDitolak)
                <p class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-red-800">Google akan menolak alamat di atas karena bukan HTTPS maupun localhost. Buka aplikasi lewat http://localhost atau domain HTTPS sebelum menghubungkan.</p>
            @endif
            @if ($appUrlLokal)
                <p class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3">APP_URL di berkas .env bernilai <code class="font-mono">{{ $appUrl }}</code>. QR Code pada PDF surat keluar yang disalin ke Drive akan mengarah ke alamat itu. Ganti dengan alamat aplikasi yang sebenarnya sebelum menyalin surat.</p>
            @endif
            <p>Aplikasi hanya dapat melihat berkas dan folder yang dibuatnya sendiri. Berkas yang disalin adalah surat asli, jadi batasi siapa yang boleh membuka folder tersebut.</p>
        </section>
    </div>
</x-app-layout>
