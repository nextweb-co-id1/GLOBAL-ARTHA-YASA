// Input angka dengan pemisah ribuan gaya Indonesia: ketik 1000 → tampil 1.000.
//
// Pakai: <input type="text" inputmode="numeric" data-angka name="quantity" data-min="1" data-max="500">
// - Tampilan diberi titik saat diketik (kursor tetap di posisi yang benar).
// - Yang dikirim ke server tetap angka murni (1000), lewat event `formdata`,
//   jadi validasi Laravel `integer` tidak perlu diubah.
// - data-min / data-max dicek di browser (pengganti min/max milik type="number").
//
// JANGAN dipakai untuk kode/identitas (NIK, no. HP, no. rekening, barcode) atau
// koordinat GPS — itu bukan jumlah, jadi tidak boleh diberi titik.

const formatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });

export const digitsOnly = (value) => String(value ?? '').replace(/\D/g, '');

/** 1000 / "1000" / "1.000" → "1.000"; kosong → "". */
export function formatAngka(value) {
    if (value === null || value === undefined || value === '') return '';
    const digits = typeof value === 'number' ? String(Math.trunc(Math.abs(value))) : digitsOnly(value);
    return digits === '' ? '' : formatter.format(Number(digits));
}

/** "1.000" → 1000; kosong/bukan angka → null. */
export function parseAngka(value) {
    if (typeof value === 'number') return Number.isFinite(value) ? Math.trunc(value) : null;
    const digits = digitsOnly(value);
    return digits === '' ? null : parseInt(digits, 10);
}

const SELECTOR = 'input[data-angka]';

function bound(el, name) {
    const raw = el.dataset[name] ?? el.getAttribute(name.replace(/^data-/, ''));
    return raw === null || raw === undefined || raw === '' ? null : parseAngka(raw);
}

function validate(el) {
    const n = parseAngka(el.value);
    const min = bound(el, 'min');
    const max = bound(el, 'max');
    let message = '';
    if (n !== null && min !== null && n < min) message = `Minimal ${formatAngka(min)}.`;
    else if (n !== null && max !== null && n > max) message = `Maksimal ${formatAngka(max)}.`;
    el.setCustomValidity(message);
}

function reformat(el) {
    const old = el.value;
    const next = formatAngka(old);
    if (next !== old) {
        const caret = el.selectionStart ?? old.length;
        const digitsBefore = digitsOnly(old.slice(0, caret)).length;
        el.value = next;
        if (document.activeElement === el) {
            let i = 0;
            for (let seen = 0; i < next.length && seen < digitsBefore; i++) {
                if (/\d/.test(next[i])) seen++;
            }
            el.setSelectionRange(i, i);
        }
    }
    validate(el);
}

function prepare(el) {
    if (el.type === 'number') el.type = 'text';
    if (!el.hasAttribute('inputmode')) el.setAttribute('inputmode', 'numeric');
    el.setAttribute('autocomplete', 'off');
    reformat(el);
}

function prepareAll(root = document) {
    if (root.matches?.(SELECTOR)) prepare(root);
    root.querySelectorAll?.(SELECTOR).forEach(prepare);
}

export function registerNumberInputs(Alpine) {
    window.formatAngka = formatAngka;
    window.parseAngka = parseAngka;
    Alpine.magic('angka', () => formatAngka);

    // Capture: jalan SEBELUM listener Alpine (x-model / x-on:input) di elemen,
    // jadi Alpine sudah menerima nilai yang bertitik.
    document.addEventListener('input', (e) => {
        if (e.target.matches?.(SELECTOR)) reformat(e.target);
    }, true);

    // Kirim angka murni ke server, tampilan tetap bertitik.
    document.addEventListener('formdata', (e) => {
        e.target.querySelectorAll(SELECTOR).forEach((el) => {
            if (el.name && !el.disabled) e.formData.set(el.name, digitsOnly(el.value));
        });
    }, true);

    const start = () => {
        prepareAll();
        new MutationObserver((records) => {
            for (const r of records) r.addedNodes.forEach((n) => n.nodeType === 1 && prepareAll(n));
        }).observe(document.body, { childList: true, subtree: true });
    };
    document.addEventListener('alpine:initialized', start, { once: true });
}
