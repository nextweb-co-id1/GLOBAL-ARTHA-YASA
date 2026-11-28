<?php

/*
|--------------------------------------------------------------------------
| Jenis pengajuan di kotak masuk Approval (role master)
|--------------------------------------------------------------------------
| Urutan = urutan tampil (filter Jenis, hitungan). Menambah jenis baru cukup:
|   1. buat handler (implement App\Approvals\Contracts\ApprovalHandler),
|   2. buat view detailnya (lihat resources/views/master/approvals/details),
|   3. tambahkan class-nya satu baris di sini.
|
*/

return [
    'handlers' => [
        App\Approvals\Handlers\SalesAccountApprovalHandler::class,
        App\Approvals\Handlers\ProductSkuApprovalHandler::class,
        App\Approvals\Handlers\AsmLeaveApprovalHandler::class,
        App\Approvals\Handlers\StockInputApprovalHandler::class,
        App\Approvals\Handlers\StockEditApprovalHandler::class,
        App\Approvals\Handlers\OutletChangeApprovalHandler::class,
        // Panel Logistik: perubahan data SKU yang sudah disetujui.
        App\Approvals\Handlers\ProductChangeApprovalHandler::class,
    ],

    // Field outlet yang boleh diajukan berubah oleh ASM/Sales (OutletChangeRequestService)
    // dan diterapkan saat disetujui (OutletChangeApprovalHandler).
    'outlet_change_fields' => ['name', 'owner_name', 'phone', 'type', 'address', 'latitude', 'longitude'],

    // Detik cache hitungan "menunggu" di menu sidebar (dihapus setiap ada keputusan).
    'menu_count_ttl' => 60,
];
