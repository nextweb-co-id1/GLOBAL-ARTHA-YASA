<?php

use App\Http\Controllers\Sales\ConsignmentController;
use App\Http\Controllers\Sales\ConsignmentPaymentController;
use App\Http\Controllers\Sales\ConsignmentReportController;
use App\Http\Controllers\Sales\ConsignmentReturnController;
use Illuminate\Support\Facades\Route;

// Modul konsinyasi panel Sales (di dalam grup prefix /sales, nama "sales.", role:sales).
// Nama & URI sama dengan versi ASM. Logika di ConsignmentService: dokumen & pembayaran buatan
// Sales MENUNGGU validasi ASM (stok/tagihan baru berubah saat divalidasi).

// Dari kunjungan berjalan: Titip langsung & menu konsinyasi (Titip, Lapor, Bayar, Retur).
Route::get('/visits/{visit}/titip', [ConsignmentController::class, 'takeTitip'])->whereNumber('visit')->name('visits.titip');
Route::get('/visits/{visit}/consignment', [ConsignmentController::class, 'visitMenu'])->whereNumber('visit')->name('visits.consignment');

Route::get('/consignments', [ConsignmentController::class, 'index'])->name('consignments.index');
Route::get('/consignments/titip', [ConsignmentController::class, 'titipIndex'])->name('consignments.titip');
Route::get('/consignments/titip/create', [ConsignmentController::class, 'titipCreate'])->name('consignments.titip.create');
Route::get('/consignments/titip/create/{outlet}', [ConsignmentController::class, 'titipCreateForm'])->whereNumber('outlet')->name('consignments.titip.create.form');
Route::post('/consignments/titip/create/{outlet}', [ConsignmentController::class, 'titipStore'])->whereNumber('outlet')->name('consignments.titip.store');
Route::get('/consignments/stock', [ConsignmentController::class, 'stockIndex'])->name('consignments.stock');
Route::get('/consignments/stock/{outlet}', [ConsignmentController::class, 'stockShow'])->whereNumber('outlet')->name('consignments.stock.show');
Route::get('/consignments/documents/{document}', [ConsignmentController::class, 'documentShow'])->whereNumber('document')->name('consignments.documents.show');
Route::post('/consignments/documents/{document}/cancel', [ConsignmentController::class, 'documentCancel'])->whereNumber('document')->name('consignments.documents.cancel');
Route::get('/consignments/documents', [ConsignmentController::class, 'documentsIndex'])->name('consignments.documents');

Route::get('/consignments/report/create', [ConsignmentReportController::class, 'create'])->name('consignments.report.create');
Route::get('/consignments/report/create/{outlet}', [ConsignmentReportController::class, 'form'])->whereNumber('outlet')->name('consignments.report.create.form');
Route::post('/consignments/report/create/{outlet}', [ConsignmentReportController::class, 'store'])->whereNumber('outlet')->name('consignments.report.store');

Route::get('/consignments/return/create', [ConsignmentReturnController::class, 'create'])->name('consignments.return.create');
Route::get('/consignments/return/create/{outlet}', [ConsignmentReturnController::class, 'form'])->whereNumber('outlet')->name('consignments.return.create.form');
Route::post('/consignments/return/create/{outlet}', [ConsignmentReturnController::class, 'store'])->whereNumber('outlet')->name('consignments.return.store');

Route::get('/consignments/payments', [ConsignmentPaymentController::class, 'index'])->name('consignments.payments.index');
Route::get('/consignments/payments/create', [ConsignmentPaymentController::class, 'create'])->name('consignments.payments.create');
Route::get('/consignments/payments/create/{outlet}', [ConsignmentPaymentController::class, 'form'])->whereNumber('outlet')->name('consignments.payments.create.form');
Route::post('/consignments/payments/create/{outlet}', [ConsignmentPaymentController::class, 'store'])->whereNumber('outlet')->name('consignments.payments.store');
Route::get('/consignments/payments/{payment}', [ConsignmentPaymentController::class, 'show'])->whereNumber('payment')->name('consignments.payments.show');
Route::post('/consignments/payments/{payment}/cancel', [ConsignmentPaymentController::class, 'cancel'])->whereNumber('payment')->name('consignments.payments.cancel');
