{{--
    Isi halaman Export Laporan, dipakai master (master.reports.index) dan ASM (asm.reports.index).
    Daftar & keterangan kolom di config/reports.php. Semua form GET ke "{$routePrefix}.<laporan>":
    - Lap. Order (orders): Per order / Per item; periode, area, status (default Terverifikasi), dibuat oleh, outlet.
    - Lap. Piutang (receivables): Ringkasan per outlet / Detail transaksi; sumber konsinyasi (modul Kasir belum ada).
    - Lap. Konsinyasi (consignments): item dokumen tervalidasi; periode, area, jenis, outlet.
    - Lap. Tugas (tasks), Lap. Visit (visits), Map Visit (visit-map): periode, area, petugas, status.
    - Lap. Stok (stocks): stok gudang per area / sisa titipan di outlet (posisi saat ini); area.
    Untuk ASM, daftar area & pilihan lain sudah dibatasi area ASM (server juga membatasi).
    Variabel: $routePrefix, $allAreasText, $filters (order), $consignmentFilters, $fieldFilters, $periods, $kinds,
    $stockKinds, $areas, $creators, $outlets, $consignmentOutlets, $officers.
--}}
@php
    use App\Enums\ConsignmentDocumentType;
    use App\Enums\DailyTaskStatus;
    use App\Enums\OrderStatus;
    use App\Enums\VisitStatus;

    $reports = config('reports');
    $cf = $consignmentFilters;
    $ff = $fieldFilters;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $footer = 'flex flex-col gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800';
    $hint = 'text-xs text-slate-500 dark:text-slate-400';
    $grid = 'grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3';
    $radioCard = 'flex min-h-[56px] cursor-pointer items-start gap-3 rounded-lg border px-3 py-3 focus-within:ring-2 focus-within:ring-blue-700 dark:focus-within:ring-blue-500';
    $radioOn = 'border-blue-700 bg-blue-50 dark:border-blue-500 dark:bg-blue-500/10';
    $radioOff = 'border-slate-200 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50';
    $radio = 'mt-0.5 h-5 w-5 shrink-0 border-slate-300 text-blue-800 focus:ring-0 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500';
    $available = fn (array $r) => $r['available']
        ? '<p class="text-sm font-medium text-emerald-700 dark:text-emerald-400">Tersedia</p>'
        : '<p class="text-sm font-medium text-slate-500 dark:text-slate-400">Belum tersedia</p>';
    $area = fn (string $prefix, ?int $selected) => ['prefix' => $prefix, 'selected' => $selected, 'areas' => $areas, 'allAreasText' => $allAreasText];

    // Laporan lapangan (Tugas, Visit, Map Visit): field petugas & status sama, pilihan status beda.
    $fieldReports = [
        ['key' => 'tasks', 'route' => 'tasks', 'prefix' => 'tk', 'statusLabel' => 'Status tugas',
            'statuses' => DailyTaskStatus::cases(), 'note' => 'Status Terlewat = dijadwalkan tetapi tanggalnya sudah lewat. Jam dalam WIB.'],
        ['key' => 'visits', 'route' => 'visits', 'prefix' => 'vs', 'statusLabel' => 'Status kunjungan',
            'statuses' => VisitStatus::cases(), 'note' => 'Periode berdasarkan tanggal check-in (WIB).'],
        ['key' => 'visit_map', 'route' => 'visit-map', 'prefix' => 'vm', 'statusLabel' => 'Status kunjungan',
            'statuses' => VisitStatus::cases(), 'note' => 'Hanya kunjungan dengan titik GPS check-in. Kolom peta bisa diklik untuk membuka Google Maps.'],
    ];
@endphp

