{{--
    Layout panel Logistik: pembungkus tipis layouts/panel dengan konfigurasi Logistik.
    Menu dari config/menus/logistik.php: Beranda saja; sheet "Lainnya" berisi Profil Saya & Keluar.
    Tanpa angka badge maupun pembaruan berkala.
--}}
@include('layouts.panel', ['panel' => [
    'label' => 'Panel Logistik',
    'root' => 'Logistik',
    'menu' => \App\Support\PanelMenu::for('logistik'),
    'profileRoute' => 'logistik.profile.edit',
    'profileActive' => 'logistik.profile.*',
]])
