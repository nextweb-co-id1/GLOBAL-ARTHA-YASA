<?php

// Modul attendance panel Sales (di dalam grup prefix /sales, nama "sales.").
// Absen pagi (check-in) / absen sore (check-out) memakai AttendanceService bersama ASM.

use App\Http\Controllers\Sales\AttendanceController;
use Illuminate\Support\Facades\Route;

Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.check-in');
Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.check-out');
Route::get('/attendance/{attendance}', [AttendanceController::class, 'show'])->whereNumber('attendance')->name('attendance.show');
