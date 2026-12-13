{{--
    Isi dashboard bersama (master & ASM). Data dari MasterDashboardService::summary().
    Dipanggil oleh master/dashboard.blade.php dan asm/dashboard.blade.php di dalam layout masing-masing.

    $dashboard (opsional, default = master):
      route         : route form filter (mis. 'master.dashboard')
      subtitle      : subjudul header
      allAreasLabel : opsi "semua area" di filter Area
      links         : true = kartu, nama produk & outlet bisa diklik ke halaman master terkait
      notice        : teks alert amber (opsional, mis. ASM belum punya area); tampil di bawah grup
                      Operasional, sebelum Penjualan & Konsinyasi (posisi kartu tidak bergeser)
      noticeTitle   : judul tebal alert (opsional)
      consignmentUrl: URL kartu konsinyasi (opsional; ASM -> halaman Konsinyasi ASM)
    Penjualan = order terverifikasi; konsinyasi = dokumen titip & pembayaran tervalidasi
    (MasterDashboardService). Angka 0 / daftar kosong = nol di periode itu.
--}}
@php
    $dashboard = ($dashboard ?? []) + [
        'route' => 'master.dashboard',
        'subtitle' => 'Pantau kinerja seluruh area.',
        'allAreasLabel' => 'Semua area',
        'links' => true,
        'notice' => null,
        'noticeTitle' => null,
        'consignmentUrl' => null,
    ];
    // Link ke halaman terkait hanya bila diaktifkan (ASM: belum ada halamannya).
    $linkTo = fn (string $name, mixed $params = []) => $dashboard['links'] ? route($name, $params) : null;

    // ---- Format angka ----
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $rp = fn (int $v) => 'Rp'.number_format($v, 0, ',', '.');
    // Disingkat untuk kartu: "Rp184,5 jt", "Rp1,2 M". Di bawah 1 juta ditulis lengkap.
    $rpShort = function (int $v) use ($rp) {
        $short = fn (float $n, string $unit) => 'Rp'.rtrim(rtrim(number_format($n, 1, ',', '.'), '0'), ',').' '.$unit;

        return match (true) {
            $v >= 1_000_000_000 => $short($v / 1_000_000_000, 'M'),
            $v >= 1_000_000 => $short($v / 1_000_000, 'jt'),
            default => $rp($v),
        };
    };

    // ---- Gaya ----
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';
    $cardDesc = 'mt-0.5 text-sm text-slate-500 dark:text-slate-400';
    $groupLabel = 'text-xs font-semibold uppercase tracking-wider';
    $muted = 'text-slate-500 dark:text-slate-400';
    $nullValue = 'text-slate-400 dark:text-slate-500';
    $emptyText = 'px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400';
    $barTrack = 'mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800';
    $barFill = 'h-full rounded-full bg-blue-700 dark:bg-blue-500';
    $th = 'px-3 py-2.5 text-left text-xs font-medium text-slate-500 dark:text-slate-400';
    $td = 'px-3 py-3 align-top';

    $blue = 'text-blue-700 dark:text-blue-400';
    $emerald = 'text-emerald-700 dark:text-emerald-400';
    $amber = 'text-amber-700 dark:text-amber-400';

    // Filter area ikut ke halaman tujuan kartu.
    $areaParam = $filters['area'] ? ['area' => $filters['area']] : [];

    $kpi = fn (string $label, ?int $value, string $color, string $note, ?string $url = null, bool $money = false, string $nullNote = '') => [
        'label' => $label,
        'display' => $value === null ? '—' : ($money ? $rpShort($value) : $num($value)),
        'title' => $value !== null && $money ? $rp($value) : null,
        'class' => $value === null ? $nullValue : $color,
        'note' => $value === null ? $nullNote : $note,
        'url' => $url,
    ];

    $operational = [
        $kpi('Total Toko', $data['total_outlets'], $blue,
            $num($data['ec_outlets']).' sudah bertransaksi',
            $linkTo('master.outlets.index', $areaParam)),
        $kpi('Total Sales Aktif', $data['active_sales'], $blue,
            $num($data['sales_with_tasks']).' bertugas di periode ini',
            $linkTo('master.users.index', $areaParam)),
        $kpi('Total Task', $data['total_tasks'], $blue,
            $num($data['completed_tasks']).' selesai · '.$data['completion_rate'].'%',
            $linkTo('master.daily-tasks.index', $areaParam)),
        $kpi('Total Visit Sales', $data['total_visits'], $emerald,
            $num($data['outside_radius_visits']).' di luar radius · '.$num($data['missed_tasks']).' task terlewat',
            $linkTo('master.daily-tasks.index', $areaParam)),
    ];

    $sales = [
        ['noteClass' => $data['omzet_change']['class']]
            + $kpi('Total Omzet', $data['total_omzet'], $emerald, $data['omzet_change']['text'], null, true),
        $kpi('Total Konsinyasi', $data['total_consignments'], $amber,
            'Sisa di outlet '.$rp($data['consignment_stock_value']), $dashboard['consignmentUrl'], true),
        $kpi('Pembayaran Konsinyasi', $data['consignments_paid'], $emerald,
            'Piutang tersisa '.$rp($data['consignment_receivable']), $dashboard['consignmentUrl'], true),
    ];

    $salesRanking = $data['sales_ranking'];
    $outletRanking = $data['outlet_ranking'];
    $rankWeight = fn (int $rank) => $rank <= 3 ? 'font-semibold' : 'font-normal';
    $nameLink = 'break-words rounded hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500';

    $isCustom = $filters['period'] === 'custom';
    $filterLabel = 'block text-xs font-medium text-blue-100 dark:text-slate-400';
