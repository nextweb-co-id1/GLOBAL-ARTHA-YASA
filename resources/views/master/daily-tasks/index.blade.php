@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $tasks Dikirim controller (->paginate()->withQueryString()). */
    use App\Models\DailyTask;
    use App\Models\Visit;
    use App\Services\DailyTaskSummaryService;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionLink = 'inline-flex min-h-[44px] items-center '.$link.' text-sm md:min-h-0';
    $navButton = 'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $today = DailyTask::today();
    // Tanggal/rentang selain hari ini juga dihitung filter aktif (Atur ulang kembali ke hari ini).
    $dateActive = $filters['date'] !== $today || $filters['sampai'] !== '';
    $activeCount = collect($filters)->except(['date', 'sampai'])->filter(fn ($v) => $v !== '')->count() + ($dateActive ? 1 : 0);
    $hasFilters = $activeCount > 0;

    // Link panah/hari ini: filter lain ikut dibawa, kolom kosong & tanggal hari ini tidak ditulis.
    $navUrl = fn (array $range) => route('master.daily-tasks.index', array_filter(
        array_merge(collect($filters)->except(['date', 'sampai'])->all(), $range),
        fn ($v, $k) => $v !== '' && ! ($k === 'date' && $v === $today && ($range['sampai'] ?? '') === ''),
        ARRAY_FILTER_USE_BOTH,
    ));

    $checkIn = fn (DailyTask $t) => Visit::clock($t->visit?->check_in_at ?? $t->checked_in_at);
    $dateShort = fn (DailyTask $t) => $t->task_date->locale('id')->isoFormat('ddd, D MMM YYYY');
    $asmName = fn (DailyTask $t) => $t->asm?->name ?? $t->creator?->name;
    $deleted = fn ($model) => $model && method_exists($model, 'trashed') && $model->trashed();
@endphp

