<?php

use App\Http\Controllers\Asm\SalesConsignmentValidationController;
use Illuminate\Support\Facades\Route;

// Validasi dokumen konsinyasi Sales oleh ASM (jenis "titip", "retur", "bayar" di kotak masuk
// Approval ASM). Dimuat di dalam grup panel ASM (prefix /asm, nama "asm.", role:asm).
// Lapor tetap di Report Konsinyasi (asm.report-konsinyasi.*). Di luar area ASM -> 404.
Route::get('/sales-consignments/{document}', [SalesConsignmentValidationController::class, 'showDocument'])
    ->whereNumber('document')->name('sales-consignments.show');
Route::post('/sales-consignments/{document}/validate', [SalesConsignmentValidationController::class, 'validateDocument'])
    ->whereNumber('document')->name('sales-consignments.validate');
Route::post('/sales-consignments/{document}/reject', [SalesConsignmentValidationController::class, 'rejectDocument'])
    ->whereNumber('document')->name('sales-consignments.reject');

Route::get('/sales-consignment-payments/{payment}', [SalesConsignmentValidationController::class, 'showPayment'])
    ->whereNumber('payment')->name('sales-consignment-payments.show');
Route::post('/sales-consignment-payments/{payment}/validate', [SalesConsignmentValidationController::class, 'validatePayment'])
    ->whereNumber('payment')->name('sales-consignment-payments.validate');
Route::post('/sales-consignment-payments/{payment}/reject', [SalesConsignmentValidationController::class, 'rejectPayment'])
    ->whereNumber('payment')->name('sales-consignment-payments.reject');