{{-- Lap. Order --}}
<section aria-labelledby="report-order-title" class="{{ $card }}">
    <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h2 id="report-order-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $reports['orders']['title'] }}</h2>
        {!! $available($reports['orders']) !!}
    </div>

    <form method="GET" action="{{ route($routePrefix.'.orders') }}" class="space-y-5 p-5"
          x-data="{ period: @js($filters['period']), kind: @js($filters['kind']) }">
        <fieldset>
            <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis laporan</legend>
            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($kinds as $value => $label)
                    <label class="{{ $radioCard }}" x-bind:class="kind === @js($value) ? @js($radioOn) : @js($radioOff)">
                        <input type="radio" name="jenis" value="{{ $value }}" x-model="kind" @checked($filters['kind'] === $value) class="{{ $radio }}">
                        <span>
                            <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $label }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $reports['orders']['kinds'][$value] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="{{ $grid }}">
            @include('master.reports._period-fields', ['prefix' => 'report', 'filters' => $filters, 'periods' => $periods])
            @include('master.reports._area-field', $area('report', $filters['area']))
            <div class="min-w-0">
                <x-input-label for="report-status" value="Status order" />
                <x-select-input id="report-status" name="status" class="mt-1.5 block h-11 w-full">
                    @foreach (OrderStatus::cases() as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                    <option value="semua" @selected($filters['status'] === 'semua')>Semua status</option>
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="report-user" value="Dibuat oleh" />
                <x-select-input id="report-user" name="dibuat_oleh" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach ($creators as $u)
                        <option value="{{ $u->id }}" @selected($filters['user'] === $u->id)>{{ $u->name }} ({{ $u->roleLabel() }}){{ $u->trashed() ? ' (dihapus)' : '' }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="report-outlet" value="Outlet" />
                <x-select-input id="report-outlet" name="outlet" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua outlet</option>
                    @foreach ($outlets as $o)
                        <option value="{{ $o->id }}" @selected($filters['outlet'] === $o->id)>{{ $o->name }} · {{ $o->code }}</option>
                    @endforeach
                </x-select-input>
            </div>
        </div>

        <div class="{{ $footer }}">
            <p class="{{ $hint }}">Omzet dihitung dari order terverifikasi. Nilai uang dalam Rupiah.</p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="{{ $btnPrimary }}">
                    <x-icon name="arrow-down-tray" />
                    Unduh Excel
                </button>
                @if (Route::has($routePrefix.'.orders-pdf'))
                <button type="submit" formaction="{{ route($routePrefix.'.orders-pdf') }}" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border-2 border-blue-800 px-5 text-sm font-semibold text-blue-800 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:border-blue-600 dark:text-blue-400 dark:hover:bg-blue-950 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                    <x-icon name="document-text" />
                    Unduh PDF
                </button>
                @endif
            </div>
        </div>
    </form>
</section>

{{-- Lap. Piutang (sumber konsinyasi) --}}
<section aria-labelledby="report-ar-title" class="{{ $card }}">
    <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h2 id="report-ar-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $reports['receivables']['title'] }}</h2>
        {!! $available($reports['receivables']) !!}
    </div>

    <form method="GET" action="{{ route($routePrefix.'.receivables') }}" class="space-y-5 p-5"
          x-data="{ period: @js($cf['period']), kind: @js($cf['kind']) }">
        <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">{{ $reports['receivables']['note'] }}</p>

        <fieldset>
            <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis laporan</legend>
            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($reports['receivables']['kinds'] as $value => $kind)
                    <label class="{{ $radioCard }}" x-bind:class="kind === @js($value) ? @js($radioOn) : @js($radioOff)">
                        <input type="radio" name="jenis" value="{{ $value }}" x-model="kind" @checked($cf['kind'] === $value) class="{{ $radio }}">
                        <span>
                            <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $kind['label'] }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $kind['columns'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="{{ $grid }}">
            <template x-if="kind === 'detail'">
                <div class="contents">
                    @include('master.reports._period-fields', ['prefix' => 'ar', 'filters' => $cf, 'periods' => $periods])
                </div>
            </template>
            @include('master.reports._area-field', $area('ar', $cf['area']))
            <div class="min-w-0">
                <x-input-label for="ar-outlet" value="Outlet" />
                <x-select-input id="ar-outlet" name="outlet" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua outlet</option>
                    @foreach ($consignmentOutlets as $o)
                        <option value="{{ $o->id }}" @selected($cf['outlet'] === $o->id)>{{ $o->name }} · {{ $o->code }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <label x-show="kind === 'ringkasan'" class="flex min-h-[44px] cursor-pointer items-center gap-2 self-end text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" name="semua" value="1" @checked($cf['all']) x-bind:disabled="kind !== 'ringkasan'"
                       class="h-5 w-5 rounded border-slate-300 text-blue-800 focus:ring-blue-700 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500">
                Tampilkan semua outlet (termasuk yang sudah lunas)
            </label>
        </div>

        <div class="{{ $footer }}">
            <p class="{{ $hint }}">Hanya lapor terjual &amp; pembayaran tervalidasi. Nilai uang dalam Rupiah. Keterangan lengkap di sheet Info.</p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="{{ $btnPrimary }}">
                    <x-icon name="arrow-down-tray" />
                    Unduh Excel
                </button>
                @if (Route::has($routePrefix.'.receivables-pdf'))
                <button type="submit" formaction="{{ route($routePrefix.'.receivables-pdf') }}" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border-2 border-blue-800 px-5 text-sm font-semibold text-blue-800 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:border-blue-600 dark:text-blue-400 dark:hover:bg-blue-950 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                    <x-icon name="document-text" />
                    Unduh PDF
                </button>
                @endif
            </div>
        </div>
    </form>
</section>

{{-- Lap. Konsinyasi --}}
<section aria-labelledby="report-consignment-title" class="{{ $card }}">
    <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h2 id="report-consignment-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $reports['consignments']['title'] }}</h2>
        {!! $available($reports['consignments']) !!}
    </div>

    <form method="GET" action="{{ route($routePrefix.'.consignments') }}" class="space-y-5 p-5"
          x-data="{ period: @js($cf['period']) }">
        <p class="{{ $hint }}">Kolom: {{ $reports['consignments']['columns'] }}</p>

        <div class="{{ $grid }}">
            @include('master.reports._period-fields', ['prefix' => 'cs', 'filters' => $cf, 'periods' => $periods])
            @include('master.reports._area-field', $area('cs', $cf['area']))
            <div class="min-w-0">
                <x-input-label for="cs-type" value="Jenis" />
                <x-select-input id="cs-type" name="jenis_dokumen" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua jenis</option>
                    @foreach (ConsignmentDocumentType::cases() as $type)
                        <option value="{{ $type->value }}" @selected($cf['type'] === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="cs-outlet" value="Outlet" />
                <x-select-input id="cs-outlet" name="outlet" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua outlet</option>
                    @foreach ($consignmentOutlets as $o)
                        <option value="{{ $o->id }}" @selected($cf['outlet'] === $o->id)>{{ $o->name }} · {{ $o->code }}</option>
                    @endforeach
                </x-select-input>
            </div>
        </div>

        <div class="{{ $footer }}">
            <p class="{{ $hint }}">Hanya dokumen tervalidasi. Nilai uang dalam Rupiah.</p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="{{ $btnPrimary }}">
                    <x-icon name="arrow-down-tray" />
                    Unduh Excel
                </button>
                @if (Route::has($routePrefix.'.consignments-pdf'))
                <button type="submit" formaction="{{ route($routePrefix.'.consignments-pdf') }}" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border-2 border-blue-800 px-5 text-sm font-semibold text-blue-800 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:border-blue-600 dark:text-blue-400 dark:hover:bg-blue-950 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                    <x-icon name="document-text" />
                    Unduh PDF
                </button>
                @endif
            </div>
        </div>
    </form>
</section>

{{-- Lap. Tugas, Lap. Visit, Map Visit --}}
@foreach ($fieldReports as $r)
    @php $meta = $reports[$r['key']]; $p = $r['prefix']; @endphp
    <section aria-labelledby="report-{{ $p }}-title" class="{{ $card }}">
        <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <h2 id="report-{{ $p }}-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $meta['title'] }}</h2>
            {!! $available($meta) !!}
        </div>

        <form method="GET" action="{{ route($routePrefix.'.'.$r['route']) }}" class="space-y-5 p-5"
              x-data="{ period: @js($ff['period']) }">
            <p class="{{ $hint }}">Kolom: {{ $meta['columns'] }}</p>

            <div class="{{ $grid }}">
                @include('master.reports._period-fields', ['prefix' => $p, 'filters' => $ff, 'periods' => $periods])
                @include('master.reports._area-field', $area($p, $ff['area']))
                <div class="min-w-0">
                    <x-input-label for="{{ $p }}-petugas" :value="$r['key'] === 'tasks' ? 'Sales' : 'Petugas'" />
                    <x-select-input id="{{ $p }}-petugas" name="petugas" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach ($officers as $u)
                            <option value="{{ $u->id }}" @selected($ff['user'] === $u->id)>{{ $u->name }} ({{ $u->roleLabel() }}){{ $u->trashed() ? ' (dihapus)' : '' }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="{{ $p }}-status" :value="$r['statusLabel']" />
                    <x-select-input id="{{ $p }}-status" name="status" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua status</option>
                        @foreach ($r['statuses'] as $st)
                            <option value="{{ $st->value }}">{{ $st->label() }}</option>
                        @endforeach
                    </x-select-input>
                </div>
            </div>

            <div class="{{ $footer }}">
                <p class="{{ $hint }}">{{ $r['note'] }}</p>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="{{ $btnPrimary }}">
                        <x-icon name="arrow-down-tray" />
                        Unduh Excel
                    </button>
                    @if($r['key'] !== 'visit_map' && Route::has($routePrefix.'.'.$r['route'].'-pdf'))
                    <button type="submit" formaction="{{ route($routePrefix.'.'.$r['route'].'-pdf') }}" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border-2 border-blue-800 px-5 text-sm font-semibold text-blue-800 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:border-blue-600 dark:text-blue-400 dark:hover:bg-blue-950 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                        <x-icon name="document-text" />
                        Unduh PDF
                    </button>
                    @endif
                </div>
            </div>
        </form>
    </section>
@endforeach

{{-- Lap. Stok --}}
<section aria-labelledby="report-stock-title" class="{{ $card }}">
    <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h2 id="report-stock-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $reports['stocks']['title'] }}</h2>
        {!! $available($reports['stocks']) !!}
    </div>

    <form method="GET" action="{{ route($routePrefix.'.stocks') }}" class="space-y-5 p-5"
          x-data="{ kind: @js($ff['kind']) }">
        <fieldset>
            <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis laporan</legend>
            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($stockKinds as $value => $label)
                    <label class="{{ $radioCard }}" x-bind:class="kind === @js($value) ? @js($radioOn) : @js($radioOff)">
                        <input type="radio" name="jenis" value="{{ $value }}" x-model="kind" @checked($ff['kind'] === $value) class="{{ $radio }}">
                        <span>
                            <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $label }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $reports['stocks']['kinds'][$value] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="{{ $grid }}">
            @include('master.reports._area-field', $area('st', $ff['area']))
        </div>

        <div class="{{ $footer }}">
            <p class="{{ $hint }}">Posisi stok saat ini (tanpa periode). Stok gudang hanya produk aktif yang disetujui.</p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="{{ $btnPrimary }}">
                    <x-icon name="arrow-down-tray" />
                    Unduh Excel
                </button>
                @if (Route::has($routePrefix.'.stocks-pdf'))
                <button type="submit" formaction="{{ route($routePrefix.'.stocks-pdf') }}" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border-2 border-blue-800 px-5 text-sm font-semibold text-blue-800 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:border-blue-600 dark:text-blue-400 dark:hover:bg-blue-950 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                    <x-icon name="document-text" />
                    Unduh PDF
                </button>
                @endif
            </div>
        </div>
    </form>
</section>
