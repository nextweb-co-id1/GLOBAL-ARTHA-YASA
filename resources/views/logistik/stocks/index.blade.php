{{--
    Stok Produk (Logistik): saldo stok SKU aktif per area (read-only) + pintasan ajukan
    Input Stok / Edit Stok. Semua area: angka = total, status = terburuk di area aktif.
--}}
@php
    use App\Enums\StockStatus;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $hasFilters = collect($filters)->contains(fn ($v) => $v !== '');
    $areaName = $areaId ? $areas->firstWhere('id', $areaId)?->name : null;
    $status = fn ($p) => $areaId ? $p->stockStatusFor($areaId) : $p->stockSummary($activeAreaIds)['status'];
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300';
    $query = fn ($p) => array_filter(['product' => $p->id, 'area' => $areaId]);

    $kpis = [
        ['label' => 'SKU aktif', 'value' => $stats['products'], 'class' => 'text-blue-700 dark:text-blue-400', 'stock' => ''],
        ['label' => 'Menipis', 'value' => $stats['low'], 'class' => 'text-amber-700 dark:text-amber-400', 'stock' => StockStatus::Menipis->value],
        ['label' => 'Habis', 'value' => $stats['out'], 'class' => 'text-red-700 dark:text-red-400', 'stock' => StockStatus::Habis->value],
    ];
@endphp

<x-logistik-layout title="Stok Produk" :flash="false">
    <x-page-header label="STOK" title="Stok Produk"
                   :subtitle="$areaName ? 'Saldo stok di area '.$areaName.'.' : 'Saldo stok semua area. Pilih area untuk melihat stok per area.'">
        <x-slot:actions>
            <x-page-header-button :href="route('logistik.stock-inputs.create', array_filter(['area' => $areaId]))">Input Stok</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <a href="{{ route('logistik.stocks.index', array_filter(['area' => $filters['area'], 'stock' => $kpi['stock']])) }}"
                   @class([$card, 'block p-4 hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:p-5 dark:hover:border-slate-600',
                           'border-blue-700 ring-1 ring-blue-700 dark:border-blue-500 dark:ring-blue-500' => $kpi['stock'] !== '' && $filters['stock'] === $kpi['stock']])>
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $kpi['label'] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $kpi['class'] }}">{{ $num($kpi['value']) }}</p>
                </a>
            @endforeach
            <div class="{{ $card }} p-4 sm:p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Pengajuan menunggu</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['pending']) }}</p>
            </div>
        </div>

        <section aria-label="Daftar stok produk" class="{{ $card }}">
            <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <x-filter-bar :action="route('logistik.stocks.index')" label="Filter stok" grid="md:grid-cols-2 lg:grid-cols-4"
                              :active="$hasFilters" :summary="'Menampilkan '.$num($products->total()).' SKU'">
                    <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari" placeholder="Nama, SKU, atau barcode" />
                    <div class="min-w-0">
                        <x-input-label for="filter-area" value="Area" />
                        <x-select-input id="filter-area" name="area" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua area</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}" @selected($filters['area'] === (string) $area->id)>{{ $area->name }}{{ $area->is_active ? '' : ' (nonaktif)' }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-stock" value="Status stok" />
                        <x-select-input id="filter-stock" name="stock" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach (StockStatus::cases() as $s)
                                <option value="{{ $s->value }}" @selected($filters['stock'] === $s->value)>{{ $s->label() }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                </x-filter-bar>
            </div>

            @if ($products->isEmpty())
                <div class="px-4 py-12 text-center">
                    @if ($hasFilters)
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada SKU yang cocok dengan filter.</p>
                    @else
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada SKU aktif.</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ajukan SKU baru lewat menu Input SKU; stok bisa diisi setelah disetujui Master.</p>
                    @endif
                </div>
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[760px] text-left text-sm" data-testid="stock-table">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="py-3 pl-6 pr-3">Produk</th>
                                <th scope="col" class="px-3 py-3">Satuan</th>
                                <th scope="col" class="px-3 py-3 text-right">{{ $areaName ? 'Stok' : 'Total stok' }}</th>
                                <th scope="col" class="px-3 py-3 text-right">Min.</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($products as $p)
                                @php $st = $status($p); @endphp
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3">
                                        <a href="{{ route('logistik.products.show', $p) }}" class="font-semibold text-slate-900 hover:underline dark:text-slate-100">{{ $p->name }}</a>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $p->sku }}
                                            @if ($pending[$p->id] ?? false)
                                                · <span class="font-semibold text-blue-700 dark:text-blue-400">{{ $pending[$p->id] }} pengajuan menunggu</span>
                                            @endif
                                        </p>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $p->unit_label }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num((int) $p->stock_qty) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-600 dark:text-slate-400">{{ $num($p->min_stock) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $st->textClass() }}">{{ $st->label() }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <div class="inline-flex items-center gap-4">
                                            <a href="{{ route('logistik.stock-inputs.create', $query($p)) }}" class="{{ $actionLink }}" aria-label="Input stok {{ $p->name }}">Input</a>
                                            <a href="{{ route('logistik.stock-edits.create', $query($p)) }}" class="{{ $actionLink }}" aria-label="Edit stok {{ $p->name }}">Edit</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <ul class="space-y-3 p-4 md:hidden">
                    @foreach ($products as $p)
                        @php $st = $status($p); @endphp
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('logistik.products.show', $p) }}" class="break-words font-bold text-slate-900 dark:text-slate-100">{{ $p->name }}</a>
                                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $p->sku }} · {{ $p->unit_label }}</p>
                                </div>
                                <span class="shrink-0 text-sm font-bold {{ $st->textClass() }}">{{ $st->label() }}</span>
                            </div>
                            <p class="mt-2 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $num((int) $p->stock_qty) }}
                                <span class="text-sm font-normal text-slate-500 dark:text-slate-400">/ min. {{ $num($p->min_stock) }}</span></p>
                            @if ($pending[$p->id] ?? false)
                                <p class="text-sm font-semibold text-blue-700 dark:text-blue-400">{{ $pending[$p->id] }} pengajuan menunggu</p>
                            @endif
                            <div class="mt-2 flex justify-end gap-x-5">
                                <a href="{{ route('logistik.stock-inputs.create', $query($p)) }}" class="{{ $actionLink }}">Input stok</a>
                                <a href="{{ route('logistik.stock-edits.create', $query($p)) }}" class="{{ $actionLink }}">Edit stok</a>
                            </div>
                        </li>
                    @endforeach
                </ul>

                @if ($products->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $products->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-logistik-layout>
