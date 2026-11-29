{{--
    Daftar pengajuan cuti/sakit/izin milik ASM.
    Variabel: $items (paginator), $filters, $stats, $years
--}}
@php
    use App\Enums\LeaveStatus;
    use App\Enums\LeaveType;
    use App\Services\AttendanceStatusService;
    use Carbon\CarbonImmutable;
    use Carbon\CarbonPeriod;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $tz = 'Asia/Jakarta';
    $now = CarbonImmutable::now($tz);
    
    $dateLabel = fn ($dt) => $dt instanceof \DateTimeInterface 
        ? CarbonImmutable::instance($dt)->setTimezone($tz)->locale('id')->isoFormat('D MMM YYYY')
        : '-';
    
    $rangeLabel = fn ($start, $end) => $start->toDateString() === $end->toDateString()
        ? $dateLabel($start)
        : $dateLabel($start) . ' – ' . $dateLabel($end);
    
    // Hitung jumlah hari kerja
    $workDaysCount = function ($start, $end) {
        $dates = CarbonPeriod::create($start->toDateString(), $end->toDateString());
        $count = 0;
        foreach ($dates as $date) {
            if (AttendanceStatusService::isWorkDay($date->toDateString())) {
                $count++;
            }
        }
        return $count;
    };
    
    $num = fn (int $v) => number_format($v, 0, ',', '.');
@endphp

