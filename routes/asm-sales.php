<?php

use App\Http\Controllers\Asm\SalesLeaveController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Panel ASM — modul tambahan
|--------------------------------------------------------------------------
| Halaman ASM di luar grup ASM utama (routes/web.php). Satu file per modul di routes/asm/*.php,
| dimuat di dalam grup ini (prefix /asm, nama route "asm.").
*/

Route::prefix('asm')
    ->name('asm.')
    ->middleware(['auth', 'role:asm'])
    ->group(function () {
        // Keputusan cuti/sakit/izin Sales (jenis "cuti" di kotak masuk Approval ASM).
        Route::get('/sales-leaves/{leave}', [SalesLeaveController::class, 'show'])->whereNumber('leave')->name('sales-leaves.show');
        Route::post('/sales-leaves/{leave}/approve', [SalesLeaveController::class, 'approve'])->whereNumber('leave')->name('sales-leaves.approve');
        Route::post('/sales-leaves/{leave}/reject', [SalesLeaveController::class, 'reject'])->whereNumber('leave')->name('sales-leaves.reject');

        require __DIR__.'/asm/messages.php';
        require __DIR__.'/asm/consignment-validation.php';
        require __DIR__.'/asm/attendance-verification.php';
        require __DIR__.'/asm/reports.php';
    });
