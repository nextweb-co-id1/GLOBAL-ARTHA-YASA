/**
 * Alpine.data('liveLocationMap'): Tagging Map > Sharelive Pengguna (master).
 *
 * Menampilkan lokasi terakhir yang diketahui untuk setiap ASM & Sales aktif (titik GPS terbaru
 * dari absen / check-in kunjungan). Data diambil lewat JSON dan disegarkan otomatis tiap
 * config.refreshSeconds detik. Polling BERHENTI saat tab browser tersembunyi (visibilitychange)
 * dan lanjut (langsung segarkan sekali) saat kembali; selalu paling banyak satu interval.
 * Marker per pengguna dipertahankan: saat data baru datang posisinya/ikonnya diperbarui,
 * bukan dibuat ulang.
 *
 * Status (dari server): 'aktif' = titik terakhir <= meta.active_minutes menit lalu (warna role),
 * 'tidak_aktif' = lebih lama (marker abu-abu).
 *
 * Objek Leaflet disimpan di closure, BUKAN di state Alpine (proxy reaktif merusak objek Leaflet).
 *
 * config: { endpoint, refreshSeconds, activeMinutes, filters: {q, role, area, periode} }
 */
import {
    DEFAULT_CENTER, DEFAULT_ZOOM, DETAIL_ZOOM,
    INACTIVE_COLOR, loadLeafletWithCluster, addTiles, dotIcon, clusterIcon, watchResize, escapeHtml,
} from './leaflet';

// Warna marker per role (hex Tailwind: violet-600, sky-600).
export const ROLE_COLORS = {
    asm: { label: 'ASM', color: '#7c3aed', text: 'text-violet-700 dark:text-violet-400' },
    sales: { label: 'Sales', color: '#0284c7', text: 'text-sky-700 dark:text-sky-400' },
};
const FALLBACK_COLOR = '#64748b'; // slate-500
export const STATUS_ACTIVE = 'aktif';
const IDLE_COLOR = INACTIVE_COLOR; // slate-400: tidak aktif (> batas menit)

