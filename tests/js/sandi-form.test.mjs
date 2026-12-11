import test from 'node:test';
import assert from 'node:assert/strict';
import { sandikan, sandikanFormData } from '../../resources/js/sandi-form.js';

const buka = (s) => Buffer.from(s.slice(4), 'base64').toString('utf8');

test('teks non-Latin dan teks panjang kembali utuh', () => {
    const teks = '<p>Assalamu’alaikum — “hormat” é 😀</p>'.repeat(5000);
    assert.ok(sandikan(teks).startsWith('b64:'));
    assert.equal(buka(sandikan(teks)), teks);
});

test('hanya input aktif bertanda data-sandi yang disandikan, nilai kosong tetap kosong', () => {
    const input = [
        { name: 'isi', value: '  <p>a</p>  ', disabled: false },
        { name: 'kosong', value: '   ', disabled: false },
        { name: 'mati', value: '<p>b</p>', disabled: true },
    ];
    const form = { querySelectorAll: () => input };
    const data = new Map([['isi', input[0].value], ['kosong', input[1].value], ['perihal', 'Undangan']]);

    sandikanFormData(form, data);

    assert.equal(buka(data.get('isi')), '<p>a</p>');
    assert.equal(data.get('kosong'), '');
    assert.equal(data.has('mati'), false);
    assert.equal(data.get('perihal'), 'Undangan');
    assert.equal(input[0].value, '  <p>a</p>  ');
});
