{{--
    Menu konsinyasi untuk outlet kunjungan berjalan: ringkasan sisa titipan & sisa tagihan, lalu pilihan
    Titip, Lapor terjual, Pembayaran, Retur (yang tidak relevan dinonaktifkan). Versi halaman penuh dari
    bottom sheet "Konsinyasi" di kartu kunjungan (dipakai bila JS tidak aktif / dibuka langsung).
    Variabel: $visit, $outlet (dengan area), $summary (outletSummary).
--}}
@php
    use App\Models\ConsignmentDocument;
    use App\Models\Visit;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-sales-layout title="Konsinyasi" :breadcrumbs="[
    ['label' => 'Kunjungan', 'url' => (Route::has('sales.visits.index') ? route('sales.visits.index') : route('sales.consignments.index'))],
    ['label' => 'Konsinyasi'],
]" :flash="false">
    <x-page-header label="KUNJUNGAN" title="Konsinyasi" :subtitle="$outlet->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="(Route::has('sales.visits.index') ? route('sales.visits.index') : route('sales.consignments.index'))">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        <section class="{{ $card }} border-l-4 border-l-blue-600 p-4 sm:p-5 dark:border-l-blue-500">
            <p class="text-xs font-semibold uppercase tracking-wider text-blue-700 dark:text-blue-400">Kunjungan {{ Visit::clock($visit->check_in_at) }}</p>
            <h2 class="mt-1 break-words text-lg font-bold text-slate-900 dark:text-slate-100">{{ $outlet->name }}</h2>
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ $outlet->code }} · {{ $outlet->area?->name }}</p>
            @include('sales.consignments._summary', ['summary' => $summary])
        </section>

        <section aria-label="Pilihan konsinyasi" class="{{ $card }} p-4 sm:p-5">
            @include('sales.consignments._actions', ['outlet' => $outlet, 'summary' => $summary, 'visit' => $visit])
        </section>
    </x-page-overlap>
</x-sales-layout>
