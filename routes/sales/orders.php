<?php

// Modul orders panel Sales (di dalam grup prefix /sales, nama "sales.", middleware role:sales).
// Order Sales menunggu verifikasi ASM (Rekap Order). Outlet di luar area kerja -> 404; order orang lain -> 404.

use App\Http\Controllers\Sales\OrderController;
use Illuminate\Support\Facades\Route;

// Take Order: ke form order outlet kunjungan berjalan milik Sales (lainnya -> 404).
Route::get('/visits/{visit}/take-order', [OrderController::class, 'takeOrder'])->whereNumber('visit')->name('visits.take-order');

Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
Route::get('/orders/create/{outlet}', [OrderController::class, 'createForm'])->whereNumber('outlet')->name('orders.create.form');
Route::post('/orders/create/{outlet}', [OrderController::class, 'store'])->whereNumber('outlet')->name('orders.store');
Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');
