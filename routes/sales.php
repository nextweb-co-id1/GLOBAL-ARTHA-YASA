<?php

use App\Http\Controllers\Sales\DashboardController;
use App\Http\Controllers\Sales\LeaveController;
use App\Http\Controllers\Sales\MessageController;
use App\Http\Controllers\Sales\OutletController;
use App\Http\Controllers\Sales\ProfileController;
use App\Http\Controllers\Sales\ScheduleController;
use App\Http\Controllers\Sales\TaggingMapController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Panel Sales
|--------------------------------------------------------------------------
| Di-require dari routes/web.php (grup middleware web). Modul kerja lapangan yang memakai
| service bersama ASM (VisitService, OrderService, ConsignmentService, AttendanceService) ada di
| routes/sales/*.php, dimuat di dalam grup yang sama (prefix /sales, nama route "sales.").
|
| Hasil kerja Sales (order, titip/lapor/retur, pembayaran konsinyasi) MENUNGGU persetujuan ASM;
| logika itu ada di service, bukan di controller Sales.
*/

Route::prefix('sales')
    ->name('sales.')
    ->middleware(['auth', 'role:sales', EnsureUserIsActive::class])
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // Modul kerja lapangan (satu file per modul).
        require __DIR__.'/sales/attendance.php';
        require __DIR__.'/sales/visits.php';
        require __DIR__.'/sales/orders.php';
        require __DIR__.'/sales/consignments.php';

        // Jadwal Area: jadwal semua sales di area kerja (read-only).
        Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules.index');

        // Tagging Map: peta outlet area kerja. Titik baru langsung, pindah titik = pengajuan ke Master.
        Route::get('/tagging-map', [TaggingMapController::class, 'index'])->name('tagging-map.index');
        Route::get('/tagging-map/outlets', [TaggingMapController::class, 'outlets'])->name('tagging-map.outlets');
        Route::patch('/tagging-map/outlets/{outlet}/location', [TaggingMapController::class, 'updateLocation'])->name('tagging-map.location');

        // Outlet: daftar di area kerja, daftarkan outlet baru (prospek NOO), ajukan perubahan data.
        Route::resource('outlets', OutletController::class)->only(['index', 'create', 'store', 'show']);
        Route::get('/outlets/{outlet}/change-request', [OutletController::class, 'editChangeRequest'])->name('outlets.change-request.edit');
        Route::post('/outlets/{outlet}/change-request', [OutletController::class, 'storeChangeRequest'])->name('outlets.change-request.store');

        // Pesan: terima & balas info/instruksi dari Master (Message Box). Tanpa memulai percakapan.
        Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/unread-count', [MessageController::class, 'unreadCount'])->name('messages.unread-count');
        Route::get('/messages/attachments/{attachment}', [MessageController::class, 'attachment'])->whereNumber('attachment')->name('messages.attachments');
        Route::get('/messages/{thread}', [MessageController::class, 'show'])->whereNumber('thread')->name('messages.show');
        Route::post('/messages/{thread}/reply', [MessageController::class, 'reply'])->whereNumber('thread')->name('messages.reply');

        // Profil Saya (menggantikan /profile bawaan Breeze untuk Sales; tanpa hapus akun).
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
        Route::post('/profile/logout-others', [ProfileController::class, 'logoutOtherDevices'])->name('profile.logout-others');

        // Cuti / sakit / izin: diajukan Sales, diputuskan ASM. Batal = status dibatalkan.
        Route::resource('leaves', LeaveController::class)->only(['index', 'create', 'store', 'show', 'destroy'])
            ->parameters(['leaves' => 'leave']);
    });
