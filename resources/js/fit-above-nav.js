/**
 * Directive Alpine x-fit-above-nav: di mobile (di bawah lg), tinggi elemen (mis. kartu peta) diatur
 * supaya berhenti TEPAT di atas bottom nav saat halaman di posisi paling atas:
 *
 *   tinggi = posisi atas bottom nav - posisi atas elemen (di dokumen) - jarak aman
 *
 * Nilainya diukur langsung (top bar, header, alert, tab, safe-area, tinggi nav), jadi tetap benar
 * walau judul turun baris atau ada alert. Minimal MIN_HEIGHT (360px): layar terlalu pendek ->
 * halaman di-scroll; padding bawah <main> sudah menyisakan ruang di atas bottom nav, jadi peta &
 * legendanya tidak pernah berada di belakang nav. Desktop (lg): inline style dihapus (kelas lg:* berlaku).
 *
 * Fallback sebelum JS jalan: kelas CSS calc(100dvh - ...) di elemen. Perubahan tinggi memicu
 * ResizeObserver peta (watchResize -> map.invalidateSize()).
 *
 * Pemakaian: <div x-fit-above-nav class="h-[max(360px,calc(100dvh-24rem-env(safe-area-inset-bottom)))] lg:h-auto">
 */
const MIN_HEIGHT = 360;
const GAP = 12; // jarak aman antara bawah peta dan atas bottom nav (px)

export function registerFitAboveNav(Alpine) {
    Alpine.directive('fit-above-nav', (el, _binding, { cleanup }) => {
        const desktop = window.matchMedia('(min-width: 1024px)');
        let frame = null;

        const apply = () => {
            frame = null;
            if (desktop.matches) {
                el.style.removeProperty('height');
                return;
            }
            if (el.offsetParent === null) return; // tersembunyi (mis. tab Daftar): ukur saat tampil

            const nav = document.querySelector('[data-testid="bottom-nav"]');
            const viewport = window.visualViewport?.height ?? window.innerHeight;
            // Nav position:fixed -> offsetParent selalu null; cek tampil lewat getClientRects() (x-show = display:none).
            const navTop = nav && nav.getClientRects().length > 0 ? nav.getBoundingClientRect().top : viewport;
            const elTop = el.getBoundingClientRect().top + window.scrollY;
            const height = Math.max(MIN_HEIGHT, Math.floor(navTop - elTop - GAP));

            if (Math.abs(el.getBoundingClientRect().height - height) > 1) el.style.height = `${height}px`;
        };
        const schedule = () => { if (frame === null) frame = requestAnimationFrame(apply); };

        // Tampil dari tersembunyi / ukuran konten di atasnya berubah (alert, judul, font termuat).
        const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(schedule) : null;
        observer?.observe(el);
        observer?.observe(document.body);
        window.addEventListener('resize', schedule);
        window.addEventListener('orientationchange', schedule);
        window.visualViewport?.addEventListener('resize', schedule);
        desktop.addEventListener?.('change', schedule);
        document.fonts?.ready.then(schedule);
        schedule();

        cleanup(() => {
            if (frame !== null) cancelAnimationFrame(frame);
            observer?.disconnect();
            window.removeEventListener('resize', schedule);
            window.removeEventListener('orientationchange', schedule);
            window.visualViewport?.removeEventListener('resize', schedule);
            desktop.removeEventListener?.('change', schedule);
        });
    });
}

/**
 * Directive Alpine x-fill-viewport: di desktop (lg), tinggi elemen (mis. kartu peta) = sisa tinggi
 * layar di bawah posisi atas elemen, dikurangi jarak bawah (BOTTOM_GAP), minimal FILL_MIN_HEIGHT.
 * Di bawah lg inline style dihapus (tinggi diatur kelas / x-fit-above-nav).
 * Fallback sebelum JS jalan: kelas lg:h-[calc(100vh-...)] di elemen.
 */
const FILL_MIN_HEIGHT = 560;
const BOTTOM_GAP = 24;

export function registerFillViewport(Alpine) {
    Alpine.directive('fill-viewport', (el, _binding, { cleanup }) => {
        const desktop = window.matchMedia('(min-width: 1024px)');
        let frame = null;

        const apply = () => {
            frame = null;
            if (!desktop.matches) {
                el.style.removeProperty('height');
                return;
            }
            const top = el.getBoundingClientRect().top + window.scrollY;
            const height = Math.max(FILL_MIN_HEIGHT, Math.floor(window.innerHeight - top - BOTTOM_GAP));
            if (Math.abs(el.getBoundingClientRect().height - height) > 1) el.style.height = `${height}px`;
        };
        const schedule = () => { if (frame === null) frame = requestAnimationFrame(apply); };

        const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(schedule) : null;
        observer?.observe(document.body);
        window.addEventListener('resize', schedule);
        desktop.addEventListener?.('change', schedule);
        document.fonts?.ready.then(schedule);
        schedule();

        cleanup(() => {
            if (frame !== null) cancelAnimationFrame(frame);
            observer?.disconnect();
            window.removeEventListener('resize', schedule);
            desktop.removeEventListener?.('change', schedule);
        });
    });
}