<x-asm-layout title="Pengajuan" :flash="false">
    <x-page-header label="PENGAJUAN" title="Pengajuan" subtitle="Ajukan cuti, sakit, izin, atau perubahan data outlet kepada Master." />

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        {{-- Kartu statistik --}}
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Menunggu</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['pending']) }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Disetujui</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $num($stats['approved']) }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Ditolak</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $num($stats['rejected']) }}</p>
            </div>
            @if ($filters['category'] !== 'outlet')
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Total Hari Cuti {{ $now->year }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($stats['total_days']) }}</p>
                </div>
            @endif
        </section>

        {{-- Tombol buat --}}
        <div class="flex justify-end" x-data="{ open: false }">
            <div class="relative">
                <button @click="open = !open" type="button" class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-700">
                    <x-icon name="plus" class="size-5" />
                    Buat Pengajuan
                    <x-icon name="chevron-down" class="size-4" />
                </button>
                <div x-show="open" @click.outside="open = false" x-cloak class="absolute right-0 z-10 mt-2 w-64 origin-top-right rounded-lg border border-slate-200 bg-white shadow-lg dark:border-slate-800 dark:bg-slate-900">
                    <a href="{{ route('asm.pengajuan.create') }}" class="flex items-center gap-3 border-b border-slate-200 px-4 py-3 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800">
                        <x-icon name="calendar-days" class="size-5 text-blue-600 dark:text-blue-400" />
                        <div>
                            <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Cuti/Sakit/Izin</p>
                            <p class="text-xs text-slate-600 dark:text-slate-400">Pengajuan cuti, sakit, atau izin</p>
                        </div>
                    </a>
                    <a href="{{ route('asm.pengajuan.outlet.create') }}" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800">
                        <x-icon name="building-storefront" class="size-5 text-purple-600 dark:text-purple-400" />
                        <div>
                            <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Perubahan Data Outlet</p>
                            <p class="text-xs text-slate-600 dark:text-slate-400">Ajukan perubahan informasi outlet</p>
                        </div>
                    </a>
                </div>
            </div>
        </div>

        {{-- Filter --}}
        <section class="{{ $card }} p-5">
            <form method="get" action="{{ route('asm.pengajuan.index') }}" class="space-y-4" x-data="{ autoSubmit(el) { el.form.submit(); } }">
                <div class="grid gap-4 sm:grid-cols-4">
                    <div>
                        <label for="category" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Kategori</label>
                        <select name="category" id="category" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            <option value="">Semua Kategori</option>
                            <option value="leave" @selected($filters['category'] === 'leave')>Cuti/Sakit/Izin</option>
                            <option value="outlet" @selected($filters['category'] === 'outlet')>Perubahan Outlet</option>
                        </select>
                    </div>
                    <div>
                        <label for="type" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Jenis</label>
                        <select name="type" id="type" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100" @disabled($filters['category'] === 'outlet')>
                            <option value="">Semua Jenis</option>
                            @foreach (LeaveType::cases() as $type)
                                <option value="{{ $type->value }}" @selected($filters['type'] === $type->value)>{{ $type->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Status</label>
                        <select name="status" id="status" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            <option value="">Semua Status</option>
                            @foreach (LeaveStatus::cases() as $status)
                                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="year" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Tahun</label>
                        <select name="year" id="year" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            <option value="">Semua Tahun</option>
                            @foreach ($years as $y)
                                <option value="{{ $y }}" @selected($filters['year'] == $y)>{{ $y }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>
        </section>

        {{-- Daftar --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Daftar Pengajuan</h2>
            </div>

            @if ($items->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Belum ada pengajuan.</p>
            @else
                {{-- Desktop: tabel --}}
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                            <tr>
                                <th class="px-5 py-3">Jenis</th>
                                <th class="px-5 py-3">Tanggal/Detail</th>
                                <th class="px-5 py-3">Info</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="w-12 px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($items as $item)
                                @php
                                    // Jika item adalah model, ubah ke array
                                    if ($item instanceof \App\Models\LeaveRequest) {
                                        $isLeave = true;
                                        $typeLabel = $item->type->label();
                                        $typeClass = $item->type->textClass();
                                        $dateLabel = $rangeLabel($item->start_date, $item->end_date);
                                        $detail = Str::limit($item->reason, 50);
                                        $extraInfo = $workDaysCount($item->start_date, $item->end_date) . ' hari kerja';
                                        $statusLabel = $item->status->label();
                                        $statusClass = $item->status->textClass();
                                        $routeUrl = route('asm.pengajuan.show', $item);
                                    } elseif ($item instanceof \App\Models\OutletChangeRequest) {
                                        $isLeave = false;
                                        $typeLabel = 'Perubahan Outlet';
                                        $typeClass = 'text-purple-700 dark:text-purple-400';
                                        $dateLabel = $item->created_at->setTimezone($tz)->locale('id')->isoFormat('D MMM YYYY HH:mm');
                                        $detail = $item->outlet?->name ?? '-';
                                        $extraInfo = count($item->changeSet()) . ' perubahan';
                                        $statusLabel = $item->status->label();
                                        $statusClass = $item->status->textClass();
                                        $routeUrl = route('asm.pengajuan.outlet.show', $item);
                                    } else {
                                        // Array dari gabungan manual
                                        $isLeave = $item['type'] === 'leave';
                                        $typeLabel = $item['type_label'];
                                        $typeClass = $item['type_class'];
                                        $dateLabel = $item['date_label'];
                                        $detail = $item['detail'];
                                        $extraInfo = '';
                                        $statusLabel = $item['status_label'];
                                        $statusClass = $item['status_class'];
                                        $routeUrl = $item['route'];
                                    }
                                @endphp
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="px-5 py-3 font-semibold {{ $typeClass }}">{{ $typeLabel }}</td>
                                    <td class="px-5 py-3 text-slate-700 dark:text-slate-300">{{ $dateLabel }}</td>
                                    <td class="px-5 py-3">
                                        <p class="text-slate-700 dark:text-slate-300">{{ $detail }}</p>
                                        @if ($extraInfo)
                                            <p class="text-xs text-slate-600 dark:text-slate-400">{{ $extraInfo }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 font-semibold {{ $statusClass }}">{{ $statusLabel }}</td>
                                    <td class="px-5 py-3">
                                        <a href="{{ $routeUrl }}" class="text-blue-700 hover:text-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-blue-400 dark:hover:text-blue-300">
                                            <x-icon name="chevron-right" />
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: kartu --}}
                <ul class="divide-y divide-slate-100 dark:divide-slate-800 lg:hidden">
                    @foreach ($items as $item)
                        @php
                            if ($item instanceof \App\Models\LeaveRequest) {
                                $typeLabel = $item->type->label();
                                $typeClass = $item->type->textClass();
                                $dateLabel = $rangeLabel($item->start_date, $item->end_date);
                                $detail = $workDaysCount($item->start_date, $item->end_date) . ' hari · ' . Str::limit($item->reason, 60);
                                $statusLabel = $item->status->label();
                                $statusClass = $item->status->textClass();
                                $routeUrl = route('asm.pengajuan.show', $item);
                            } elseif ($item instanceof \App\Models\OutletChangeRequest) {
                                $typeLabel = 'Perubahan Outlet';
                                $typeClass = 'text-purple-700 dark:text-purple-400';
                                $dateLabel = $item->created_at->setTimezone($tz)->locale('id')->isoFormat('D MMM YYYY HH:mm');
                                $detail = ($item->outlet?->name ?? '-') . ' · ' . count($item->changeSet()) . ' perubahan';
                                $statusLabel = $item->status->label();
                                $statusClass = $item->status->textClass();
                                $routeUrl = route('asm.pengajuan.outlet.show', $item);
                            } else {
                                $typeLabel = $item['type_label'];
                                $typeClass = $item['type_class'];
                                $dateLabel = $item['date_label'];
                                $detail = $item['detail'];
                                $statusLabel = $item['status_label'];
                                $statusClass = $item['status_class'];
                                $routeUrl = $item['route'];
                            }
                        @endphp
                        <li class="px-5 py-4">
                            <a href="{{ $routeUrl }}" class="block space-y-1">
                                <div class="flex items-start justify-between gap-3">
                                    <span class="text-sm font-semibold {{ $typeClass }}">{{ $typeLabel }}</span>
                                    <span class="shrink-0 text-sm font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                                </div>
                                <p class="text-sm text-slate-700 dark:text-slate-300">{{ $dateLabel }}</p>
                                <p class="text-sm text-slate-600 dark:text-slate-400">{{ $detail }}</p>
                            </a>
                        </li>
                    @endforeach
                </ul>

                {{-- Paginasi --}}
                @if ($items->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $items->links() }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-asm-layout>
