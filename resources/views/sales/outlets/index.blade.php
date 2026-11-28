{{-- Outlet (Sales): outlet aktif di area kerja hari ini. --}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $hasFilters = collect($filters)->contains(fn ($v) => $v !== '');
    $kpis = [
        ['label' => 'Total outlet', 'value' => $stats['total'], 'class' => 'text-blue-700 dark:text-blue-400', 'status' => ''],
        ['label' => 'Belum order', 'value' => $stats['belum'], 'class' => 'text-slate-600 dark:text-slate-300', 'status' => 'belum_order'],
        ['label' => 'NOO', 'value' => $stats['noo'], 'class' => 'text-emerald-700 dark:text-emerald-400', 'status' => 'noo'],
        ['label' => 'ROO', 'value' => $stats['roo'], 'class' => 'text-blue-700 dark:text-blue-400', 'status' => 'roo'],
    ];
@endphp

<x-sales-layout title="Outlet" :flash="false">
    <x-page-header label="KUNJUNGAN" title="Outlet" :subtitle="$areaName ? 'Outlet aktif di area '.$areaName.'.' : 'Anda belum punya area kerja.'">
        <x-slot:actions>
            @if ($areaName)
                <x-page-header-button :href="route('sales.outlets.create')">Daftarkan outlet baru</x-page-header-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <a href="{{ route('sales.outlets.index', array_filter(['status' => $kpi['status']])) }}"
                   @class([$card, 'block p-4 hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:p-5 dark:hover:border-slate-600',
                           'border-blue-700 ring-1 ring-blue-700 dark:border-blue-500 dark:ring-blue-500' => $kpi['status'] !== '' && $filters['status'] === $kpi['status']])>
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $kpi['label'] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $kpi['class'] }}">{{ $kpi['value'] }}</p>
                </a>
            @endforeach
        </div>

        <section aria-label="Daftar outlet" class="{{ $card }}">
            <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <x-filter-bar :action="route('sales.outlets.index')" label="Filter outlet" grid="md:grid-cols-3"
                              :active="$hasFilters" :summary="'Menampilkan '.$outlets->total().' outlet'">
                    <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari" placeholder="Nama, kode, pemilik, alamat" />
                    <div class="min-w-0">
                        <x-input-label for="filter-status" value="Status order" />
                        <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                </x-filter-bar>
            </div>

            @if ($outlets->isEmpty())
                <p class="px-4 py-12 text-center text-sm text-slate-600 dark:text-slate-400">{{ $hasFilters ? 'Tidak ada outlet yang cocok dengan filter.' : 'Belum ada outlet di area ini.' }}</p>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-800" data-testid="outlet-list">
                    @foreach ($outlets as $o)
                        <li>
                            <a href="{{ route('sales.outlets.show', $o) }}" class="flex items-start justify-between gap-3 px-4 py-4 hover:bg-slate-50 sm:px-6 dark:hover:bg-slate-800/50">
                                <div class="min-w-0">
                                    <p class="break-words font-semibold text-slate-900 dark:text-slate-100">{{ $o->name }}</p>
                                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $o->code }} · {{ $o->type_label }}{{ $o->owner_name ? ' · '.$o->owner_name : '' }}</p>
                                    <p class="truncate text-sm text-slate-600 dark:text-slate-400">{{ $o->address }}</p>
                                    @if ($o->has_pending_change)
                                        <p class="text-xs font-semibold text-amber-700 dark:text-amber-400">Perubahan data menunggu approval</p>
                                    @endif
                                </div>
                                <span class="shrink-0 text-sm font-bold {{ $o->order_status?->textClass() }}">{{ $o->order_status_label }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($outlets->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">{{ $outlets->onEachSide(1)->links('pagination.master') }}</div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-sales-layout>
