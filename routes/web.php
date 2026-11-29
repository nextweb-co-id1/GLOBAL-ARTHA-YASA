<?php

use App\Http\Controllers\Asm\ApprovalController as AsmApprovalController;
use App\Http\Controllers\Asm\AttendanceController as AsmAttendanceController;
use App\Http\Controllers\Asm\AttendanceRecapController as AsmAttendanceRecapController;
use App\Http\Controllers\Asm\ConsignmentController as AsmConsignmentController;
use App\Http\Controllers\Asm\ConsignmentPaymentController as AsmConsignmentPaymentController;
use App\Http\Controllers\Asm\ConsignmentReportController as AsmConsignmentReportController;
use App\Http\Controllers\Asm\ConsignmentReturnController as AsmConsignmentReturnController;
use App\Http\Controllers\Asm\DashboardController as AsmDashboardController;
use App\Http\Controllers\Asm\KasirController as AsmKasirController;
use App\Http\Controllers\Asm\MappingTaskController as AsmMappingTaskController;
use App\Http\Controllers\Asm\OrderController as AsmOrderController;
use App\Http\Controllers\Asm\OrderRecapController as AsmOrderRecapController;
use App\Http\Controllers\Asm\ProfileController as AsmProfileController;
use App\Http\Controllers\Asm\ReportKonsinyasiController as AsmReportKonsinyasiController;
use App\Http\Controllers\Asm\SalesAccountController as AsmSalesAccountController;
use App\Http\Controllers\Asm\SalesRotationController as AsmSalesRotationController;
use App\Http\Controllers\Asm\TaggingMapController as AsmTaggingMapController;
use App\Http\Controllers\Asm\TaskHistoryController as AsmTaskHistoryController;
use App\Http\Controllers\Asm\VisitController as AsmVisitController;
use App\Http\Controllers\Asm\ScheduleController as AsmScheduleController;
use App\Http\Controllers\Master\ApprovalController as MasterApprovalController;
use App\Http\Controllers\Master\AreaController as MasterAreaController;
use App\Http\Controllers\Master\AsmRotationController as MasterAsmRotationController;
use App\Http\Controllers\Master\AttendanceController as MasterAttendanceController;
use App\Http\Controllers\Master\DailyTaskController as MasterDailyTaskController;
use App\Http\Controllers\Master\DashboardController as MasterDashboardController;
use App\Http\Controllers\Master\LogisticsReportController as MasterLogisticsReportController;
use App\Http\Controllers\Master\MessageController as MasterMessageController;
use App\Http\Controllers\Master\ConsignmentController as MasterConsignmentController;
use App\Http\Controllers\Master\OrderController as MasterOrderController;
use App\Http\Controllers\Master\OutletController as MasterOutletController;
use App\Http\Controllers\Master\ProductController as MasterProductController;
use App\Http\Controllers\Master\ProfileController as MasterProfileController;
use App\Http\Controllers\Master\ReportController as MasterReportController;
use App\Http\Controllers\Master\TaggingMapController as MasterTaggingMapController;
use App\Http\Controllers\Master\UserController as MasterUserController;
use App\Http\Controllers\Master\VisitController as MasterVisitController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ConsignmentPaymentProofController;
use App\Http\Controllers\VisitPhotoController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use App\Services\MasterDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Dashboard bawaan Breeze. Master, ASM, Sales & Logistik diarahkan ke panelnya.
Route::get('/dashboard', function (Request $request) {
    if ($request->user()->isMaster()) {
        return redirect()->route('master.dashboard');
    }
    if ($request->user()->isAsm()) {
        return redirect()->route('asm.dashboard');
    }
    if ($request->user()->isSales()) {
        return redirect()->route('sales.dashboard');
    }
    if ($request->user()->isLogistik()) {
        return redirect()->route('logistik.dashboard');
    }

    return view('dashboard');
})->middleware(['auth'])->name('dashboard');

