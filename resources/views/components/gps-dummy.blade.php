{{--
    MODE TESTING: GPS dummy (config visits.gps_dummy, hanya APP_ENV=local).
    Mengganti navigator.geolocation dengan posisi palsu berakurasi 10 m:
      - bila di halaman ada elemen [data-gps-dummy-lat][data-gps-dummy-lng] (mis. form check-in
        outlet), posisi = titik itu (jadi selalu dalam radius outlet);
      - selain itu posisi = titik default (GPS_DUMMY_LAT / GPS_DUMMY_LNG).
    Dipasang di <head> sebelum skrip aplikasi, jadi semua halaman (absensi, check-in, peta) ikut.
--}}
@if (config('visits.gps_dummy') && app()->environment('local'))
    <script>
        (function () {
            var fallback = { lat: @js(config('visits.gps_dummy_lat')), lng: @js(config('visits.gps_dummy_lng')) };
            function target() {
                var el = document.querySelector('[data-gps-dummy-lat][data-gps-dummy-lng]');
                var lat = el ? parseFloat(el.getAttribute('data-gps-dummy-lat')) : NaN;
                var lng = el ? parseFloat(el.getAttribute('data-gps-dummy-lng')) : NaN;
                return isNaN(lat) || isNaN(lng) ? fallback : { lat: lat, lng: lng };
            }
            function position() {
                var t = target();
                return { coords: { latitude: t.lat, longitude: t.lng, accuracy: 10, altitude: null, altitudeAccuracy: null, heading: null, speed: null }, timestamp: Date.now() };
            }
            var timers = {}, nextId = 1;
            var fake = {
                getCurrentPosition: function (ok) { setTimeout(function () { ok(position()); }, 300); },
                watchPosition: function (ok) {
                    var id = nextId++;
                    timers[id] = setTimeout(function () { ok(position()); }, 300);
                    return id;
                },
                clearWatch: function (id) { clearTimeout(timers[id]); delete timers[id]; },
            };
            try {
                Object.defineProperty(navigator, 'geolocation', { value: fake, configurable: true });
            } catch (e) {
                navigator.geolocation.getCurrentPosition = fake.getCurrentPosition;
                navigator.geolocation.watchPosition = fake.watchPosition;
                navigator.geolocation.clearWatch = fake.clearWatch;
            }
            window.__GPS_DUMMY__ = true;

            // Penanda di layar supaya tidak lupa dimatikan.
            document.addEventListener('DOMContentLoaded', function () {
                var badge = document.createElement('div');
                badge.setAttribute('role', 'status');
                badge.setAttribute('data-testid', 'gps-dummy-badge');
                badge.textContent = 'GPS DUMMY (mode testing)';
                badge.style.cssText = 'position:fixed;left:50%;top:4px;transform:translateX(-50%);z-index:60;padding:2px 10px;border-radius:9999px;background:#b45309;color:#fff;font:600 11px/18px Inter,system-ui,sans-serif;pointer-events:none;opacity:.92';
                document.body.appendChild(badge);
            });
        })();
    </script>
@endif
