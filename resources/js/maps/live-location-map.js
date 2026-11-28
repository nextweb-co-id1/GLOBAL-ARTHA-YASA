/**
 * Alpine.data('liveLocationMap'): Tagging Map > Sharelive Pengguna (master).
 *
 * Menampilkan lokasi terakhir yang diketahui untuk setiap ASM & Sales aktif (titik GPS terbaru
 * dari absen / check-in kunjungan). Data diambil lewat JSON dan disegarkan otomatis tiap
 * config.refreshSeconds detik (dijeda saat tab browser tidak terlihat).
 *
 * Objek Leaflet disimpan di closure, BUKAN di state Alpine (proxy reaktif merusak objek Leaflet).
 *
 * config: { endpoint, refreshSeconds, filters: {role, area, periode} }
 */
import {
    DEFAULT_CENTER, DEFAULT_ZOOM, DETAIL_ZOOM,
    loadLeafletWithCluster, addTiles, dotIcon, clusterIcon, watchResize, escapeHtml,
} from './leaflet';

// Warna marker per role (hex Tailwind: violet-600, sky-600).
export const ROLE_COLORS = {
    asm: { label: 'ASM', color: '#7c3aed', text: 'text-violet-700 dark:text-violet-400' },
    sales: { label: 'Sales', color: '#0284c7', text: 'text-sky-700 dark:text-sky-400' },
};
const FALLBACK_COLOR = '#64748b'; // slate-500

