<?php

/*
|--------------------------------------------------------------------------
| Menu panel Sales (sidebar desktop, bottom nav & sheet "Lainnya" mobile)
|--------------------------------------------------------------------------
| Dibaca App\Support\PanelMenu::for('sales'). Struktur sama dengan config/menus/asm.php.
|
| RENCANA lengkap menu Sales (dokumen Alur End-to-End). Item hanya tampil bila route-nya sudah
| terdaftar (routes/sales.php), jadi menu muncul sendiri saat halamannya dibuat.
|
| Bottom nav: Beranda, Task, Order, Absen + "Lainnya".
| Profil Saya: route 'sales.profile.edit' (tanpa hapus akun), tidak tampil di sidebar.
*/

return [
    'groups' => [
        ['label' => null, 'sheet' => false, 'items' => [
            ['key' => 'dashboard', 'label' => 'Beranda', 'icon' => 'home', 'route' => 'sales.dashboard', 'active' => 'sales.dashboard',
             'bottom' => ['order' => 1]],
        ]],
        ['label' => 'Kunjungan', 'sheet' => true, 'items' => [
            ['key' => 'tasks', 'label' => 'Jadwal & Task', 'icon' => 'clipboard-document-list', 'route' => 'sales.tasks.index', 'active' => 'sales.tasks.*',
             'bottom' => ['order' => 2, 'label' => 'Task']],
            ['key' => 'schedules', 'label' => 'Jadwal Area', 'icon' => 'calendar-days', 'route' => 'sales.schedules.index', 'active' => 'sales.schedules.*'],
            ['key' => 'tagging-map', 'label' => 'Tagging Map', 'icon' => 'map', 'route' => 'sales.tagging-map.index', 'active' => 'sales.tagging-map.*'],
            ['key' => 'visits', 'label' => 'Check-In & Visit Outlet', 'icon' => 'map-pin', 'route' => 'sales.visits.index', 'active' => 'sales.visits.*'],
            ['key' => 'task-history', 'label' => 'Riwayat Tugas', 'icon' => 'clock', 'route' => 'sales.task-history.index', 'active' => 'sales.task-history.*'],
            ['key' => 'outlets', 'label' => 'Outlet', 'icon' => 'building-storefront', 'route' => 'sales.outlets.index', 'active' => 'sales.outlets.*'],
        ]],
        ['label' => 'Transaksi', 'sheet' => true, 'items' => [
            ['key' => 'orders', 'label' => 'Order', 'icon' => 'shopping-cart', 'route' => 'sales.orders.index', 'active' => 'sales.orders.*',
             'bottom' => ['order' => 3]],
            ['key' => 'consignments', 'label' => 'Konsinyasi', 'icon' => 'archive-box', 'route' => 'sales.consignments.index', 'active' => 'sales.consignments.*'],
        ]],
        ['label' => 'Kehadiran', 'sheet' => true, 'items' => [
            ['key' => 'attendance', 'label' => 'Absensi', 'icon' => 'calendar-days', 'route' => 'sales.attendance.index', 'active' => 'sales.attendance.*',
             'bottom' => ['order' => 4, 'label' => 'Absen']],
            ['key' => 'leaves', 'label' => 'Cuti / Sakit / Izin', 'icon' => 'paper-airplane', 'route' => 'sales.leaves.index', 'active' => 'sales.leaves.*'],
        ]],
        ['label' => 'Komunikasi', 'sheet' => true, 'items' => [
            ['key' => 'messages', 'label' => 'Pesan', 'icon' => 'chat-bubble-left-right', 'route' => 'sales.messages.index', 'active' => 'sales.messages.*',
             'count' => 'messages', 'countLabel' => 'belum dibaca', 'poll' => 'sales.messages.unread-count'],
        ]],
        ['label' => 'Akun', 'sheet' => false, 'items' => [
            ['key' => 'profile', 'label' => 'Profil Saya', 'icon' => 'user-circle', 'route' => 'sales.profile.edit', 'active' => 'sales.profile.*',
             'sidebar' => false],
        ]],
    ],
];
