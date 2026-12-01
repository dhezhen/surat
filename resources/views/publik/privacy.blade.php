{{-- Isi halaman ini harus sesuai dengan perilaku aplikasi. Perbarui bila data yang diproses berubah. --}}
<x-guest-layout>
    <x-slot name="title">Kebijakan Privasi</x-slot>
    <x-slot name="lebar">sm:max-w-3xl</x-slot>

    @php
        $judul = 'font-semibold text-slate-900';
        $daftar = 'space-y-1 ps-5';
        $tautan = 'text-indigo-800 underline';
    @endphp

    <article class="space-y-6 text-sm text-slate-700">
        <header class="space-y-2">
            <h1 class="font-serif text-2xl font-bold text-slate-900">Kebijakan Privasi</h1>
            <p class="text-slate-600">Berlaku sejak {{ $berlaku }}</p>
            <p>Kebijakan ini menjelaskan cara aplikasi {{ $aplikasi }}, yang dikelola {{ $pengelola }}, mengakses, memakai, menyimpan, dan membagikan data.</p>
        </header>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">1. Data yang diproses</h2>
            <ul class="{{ $daftar }}" style="list-style: disc">
                <li><strong>Data akun:</strong> nama, alamat email, kata sandi (disimpan dalam bentuk hash), jabatan, nomor induk, peran, dan gambar tanda tangan bila diunggah.</li>
                <li><strong>Data surat:</strong> isi, lampiran, berkas pindai, dan keterangan surat, yang dapat memuat data pribadi pihak yang disebut di dalamnya.</li>
                <li><strong>Data teknis:</strong> alamat IP, jenis peramban, data sesi, notifikasi, serta catatan tindakan penting di aplikasi.</li>
            </ul>
            <p>Data dipakai untuk menjalankan layanan persuratan: masuk ke aplikasi, menyusun dan menyetujui surat, mengarsipkan, mengirim pemberitahuan, memeriksa keaslian dokumen, dan menjaga keamanan.</p>
        </section>

        <section class="space-y-3" id="google">
            <h2 class="{{ $judul }}">2. Data pengguna Google</h2>
            <p>Integrasi Google Drive bersifat pilihan dan hanya dapat dihubungkan oleh administrator. Aplikasi hanya meminta cakupan <code class="font-mono break-words">https://www.googleapis.com/auth/drive.file</code>.</p>

            <h3 class="font-medium text-slate-900">Data yang diakses</h3>
            <ul class="{{ $daftar }}" style="list-style: disc">
                <li>Alamat email akun Google yang dihubungkan.</li>
                <li>ID, nama, folder induk, dan status tempat sampah dari berkas serta folder yang dibuat oleh aplikasi ini.</li>
            </ul>
            <p>Aplikasi tidak dapat melihat, membaca, atau mengubah berkas lain di Google Drive Anda.</p>

            <h3 class="font-medium text-slate-900">Cara pemakaian</h3>
            <ul class="{{ $daftar }}" style="list-style: disc">
                <li>Membuat folder arsip dan mengunggah salinan berkas surat dari aplikasi ke Drive.</li>
                <li>Memperbarui isi, nama, dan letak berkas saat surat berubah. Berkas surat yang dihapus atau ditarik dipindahkan ke folder khusus, tidak dihapus dari Drive.</li>
                <li>Menampilkan akun yang terhubung kepada administrator dan status penyalinan kepada petugas berwenang.</li>
            </ul>

            <h3 class="font-medium text-slate-900">Penyimpanan dan perlindungan</h3>
            <ul class="{{ $daftar }}" style="list-style: disc">
                <li>Token jangka panjang (refresh token) disimpan terenkripsi di basis data aplikasi.</li>
                <li>Token akses berumur pendek disimpan sementara di server, paling lama sekitar satu jam.</li>
                <li>Alamat email akun, ID berkas dan folder, nama berkas, serta status penyalinan disimpan di basis data aplikasi.</li>
                <li>Sambungan ke Google memakai HTTPS.</li>
            </ul>

            <h3 class="font-medium text-slate-900">Pembagian</h3>
            <p>Data pengguna Google tidak dijual, tidak dipakai untuk iklan, tidak dipakai untuk melatih model kecerdasan buatan, dan tidak diserahkan kepada pihak ketiga, kecuali diwajibkan oleh hukum. Data tersebut berada pada server tempat aplikasi dijalankan.</p>

            <h3 class="font-medium text-slate-900">Mencabut akses dan menghapus data</h3>
            <ul class="{{ $daftar }}" style="list-style: disc">
                <li>Administrator dapat memilih <em>Putuskan sambungan</em> pada menu Google Drive. Token dan alamat email akun dihapus dari aplikasi.</li>
                <li>Akses juga dapat dicabut kapan saja melalui <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener" class="{{ $tautan }}">halaman izin akun Google</a>.</li>
                <li>Berkas yang sudah tersalin tetap berada di Drive Anda dan dapat Anda hapus sendiri.</li>
                <li>Untuk meminta penghapusan ID berkas dan catatan penyalinan yang tersisa, hubungi kontak di bawah.</li>
            </ul>

            <h3 class="font-medium text-slate-900">Pernyataan Penggunaan Terbatas</h3>
            <p>Penggunaan dan pemindahan informasi yang diterima {{ $aplikasi }} dari Google API ke aplikasi lain mematuhi <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener" class="{{ $tautan }}">Kebijakan Data Pengguna Layanan Google API</a>, termasuk persyaratan Penggunaan Terbatas.</p>
            <p lang="en">{{ $aplikasi }}'s use and transfer to any other app of information received from Google APIs will adhere to the <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener" class="{{ $tautan }}">Google API Services User Data Policy</a>, including the Limited Use requirements.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">3. Pihak lain yang dapat menerima data</h2>
            <ul class="{{ $daftar }}" style="list-style: disc">
                <li><strong>Halaman validasi publik:</strong> siapa pun yang memegang QR Code atau tautan surat terbit dapat melihat nomor, tanggal, perihal, tujuan, nama dan jabatan penanda tangan, serta metode tanda tangan. Isi PDF hanya tampil bila pejabat berwenang mengaktifkannya untuk surat tersebut.</li>
                <li><strong>Bantuan penyusunan surat dengan AI:</strong> bila diaktifkan dan dipakai, pokok isi, perihal, tujuan, dan jenis surat yang diisikan petugas dikirim ke penyedia AI pilihan administrator (Google Gemini, Anthropic, OpenAI, OpenRouter, atau model yang dijalankan sendiri). Data pengguna Google tidak ikut dikirim.</li>
                <li><strong>Email:</strong> pemberitahuan dan tautan atur ulang kata sandi dikirim lewat server email yang dikonfigurasi administrator.</li>
                <li><strong>Hosting dan huruf web:</strong> data disimpan pada server aplikasi. Peramban Anda memuat huruf dari fonts.bunny.net, sehingga layanan itu menerima alamat IP Anda.</li>
            </ul>
            <p>Pembacaan teks (OCR) pada surat yang dipindai berlangsung di peramban Anda. Kami tidak menjual data pribadi.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">4. Cookie dan penyimpanan di peramban</h2>
            <p>Aplikasi memakai cookie untuk sesi masuk, perlindungan formulir, dan pilihan "ingat saya". Pilihan tema terang atau gelap disimpan di peramban. Tidak ada cookie iklan atau pelacakan.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">5. Penyimpanan dan keamanan</h2>
            <p>Data akun dan arsip surat disimpan selama diperlukan untuk administrasi dan kearsipan. Surat keluar yang dihapus masih disimpan agar dapat dipulihkan dan nomornya tidak dipakai ulang. Surat masuk yang dihapus ikut menghapus berkas pindainya dari aplikasi; salinan di Google Drive, bila ada, hanya dipindahkan.</p>
            <p>Akses dibatasi menurut peran pengguna. Tidak ada sistem yang sepenuhnya bebas risiko, jadi pengguna wajib menjaga kerahasiaan akunnya.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">6. Hak Anda</h2>
            <p>Anda dapat meminta akses, perbaikan, atau penghapusan data pribadi Anda sesuai peraturan perundang-undangan, termasuk Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi. Permintaan tertentu dapat dibatasi oleh kewajiban kearsipan.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">7. Perubahan kebijakan</h2>
            <p>Perubahan diumumkan pada halaman ini beserta tanggal berlakunya. Bila cara pemakaian data pengguna Google berubah, persetujuan Anda diminta lebih dulu.</p>
        </section>

        <section class="space-y-2">
            <h2 class="{{ $judul }}">8. Kontak</h2>
            @include('publik._kontak')
        </section>
    </article>
</x-guest-layout>
