/**
 * Menyandikan input bertanda data-sandi menjadi "b64:<base64>" saat formulir dikirim, agar HTML di dalamnya
 * tidak diblokir firewall hosting (ModSecurity). Dibuka kembali oleh App\Http\Middleware\BukaSandiInput.
 */
const AWALAN = 'b64:';

export function sandikan(teks) {
    // btoa hanya menerima Latin-1, jadi teks dijadikan byte UTF-8 dulu.
    let biner = '';
    for (const byte of new TextEncoder().encode(teks)) biner += String.fromCharCode(byte);

    return AWALAN + btoa(biner);
}

// Yang diubah hanya data kiriman, bukan nilai input, sehingga editor tetap utuh bila halaman tidak berpindah.
export function sandikanFormData(form, data) {
    form.querySelectorAll('[data-sandi][name]').forEach((el) => {
        // Server tidak memangkas spasi pada nilai tersandi, jadi dipangkas di sini.
        const nilai = el.value.trim();
        if (!el.disabled) data.set(el.name, nilai === '' ? '' : sandikan(nilai));
    });
}

if (typeof document !== 'undefined') {
    document.addEventListener('formdata', (e) => sandikanFormData(e.target, e.formData));
}
