{{--
    Riwayat Tugas (ASM, READ-ONLY): task & kunjungan ASM + sales miliknya dalam satu periode,
    dikelompokkan per tanggal. Data dari TaskHistoryService (gabungan task & kunjungan di luar jadwal).
    Variabel: $filters, $periods, $salesOptions, $areaOptions, $hasAreas, $asmId,
    $paginator (item halaman ini), $groups (per tanggal), $stats, $total.
--}}
@php
    use App\Enums\DailyTaskStatus;
    use App\Enums\VisitResult;
    use App\Services\TaskHistoryService;
    use App\Models\Visit;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $filterLabel = 'block text-xs font-medium text-blue-100 dark:text-slate-400';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $th = 'px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';

    $isCustom = $filters['period'] === 'custom';
    $hasFilters = TaskHistoryService::hasListFilters($filters);
    // Parameter periode dibawa form daftar; filter daftar dibawa form periode.
    $periodParams = array_filter([
        'periode' => $filters['period'] === TaskHistoryService::DEFAULT_PERIOD ? '' : $filters['period'],
        'dari' => $isCustom ? $filters['dari'] : '',
        'sampai' => $isCustom ? $filters['sampai'] : '',
    ], fn ($v) => $v !== '');
    $listParams = array_filter(array_intersect_key($filters, array_flip(['pelaku', 'area', 'jenis', 'status', 'hasil', 'q'])), fn ($v) => $v !== '');

    $avg = $stats['avg_duration'];
@endphp

