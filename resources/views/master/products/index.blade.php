@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $products Dikirim controller (->paginate()->withQueryString()). */
    use App\Enums\ProductApprovalStatus;
    use App\Enums\StockStatus;
    use App\Http\Controllers\Master\ProductController;
    use App\Models\Product;
    use App\Services\ProductTrendService;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $rp = fn (int $n) => Product::rupiah($n);
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionLink = 'inline-flex min-h-[44px] items-center text-sm '.$link.' md:min-h-0';
    $muted = 'text-slate-500 dark:text-slate-400';

    // Filter aktif = berbeda dari default (periode 30 hari, urutan Terlaris, SKU disetujui).
    $activeCount = collect($filters)->filter(fn ($v, $k) => match ($k) {
        'periode' => $v !== ProductTrendService::DEFAULT_PERIOD,
        'sort' => $v !== ProductController::DEFAULT_SORT,
        default => $v !== '',
    })->count();
    $hasFilters = $activeCount > 0;

    // Link Lihat membawa periode & area supaya detail memakai angka yang sama.
    $detailParams = array_filter(['periode' => $filters['periode'] !== ProductTrendService::DEFAULT_PERIOD ? $filters['periode'] : '', 'area' => $filters['area']]);
    $detailUrl = fn (Product $p) => route('master.products.show', ['product' => $p] + $detailParams);

    $trendOf = fn (Product $p) => ProductTrendService::present(ProductTrendService::trend((int) $p->sold_qty, (int) $p->prev_qty));

    // Stok: area terpilih, atau total semua area (merah bila ada area aktif di bawah minimum).
    $stockOf = function (Product $p) use ($areaId, $activeAreaIds) {
        if ($areaId !== null) {
            $status = StockStatus::for((int) $p->stock_qty, (int) $p->min_stock);

            return [$status, $status === StockStatus::Aman ? null : $status->label()];
        }
        // Hanya area aktif yang pernah diberi stok SKU ini (area yang tidak pernah distok tidak dihitung "habis").
        $stocked = array_values(array_intersect($activeAreaIds, $p->stocks->pluck('area_id')->all()));
        if ($stocked === []) {
            return [StockStatus::Habis, 'Belum ada stok'];
        }
        $summary = $p->stockSummary($stocked);

        return [$summary['status'], $summary['status'] === StockStatus::Aman ? null : $summary['status']->label().' di '.$summary['areas'].' area'];
    };
    $stockClass = fn (StockStatus $s) => $s === StockStatus::Aman ? 'text-slate-900 dark:text-slate-100' : 'text-red-700 dark:text-red-400';

    // Keterangan status SKU (nonaktif / menunggu / ditolak); SKU aktif tanpa keterangan.
    $statusNote = function (Product $p) {
        if ($p->approval_status !== ProductApprovalStatus::Approved) {
            return [$p->approval_status->label(), $p->approval_status->textClass()];
        }

        return $p->is_active ? null : ['Nonaktif', 'text-slate-500 dark:text-slate-400'];
    };

    $periodText = $range['label'].' ('.$range['from']->locale('id')->isoFormat('D MMM').' – '.$range['to']->locale('id')->isoFormat('D MMM YYYY').')';
@endphp

