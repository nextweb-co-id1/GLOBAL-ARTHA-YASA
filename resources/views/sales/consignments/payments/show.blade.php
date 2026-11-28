{{-- Detail pembayaran konsinyasi (Sales, milik sendiri). Isi di partial bersama consignments._payment-detail (juga dipakai master). --}}
<x-sales-layout title="Detail Pembayaran" :breadcrumbs="[
    ['label' => 'Konsinyasi', 'url' => route('sales.consignments.index')],
    ['label' => 'Pembayaran', 'url' => route('sales.consignments.payments.index')],
    ['label' => $payment->number],
]" :flash="false">
    @include('consignments._payment-detail', [
        'payment' => $payment,
        'summary' => $summary,
        'backUrl' => route('sales.consignments.payments.index'),
        'backLabel' => 'Riwayat Pembayaran',
        'visitDetailUrl' => $payment->visit && Route::has('sales.visits.show') ? route('sales.visits.show', $payment->visit) : null,
        'outletUrl' => $payment->outlet && ! $payment->outlet->trashed() ? route('sales.consignments.stock.show', $payment->outlet_id) : null,
        'cancelUrl' => $cancelUrl,
    ])
</x-sales-layout>
