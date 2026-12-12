{{--
    Export Laporan (master). Satu filter (tanggal, area, ASM, Sales) di <x-filter-bar>; setiap tombol unduh
    membawa parameter dari $downloads (dibuat ReportController::downloadParams()), jadi isi file = filter halaman.
    Variabel: $filters (dari, sampai, area, asm, sales), $downloads, $counts, $areaOptions, $asmOptions, $salesOptions.
--}}
@php
    use App\Enums\OrderStatus;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $btnBase = 'inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg px-5 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnPrimary = $btnBase.' bg-blue-800 text-white hover:bg-blue-900 dark:bg-blue-600 dark:hover:bg-blue-500';
    $btnSecondary = $btnBase.' border-2 border-blue-800 text-blue-800 hover:bg-blue-50 dark:border-blue-600 dark:text-blue-400 dark:hover:bg-blue-950';

    $hasFilters = $filters['area'] !== '' || $filters['asm'] !== '' || $filters['sales'] !== '';
    $activeCount = count(array_filter([$filters['area'], $filters['asm'], $filters['sales']], fn ($v) => $v !== ''));
    $fmt = fn (string $d) => \Carbon\CarbonImmutable::parse($d)->locale('id')->isoFormat('D MMM YYYY');
    $periodLabel = $fmt($filters['dari']).' – '.$fmt($filters['sampai']);

    // Kartu laporan (judul & keterangan kolom dari config/reports.php). Satu form per kartu: hidden input dari
    // $downloads[params]; tiap tombol = [teks, route (formaction), jenis|null, kunci $counts|null (null = tidak dinonaktifkan)].
    $reports = config('reports');
    $kindsText = fn (array $kinds) => collect($kinds)->map(fn ($text, $key) => (is_array($text) ? $text['label'].': '.$text['columns'] : $text))->implode(' ');
    $reportCards = [
        ['id' => 'orders', 'params' => 'orders', 'title' => $reports['orders']['title'],
            'count' => $num($counts['orders']).' order terverifikasi',
            'desc' => 'Per order: '.$reports['orders']['kinds']['per_order'].' Per item: '.$reports['orders']['kinds']['per_item'],
            'note' => 'Omzet dihitung dari order terverifikasi. Filter Sales = order yang dibuat sales tersebut.',
            'buttons' => [
                ['Excel · Per order', 'master.reports.orders', 'per_order', null],
                ['Excel · Per item', 'master.reports.orders', 'per_item', null],
                ['PDF · Per order', 'master.reports.orders-pdf', 'per_order', null],
                ['PDF · Per item', 'master.reports.orders-pdf', 'per_item', null],
            ]],
        ['id' => 'receivables', 'params' => 'receivables', 'title' => $reports['receivables']['title'],
            'count' => $num($counts['receivables_summary']).' outlet · '.$num($counts['receivables_detail']).' transaksi',
            'desc' => $kindsText($reports['receivables']['kinds']),
            'note' => $reports['receivables']['note'].' Ringkasan per outlet = posisi saat ini (tanpa periode).',
            'buttons' => [
                ['Excel · Ringkasan per outlet', 'master.reports.receivables', 'ringkasan', 'receivables_summary'],
                ['Excel · Detail transaksi', 'master.reports.receivables', 'detail', 'receivables_detail'],
                ['PDF · Ringkasan per outlet', 'master.reports.receivables-pdf', 'ringkasan', 'receivables_summary'],
                ['PDF · Detail transaksi', 'master.reports.receivables-pdf', 'detail', 'receivables_detail'],
            ]],
        ['id' => 'consignments', 'params' => 'consignments', 'title' => $reports['consignments']['title'],
            'count' => $num($counts['consignments']).' item dokumen',
            'desc' => 'Kolom: '.$reports['consignments']['columns'],
            'note' => 'Hanya dokumen tervalidasi. Nilai uang dalam Rupiah.',
            'buttons' => [
                ['Excel', 'master.reports.consignments', null, 'consignments'],
                ['PDF', 'master.reports.consignments-pdf', null, 'consignments'],
            ]],
        ['id' => 'tasks', 'params' => 'tasks', 'title' => $reports['tasks']['title'],
            'count' => $num($counts['tasks']).' tugas',
            'desc' => 'Kolom: '.$reports['tasks']['columns'],
            'note' => 'Filter Sales = petugas. Status Terlewat = dijadwalkan tetapi tanggalnya sudah lewat. Jam dalam WIB.',
            'buttons' => [
                ['Excel', 'master.reports.tasks', null, 'tasks'],
                ['PDF', 'master.reports.tasks-pdf', null, 'tasks'],
            ]],
        ['id' => 'visits', 'params' => 'visits', 'title' => $reports['visits']['title'].' & '.$reports['visit_map']['title'],
            'count' => $num($counts['visits']).' kunjungan · '.$num($counts['visit_map']).' dengan GPS',
            'desc' => 'Kolom: '.$reports['visits']['columns'].' '.$reports['visit_map']['title'].': '.$reports['visit_map']['columns'],
            'note' => 'Periode berdasarkan tanggal check-in (WIB). Map Visit hanya kunjungan dengan titik GPS check-in.',
            'buttons' => [
                ['Excel · '.$reports['visits']['title'], 'master.reports.visits', null, 'visits'],
                ['PDF · '.$reports['visits']['title'], 'master.reports.visits-pdf', null, 'visits'],
                ['Excel · '.$reports['visit_map']['title'], 'master.reports.visit-map', null, 'visit_map'],
            ]],
        ['id' => 'stocks', 'params' => 'stocks', 'title' => $reports['stocks']['title'],
            'count' => $num($counts['stocks']).' baris gudang · '.$num($counts['consignment_stocks']).' baris titipan',
            'desc' => \App\Services\FieldReportService::STOCK_KINDS['gudang'].': '.$reports['stocks']['kinds']['gudang'].' '
                .\App\Services\FieldReportService::STOCK_KINDS['konsinyasi'].': '.$reports['stocks']['kinds']['konsinyasi'],
            'note' => 'Posisi stok saat ini (tanpa periode). Stok gudang hanya produk aktif yang disetujui.',
            'buttons' => [
                ['Excel · Stok gudang per area', 'master.reports.stocks', 'gudang', 'stocks'],
                ['PDF · Stok gudang per area', 'master.reports.stocks-pdf', 'gudang', 'stocks'],
                ['Excel · Sisa titipan di outlet', 'master.reports.stocks', 'konsinyasi', 'consignment_stocks'],
                ['PDF · Sisa titipan di outlet', 'master.reports.stocks-pdf', 'konsinyasi', 'consignment_stocks'],
            ]],
    ];
