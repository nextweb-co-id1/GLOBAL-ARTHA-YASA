<?php

/*
|--------------------------------------------------------------------------
| Daftar laporan di halaman Export Laporan (master)
|--------------------------------------------------------------------------
| Dibaca resources/views/master/reports/index.blade.php untuk judul, status, dan keterangan kolom.
| Query & filter tiap laporan ada di service masing-masing:
| - orders       : App\Services\OrderReportService
| - receivables  : App\Services\ConsignmentReportService (piutang; sumber konsinyasi)
| - consignments : App\Services\ConsignmentReportService
| - tasks, visits, visit_map, stocks : App\Services\FieldReportService
|
| Halaman yang sama dipakai Export Laporan Area (ASM), dibatasi area ASM (App\Support\ReportScope).
|
| Konsinyasi & piutang hanya menghitung dokumen/pembayaran berstatus TERVALIDASI.
*/

return [
    'orders' => [
        'title' => 'Lap. Order',
        'available' => true,
        'kinds' => [
            'per_order' => 'Tanggal, nomor, area, outlet, status outlet, dibuat oleh, sumber, jumlah item, total, status, verifikasi, pembayaran.',
            'per_item' => 'Tanggal, nomor, area, outlet, SKU, produk, satuan, jumlah, harga, subtotal, status order, dibuat oleh.',
        ],
    ],

    'receivables' => [
        'title' => 'Lap. Piutang',
        'available' => true,
        // Modul Kasir belum ada: untuk saat ini piutang berasal dari konsinyasi (juga ditulis di sheet Info).
        'note' => 'Piutang saat ini berasal dari konsinyasi (lapor terjual dikurangi pembayaran, tervalidasi). Modul Kasir belum tersedia.',
        'kinds' => [
            'ringkasan' => [
                'label' => 'Ringkasan per outlet',
                'columns' => 'Area, kode & nama outlet, total tagihan, sudah dibayar, sisa piutang, pembayaran terakhir, umur piutang (hari).',
            ],
            'detail' => [
                'label' => 'Detail transaksi',
                'columns' => 'Tanggal, nomor, jenis (lapor terjual/pembayaran), area, outlet, nilai, dibuat oleh, status.',
            ],
        ],
    ],

    'consignments' => [
        'title' => 'Lap. Konsinyasi',
        'available' => true,
        'columns' => 'Tanggal, nomor, jenis (titip/lapor terjual/retur), area, outlet, SKU, produk, jumlah, harga, subtotal, kondisi (retur), status, dibuat oleh.',
    ],

    'tasks' => [
        'title' => 'Lap. Tugas',
        'available' => true,
        'columns' => 'Tanggal, area, sales, urutan, outlet, status (termasuk terlewat), check-in, selesai, hasil kunjungan, jarak, dibuat oleh, catatan.',
    ],

    'visits' => [
        'title' => 'Lap. Visit',
        'available' => true,
        'columns' => 'Tanggal, jam check-in/out, durasi, petugas, area, outlet, status, hasil, jumlah order, jarak & radius, akurasi GPS, koordinat, dari jadwal, catatan.',
    ],

    'visit_map' => [
        'title' => 'Map Visit',
        'available' => true,
        'columns' => 'Tanggal, jam, petugas, area, outlet, status, koordinat check-in & outlet, tautan Google Maps, jarak, di luar radius.',
    ],

    'stocks' => [
        'title' => 'Lap. Stok',
        'available' => true,
        'kinds' => [
            'gudang' => 'Area, SKU, produk, kategori, satuan, stok, stok minimum, status (aman/menipis/habis), terakhir berubah.',
            'konsinyasi' => 'Area, outlet, SKU, produk, sisa titipan, harga titip, nilai, tanggal titip terakhir.',
        ],
    ],
];
