{{-- Detail dokumen konsinyasi (Sales, milik sendiri). Isi di partial bersama consignments._document-detail (juga dipakai master). --}}
<x-sales-layout :title="'Detail '.$document->type_label" :breadcrumbs="[
    ['label' => 'Konsinyasi', 'url' => route('sales.consignments.index')],
    ['label' => 'Riwayat dokumen', 'url' => route('sales.consignments.documents')],
    ['label' => $document->number],
]" :flash="false">
    @include('consignments._document-detail', [
        'document' => $document,
        'backUrl' => route('sales.consignments.documents'),
        'backLabel' => 'Riwayat Dokumen',
        'visitDetailUrl' => $document->visit && Route::has('sales.visits.show') ? route('sales.visits.show', $document->visit) : null,
        'outletUrl' => $document->outlet && ! $document->outlet->trashed() ? route('sales.consignments.stock.show', $document->outlet_id) : null,
        'cancelUrl' => $cancelUrl,
    ])
</x-sales-layout>