@endphp

    <x-page-header label="RINGKASAN" title="Dashboard" :subtitle="$dashboard['subtitle']">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400" data-testid="filter-label">{{ $filters['label'] }}</p>

        <x-slot:actions>
            {{-- Filter otomatis: dikirim saat pilihan berubah (query string). --}}
            <form method="GET" action="{{ route($dashboard['route']) }}" role="search" aria-label="Filter dashboard"
                  x-data="{
                      period: @js($filters['period']),
                      submit() { this.$nextTick(() => this.$root.requestSubmit()); },
                      changePeriod() {
                          if (this.period !== 'custom') { this.submit(); return; }
                          this.$nextTick(() => this.$refs.dari?.focus());
                      },
                      changeDate() { if (this.$refs.dari.value && this.$refs.sampai.value) this.submit(); },
                  }"
                  class="grid w-full grid-cols-1 gap-3 sm:w-auto sm:grid-cols-2 sm:items-end">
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
                    <x-select-input id="filter-area" name="area" class="mt-1 block w-full" x-on:change="submit()">
                        <option value="">{{ $dashboard['allAreasLabel'] }}</option>
                        @foreach ($areas as $area)
                            <option value="{{ $area->id }}" @selected($filters['area'] === $area->id)>{{ $area->name }}</option>
                        @endforeach
                    </x-select-input>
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

    <x-page-overlap class="space-y-8">
        {{-- ================= KPI: Operasional (menimpa header) ================= --}}
        <section aria-labelledby="kpi-operasional">
            <h2 id="kpi-operasional" class="{{ $groupLabel }} text-blue-100 dark:text-slate-400">Operasional</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                @foreach ($operational as $item)
                    @include('master.dashboard._kpi', ['item' => $item, 'card' => $card])
                @endforeach
            </div>
        </section>@if (filled($dashboard['notice']))
        {{-- Slot alert: SETELAH grup Operasional (label & kartunya tetap di/menimpa header band),
             sebelum Penjualan & Konsinyasi, supaya posisi kartu tidak pernah bergeser karena alert. --}}
        <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200" data-testid="dashboard-notice">
            @if (filled($dashboard['noticeTitle']))<p class="font-semibold">{{ $dashboard['noticeTitle'] }}</p>@endif
            <p @class(['mt-0.5' => filled($dashboard['noticeTitle'])])>{{ $dashboard['notice'] }}</p>
        </div>
