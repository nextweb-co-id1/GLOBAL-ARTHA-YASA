<?php

/*
|--------------------------------------------------------------------------
| Check-In & Visit Outlet
|--------------------------------------------------------------------------
| Aturan kunjungan (dibaca App\Services\VisitService, berlaku untuk semua role).
| Semua nilai bisa di-override lewat .env.
*/

return [
    // Check-in ditolak bila posisi lebih jauh dari ini (meter) dari titik outlet.
    'max_distance_meters' => (int) env('VISIT_MAX_DISTANCE_METERS', 100),

    // Check-in ditolak bila akurasi GPS lebih buruk (angka lebih besar) dari ini (meter).
    'max_gps_accuracy_meters' => (int) env('VISIT_MAX_GPS_ACCURACY_METERS', 100),

    // Outlet tanpa koordinat boleh check-in (kunjungan ditandai no_outlet_location).
    'allow_without_outlet_location' => (bool) env('VISIT_ALLOW_WITHOUT_OUTLET_LOCATION', true),

    // Di luar radius tetap boleh check-in tetapi ditandai outside_radius (default: ditolak).
    'allow_outside_radius' => (bool) env('VISIT_ALLOW_OUTSIDE_RADIUS', false),

    // Boleh kunjungan tanpa task (tidak ada task dijadwalkan untuk outlet itu hari ini).
    'allow_unplanned' => (bool) env('VISIT_ALLOW_UNPLANNED', true),

    // Kompresi foto di browser sebelum dikirim.
    'photo_max_width' => (int) env('VISIT_PHOTO_MAX_WIDTH', 1280),
    'photo_quality' => (float) env('VISIT_PHOTO_QUALITY', 0.8),

    // Batas server: ukuran foto (KB) & jumlah foto tambahan saat laporan.
    'photo_max_kb' => 5120,
    'max_extra_photos' => 3,

    // Disk privat (storage/app/private); foto hanya lewat route terproteksi.
    'disk' => 'local',

    // MODE TESTING: GPS dummy. Bila true (dan APP_ENV=local), browser tidak memakai GPS asli:
    // di halaman check-in posisi = titik outlet, di halaman lain = titik default di bawah.
    // Hanya untuk uji coba di laptop. JANGAN dinyalakan di server produksi.
    'gps_dummy' => (bool) env('GPS_DUMMY', false),
    'gps_dummy_lat' => (float) env('GPS_DUMMY_LAT', -7.4726),
    'gps_dummy_lng' => (float) env('GPS_DUMMY_LNG', 112.4381),
];