export default (config) => {
    let L = null;
    let map = null;
    let cluster = null;
    let markers = new Map(); // user id -> marker
    let stopResize = () => {};
    let timer = null;
    let fetchSeq = 0;
    let fittedOnce = false;
    let popupUserId = null;
    let onVisibility = null;

    return {
        filters: { q: '', role: '', area: '', periode: 'today', ...config.filters },
        users: [],
        meta: null,
        loading: true,
        refreshing: false,
        loadError: '',
        ready: false,
        listTab: 'located', // 'located' | 'unlocated'
        mobileTab: 'map',
        lastUpdated: '',

        // ------------------------------------------------------------------
        // Data turunan
        // ------------------------------------------------------------------
        get filtered() {
            const q = this.filters.q.trim().toLowerCase();
            if (!q) return this.users;

            return this.users.filter((u) => [u.name, u.area, u.source_label]
                .some((v) => String(v ?? '').toLowerCase().includes(q)));
        },
        get located() { return this.filtered.filter((u) => u.has_location); },
        get unlocated() { return this.filtered.filter((u) => !u.has_location); },
        get legend() {
            const counts = { asm: 0, sales: 0 };
            this.located.forEach((u) => { if (u.role in counts) counts[u.role]++; });
            const items = Object.entries(ROLE_COLORS).map(([key, r]) => ({ key, label: r.label, color: r.color, count: counts[key], ring: false }));
            items.push({ key: 'visit', label: 'Sedang kunjungan', color: '#ffffff', count: this.located.filter((u) => u.in_visit).length, ring: true });

            return items;
        },
        roleClass(u) { return ROLE_COLORS[u.role]?.text ?? ''; },
        subtitle(u) { return [u.role_label, u.area].filter(Boolean).join(' · '); },
        whenLabel(u) {
            if (!u.has_location) return '';
            if (u.is_today) return `${u.time} WIB`;
            const d = new Date(`${u.date}T00:00:00`);

            return `${d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })}, ${u.time} WIB`;
        },
        number(n) { return Number(n).toLocaleString('id-ID'); },

        // ------------------------------------------------------------------
        // Siklus hidup
        // ------------------------------------------------------------------
        async init() {
            for (const key of ['role', 'area', 'periode']) this.$watch(`filters.${key}`, () => this.reload());
            this.$watch('filters.q', () => this.renderMarkers());
            this.$watch('mobileTab', (tab) => { if (tab === 'map') this.$nextTick(() => map?.invalidateSize()); });

            const dataPromise = this.fetchUsers();

            try {
                L = await loadLeafletWithCluster();
            } catch (e) {
                this.loadError = 'Peta gagal dimuat. Periksa koneksi internet lalu muat ulang halaman.';
                return;
            }

            const el = this.$refs.map;
            if (!el) return;

            map = L.map(el, { zoomControl: true }).setView(DEFAULT_CENTER, DEFAULT_ZOOM);
            addTiles(L, map);
            cluster = L.markerClusterGroup({
                showCoverageOnHover: false,
                maxClusterRadius: 40,
                iconCreateFunction: (c) => clusterIcon(L, c),
            });
            map.addLayer(cluster);
            map.on('popupclose', () => { popupUserId = null; });
            stopResize = watchResize(map, el);
            this.ready = true;

            await dataPromise;
            this.renderMarkers();
            this.startPolling();
        },

        destroy() {
            this.stopPolling();
            if (onVisibility) document.removeEventListener('visibilitychange', onVisibility);
            stopResize();
            map?.remove();
            map = null;
        },

        startPolling() {
            const seconds = Number(config.refreshSeconds) || 60;
            this.stopPolling();
            timer = setInterval(() => { if (!document.hidden) this.refresh(); }, seconds * 1000);
            onVisibility ??= () => { if (!document.hidden) this.refresh(); };
            document.addEventListener('visibilitychange', onVisibility);
        },

        stopPolling() {
            if (timer) clearInterval(timer);
            timer = null;
        },

        // ------------------------------------------------------------------
        // Data
        // ------------------------------------------------------------------
        async fetchUsers({ silent = false } = {}) {
            const seq = ++fetchSeq;
            if (silent) this.refreshing = true; else this.loading = true;
            if (!silent) this.loadError = '';
            const params = new URLSearchParams();
            for (const key of ['role', 'area', 'periode']) if (this.filters[key]) params.set(key, this.filters[key]);

            try {
                const res = await fetch(`${config.endpoint}?${params}`, { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(res.status);
                const json = await res.json();
                if (seq !== fetchSeq) return;
                this.users = json.data ?? [];
                this.meta = json.meta ?? null;
                this.loadError = '';
                this.lastUpdated = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
            } catch (e) {
                // Gagal saat refresh otomatis: data lama tetap tampil.
                if (seq === fetchSeq && !silent) this.loadError = 'Data lokasi pengguna gagal dimuat. Coba lagi.';
            } finally {
                if (seq === fetchSeq) { this.loading = false; this.refreshing = false; }
            }
        },

        async refresh() {
            if (this.loading || this.refreshing) return;
            await this.fetchUsers({ silent: true });
            this.renderMarkers({ keepPopup: true });
        },

        async reload() {
            this.syncUrl();
            fittedOnce = false;
            await this.fetchUsers();
            this.renderMarkers();
        },

        syncUrl() {
            const params = new URLSearchParams();
            if (this.filters.role) params.set('role', this.filters.role);
            if (this.filters.area) params.set('area', this.filters.area);
            if (this.filters.periode && this.filters.periode !== 'today') params.set('periode', this.filters.periode);
            const qs = params.toString();
            history.replaceState(null, '', location.pathname + (qs ? `?${qs}` : ''));
        },

        // ------------------------------------------------------------------
        // Marker
        // ------------------------------------------------------------------
        iconFor(u) {
            const color = ROLE_COLORS[u.role]?.color ?? FALLBACK_COLOR;

            return dotIcon(L, color, { inactive: !u.is_today, active: u.in_visit });
        },

        renderMarkers({ keepPopup = false } = {}) {
            if (!map || !cluster) return;
            const reopen = keepPopup ? popupUserId : null;
            map.closePopup();
            cluster.clearLayers();
            markers = new Map();

            const layers = this.located.map((u) => {
                const m = L.marker([u.latitude, u.longitude], {
                    icon: this.iconFor(u),
                    title: u.name,
                    keyboard: true,
                    riseOnHover: true,
                });
                m.on('click', () => this.openPopup(u.id));
                markers.set(u.id, m);

                return m;
            });
            cluster.addLayers(layers);

            if (!fittedOnce) { this.fitAll(); fittedOnce = true; }
            if (reopen && markers.has(reopen)) this.openPopup(reopen, { pan: false });
        },

        fitAll() {
            if (!map) return;
            const bounds = markers.size ? cluster.getBounds() : null;
            if (bounds?.isValid()) {
                map.fitBounds(bounds, { padding: [40, 40], maxZoom: DETAIL_ZOOM - 2 });
            } else {
                map.setView(DEFAULT_CENTER, DEFAULT_ZOOM);
            }
        },

        popupHtml(u) {
            const link = 'font-semibold text-blue-700 hover:underline dark:text-blue-400';
            const gmaps = `https://www.google.com/maps?q=${encodeURIComponent(`${u.latitude},${u.longitude}`)}`;
            const visit = u.in_visit && u.visit
                ? `<div class="mt-1 text-xs font-semibold text-blue-700 dark:text-blue-400">Sedang kunjungan: ${escapeHtml(u.visit.outlet ?? '-')} (sejak ${escapeHtml(u.visit.since)})</div>`
                : '';
            const visitLink = u.in_visit && u.visit?.url
                ? ` · <a href="${escapeHtml(u.visit.url)}" class="${link}">Detail kunjungan</a>`
                : '';

            // <div>, bukan <p>: CSS Leaflet memberi margin besar pada <p> di dalam popup.
            return `
                <div class="text-sm">
                    <div class="font-semibold text-slate-900 dark:text-slate-100">${escapeHtml(u.name)}</div>
                    <div class="text-xs"><span class="font-bold ${ROLE_COLORS[u.role]?.text ?? ''}">${escapeHtml(u.role_label)}</span>${u.area ? ` · <span class="text-slate-500 dark:text-slate-400">${escapeHtml(u.area)}</span>` : ''}</div>
                    <div class="mt-1.5 text-xs text-slate-700 dark:text-slate-300">${escapeHtml(u.source_label)}</div>
                    <div class="text-xs tabular-nums text-slate-500 dark:text-slate-400">${escapeHtml(this.whenLabel(u))}</div>
                    ${visit}
                    <div class="mt-2 text-xs"><a href="${gmaps}" target="_blank" rel="noopener" class="${link}">Buka di Google Maps</a>${visitLink}</div>
                </div>`;
        },

        openPopup(id, { pan = true } = {}) {
            const u = this.users.find((x) => x.id === id);
            const m = markers.get(id);
            if (!u || !m || !map) return;
            popupUserId = id;
            cluster.zoomToShowLayer(m, () => {
                L.popup({ maxWidth: 280, autoPan: pan, autoPanPadding: [24, 24] })
                    .setLatLng(m.getLatLng())
                    .setContent(this.popupHtml(u))
                    .openOn(map);
                popupUserId = id;
            });
        },

        focusUser(id) {
            this.mobileTab = 'map';
            this.$nextTick(() => {
                map?.invalidateSize();
                this.openPopup(id);
            });
        },
    };
};
