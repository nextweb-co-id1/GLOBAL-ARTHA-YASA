<?php

// Export Laporan master: laporan tambahan (Tugas, Visit, Map Visit, Stok).
// Dimuat di dalam grup panel master (prefix 'master', nama 'master.', middleware auth + role:master).
// Halaman & laporan Order/Piutang/Konsinyasi: routes/web.php (master.reports.*).

use App\Http\Controllers\Master\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('/reports/tasks', [ReportController::class, 'tasks'])->name('reports.tasks');
Route::get('/reports/tasks-pdf', [ReportController::class, 'tasksPdf'])->name('reports.tasks-pdf');
Route::get('/reports/visits', [ReportController::class, 'visits'])->name('reports.visits');
Route::get('/reports/visits-pdf', [ReportController::class, 'visitsPdf'])->name('reports.visits-pdf');
Route::get('/reports/visit-map', [ReportController::class, 'visitMap'])->name('reports.visit-map');
Route::get('/reports/stocks', [ReportController::class, 'stocks'])->name('reports.stocks');
Route::get('/reports/stocks-pdf', [ReportController::class, 'stocksPdf'])->name('reports.stocks-pdf');
