/**
 * Komponen peta Alpine. Leaflet sendiri dimuat lazy (lihat ./leaflet.js), jadi mendaftarkan
 * komponen di sini tidak menambah ukuran bundle halaman yang tidak memakai peta.
 */
import taggingMap from './outlet-map';
import locationPicker from './location-picker';
import scheduleMap from './schedule-map';
import liveLocationMap from './live-location-map';
import changeMap from './change-map';

export function registerMaps(Alpine) {
    Alpine.data('taggingMap', taggingMap);
    Alpine.data('locationPicker', locationPicker);
    Alpine.data('scheduleMap', scheduleMap);
    Alpine.data('liveLocationMap', liveLocationMap);
    Alpine.data('changeMap', changeMap);
}
