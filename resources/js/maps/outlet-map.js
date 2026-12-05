/**
 * Alpine.data('taggingMap'): halaman Tagging Map (master).
 *
 * Objek Leaflet (map, cluster, marker) sengaja disimpan di closure, BUKAN di state Alpine:
 * proxy reaktif Alpine merusak objek Leaflet. State Alpine hanya berisi data biasa.
 *
 * config: { endpoint, locationUrl ('.../outlets/__ID__/location'), filters: {q, area, status, aktif} }
 *
 * Filter: lewat x-model (ASM/Sales) atau <x-filter-bar client> (master) yang memicu event
 * 'filter-bar:change' -> applyFilters(). Keduanya mengubah this.filters; watcher memuat ulang data,
 * menyimpan filter ke URL, lalu menyesuaikan zoom ke semua marker (fitBounds).
 *
 * Mode PENGAJUAN (Tagging Map ASM): config.requestUrl ('.../outlets/__ID__/location-request').
 * Titik tidak disimpan langsung tetapi diajukan ke Approval master (POST + alasan opsional);
 * outlet dengan pengajuan lokasi pending punya marker kedua (lingkaran putus-putus amber) dan
 * garis tipis ke titik lama. Tanpa requestUrl (master) perilaku tidak berubah.
 */
import {
    DEFAULT_CENTER, DEFAULT_ZOOM, DETAIL_ZOOM, STATUS, INACTIVE_COLOR,
    loadLeafletWithCluster, addTiles, dotIcon, clusterIcon, watchResize,
    fixed7, escapeHtml, geoErrorMessage,
} from './leaflet';

const hasLocation = (o) => o.latitude !== null && o.longitude !== null;
const PENDING_COLOR = '#d97706'; // amber-600: titik yang diajukan (mode pengajuan)

