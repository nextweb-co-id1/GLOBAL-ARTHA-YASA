{{--
    Layout panel ASM: pembungkus tipis layouts/panel dengan konfigurasi ASM.
    Menu dari config/menus/asm.php (hanya item yang route-nya sudah ada).
    Angka approval (menunggu persetujuan ASM di area) dikirim dari View::composer layouts.asm
    di AppServiceProvider. Bottom nav tidak diubah.
--}}
@include('layouts.panel', ['panel' => [
    'label' => 'Panel ASM',
    'root' => 'ASM',
    'menu' => \App\Support\PanelMenu::for('asm'),
    // 'messages': percakapan Komunikasi belum dibaca (dipolling lewat asm.messages.unread-count).
    'counts' => [
        'approvals' => $asmApprovalCount ?? 0,
        'messages' => auth()->check() && auth()->user()->isAsm() ? app(\App\Services\MessageService::class)->unreadCountFor(auth()->user()) : 0,
    ],
    // Titik hijau di menu Kunjungan selama ASM punya kunjungan berjalan (satu query ringan).
    'dots' => ['activeVisit' => auth()->check() && \App\Models\Visit::query()->where('user_id', auth()->id())->running()->exists()],
    'pollUrl' => \Illuminate\Support\Facades\Route::has('asm.messages.unread-count') ? route('asm.messages.unread-count') : null,
    'profileRoute' => 'asm.profile.edit',
    'profileActive' => 'asm.profile.*',
]])
