<x-guest-layout>
    <x-slot name="title">Ketentuan Layanan</x-slot>
    <x-slot name="lebar">sm:max-w-3xl</x-slot>

    @php $judul = 'font-semibold text-slate-900'; @endphp

    <article class="space-y-6 text-sm text-slate-700">
        <header class="space-y-2">
            <h1 class="font-serif text-2xl font-bold text-slate-900">Ketentuan Layanan</h1>
            <p class="text-slate-600">Berlaku sejak {{ $berlaku }}</p>
            <p>Ketentuan ini mengatur pemakaian aplikasi {{ $aplikasi }} yang dikelola {{ $pengelola }}. Dengan memakai aplikasi, Anda menyetujui ketentuan ini.</p>
        </header>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">1. Layanan</h2>
            <p>Aplikasi menyediakan penyusunan, persetujuan, penomoran, pengarsipan, pencarian, dan pemeriksaan keaslian surat.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">2. Akun</h2>
            <p>Akun diberikan oleh administrator kepada pengguna yang berwenang. Jaga kerahasiaan kata sandi, jangan meminjamkan akun, dan segera laporkan pemakaian yang tidak sah. Tindakan yang dilakukan lewat akun Anda menjadi tanggung jawab Anda.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">3. Penggunaan yang dilarang</h2>
            <ul class="space-y-1 ps-5" style="list-style: disc">
                <li>Memalsukan surat, tanda tangan, atau identitas.</li>
                <li>Mengakses data di luar kewenangan atau mencoba menembus keamanan aplikasi.</li>
                <li>Mengunggah berkas berbahaya, melanggar hukum, atau melanggar hak pihak lain.</li>
                <li>Menyebarkan data pribadi atau isi surat rahasia tanpa izin.</li>
            </ul>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">4. Isi surat</h2>
            <p>Surat dan arsip merupakan milik pengelola atau pihak yang berhak atasnya. Pengguna bertanggung jawab atas kebenaran data yang dimasukkan. Keluaran fitur bantuan AI hanya berupa draf dan wajib diperiksa sebelum dipakai.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">5. Validasi dokumen</h2>
            <p>Halaman validasi menunjukkan apakah sebuah surat tercatat sebagai surat terbit di aplikasi. Surat yang ditarik atau dihapus tidak lagi dinyatakan sah. Bila ragu, hubungi pengelola.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">6. Google Drive</h2>
            <p>Penyalinan ke Google Drive bersifat pilihan dan berjalan satu arah dari aplikasi ke Drive. Perubahan yang dibuat langsung di Drive tidak mengubah arsip aplikasi dan dapat ditimpa. Pemilik akun Google mengatur siapa yang boleh membuka berkas tersebut. Pemakaian Google Drive juga tunduk pada ketentuan Google. Pemrosesan datanya dijelaskan dalam <a href="{{ route('privasi') }}" class="text-indigo-800 underline">Kebijakan Privasi</a>.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">7. Ketersediaan dan tanggung jawab</h2>
            <p>Layanan disediakan sebagaimana adanya dan dapat terhenti karena pemeliharaan, gangguan jaringan, atau gangguan layanan pihak ketiga. Salinan di Google Drive bukan satu-satunya cadangan yang boleh diandalkan. Sejauh diizinkan hukum, pengelola tidak bertanggung jawab atas kerugian tidak langsung akibat pemakaian aplikasi.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">8. Penghentian akses</h2>
            <p>Pengelola dapat menonaktifkan akun yang melanggar ketentuan ini atau yang pemiliknya tidak lagi berwenang.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">9. Perubahan dan hukum yang berlaku</h2>
            <p>Perubahan ketentuan diumumkan pada halaman ini. Ketentuan ini tunduk pada hukum Republik Indonesia.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">10. Kontak</h2>
            @include('publik._kontak')
        </section>
    </article>
</x-guest-layout>
