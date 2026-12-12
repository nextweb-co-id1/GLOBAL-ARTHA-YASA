{{--
    Laporan Logistik (role master, READ-ONLY). Data dari LogisticsReportService.
    Filter periode & area di header (sama dengan Dashboard); filter riwayat di kartu riwayat.
--}}
@php
    use App\Enums\ProductApprovalStatus;
    use App\Models\Product;
    use App\Models\User;

    // ---- Format ----
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $signed = fn (int $v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).number_format(abs($v), 0, ',', '.');
    $local = fn ($dt) => $dt?->copy()->timezone('Asia/Jakarta')->locale('id');
    $date = fn ($dt) => $dt ? $local($dt)->isoFormat('D MMM YYYY') : '-';
    $dateTime = fn ($dt) => $dt ? $local($dt)->isoFormat('D MMM YYYY').', '.$local($dt)->format('H.i') : '-';
    $roleLabel = fn (?User $u) => $u ? (User::ROLES[$u->role] ?? $u->role) : null;

    // ---- Gaya ----
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';
    $cardDesc = 'mt-0.5 text-sm text-slate-500 dark:text-slate-400';
    $muted = 'text-slate-500 dark:text-slate-400';
    $th = 'px-3 py-3 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $emptyText = 'px-4 py-12 text-center text-sm text-slate-500 dark:text-slate-400';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';

    $emerald = 'text-emerald-700 dark:text-emerald-400';
    $amber = 'text-amber-700 dark:text-amber-400';
    $red = 'text-red-700 dark:text-red-400';
    $blue = 'text-blue-700 dark:text-blue-400';
    $signClass = fn (int $v) => $v > 0 ? $emerald : ($v < 0 ? $red : $muted);
    $typeClass = fn (string $type) => match ($type) {
        'stok_masuk' => $emerald,
        'penyesuaian' => $amber,
        'order', 'konsinyasi_titip' => $red,
        default => $blue,
    };

    $stats = $summary['stats'];
    $rows = $summary['areas'];
    $total = $summary['total'];
    /** @var \Illuminate\Pagination\LengthAwarePaginator $items Riwayat mutasi (LogisticsReportService::history()). */
    $items = $history['items'];

    // Parameter periode & area (dibawa oleh filter riwayat dan "Hapus filter").
    $isCustom = $filters['period'] === 'custom';
    $headerParams = array_filter([
        'periode' => $filters['period'],
        'dari' => $isCustom ? $filters['dari'] : null,
        'sampai' => $isCustom ? $filters['sampai'] : null,
        'area' => $filters['area'],
    ], fn ($v) => filled($v));
    // Filter riwayat yang ikut dibawa saat periode/area di header berubah.
    $historyParams = array_filter([
        'q' => $filters['q'],
        'jenis' => $filters['type'],
        'oleh' => $filters['user'],
        'produk' => $filters['product'],
    ], fn ($v) => filled($v));

    $filterLabel = 'block text-xs font-medium text-blue-100 dark:text-slate-400';

    $kpis = [
        ['label' => 'Stok masuk', 'value' => $num($stats['in_qty']), 'class' => $emerald,
         'note' => $num($stats['in_count']).' kali input · '.$num($stats['in_skus']).' SKU'],
        ['label' => 'Penyesuaian stok', 'value' => $num($stats['adj_count']), 'class' => $amber,
         'note' => 'Bersih '.($stats['adj_qty'] === 0 ? '0' : $signed($stats['adj_qty'])).' unit'],
        ['label' => 'Stok keluar', 'value' => $num($stats['out_qty']), 'class' => $red,
         'note' => 'Dari order dan konsinyasi'],
        ['label' => 'Pengajuan SKU', 'value' => $num($stats['submissions']), 'class' => $blue,
         'note' => $num($stats['approved']).' disetujui · '.$num($stats['pending']).' menunggu · '.$num($stats['rejected']).' ditolak'],
    ];

    $areaColumns = [
        ['key' => 'in', 'label' => 'Stok masuk'],
        ['key' => 'adjustment', 'label' => 'Penyesuaian', 'signed' => true],
        ['key' => 'out', 'label' => 'Stok keluar'],
        ['key' => 'net', 'label' => 'Perubahan bersih', 'signed' => true, 'colored' => true],
        ['key' => 'stock', 'label' => 'Stok saat ini'],
        ['key' => 'low', 'label' => 'SKU menipis'],
        ['key' => 'empty', 'label' => 'SKU habis'],
    ];
    $cell = fn (array $col, int $v) => ($col['signed'] ?? false) ? $signed($v) : $num($v);
    $cellClass = fn (array $col, int $v) => ($col['colored'] ?? false) ? $signClass($v) : '';

    $productsUrl = route('master.products.index', ['approval' => $stats['pending'] > 0 ? ProductApprovalStatus::Pending->value : 'semua']);
