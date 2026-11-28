{{--
    Detail kunjungan (Sales, milik sendiri). Isi di partial bersama visits._detail (juga dipakai ASM & master).
    Kunjungan berjalan: tombol Take Order / Titip (bila route modulnya ada) di atas detail.
--}}
@php
    use Illuminate\Support\Facades\Route;

    $running = $visit->isRunning() && $visit->user_id === auth()->id();
    $hasActions = $running && (Route::has('sales.visits.take-order') || Route::has('sales.visits.consignment'));
@endphp

<x-sales-layout title="Detail Kunjungan" :breadcrumbs="[
    ['label' => 'Kunjungan', 'url' => route('sales.visits.index')],
    ['label' => 'Detail'],
]" :flash="false">
    @include('visits._detail', [
        'visit' => $visit,
        'backUrl' => route('sales.visits.index'),
        'reportUrl' => $running ? route('sales.visits.report', $visit) : null,
    ])

    @if ($hasActions)
        <section aria-labelledby="visit-actions-title" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 id="visit-actions-title" class="mb-3 text-base font-semibold text-slate-900 dark:text-slate-100">Order &amp; Titip</h2>
            @include('sales.visits._orders', ['visit' => $visit])
        </section>
    @endif
</x-sales-layout>
