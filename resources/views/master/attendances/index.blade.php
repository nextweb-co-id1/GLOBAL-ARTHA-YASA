{{--
    Absensi Pengguna (role master, READ-ONLY). Data dari AttendanceReportService
    ($daily untuk tampilan Harian, $monthly untuk Rekap bulanan; yang lain null).
--}}
@php
    use App\Models\User;
    use Carbon\CarbonImmutable;

    // ---- Format ----
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $pct = fn (?int $v) => $v === null ? '-' : $v.'%';
    $roleLabel = fn (User $u) => User::ROLES[$u->role] ?? $u->role;

    // ---- Gaya ----
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';
    $cardDesc = 'mt-0.5 text-sm text-slate-500 dark:text-slate-400';
    $muted = 'text-slate-500 dark:text-slate-400';
    $th = 'px-3 py-3 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $filterLabel = 'block text-xs font-medium text-blue-100 dark:text-slate-400';
    $navButton = 'inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-blue-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $emerald = 'text-emerald-700 dark:text-emerald-400';
    $amber = 'text-amber-700 dark:text-amber-400';
    $red = 'text-red-700 dark:text-red-400';
    $blue = 'text-blue-700 dark:text-blue-400';
    $navy = 'text-blue-900 dark:text-blue-300';
    $slate = 'text-slate-500 dark:text-slate-400';
    $pctClass = fn (?int $v) => match (true) {
        $v === null => $muted,
        $v >= 90 => $emerald,
        $v >= 75 => $amber,
        default => $red,
    };

    $isDaily = $filters['view'] === 'harian';
    $data = $isDaily ? $daily : $monthly;
    $today = \App\Services\AttendanceStatusService::today();

    // Parameter yang dibawa link tanggal / hapus filter.
    $base = array_filter([
        'tampilan' => $filters['view'] === 'harian' ? null : $filters['view'],
        'area' => $filters['area'],
        'role' => $filters['role'],
    ], fn ($v) => filled($v));
    $withDate = fn (string $date) => $base + ($date === $today ? [] : ['tanggal' => $date]) + array_filter(['q' => $filters['q']]);
    $periodParams = $isDaily
        ? ($filters['date'] === $today ? [] : ['tanggal' => $filters['date']])
        : ($filters['month'] === substr($today, 0, 7) ? [] : ['bulan' => $filters['month']]);

    $kpis = $isDaily
        ? [
            ['label' => 'Hadir', 'value' => $num($daily['stats']['present']), 'class' => $emerald,
             'note' => $num($daily['stats']['late']).' terlambat'],
            ['label' => 'Izin, sakit, cuti', 'value' => $num($daily['stats']['leave']), 'class' => $blue,
             'note' => 'Pengajuan yang disetujui'],
            $daily['isUpcoming']
                ? ['label' => 'Belum absen', 'value' => $num($daily['stats']['pending']), 'class' => $slate, 'note' => 'Belum check-in']
                : ['label' => 'Tidak hadir', 'value' => $num($daily['stats']['absent']), 'class' => $red, 'note' => 'Tanpa absen dan tanpa izin'],
            ['label' => 'Total pengguna', 'value' => $num($daily['stats']['total']), 'class' => $navy,
             'note' => $daily['stats']['percent'].'% hadir'],
        ]
        : [
            ['label' => 'Rata-rata kehadiran', 'value' => $pct($monthly['totals']['percent']), 'class' => $pctClass($monthly['totals']['percent']),
             'note' => 'Dari '.$num($monthly['totals']['work_days']).' hari kerja'],
            ['label' => 'Total terlambat', 'value' => $num($monthly['totals']['late']), 'class' => $amber, 'note' => 'Kali'],
            ['label' => 'Total izin, sakit, cuti', 'value' => $num($monthly['totals']['izin'] + $monthly['totals']['sakit'] + $monthly['totals']['cuti']), 'class' => $blue, 'note' => 'Hari'],
            ['label' => 'Total tidak hadir', 'value' => $num($monthly['totals']['absent']), 'class' => $red, 'note' => 'Hari'],
        ];

    $showEmpty = ! $data['hasData'] || $data['total'] === 0;
    $summary = 'Menampilkan '.$num($data['rows']->count()).' dari '.$num($data['total']).' pengguna';
@endphp