@endphp

<x-master-layout title="Laporan Logistik" :flash="false">
    {{-- 1. Header band + filter periode & area --}}
    <x-page-header label="PRODUK" title="Laporan Logistik" subtitle="Rekap dan riwayat input stok serta pengajuan SKU dari Logistik.">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400" data-testid="filter-label">{{ $filters['label'] }}</p>

        <x-slot:actions>
            <form method="GET" action="{{ route('master.logistics-report.index') }}" role="search" aria-label="Filter periode dan area"
                  x-data="{
                      period: @js($filters['period']),
                      submit() { 
                          this.$nextTick(() => this.$root.requestSubmit()); 
                      },
                      changePeriod() {
                          if (this.period !== 'custom') { this.submit(); return; }
                          this.$nextTick(() => this.$refs.dari?.focus());
                      },
                      changeDate() { if (this.$refs.dari.value && this.$refs.sampai.value) this.submit(); },
                  }"
                  @change="submit()"
                  class="grid w-full grid-cols-1 gap-3 sm:w-auto sm:grid-cols-2 sm:items-end">
                @foreach ($historyParams as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach

                <div class="min-w-0 sm:w-48">
                    <label for="filter-periode" class="{{ $filterLabel }}">Periode</label>
                    <x-select-input id="filter-periode" name="periode" class="mt-1 block w-full"
                                    x-model="period" x-on:change="changePeriod()">
                        @foreach ($periods as $value => $label)
                            <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                <div class="min-w-0 sm:w-48">
                    <label for="filter-area" class="{{ $filterLabel }}">Area</label>
                    <x-searchable-select 
                        id="filter-area" 
                        name="area" 
                        :options="$areas->pluck('name', 'id')->prepend('Semua area', '')" 
                        :selected="(string) ($filters['area'] ?? '')"
                        class="mt-1 w-full" />
                </div>

                {{-- Pilih tanggal: dari – sampai --}}
                <div x-show="period === 'custom'" @unless ($isCustom) x-cloak @endunless
                     class="grid grid-cols-2 gap-3 sm:col-span-2">
                    <div class="min-w-0">
                        <label for="filter-dari" class="{{ $filterLabel }}">Dari</label>
                        <x-text-input id="filter-dari" name="dari" type="date" class="mt-1 block w-full" x-ref="dari"
                                      :value="$isCustom ? $filters['dari'] : ''" :max="\App\Models\DailyTask::today()"
                                      x-bind:disabled="period !== 'custom'" :disabled="! $isCustom" x-on:change="changeDate()" />
                    </div>
                    <div class="min-w-0">
                        <label for="filter-sampai" class="{{ $filterLabel }}">Sampai</label>
                        <x-text-input id="filter-sampai" name="sampai" type="date" class="mt-1 block w-full" x-ref="sampai"
                                      :value="$isCustom ? $filters['sampai'] : ''"
                                      x-bind:disabled="period !== 'custom'" :disabled="! $isCustom" x-on:change="changeDate()" />
                    </div>
                </div>

                <noscript>
                    <button type="submit" class="h-11 rounded-lg bg-white px-5 text-sm font-semibold text-blue-900">Terapkan</button>
                </noscript>
            </form>
        </x-slot:actions>
    </x-page-header>

    {{-- 2. Kartu statistik (periode & area terpilih), menimpa header band --}}
    <x-page-overlap>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <div class="{{ $card }} min-w-0 p-4 sm:p-5">
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $kpi['label'] }}</p>
                    <p class="mt-1.5 break-words text-2xl font-bold leading-tight tracking-tight tabular-nums sm:text-[28px] {{ $kpi['class'] }}">{{ $kpi['value'] }}</p>
                    <p class="mt-1.5 break-words text-xs text-slate-500 sm:text-sm dark:text-slate-400">{{ $kpi['note'] }}</p>
                </div>
            @endforeach
        </div>
    </x-page-overlap>

    {{-- 3. Rekap stok per area --}}
    <section aria-labelledby="rekap-area" class="{{ $card }} mt-6">
        <div class="{{ $cardHeader }}">
            <h2 id="rekap-area" class="{{ $cardTitle }}">Rekap stok per area</h2>
            <p class="{{ $cardDesc }}">Mutasi pada periode terpilih. Stok saat ini dan SKU menipis/habis dihitung dari saldo terkini.</p>
        </div>

        @if ($rows->isEmpty())
            <p class="{{ $emptyText }}">Belum ada area aktif.</p>
        @else
            {{-- Desktop: tabel (scroll horizontal hanya di dalam kotak ini) --}}
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full min-w-[820px] text-sm" data-testid="area-table">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 dark:border-slate-800">
                            <th scope="col" class="{{ $th }} pl-5 text-left">Area</th>
                            @foreach ($areaColumns as $col)
                                <th scope="col" class="{{ $th }} text-right {{ $loop->last ? 'pr-5' : '' }}">{{ $col['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($rows as $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <th scope="row" class="py-3 pl-5 pr-3 text-left font-medium text-slate-900 dark:text-slate-100">
                                    {{ $row['area']->name }}
                                    @unless ($row['area']->is_active)
                                        <span class="font-normal {{ $muted }}">(nonaktif)</span>
                                    @endunless
                                </th>
                                @foreach ($areaColumns as $col)
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300 {{ $cellClass($col, $row[$col['key']]) }} {{ $loop->last ? 'pr-5' : '' }}">{{ $cell($col, $row[$col['key']]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-slate-200 font-semibold dark:border-slate-800" data-testid="area-total">
                            <th scope="row" class="py-3 pl-5 pr-3 text-left text-slate-900 dark:text-slate-100">Total</th>
                            @foreach ($areaColumns as $col)
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-900 dark:text-slate-100 {{ $cellClass($col, $total[$col['key']]) }} {{ $loop->last ? 'pr-5' : '' }}">{{ $cell($col, $total[$col['key']]) }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Mobile: kartu ringkas per area --}}
            <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                @foreach ([...$rows->all(), ['area' => null] + $total] as $row)
                    <li class="px-5 py-4">
                        <p class="break-words font-semibold text-slate-900 dark:text-slate-100">
                            {{ $row['area']?->name ?? 'Total' }}
                            @if ($row['area'] && ! $row['area']->is_active)
                                <span class="font-normal {{ $muted }}">(nonaktif)</span>
                            @endif
                        </p>
                        <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1.5 text-sm">
                            @foreach ($areaColumns as $col)
                                <div class="flex items-baseline justify-between gap-2">
                                    <dt class="{{ $muted }}">{{ $col['label'] }}</dt>
                                    <dd @class(['tabular-nums text-slate-700 dark:text-slate-300', 'font-semibold' => $row['area'] === null, $cellClass($col, $row[$col['key']])])>{{ $cell($col, $row[$col['key']]) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- 3a. Pengiriman: barang keluar ke outlet (order terverifikasi & titip konsinyasi), per dokumen --}}
    <section aria-labelledby="pengiriman" class="{{ $card }} mt-6" data-testid="shipments">
        <div class="{{ $cardHeader }}">
            <h2 id="pengiriman" class="{{ $cardTitle }}">Pengiriman ke outlet</h2>
            <p class="{{ $cardDesc }}">
                Barang keluar dari stok area pada periode terpilih, dikelompokkan per dokumen (order dan titip konsinyasi).
            </p>
        </div>

        @if ($shipments->isEmpty())
            <p class="{{ $emptyText }}">Belum ada pengiriman pada periode ini.</p>
        @else
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full min-w-[800px] text-left text-sm">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 dark:border-slate-800">
                            <th scope="col" class="{{ $th }} pl-5">Tanggal</th>
                            <th scope="col" class="{{ $th }}">Jenis</th>
                            <th scope="col" class="{{ $th }}">No. dokumen</th>
                            <th scope="col" class="{{ $th }}">Outlet</th>
                            <th scope="col" class="{{ $th }}">Area</th>
                            <th scope="col" class="{{ $th }} text-right">SKU</th>
                            <th scope="col" class="{{ $th }} pr-5 text-right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($shipments as $sh)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="whitespace-nowrap py-3 pl-5 pr-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $dateTime($sh['date']) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-semibold text-slate-900 dark:text-slate-100">{{ $sh['type_label'] }}</td>
                                <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $sh['number'] }}</td>
                                <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $sh['outlet'] ?? '-' }}</td>
                                <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $sh['area'] ?? '-' }}</td>
                                <td class="px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $num($sh['sku_count']) }}</td>
                                <td class="py-3 pl-3 pr-5 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($sh['quantity']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="divide-y divide-slate-100 lg:hidden dark:divide-slate-800">
                @foreach ($shipments as $sh)
                    <li class="px-5 py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs {{ $muted }}">{{ $sh['type_label'] }} · {{ $sh['number'] }}</p>
                                <p class="break-words font-semibold text-slate-900 dark:text-slate-100">{{ $sh['outlet'] ?? '-' }}</p>
                            </div>
                            <span class="shrink-0 text-sm font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($sh['quantity']) }}</span>
                        </div>
                        <p class="mt-0.5 text-xs {{ $muted }}">{{ $sh['area'] ?? '-' }} · {{ $num($sh['sku_count']) }} SKU · {{ $dateTime($sh['date']) }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
        
        {{-- Pagination untuk shipments --}}
        @if ($shipments->hasPages())
            <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                {{ $shipments->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'pengiriman']) }}
            </div>
        @endif
    </section>

    {{-- 3b. Pengajuan stok (input / edit) --}}
    <section aria-labelledby="pengajuan-stok" class="{{ $card }} mt-6">
        <div class="{{ $cardHeader }} flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h2 id="pengajuan-stok" class="{{ $cardTitle }}">Pengajuan stok</h2>
                <p class="{{ $cardDesc }}">Input dan edit stok dari Logistik pada periode terpilih. Stok berubah setelah disetujui.</p>
            </div>
            @if ($stockRequests->isNotEmpty())
                <a href="{{ route('master.approvals.index') }}" class="{{ $link }} inline-flex min-h-[44px] shrink-0 items-center text-sm sm:min-h-0">Buka Approval</a>
            @endif
        </div>

        {{-- Filter untuk pengajuan stok --}}
        <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
            <form method="GET" action="{{ route('master.logistics-report.index') }}" 
                  x-data="{ submit() { this.$nextTick(() => this.$root.requestSubmit()); } }"
                  class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($headerParams as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                @foreach ($historyParams as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach

                <div class="min-w-0">
                    <x-input-label for="filter-sr-status" value="Status" />
                    <x-select-input id="filter-sr-status" name="sr_status" class="mt-1.5 block h-11 w-full" x-on:change="submit()">
                        <option value="">Semua</option>
                        @foreach (\App\Enums\RequestStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected($filters['sr_status'] === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                <div class="min-w-0">
                    <x-input-label for="filter-sr-type" value="Jenis" />
                    <x-select-input id="filter-sr-type" name="sr_type" class="mt-1.5 block h-11 w-full" x-on:change="submit()">
                        <option value="">Semua</option>
                        @foreach (\App\Enums\StockRequestType::cases() as $type)
                            <option value="{{ $type->value }}" @selected($filters['sr_type'] === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                @if ($filters['sr_status'] !== '' || $filters['sr_type'] !== '')
                    <div class="flex items-end">
                        <a href="{{ route('master.logistics-report.index', $headerParams + $historyParams) }}" 
                           class="{{ $link }} inline-flex h-11 items-center text-sm">Hapus filter</a>
                    </div>
                @endif
            </form>
        </div>

        @if ($stockRequests->isEmpty())
            <p class="{{ $emptyText }}">
                {{ ($filters['sr_status'] !== '' || $filters['sr_type'] !== '') ? 'Tidak ada pengajuan stok yang cocok dengan filter pada periode ini.' : 'Belum ada pengajuan stok pada periode ini.' }}
            </p>
        @else
            {{-- Desktop --}}
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full min-w-[900px] text-left text-sm" data-testid="stock-request-table">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 dark:border-slate-800">
                            <th scope="col" class="{{ $th }} pl-5">Tanggal</th>
                            <th scope="col" class="{{ $th }}">Jenis</th>
                            <th scope="col" class="{{ $th }}">Produk</th>
                            <th scope="col" class="{{ $th }}">Area</th>
                            <th scope="col" class="{{ $th }} text-right">Jumlah / stok baru</th>
                            <th scope="col" class="{{ $th }}">Pengaju</th>
                            <th scope="col" class="{{ $th }}">Status</th>
                            <th scope="col" class="{{ $th }} pr-5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($stockRequests as $sr)
                            @php $srAmount = $sr->type === \App\Enums\StockRequestType::Input ? '+'.$num($sr->quantity) : $num($sr->stock_at_request).' → '.$num($sr->quantity); @endphp
                            <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="whitespace-nowrap py-3 pl-5 pr-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $dateTime($sr->created_at) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-semibold text-slate-900 dark:text-slate-100">{{ $sr->typeLabel() }}</td>
                                <td class="min-w-[12rem] px-3 py-3">
                                    <p class="text-xs {{ $muted }}">{{ $sr->product?->sku ?? '-' }}</p>
                                    <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $sr->product?->name ?? '-' }}</p>
                                </td>
                                <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $sr->area?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $srAmount }}</td>
                                <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $sr->submitter?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $sr->statusClass() }}">{{ $sr->statusLabel() }}</td>
                                <td class="whitespace-nowrap py-3 pl-3 pr-5 text-right">
                                    <a href="{{ route('master.approvals.show', [$sr->type->approvalKey(), $sr->id]) }}" class="{{ $link }}" aria-label="Tinjau pengajuan stok {{ $sr->product?->name }}">Tinjau</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile & tablet --}}
            <ul class="divide-y divide-slate-100 lg:hidden dark:divide-slate-800">
                @foreach ($stockRequests as $sr)
                    @php $srAmount = $sr->type === \App\Enums\StockRequestType::Input ? '+'.$num($sr->quantity) : $num($sr->stock_at_request).' → '.$num($sr->quantity); @endphp
                    <li class="px-5 py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs {{ $muted }}">{{ $sr->typeLabel() }} · {{ $sr->product?->sku ?? '-' }}</p>
                                <p class="break-words font-semibold text-slate-900 dark:text-slate-100">{{ $sr->product?->name ?? '-' }}</p>
                            </div>
                            <span class="shrink-0 text-sm font-bold {{ $sr->statusClass() }}">{{ $sr->statusLabel() }}</span>
                        </div>
                        <p class="mt-1 text-sm tabular-nums text-slate-700 dark:text-slate-300">{{ $srAmount }} · {{ $sr->area?->name ?? '-' }}</p>
                        <p class="mt-0.5 text-xs {{ $muted }}">{{ $sr->submitter?->name ?? '-' }} · {{ $dateTime($sr->created_at) }}</p>
                        <a href="{{ route('master.approvals.show', [$sr->type->approvalKey(), $sr->id]) }}" class="{{ $link }} mt-1 inline-flex min-h-[44px] items-center text-sm">Tinjau</a>
                    </li>
                @endforeach
            </ul>
        @endif
        
        {{-- Pagination untuk stock requests --}}
        @if ($stockRequests->hasPages())
            <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                {{ $stockRequests->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'pengajuan']) }}
            </div>
        @endif
    </section>

    {{-- 4. Riwayat mutasi stok --}}
    <section aria-labelledby="riwayat-mutasi" class="{{ $card }} mt-6">
        <div class="{{ $cardHeader }}">
            <h2 id="riwayat-mutasi" class="{{ $cardTitle }}">Riwayat mutasi stok</h2>
            <p class="{{ $cardDesc }}">Semua mutasi stok pada periode terpilih, terbaru di atas.</p>
        </div>

        <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
            <x-filter-bar :action="route('master.logistics-report.index')" label="Filter riwayat mutasi"
                          grid="md:grid-cols-2 lg:grid-cols-4"
                          :hidden="$headerParams + ['sr_status' => $filters['sr_status'], 'sr_type' => $filters['sr_type']]"
                          :active="$history['filtered']"
                          :clear-url="route('master.logistics-report.index', $headerParams + ['sr_status' => $filters['sr_status'], 'sr_type' => $filters['sr_type']])"
                          :summary="'Menampilkan '.$num($items->total()).' dari '.$num($history['total']).' mutasi'">
                <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari produk" placeholder="SKU atau nama produk" />
                <div class="min-w-0">
                    <x-input-label for="filter-jenis" value="Jenis mutasi" />
                    <x-select-input id="filter-jenis" name="jenis" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach ($types as $value => $label)
                            <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-oleh" value="Oleh" />
                    <x-select-input id="filter-oleh" name="oleh" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach ($creators as $creator)
                            <option value="{{ $creator->id }}" @selected($filters['user'] === $creator->id)>{{ $creator->name }}</option>
                        @endforeach
                    </x-select-input>
                </div>
            </x-filter-bar>
        </div>

        @if ($items->isEmpty())
            <p class="{{ $emptyText }}">
                {{ $history['filtered'] ? 'Tidak ada mutasi yang cocok dengan filter pada periode ini.' : 'Belum ada mutasi stok pada periode ini.' }}
            </p>
        @else
            {{-- Desktop --}}
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full min-w-[960px] text-left text-sm" data-testid="history-table">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 dark:border-slate-800">
                            <th scope="col" class="{{ $th }} pl-5">Tanggal</th>
                            <th scope="col" class="{{ $th }}">Produk</th>
                            <th scope="col" class="{{ $th }}">Area</th>
                            <th scope="col" class="{{ $th }}">Jenis</th>
                            <th scope="col" class="{{ $th }} text-right">Jumlah</th>
                            <th scope="col" class="{{ $th }} text-right">Saldo setelah</th>
                            <th scope="col" class="{{ $th }}">Oleh</th>
                            <th scope="col" class="{{ $th }} pr-5">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($items as $m)
                            @php $type = $m->type->value; $product = $m->product; @endphp
                            <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="whitespace-nowrap py-3 pl-5 pr-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $dateTime($m->created_at) }}</td>
                                <td class="min-w-[12rem] px-3 py-3">
                                    <p class="text-xs {{ $muted }}">{{ $product?->sku ?? '-' }}</p>
                                    @if ($product && ! $product->trashed())
                                        <a href="{{ route('master.products.show', $product) }}" class="{{ $link }} font-semibold">{{ $product->name }}</a>
                                    @else
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $product?->name ?? '-' }} <span class="font-normal {{ $muted }}">(dihapus)</span></p>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $m->area?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $typeClass($type) }}">
                                    {{ $types[$type] }}
                                    @if ($ref = $m->orderReference())
                                        <a href="{{ route('master.orders.show', $ref) }}" class="{{ $link }} block text-xs tabular-nums">{{ $ref->number }}</a>
                                    @elseif ($ref = $m->consignmentReference())
                                        <a href="{{ route('master.consignments.documents.show', $ref) }}" class="{{ $link }} block text-xs tabular-nums">{{ $ref->number }}</a>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums {{ $signClass($m->quantity) }}">{{ $signed($m->quantity) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $num($m->balance_after) }}</td>
                                <td class="min-w-[8rem] px-3 py-3">
                                    <p class="text-slate-900 dark:text-slate-100">{{ $m->creator?->name ?? 'Sistem' }}</p>
                                    @if ($m->creator)
                                        <p class="text-xs {{ $muted }}">{{ $roleLabel($m->creator) }}</p>
                                    @endif
                                </td>
                                <td class="max-w-[14rem] py-3 pl-3 pr-5 text-slate-600 dark:text-slate-400">
                                    <p class="truncate" @if (filled($m->notes)) title="{{ $m->notes }}" @endif>{{ $m->notes ?: '-' }}</p>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile & tablet: kartu ringkas --}}
            <ul class="divide-y divide-slate-100 lg:hidden dark:divide-slate-800">
                @foreach ($items as $m)
                    @php $type = $m->type->value; $product = $m->product; @endphp
                    <li class="px-5 py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs {{ $muted }}">{{ $product?->sku ?? '-' }}</p>
                                @if ($product && ! $product->trashed())
                                    <a href="{{ route('master.products.show', $product) }}" class="{{ $link }} break-words font-semibold">{{ $product->name }}</a>
                                @else
                                    <p class="break-words font-semibold text-slate-900 dark:text-slate-100">{{ $product?->name ?? '-' }}</p>
                                @endif
                            </div>
                            <span class="shrink-0 font-semibold tabular-nums {{ $signClass($m->quantity) }}">{{ $signed($m->quantity) }}</span>
                        </div>
                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">
                            <span class="font-bold {{ $typeClass($type) }}">{{ $types[$type] }}</span>
                            @if ($ref = $m->orderReference())
                                <a href="{{ route('master.orders.show', $ref) }}" class="{{ $link }} tabular-nums">{{ $ref->number }}</a>
                            @elseif ($ref = $m->consignmentReference())
                                <a href="{{ route('master.consignments.documents.show', $ref) }}" class="{{ $link }} tabular-nums">{{ $ref->number }}</a>
                            @endif
                            · {{ $m->area?->name ?? '-' }} · <span class="tabular-nums">{{ $dateTime($m->created_at) }}</span>
                        </p>
                        <p class="mt-0.5 text-xs {{ $muted }}">Oleh {{ $m->creator?->name ?? 'Sistem' }}{{ $m->creator ? ' · '.$roleLabel($m->creator) : '' }} · Saldo {{ $num($m->balance_after) }}</p>
                        @if (filled($m->notes))
                            <p class="mt-0.5 truncate text-xs {{ $muted }}" title="{{ $m->notes }}">{{ $m->notes }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        
        {{-- Pagination global --}}
        @if ($items->hasPages())
            <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                {{ $items->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'mutasi']) }}
            </div>
        @endif
    </section>

    {{-- 5. Pengajuan SKU dari Logistik --}}
    <section aria-labelledby="pengajuan-sku" class="{{ $card }} mt-6">
        <div class="{{ $cardHeader }} flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h2 id="pengajuan-sku" class="{{ $cardTitle }}">Pengajuan SKU</h2>
                <p class="{{ $cardDesc }}">Produk yang diajukan user Logistik pada periode terpilih (semua area), maksimal {{ \App\Services\LogisticsReportService::SUBMISSION_LIMIT }} terbaru.</p>
            </div>
            @if ($submissions->isNotEmpty())
                <div class="flex shrink-0 flex-wrap gap-x-4">
                    @if ($stats['pending'] > 0)
                        <a href="{{ route('master.approvals.index', ['jenis' => 'product_sku']) }}" class="{{ $link }} inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Tinjau di Approval</a>
                    @endif
                    <a href="{{ $productsUrl }}" class="{{ $link }} inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Lihat semua di halaman Produk</a>
                </div>
            @endif
        </div>

        @if ($submissions->isEmpty())
            <p class="{{ $emptyText }}">Belum ada pengajuan SKU pada periode ini.</p>
        @else
            {{-- Desktop --}}
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full min-w-[1040px] text-left text-sm" data-testid="submission-table">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 dark:border-slate-800">
                            <th scope="col" class="{{ $th }} pl-5">Diajukan</th>
                            <th scope="col" class="{{ $th }}">Produk</th>
                            <th scope="col" class="{{ $th }}">Kategori</th>
                            <th scope="col" class="{{ $th }}">Satuan</th>
                            <th scope="col" class="{{ $th }} text-right">Harga jual</th>
                            <th scope="col" class="{{ $th }}">Diajukan oleh</th>
                            <th scope="col" class="{{ $th }}">Status</th>
                            <th scope="col" class="{{ $th }}">Diputuskan</th>
                            <th scope="col" class="{{ $th }} pr-5">Catatan penolakan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($submissions as $p)
                            @php $status = $p->approval_status; $decided = $status !== ProductApprovalStatus::Pending; @endphp
                            <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="whitespace-nowrap py-3 pl-5 pr-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $date($p->created_at) }}</td>
                                <td class="min-w-[12rem] px-3 py-3">
                                    <p class="text-xs {{ $muted }}">{{ $p->sku }}</p>
                                    <a href="{{ route('master.products.show', $p) }}" class="{{ $link }} font-semibold">{{ $p->name }}</a>
                                </td>
                                <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $p->category ?: '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-slate-700 dark:text-slate-300">{{ $p->unit_label }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ Product::rupiah($p->selling_price) }}</td>
                                <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $p->creator?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $status->textClass() }}">
                                    @if ($decided)
                                        {{ $status->label() }}
                                    @else
                                        <a href="{{ route('master.approvals.show', ['product_sku', $p->id]) }}" class="rounded hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700" title="Tinjau di Approval">{{ $status->label() }}</a>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-slate-700 dark:text-slate-300">
                                    @if ($decided)
                                        <p>{{ $p->approver?->name ?? '-' }}</p>
                                        <p class="text-xs tabular-nums {{ $muted }}">{{ $date($p->approved_at) }}</p>
                                    @else
                                        <span class="{{ $muted }}">-</span>
                                    @endif
                                </td>
                                <td class="max-w-[14rem] py-3 pl-3 pr-5 text-slate-600 dark:text-slate-400">
                                    <p class="truncate" @if (filled($p->rejection_note)) title="{{ $p->rejection_note }}" @endif>{{ $status === ProductApprovalStatus::Rejected && filled($p->rejection_note) ? $p->rejection_note : '-' }}</p>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile & tablet --}}
            <ul class="divide-y divide-slate-100 lg:hidden dark:divide-slate-800">
                @foreach ($submissions as $p)
                    @php $status = $p->approval_status; $decided = $status !== ProductApprovalStatus::Pending; @endphp
                    <li class="px-5 py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs {{ $muted }}">{{ $p->sku }}</p>
                                <a href="{{ route('master.products.show', $p) }}" class="{{ $link }} break-words font-semibold">{{ $p->name }}</a>
                            </div>
                            @if ($decided)
                                <span class="shrink-0 text-sm font-bold {{ $status->textClass() }}">{{ $status->label() }}</span>
                            @else
                                <a href="{{ route('master.approvals.show', ['product_sku', $p->id]) }}" class="inline-flex min-h-[44px] shrink-0 items-start rounded text-sm font-bold hover:underline {{ $status->textClass() }}" title="Tinjau di Approval">{{ $status->label() }}</a>
                            @endif
                        </div>
                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ $p->category ?: '-' }} · {{ $p->unit_label }} · <span class="tabular-nums">{{ Product::rupiah($p->selling_price) }}</span></p>
                        <p class="mt-0.5 text-xs {{ $muted }}">Diajukan {{ $p->creator?->name ?? '-' }} · {{ $date($p->created_at) }}</p>
                        @if ($decided)
                            <p class="mt-0.5 text-xs {{ $muted }}">Diputuskan {{ $p->approver?->name ?? '-' }} · {{ $date($p->approved_at) }}</p>
                        @endif
                        @if ($status === ProductApprovalStatus::Rejected && filled($p->rejection_note))
                            <p class="mt-0.5 break-words text-xs {{ $red }}">{{ $p->rejection_note }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Persetujuan SKU dan input stok dilakukan lewat halaman Approval.</p>
</x-master-layout>