// Area khusus role master.
Route::prefix('master')
    ->name('master.')
    ->middleware(['auth', 'role:master'])
    ->group(function () {
        Route::get('/dashboard', [MasterDashboardController::class, 'index'])->name('dashboard');

        // Approval: kotak masuk pengajuan (jenis dari config/approvals.php; {type} tidak dikenal -> 404).
        Route::get('/approvals', [MasterApprovalController::class, 'index'])->name('approvals.index');
        Route::get('/approvals/{type}/{id}', [MasterApprovalController::class, 'show'])->whereNumber('id')->name('approvals.show');
        Route::post('/approvals/{type}/{id}/approve', [MasterApprovalController::class, 'approve'])->whereNumber('id')->name('approvals.approve');
        Route::post('/approvals/{type}/{id}/reject', [MasterApprovalController::class, 'reject'])->whereNumber('id')->name('approvals.reject');

        // Kelola akun ASM & Logistik. Parameter {managedUser} hanya menerima akun ASM/Logistik
        // yang belum dihapus (akun master & Sales -> 404), lihat Route::bind di
        // AppServiceProvider. Hapus = soft delete.
        Route::resource('users', MasterUserController::class)
            ->parameters(['users' => 'managedUser']);
        Route::patch('/users/{managedUser}/status', [MasterUserController::class, 'toggleStatus'])->name('users.status');
        Route::put('/users/{managedUser}/password', [MasterUserController::class, 'resetPassword'])->name('users.password');

        // Absensi Pengguna: pantau kehadiran ASM & Sales (read-only).
        Route::get('/attendances', [MasterAttendanceController::class, 'index'])->name('attendances.index');

        // Kelola area.
        Route::resource('areas', MasterAreaController::class)->except(['show', 'destroy']);
        Route::patch('/areas/{area}/status', [MasterAreaController::class, 'toggleStatus'])->name('areas.status');

        // Outlet (toko pelanggan). Hapus = soft delete.
        Route::resource('outlets', MasterOutletController::class);
        Route::patch('/outlets/{outlet}/status', [MasterOutletController::class, 'toggleStatus'])->name('outlets.status');
        Route::patch('/outlets/{outlet}/location', [MasterTaggingMapController::class, 'updateLocation'])->name('outlets.location');
        // "Pakai titik ini": isi titik outlet (yang belum punya) dari titik check-in kunjungan terakhir.
        Route::patch('/outlets/{outlet}/visit-location', [MasterOutletController::class, 'useVisitLocation'])->name('outlets.visit-location');

        // Produk: pantau SKU, stok per area, dan tren (read-only).
        Route::get('/products', [MasterProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [MasterProductController::class, 'show'])->name('products.show');

        // Laporan Logistik: rekap & riwayat input stok serta pengajuan SKU (read-only).
        Route::get('/logistics-report', [MasterLogisticsReportController::class, 'index'])->name('logistics-report.index');

        // Tagging Map: peta outlet, tandai & pindahkan titik lokasi.
        Route::get('/tagging-map', [MasterTaggingMapController::class, 'index'])->name('tagging-map.index');
        Route::get('/tagging-map/outlets', [MasterTaggingMapController::class, 'outlets'])->name('tagging-map.outlets');

        // Rotasi area ASM (penugasan area per periode). Status dihitung dari tanggal.
        Route::resource('asm-rotations', MasterAsmRotationController::class)
            ->except(['show'])
            ->parameters(['asm-rotations' => 'rotation']);
        Route::patch('/asm-rotations/{rotation}/end', [MasterAsmRotationController::class, 'end'])->name('asm-rotations.end');

        // Daily Task per Area: pantau task kunjungan harian (read-only).
        Route::get('/daily-tasks', [MasterDailyTaskController::class, 'index'])->name('daily-tasks.index');

        // Detail kunjungan (read-only, tampilan bersama dengan ASM).
        Route::get('/visits/{visit}', [MasterVisitController::class, 'show'])->whereNumber('visit')->name('visits.show');

        // Detail order (read-only, tampilan bersama dengan ASM: orders._detail).
        Route::get('/orders/{order}', [MasterOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        // Detail konsinyasi (read-only, tampilan bersama dengan ASM).
        Route::get('/consignments/documents/{document}', [MasterConsignmentController::class, 'document'])->whereNumber('document')->name('consignments.documents.show');
        Route::get('/consignments/payments/{payment}', [MasterConsignmentController::class, 'payment'])->whereNumber('payment')->name('consignments.payments.show');

        // Export Laporan: Lap. Order (Per order / Per item) sebagai .xlsx. Lap. Piutang menunggu modul Kasir.
        Route::get('/reports', [MasterReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/orders', [MasterReportController::class, 'orders'])->name('reports.orders');
        Route::get('/reports/receivables', [MasterReportController::class, 'receivables'])->name('reports.receivables');
        Route::get('/reports/consignments', [MasterReportController::class, 'consignments'])->name('reports.consignments');

        // Message Box: percakapan tiket dengan ASM (polling, tanpa websocket).
        // Route statis (create, unread-count, attachments) didaftarkan sebelum {thread}; {thread} hanya angka.
        Route::get('/messages', [MasterMessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/create', [MasterMessageController::class, 'create'])->name('messages.create');
        Route::post('/messages', [MasterMessageController::class, 'store'])->name('messages.store');
        Route::get('/messages/unread-count', [MasterMessageController::class, 'unreadCount'])->name('messages.unread-count');
        Route::get('/messages/attachments/{attachment}', [MasterMessageController::class, 'attachment'])->whereNumber('attachment')->name('messages.attachments');
        Route::get('/messages/{thread}', [MasterMessageController::class, 'show'])->whereNumber('thread')->name('messages.show');
        Route::post('/messages/{thread}/reply', [MasterMessageController::class, 'reply'])->whereNumber('thread')->name('messages.reply');
        Route::patch('/messages/{thread}/close', [MasterMessageController::class, 'close'])->whereNumber('thread')->name('messages.close');
        Route::patch('/messages/{thread}/reopen', [MasterMessageController::class, 'reopen'])->whereNumber('thread')->name('messages.reopen');
        Route::get('/messages/{thread}/poll', [MasterMessageController::class, 'poll'])->whereNumber('thread')->name('messages.poll');

        // Profil master sendiri (menggantikan /profile bawaan Breeze untuk master).
        Route::get('/profile', [MasterProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [MasterProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [MasterProfileController::class, 'updatePassword'])->name('profile.password');
        Route::post('/profile/logout-others', [MasterProfileController::class, 'logoutOtherDevices'])->name('profile.logout-others');
        Route::patch('/profile/app-settings', [MasterProfileController::class, 'updateAppSettings'])->name('profile.app-settings');
        Route::patch('/profile/attendance-settings', [MasterProfileController::class, 'updateAttendanceSettings'])->name('profile.attendance-settings');
    });

// Area khusus role ASM. Semua data dibatasi area ASM lewat App\Support\AsmScope.
// Akun nonaktif / belum approved sudah ditolak middleware EnsureUserIsActive (semua route web).
Route::prefix('asm')
    ->name('asm.')
    ->middleware(['auth', 'role:asm'])
    ->group(function () {
        Route::get('/dashboard', [AsmDashboardController::class, 'index'])->name('dashboard');

        // Approval: kotak masuk semua dokumen yang menunggu persetujuan ASM (area ASM).
        // Setuju/tolak tetap diproses di halaman detail masing-masing (Rekap Order,
        // Report Konsinyasi); ?from=approval mengembalikan redirect ke sini.
        Route::get('/approval', [AsmApprovalController::class, 'index'])->name('approval.index');

        // Pengajuan cuti/sakit/izin
        Route::get('/pengajuan', [App\Http\Controllers\Asm\LeaveRequestController::class, 'index'])->name('pengajuan.index');
        Route::get('/pengajuan/create', [App\Http\Controllers\Asm\LeaveRequestController::class, 'create'])->name('pengajuan.create');
        Route::post('/pengajuan', [App\Http\Controllers\Asm\LeaveRequestController::class, 'store'])->name('pengajuan.store');

        // Pengajuan perubahan data outlet (harus sebelum {leave} agar tidak tertangkap)
        Route::get('/pengajuan/outlet/search', [App\Http\Controllers\Asm\OutletChangeRequestController::class, 'search'])->name('pengajuan.outlet.search');
        Route::get('/pengajuan/outlet/detail/{outlet}', [App\Http\Controllers\Asm\OutletChangeRequestController::class, 'detail'])->whereNumber('outlet')->name('pengajuan.outlet.detail');
        Route::get('/pengajuan/outlet/create', [App\Http\Controllers\Asm\OutletChangeRequestController::class, 'create'])->name('pengajuan.outlet.create');
        Route::post('/pengajuan/outlet', [App\Http\Controllers\Asm\OutletChangeRequestController::class, 'store'])->name('pengajuan.outlet.store');
        Route::get('/pengajuan/outlet/{changeRequest}', [App\Http\Controllers\Asm\OutletChangeRequestController::class, 'show'])->whereNumber('changeRequest')->name('pengajuan.outlet.show');
        Route::post('/pengajuan/outlet/{changeRequest}/batal', [App\Http\Controllers\Asm\OutletChangeRequestController::class, 'cancel'])->whereNumber('changeRequest')->name('pengajuan.outlet.cancel');

        // Detail dan batalkan pengajuan cuti/sakit/izin (whereNumber agar tidak bentrok)
        Route::get('/pengajuan/{leave}', [App\Http\Controllers\Asm\LeaveRequestController::class, 'show'])->whereNumber('leave')->name('pengajuan.show');
        Route::post('/pengajuan/{leave}/batal', [App\Http\Controllers\Asm\LeaveRequestController::class, 'cancel'])->whereNumber('leave')->name('pengajuan.cancel');

        // Absensi: ASM absen masuk/pulang + pantau absensi Sales di area.
        Route::get('/absensi', [AsmAttendanceController::class, 'index'])->name('absensi.index');
        Route::post('/absensi/masuk', [AsmAttendanceController::class, 'checkIn'])->name('absensi.masuk');
        Route::post('/absensi/pulang', [AsmAttendanceController::class, 'checkOut'])->name('absensi.pulang');

        // Rekap Absensi Sales: rekap bulanan kehadiran Sales (harus sebelum absensi/{attendance}).
        Route::get('/absensi/rekap', [AsmAttendanceRecapController::class, 'index'])->name('absensi.rekap.index');
        Route::get('/absensi/rekap/export', [AsmAttendanceRecapController::class, 'export'])->name('absensi.rekap.export');
        Route::get('/absensi/rekap/{sales}', [AsmAttendanceRecapController::class, 'show'])->whereNumber('sales')->name('absensi.rekap.show');

        // Detail absensi individual
        Route::get('/absensi/{attendance}', [AsmAttendanceController::class, 'show'])->name('absensi.show');

        // Akun Sales: ajukan & pantau sales milik ASM ({salesAccount} milik ASM lain -> 404,
        // lihat Route::bind di AppServiceProvider). Ubah hanya untuk akun ditolak (revisi).
        Route::resource('sales-accounts', AsmSalesAccountController::class)
            ->only(['index', 'create', 'store', 'show', 'edit', 'update'])
            ->parameters(['sales-accounts' => 'salesAccount']);

        // Rotasi Area Sales: bagi area kerja sales milik ASM per periode. Status dihitung dari
        // tanggal. {salesRotation} milik sales ASM lain -> 404 (Route::bind di AppServiceProvider).
        Route::resource('sales-rotations', AsmSalesRotationController::class)
            ->except(['show'])
            ->parameters(['sales-rotations' => 'salesRotation']);
        Route::patch('/sales-rotations/{salesRotation}/end', [AsmSalesRotationController::class, 'end'])->name('sales-rotations.end');

        // Mapping Task: buat & atur task kunjungan harian sales milik ASM (aturan di TaskMappingService).
        // Route statis (create, reorder, copy) sebelum {task}; {task} hanya angka. Task milik ASM lain -> 404.
        Route::get('/mapping-tasks', [AsmMappingTaskController::class, 'index'])->name('mapping-tasks.index');
        Route::get('/mapping-tasks/create', [AsmMappingTaskController::class, 'create'])->name('mapping-tasks.create');
        Route::post('/mapping-tasks', [AsmMappingTaskController::class, 'store'])->name('mapping-tasks.store');
        Route::post('/mapping-tasks/reorder', [AsmMappingTaskController::class, 'reorder'])->name('mapping-tasks.reorder');
        Route::get('/mapping-tasks/copy', [AsmMappingTaskController::class, 'copyForm'])->name('mapping-tasks.copy');
        Route::post('/mapping-tasks/copy', [AsmMappingTaskController::class, 'copy'])->name('mapping-tasks.copy.store');
        Route::get('/mapping-tasks/{task}/edit', [AsmMappingTaskController::class, 'edit'])->whereNumber('task')->name('mapping-tasks.edit');
        Route::put('/mapping-tasks/{task}', [AsmMappingTaskController::class, 'update'])->whereNumber('task')->name('mapping-tasks.update');
        Route::patch('/mapping-tasks/{task}/cancel', [AsmMappingTaskController::class, 'cancel'])->whereNumber('task')->name('mapping-tasks.cancel');
        Route::delete('/mapping-tasks/{task}', [AsmMappingTaskController::class, 'destroy'])->whereNumber('task')->name('mapping-tasks.destroy');

        // Jadwal Area (read-only): pantau kunjungan sales milik ASM di area ASM per tanggal.
        // Nama route "schedules.*" mengikuti rencana menu di config/menus/asm.php.
        Route::get('/schedule', [AsmScheduleController::class, 'index'])->name('schedules.index');
        Route::get('/schedule/data', [AsmScheduleController::class, 'data'])->name('schedules.data');

        // Check-In & Visit Outlet (logika di VisitService, dipakai juga Sales nanti).
        // Outlet di luar area ASM -> 404; kunjungan milik orang lain -> 404 (VisitPolicy).
        Route::get('/visits', [AsmVisitController::class, 'index'])->name('visits.index');
        Route::get('/visits/start', [AsmVisitController::class, 'start'])->name('visits.start');
        Route::get('/visits/start/{outlet}', [AsmVisitController::class, 'checkInForm'])->whereNumber('outlet')->name('visits.check-in');
        Route::post('/visits/start/{outlet}', [AsmVisitController::class, 'checkIn'])->whereNumber('outlet')->name('visits.check-in.store');
        Route::get('/visits/{visit}/report', [AsmVisitController::class, 'report'])->whereNumber('visit')->name('visits.report');
        Route::post('/visits/{visit}/finish', [AsmVisitController::class, 'finish'])->whereNumber('visit')->name('visits.finish');
        Route::post('/visits/{visit}/cancel', [AsmVisitController::class, 'cancel'])->whereNumber('visit')->name('visits.cancel');
        Route::get('/visits/{visit}', [AsmVisitController::class, 'show'])->whereNumber('visit')->name('visits.show');
        // Take Order: ke form order outlet kunjungan berjalan milik ASM (lainnya -> 404).
        Route::get('/visits/{visit}/take-order', [AsmOrderController::class, 'takeOrder'])->whereNumber('visit')->name('visits.take-order');
        // Titip Barang: ke form titip outlet kunjungan berjalan milik ASM (lainnya -> 404).
        Route::get('/visits/{visit}/titip', [AsmConsignmentController::class, 'takeTitip'])->whereNumber('visit')->name('visits.titip');
        // Konsinyasi dari kunjungan: pilihan Titip / Lapor / Bayar / Retur untuk outlet kunjungan berjalan.
        Route::get('/visits/{visit}/consignment', [AsmConsignmentController::class, 'visitMenu'])->whereNumber('visit')->name('visits.consignment');

        // Order Outlet (logika di OrderService). ASM: langsung terverifikasi saat buat.
        // Outlet di luar area ASM -> 404; order milik orang lain -> 404.
        Route::get('/orders', [AsmOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [AsmOrderController::class, 'create'])->name('orders.create');
        Route::get('/orders/create/{outlet}', [AsmOrderController::class, 'createForm'])->whereNumber('outlet')->name('orders.create.form');
        Route::post('/orders/create/{outlet}', [AsmOrderController::class, 'store'])->whereNumber('outlet')->name('orders.store');
        Route::get('/orders/{order}', [AsmOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('/orders/{order}/cancel', [AsmOrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');

        // Rekap Order: verifikasi order Sales di area ASM (proses akhir hari).
        Route::get('/rekap-order', [AsmOrderRecapController::class, 'index'])->name('order-recap.index');
        Route::get('/rekap-order/{order}', [AsmOrderRecapController::class, 'show'])->whereNumber('order')->name('order-recap.show');
        Route::post('/rekap-order/{order}/validasi', [AsmOrderRecapController::class, 'verify'])->whereNumber('order')->name('order-recap.verify');
        Route::post('/rekap-order/{order}/tolak', [AsmOrderRecapController::class, 'reject'])->whereNumber('order')->name('order-recap.reject');
        Route::post('/rekap-order/validasi-massal', [AsmOrderRecapController::class, 'verifyBulk'])->name('order-recap.verify-bulk');

        // Kasir: catat pembayaran order & konsinyasi dari outlet.
        Route::get('/kasir', [AsmKasirController::class, 'index'])->name('kasir.index');
        Route::get('/kasir/{type}/{id}', [AsmKasirController::class, 'show'])->whereIn('type', ['order', 'konsinyasi'])->whereNumber('id')->name('kasir.show');
        Route::post('/kasir/order/{id}/bayar', [AsmKasirController::class, 'payOrder'])->whereNumber('id')->name('kasir.pay-order');
        Route::post('/kasir/konsinyasi/{outletId}/bayar', [AsmKasirController::class, 'payConsignment'])->whereNumber('outletId')->name('kasir.pay-consignment');
        Route::get('/kasir/payment-proof/{payment}', [AsmKasirController::class, 'paymentProof'])->whereNumber('payment')->name('kasir.payment-proof');


        // Konsinyasi (logika di ConsignmentService, dipakai bersama Sales & Report): Titip, Stok,
        // Lapor terjual, Pembayaran, Retur. Semua form menerima ?visit={id} opsional.
        // Outlet/dokumen/pembayaran di luar area ASM -> 404; milik user lain -> 404.
        Route::get('/consignments', [AsmConsignmentController::class, 'index'])->name('consignments.index');
        Route::get('/consignments/titip', [AsmConsignmentController::class, 'titipIndex'])->name('consignments.titip');
        Route::get('/consignments/titip/create', [AsmConsignmentController::class, 'titipCreate'])->name('consignments.titip.create');
        Route::get('/consignments/titip/create/{outlet}', [AsmConsignmentController::class, 'titipCreateForm'])->whereNumber('outlet')->name('consignments.titip.create.form');
        Route::post('/consignments/titip/create/{outlet}', [AsmConsignmentController::class, 'titipStore'])->whereNumber('outlet')->name('consignments.titip.store');
        Route::get('/consignments/stock', [AsmConsignmentController::class, 'stockIndex'])->name('consignments.stock');
        Route::get('/consignments/stock/{outlet}', [AsmConsignmentController::class, 'stockShow'])->whereNumber('outlet')->name('consignments.stock.show');
        Route::get('/consignments/documents/{document}', [AsmConsignmentController::class, 'documentShow'])->whereNumber('document')->name('consignments.documents.show');
        Route::post('/consignments/documents/{document}/cancel', [AsmConsignmentController::class, 'documentCancel'])->whereNumber('document')->name('consignments.documents.cancel');
        Route::get('/consignments/documents', [AsmConsignmentController::class, 'documentsIndex'])->name('consignments.documents');
        Route::get('/consignments/report/create', [AsmConsignmentReportController::class, 'create'])->name('consignments.report.create');
        Route::get('/consignments/report/create/{outlet}', [AsmConsignmentReportController::class, 'form'])->whereNumber('outlet')->name('consignments.report.create.form');
        Route::post('/consignments/report/create/{outlet}', [AsmConsignmentReportController::class, 'store'])->whereNumber('outlet')->name('consignments.report.store');
        Route::get('/consignments/return/create', [AsmConsignmentReturnController::class, 'create'])->name('consignments.return.create');
        Route::get('/consignments/return/create/{outlet}', [AsmConsignmentReturnController::class, 'form'])->whereNumber('outlet')->name('consignments.return.create.form');
        Route::post('/consignments/return/create/{outlet}', [AsmConsignmentReturnController::class, 'store'])->whereNumber('outlet')->name('consignments.return.store');
        Route::get('/consignments/payments', [AsmConsignmentPaymentController::class, 'index'])->name('consignments.payments.index');
        Route::get('/consignments/payments/create', [AsmConsignmentPaymentController::class, 'create'])->name('consignments.payments.create');
        Route::get('/consignments/payments/create/{outlet}', [AsmConsignmentPaymentController::class, 'form'])->whereNumber('outlet')->name('consignments.payments.create.form');
        Route::post('/consignments/payments/create/{outlet}', [AsmConsignmentPaymentController::class, 'store'])->whereNumber('outlet')->name('consignments.payments.store');
        Route::get('/consignments/payments/{payment}', [AsmConsignmentPaymentController::class, 'show'])->whereNumber('payment')->name('consignments.payments.show');
        Route::post('/consignments/payments/{payment}/cancel', [AsmConsignmentPaymentController::class, 'cancel'])->whereNumber('payment')->name('consignments.payments.cancel');

        // Report Konsinyasi: daftar laporan terjual, persetujuan, penolakan.
        Route::get('/report-konsinyasi', [AsmReportKonsinyasiController::class, 'index'])->name('report-konsinyasi.index');
        Route::get('/report-konsinyasi/{document}', [AsmReportKonsinyasiController::class, 'show'])->whereNumber('document')->name('report-konsinyasi.show');
        Route::post('/report-konsinyasi/{document}/setujui', [AsmReportKonsinyasiController::class, 'approve'])->whereNumber('document')->name('report-konsinyasi.approve');
        Route::post('/report-konsinyasi/{document}/tolak', [AsmReportKonsinyasiController::class, 'reject'])->whereNumber('document')->name('report-konsinyasi.reject');
        Route::get('/report-konsinyasi/{document}/bukti', [AsmReportKonsinyasiController::class, 'paymentProof'])->whereNumber('document')->name('report-konsinyasi.payment-proof');

        // Riwayat Tugas (read-only): task & kunjungan ASM sendiri + sales miliknya (TaskHistoryService).
        Route::get('/task-history', [AsmTaskHistoryController::class, 'index'])->name('task-history.index');

        // Tagging Map: peta outlet area ASM; titik baru diajukan lewat Approval master (bukan diubah langsung).
        Route::get('/tagging-map', [AsmTaggingMapController::class, 'index'])->name('tagging-map.index');
        Route::get('/tagging-map/outlets', [AsmTaggingMapController::class, 'outlets'])->name('tagging-map.outlets');
        Route::post('/tagging-map/outlets/{outlet}/location-request', [AsmTaggingMapController::class, 'requestLocation'])
            ->whereNumber('outlet')->name('tagging-map.location-request');

        // Profil ASM sendiri (menggantikan /profile bawaan Breeze untuk ASM).
        Route::get('/profile', [AsmProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [AsmProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [AsmProfileController::class, 'updatePassword'])->name('profile.password');
        Route::post('/profile/logout-others', [AsmProfileController::class, 'logoutOtherDevices'])->name('profile.logout-others');
    });

// Area khusus role Sales: lihat routes/sales.php.
require __DIR__ . '/sales.php';

// Halaman ASM untuk pengajuan Sales (keputusan cuti Sales): lihat routes/asm-sales.php.
require __DIR__ . '/asm-sales.php';

// Halaman Master tambahan (export laporan, lokasi pengguna aktif): lihat routes/master-extra.php.
require __DIR__ . '/master-extra.php';

// Area khusus role Logistik: lihat routes/logistik.php.
require __DIR__ . '/logistik.php';

// Foto kunjungan (disk privat) untuk semua role: izin lewat VisitPolicy (pemilik, ASM atasannya,
// master); lainnya -> 403. Di luar grup role supaya master & sales (nanti) memakai URL yang sama.
Route::middleware('auth')->group(function () {
    // Private files (lampiran cuti, dll) - hanya user yang login
    Route::get('/private-files', [App\Http\Controllers\PrivateFileController::class, 'show'])->name('private.files.show');
    
    // Foto baru pengajuan perubahan outlet (disk privat): master & pengaju; lainnya -> 403.
    Route::get('/outlet-change-requests/{changeRequest}/photo', [App\Http\Controllers\OutletChangePhotoController::class, 'show'])
        ->whereNumber('changeRequest')->name('outlet-change-requests.photo');
    Route::get('/visits/photos/{photo}', [VisitPhotoController::class, 'photo'])->whereNumber('photo')->name('visits.photos.show');
    Route::get('/visits/{visit}/check-in-photo', [VisitPhotoController::class, 'checkIn'])->whereNumber('visit')->name('visits.check-in-photo');
    // Bukti pembayaran konsinyasi (disk privat): pencatat, ASM area pembayaran, master; lainnya -> 403.
    Route::get('/consignments/payments/{payment}/proof', [ConsignmentPaymentProofController::class, 'show'])->whereNumber('payment')->name('consignments.payments.proof');
});

// Profil bawaan Breeze untuk Sales & Logistik (master -> /master/profile, ASM -> /asm/profile;
// ubah profil & hapus akun lewat sini ditolak untuk master dan ASM).
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__ . '/auth.php';
