<?php

// Export Laporan Area (ASM). Dimuat di dalam grup panel ASM (prefix 'asm', nama 'asm.',
// middleware auth + role:asm). Semua laporan dibatasi area ASM (App\Support\AsmScope).

use App\Http\Controllers\Asm\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
Route::get('/reports/orders', [ReportController::class, 'orders'])->name('reports.orders');
Route::get('/reports/receivables', [ReportController::class, 'receivables'])->name('reports.receivables');
Route::get('/reports/consignments', [ReportController::class, 'consignments'])->name('reports.consignments');
Route::get('/reports/tasks', [ReportController::class, 'tasks'])->name('reports.tasks');
Route::get('/reports/visits', [ReportController::class, 'visits'])->name('reports.visits');
Route::get('/reports/visit-map', [ReportController::class, 'visitMap'])->name('reports.visit-map');
Route::get('/reports/stocks', [ReportController::class, 'stocks'])->name('reports.stocks');