<x-master-layout title="Produk" :flash="false">
    {{-- 1. Header band --}}
    <x-page-header label="PRODUK" title="Produk" subtitle="Pantau SKU, penjualan, tren, dan stok per area.">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400">SKU &amp; stok diinput Logistik dan disetujui Master lewat menu Approval.</p>
    </x-page-header>

    {{-- 2. Kartu ringkasan (mengikuti periode & area), menimpa header band --}}
    <x-page-overlap>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total SKU Aktif</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['active']) }}</p>
                <p class="mt-1 text-xs {{ $muted }}">{{ $num($stats['inactive']) }} nonaktif</p>
            </div>
            <div class="{{ $card }} min-w-0 p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Produk Terlaris</p>
                @if ($stats['best'])
                    <p class="mt-1 truncate text-lg font-bold text-emerald-700 dark:text-emerald-400" title="{{ $stats['best']['product']->name }}">{{ $stats['best']['product']->name }}</p>
                    <p class="mt-1 text-xs {{ $muted }}"><span class="tabular-nums">{{ $num($stats['best']['qty']) }}</span> {{ $stats['best']['product']->unit?->label() }} terjual</p>
                @else
                    <p class="mt-1 text-lg font-bold text-slate-500 dark:text-slate-400">-</p>
                    <p class="mt-1 text-xs {{ $muted }}">Belum ada penjualan</p>
                @endif
            </div>
            <div class="{{ $card }} min-w-0 p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total Terjual</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($stats['qty']) }}</p>
                <p class="mt-1 truncate text-xs {{ $muted }}" title="{{ $rp($stats['omzet']) }}">Omzet <span class="font-semibold tabular-nums text-slate-700 dark:text-slate-300">{{ $rp($stats['omzet']) }}</span></p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">SKU Tidak Terjual</p>
                <p @class(['mt-1 text-3xl font-bold tabular-nums', 'text-red-700 dark:text-red-400' => $stats['unsold'] > 0, 'text-slate-700 dark:text-slate-300' => $stats['unsold'] === 0])>{{ $num($stats['unsold']) }}</p>
                <p class="mt-1 text-xs {{ $muted }}">SKU aktif di periode ini</p>
            </div>
        </div>
    </x-page-overlap>

    {{-- SKU menunggu approval: tidak masuk daftar default (belum bisa dijual). --}}
    @if ($stats['pending'] > 0 && $filters['approval'] === '')
        <div role="status" class="mt-6 flex flex-col gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:gap-4 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
            <p>{{ $num($stats['pending']) }} SKU baru dari Logistik menunggu approval dan belum tampil di daftar.</p>
            <span class="flex shrink-0 gap-4">
                <a href="{{ route('master.products.index', ['approval' => 'pending']) }}" class="inline-flex min-h-[44px] items-center rounded font-semibold underline hover:text-amber-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-700 sm:min-h-0 dark:hover:text-amber-100">Lihat SKU</a>
                <a href="{{ route('master.approvals.index', ['jenis' => 'product_sku']) }}" class="inline-flex min-h-[44px] items-center rounded font-semibold underline hover:text-amber-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-700 sm:min-h-0 dark:hover:text-amber-100">Tinjau di Approval</a>
            </span>
        </div>
    @elseif ($filters['approval'] !== '')
        <div role="status" class="mt-6 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700 shadow-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
            Menampilkan SKU <span class="font-semibold">{{ mb_strtolower(ProductApprovalStatus::from($filters['approval'])->label()) }}</span>. SKU ini belum bisa dijual.
            <a href="{{ route('master.approvals.index', ['jenis' => 'product_sku']) }}" class="{{ $link }} ml-1">Tinjau di Approval</a>
        </div>
    @endif

    {{-- 3. Kartu utama: filter, daftar, paginasi --}}
    <section aria-label="Daftar produk" class="{{ $card }} mt-6 p-4 sm:p-6">
        <x-filter-bar :action="route('master.products.index')" label="Filter produk"
                      :active="$hasFilters" clear-label="Atur ulang" mobile-toggle :active-count="$activeCount"
                      :hidden="['approval' => $filters['approval']]"
                      :summary="$num($products->total()).' produk ditemukan · '.$periodText.($filters['area'] !== '' ? ' · '.($areaOptions[$filters['area']] ?? '') : '')"
                      grid="md:grid-cols-2 lg:grid-cols-4">
            <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" placeholder="Nama atau kode SKU" />
            <div class="min-w-0">
                <x-input-label for="filter-periode" value="Periode" />
                <x-select-input id="filter-periode" name="periode" class="mt-1.5 block h-11 w-full">
                    @foreach ($periods as $value => $label)
                        <option value="{{ $value }}" @selected($filters['periode'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-area" value="Area" />
                <x-searchable-select id="filter-area" name="area" :options="$areaOptions" :selected="$filters['area']"
                                     placeholder="Semua area" empty-text="Tidak ada area" class="mt-1.5" />
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-category" value="Kategori" />
                <x-select-input id="filter-category" name="category" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat }}" @selected($filters['category'] === $cat)>{{ $cat }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-unit" value="Satuan" />
                <x-select-input id="filter-unit" name="unit" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach ($units as $value => $label)
                        <option value="{{ $value }}" @selected($filters['unit'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0 md:col-span-2">
                <x-input-label for="filter-sort" value="Urutkan" />
                <x-select-input id="filter-sort" name="sort" class="mt-1.5 block h-11 w-full">
                    @foreach ($sorts as $value => $label)
                        <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </div>
        </x-filter-bar>

        @if ($products->isEmpty())
            {{-- Empty state (pola /master/outlets & /master/daily-tasks) --}}
            <div class="px-4 py-12 text-center">
                @if ($totalProducts === 0)
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada produk.</p>
                    <p class="mt-1 text-sm {{ $muted }}">SKU ditambahkan oleh Logistik lalu disetujui Master.</p>
                @else
                    <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada produk yang cocok dengan filter.</p>
                    <a href="{{ route('master.products.index') }}" class="{{ $link }} mt-2 inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Atur ulang</a>
                @endif
            </div>
        @else
            {{-- Desktop & tablet (md ke atas): tabel. Scroll horizontal hanya di dalam kotak ini. --}}
            <div class="-mx-4 mt-2 hidden overflow-x-auto sm:-mx-6 md:block">
                <table class="w-full min-w-[960px] text-left text-sm">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                            <th scope="col" class="w-12 py-3 pl-6 pr-3">#</th>
                            <th scope="col" class="px-3 py-3">SKU</th>
                            <th scope="col" class="px-3 py-3 text-right">Harga</th>
                            <th scope="col" class="px-3 py-3 text-right">Terjual</th>
                            <th scope="col" class="px-3 py-3 text-right">Omzet</th>
                            <th scope="col" class="px-3 py-3">Tren</th>
                            <th scope="col" class="px-3 py-3 text-right">Stok{{ $filters['area'] !== '' ? ' area' : '' }}</th>
                            <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($products as $p)
                            @php
                                $t = $trendOf($p);
                                [$stockStatus, $stockNote] = $stockOf($p);
                                $note = $statusNote($p);
                                $stockValue = $areaId !== null ? (int) $p->stock_qty : $p->total_stock;
                            @endphp
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="py-3 pl-6 pr-3 tabular-nums {{ $muted }}">{{ $products->firstItem() + $loop->index }}</td>
                                <td class="min-w-[14rem] px-3 py-3">
                                    <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $p->name }}</p>
                                    <p class="text-xs {{ $muted }}">
                                        {{ $p->sku }} · {{ $p->unit_label }}{{ $p->category ? ' · '.$p->category : '' }}
                                        @if ($note)<span class="font-semibold {{ $note[1] }}"> · {{ $note[0] }}</span>@endif
                                        @if ($p->approval_status === ProductApprovalStatus::Pending)
                                            · <a href="{{ route('master.approvals.show', ['product_sku', $p->id]) }}" class="{{ $link }}">Tinjau</a>
                                        @endif
                                    </p>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $rp((int) $p->selling_price) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num((int) $p->sold_qty) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $rp((int) $p->sold_omzet) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $t['class'] }}" title="Periode sebelumnya: {{ $num((int) $p->prev_qty) }}">
                                    {{ $t['label'] }}@if ($t['text'] !== '') <span class="font-normal tabular-nums">{{ $t['text'] }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right">
                                    <p class="font-semibold tabular-nums {{ $stockClass($stockStatus) }}">{{ $num($stockValue) }}</p>
                                    @if ($stockNote)
                                        <p class="text-xs text-red-700 dark:text-red-400">{{ $stockNote }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                    <a href="{{ $detailUrl($p) }}" class="{{ $actionLink }}" aria-label="Lihat {{ $p->name }}">Lihat</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile (di bawah md): kartu per produk --}}
            <ul class="mt-4 space-y-3 md:hidden">
                @foreach ($products as $p)
                    @php
                        $t = $trendOf($p);
                        [$stockStatus, $stockNote] = $stockOf($p);
                        $note = $statusNote($p);
                        $stockValue = $areaId !== null ? (int) $p->stock_qty : $p->total_stock;
                    @endphp
                    <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                        <div class="flex items-start gap-3">
                            <span class="w-7 shrink-0 pt-0.5 text-sm font-semibold tabular-nums {{ $muted }}">#{{ $products->firstItem() + $loop->index }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="min-w-0 break-words font-bold text-slate-900 dark:text-slate-100">{{ $p->name }}</p>
                                    <span class="shrink-0 text-sm font-bold {{ $t['class'] }}">{{ $t['label'] }}@if ($t['text'] !== '') <span class="font-normal">{{ $t['text'] }}</span>@endif</span>
                                </div>
                                <p class="mt-0.5 break-words text-sm {{ $muted }}">
                                    {{ $p->sku }} · {{ $p->unit_label }}
                                    @if ($note)<span class="font-semibold {{ $note[1] }}"> · {{ $note[0] }}</span>@endif
                                </p>
                            </div>
                        </div>
                        <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 {{ $muted }}">Harga</dt>
                                <dd class="min-w-0 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $rp((int) $p->selling_price) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 {{ $muted }}">Terjual</dt>
                                <dd class="min-w-0 text-right tabular-nums font-semibold text-slate-900 dark:text-slate-100">{{ $num((int) $p->sold_qty) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 {{ $muted }}">Omzet</dt>
                                <dd class="min-w-0 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $rp((int) $p->sold_omzet) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 {{ $muted }}">Stok{{ $filters['area'] !== '' ? ' area' : '' }}</dt>
                                <dd class="min-w-0 text-right">
                                    <span class="font-semibold tabular-nums {{ $stockClass($stockStatus) }}">{{ $num($stockValue) }}</span>
                                    @if ($stockNote)<span class="block text-xs text-red-700 dark:text-red-400">{{ $stockNote }}</span>@endif
                                </dd>
                            </div>
                        </dl>
                        <div class="mt-2 flex justify-end">
                            <a href="{{ $detailUrl($p) }}" class="{{ $actionLink }}" aria-label="Lihat {{ $p->name }}">Lihat</a>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{-- Paginasi global (sama dengan /master/outlets) --}}
            {{ $products->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'produk']) }}
        @endif
    </section>
</x-master-layout>