export default (config) => {
    let L = null;
    let map = null;
    let cluster = null;
    let markers = new Map(); // user id -> { marker, key } (key = warna/status, untuk setIcon seperlunya)
    let popup = null; // popup terbuka (satu objek, isinya diperbarui saat refresh)
    let stopResize = () => {};
    let timer = null;
    let fetchSeq = 0;
    let fittedOnce = false;
    let popupUserId = null;
    let onVisibility = null;

    return {
        filters: { q: '', role: '', area: '', periode: 'today', ...config.filters },
        activeMinutes: Number(config.activeMinutes) || 5,
        showFilters: false, // panel filter di bawah lg (tombol "Filter")
        polling: false, // true selama interval berjalan (tab terlihat)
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
        get activeFilterCount() {
            const f = this.filters;
            return [f.q.trim() !== '', f.role !== '', f.area !== '', f.periode !== 'today'].filter(Boolean).length;
        },
        get emptyMessage() {
            if (this.loading || this.loadError || this.located.length > 0) return '';
            if (this.filtered.length === 0) return 'Tidak ada pengguna untuk filter ini.';
            return 'Belum ada pengguna yang mengirim lokasi pada periode ini.';
        },
        get legend() {
            const counts = { asm: 0, sales: 0 };
            let idle = 0;
            this.located.forEach((u) => {
                if (u.status !== STATUS_ACTIVE) idle++;
                else if (u.role in counts) counts[u.role]++;
            });
            const items = Object.entries(ROLE_COLORS).map(([key, r]) => ({ key, label: `${r.label} aktif`, color: r.color, count: counts[key], ring: false }));
            items.push({ key: 'idle', label: `Tidak aktif (> ${this.activeMinutes} mnt)`, color: IDLE_COLOR, count: idle, ring: false });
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
        /** "baru saja" / "x menit lalu" / "x jam lalu" / "x hari lalu" (dari minutes_ago server). */
        agoLabel(u) {
            const m = u.minutes_ago;
            if (m === null || m === undefined) return '';
            if (m < 1) return 'baru saja';
            if (m < 60) return `${m} menit lalu`;
            if (m < 1440) return `${Math.floor(m / 60)} jam lalu`;
            return `${Math.floor(m / 1440)} hari lalu`;
        },
        statusLabel(u) { return u.status === STATUS_ACTIVE ? 'Aktif' : 'Tidak aktif'; },
        statusClass(u) {
            return u.status === STATUS_ACTIVE ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400';
        },
        number(n) { return Number(n).toLocaleString('id-ID'); },

        // ------------------------------------------------------------------
        // Siklus hidup
        // ------------------------------------------------------------------
        async init() {
            for (const key of ['role', 'area', 'periode']) this.$watch(`filters.${key}`, () => this.reload());
            this.$watch('filters.q', () => { this.syncUrl(); fittedOnce = false; this.renderMarkers(); });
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
            map.on('popupclose', () => { popupUserId = null; popup = null; });
            stopResize = watchResize(map, el);
            this.ready = true;

            await dataPromise;
            this.renderMarkers();

            // Satu listener untuk seumur komponen: tab tersembunyi -> polling berhenti;
            // tampil lagi -> segarkan sekali lalu polling lanjut.
            onVisibility = () => {
                if (document.hidden) {
                    this.stopPolling();
                } else {
                    this.refresh();
                    this.startPolling();
                }
            };
            document.addEventListener('visibilitychange', onVisibility);
            if (!document.hidden) this.startPolling();
        },

        destroy() {
            this.stopPolling();
            if (onVisibility) document.removeEventListener('visibilitychange', onVisibility);
            onVisibility = null;
            stopResize();
            map?.remove();
            map = null;
        },

        /** Mulai interval polling; interval lama selalu dihentikan dulu (tidak pernah ganda). */
        startPolling() {
            const seconds = Number(config.refreshSeconds) || 60;
            this.stopPolling();
            timer = setInterval(() => this.refresh(), seconds * 1000);
            this.polling = true;
        },

        stopPolling() {
            if (timer) clearInterval(timer);
            timer = null;
            this.polling = false;
        },

        /** Dari <x-filter-bar client> (event 'filter-bar:change'); watcher yang memuat ulang. */
        applyFilters(detail = {}) {
            for (const key of ['q', 'role', 'area', 'periode']) {
                if (key in detail) this.filters[key] = String(detail[key] ?? '');
            }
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
                if (seq !== fetchSeq) return false;
                this.users = Array.isArray(json.data) ? json.data : [];
                this.meta = json.meta ?? null;
                this.loadError = '';
                this.lastUpdated = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
            } catch (e) {
                // Gagal saat refresh otomatis: data lama tetap tampil.
                if (seq === fetchSeq && !silent) this.loadError = 'Data lokasi pengguna gagal dimuat. Coba lagi.';
            } finally {
                if (seq === fetchSeq) { this.loading = false; this.refreshing = false; }
            }

            return seq === fetchSeq;
        },

        async refresh() {
            if (this.loading || this.refreshing) return;
            if (await this.fetchUsers({ silent: true })) this.renderMarkers();
        },

        async reload() {
            this.syncUrl();
            fittedOnce = false;
            if (await this.fetchUsers()) this.renderMarkers();
        },

        syncUrl() {
            const params = new URLSearchParams();
            if (this.filters.q.trim()) params.set('q', this.filters.q.trim());
            if (this.filters.role) params.set('role', this.filters.role);
            if (this.filters.area) params.set('area', this.filters.area);
            if (this.filters.periode && this.filters.periode !== 'today') params.set('periode', this.filters.periode);
            const qs = params.toString();
            history.replaceState(null, '', location.pathname + (qs ? `?${qs}` : ''));
        },

        // ------------------------------------------------------------------
        // Marker
        // ------------------------------------------------------------------
        colorFor(u) {
            if (u.status !== STATUS_ACTIVE) return IDLE_COLOR;
            return ROLE_COLORS[u.role]?.color ?? FALLBACK_COLOR;
        },

        iconKey(u) { return `${this.colorFor(u)}|${u.is_today ? 1 : 0}|${u.in_visit ? 1 : 0}`; },

        iconFor(u) {
            return dotIcon(L, this.colorFor(u), { inactive: !u.is_today, active: u.in_visit });
        },

        /**
         * Sinkronkan marker dengan data: marker pengguna yang sudah ada dipindah (setLatLng) dan
         * ikonnya diganti hanya bila berubah; pengguna baru ditambah; yang hilang dihapus.
         * Popup yang terbuka tetap terbuka dan isinya diperbarui.
         */
        renderMarkers() {
            if (!map || !cluster) return;
            const seen = new Set();
            const added = [];

            for (const u of this.located) {
                if (!Number.isFinite(u.latitude) || !Number.isFinite(u.longitude)) continue;
                seen.add(u.id);
                const key = this.iconKey(u);
                const entry = markers.get(u.id);

                if (entry) {
                    const pos = entry.marker.getLatLng();
                    if (pos.lat !== u.latitude || pos.lng !== u.longitude) entry.marker.setLatLng([u.latitude, u.longitude]);
                    if (entry.key !== key) { entry.marker.setIcon(this.iconFor(u)); entry.key = key; }
                    continue;
                }

                const marker = L.marker([u.latitude, u.longitude], {
                    icon: this.iconFor(u),
                    title: u.name,
                    keyboard: true,
                    riseOnHover: true,
                });
                marker.on('click', () => this.openPopup(u.id));
                markers.set(u.id, { marker, key });
                added.push(marker);
            }

            const removed = [];
            for (const [id, entry] of markers) {
                if (!seen.has(id)) { removed.push(entry.marker); markers.delete(id); }
            }
            if (removed.length) cluster.removeLayers(removed);
            if (added.length) cluster.addLayers(added);

            if (popupUserId !== null) {
                const u = this.users.find((x) => x.id === popupUserId);
                const entry = markers.get(popupUserId);
                if (u && entry && popup) {
                    popup.setLatLng(entry.marker.getLatLng()).setContent(this.popupHtml(u));
                } else {
                    map.closePopup();
                }
            }

            if (!fittedOnce) { this.fitAll(); fittedOnce = true; }
        },

        /** Jumlah marker di layer (untuk uji / debug: harus sama dengan located.length). */
        markerCount() { return cluster ? cluster.getLayers().length : 0; },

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
                    <div class="mt-1 text-xs font-bold ${this.statusClass(u)}">${escapeHtml(this.statusLabel(u))}</div>
                    <div class="mt-1.5 text-xs text-slate-700 dark:text-slate-300">${escapeHtml(u.source_label)}</div>
                    <div class="text-xs tabular-nums text-slate-500 dark:text-slate-400">${escapeHtml(this.agoLabel(u))} · ${escapeHtml(this.whenLabel(u))}</div>
                    ${visit}
                    <div class="mt-2 text-xs"><a href="${gmaps}" target="_blank" rel="noopener" class="${link}">Buka di Google Maps</a>${visitLink}</div>
                </div>`;
        },

        openPopup(id, { pan = true } = {}) {
            const u = this.users.find((x) => x.id === id);
            const m = markers.get(id)?.marker;
            if (!u || !m || !map) return;
            cluster.zoomToShowLayer(m, () => {
                popup = L.popup({ maxWidth: 280, autoPan: pan, autoPanPadding: [24, 24] })
                    .setLatLng(m.getLatLng())
                    .setContent(this.popupHtml(u));
                popup.openOn(map);
                popupUserId = id; // setelah openOn: openOn menutup popup lama (popupclose mengosongkan id)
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