@endphp

<x-master-layout title="Export Laporan" :flash="false">
    <x-page-header label="LAPORAN" title="Export Laporan" subtitle="Unduh laporan dalam format Excel atau PDF." />

    <x-page-overlap class="space-y-6">
        <section aria-label="Filter laporan" class="{{ $card }} p-4 sm:p-6">
            <x-filter-bar id="report-filter" :action="route('master.reports.index')" label="Filter periode dan wilayah"
                          grid="md:grid-cols-2 lg:grid-cols-5" :active="$hasFilters" :active-count="$activeCount"
                          :clear-url="route('master.reports.index', ['dari' => $filters['dari'], 'sampai' => $filters['sampai']])"
                          :summary="'Periode: '.$periodLabel" mobile-toggle>
                <div class="min-w-0">
                    <x-input-label for="filter-dari" value="Dari tanggal" />
                    <x-text-input type="date" id="filter-dari" name="dari" :value="$filters['dari']" class="mt-1.5 block h-11 w-full" required />
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-sampai" value="Sampai tanggal" />
                    <x-text-input type="date" id="filter-sampai" name="sampai" :value="$filters['sampai']" class="mt-1.5 block h-11 w-full" required />
                </div>
                {{-- Bertingkat: ganti Area -> ASM & Sales dikosongkan; ganti ASM -> Sales dikosongkan.
                     Handler ini jalan sebelum handler submit milik form (event naik dari anak ke induk). --}}
                <div class="contents"
                     x-data
                     x-on:change="
                         const n = $event.target.name;
                         const clear = n === 'area' ? ['asm', 'sales'] : (n === 'asm' ? ['sales'] : []);
                         clear.forEach(k => { const el = $el.querySelector(`input[data-searchable-select][name=${k}]`); if (el) el.value = ''; });
                     ">
                    <div class="min-w-0">
                        <x-input-label for="filter-area" value="Area" />
                        <x-searchable-select id="filter-area" name="area" :options="['' => 'Semua area'] + $areaOptions"
                                             :selected="$filters['area']" placeholder="Semua area" empty-text="Tidak ada area" class="mt-1.5" />
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-asm" value="ASM" />
                        <x-searchable-select id="filter-asm" name="asm" :options="['' => 'Semua ASM'] + $asmOptions"
                                             :selected="$filters['asm']" placeholder="Semua ASM" empty-text="Tidak ada ASM" class="mt-1.5" />
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-sales" value="Sales" />
                        <x-searchable-select id="filter-sales" name="sales" :options="['' => 'Semua Sales'] + $salesOptions"
                                             :selected="$filters['sales']" placeholder="Semua Sales" empty-text="Tidak ada Sales" class="mt-1.5" />
                    </div>
                </div>
            </x-filter-bar>

            <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">
                Filter langsung diterapkan saat diubah. Area &amp; ASM berlaku untuk semua laporan; Sales berlaku untuk Order, Tugas, dan Visit.
            </p>
            <noscript>
                <div class="mt-3 flex justify-end">
                    <button type="submit" form="report-filter" class="{{ $btnPrimary }}">Terapkan Filter</button>
                </div>
            </noscript>
        </section>

        @foreach ($reportCards as $report)
            @php
                $params = $downloads[$report['params']];
                $firstRoute = $report['buttons'][0][1];
            @endphp
            <section aria-labelledby="report-{{ $report['id'] }}-title" class="{{ $card }}" data-report="{{ $report['id'] }}">
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 id="report-{{ $report['id'] }}-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $report['title'] }}</h2>
                    <span class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $report['count'] }}</span>
                </div>
                <form method="GET" action="{{ route($firstRoute) }}" class="space-y-4 p-5">
                    @foreach ($params as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach

                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $report['desc'] }}</p>

                    @if ($report['id'] === 'orders')
                        <div class="max-w-xs">
                            <x-input-label for="report-status" value="Status order" />
                            <x-select-input id="report-status" name="status" class="mt-1.5 block h-11 w-full">
                                @foreach (OrderStatus::cases() as $st)
                                    <option value="{{ $st->value }}" @selected($st->value === \App\Services\OrderReportService::DEFAULT_STATUS)>{{ $st->label() }}</option>
                                @endforeach
                                <option value="semua">Semua status</option>
                            </x-select-input>
                        </div>
                    @endif

                    <div class="flex flex-col gap-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $report['note'] }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($report['buttons'] as [$text, $route, $kind, $countKey])
                                @php $isPdf = str_starts_with($text, 'PDF'); @endphp
                                <button type="submit" formaction="{{ route($route) }}"
                                        @if ($kind !== null) name="jenis" value="{{ $kind }}" @endif
                                        data-download-url="{{ route($route, ($kind !== null ? ['jenis' => $kind] : []) + $params) }}"
                                        class="{{ $isPdf ? $btnSecondary : $btnPrimary }}"
                                        @disabled($countKey !== null && $counts[$countKey] === 0)>
                                    <x-icon :name="$isPdf ? 'document-text' : 'arrow-down-tray'" />
                                    {{ $text }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                </form>
            </section>
        @endforeach
    </x-page-overlap>
</x-master-layout>
