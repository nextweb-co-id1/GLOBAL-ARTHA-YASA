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
    $navButton = 'inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';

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

    // Filter aktif
    $hasActiveFilter = filled($filters['q']) || filled($filters['area']) || filled($filters['role']);

    // Parameter base untuk navigation (periode + semua filter aktif)
    $navParams = collect([
        'tanggal' => $isDaily && $filters['date'] !== $today ? $filters['date'] : null,
        'bulan' => !$isDaily && $filters['month'] !== substr($today, 0, 7) ? $filters['month'] : null,
        'tampilan' => $filters['view'] !== 'harian' ? $filters['view'] : null,
        'q' => filled($filters['q']) ? $filters['q'] : null,
        'area' => filled($filters['area']) ? $filters['area'] : null,
        'role' => filled($filters['role']) ? $filters['role'] : null,
    ])->filter()->all();
    
    // Parameter base untuk clear filter (hanya periode)
    $base = $periodParams = $isDaily
        ? ($filters['date'] === $today ? [] : ['tanggal' => $filters['date']])
        : ($filters['month'] === substr($today, 0, 7) ? [] : ['bulan' => $filters['month']]);
    
    if ($filters['view'] !== 'harian') {
        $base['tampilan'] = $filters['view'];
    }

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
    $summary = $data['rows']->total().' dari '.$num($data['total']).' pengguna';
    
    // Format tanggal untuk filter
    $dateLabel = $isDaily 
        ? CarbonImmutable::parse($filters['date'])->locale('id')->isoFormat('ddd, D MMM YYYY')
        : CarbonImmutable::parse($filters['month'].'-01')->locale('id')->isoFormat('MMMM YYYY');
    
    $prevDate = $isDaily ? CarbonImmutable::parse($filters['date'])->subDay()->format('Y-m-d') : null;
    $nextDate = $isDaily ? CarbonImmutable::parse($filters['date'])->addDay()->format('Y-m-d') : null;
    $isToday = $isDaily && $filters['date'] === $today;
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
    
    {{-- 1. Header sederhana (tanpa filter di kanan) --}}
    <x-page-header label="PENGGUNA" title="Absensi Pengguna" subtitle="Pantau kehadiran ASM dan Sales di semua area.">
        <p class="mt-2 text-sm text-blue-100 dark:text-slate-400">
            {{ $dateLabel }}{{ $isToday ? ' (hari ini)' : '' }}
        </p>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        {{-- 2. Kartu statistik --}}
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <div class="{{ $card }} min-w-0 p-4 sm:p-5">
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $kpi['label'] }}</p>
                    <p class="mt-1.5 break-words text-2xl font-bold leading-tight tracking-tight tabular-nums sm:text-[28px] {{ $kpi['class'] }}">{{ $kpi['value'] }}</p>
                    <p class="mt-1.5 break-words text-xs text-slate-500 sm:text-sm dark:text-slate-400">{{ $kpi['note'] }}</p>
                </div>
            @endforeach
        </div>

        @if ($isDaily && ! $daily['isWorkDay'])
            <p class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300" role="status">
                {{ $daily['isToday'] ? 'Hari ini bukan hari kerja.' : 'Tanggal ini bukan hari kerja.' }}
            </p>
        @endif

        {{-- 3. Filter bar (sama dengan /master/users) --}}
        <x-filter-bar :action="route('master.attendances.index')" 
                      label="Filter absensi"
                      grid="sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6"
                      :hidden="$base"
                      :active="$hasActiveFilter"
                      :clear-url="route('master.attendances.index', $base)"
                      :summary="$summary"
                      class="{{ $card }} p-4 sm:p-6">
            
            {{-- Kolom pencarian (paling lebar) --}}
            <x-filter-search class="sm:col-span-2 lg:col-span-2" 
                             name="q" 
                             :value="$filters['q']" 
                             label="Pencarian" 
                             placeholder="Cari nama atau username" />

            {{-- Tampilan --}}
            <div>
                <x-input-label for="filter-tampilan" value="Tampilan" />
                <x-select-input id="filter-tampilan" name="tampilan" class="mt-1.5 block w-full">
                    @foreach ($views as $value => $label)
                        <option value="{{ $value }}" @selected($filters['view'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </div>

            @if ($isDaily)
                {{-- Tanggal dengan navigasi --}}
                <div class="sm:col-span-2 md:col-span-1">
                    <x-input-label for="filter-tanggal" value="Tanggal" />
                    <div class="mt-1.5 flex items-center gap-2">
                        <a href="{{ route('master.attendances.index', array_merge($navParams, ['tanggal' => $prevDate])) }}" 
                           class="{{ $navButton }}" 
                           aria-label="Hari sebelumnya">
                            <x-icon name="chevron-left" />
                        </a>
                        <x-text-input id="filter-tanggal" 
                                      type="date" 
                                      name="tanggal" 
                                      :value="$filters['date']" 
                                      class="block min-w-0 flex-1"
                                      required />
                        <button type="button"
                                x-on:click="window.location.href = '{{ route('master.attendances.index', array_merge($navParams, ['tanggal' => $nextDate])) }}'"
                                @disabled($nextDate > $today)
                                class="{{ $navButton }}" 
                                aria-label="Hari berikutnya">
                            <x-icon name="chevron-right" />
                        </button>
                    </div>
                </div>
            @else
                {{-- Bulan --}}
                <div class="sm:col-span-2 md:col-span-1">
                    <x-input-label for="filter-bulan" value="Bulan" />
                    <x-text-input id="filter-bulan" 
                                  type="month" 
                                  name="bulan" 
                                  :value="$filters['month']" 
                                  :max="substr($today, 0, 7)"
                                  class="mt-1.5 block w-full" 
                                  required />
                </div>
            @endif

            {{-- Area --}}
            <div>
                <x-input-label for="filter-area" value="Area" />
                <x-select-input id="filter-area" name="area" class="mt-1.5 block w-full">
                    <option value="">Semua area</option>
                    @foreach ($areas as $area)
                        <option value="{{ $area->id }}" @selected($filters['area'] === $area->id)>{{ $area->name }}</option>
                    @endforeach
                </x-select-input>
            </div>

            {{-- Role --}}
            <div>
                <x-input-label for="filter-role" value="Role" />
                <x-select-input id="filter-role" name="role" class="mt-1.5 block w-full">
                    <option value="">Semua role</option>
                    @foreach ($roles as $value => $label)
                        <option value="{{ $value }}" @selected($filters['role'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </div>
        </x-filter-bar>

        {{-- 4. Tabel/list absensi --}}
        <section aria-labelledby="absensi-title" class="{{ $card }}">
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
            @elseif ($data['rows']->isEmpty())
                <p class="px-4 py-12 text-center text-sm {{ $muted }}">Tidak ada pengguna yang cocok dengan pencarian.</p>
            @elseif ($isDaily)
                {{-- ================= HARIAN: desktop ================= --}}
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm" data-testid="daily-table">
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
                                        <p class="truncate font-semibold text-slate-900 dark:text-slate-100" title="{{ $u->name }}">{{ $u->name }}</p>
                                        <p class="truncate text-xs {{ $muted }}" title="{{ '@'.$u->username }} · {{ $roleLabel($u) }}">{{ '@'.$u->username }} · {{ $roleLabel($u) }}</p>
                                    </td>
                                    <td class="px-3 py-3 text-slate-700 dark:text-slate-300"><span class="truncate" title="{{ $row['area'] ?? '-' }}">{{ $row['area'] ?? '-' }}</span></td>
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

                {{-- ================= HARIAN: mobile ================= --}}
                <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                    @foreach ($daily['rows'] as $row)
                        @php $u = $row['user']; @endphp
                        <li class="px-5 py-4">
                            {{-- Nama dan Status --}}
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="break-words font-semibold text-slate-900 dark:text-slate-100">{{ $u->name }}</p>
                                    <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{{ $roleLabel($u) }} · {{ $row['area'] ?? 'Tanpa area' }}</p>
                                </div>
                                <span class="shrink-0 text-sm font-bold {{ $row['status']->textClass() }}">{{ $row['status']->label() }}</span>
                            </div>
                            
                            {{-- Jam Masuk --}}
                            <div class="mt-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Masuk</p>
                                <p class="mt-1 text-sm tabular-nums text-slate-900 dark:text-slate-100">
                                    {{ $row['in'] ?? '-' }}
                                    @if ($row['attendance']?->check_in_status === 'tepat_waktu')
                                        <span class="ml-1 text-xs font-medium text-emerald-700 dark:text-emerald-400">(Tepat Waktu)</span>
                                    @elseif ($row['attendance']?->check_in_status === 'terlambat')
                                        <span class="ml-1 text-xs font-medium text-red-700 dark:text-red-400">(Terlambat {{ \App\Models\Attendance::lateLabel($row['attendance']->late_minutes) }})</span>
                                    @endif
                                </p>
                            </div>
                            
                            {{-- Jam Pulang --}}
                            <div class="mt-2">
                                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Pulang</p>
                                <p class="mt-1 text-sm tabular-nums text-slate-900 dark:text-slate-100">
                                    {{ $row['out'] ?? '-' }}
                                    @if ($row['duration'])
                                        <span class="ml-2 text-xs {{ $muted }}">Durasi {{ $row['duration'] }}</span>
                                    @endif
                                </p>
                            </div>
                            
                            {{-- Link Lokasi & Foto --}}
                            @if ($row['in_map'] || $row['out_map'] || $row['photos'])
                                <div class="mt-3 flex flex-wrap gap-3 border-t border-slate-100 pt-3 text-xs dark:border-slate-800">
                                    @if ($row['in_map'])
                                        <a href="{{ $row['in_map'] }}" target="_blank" rel="noopener" class="{{ $link }} inline-flex min-h-[44px] items-center">
                                            <svg class="mr-1 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            Lokasi masuk
                                        </a>
                                    @endif
                                    @if ($row['out_map'])
                                        <a href="{{ $row['out_map'] }}" target="_blank" rel="noopener" class="{{ $link }} inline-flex min-h-[44px] items-center">
                                            <svg class="mr-1 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            Lokasi pulang
                                        </a>
                                    @endif
                                    @if ($row['photos'])
                                        @include('master.attendances._photo-button', ['row' => $row, 'date' => $daily['dateLabel'], 'link' => $link.' inline-flex min-h-[44px] items-center', 'muted' => $muted, 'label' => 'Lihat foto'])
                                    @endif
                                </div>
                            @endif
                            
                            {{-- Keterangan --}}
                            @if (filled($row['note']))
                                <div class="mt-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Keterangan</p>
                                    <p class="mt-1 text-sm {{ $muted }}">{{ $row['note'] }}</p>
                                </div>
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

                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-sm" data-testid="monthly-table">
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
                                        <button type="button" class="{{ $link }} truncate text-left font-semibold" x-on:click="{{ $openDetail($row) }}" title="{{ $row['user']->name }}">{{ $row['user']->name }}</button>
                                        <p class="truncate text-xs {{ $muted }}" title="{{ $roleLabel($row['user']) }}">{{ $roleLabel($row['user']) }}</p>
                                    </th>
                                    <td class="px-3 py-3 text-slate-700 dark:text-slate-300"><span class="truncate" title="{{ $row['area'] ?? '-' }}">{{ $row['area'] ?? '-' }}</span></td>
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

                <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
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

            {{-- Pagination --}}
            @unless ($showEmpty || $data['rows']->isEmpty())
                <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                    {{ $data['rows']->links('vendor.pagination.app', ['itemLabel' => 'pengguna']) }}
                </div>
            @endunless
        </section>
    </x-page-overlap>

    @include('master.attendances._dialog')
    </div>
</x-master-layout>
