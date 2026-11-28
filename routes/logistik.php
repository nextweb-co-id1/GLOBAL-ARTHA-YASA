<?php

use App\Http\Controllers\Logistik\ApprovalHistoryController;
use App\Http\Controllers\Logistik\DashboardController;
use App\Http\Controllers\Logistik\ProductController;
use App\Http\Controllers\Logistik\ProfileController;
use App\Http\Controllers\Logistik\StockController;
use App\Http\Controllers\Logistik\StockEditController;
use App\Http\Controllers\Logistik\StockInputController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Panel Logistik
|--------------------------------------------------------------------------
| Di-require dari routes/web.php (grup middleware web). File terpisah supaya pekerjaan
| panel Logistik tidak bentrok dengan route Master/ASM saat digabung.
|
| Semua perubahan stok & SKU berupa PENGAJUAN; baru berlaku setelah disetujui Master
| (kotak masuk Approval master). Logistik tidak terikat area: mengelola stok semua area.
*/

Route::prefix('logistik')
    ->name('logistik.')
    ->middleware(['auth', 'role:logistik', EnsureUserIsActive::class])
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // Stok Produk: saldo stok per produk per area (read-only) + pintasan ajukan input/edit.
        Route::get('/stocks', [StockController::class, 'index'])->name('stocks.index');

        // Input Stok (tambah stok masuk) & Edit Stok (koreksi ke angka baru). Ubah & batal
        // hanya untuk pengajuan milik sendiri yang masih menunggu. Milik user lain -> 404.
        Route::resource('stock-inputs', StockInputController::class)
            ->parameters(['stock-inputs' => 'stockRequest']);
        Route::resource('stock-edits', StockEditController::class)
            ->parameters(['stock-edits' => 'stockRequest']);

        // Input SKU: ajukan produk baru. Ubah/hapus hanya SKU milik sendiri yang menunggu/ditolak.
        Route::resource('products', ProductController::class);
        // SKU yang sudah disetujui: ajukan perubahan data (approval Master) & batalkan pengajuannya.
        Route::get('/products/{product}/change-request', [ProductController::class, 'editChangeRequest'])->name('products.change-request.edit');
        Route::post('/products/{product}/change-request', [ProductController::class, 'storeChangeRequest'])->name('products.change-request.store');
        Route::delete('/product-change-requests/{changeRequest}', [ProductController::class, 'destroyChangeRequest'])->name('products.change-request.destroy');

        // Profil Saya (menggantikan /profile bawaan Breeze untuk Logistik; tanpa hapus akun).
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
        Route::post('/profile/logout-others', [ProfileController::class, 'logoutOtherDevices'])->name('profile.logout-others');

        // Riwayat Approval: semua pengajuan stok & SKU milik Logistik yang login.
        Route::get('/approval-history', [ApprovalHistoryController::class, 'index'])->name('approval-history.index');
    });
