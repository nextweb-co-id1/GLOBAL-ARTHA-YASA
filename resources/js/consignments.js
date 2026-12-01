/**
 * Komponen Alpine Konsinyasi (langkah 2, dipakai ASM, nanti juga Sales):
 * - consignmentItemsForm   : Lapor terjual & Retur. Jumlah per produk − / + (maks sisa tersedia),
 *                            kondisi Baik/Rusak per baris (retur), ringkasan sticky, dialog konfirmasi.
 * - consignmentPaymentForm : Pembayaran. Input Rupiah dengan pemisah ribuan, "Bayar lunas",
 *                            foto bukti dikompres di browser (sama dengan foto kunjungan) + pratinjau.
 * Aturan final tetap dicek server (ConsignmentService).
 */
import { compressImage } from './visits';
import { parseAngka } from './number-input';

const rupiah = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');

/** Dialog konfirmasi bersama (pola orderForm). */
const dialogMixin = {
    dialog: false,
    submitting: false,
    trigger: null,

    ask(event) {
        event.preventDefault();
        if (!this.count || this.submitting || !this.ready) return;
        this.trigger = document.activeElement;
        this.dialog = true;
        document.documentElement.classList.add('overflow-hidden');
        this.$focusDialog(() => this.$refs.dialog);
    },

    close() {
        if (!this.dialog || this.submitting) return;
        this.dialog = false;
        document.documentElement.classList.remove('overflow-hidden');
        this.$focusSafely(this.trigger);
    },

    confirm() {
        if (this.submitting) return;
        this.submitting = true;
        document.documentElement.classList.remove('overflow-hidden');
        this.$refs.form.submit(); // native submit: tidak memicu ask() lagi
    },

    trap(e) {
        const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled])')].filter((el) => el.offsetParent !== null);
        if (!items.length) return;
        const first = items[0], last = items[items.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    },
};

/**
 * config: {
 *   mode: 'lapor' | 'retur',
 *   products: [{ id, sku, name, unit, price, quantity, stock }], // stock = boleh dilapor/diretur
 *   initial: lapor { [id]: qty } | retur { [id]: { qty, condition } },
 *   reason: string,                                              // retur: old('reason')
 * }
 */
const consignmentItemsForm = (config) => ({
    ...dialogMixin,
    mode: config.mode ?? 'lapor',
    products: config.products ?? [],
    q: '',
    qty: {},
    condition: {},
    reason: config.reason ?? '',

    init() {
        const initial = config.initial ?? {};
        for (const p of this.products) {
            const raw = initial[p.id];
            const value = raw && typeof raw === 'object' ? raw.qty : raw;
            this.qty[p.id] = this.clamp(p, value);
            this.condition[p.id] = raw && typeof raw === 'object' && raw.condition === 'rusak' ? 'rusak' : 'baik';
        }
    },

    get list() {
        const term = this.q.trim().toLowerCase();
        return this.products.filter((p) => !term || [p.name, p.sku].some((v) => String(v ?? '').toLowerCase().includes(term)));
    },

    clamp(p, value) {
        // Nilai bisa bertitik ribuan ("1.000"), jadi ambil digitnya saja.
        const n = parseAngka(value);
        return Math.min(p.stock, Math.max(0, n === null ? 0 : n));
    },

    step(p, delta) {
        this.qty[p.id] = this.clamp(p, (this.qty[p.id] ?? 0) + delta);
    },

    setQty(p, value) {
        this.qty[p.id] = this.clamp(p, value);
    },

    get lines() {
        return this.products
            .filter((p) => (this.qty[p.id] ?? 0) > 0)
            .map((p) => ({ ...p, qty: this.qty[p.id], condition: this.condition[p.id], subtotal: this.qty[p.id] * p.price }));
    },

    get count() { return this.lines.length; },
    get totalQty() { return this.lines.reduce((s, l) => s + l.qty, 0); },
    get total() { return this.lines.reduce((s, l) => s + l.subtotal, 0); },
    get goodQty() { return this.lines.filter((l) => l.condition === 'baik').reduce((s, l) => s + l.qty, 0); },
    get damagedQty() { return this.lines.filter((l) => l.condition === 'rusak').reduce((s, l) => s + l.qty, 0); },
    get damagedValue() { return this.lines.filter((l) => l.condition === 'rusak').reduce((s, l) => s + l.subtotal, 0); },

    /** Retur wajib alasan. */
    get ready() { return this.mode !== 'retur' || this.reason.trim() !== ''; },

    rupiah,
});

function setFiles(input, files) {
    try {
        const dt = new DataTransfer();
        files.forEach((f) => dt.items.add(f));
        input.files = dt.files;
        return true;
    } catch (e) {
        return false;
    }
}

/**
 * config: {
 *   outstanding: number,          // sisa tagihan yang boleh dibayar
 *   amount: number|null,          // old('amount')
 *   photoMaxWidth, photoQuality,  // kompres bukti
 * }
 */
const consignmentPaymentForm = (config) => {
    let previewUrl = null;

    return {
        outstanding: Number(config.outstanding) || 0,
        amount: Number(config.amount) || 0,
        photoPreview: null,
        photoReady: false,
        photoBusy: false,
        photoError: '',
        zoom: false,
        submitting: false,

        get amountText() {
            return this.amount ? this.amount.toLocaleString('id-ID') : '';
        },

        get overLimit() { return this.amount > this.outstanding; },
        get remaining() { return Math.max(0, this.outstanding - this.amount); },
        get canSubmit() { return this.amount > 0 && !this.overLimit && this.photoReady && !this.photoBusy && !this.submitting; },

        onAmountInput(event) {
            const digits = event.target.value.replace(/\D/g, '').slice(0, 12);
            this.amount = digits ? parseInt(digits, 10) : 0;
            event.target.value = this.amountText;
        },

        payFull() {
            this.amount = this.outstanding;
        },

        async pickPhoto(event) {
            const file = event.target.files?.[0];
            event.target.value = ''; // supaya memilih/memotret ulang tetap memicu change
            if (!file) return;
            this.photoBusy = true;
            this.photoError = '';
            try {
                const compressed = await compressImage(file, config.photoMaxWidth, config.photoQuality);
                if (!setFiles(this.$refs.proofInput, [compressed])) {
                    this.photoError = 'Browser ini tidak mendukung unggah foto. Perbarui browser Anda.';
                    return;
                }
                if (previewUrl) URL.revokeObjectURL(previewUrl);
                previewUrl = URL.createObjectURL(compressed);
                this.photoPreview = previewUrl;
                this.photoReady = true;
            } finally {
                this.photoBusy = false;
            }
        },

        submit(event) {
            if (!this.canSubmit) {
                event.preventDefault();
                return;
            }
            this.submitting = true;
        },

        rupiah,
    };
};

export function registerConsignments(Alpine) {
    Alpine.data('consignmentItemsForm', consignmentItemsForm);
    Alpine.data('consignmentPaymentForm', consignmentPaymentForm);
}
