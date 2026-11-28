<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Panel Master — modul tambahan
|--------------------------------------------------------------------------
| Halaman Master di luar grup master utama (routes/web.php). Satu file per modul di
| routes/master/*.php, dimuat di dalam grup ini (prefix /master, nama route "master.").
*/

Route::prefix('master')
    ->name('master.')
    ->middleware(['auth', 'role:master'])
    ->group(function () {
        require __DIR__.'/master/reports-extra.php';
        require __DIR__.'/master/live-locations.php';
    });
