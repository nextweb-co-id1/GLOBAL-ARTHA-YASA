{{-- Detail order (Sales, order milik sendiri). Isi di partial bersama orders._detail (juga dipakai master). --}}
@php
    use App\Enums\OrderStatus;
    use Illuminate\Support\Facades\Route;

    $visit = $order->visit;
    $mine = $order->created_by === auth()->id();

    // Halaman Kunjungan Sales dibuat terpisah: link hanya bila route-nya sudah ada.
    $visitDetailUrl = $visit && Route::has('sales.visits.show') ? route('sales.visits.show', $visit) : null;
    $visitUrl = null;
    if ($visit) {
        $visitUrl = $visit->isRunning() && $visit->user_id === auth()->id() && Route::has('sales.visits.index')
            ? route('sales.visits.index')
            : $visitDetailUrl;
    }
@endphp

<x-sales-layout title="Detail Order" :breadcrumbs="[
    ['label' => 'Order', 'url' => route('sales.orders.index')],
    ['label' => $order->number],
]" :flash="false">
    @include('orders._detail', [
        'order' => $order,
        'backUrl' => route('sales.orders.index'),
        'backLabel' => 'Riwayat Order',
        // Take Order: kembali ke halaman Kunjungan bila kunjungan masih berjalan, selain itu ke detailnya.
        'visitUrl' => $visitUrl,
        'visitDetailUrl' => $visitDetailUrl,
        'cancelUrl' => $mine && $order->status === OrderStatus::MenungguVerifikasi ? route('sales.orders.cancel', $order) : null,
    ])

    {{-- Order Sales diverifikasi ASM (Rekap Order); stok dipotong saat verifikasi. --}}
    @if ($order->status === OrderStatus::MenungguVerifikasi)
        <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
            Menunggu verifikasi ASM. Stok baru dipotong setelah order diverifikasi; order masih bisa dibatalkan sampai saat itu.
        </p>
    @endif
</x-sales-layout>
