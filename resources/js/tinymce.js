/**
 * TinyMCE yang dibundel sendiri (tanpa CDN dan API key). Dimuat lewat import() hanya di halaman yang memakainya.
 * Daftar gaya di sini harus sejalan dengan App\Support\HtmlSanitizer; yang tidak ada di sana hilang saat disimpan.
 */
import tinymce from 'tinymce/tinymce';
import 'tinymce/models/dom';
import 'tinymce/themes/silver';
import 'tinymce/icons/default';
import 'tinymce/skins/ui/oxide/skin.js';
import 'tinymce/skins/ui/oxide/content.js';
import 'tinymce/skins/content/default/content.js';
import 'tinymce/plugins/advlist';
import 'tinymce/plugins/charmap';
import 'tinymce/plugins/code';
import 'tinymce/plugins/fullscreen';
import 'tinymce/plugins/lists';
import 'tinymce/plugins/nonbreaking';
import 'tinymce/plugins/searchreplace';
import 'tinymce/plugins/table';
import 'tinymce/plugins/visualblocks';
import 'tinymce/plugins/wordcount';

const GAYA = [
    'text-align', 'text-indent', 'text-decoration', 'text-transform', 'line-height', 'vertical-align',
    'font-family', 'font-size', 'font-weight', 'font-style', 'color', 'background-color', 'list-style-type',
    'width', 'height', 'margin', 'margin-left', 'margin-right', 'margin-top', 'margin-bottom',
    'padding', 'padding-left', 'padding-right',
    'border', 'border-collapse', 'border-width', 'border-style', 'border-color',
].join(',');

// Sama dengan gaya .kertas-isi agar yang terlihat di editor mendekati hasil cetak.
const GAYA_ISI = `
    body { font-family: "Times New Roman", Times, serif; font-size: 12pt; line-height: 1.35; color: #000; margin: 12px 16px; }
    p { margin: 0 0 8px; text-align: justify; }
    p.indent { text-indent: 1.25cm; }
    ol, ul { padding-left: 1.2cm; margin: 0 0 8px; }
    li { text-align: justify; }
    table { border-collapse: collapse; }
    td, th { padding: 0 4px 0 0; vertical-align: top; }
    table[border="1"] td, table[border="1"] th { border: 1px solid #000; padding: 3px 6px; }
`;

export function pasangTinyMce(target, { tinggi, saatSiap }) {
    return tinymce.init({
        target,
        license_key: 'gpl',
        height: tinggi,
        min_height: 320,
        menubar: 'edit insert view format table tools',
        plugins: 'advlist charmap code fullscreen lists nonbreaking searchreplace table visualblocks wordcount',
        toolbar: [
            'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | forecolor backcolor removeformat',
            'alignleft aligncenter alignright alignjustify | bullist numlist outdent indent jorok lineheight | table charmap hr | searchreplace code fullscreen',
        ],
        toolbar_mode: 'wrap',
        // Gambar dan tautan tidak dipasang: penyaring server membuangnya.
        menu: {
            insert: { title: 'Sisipkan', items: 'inserttable charmap hr nonbreaking' },
        },
        font_family_formats: 'Times New Roman=Times New Roman,Times,serif; Arial=Arial,Helvetica,sans-serif; Courier New=Courier New,Courier,monospace',
        font_size_formats: '8pt 9pt 10pt 11pt 12pt 14pt 16pt 18pt 24pt',
        line_height_formats: '1 1.15 1.35 1.5 2',
        block_formats: 'Paragraf=p; Judul 1=h1; Judul 2=h2; Judul 3=h3',
        table_default_attributes: { border: '1' },
        table_default_styles: { 'border-collapse': 'collapse', width: '100%' },
        table_appearance_options: false,
        table_advtab: false,
        valid_styles: { '*': GAYA },
        invalid_elements: 'img,a,video,audio,iframe',
        paste_data_images: false,
        content_style: GAYA_ISI,
        iframe_aria_text: 'Isi surat',
        branding: false,
        promotion: false,
        browser_spellcheck: true,
        contextmenu: 'table',
        setup(editor) {
            editor.ui.registry.addButton('jorok', {
                text: 'Menjorok',
                tooltip: 'Menjorok baris pertama paragraf',
                onAction: () => {
                    editor.undoManager.transact(() => {
                        editor.selection.getSelectedBlocks()
                            .filter((el) => /^(P|DIV|LI)$/.test(el.nodeName))
                            .forEach((el) => editor.dom.toggleClass(el, 'indent'));
                    });
                    editor.dispatch('change');
                },
            });
            editor.on('init', () => saatSiap(editor));
        },
    });
}