<x-master-layout title="Absensi Pengguna" :flash="false">
    {{-- State dialog (pola sama dengan halaman Pengguna): satu dialog, isi diganti per baris. --}}
    <div x-data="{
            dialog: false,
            mode: 'photos',
            photo: { name: '', date: '', in: null, out: null, inTime: '-', outTime: '-' },
            detail: { name: '', month: '', days: [] },
            trigger: null,
            ask(mode, el, payload) {
                this.mode = mode;
                if (mode === 'photos') this.photo = payload; else this.detail = payload;
                this.trigger = el;
                this.dialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.dialog);
            },
            close() {
                if (! this.dialog) return;
                this.dialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            trap(e) {
                if (! this.$refs.dialog) return;
                const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex=\'-1\'])')]
                    .filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }"
         x-on:keydown.escape.window="close()">
    {{-- 1. Header band + filter --}}
    <x-page-header label="PENGGUNA" title="Absensi Pengguna" subtitle="Pantau kehadiran ASM dan Sales di semua area.">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400" data-testid="filter-label">
            {{ $isDaily ? $daily['dateLabel'] : 'Rekap '.$monthly['monthLabel'] }}{{ $isDaily && $daily['isToday'] ? ' (hari ini)' : '' }}
            · {{ $filters['area'] ? $areas->firstWhere('id', $filters['area'])?->name : 'Semua area' }}
            · {{ $filters['role'] ? $roles[$filters['role']] : 'ASM dan Sales' }}
        </p>

        <x-slot:actions>
            <form method="GET" action="{{ route('master.attendances.index') }}" role="search" aria-label="Filter absensi"
                  x-data="{
                      view: @js($filters['view']),
                      submit() { this.$nextTick(() => this.$root.requestSubmit()); },
                  }"
                  x-on:submit="$root.querySelectorAll('input[name], select[name]').forEach(el => { if (el.value === '') el.disabled = true; })"
                  x-on:pageshow.window="$root.querySelectorAll('[name]').forEach(el => el.disabled = false)"
                  class="grid w-full grid-cols-1 gap-3 sm:w-auto sm:grid-cols-2 sm:items-end">
                @if (filled($filters['q']))
                    <input type="hidden" name="q" value="{{ $filters['q'] }}">
                @endif

                <div class="min-w-0 sm:w-56">
                    <label for="filter-tampilan" class="{{ $filterLabel }}">Tampilan</label>
                    <x-select-input id="filter-tampilan" name="tampilan" class="mt-1 block w-full" x-model="view" x-on:change="submit()">
                        @foreach ($views as $value => $label)
                            <option value="{{ $value }}" @selected($filters['view'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                @if ($isDaily)
                    <div class="min-w-0 sm:w-56">
                        <div class="flex items-baseline justify-between gap-3">
                            <label for="filter-tanggal" class="{{ $filterLabel }}">Tanggal</label>
                            @unless ($daily['isToday'])
                                <a href="{{ route('master.attendances.index', $withDate($today)) }}" class="rounded text-xs font-medium text-white underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-white">Hari ini</a>
                            @endunless
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <a href="{{ route('master.attendances.index', $withDate($daily['prevDate'])) }}" class="{{ $navButton }}" aria-label="Hari sebelumnya" title="Hari sebelumnya">
                                <x-icon name="chevron-left" />
                            </a>
                            <x-text-input id="filter-tanggal" type="date" name="tanggal" :value="$filters['date']" class="block h-10 min-w-0 flex-1"
                                          x-bind:disabled="view !== 'harian'" x-on:change="if ($el.value) submit()" required />
                            <a href="{{ route('master.attendances.index', $withDate($daily['nextDate'])) }}" class="{{ $navButton }}" aria-label="Hari berikutnya" title="Hari berikutnya">
                                <x-icon name="chevron-right" />
                            </a>
                        </div>
                    </div>
                @else
                    <div class="min-w-0 sm:w-56">
                        <label for="filter-bulan" class="{{ $filterLabel }}">Bulan</label>
                        <x-text-input id="filter-bulan" type="month" name="bulan" :value="$filters['month']" :max="substr($today, 0, 7)"
                                      class="mt-1 block h-10 w-full" x-bind:disabled="view !== 'bulanan'" x-on:change="if ($el.value) submit()" required />
                    </div>
                @endif

                <div class="min-w-0 sm:w-56">
                    <label for="filter-area" class="{{ $filterLabel }}">Area</label>
                    <x-select-input id="filter-area" name="area" class="mt-1 block w-full" x-on:change="submit()">
                        <option value="">Semua area</option>
                        @foreach ($areas as $area)
                            <option value="{{ $area->id }}" @selected($filters['area'] === $area->id)>{{ $area->name }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                <div class="min-w-0 sm:w-56">
                    <label for="filter-role" class="{{ $filterLabel }}">Role</label>
                    <x-select-input id="filter-role" name="role" class="mt-1 block w-full" x-on:change="submit()">
                        <option value="">Semua</option>
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}" @selected($filters['role'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>

                <noscript>
                    <button type="submit" class="h-11 rounded-lg bg-white px-5 text-sm font-semibold text-blue-900">Terapkan</button>
                </noscript>
            </form>
        </x-slot:actions>
    </x-page-header>

    {{-- 2. Kartu statistik, menimpa header band --}}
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

    @if ($isDaily && ! $daily['isWorkDay'])
        <p class="mt-6 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300" role="status">
            {{ $daily['isToday'] ? 'Hari ini bukan hari kerja.' : 'Tanggal ini bukan hari kerja.' }}
        </p>
    @endif

    {{-- 3. Kartu utama --}}
    <section aria-labelledby="absensi-title" class="{{ $card }} mt-6">
        <div class="{{ $cardHeader }}">
            <h2 id="absensi-title" class="{{ $cardTitle }}">{{ $isDaily ? 'Absensi harian' : 'Rekap '.$monthly['monthLabel'] }}</h2>
            <p class="{{ $cardDesc }}">
                @if ($isDaily)
                    Urut: tidak hadir / belum absen, terlambat, lalu lainnya.
                @else
                    Hari kerja {{ $monthly['isCurrentMonth'] ? 'sampai hari ini' : 'dalam bulan ini' }}. Hadir termasuk terlambat. Klik nama untuk melihat detail per hari.
                @endif
            </p>
        </div>

        @if ($showEmpty)
            <div class="px-4 py-12 text-center">
                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada data absensi.</p>
                <p class="mt-1 text-sm {{ $muted }}">Absensi diisi oleh ASM dan Sales lewat aplikasi.</p>
            </div>
        @else
            <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <x-filter-bar :action="route('master.attendances.index')" label="Cari pengguna"
                              grid="md:grid-cols-2 lg:grid-cols-3"
                              :hidden="$base + $periodParams"
                              :active="filled($filters['q'])"
                              :clear-url="route('master.attendances.index', $base + $periodParams)"
                              :summary="$summary">
                    <x-filter-search class="md:col-span-2 lg:col-span-1" name="q" :value="$filters['q']" label="Cari pengguna" placeholder="Nama atau username" />
                </x-filter-bar>
            </div>

            @if ($data['rows']->isEmpty())
                <p class="px-4 py-12 text-center text-sm {{ $muted }}">Tidak ada pengguna yang cocok dengan pencarian.</p>
            @elseif ($isDaily)
                {{-- ================= HARIAN: desktop ================= --}}
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full min-w-[980px] text-left text-sm" data-testid="daily-table">
                        <thead>
                            <tr class="whitespace-nowrap border-b border-slate-200 dark:border-slate-800">
                                <th scope="col" class="{{ $th }} pl-5">Nama</th>
                                <th scope="col" class="{{ $th }}">Area</th>
                                <th scope="col" class="{{ $th }}">Status</th>
                                <th scope="col" class="{{ $th }}">Masuk</th>
                                <th scope="col" class="{{ $th }}">Pulang</th>
                                <th scope="col" class="{{ $th }}">Durasi kerja</th>
                                <th scope="col" class="{{ $th }}">Foto</th>
                                <th scope="col" class="{{ $th }} pr-5">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($daily['rows'] as $row)
                                @php $u = $row['user']; @endphp
                                <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="min-w-[11rem] py-3 pl-5 pr-3">
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $u->name }}</p>
                                        <p class="text-xs {{ $muted }}">{{ '@'.$u->username }} · {{ $roleLabel($u) }}</p>
                                    </td>
                                    <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $row['area'] ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $row['status']->textClass() }}">{{ $row['status']->label() }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">
                                        {{ $row['in'] ?? '-' }}
                                        @if ($row['attendance']?->check_in_status === 'tepat_waktu')
                                            <span class="ml-1 text-xs font-medium text-emerald-700 dark:text-emerald-400">(Tepat Waktu)</span>
                                        @elseif ($row['attendance']?->check_in_status === 'terlambat')
                                            <span class="ml-1 text-xs font-medium text-red-700 dark:text-red-400">(Terlambat {{ \App\Models\Attendance::lateLabel($row['attendance']->late_minutes) }})</span>
                                        @endif
                                        @if ($row['in_map'])
                                            <a href="{{ $row['in_map'] }}" target="_blank" rel="noopener" class="{{ $link }} ml-1 text-xs">Lokasi</a>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">
                                        {{ $row['out'] ?? '-' }}
                                        @if ($row['out_map'])
                                            <a href="{{ $row['out_map'] }}" target="_blank" rel="noopener" class="{{ $link }} ml-1 text-xs">Lokasi</a>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $row['duration'] ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3">
                                        @include('master.attendances._photo-button', ['row' => $row, 'date' => $daily['dateLabel'], 'link' => $link, 'muted' => $muted, 'label' => 'Lihat'])
                                    </td>
                                    <td class="max-w-[16rem] py-3 pl-3 pr-5 text-slate-600 dark:text-slate-400">
                                        <p class="truncate" @if (filled($row['note'])) title="{{ $row['note'] }}" @endif>{{ $row['note'] ?: '-' }}</p>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- ================= HARIAN: mobile & tablet ================= --}}
                <ul class="divide-y divide-slate-100 lg:hidden dark:divide-slate-800">
                    @foreach ($daily['rows'] as $row)
                        @php $u = $row['user']; @endphp
                        <li class="px-5 py-3">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 break-words font-semibold text-slate-900 dark:text-slate-100">{{ $u->name }}</p>
                                <span class="shrink-0 text-sm font-bold {{ $row['status']->textClass() }}">{{ $row['status']->label() }}</span>
                            </div>
                            <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{{ $roleLabel($u) }} · {{ $row['area'] ?? 'Tanpa area' }}</p>
                            <p class="mt-0.5 text-sm tabular-nums text-slate-700 dark:text-slate-300">
                                Masuk {{ $row['in'] ?? '-' }}
                                @if ($row['attendance']?->check_in_status === 'tepat_waktu')
                                    <span class="font-medium text-emerald-700 dark:text-emerald-400">(Tepat Waktu)</span>
                                @elseif ($row['attendance']?->check_in_status === 'terlambat')
                                    <span class="font-medium text-red-700 dark:text-red-400">(Terlambat {{ \App\Models\Attendance::lateLabel($row['attendance']->late_minutes) }})</span>
                                @endif
                                 – Pulang {{ $row['out'] ?? '-' }}
                                @if ($row['duration'])
                                    <span class="{{ $muted }}">· Durasi {{ $row['duration'] }}</span>
                                @endif
                            </p>
                            @if ($row['in_map'] || $row['out_map'] || $row['photos'])
                                <p class="mt-1 flex flex-wrap gap-x-4 text-xs">
                                    @if ($row['in_map'])
                                        <a href="{{ $row['in_map'] }}" target="_blank" rel="noopener" class="{{ $link }} inline-flex min-h-[44px] items-center">Lokasi masuk</a>
                                    @endif
                                    @if ($row['out_map'])
                                        <a href="{{ $row['out_map'] }}" target="_blank" rel="noopener" class="{{ $link }} inline-flex min-h-[44px] items-center">Lokasi pulang</a>
                                    @endif
                                    @if ($row['photos'])
                                        @include('master.attendances._photo-button', ['row' => $row, 'date' => $daily['dateLabel'], 'link' => $link.' inline-flex min-h-[44px] items-center', 'muted' => $muted, 'label' => 'Lihat foto'])
                                    @endif
                                </p>
                            @endif
                            @if (filled($row['note']))
                                <p class="mt-0.5 truncate text-xs {{ $muted }}" title="{{ $row['note'] }}">{{ $row['note'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                {{-- ================= BULANAN ================= --}}
                @php
                    $cols = [
                        ['key' => 'work_days', 'label' => 'Hari kerja'],
                        ['key' => 'present', 'label' => 'Hadir'],
                        ['key' => 'late', 'label' => 'Terlambat'],
                        ['key' => 'izin', 'label' => 'Izin'],
                        ['key' => 'sakit', 'label' => 'Sakit'],
                        ['key' => 'cuti', 'label' => 'Cuti'],
                        ['key' => 'absent', 'label' => 'Tidak hadir'],
                    ];
                    // Detail per hari untuk dialog.
                    $detail = fn (array $row) => [
                        'name' => $row['user']->name,
                        'month' => $monthly['monthLabel'],
                        'days' => array_map(fn ($d) => [
                            'date' => CarbonImmutable::parse($d['date'])->locale('id')->isoFormat('ddd, D MMM'),
                            'status' => $d['status']->label(),
                            'cls' => $d['status']->textClass(),
                            'in' => \App\Models\Attendance::time($d['attendance']?->check_in_at) ?? '-',
                            'out' => \App\Models\Attendance::time($d['attendance']?->check_out_at) ?? '-',
                        ], array_reverse($row['days'])),
                    ];
                    $openDetail = fn (array $row) => "ask('days', \$el, ".\Illuminate\Support\Js::from($detail($row)).')';
                    $totals = $monthly['totals'];
                @endphp

                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full min-w-[900px] text-sm" data-testid="monthly-table">
                        <thead>
                            <tr class="whitespace-nowrap border-b border-slate-200 dark:border-slate-800">
                                <th scope="col" class="{{ $th }} pl-5 text-left">Nama</th>
                                <th scope="col" class="{{ $th }} text-left">Area</th>
                                @foreach ($cols as $col)
                                    <th scope="col" class="{{ $th }} text-right">{{ $col['label'] }}</th>
                                @endforeach
                                <th scope="col" class="{{ $th }} pr-5 text-right">Kehadiran</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($monthly['rows'] as $row)
                                <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <th scope="row" class="min-w-[11rem] py-3 pl-5 pr-3 text-left font-normal">
                                        <button type="button" class="{{ $link }} text-left font-semibold" x-on:click="{{ $openDetail($row) }}">{{ $row['user']->name }}</button>
                                        <p class="text-xs {{ $muted }}">{{ $roleLabel($row['user']) }}</p>
                                    </th>
                                    <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $row['area'] ?? '-' }}</td>
                                    @foreach ($cols as $col)
                                        <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $num($row[$col['key']]) }}</td>
                                    @endforeach
                                    <td class="whitespace-nowrap py-3 pl-3 pr-5 text-right font-bold tabular-nums {{ $pctClass($row['percent']) }}">{{ $pct($row['percent']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-slate-200 font-semibold dark:border-slate-800" data-testid="monthly-total">
                                <th scope="row" colspan="2" class="py-3 pl-5 pr-3 text-left text-slate-900 dark:text-slate-100">Total / rata-rata</th>
                                @foreach ($cols as $col)
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num($totals[$col['key']]) }}</td>
                                @endforeach
                                <td class="whitespace-nowrap py-3 pl-3 pr-5 text-right tabular-nums {{ $pctClass($totals['percent']) }}">{{ $pct($totals['percent']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <ul class="divide-y divide-slate-100 lg:hidden dark:divide-slate-800">
                    @foreach ([...$monthly['rows']->all(), ['user' => null, 'area' => null] + $totals] as $row)
                        <li class="px-5 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    @if ($row['user'])
                                        <button type="button" class="{{ $link }} inline-flex min-h-[44px] items-center break-words text-left font-semibold" x-on:click="{{ $openDetail($row) }}">{{ $row['user']->name }}</button>
                                        <p class="text-sm {{ $muted }}">{{ $roleLabel($row['user']) }} · {{ $row['area'] ?? 'Tanpa area' }}</p>
                                    @else
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">Total / rata-rata</p>
                                    @endif
                                </div>
                                <span class="shrink-0 font-bold tabular-nums {{ $pctClass($row['percent']) }}">{{ $pct($row['percent']) }}</span>
                            </div>
                            <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1.5 text-sm">
                                @foreach ($cols as $col)
                                    <div class="flex items-baseline justify-between gap-2">
                                        <dt class="{{ $muted }}">{{ $col['label'] }}</dt>
                                        <dd @class(['tabular-nums text-slate-700 dark:text-slate-300', 'font-semibold' => $row['user'] === null])>{{ $num($row[$col['key']]) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </section>

    @include('master.attendances._dialog')
    </div>
</x-master-layout>
