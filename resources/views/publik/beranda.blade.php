<x-guest-layout>
    <x-slot name="lebar">sm:max-w-3xl</x-slot>

    <div class="space-y-6 text-sm text-slate-700">
        <section class="space-y-2">
            <h1 class="font-serif text-2xl font-bold text-slate-900">Tentang {{ $aplikasi }}</h1>
            <p>{{ $aplikasi }} adalah aplikasi persuratan dan arsip yang dikelola {{ $pengelola }}. Aplikasi ini dipakai staf dan pimpinan program studi untuk:</p>
            <ul class="space-y-1 ps-5" style="list-style: disc">
                <li>menyusun surat keluar, mengajukannya untuk disetujui, dan memberi nomor surat otomatis;</li>
                <li>mengarsipkan hasil pindai surat masuk beserta nomor agendanya;</li>
                <li>mencari arsip dan menyusun laporan persuratan;</li>
                <li>memeriksa keaslian surat terbit lewat QR Code.</li>
            </ul>
            <p>Akun dibuat oleh administrator. Tidak ada pendaftaran untuk umum.</p>
        </section>

        <section class="space-y-2" aria-labelledby="judul-drive">
            <h2 id="judul-drive" class="font-semibold text-slate-900">Penggunaan Google Drive</h2>
            <p>Administrator dapat menghubungkan satu akun Google agar salinan berkas surat tersimpan otomatis di Google Drive akun tersebut. Untuk itu aplikasi meminta izin <code class="font-mono">drive.file</code>, yang hanya mencakup berkas dan folder buatan aplikasi ini. Aplikasi tidak dapat melihat berkas lain di Drive Anda.</p>
            <p>Izin dipakai untuk membuat folder arsip, mengunggah berkas surat, serta memperbarui nama dan letaknya. Alamat email akun dibaca untuk menunjukkan akun mana yang terhubung. Rinciannya ada di <a href="{{ route('privasi') }}" class="text-indigo-800 underline">Kebijakan Privasi</a>.</p>
            <p lang="en" class="text-slate-600">{{ $aplikasi }} is a letter management and archiving application. With the administrator's permission, it saves copies of letter files to the Google Drive of the connected account, using the drive.file scope only.</p>
        </section>

        <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-5">
            <a href="{{ route('login') }}" class="rounded-md bg-indigo-800 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Masuk ke aplikasi</a>
            <a href="{{ route('privasi') }}" class="text-indigo-800 underline">Kebijakan Privasi</a>
            <a href="{{ route('ketentuan') }}" class="text-indigo-800 underline">Ketentuan Layanan</a>
        </div>

        <section class="space-y-2" aria-labelledby="judul-kontak">
            <h2 id="judul-kontak" class="font-semibold text-slate-900">Kontak</h2>
            @include('publik._kontak')
        </section>
    </div>
</x-guest-layout>