@endif


        {{-- ================= KPI: Penjualan & Konsinyasi ================= --}}
        <section aria-labelledby="kpi-penjualan">
            <h2 id="kpi-penjualan" class="{{ $groupLabel }} text-slate-500 dark:text-slate-400">Penjualan &amp; Konsinyasi</h2>
            <div class="mt-3 grid grid-cols-1 gap-3 sm:gap-4 lg:grid-cols-3">
                @foreach ($sales as $item)
                    @include('master.dashboard._kpi', ['item' => $item, 'card' => $card])
                @endforeach
            </div>
        </section>

        {{-- ================= Grafik Omzet (hanya Master & ASM: dikirim controller) ================= --}}
        @isset($omzetTrend)
            @include('dashboard._omzet-trend', ['trend' => $omzetTrend])
        @endisset

        {{-- ================= Omzet per SKU & Produk Terlaris ================= --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            <section aria-labelledby="panel-sku" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="panel-sku" class="{{ $cardTitle }}">Omzet per SKU</h2>
                    <p class="{{ $cardDesc }}">10 SKU dengan omzet tertinggi.</p>
                </div>
                <div class="p-5">
                    @if ($data['omzet_per_sku'] === [])
                        <p class="{{ $emptyText }}">Belum ada data pada periode ini.</p>
                    @else
                        <ol class="space-y-4">
                            @foreach ($data['omzet_per_sku'] as $row)
                                <li>
                                    <div class="flex items-start justify-between gap-3 text-sm">
                                        <div class="min-w-0">
                                            <p class="break-words font-medium text-slate-900 dark:text-slate-100">
                                                @if ($dashboard['links'])<a href="{{ route('master.products.show', $row['product_id']) }}" class="{{ $nameLink }}">{{ $row['name'] }}</a>@else{{ $row['name'] }}@endif
                                            </p>
                                            <p class="text-xs {{ $muted }}">{{ $row['sku'] }}</p>
                                        </div>
                                        <p class="shrink-0 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $rp($row['omzet']) }}</p>
                                    </div>
                                    <div class="{{ $barTrack }}" aria-hidden="true">
                                        <div class="{{ $barFill }}" style="width: {{ $row['percent'] }}%"></div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </section>

            <section aria-labelledby="panel-terlaris" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="panel-terlaris" class="{{ $cardTitle }}">Produk Terlaris</h2>
                    <p class="{{ $cardDesc }}">Jumlah terjual, dibanding periode sebelumnya.</p>
                </div>
                <div class="p-5">
                    @if ($data['top_products'] === [])
                        <p class="{{ $emptyText }}">Belum ada data pada periode ini.</p>
                    @else
                        <ol class="space-y-4">
                            @foreach ($data['top_products'] as $row)
                                <li>
                                    <div class="flex items-start gap-3 text-sm">
                                        <span class="w-6 shrink-0 tabular-nums {{ $muted }} {{ $rankWeight($row['rank']) }}">{{ $row['rank'] }}</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="break-words text-slate-900 dark:text-slate-100 {{ $rankWeight($row['rank']) }}">
                                                @if ($dashboard['links'])<a href="{{ route('master.products.show', $row['product_id']) }}" class="{{ $nameLink }}">{{ $row['name'] }}</a>@else{{ $row['name'] }}@endif
                                            </p>
                                            <p class="text-xs {{ $muted }}">{{ $row['sku'] }}</p>
                                        </div>
                                        <div class="shrink-0 text-right">
                                            <p class="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row['quantity']) }} {{ mb_strtolower($row['unit']) }}</p>
                                            <p class="text-xs font-medium {{ $row['trend']['class'] }}">
                                                {{ $row['trend']['label'] }}@if ($row['trend']['text'] !== '') <span class="tabular-nums">{{ $row['trend']['text'] }}</span>@endif
                                            </p>
                                        </div>
                                    </div>
                                    <div class="{{ $barTrack }} ml-9" aria-hidden="true">
                                        <div class="{{ $barFill }}" style="width: {{ $row['percent'] }}%"></div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </section>
        </div>

        {{-- ================= Ranking Sales & Ranking Toko ================= --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            {{-- Ranking Sales --}}
            <section aria-labelledby="panel-rank-sales" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="panel-rank-sales" class="{{ $cardTitle }}">Ranking Sales</h2>
                    <p class="mt-0.5 text-xs {{ $muted }}">
                        {{ $salesRanking['basis'] === 'omzet' ? 'Berdasarkan omzet' : 'Berdasarkan kunjungan selesai (data omzet belum tersedia)' }}
                    </p>
                </div>

                @if ($salesRanking['rows'] === [])
                    <p class="{{ $emptyText }}">Belum ada data pada periode ini.</p>
                @else
                    {{-- Tabel (md ke atas) --}}
                    <table class="hidden w-full table-fixed text-sm md:table">
                        <thead class="border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th scope="col" class="{{ $th }} w-14 pl-5">Urutan</th>
                                <th scope="col" class="{{ $th }}">Sales</th>
                                <th scope="col" class="{{ $th }} w-28 text-right">Kunjungan selesai</th>
                                <th scope="col" class="{{ $th }} w-32 pr-5 text-right">Omzet</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($salesRanking['rows'] as $row)
                                <tr class="{{ $rankWeight($row['rank']) }} text-slate-900 dark:text-slate-100">
                                    <td class="{{ $td }} pl-5 tabular-nums">{{ $row['rank'] }}</td>
                                    <td class="{{ $td }}">
                                        <p class="break-words">{{ $row['name'] }}</p>
                                        <p class="text-xs font-normal {{ $muted }}">{{ $row['role'] ? $row['role'].' · ' : '' }}{{ $row['area'] ?? 'Tanpa area' }}</p>
                                    </td>
                                    <td class="{{ $td }} text-right tabular-nums">{{ $num($row['visits']) }}</td>
                                    <td class="{{ $td }} pr-5 text-right tabular-nums">
                                        @if ($row['omzet'] === null)
                                            <span class="{{ $nullValue }}">—</span>
                                        @else
                                            {{ $rp($row['omzet']) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    {{-- Daftar (mobile) --}}
                    <ol class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                        @foreach ($salesRanking['rows'] as $row)
                            <li class="flex items-start gap-3 px-5 py-3 text-sm text-slate-900 dark:text-slate-100 {{ $rankWeight($row['rank']) }}">
                                <span class="w-6 shrink-0 tabular-nums {{ $muted }}">{{ $row['rank'] }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="break-words">{{ $row['name'] }}</p>
                                    <p class="text-xs font-normal {{ $muted }}">{{ $row['role'] ? $row['role'].' · ' : '' }}{{ $row['area'] ?? 'Tanpa area' }}</p>
                                </div>
                                <p class="shrink-0 text-right tabular-nums">
                                    @if ($salesRanking['basis'] === 'omzet')
                                        {{ $rp((int) $row['omzet']) }}
                                        <span class="block text-xs font-normal {{ $muted }}">{{ $num($row['visits']) }} kunjungan</span>
                                    @else
                                        {{ $num($row['visits']) }} <span class="font-normal {{ $muted }}">kunjungan</span>
                                    @endif
                                </p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            {{-- Ranking Toko --}}
            <section aria-labelledby="panel-rank-toko" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="panel-rank-toko" class="{{ $cardTitle }}">Ranking Toko</h2>
                    <p class="mt-0.5 text-xs {{ $muted }}">
                        {{ $outletRanking['basis'] === 'omzet' ? 'Berdasarkan omzet' : 'Berdasarkan jumlah order (data omzet belum tersedia)' }}
                    </p>
                </div>

                @if ($outletRanking['rows'] === [])
                    <p class="{{ $emptyText }}">Belum ada data pada periode ini.</p>
                @else
                    <table class="hidden w-full table-fixed text-sm md:table">
                        <thead class="border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th scope="col" class="{{ $th }} w-14 pl-5">Urutan</th>
                                <th scope="col" class="{{ $th }}">Outlet</th>
                                <th scope="col" class="{{ $th }} w-24">Status order</th>
                                <th scope="col" class="{{ $th }} w-20 text-right" title="{{ $outletRanking['basis'] === 'omzet' ? 'Order terverifikasi di periode ini' : 'Total order sepanjang waktu' }}">Jumlah order</th>
                                <th scope="col" class="{{ $th }} w-28 text-right">Omzet</th>
                                <th scope="col" class="{{ $th }} w-24 pr-5 text-right" title="Sisa piutang konsinyasi outlet">Piutang</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($outletRanking['rows'] as $row)
                                <tr class="{{ $rankWeight($row['rank']) }} text-slate-900 dark:text-slate-100">
                                    <td class="{{ $td }} pl-5 tabular-nums">{{ $row['rank'] }}</td>
                                    <td class="{{ $td }}">
                                        @if ($dashboard['links'])<a href="{{ route('master.outlets.show', $row['id']) }}" class="{{ $nameLink }}">{{ $row['name'] }}</a>@else<span class="break-words">{{ $row['name'] }}</span>@endif
                                        <p class="break-words text-xs font-normal {{ $muted }}">{{ $row['code'] }} · {{ $row['area'] ?? 'Tanpa area' }}</p>
                                    </td>
                                    <td class="{{ $td }} font-medium {{ $row['status']?->textClass() }}">{{ $row['status']?->label() ?? '-' }}</td>
                                    <td class="{{ $td }} text-right tabular-nums">{{ $num($row['order_count']) }}</td>
                                    <td class="{{ $td }} text-right tabular-nums">
                                        @if ($row['omzet'] === null)
                                            <span class="{{ $nullValue }}">—</span>
                                        @else
                                            {{ $rp($row['omzet']) }}
                                        @endif
                                    </td>
                                    <td class="{{ $td }} pr-5 text-right text-xs font-normal tabular-nums" data-testid="outlet-receivable">
                                        @if ($row['receivable'] > 0)
                                            <span class="{{ $amber }}">{{ $rp($row['receivable']) }}</span>
                                        @else
                                            <span class="{{ $nullValue }}">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <ol class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                        @foreach ($outletRanking['rows'] as $row)
                            <li class="flex items-start gap-3 px-5 py-3 text-sm text-slate-900 dark:text-slate-100 {{ $rankWeight($row['rank']) }}">
                                <span class="w-6 shrink-0 tabular-nums {{ $muted }}">{{ $row['rank'] }}</span>
                                <div class="min-w-0 flex-1">
                                    @if ($dashboard['links'])<a href="{{ route('master.outlets.show', $row['id']) }}" class="{{ $nameLink }}">{{ $row['name'] }}</a>@else<span class="break-words">{{ $row['name'] }}</span>@endif
                                    <p class="break-words text-xs font-normal {{ $muted }}">{{ $row['code'] }} · {{ $row['area'] ?? 'Tanpa area' }}</p>
                                    <p class="text-xs font-medium {{ $row['status']?->textClass() }}">{{ $row['status']?->label() ?? '-' }}</p>
                                    @if ($row['receivable'] > 0)
                                        <p class="text-xs font-normal {{ $amber }}">Piutang {{ $rp($row['receivable']) }}</p>
                                    @endif
                                </div>
                                <p class="shrink-0 text-right tabular-nums">
                                    @if ($outletRanking['basis'] === 'omzet')
                                        {{ $rp((int) $row['omzet']) }}
                                        <span class="block text-xs font-normal {{ $muted }}">{{ $num($row['order_count']) }} order</span>
                                    @else
                                        {{ $num($row['order_count']) }} <span class="font-normal {{ $muted }}">order</span>
                                    @endif
                                </p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </x-page-overlap>
