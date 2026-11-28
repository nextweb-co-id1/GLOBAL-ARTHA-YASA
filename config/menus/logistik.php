<?php

/*
|--------------------------------------------------------------------------
| Menu panel Logistik (sidebar desktop, bottom nav & sheet "Lainnya" mobile)
|--------------------------------------------------------------------------
| Dibaca App\Support\PanelMenu::for('logistik'). Struktur sama dengan config/menus/asm.php.
| Item hanya tampil bila route-nya terdaftar (routes/logistik.php).
|
| Bottom nav: Beranda, Stok, Input Stok, SKU + "Lainnya" (Edit Stok, Riwayat Approval, Profil).
| Profil Saya: route 'logistik.profile.edit' (tanpa hapus akun), tidak tampil di sidebar.
*/

return [
    'groups' => [
        ['label' => null, 'sheet' => false, 'items' => [
            ['key' => 'dashboard', 'label' => 'Beranda', 'icon' => 'home', 'route' => 'logistik.dashboard', 'active' => 'logistik.dashboard',
             'bottom' => ['order' => 1]],
        ]],
        ['label' => 'Stok', 'sheet' => true, 'items' => [
            ['key' => 'stocks', 'label' => 'Stok Produk', 'icon' => 'archive-box', 'route' => 'logistik.stocks.index', 'active' => 'logistik.stocks.*',
             'bottom' => ['order' => 2, 'label' => 'Stok']],
            ['key' => 'stock-inputs', 'label' => 'Input Stok', 'icon' => 'arrow-down-tray', 'route' => 'logistik.stock-inputs.index', 'active' => 'logistik.stock-inputs.*',
             'bottom' => ['order' => 3]],
            ['key' => 'stock-edits', 'label' => 'Edit Stok', 'icon' => 'clipboard-document-list', 'route' => 'logistik.stock-edits.index', 'active' => 'logistik.stock-edits.*'],
        ]],
        ['label' => 'Produk', 'sheet' => true, 'items' => [
            ['key' => 'products', 'label' => 'Input SKU', 'icon' => 'cube', 'route' => 'logistik.products.index', 'active' => 'logistik.products.*',
             'bottom' => ['order' => 4, 'label' => 'SKU']],
        ]],
        ['label' => 'Persetujuan', 'sheet' => true, 'items' => [
            ['key' => 'approval-history', 'label' => 'Riwayat Approval', 'icon' => 'clock', 'route' => 'logistik.approval-history.index', 'active' => 'logistik.approval-history.*'],
        ]],
        ['label' => 'Akun', 'sheet' => false, 'items' => [
            ['key' => 'profile', 'label' => 'Profil Saya', 'icon' => 'user-circle', 'route' => 'logistik.profile.edit', 'active' => 'logistik.profile.*',
             'sidebar' => false],
        ]],
    ],
];
