<?php

use App\Http\Controllers\Master\LiveLocationController;
use Illuminate\Support\Facades\Route;

// Tagging Map > Sharelive Pengguna: lokasi terakhir semua ASM & Sales aktif (dimuat di dalam
// grup master: prefix /master, nama "master.", middleware auth + role:master).
Route::get('/tagging-map/live', [LiveLocationController::class, 'index'])->name('tagging-map.live');
Route::get('/tagging-map/live/data', [LiveLocationController::class, 'data'])->name('tagging-map.live-data');
