{{--
    Validasi pembayaran konsinyasi buatan Sales (ASM area pembayaran). Detail di partial bersama
    consignments._payment-detail; panel keputusan di asm.sales-consignments._decision.
    Variabel: $payment (DETAIL_RELATIONS), $summary, $pending, $logs, $fromApproval
--}}
@php
    $query = $fromApproval ? ['from' => 'approval'] : [];
@endphp

<x-asm-layout title="Validasi Pembayaran" :breadcrumbs="[
    ['label' => 'Approval', 'url' => route('asm.approval.index')],
    ['label' => $payment->number],
]" :flash="false">
    @include('consignments._payment-detail', [
        'payment' => $payment,
        'summary' => $summary,
        'backUrl' => route('asm.approval.index'),
        'backLabel' => 'Approval',
        'visitDetailUrl' => null,
        'outletUrl' => $payment->outlet && ! $payment->outlet->trashed() ? route('asm.consignments.stock.show', $payment->outlet_id) : null,
        'cancelUrl' => null,
    ])

    @include('asm.sales-consignments._decision', [
        'pending' => $pending,
        'subjectLabel' => 'pembayaran',
        'number' => $payment->number,
        'effect' => 'Bila divalidasi, tagihan outlet berkurang sebesar nominal pembayaran. Periksa bukti pembayaran di atas.',
        'validateUrl' => route('asm.sales-consignment-payments.validate', ['payment' => $payment->id] + $query),
        'rejectUrl' => route('asm.sales-consignment-payments.reject', ['payment' => $payment->id] + $query),
        'logs' => $logs,
    ])
</x-asm-layout>