<x-master-layout title="Daily Task per Area" :flash="false">
    {{-- 1. Header band --}}
    <x-page-header label="PENUGASAN" title="Daily Task per Area" subtitle="Pantau task kunjungan yang dibuat ASM setiap hari." />

    {{-- 2. Kartu ringkasan (mengikuti filter), menimpa header band --}}
    <x-page-overlap>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total Task</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['total']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    {{ $num($stats['sales']) }} Sales bertugas{{ $stats['cancelled'] > 0 ? ' · '.$num($stats['cancelled']).' dibatalkan' : '' }}
                </p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Selesai</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $num($stats['done']) }}</p>
                <div class="mt-2 flex items-center gap-2">
                    <span class="h-1.5 min-w-0 flex-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"
                          role="progressbar" aria-label="Persentase penyelesaian" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $stats['percent'] }}">
                        <span class="block h-full rounded-full bg-emerald-600" style="width: {{ $stats['percent'] }}%"></span>
                    </span>
                    <span class="text-xs font-semibold tabular-nums text-slate-700 dark:text-slate-300">{{ $stats['percent'] }}%</span>
                </div>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Belum Dikerjakan</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['pending']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Hari ini atau sedang berjalan</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Terlewat</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $num($stats['missed']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tanggal lewat, tidak dikunjungi</p>
            </div>
        </div>
    </x-page-overlap>

    {{-- 3. Kartu utama: filter, daftar, paginasi --}}
    <section aria-label="Daftar task" class="{{ $card }} mt-6 p-4 sm:p-6">
        <x-filter-bar :action="route('master.daily-tasks.index')" label="Filter task"
                      :active="$hasFilters" clear-label="Atur ulang" mobile-toggle :active-count="$activeCount"
                      :summary="$num($tasks->total()).' task ditemukan · '.$dateNav['label']"
                      grid="md:grid-cols-2 lg:grid-cols-4">
            <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" placeholder="Nama outlet atau nama Sales" />

            {{-- Tanggal: ‹ [tanggal] › (pola /master/attendances); "Sampai" opsional untuk rentang --}}
            <div class="min-w-0">
                <div class="flex items-baseline justify-between gap-3">
                    <x-input-label for="filter-date" :value="$dateNav['isRange'] ? 'Dari tanggal' : 'Tanggal'" />
                    @unless ($dateNav['isToday'])
                        <a href="{{ $navUrl(['date' => $today, 'sampai' => '']) }}" class="{{ $link }} text-sm">Hari ini</a>
                    @endunless
                </div>
                <div class="mt-1.5 flex items-center gap-2">
                    <a href="{{ $navUrl($dateNav['prev']) }}" class="{{ $navButton }}"
                       aria-label="{{ $dateNav['isRange'] ? 'Rentang sebelumnya' : 'Hari sebelumnya' }}" title="{{ $dateNav['isRange'] ? 'Rentang sebelumnya' : 'Hari sebelumnya' }}">
                        <x-icon name="chevron-left" />
                    </a>
                    <x-text-input id="filter-date" type="date" name="date" :value="$filters['date']" class="block h-11 min-w-0 flex-1" required
                                  aria-describedby="filter-date-label" />
                    <a href="{{ $navUrl($dateNav['next']) }}" class="{{ $navButton }}"
                       aria-label="{{ $dateNav['isRange'] ? 'Rentang berikutnya' : 'Hari berikutnya' }}" title="{{ $dateNav['isRange'] ? 'Rentang berikutnya' : 'Hari berikutnya' }}">
                        <x-icon name="chevron-right" />
                    </a>
                </div>
                <p id="filter-date-label" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ $dateNav['label'] }}</p>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-sampai" value="Sampai tanggal (opsional)" />
                <x-text-input id="filter-sampai" type="date" name="sampai" :value="$filters['sampai']" :min="$filters['date']" class="mt-1.5 block h-11 w-full" />
            </div>

            <div class="min-w-0">
                <x-input-label for="filter-area" value="Area" />
                <x-searchable-select id="filter-area" name="area" :options="$options['areas']" :selected="$filters['area']"
                                     placeholder="Semua area" empty-text="Tidak ada area" class="mt-1.5" />
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-asm" value="ASM pembuat" />
                <x-searchable-select id="filter-asm" name="asm" :options="$options['asms']" :selected="$filters['asm']"
                                     placeholder="Semua ASM" empty-text="Tidak ada ASM" class="mt-1.5" />
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-sales" value="Sales" />
                <x-searchable-select id="filter-sales" name="sales" :options="$options['sales']" :selected="$filters['sales']"
                                     placeholder="Semua Sales" empty-text="Tidak ada Sales" class="mt-1.5" />
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-status" value="Status" />
                <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach (DailyTaskSummaryService::STATUS_FILTERS as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </div>
        </x-filter-bar>

        @if ($tasks->isEmpty())
            {{-- Empty state (pola /master/outlets & /master/asm-rotations) --}}
            <div class="px-4 py-12 text-center">
                @if ($totalTasks === 0)
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada task kunjungan.</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Task dibuat oleh ASM lewat menu Mapping Task.</p>
                @elseif (! $hasFilters)
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada task pada {{ $dateNav['label'] }}.</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Task dibuat oleh ASM lewat menu Mapping Task.</p>
                @else
                    <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada task yang cocok dengan filter.</p>
                    <a href="{{ route('master.daily-tasks.index') }}" class="{{ $link }} mt-2 inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Atur ulang</a>
                @endif
            </div>
        @else
            {{-- Desktop & tablet (md ke atas): tabel. Scroll horizontal hanya di dalam kotak ini. --}}
            <div class="-mx-4 mt-2 hidden overflow-x-auto sm:-mx-6 md:block">
                <table class="w-full min-w-[1040px] text-left text-sm">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                            <th scope="col" class="py-3 pl-6 pr-3">Tanggal</th>
                            <th scope="col" class="px-3 py-3">Outlet</th>
                            <th scope="col" class="px-3 py-3">Sales</th>
                            <th scope="col" class="px-3 py-3">ASM pembuat</th>
                            <th scope="col" class="px-3 py-3">Status</th>
                            <th scope="col" class="px-3 py-3">Check-in</th>
                            <th scope="col" class="w-full px-3 py-3">Keterangan</th>
                            <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($tasks as $task)
                            <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="whitespace-nowrap py-3 pl-6 pr-3 text-slate-700 dark:text-slate-300">
                                    {{ $dateShort($task) }}
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Urutan {{ $task->sequence ?? '-' }}</p>
                                </td>
                                <td class="min-w-[12rem] px-3 py-3">
                                    <p class="font-semibold text-slate-900 dark:text-slate-100">
                                        {{ $task->outlet?->name ?? '-' }}@if ($deleted($task->outlet))<span class="font-normal text-slate-500 dark:text-slate-400"> (dihapus)</span>@endif
                                    </p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $task->outlet?->code }}{{ $task->outlet?->code ? ' · ' : '' }}{{ $task->area?->name ?? '-' }}</p>
                                </td>
                                <td class="min-w-[9rem] px-3 py-3">
                                    <p class="text-slate-900 dark:text-slate-100">{{ $task->sales?->name ?? '-' }}</p>
                                    @if ($task->sales)
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ '@'.$task->sales->username }}{{ $deleted($task->sales) ? ' · dihapus' : ($task->sales->is_active ? '' : ' · nonaktif') }}</p>
                                    @endif
                                </td>
                                <td class="min-w-[8rem] px-3 py-3 text-slate-700 dark:text-slate-300">
                                    {{ $asmName($task) ?? '-' }}@if ($deleted($task->asm))<span class="text-xs text-slate-500 dark:text-slate-400"> (dihapus)</span>@endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $task->progress_class }}">{{ $task->progress_label }}</td>
                                <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $checkIn($task) ?? '-' }}</td>
                                <td class="w-full min-w-[12rem] max-w-0 px-3 py-3 text-slate-600 dark:text-slate-400">
                                    @include('master.daily-tasks._note', ['task' => $task])
                                </td>
                                <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                    <a href="{{ route('master.daily-tasks.show', $task) }}" class="{{ $actionLink }}"
                                       aria-label="Lihat task {{ $task->outlet?->name }} {{ $dateShort($task) }}">Lihat</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile (di bawah md): kartu per task --}}
            <ul class="mt-4 space-y-3 md:hidden">
                @foreach ($tasks as $task)
                    <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="break-words font-bold text-slate-900 dark:text-slate-100">
                                    {{ $task->outlet?->name ?? '-' }}@if ($deleted($task->outlet))<span class="font-normal text-slate-500 dark:text-slate-400"> (dihapus)</span>@endif
                                </p>
                                <p class="mt-0.5 break-words text-sm text-slate-500 dark:text-slate-400">{{ $task->area?->name ?? '-' }}</p>
                            </div>
                            <span class="shrink-0 text-sm font-bold {{ $task->progress_class }}">{{ $task->progress_label }}</span>
                        </div>

                        <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 text-slate-500 dark:text-slate-400">Tanggal</dt>
                                <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">{{ $dateShort($task) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 text-slate-500 dark:text-slate-400">Sales</dt>
                                <dd class="min-w-0 break-words text-right text-slate-900 dark:text-slate-100">{{ $task->sales?->name ?? '-' }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 text-slate-500 dark:text-slate-400">ASM pembuat</dt>
                                <dd class="min-w-0 break-words text-right text-slate-900 dark:text-slate-100">{{ $asmName($task) ?? '-' }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 text-slate-500 dark:text-slate-400">Check-in</dt>
                                <dd class="min-w-0 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $checkIn($task) ?? '-' }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 px-3 py-2">
                                <dt class="shrink-0 text-slate-500 dark:text-slate-400">Keterangan</dt>
                                <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">@include('master.daily-tasks._note', ['task' => $task])</dd>
                            </div>
                        </dl>

                        <div class="mt-2 flex justify-end">
                            <a href="{{ route('master.daily-tasks.show', $task) }}" class="{{ $actionLink }}"
                               aria-label="Lihat task {{ $task->outlet?->name }} {{ $dateShort($task) }}">Lihat</a>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{-- Paginasi global (sama dengan /master/outlets) --}}
            {{ $tasks->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'task']) }}
        @endif
    </section>

    {{-- 4. Rekap per Sales (filter sama dengan daftar) --}}
    @if ($perSales->isNotEmpty())
        <section aria-labelledby="per-sales-title" class="{{ $card }} mt-6 p-4 sm:p-6">
            <h2 id="per-sales-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Rekap per Sales</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $num($perSales->count()) }} Sales · mengikuti filter di atas</p>

            <div class="-mx-4 mt-3 hidden overflow-x-auto sm:-mx-6 md:block">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead>
                        <tr class="whitespace-nowrap border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                            <th scope="col" class="py-3 pl-6 pr-3">Sales</th>
                            <th scope="col" class="px-3 py-3 text-right">Total</th>
                            <th scope="col" class="px-3 py-3 text-right">Selesai</th>
                            <th scope="col" class="px-3 py-3 text-right">Terlewat</th>
                            <th scope="col" class="py-3 pl-3 pr-6">Penyelesaian</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($perSales as $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="py-3 pl-6 pr-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">{{ $row['sales']?->name ?? 'Sales tidak dikenal' }}</p>
                                    @if ($row['sales'])
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ '@'.$row['sales']->username }}{{ $deleted($row['sales']) ? ' · dihapus' : ($row['sales']->is_active ? '' : ' · nonaktif') }}</p>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row['total']) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums font-semibold text-emerald-700 dark:text-emerald-400">{{ $num($row['done']) }}</td>
                                <td class="px-3 py-3 text-right tabular-nums font-semibold text-red-700 dark:text-red-400">{{ $num($row['missed']) }}</td>
                                <td class="py-3 pl-3 pr-6">
                                    <div class="flex items-center gap-3">
                                        <span class="h-2 w-32 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800" role="progressbar"
                                              aria-label="Penyelesaian {{ $row['sales']?->name }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['percent'] }}">
                                            <span class="block h-full rounded-full bg-emerald-600" style="width: {{ $row['percent'] }}%"></span>
                                        </span>
                                        <span class="w-10 text-right text-sm font-semibold tabular-nums text-slate-700 dark:text-slate-300">{{ $row['percent'] }}%</span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="mt-3 space-y-2 md:hidden">
                @foreach ($perSales as $row)
                    <li class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 dark:border-slate-800 dark:bg-slate-800/40">
                        <div class="flex items-baseline justify-between gap-3">
                            <p class="min-w-0 break-words font-medium text-slate-900 dark:text-slate-100">{{ $row['sales']?->name ?? 'Sales tidak dikenal' }}</p>
                            <span class="shrink-0 text-sm font-semibold tabular-nums text-slate-700 dark:text-slate-300">{{ $row['percent'] }}%</span>
                        </div>
                        <p class="mt-0.5 text-xs tabular-nums text-slate-500 dark:text-slate-400">
                            {{ $num($row['total']) }} task · <span class="text-emerald-700 dark:text-emerald-400">{{ $num($row['done']) }} selesai</span> · <span class="text-red-700 dark:text-red-400">{{ $num($row['missed']) }} terlewat</span>
                        </p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-master-layout>