<x-asm-layout title="Riwayat Tugas" :flash="false">
    <x-page-header label="KUNJUNGAN" title="Riwayat Tugas" subtitle="Riwayat task dan kunjungan Anda serta tim sales.">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400" data-testid="period-label">Periode: {{ $filters['label'] }}</p>

        <x-slot:actions>
            {{-- Export Button --}}
            @if ($total > 0)
                <form method="GET" action="{{ route('asm.task-history.export') }}" class="inline-block">
                    @foreach (array_merge($periodParams, $listParams) as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <button type="submit" class="inline-flex h-11 items-center gap-2 rounded-lg border border-blue-200 bg-white px-4 text-sm font-semibold text-blue-900 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-blue-700 dark:border-blue-800 dark:bg-blue-900 dark:text-blue-100 dark:hover:bg-blue-800">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Export Excel</span>
                    </button>
                </form>
            @endif
            

            {{-- Filter periode (otomatis). --}}
            <form method="GET" action="{{ route('asm.task-history.index') }}" role="search" aria-label="Filter periode"
                  x-data="{
                      period: @js($filters['period']),
                      submit() { this.$nextTick(() => this.$root.requestSubmit()); },
                      changePeriod() {
                          if (this.period !== 'custom') { this.submit(); return; }
                          this.$nextTick(() => this.$refs.dari?.focus());
                      },
                      changeDate() { if (this.$refs.dari.value && this.$refs.sampai.value) this.submit(); },
                  }"
                  class="grid w-full grid-cols-1 gap-3 sm:w-auto">
                @foreach ($listParams as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="min-w-0 sm:w-56">
                    <label for="filter-periode" class="{{ $filterLabel }}">Periode</label>
                    <x-select-input id="filter-periode" name="periode" class="mt-1 block w-full" x-model="period" x-on:change="changePeriod()">
                        @foreach ($periods as $value => $label)
                            <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div x-show="period === 'custom'" @unless ($isCustom) x-cloak @endunless class="grid grid-cols-2 gap-3 sm:w-56">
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
                <noscript><button type="submit" class="h-11 rounded-lg bg-white px-5 text-sm font-semibold text-blue-900">Terapkan</button></noscript>
            </form>
        </x-slot:actions>
    </x-page-header>

    {{-- Statistik (seluruh hasil filter), menimpa header band --}}
    <x-page-overlap class="space-y-4">
        @unless ($hasAreas)
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                Anda belum ditugaskan ke area mana pun. Hubungi Master.
            </p>
        @endunless

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            {{-- Card 1: Total Task - klik untuk reset jenis filter --}}
            <a href="{{ route('asm.task-history.index', array_merge($periodParams, $listParams, ['jenis' => ''])) }}" 
               class="{{ $card }} block p-5 transition-colors hover:border-blue-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:hover:border-blue-700 dark:focus-visible:ring-blue-500"
               aria-label="Lihat semua task dan kunjungan">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total task</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['tasks']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $stats['percent'] }}% selesai · <span class="font-semibold text-blue-600 dark:text-blue-400">Klik untuk lihat semua</span></p>
            </a>
            
            {{-- Card 2: Terlewat - klik untuk filter status=terlewat --}}
            <a href="{{ route('asm.task-history.index', array_merge($periodParams, $listParams, ['status' => 'terlewat'])) }}"
               class="{{ $card }} block p-5 transition-colors hover:border-red-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700 dark:hover:border-red-700 dark:focus-visible:ring-red-500"
               aria-label="Lihat task yang terlewat">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Terlewat</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $num($stats['missed']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Task tidak dikunjungi · <span class="font-semibold text-red-600 dark:text-red-400">Klik untuk filter</span></p>
            </a>
            
            {{-- Card 3: Kunjungan di luar jadwal - klik untuk filter jenis=luar_jadwal --}}
            <a href="{{ route('asm.task-history.index', array_merge($periodParams, $listParams, ['jenis' => 'luar_jadwal'])) }}"
               class="{{ $card }} block p-5 transition-colors hover:border-blue-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:hover:border-blue-700 dark:focus-visible:ring-blue-500"
               aria-label="Lihat kunjungan di luar jadwal">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Kunjungan di luar jadwal</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['unplanned']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tanpa task · <span class="font-semibold text-blue-600 dark:text-blue-400">Klik untuk filter</span></p>
            </a>
            
            {{-- Card 4: Avg Duration - no filter (info only) --}}
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Rata-rata durasi kunjungan</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $avg !== null ? Visit::formatMinutes($avg) : '-' }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dari {{ $num($stats['visits_with_duration']) }} kunjungan selesai</p>
            </div>
        </div>

        {{-- Chart: Task Completion per Date --}}
        @if (!empty($chartData['dates']) && count($chartData['dates']) > 0)
            <section aria-label="Grafik penyelesaian task per tanggal" class="{{ $card }} p-5">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Penyelesaian Task per Tanggal</h3>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Jumlah task vs task selesai dalam periode terpilih</p>
                
                <div class="mt-5 overflow-x-auto">
                    <div class="flex min-w-max items-end justify-start gap-2 pb-1" style="height: 160px;">
                        @php
                            $maxValue = max(array_merge($chartData['tasks'], $chartData['done']));
                            $maxHeight = 140; // px
                        @endphp
                        @foreach ($chartData['dates'] as $index => $dateLabel)
                            @php
                                $taskCount = $chartData['tasks'][$index] ?? 0;
                                $doneCount = $chartData['done'][$index] ?? 0;
                                $taskHeight = $maxValue > 0 ? ($taskCount / $maxValue) * $maxHeight : 0;
                                $doneHeight = $maxValue > 0 ? ($doneCount / $maxValue) * $maxHeight : 0;
                            @endphp
                            <div class="group flex flex-col items-center gap-1" style="min-width: 48px;">
                                {{-- Bars container --}}
                                <div class="relative flex w-full items-end justify-center gap-1" style="height: {{ $maxHeight }}px;">
                                    {{-- Task bar (background, lighter) --}}
                                    <div class="w-5 rounded-t bg-slate-300 transition-all dark:bg-slate-700" 
                                         style="height: {{ $taskHeight }}px;"
                                         title="{{ $num($taskCount) }} task"></div>
                                    {{-- Done bar (foreground, darker) --}}
                                    <div class="w-5 rounded-t bg-blue-600 transition-all dark:bg-blue-500" 
                                         style="height: {{ $doneHeight }}px;"
                                         title="{{ $num($doneCount) }} selesai"></div>
                                </div>
                                
                                {{-- Date label --}}
                                <p class="text-xs text-slate-600 dark:text-slate-400">{{ $dateLabel }}</p>
                                
                                {{-- Tooltip on hover --}}
                                <div class="pointer-events-none absolute -mt-20 hidden rounded bg-slate-900 px-2 py-1 text-xs text-white shadow-lg group-hover:block dark:bg-slate-100 dark:text-slate-900">
                                    <p class="whitespace-nowrap font-semibold">{{ $dateLabel }}</p>
                                    <p class="whitespace-nowrap">Task: {{ $num($taskCount) }}</p>
                                    <p class="whitespace-nowrap">Selesai: {{ $num($doneCount) }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                
                {{-- Legend --}}
                <div class="mt-4 flex flex-wrap items-center gap-4 text-xs">
                    <div class="flex items-center gap-1.5">
                        <div class="h-3 w-3 rounded bg-slate-300 dark:bg-slate-700"></div>
                        <span class="text-slate-600 dark:text-slate-400">Total Task</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <div class="h-3 w-3 rounded bg-blue-600 dark:bg-blue-500"></div>
                        <span class="text-slate-600 dark:text-slate-400">Task Selesai</span>
                    </div>
                </div>
            </section>
        @endif
    </x-page-overlap>

    {{-- Kartu utama --}}
    <section aria-label="Daftar riwayat" class="{{ $card }} mt-6 p-4 sm:p-6">
        <x-filter-bar :action="route('asm.task-history.index')" label="Filter riwayat"
                      grid="md:grid-cols-3 lg:grid-cols-6"
                      :hidden="$periodParams"
                      :active="$hasFilters"
                      :clear-url="route('asm.task-history.index', $periodParams)"
                      :summary="'Menampilkan '.$num($paginator->count()).' dari '.$num($total).' item'">
            <div class="min-w-0">
                <x-input-label for="filter-pelaku" value="Pelaku" />
                <x-select-input id="filter-pelaku" name="pelaku" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    <option value="{{ $asmId }}" @selected($filters['pelaku'] === (string) $asmId)>Saya</option>
                    @foreach ($salesOptions as $s)
                        <option value="{{ $s->id }}" @selected($filters['pelaku'] === (string) $s->id)>{{ $s->name }}{{ $s->trashed() ? ' (dihapus)' : '' }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-area" value="Area" />
                <x-select-input id="filter-area" name="area" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach ($areaOptions as $a)
                        <option value="{{ $a->id }}" @selected($filters['area'] === (string) $a->id)>{{ $a->name }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-jenis" value="Jenis" />
                <x-select-input id="filter-jenis" name="jenis" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach (TaskHistoryService::KINDS as $value => $label)
                        <option value="{{ $value }}" @selected($filters['jenis'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-status" value="Status" />
                <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach (DailyTaskStatus::cases() as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-hasil" value="Hasil kunjungan" />
                <x-select-input id="filter-hasil" name="hasil" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach (VisitResult::cases() as $r)
                        <option value="{{ $r->value }}" @selected($filters['hasil'] === $r->value)>{{ $r->label() }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <x-filter-search name="q" :value="$filters['q']" placeholder="Cari outlet..." />
        </x-filter-bar>

        @if ($groups->isEmpty())
            <div class="-mx-4 mt-4 border-t border-slate-200 px-4 py-12 text-center sm:-mx-6 dark:border-slate-800">
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ $hasFilters ? 'Tidak ada riwayat yang cocok dengan filter.' : 'Belum ada riwayat pada periode ini.' }}
                </p>
            </div>
        @else
            <div class="mt-6 space-y-6">
                @foreach ($groups as $group)
                    <section aria-labelledby="day-{{ $group['date'] }}" class="-mx-4 sm:-mx-6">
                        <div class="flex items-baseline justify-between gap-3 border-y border-slate-200 bg-slate-50 px-4 py-2 sm:px-6 dark:border-slate-800 dark:bg-slate-800/40">
                            <h2 id="day-{{ $group['date'] }}" class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $group['label'] }}</h2>
                            <span class="text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $num($group['done']) }}/{{ $num($group['tasks']) }} task selesai</span>
                        </div>

                        {{-- Desktop: tabel --}}
                        <div class="hidden overflow-x-auto md:block">
                            <table class="w-full min-w-[960px] text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 dark:border-slate-800">
                                        <th scope="col" class="{{ $th }} w-16 pl-6">Jam</th>
                                        <th scope="col" class="{{ $th }}">Pelaku</th>
                                        <th scope="col" class="{{ $th }}">Outlet</th>
                                        <th scope="col" class="{{ $th }}">Jenis</th>
                                        <th scope="col" class="{{ $th }}">Status</th>
                                        <th scope="col" class="{{ $th }}">Hasil</th>
                                        <th scope="col" class="{{ $th }}">Durasi</th>
                                        <th scope="col" class="{{ $th }}">Jarak</th>
                                        <th scope="col" class="{{ $th }} pr-6 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach ($group['items'] as $item)
                                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                            <td class="py-3 pl-6 pr-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $item['time'] ?? '-' }}</td>
                                            <td class="px-3 py-3">
                                                <p class="font-medium text-slate-900 dark:text-slate-100">{{ $item['actor'] ?? '-' }}</p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $item['actor_role'] }}{{ $item['area'] ? ' · '.$item['area'] : '' }}</p>
                                            </td>
                                            <td class="min-w-[12rem] px-3 py-3">
                                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $item['outlet_code'] }}</p>
                                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $item['outlet_name'] ?? '-' }}</p>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-3 text-slate-700 dark:text-slate-300">{{ $item['kind_label'] }}</td>
                                            <td class="whitespace-nowrap px-3 py-3 font-bold {{ $item['status_class'] }}">{{ $item['status_label'] }}</td>
                                            <td class="whitespace-nowrap px-3 py-3 font-bold {{ $item['result_class'] }}">{{ $item['result_label'] ?? '-' }}</td>
                                            <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $item['duration'] ?? '-' }}</td>
                                            <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600 dark:text-slate-400">
                                                {{ $item['distance'] ?? '-' }}
                                                @if ($item['outside_radius'])
                                                    <span class="block text-xs font-medium text-amber-700 dark:text-amber-400">Di luar radius</span>
                                                @elseif ($item['no_location'])
                                                    <span class="block text-xs font-medium text-amber-700 dark:text-amber-400">Tanpa titik lokasi</span>
                                                @endif
                                            </td>
                                            <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                                @if ($item['visit_id'])
                                                    <a href="{{ route('asm.visits.show', $item['visit_id']) }}" class="{{ $link }}" aria-label="Lihat kunjungan {{ $item['outlet_name'] }}">Lihat</a>
                                                @else
                                                    <span class="text-slate-400 dark:text-slate-500">-</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Mobile: kartu per item --}}
                        <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                            @foreach ($group['items'] as $item)
                                <li class="px-4 py-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $item['outlet_code'] }}</p>
                                            <p class="break-words font-semibold text-slate-900 dark:text-slate-100">{{ $item['outlet_name'] ?? '-' }}</p>
                                        </div>
                                        <span class="shrink-0 text-sm font-bold {{ $item['status_class'] }}">{{ $item['status_label'] }}</span>
                                    </div>
                                    <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{{ $item['actor'] ?? '-' }} · {{ $item['time'] ?? '-' }} · {{ $item['kind_label'] }}</p>
                                    @if ($item['result_label'] || $item['duration'] || $item['outside_radius'])
                                        <p class="mt-0.5 flex flex-wrap gap-x-2 text-xs">
                                            @if ($item['result_label'])
                                                <span class="font-bold {{ $item['result_class'] }}">{{ $item['result_label'] }}</span>
                                            @endif
                                            @if ($item['duration'])
                                                <span class="tabular-nums text-slate-500 dark:text-slate-400">{{ $item['duration'] }}</span>
                                            @endif
                                            @if ($item['outside_radius'])
                                                <span class="font-medium text-amber-700 dark:text-amber-400">Di luar radius</span>
                                            @endif
                                        </p>
                                    @endif
                                    @if ($item['visit_id'])
                                        <a href="{{ route('asm.visits.show', $item['visit_id']) }}" class="{{ $link }} mt-1 inline-flex min-h-[44px] items-center text-sm" aria-label="Lihat kunjungan {{ $item['outlet_name'] }}">Lihat kunjungan</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            @if ($paginator->hasPages())
                <div class="-mx-4 mt-6 border-t border-slate-200 px-4 pt-4 sm:-mx-6 sm:px-6 dark:border-slate-800">
                    {{ $paginator->onEachSide(1)->links('pagination.master') }}
                </div>
            @endif
        @endif
    </section>
</x-asm-layout>
