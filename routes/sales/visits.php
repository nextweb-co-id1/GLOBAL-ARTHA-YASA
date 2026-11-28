<?php

use App\Http\Controllers\Sales\TaskController;
use App\Http\Controllers\Sales\TaskHistoryController;
use App\Http\Controllers\Sales\VisitController;
use Illuminate\Support\Facades\Route;

// Modul visits panel Sales (di dalam grup prefix /sales, nama "sales.", middleware auth + role:sales + aktif).
// Logika di VisitService & TaskHistoryService (bersama ASM). Foto kunjungan memakai route bersama
// visits.check-in-photo & visits.photos.show (VisitPolicy: pemilik boleh melihat).

// Jadwal & Task: task milik sales untuk satu tanggal (dibuat ASM lewat Mapping Task).
Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');

// Check-In & Visit Outlet.
Route::get('/visits', [VisitController::class, 'index'])->name('visits.index');
Route::get('/visits/start', [VisitController::class, 'start'])->name('visits.start');
Route::get('/visits/start/{outlet}', [VisitController::class, 'checkInForm'])->whereNumber('outlet')->name('visits.check-in');
Route::post('/visits/start/{outlet}', [VisitController::class, 'checkIn'])->whereNumber('outlet')->name('visits.check-in.store');
Route::get('/visits/{visit}/report', [VisitController::class, 'report'])->whereNumber('visit')->name('visits.report');
Route::post('/visits/{visit}/finish', [VisitController::class, 'finish'])->whereNumber('visit')->name('visits.finish');
Route::post('/visits/{visit}/cancel', [VisitController::class, 'cancel'])->whereNumber('visit')->name('visits.cancel');
Route::get('/visits/{visit}', [VisitController::class, 'show'])->whereNumber('visit')->name('visits.show');

// Riwayat Tugas (read-only): task & kunjungan milik sendiri.
Route::get('/task-history', [TaskHistoryController::class, 'index'])->name('task-history.index');
