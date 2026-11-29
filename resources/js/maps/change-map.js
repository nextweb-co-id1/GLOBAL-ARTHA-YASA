/**
 * Alpine.data('changeMap'): peta kecil dua titik (lokasi lama & baru) di detail pengajuan
 * perubahan outlet (Approval master & detail pengajuan ASM).
 *
 * Memakai pemuat & helper peta bersama (./leaflet.js). Objek Leaflet disimpan di closure,
 * BUKAN di state Alpine (proxy reaktif merusak objek Leaflet). Selama Leaflet belum siap
 * (atau gagal dimuat), isi fallback di dalam elemen (mis. iframe Google Maps) tetap tampil.
 *
 * config: { old: {lat, lng} | null, new: {lat, lng} | null }
 */
import { DETAIL_ZOOM, loadLeaflet, addTiles, dotIcon, watchResize, parseCoord } from './leaflet';

const OLD_COLOR = '#94a3b8'; // slate-400
const NEW_COLOR = '#1d4ed8'; // blue-700

const point = (p) => {
    const lat = parseCoord(p?.lat, 90);
    const lng = parseCoord(p?.lng, 180);

    return lat !== null && lng !== null ? [lat, lng] : null;
};

export default (config) => {
    let map = null;
    let stopResize = () => {};

    return {
        ready: false,

        async init() {
            const oldPoint = point(config.old);
            const newPoint = point(config.new);
            if (!newPoint && !oldPoint) return;

            try {
                const L = await loadLeaflet();
                map = L.map(this.$refs.map, { scrollWheelZoom: false });
                addTiles(L, map);

                const points = [];
                if (oldPoint) {
                    L.marker(oldPoint, { icon: dotIcon(L, OLD_COLOR), title: 'Lokasi lama', keyboard: false })
                        .addTo(map).bindTooltip('Lokasi lama');
                    points.push(oldPoint);
                }
                if (newPoint) {
                    L.marker(newPoint, { icon: dotIcon(L, NEW_COLOR, { active: true }), title: 'Lokasi baru', keyboard: false })
                        .addTo(map).bindTooltip('Lokasi baru');
                    points.push(newPoint);
                }
                if (oldPoint && newPoint) {
                    L.polyline([oldPoint, newPoint], { color: OLD_COLOR, weight: 2, dashArray: '4 6' }).addTo(map);
                }

                points.length > 1
                    ? map.fitBounds(L.latLngBounds(points), { padding: [32, 32], maxZoom: DETAIL_ZOOM })
                    : map.setView(points[0], DETAIL_ZOOM);

                this.ready = true;
                this.$nextTick(() => map.invalidateSize());
                stopResize = watchResize(map, this.$refs.map);
            } catch (e) {
                this.ready = false; // fallback tetap tampil
            }
        },

        destroy() {
            stopResize();
            map?.remove();
            map = null;
        },
    };
};
