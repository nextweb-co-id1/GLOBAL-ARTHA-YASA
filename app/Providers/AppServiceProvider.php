<?php

namespace App\Providers;

use App\Models\SalesAreaRotation;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\AsmApprovalInboxService;
use App\Services\MessageService;
use App\Services\SettingService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Satu instance per request: pengaturan cukup dibaca sekali.
        $this->app->singleton(SettingService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Set pagination view default untuk seluruh aplikasi
        Paginator::defaultView('vendor.pagination.app');
        
        // Parameter {managedUser} di halaman Pengguna (master) hanya menerima akun
        // ASM/Logistik yang belum dihapus (SoftDeletes). Akun master, Sales, atau yang
        // sudah dihapus -> 404.
        // Didaftarkan di sini (bukan di file route) supaya tetap berlaku saat route di-cache.
        Route::bind('managedUser', fn (string $value) => User::query()
            ->whereKey($value)
            ->whereIn('role', User::MANAGEABLE_ROLES)
            ->firstOrFail());

        // Parameter {salesAccount} di halaman Akun Sales (ASM) hanya menerima akun Sales milik
        // ASM yang login (asm_id). Sales milik ASM lain, bukan sales, atau terhapus -> 404.
        Route::bind('salesAccount', fn (string $value) => User::query()
            ->whereKey($value)
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', auth()->id() ?? 0)
            ->firstOrFail());

        // Parameter {salesRotation} di halaman Rotasi Area Sales (ASM) hanya menerima rotasi
        // milik sales dari ASM yang login. Rotasi sales ASM lain -> 404.
        Route::bind('salesRotation', fn (string $value) => SalesAreaRotation::query()
            ->whereKey($value)
            ->ownedByAsm(auth()->id() ?? 0)
            ->firstOrFail());

        // Nama aplikasi dari pengaturan (tabel settings), supaya semua yang memakai
        // config('app.name') ikut berubah. Dilewati bila tabel belum ada (migrate, test).
        try {
            if (Schema::hasTable('settings')) {
                config(['app.name' => $this->app->make(SettingService::class)->get('app_name')]);
            }
        } catch (Throwable) {
            // Database belum siap: tetap pakai nilai di config/app.php.
        }

        // $appBrand (nama, perusahaan, singkatan, logo) tersedia di semua view.
        // Dihitung saat view dirender (bukan saat boot), jadi selalu nilai terbaru;
        // SettingService mengingat hasilnya selama request, tanpa query berulang.
        View::composer('*', function ($view) {
            $view->with('appBrand', $this->app->make(SettingService::class)->brand());
        });

        // Jumlah pengajuan menunggu untuk menu "Approval" di sidebar master.
        // Cache 60 detik (config approvals.menu_count_ttl), dihapus setiap ada keputusan.
        View::composer('layouts.master', function ($view) {
            $view->with('pendingApprovals', $this->app->make(ApprovalInboxService::class)->menuCount());

            // Message Box belum dibaca (tanpa cache: langsung berubah setelah dibaca).
            // Diperbarui di browser lewat polling master.messages.unread-count tiap 60 detik.
            $user = auth()->user();
            $view->with('unreadMessages', $user ? $this->app->make(MessageService::class)->unreadCountFor($user) : 0);
        });

        // Jumlah item menunggu persetujuan ASM (order Sales, laporan konsinyasi) untuk menu
        // "Approval" di sidebar ASM. Cache 60 detik, dihapus setelah ASM memutuskan.
        View::composer('layouts.asm', function ($view) {
            $user = auth()->user();
            $view->with('asmApprovalCount', $user && $user->isAsm()
                ? $this->app->make(AsmApprovalInboxService::class)->menuCount($user)
                : 0);
        });
    }
}
