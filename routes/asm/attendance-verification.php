<?php

use App\Http\Controllers\Asm\SalesAttendanceVerificationController;
use Illuminate\Support\Facades\Route;

// Verifikasi absensi Sales oleh ASM atasannya (jenis "absen" di kotak masuk Approval ASM).
// Detail tetap di asm.absensi.show (ada panel verifikasi). Sales milik ASM lain -> 404.
Route::post('/sales-attendances/{attendance}/verify', [SalesAttendanceVerificationController::class, 'verify'])
    ->whereNumber('attendance')->name('sales-attendances.verify');
