{{--
    Layout panel Sales: pembungkus tipis layouts/panel dengan konfigurasi Sales.
    Menu dari config/menus/sales.php. Angka badge: pesan belum dibaca (dipolling lewat
    sales.messages.unread-count).
--}}
@include('layouts.panel', ['panel' => [
    'label' => 'Panel Sales',
    'root' => 'Sales',
    'menu' => \App\Support\PanelMenu::for('sales'),
    'counts' => auth()->check() ? ['messages' => app(\App\Services\MessageService::class)->unreadCountFor(auth()->user())] : [],
    'pollUrl' => route('sales.messages.unread-count'),
    'profileRoute' => 'sales.profile.edit',
    'profileActive' => 'sales.profile.*',
]])
