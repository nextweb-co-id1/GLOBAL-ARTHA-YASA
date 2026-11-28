{{--
    Validasi dokumen Titip / Retur buatan Sales (ASM area dokumen). Detail di partial bersama
    consignments._document-detail; panel keputusan di asm.sales-consignments._decision.
    Variabel: $document (DETAIL_RELATIONS), $pending, $logs, $fromApproval
--}}
@php
    use App\Enums\ConsignmentDocumentType;

    $query = $fromApproval ? ['from' => 'approval'] : [];
    $isTitip = $document->type === ConsignmentDocumentType::Titip;
@endphp

<x-asm-layout :title="'Validasi '.$document->type_label" :breadcrumbs="[
    ['label' => 'Approval', 'url' => route('asm.approval.index')],
    ['label' => $document->number],
]" :flash="false">
    @include('consignments._document-detail', [
        'document' => $document,
        'backUrl' => route('asm.approval.index'),
        'backLabel' => 'Approval',
        'visitDetailUrl' => null,
        'outletUrl' => $document->outlet && ! $document->outlet->trashed() ? route('asm.consignments.stock.show', $document->outlet_id) : null,
        'cancelUrl' => null,
    ])

    @include('asm.sales-consignments._decision', [
        'pending' => $pending,
        'subjectLabel' => $isTitip ? 'titip' : 'retur',
        'number' => $document->number,
        'effect' => $isTitip
            ? 'Bila divalidasi, stok area berkurang dan stok konsinyasi outlet bertambah sesuai item di atas.'
            : 'Bila divalidasi, stok konsinyasi outlet berkurang; item kondisi baik kembali ke stok area, item rusak dicatat sebagai kerugian.',
        'validateUrl' => route('asm.sales-consignments.validate', ['document' => $document->id] + $query),
        'rejectUrl' => route('asm.sales-consignments.reject', ['document' => $document->id] + $query),
        'logs' => $logs,
    ])
</x-asm-layout>
