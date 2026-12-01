/**
 * Form order (Take Order & Order manual): checklist SKU, jumlah − / +, ringkasan, dialog konfirmasi.
 *
 * config: {
 *   products: [{ id, sku, name, category, unit, price, stock }],  // stock = tersedia di area outlet
 *   initial:  { [productId]: qty },                               // old('items') setelah gagal validasi
 * }
 */
import { parseAngka } from './number-input';

const rupiah = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');

const orderForm = (config) => ({
    products: config.products ?? [],
    q: '',
    category: '',
    selected: {},
    dialog: false,
    submitting: false,
    trigger: null,

    init() {
        const initial = config.initial ?? {};
        for (const p of this.products) {
            const qty = parseInt(initial[p.id], 10);
            if (qty > 0 && p.stock > 0) this.selected[p.id] = Math.min(qty, p.stock);
        }
    },

    get list() {
        const term = this.q.trim().toLowerCase();
        return this.products.filter((p) =>
            (!this.category || p.category === this.category) &&
            (!term || [p.name, p.sku].some((v) => String(v ?? '').toLowerCase().includes(term))));
    },

    isSelected(p) {
        return this.selected[p.id] !== undefined;
    },

    toggle(p) {
        if (p.stock < 1) return;
        if (this.isSelected(p)) delete this.selected[p.id];
        else this.selected[p.id] = 1;
    },

    clamp(p, value) {
        // Nilai bisa bertitik ribuan ("1.000"), jadi ambil digitnya saja.
        const n = parseAngka(value);
        return Math.min(p.stock, Math.max(1, n === null ? 1 : n));
    },

    step(p, delta) {
        this.selected[p.id] = this.clamp(p, (this.selected[p.id] ?? 0) + delta);
    },

    setQty(p, value) {
        this.selected[p.id] = this.clamp(p, value);
    },

    get lines() {
        return this.products
            .filter((p) => this.isSelected(p))
            .map((p) => ({ ...p, qty: this.selected[p.id], subtotal: this.selected[p.id] * p.price }));
    },

    get count() { return this.lines.length; },
    get totalQty() { return this.lines.reduce((s, l) => s + l.qty, 0); },
    get total() { return this.lines.reduce((s, l) => s + l.subtotal, 0); },

    rupiah,

    ask(event) {
        event.preventDefault();
        if (!this.count || this.submitting) return;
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
});

export function registerOrders(Alpine) {
    Alpine.data('orderForm', orderForm);
}
