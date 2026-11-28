{{--
    Daftar pengajuan Input Stok / Edit Stok (Logistik). Dipakai bersama kedua menu:
    $type (StockRequestType), $route (prefix nama route), $isInput.
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $date = fn ($d) => $d?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH:mm');
    $hasFilters = collect($filters)->contains(fn ($v) => $v !== '');
    $title = $isInput ? 'Input Stok' : 'Edit Stok';
    $qtyLabel = $isInput ? 'Jumlah masuk' : 'Stok baru';
    $qtyText = fn ($r) => $isInput ? '+'.$num($r->quantity) : $num($r->stock_at_request).' → '.$num($r->quantity);
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300';
    $kpis = [
        ['label' => 'Total pengajuan', 'value' => $stats['total'], 'class' => 'text-blue-700 dark:text-blue-400', 'status' => ''],
        ['label' => 'Menunggu', 'value' => $stats['pending'], 'class' => 'text-amber-700 dark:text-amber-400', 'status' => 'pending'],
        ['label' => 'Disetujui', 'value' => $stats['approved'], 'class' => 'text-emerald-700 dark:text-emerald-400', 'status' => 'approved'],
        ['label' => 'Ditolak', 'value' => $stats['rejected'], 'class' => 'text-red-700 dark:text-red-400', 'status' => 'rejected'],
    ];
@endphp

<x-logistik-layout :title="$title" :flash="false">
    <x-page-header label="STOK" :title="$title"
                   :subtitle="$isInput ? 'Ajukan stok masuk per area. Stok bertambah setelah disetujui Master.' : 'Ajukan koreksi angka stok per area. Stok berubah setelah disetujui Master.'">
        <x-slot:actions>
            <x-page-header-button :href="route($route.'.create')">Ajukan {{ $title }}</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <a href="{{ route($route.'.index', array_filter(['status' => $kpi['status']])) }}"
                   @class([$card, 'block p-4 hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:p-5 dark:hover:border-slate-600',
                           'border-blue-700 ring-1 ring-blue-700 dark:border-blue-500 dark:ring-blue-500' => $kpi['status'] !== '' && $filters['status'] === $kpi['status']])>
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $kpi['label'] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $kpi['class'] }}">{{ $num($kpi['value']) }}</p>
                </a>
            @endforeach
        </div>

        <section aria-label="Daftar pengajuan {{ mb_strtolower($title) }}" class="{{ $card }}">
            <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <x-filter-bar :action="route($route.'.index')" label="Filter pengajuan" grid="md:grid-cols-2 lg:grid-cols-5"
                              :active="$hasFilters" :summary="'Menampilkan '.$num($requests->total()).' pengajuan'">
                    <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari produk" placeholder="Nama atau SKU" />
                    <div class="min-w-0">
                        <x-input-label for="filter-area" value="Area" />
                        <x-select-input id="filter-area" name="area" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}" @selected($filters['area'] === (string) $area->id)>{{ $area->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-status" value="Status" />
                        <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-mine" value="Pengaju" />
                        <x-select-input id="filter-mine" name="mine" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua Logistik</option>
                            <option value="1" @selected($filters['mine'] === '1')>Milik saya</option>
                        </x-select-input>
                    </div>
                </x-filter-bar>
            </div>

            @if ($requests->isEmpty())
                <div class="px-4 py-12 text-center">
                    @if ($hasFilters)
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada pengajuan yang cocok dengan filter.</p>
                    @else
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada pengajuan {{ mb_strtolower($title) }}.</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ajukan lewat tombol Ajukan {{ $title }}.</p>
                    @endif
                </div>
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[860px] text-left text-sm" data-testid="stock-request-table">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="py-3 pl-6 pr-3">Produk</th>
                                <th scope="col" class="px-3 py-3">Area</th>
                                <th scope="col" class="px-3 py-3 text-right">{{ $qtyLabel }}</th>
                                <th scope="col" class="px-3 py-3">Pengaju</th>
                                <th scope="col" class="px-3 py-3">Diajukan</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($requests as $r)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3">
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $r->product?->name ?? '-' }}</p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $r->product?->sku }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $r->area?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $qtyText($r) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $r->submitter?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $date($r->created_at) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $r->statusClass() }}">{{ $r->statusLabel() }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <a href="{{ route($route.'.show', $r) }}" class="{{ $actionLink }}">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <ul class="space-y-3 p-4 md:hidden">
                    @foreach ($requests as $r)
                        <li>
                            <a href="{{ route($route.'.show', $r) }}" class="block rounded-xl border border-slate-200 bg-slate-50 p-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:border-slate-800 dark:bg-slate-800/40">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="break-words font-bold text-slate-900 dark:text-slate-100">{{ $r->product?->name ?? '-' }}</p>
                                        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $r->area?->name ?? '-' }} · {{ $date($r->created_at) }}</p>
                                    </div>
                                    <span class="shrink-0 text-sm font-bold {{ $r->statusClass() }}">{{ $r->statusLabel() }}</span>
                                </div>
                                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ $qtyLabel }}:
                                    <span class="font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $qtyText($r) }}</span>
                                    · {{ $r->submitter?->name ?? '-' }}</p>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($requests->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $requests->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-logistik-layout>