export default (config) => {
    let L = null;
    let map = null;
    let cluster = null;
    let markers = new Map(); // id -> marker
    let tempMarker = null; // marker mode tagging
    let meMarker = null; // titik "Lokasi saya"
    let stopResize = () => {};
    let toastTimer = null;
    let fetchSeq = 0;
    let popupOutletId = null; // outlet yang popup-nya sedang dibuka
    let pendingLayer = null; // mode pengajuan: marker titik yang diajukan + garis ke titik lama
    let pendingMarkers = new Map(); // id -> marker pengajuan
    const requestMode = !!config.requestUrl;

    return {
        filters: { q: '', area: '', status: '', aktif: 'aktif', ...config.filters },
        outlets: [],
        loading: true,
        loadError: '',
        ready: false,
        listTab: 'mapped', // 'mapped' | 'unmapped'
        mobileTab: 'map', // 'map' | 'list' (di bawah lg)
        showFilters: false, // panel filter di bawah lg (tombol "Filter")
        tagging: null, // { id, name, mode: 'new'|'move', lat, lng, saving, error }
        locating: false,
        toast: { show: false, text: '', type: 'success' },
        requestMode,

        // ------------------------------------------------------------------
        // Data turunan
        // ------------------------------------------------------------------
        get filtered() {
            const q = this.filters.q.trim().toLowerCase();
            if (!q) return this.outlets;

            return this.outlets.filter((o) => [o.name, o.code, o.address]
                .some((v) => String(v ?? '').toLowerCase().includes(q)));
        },
        get mapped() { return this.filtered.filter(hasLocation); },
        /** Jumlah filter yang tidak bernilai bawaan (badge tombol "Filter" di mobile). */
        get activeFilterCount() {
            const f = this.filters;
            return [f.q.trim() !== '', f.area !== '', f.status !== '', f.aktif !== 'aktif'].filter(Boolean).length;
        },
        /** Pesan di atas peta bila tidak ada marker (area tanpa outlet / outlet belum bertitik). */
        get emptyMessage() {
            if (this.loading || this.loadError || this.mapped.length > 0) return '';
            if (this.filtered.length === 0) return 'Tidak ada outlet untuk filter ini.';
            return `${this.number(this.unmapped.length)} outlet belum punya titik lokasi.`;
        },
        get unmapped() { return this.filtered.filter((o) => !hasLocation(o)); },
        get legend() {
            const counts = { belum_order: 0, noo: 0, roo: 0 };
            this.mapped.forEach((o) => { if (o.order_status in counts) counts[o.order_status]++; });

            const items = Object.entries(STATUS).map(([key, s]) => ({ key, label: s.label, color: s.color, count: counts[key] }));
            if (requestMode) items.push({ key: 'pending', label: 'Menunggu approval', color: PENDING_COLOR, count: this.pendingCount, dashed: true });

            return items;
        },
        /** Mode pengajuan: outlet (hasil cari) yang punya pengajuan pending. */
        get pendingCount() { return this.filtered.filter((o) => o.pending).length; },
        statusLabel(o) { return STATUS[o.order_status]?.label ?? '-'; },
        statusClass(o) { return STATUS[o.order_status]?.text ?? ''; },
        subtitle(o) { return [o.code, o.area].filter(Boolean).join(' · '); },
        number(n) { return Number(n).toLocaleString('id-ID'); },

        // ------------------------------------------------------------------
        // Siklus hidup
        // ------------------------------------------------------------------
        async init() {
            this.$watch('filters.area', () => this.reload());
            this.$watch('filters.status', () => this.reload());
            this.$watch('filters.aktif', () => this.reload());
            this.$watch('filters.q', () => { this.syncUrl(); this.renderMarkers({ fit: true }); });
            // Ganti tab mobile ke peta: ukuran container berubah dari 0 -> tampil.
            this.$watch('mobileTab', (tab) => { if (tab === 'map') this.$nextTick(() => map?.invalidateSize()); });

            const dataPromise = this.fetchOutlets();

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
                maxClusterRadius: 50,
                iconCreateFunction: (c) => clusterIcon(L, c),
            });
            map.addLayer(cluster);

            map.on('click', (e) => { if (this.tagging) this.setPoint(e.latlng); });
            map.on('popupopen', (e) => this.bindPopup(e.popup));
            stopResize = watchResize(map, el);
            this.ready = true;

            await dataPromise;
            this.renderMarkers({ fit: true });
        },

        destroy() {
            stopResize();
            map?.remove();
            map = null;
        },

        // ------------------------------------------------------------------
        // Data
        // ------------------------------------------------------------------
        /** Dari <x-filter-bar client> (event 'filter-bar:change'); watcher yang memuat ulang. */
        applyFilters(detail = {}) {
            for (const key of ['q', 'area', 'status', 'aktif']) {
                if (key in detail) this.filters[key] = String(detail[key] ?? '');
            }
        },

        /** @returns {Promise<boolean>} false bila respons sudah digantikan permintaan yang lebih baru. */
        async fetchOutlets() {
            const seq = ++fetchSeq;
            this.loading = true;
            this.loadError = '';
            const params = new URLSearchParams();
            for (const key of ['area', 'status', 'aktif']) if (this.filters[key]) params.set(key, this.filters[key]);

            try {
                const res = await fetch(`${config.endpoint}?${params}`, { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(res.status);
                const json = await res.json();
                if (seq !== fetchSeq) return false; // respons lama, abaikan
                this.outlets = Array.isArray(json.data) ? json.data : [];
            } catch (e) {
                if (seq === fetchSeq) this.loadError = 'Data outlet gagal dimuat. Coba lagi.';
            } finally {
                if (seq === fetchSeq) this.loading = false;
            }

            return seq === fetchSeq;
        },

        async reload() {
            this.cancelTagging();
            this.syncUrl();
            // Hanya permintaan terakhir yang menggambar marker & mengatur zoom.
            if (await this.fetchOutlets()) this.renderMarkers({ fit: true });
        },

        /** Filter tersimpan di URL (bisa di-bookmark), tanpa memuat ulang halaman. */
        syncUrl() {
            const params = new URLSearchParams(location.search);
            for (const key of ['q', 'area', 'status', 'aktif']) params.delete(key);
            if (this.filters.q.trim()) params.set('q', this.filters.q.trim());
            if (this.filters.area) params.set('area', this.filters.area);
            if (this.filters.status) params.set('status', this.filters.status);
            if (this.filters.aktif !== 'aktif') params.set('aktif', this.filters.aktif || 'semua');
            const qs = params.toString();
            history.replaceState(null, '', location.pathname + (qs ? `?${qs}` : ''));
        },

        // ------------------------------------------------------------------
        // Marker
        // ------------------------------------------------------------------
        iconFor(o, active = false) {
            const color = o.is_active ? (STATUS[o.order_status]?.color ?? INACTIVE_COLOR) : INACTIVE_COLOR;

            return dotIcon(L, color, { inactive: !o.is_active, active });
        },

        renderMarkers({ fit = false } = {}) {
            if (!map || !cluster) return;
            map.closePopup();
            cluster.clearLayers();
            markers = new Map();

            const layers = [];
            for (const o of this.mapped) {
                if (!Number.isFinite(o.latitude) || !Number.isFinite(o.longitude)) continue;
                // Outlet yang sedang dipindahkan diwakili marker sementara (bisa digeser).
                if (this.tagging?.mode === 'move' && this.tagging.id === o.id) continue;
                const m = L.marker([o.latitude, o.longitude], {
                    icon: this.iconFor(o),
                    title: o.name,
                    keyboard: true,
                    riseOnHover: true,
                });
                m.on('click', () => this.openPopup(o.id));
                markers.set(o.id, m);
                layers.push(m);
            }
            cluster.addLayers(layers);
            this.renderPending();

            if (fit) this.fitAll();
        },

        /** Jumlah marker outlet di layer (untuk uji / debug: harus sama dengan jumlah outlet bertitik). */
        markerCount() { return cluster ? cluster.getLayers().length : 0; },

        /** Mode pengajuan: lingkaran putus-putus amber di titik yang diajukan + garis ke titik lama. */
        renderPending() {
            if (!requestMode || !map) return;
            if (!pendingLayer) pendingLayer = L.layerGroup().addTo(map);
            pendingLayer.clearLayers();
            pendingMarkers = new Map();

            for (const o of this.filtered) {
                const p = o.pending_location;
                if (!p) continue;
                if (hasLocation(o)) {
                    L.polyline([[o.latitude, o.longitude], [p.lat, p.lng]], { color: PENDING_COLOR, weight: 1.5, opacity: 0.8, dashArray: '4 4', interactive: false })
                        .addTo(pendingLayer);
                }
                const m = L.circleMarker([p.lat, p.lng], {
                    radius: 9, color: PENDING_COLOR, weight: 2, dashArray: '3 3', fillColor: PENDING_COLOR, fillOpacity: 0.15,
                }).bindTooltip(`Titik diajukan: ${escapeHtml(o.name)}`);
                m.on('click', () => this.openPopup(o.id));
                m.addTo(pendingLayer);
                pendingMarkers.set(o.id, m);
            }
        },

        fitAll() {
            if (!map) return;
            let bounds = markers.size ? cluster.getBounds() : null;
            if (requestMode && pendingMarkers.size) {
                const pts = [...pendingMarkers.values()].map((m) => m.getLatLng());
                bounds = bounds?.isValid() ? bounds.extend(L.latLngBounds(pts)) : L.latLngBounds(pts);
            }
            if (bounds?.isValid()) {
                map.fitBounds(bounds, { padding: [40, 40], maxZoom: DETAIL_ZOOM });
            } else {
                map.setView(DEFAULT_CENTER, DEFAULT_ZOOM);
            }
        },

        popupHtml(o) {
            const status = STATUS[o.order_status];
            const owner = [o.owner_name, o.phone].filter(Boolean).map(escapeHtml).join(' · ');
            const gmaps = `https://www.google.com/maps?q=${encodeURIComponent(`${o.latitude},${o.longitude}`)}`;
            const link = 'font-semibold text-blue-700 hover:underline dark:text-blue-400';

            // <div>, bukan <p>: CSS Leaflet memberi margin besar pada <p> di dalam popup.
            return `
                <div class="min-w-[200px] max-w-[260px] text-sm">
                    <div class="font-semibold text-slate-900 dark:text-slate-100">${escapeHtml(o.name)}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">${escapeHtml(this.subtitle(o))}</div>
                    <div class="mt-1 text-xs font-bold ${status?.text ?? ''}">${escapeHtml(status?.label ?? '-')}${o.is_active ? '' : ' <span class="font-normal text-red-700 dark:text-red-400">· Nonaktif</span>'}</div>
                    ${owner ? `<div class="mt-2 text-xs text-slate-700 dark:text-slate-300">${owner}</div>` : ''}
                    ${o.address ? `<div class="mt-1 text-xs text-slate-500 dark:text-slate-400">${escapeHtml(o.address)}</div>` : ''}
                    ${requestMode ? this.requestStatusHtml(o) : ''}
                    <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs">
                        ${o.url ? `<a href="${escapeHtml(o.url)}" class="${link}">Detail</a>` : ''}
                        ${this.canMove(o) ? `<button type="button" data-action="move" class="${link}">${requestMode ? (hasLocation(o) ? 'Ajukan pindah titik' : 'Tandai lokasi') : 'Pindahkan titik'}</button>` : ''}
                        ${hasLocation(o) ? `<a href="${gmaps}" target="_blank" rel="noopener" class="${link}">Google Maps</a>` : ''}
                    </div>
                </div>`;
        },

        /** Master: selalu bisa memindahkan titik. Mode pengajuan: tidak bila ada pengajuan pending. */
        canMove(o) {
            return !requestMode || !o.pending;
        },

        /** Mode pengajuan: status pengajuan / penolakan terakhir di popup. */
        requestStatusHtml(o) {
            if (o.pending) {
                const when = o.pending_location?.submitted_at ? ` (diajukan ${escapeHtml(o.pending_location.submitted_at)})` : '';
                return `<div class="mt-2 text-xs font-semibold text-amber-700 dark:text-amber-400">Menunggu persetujuan Master${when}</div>`;
            }
            if (o.rejected_note) {
                return `<div class="mt-2 text-xs text-red-700 dark:text-red-400">Pengajuan lokasi terakhir ditolak: ${escapeHtml(o.rejected_note)}</div>`;
            }
            return '';
        },

        openPopup(id) {
            if (this.tagging || !map) return; // mode tagging: klik marker tidak membuka popup
            const o = this.outlets.find((x) => x.id === id);
            const m = markers.get(id);
            if (o && !m && pendingMarkers.has(id)) {
                // Outlet belum punya titik, tetapi ada titik yang diajukan: popup di titik pengajuan.
                const latlng = pendingMarkers.get(id).getLatLng();
                map.setView(latlng, Math.max(map.getZoom(), DETAIL_ZOOM - 1));
                popupOutletId = id;
                L.popup({ maxWidth: 280, autoPanPadding: [24, 24] }).setLatLng(latlng).setContent(this.popupHtml(o)).openOn(map);
                return;
            }
            if (!o || !m) return;

            cluster.zoomToShowLayer(m, () => {
                popupOutletId = id; // diisi sebelum openOn: event popupopen terpicu di dalamnya
                L.popup({ maxWidth: 280, autoPanPadding: [24, 24] })
                    .setLatLng(m.getLatLng())
                    .setContent(this.popupHtml(o))
                    .openOn(map);
            });
        },

        bindPopup(popup) {
            const id = popupOutletId;
            popup.getElement()?.querySelector('[data-action="move"]')
                ?.addEventListener('click', () => this.startTagging(id));
        },

        /** Klik item daftar "Di peta": zoom ke marker & buka popup. */
        focusOutlet(id) {
            if (this.tagging) return;
            const go = () => this.openPopup(id);
            if (this.mobileTab !== 'map') {
                this.mobileTab = 'map';
                this.$nextTick(() => { map?.invalidateSize(); go(); });
            } else {
                go();
            }
        },

        // ------------------------------------------------------------------
        // Mode tagging
        // ------------------------------------------------------------------
        startTagging(id) {
            const o = this.outlets.find((x) => x.id === id);
            if (!o || !map) return;
            if (!this.canMove(o)) {
                this.showToast('Masih ada pengajuan yang menunggu persetujuan Master.', 'error');
                return;
            }
            this.cancelTagging();
            map.closePopup();

            const move = hasLocation(o);
            this.tagging = { id, name: o.name, mode: move ? 'move' : 'new', lat: null, lng: null, saving: false, error: '', reason: '', lastVisit: o.last_visit_location ?? null };
            this.mobileTab = 'map';

            if (move) {
                this.renderMarkers(); // sembunyikan marker aslinya dari cluster
                this.placeTempMarker(L.latLng(o.latitude, o.longitude), o);
                map.setView([o.latitude, o.longitude], Math.max(map.getZoom(), DETAIL_ZOOM));
            }
            this.$nextTick(() => map?.invalidateSize());
            this.$focusSafely(() => this.$refs.taggingCancel);
        },

        placeTempMarker(latlng, o) {
            if (tempMarker) {
                tempMarker.setLatLng(latlng);
                return;
            }
            tempMarker = L.marker(latlng, { draggable: true, icon: this.iconFor(o, true), zIndexOffset: 1000, keyboard: false });
            tempMarker.on('dragend', () => this.setPoint(tempMarker.getLatLng()));
            tempMarker.addTo(map);
        },

        setPoint(latlng) {
            if (!this.tagging) return;
            const o = this.outlets.find((x) => x.id === this.tagging.id);
            if (!o) return;
            const wrapped = latlng.wrap();
            this.placeTempMarker(wrapped, o);
            this.tagging.lat = Number(fixed7(wrapped.lat));
            this.tagging.lng = Number(fixed7(wrapped.lng));
            this.tagging.error = '';
        },

        cancelTagging() {
            if (!this.tagging) return;
            const wasMove = this.tagging.mode === 'move';
            if (tempMarker) { tempMarker.remove(); tempMarker = null; }
            this.tagging = null;
            if (wasMove) this.renderMarkers();
        },

        /** Mode pengajuan: pakai titik check-in kunjungan selesai terakhir. */
        useLastVisit() {
            const v = this.tagging?.lastVisit;
            if (!v || !map) return;
            const latlng = L.latLng(v.lat, v.lng);
            this.setPoint(latlng);
            map.setView(latlng, Math.max(map.getZoom(), DETAIL_ZOOM));
        },

        async saveLocation() {
            const t = this.tagging;
            if (!t || t.lat === null || t.saving) return;
            t.saving = true;
            t.error = '';

            try {
                const url = requestMode ? config.requestUrl.replace('__ID__', t.id) : config.locationUrl.replace('__ID__', t.id);
                const res = await fetch(url, {
                    method: requestMode ? 'POST' : 'PATCH',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(requestMode
                        ? { latitude: t.lat, longitude: t.lng, reason: t.reason || null }
                        : { latitude: t.lat, longitude: t.lng }),
                });
                const json = await res.json().catch(() => ({}));

                if (!res.ok) {
                    const first = json.errors ? Object.values(json.errors)[0]?.[0] : null;
                    t.error = first
                        ?? (res.status === 419 ? 'Sesi habis. Muat ulang halaman lalu coba lagi.'
                            : (requestMode ? 'Lokasi gagal diajukan. Coba lagi.' : 'Lokasi gagal disimpan. Coba lagi.'));
                    t.saving = false;
                    return;
                }

                const index = this.outlets.findIndex((x) => x.id === t.id);
                if (index !== -1) this.outlets[index] = { ...this.outlets[index], ...json.data };
                if (tempMarker) { tempMarker.remove(); tempMarker = null; }
                this.tagging = null;
                // Mode pengajuan: titik outlet belum berubah, jadi tab daftar tetap.
                if (!requestMode) this.listTab = 'mapped';
                this.renderMarkers();
                this.showToast(json.message ?? (requestMode ? 'Lokasi diajukan.' : 'Lokasi tersimpan.'));
            } catch (e) {
                t.error = requestMode ? 'Lokasi gagal diajukan. Periksa koneksi lalu coba lagi.' : 'Lokasi gagal disimpan. Periksa koneksi lalu coba lagi.';
                t.saving = false;
            }
        },

        // ------------------------------------------------------------------
        // Kontrol peta
        // ------------------------------------------------------------------
        locateMe() {
            if (!map || this.locating) return;
            if (!('geolocation' in navigator)) {
                this.showToast(geoErrorMessage(null), 'error');
                return;
            }
            this.locating = true;
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.locating = false;
                    const latlng = [pos.coords.latitude, pos.coords.longitude];
                    if (!meMarker) {
                        meMarker = L.circleMarker(latlng, { radius: 8, color: '#ffffff', weight: 2, fillColor: '#1d4ed8', fillOpacity: 1 })
                            .bindTooltip('Lokasi saya');
                        meMarker.addTo(map);
                    } else {
                        meMarker.setLatLng(latlng);
                    }
                    map.setView(latlng, Math.max(map.getZoom(), 16));
                },
                (err) => {
                    this.locating = false;
                    this.showToast(geoErrorMessage(err), 'error');
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
            );
        },

        showToast(text, type = 'success') {
            this.toast = { show: true, text, type };
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => { this.toast.show = false; }, 3500);
        },
    };
};
