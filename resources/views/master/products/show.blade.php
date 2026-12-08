@php
    use App\Enums\ProductApprovalStatus;
    use App\Models\Product;
    use App\Services\ProductTrendService;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';
    $dl = 'grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2';
    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    $ddBase = 'mt-1 min-w-0 break-words text-sm';
    $dd = $ddBase.' font-medium text-slate-900 dark:text-slate-100';
    $muted = 'font-normal text-slate-500 dark:text-slate-400';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $formatDateTime = fn ($date) => $date?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm');

    $approval = $product->approval_status;
    $activeText = $product->is_active ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400';
    // Status terburuk di area aktif (Habis/Menipis "di N area"), angka tetap total.
    // Area yang tidak pernah diberi stok tidak dihitung; belum pernah distok sama sekali = Habis.
    $neverStocked = $summary['areas'] === 0;
    $totalStatus = $neverStocked ? \App\Enums\StockStatus::Habis : $summary['status'];
    $totalNote = match (true) {
        $neverStocked => ' · belum ada stok',
        $totalStatus === \App\Enums\StockStatus::Aman => '',
        default => ' di '.$summary['areas'].' area',
    };
    $t = ProductTrendService::present($trend);
    $periodText = $range['label'].' ('.$range['from']->locale('id')->isoFormat('D MMM').' – '.$range['to']->locale('id')->isoFormat('D MMM YYYY').')';
    $areaText = $areaId !== null ? ($areaOptions[(string) $areaId] ?? '') : 'Semua area';
    $backUrl = str_starts_with(url()->previous(), route('master.products.index')) && ! str_contains(url()->previous(), '/products/')
        ? url()->previous() : route('master.products.index');
@endphp

<x-master-layout title="Detail Produk" :breadcrumbs="[
    ['label' => 'Produk', 'url' => route('master.products.index')],
    ['label' => 'Detail'],
]" :flash="false">
    <x-page-header label="PRODUK" title="Detail Produk" subtitle="Informasi SKU, penjualan, stok per area, dan riwayat mutasi.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$backUrl">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        {{-- 1. Ringkasan --}}
        <section aria-label="Ringkasan produk" class="{{ $card }} flex flex-col xl:flex-row">
            <div class="flex min-w-0 items-center gap-4 p-5 xl:w-[38%] xl:shrink-0">
                @php $initialBox = 'inline-flex h-16 w-16 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-xl font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400'; @endphp
                @if ($product->photo_url)
                    <img src="{{ $product->photo_url }}" alt="Foto {{ $product->name }}"
                         onerror="this.style.display='none'; this.nextElementSibling.style.display='';"
                         class="h-16 w-16 shrink-0 rounded-lg border border-slate-200 object-cover dark:border-slate-700">
                    <span class="{{ $initialBox }}" style="display: none" aria-hidden="true">{{ $product->initial() }}</span>
                @else
                    <span class="{{ $initialBox }}" aria-hidden="true">{{ $product->initial() }}</span>
                @endif
                <div class="min-w-0">
                    <p class="break-words text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $product->name }}</p>
                    <p class="mt-0.5 break-words text-sm text-slate-500 dark:text-slate-400">{{ $product->sku }}{{ $product->category ? ' · '.$product->category : '' }}</p>
                    <p class="mt-1 text-sm font-bold">
                        @if ($approval === ProductApprovalStatus::Pending)
                            <a href="{{ route('master.approvals.show', ['product_sku', $product->id]) }}"
                               class="rounded hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 {{ $approval->textClass() }}" title="Tinjau di Approval">{{ $approval->label() }}</a>
                        @else
                            <span class="{{ $approval->textClass() }}">{{ $approval->label() }}</span>
                        @endif
                        <span class="font-normal text-slate-400 dark:text-slate-500" aria-hidden="true">·</span>
                        <span class="{{ $activeText }}">{{ $product->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </p>
                </div>
            </div>

            <dl class="grid flex-1 grid-cols-2 content-center gap-x-6 gap-y-4 border-t border-slate-200 p-5 sm:grid-cols-4 xl:border-l xl:border-t-0 dark:border-slate-800">
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Satuan</dt>
                    <dd class="{{ $dd }}">{{ $product->unit_label }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Harga jual</dt>
                    <dd class="{{ $dd }} tabular-nums">{{ Product::rupiah($product->selling_price) }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Total stok</dt>
                    <dd class="{{ $ddBase }} font-bold tabular-nums {{ $totalStatus->textClass() }}">{{ $num($product->total_stock) }} <span class="{{ $muted }}">· {{ $totalStatus->label() }}{{ $totalNote }}</span></dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Stok minimum</dt>
                    <dd class="{{ $dd }} tabular-nums">{{ $num((int) $product->min_stock) }} <span class="{{ $muted }}">per area</span></dd>
                </div>
            </dl>
        </section>

        {{-- 2. Penjualan: filter periode & area, ringkasan, grafik harian --}}
        <section aria-labelledby="card-sales-heading" class="{{ $card }}">
            <div class="{{ $cardHeader }}">
                <h2 id="card-sales-heading" class="{{ $cardTitle }}">Penjualan</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Order terverifikasi · {{ $periodText }} · {{ $areaText }}</p>
            </div>
            <div class="px-5 pt-4">
                <x-filter-bar :action="route('master.products.show', $product)" label="Filter penjualan produk"
                              :active="$filters['periode'] !== ProductTrendService::DEFAULT_PERIOD || $filters['area'] !== ''" clear-label="Atur ulang"
                              grid="md:grid-cols-2 lg:grid-cols-4">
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
                </x-filter-bar>
            </div>
            <dl class="grid grid-cols-2 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-4">
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Terjual</dt>
                    <dd class="{{ $dd }} tabular-nums">{{ $num($trend['current']) }} {{ $product->unit->label() }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Omzet</dt>
                    <dd class="{{ $dd }} tabular-nums">{{ Product::rupiah($omzet) }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Periode sebelumnya</dt>
                    <dd class="{{ $dd }} tabular-nums">{{ $num($trend['previous']) }} {{ $product->unit->label() }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Tren</dt>
                    <dd class="{{ $ddBase }} font-bold {{ $t['class'] }}">{{ $t['label'] }}@if ($t['text'] !== '') <span class="font-normal tabular-nums">{{ $t['text'] }}</span>@endif</dd>
                </div>
            </dl>
            <div class="border-t border-slate-200 p-5 dark:border-slate-800">
                @include('master.products._daily-chart', ['rows' => $daily, 'unit' => $product->unit->label()])
            </div>
        </section>

        {{-- 3. Stok per area --}}
        <section aria-labelledby="card-stock-heading" class="{{ $card }}">
            <div class="{{ $cardHeader }}">
                <h2 id="card-stock-heading" class="{{ $cardTitle }}">Stok per area</h2>
            </div>
            @php
                $pendingStock = (int) $pendingStockRequests->sum();
                // Satu jenis saja -> filter jenis itu; selain itu cari SKU di semua jenis.
                $pendingStockUrl = route('master.approvals.index', $pendingStockRequests->count() === 1
                    ? ['jenis' => $pendingStockRequests->keys()->first() === 'edit' ? 'stock_edit' : 'stock_input', 'q' => $product->sku]
                    : ['q' => $product->sku]);
            @endphp
            @if ($pendingStock > 0)
                <p class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-amber-200 bg-amber-50 px-5 py-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300" data-testid="pending-stock-info">
                    <span>Ada {{ $pendingStock }} pengajuan stok menunggu approval.</span>
                    <a href="{{ $pendingStockUrl }}" class="inline-flex min-h-[44px] items-center rounded font-semibold underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 sm:min-h-0">Tinjau di Approval</a>
                </p>
            @endif
            @if ($stockRows->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada area.</p>
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="whitespace-nowrap border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="py-3 pl-5 pr-3">Area</th>
                                <th scope="col" class="px-3 py-3 text-right">Stok</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="py-3 pl-3 pr-5">Terakhir berubah</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($stockRows as $row)
                                <tr>
                                    <td class="py-2.5 pl-5 pr-3 font-medium text-slate-900 dark:text-slate-100">
                                        {{ $row['area']->name }}
                                        @unless ($row['area']->is_active)
                                            <span class="{{ $muted }}">(area nonaktif)</span>
                                        @endunless
                                    </td>
                                    <td class="px-3 py-2.5 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row['quantity']) }}</td>
                                    <td class="px-3 py-2.5 font-bold {{ $row['status']->textClass() }}">{{ $row['status']->label() }}</td>
                                    <td class="whitespace-nowrap py-2.5 pl-3 pr-5 text-slate-600 dark:text-slate-400">{{ $formatDateTime($row['updated_at']) ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                    @foreach ($stockRows as $row)
                        <li class="flex items-start justify-between gap-3 px-5 py-3">
                            <div class="min-w-0">
                                <p class="break-words text-sm font-medium text-slate-900 dark:text-slate-100">{{ $row['area']->name }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Berubah {{ $formatDateTime($row['updated_at']) ?? '-' }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-sm tabular-nums font-medium text-slate-900 dark:text-slate-100">{{ $num($row['quantity']) }}</p>
                                <p class="text-xs font-bold {{ $row['status']->textClass() }}">{{ $row['status']->label() }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- 4. Informasi | Outlet pembeli terbanyak --}}
        <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-2">
            <section aria-labelledby="card-info-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="card-info-heading" class="{{ $cardTitle }}">Informasi produk</h2>
                </div>
                <dl class="{{ $dl }}">
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Barcode</dt>
                        <dd class="{{ $dd }} break-all">{{ $product->barcode ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Kategori</dt>
                        <dd class="{{ $dd }}">{{ $product->category ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0 sm:col-span-2">
                        <dt class="{{ $dt }}">Deskripsi</dt>
                        <dd class="{{ $dd }} whitespace-pre-line">{{ $product->description ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Dibuat oleh</dt>
                        <dd class="{{ $dd }}">
                            {{ $product->creator?->name ?? '-' }}
                            <span class="block {{ $muted }}">{{ $formatDateTime($product->created_at) }}</span>
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">{{ $approval === ProductApprovalStatus::Rejected ? 'Ditolak oleh' : 'Disetujui oleh' }}</dt>
                        <dd class="{{ $dd }}">
                            @if ($approval === ProductApprovalStatus::Pending)
                                <span class="{{ $muted }}">Menunggu approval Master</span>
                            @else
                                {{ $product->approver?->name ?? '-' }}
                                @if ($product->approved_at)
                                    <span class="block {{ $muted }}">{{ $formatDateTime($product->approved_at) }}</span>
                                @endif
                            @endif
                        </dd>
                    </div>
                    @if ($approval === ProductApprovalStatus::Rejected)
                        <div class="min-w-0 sm:col-span-2">
                            <dt class="{{ $dt }}">Catatan penolakan</dt>
                            <dd class="{{ $ddBase }} whitespace-pre-line font-medium text-red-700 dark:text-red-400">{{ $product->rejection_note ?: '-' }}</dd>
                        </div>
                    @endif
                </dl>
            </section>

            {{-- Outlet pembeli terbanyak (periode & area terpilih) --}}
            <section aria-labelledby="card-outlets-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="card-outlets-heading" class="{{ $cardTitle }}">Outlet pembeli terbanyak</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">5 teratas · {{ $range['label'] }}</p>
                </div>
                @if ($topOutlets->isEmpty())
                    <p class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada pembeli pada periode ini.</p>
                @else
                    <ol class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($topOutlets as $i => $o)
                            <li class="flex items-start gap-3 px-5 py-3 text-sm">
                                <span class="w-5 shrink-0 tabular-nums text-slate-500 dark:text-slate-400">{{ $i + 1 }}</span>
                                <span class="min-w-0 flex-1">
                                    @if ($o->deleted_at === null)
                                        <a href="{{ route('master.outlets.show', $o->outlet_id) }}" class="rounded font-medium text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">{{ $o->name }}</a>
                                    @else
                                        <span class="font-medium text-slate-900 dark:text-slate-100">{{ $o->name }}</span> <span class="{{ $muted }}">(dihapus)</span>
                                    @endif
                                    <span class="block text-xs {{ $muted }}">{{ $o->code }} · {{ $num($o->orders) }} order</span>
                                </span>
                                <span class="shrink-0 text-right">
                                    <span class="block font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($o->qty) }} {{ $product->unit->label() }}</span>
                                    <span class="block text-xs tabular-nums {{ $muted }}">{{ Product::rupiah($o->omzet) }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>

        {{-- 5. Riwayat mutasi stok --}}
        <section aria-labelledby="card-moves-heading" class="{{ $card }}">
            <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id="card-moves-heading" class="{{ $cardTitle }}">Riwayat mutasi stok</h2>
                @if ($movements->isNotEmpty())
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $movements->count() }} mutasi terakhir</p>
                @endif
            </div>
            @if ($movements->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada mutasi stok.</p>
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[820px] text-left text-sm">
                        <thead>
                            <tr class="whitespace-nowrap border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="py-3 pl-5 pr-3">Tanggal</th>
                                <th scope="col" class="px-3 py-3">Area</th>
                                <th scope="col" class="px-3 py-3">Jenis</th>
                                <th scope="col" class="px-3 py-3 text-right">Jumlah</th>
                                <th scope="col" class="px-3 py-3 text-right">Saldo</th>
                                <th scope="col" class="px-3 py-3">Oleh</th>
                                <th scope="col" class="py-3 pl-3 pr-5">Disetujui oleh</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($movements as $row)
                                @php $m = $row['movement']; @endphp
                                <tr>
                                    <td class="whitespace-nowrap py-2.5 pl-5 pr-3 text-slate-600 dark:text-slate-400">{{ $formatDateTime($m->created_at) }}</td>
                                    <td class="px-3 py-2.5 text-slate-900 dark:text-slate-100">{{ $m->area?->name ?? '-' }}</td>
                                    <td class="px-3 py-2.5 text-slate-600 dark:text-slate-400">
                                        {{ $m->type->label() }}
                                        @if ($m->notes)
                                            <span class="block max-w-[18rem] truncate text-xs {{ $muted }}" title="{{ $m->notes }}">{{ $m->notes }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2.5 text-right font-bold tabular-nums {{ $m->quantity >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400' }}">{{ $m->quantity >= 0 ? '+' : '−' }}{{ $num(abs($m->quantity)) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num($m->balance_after) }}</td>
                                    <td class="px-3 py-2.5 text-slate-600 dark:text-slate-400">{{ $row['by'] ?? '-' }}</td>
                                    <td class="py-2.5 pl-3 pr-5 text-slate-600 dark:text-slate-400">{{ $row['approvedBy'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                    @foreach ($movements as $row)
                        @php $m = $row['movement']; @endphp
                        <li class="flex items-start justify-between gap-3 px-5 py-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ $m->type->label() }} · {{ $m->area?->name ?? '-' }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $formatDateTime($m->created_at) }} · {{ $row['by'] ?? '-' }}</p>
                                @if ($row['approvedBy'])
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Disetujui {{ $row['approvedBy'] }}</p>
                                @endif
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-sm font-bold tabular-nums {{ $m->quantity >= 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400' }}">{{ $m->quantity >= 0 ? '+' : '−' }}{{ $num(abs($m->quantity)) }}</p>
                                <p class="text-xs tabular-nums text-slate-500 dark:text-slate-400">Saldo {{ $num($m->balance_after) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- 6. Order terbaru (order terverifikasi yang berisi produk ini) --}}
        <section aria-labelledby="card-orders-heading" class="{{ $card }}">
            <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id="card-orders-heading" class="{{ $cardTitle }}">Order terbaru</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">10 order terverifikasi terakhir</p>
            </div>
            @if ($recentOrders->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada order terverifikasi untuk produk ini.</p>
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[720px] text-left text-sm">
                        <thead>
                            <tr class="whitespace-nowrap border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="py-3 pl-5 pr-3">Tanggal</th>
                                <th scope="col" class="px-3 py-3">Nomor order</th>
                                <th scope="col" class="px-3 py-3">Outlet</th>
                                <th scope="col" class="px-3 py-3 text-right">Jumlah</th>
                                <th scope="col" class="py-3 pl-3 pr-5 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($recentOrders as $item)
                                <tr>
                                    <td class="whitespace-nowrap py-2.5 pl-5 pr-3 text-slate-600 dark:text-slate-400">{{ $item->order->order_date->locale('id')->isoFormat('D MMM YYYY') }}</td>
                                    <td class="whitespace-nowrap px-3 py-2.5">
                                        <a href="{{ route('master.orders.show', $item->order_id) }}" class="rounded font-semibold tabular-nums text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">{{ $item->order->number }}</a>
                                    </td>
                                    <td class="px-3 py-2.5 text-slate-900 dark:text-slate-100">{{ $item->order->outlet?->name ?? '-' }} <span class="text-xs {{ $muted }}">{{ $item->order->outlet?->code }}</span></td>
                                    <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num($item->quantity) }} <span class="{{ $muted }}">{{ $item->unit }}</span></td>
                                    <td class="whitespace-nowrap py-2.5 pl-3 pr-5 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ Product::rupiah($item->line_total) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                    @foreach ($recentOrders as $item)
                        <li>
                            <a href="{{ route('master.orders.show', $item->order_id) }}" class="flex items-start justify-between gap-3 px-5 py-3 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:ring-blue-500">
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold tabular-nums text-blue-700 dark:text-blue-400">{{ $item->order->number }}</span>
                                    <span class="block break-words text-xs text-slate-500 dark:text-slate-400">{{ $item->order->order_date->locale('id')->isoFormat('D MMM YYYY') }} · {{ $item->order->outlet?->name ?? '-' }}</span>
                                </span>
                                <span class="shrink-0 text-right">
                                    <span class="block text-sm font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ Product::rupiah($item->line_total) }}</span>
                                    <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $num($item->quantity) }} {{ $item->unit }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </x-page-overlap>
</x-master-layout>
