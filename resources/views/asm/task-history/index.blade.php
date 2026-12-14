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
            <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row sm:items-end">
                {{-- Export Button --}}
                @if ($total > 0)
                    <form method="GET" action="{{ route('asm.task-history.export') }}">
                        @foreach (array_merge($periodParams, $listParams) as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <button type="submit" class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border border-white/20 bg-white/10 px-4 text-sm font-semibold text-white backdrop-blur-sm transition-colors hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-blue-700 sm:w-auto dark:border-slate-700 dark:bg-slate-800/80 dark:hover:bg-slate-800">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>Export Excel</span>
                        </button>
                    </form>
                @endif
                
                {{-- Filter periode (otomatis). --}}
                <div x-data="{
                      period: @js($filters['period']),
                      open: false,
                      submit() {
                          const form = this.$refs.form;
                          this.$nextTick(() => form.requestSubmit());
                      },
                      selectPeriod(value) {
                          this.period = value;
                          this.open = false;
                          if (value !== 'custom') {
                              this.submit();
                          } else {
                              this.$nextTick(() => this.$refs.dari?.focus());
                          }
                      },
                      changeDate() {
                          if (this.$refs.dari.value && this.$refs.sampai.value) this.submit();
                      },
                  }"
                  @click.away="open = false"
                  class="relative w-full sm:w-auto">
                    <form x-ref="form" method="GET" action="{{ route('asm.task-history.index') }}" role="search" aria-label="Filter periode" class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                        @foreach ($listParams as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <input type="hidden" name="periode" x-model="period">
                        
                        <div class="min-w-0 sm:w-56">
                            <label class="{{ $filterLabel }}">Periode</label>
                            <button type="button" @click="open = !open"
                                    class="relative mt-1 flex h-11 w-full items-center justify-between rounded-lg border border-white/20 bg-white/10 px-3 text-sm font-medium text-white backdrop-blur-sm transition-colors hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white dark:border-slate-700 dark:bg-slate-800/80">
                                <span x-text="@js($periods)[$refs.form.querySelector('[name=periode]').value] || @js($periods[$filters['period']])"></span>
                                <svg class="h-5 w-5 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>
                            
                            {{-- Custom Dropdown --}}
                            <div x-show="open" 
                                 x-cloak
                                 x-transition:enter="transition ease-out duration-100"
                                 x-transition:enter-start="opacity-0 scale-95"
                                 x-transition:enter-end="opacity-100 scale-100"
                                 x-transition:leave="transition ease-in duration-75"
                                 x-transition:leave-start="opacity-100 scale-100"
                                 x-transition:leave-end="opacity-0 scale-95"
                                 class="absolute left-0 right-0 z-50 mt-1 max-h-60 overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg sm:w-56 dark:border-slate-700 dark:bg-slate-800">
                                @foreach ($periods as $value => $label)
                                    <button type="button" @click="selectPeriod('{{ $value }}')"
                                            class="flex w-full items-center px-3 py-2 text-left text-sm transition-colors hover:bg-blue-50 focus:bg-blue-50 focus:outline-none dark:hover:bg-slate-700 dark:focus:bg-slate-700"
                                            :class="period === '{{ $value }}' ? 'bg-blue-50 font-semibold text-blue-900 dark:bg-slate-700 dark:text-blue-400' : 'text-slate-700 dark:text-slate-300'">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        
                        <div x-show="period === 'custom'" @unless ($isCustom) x-cloak @endunless class="flex gap-3 sm:w-auto">
                            <div class="min-w-0 flex-1 sm:w-40">
                                <label for="filter-dari" class="{{ $filterLabel }}">Dari</label>
                                <x-text-input id="filter-dari" name="dari" type="date" class="mt-1 block w-full" x-ref="dari"
                                              :value="$isCustom ? $filters['dari'] : ''" :max="\App\Models\DailyTask::today()"
                                              x-bind:disabled="period !== 'custom'" :disabled="! $isCustom" x-on:change="changeDate()" />
                            </div>
                            <div class="min-w-0 flex-1 sm:w-40">
                                <label for="filter-sampai" class="{{ $filterLabel }}">Sampai</label>
                                <x-text-input id="filter-sampai" name="sampai" type="date" class="mt-1 block w-full" x-ref="sampai"
                                              :value="$isCustom ? $filters['sampai'] : ''"
                                              x-bind:disabled="period !== 'custom'" :disabled="! $isCustom" x-on:change="changeDate()" />
                            </div>
                        </div>
                        <noscript><button type="submit" class="h-11 rounded-lg bg-white/10 px-5 text-sm font-semibold text-white backdrop-blur-sm">Terapkan</button></noscript>
                    </form>
                </div>
            </div>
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
            @php
                $rows = collect($chartData['dates'])->map(function ($date, $i) use ($chartData, $num) {
                    return [
                        'label' => $date,
                        'tasks' => $chartData['tasks'][$i] ?? 0,
                        'done' => $chartData['done'][$i] ?? 0,
                    ];
                })->all();
                $count = count($rows);
                $maxTasks = max($chartData['tasks']);
                $totalTasks = array_sum($chartData['tasks']);
                $totalDone = array_sum($chartData['done']);
                $completionRate = $totalTasks > 0 ? round(($totalDone / $totalTasks) * 100) : 0;
                
                $labelEvery = max(1, (int) ceil($count / 8));
                $showLabel = fn (int $i) => $i === 0 || $i === $count - 1 || ($i % $labelEvery === 0 && $count - 1 - $i >= $labelEvery / 2);
            @endphp
            
            <div data-testid="task-completion-chart" class="{{ $card }} p-5">
                <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Penyelesaian Task per Tanggal</h3>
                        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Jumlah task vs task selesai</p>
                    </div>
                    <div class="text-right">
                        <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Tingkat Penyelesaian</p>
                        <p class="mt-0.5 text-2xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $completionRate }}%</p>
                    </div>
                </div>

                <div class="flex gap-2" x-data="{ active: null }" @mouseleave="active = null">
                    {{-- Y-axis labels --}}
                    <div class="flex h-48 w-10 shrink-0 flex-col justify-between text-right text-[11px] tabular-nums text-slate-500 dark:text-slate-400" aria-hidden="true">
                        <span class="-mt-1.5">{{ $num($maxTasks) }}</span>
                        <span>{{ $num(intdiv($maxTasks, 2)) }}</span>
                        <span class="-mb-1.5">0</span>
                    </div>

                    {{-- Chart area --}}
                    <div class="min-w-0 flex-1">
                        <div class="relative h-48">
                            {{-- Grid lines --}}
                            <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                                <div class="border-t border-dashed border-slate-200 dark:border-slate-800"></div>
                                <div class="border-t border-dashed border-slate-200 dark:border-slate-800"></div>
                                <div class="border-t border-slate-300 dark:border-slate-700"></div>
                            </div>

                            {{-- Bars --}}
                            <ol class="relative flex h-full items-end gap-1" role="list" aria-label="Task completion per tanggal">
                                @foreach ($rows as $i => $row)
                                    @php
                                        $taskPercent = $maxTasks > 0 ? ($row['tasks'] / $maxTasks) * 100 : 0;
                                        $donePercent = $maxTasks > 0 ? ($row['done'] / $maxTasks) * 100 : 0;
                                        $align = match (true) {
                                            $i < $count * 0.2 => 'left-0',
                                            $i >= $count * 0.8 => 'right-0',
                                            default => 'left-1/2 -translate-x-1/2',
                                        };
                                    @endphp
                                    <li class="relative flex h-full min-w-0 flex-1 cursor-default items-end gap-0.5 focus:outline-none"
                                        tabindex="0" aria-label="{{ $row['label'] }}: {{ $num($row['done']) }}/{{ $num($row['tasks']) }} selesai"
                                        @mouseenter="active = {{ $i }}" @focus="active = {{ $i }}" @blur="active = null">
                                        {{-- Total task bar (background) --}}
                                        <div class="w-1/2 rounded-t bg-slate-300 transition-opacity dark:bg-slate-700"
                                             :class="active !== null && active !== {{ $i }} ? 'opacity-40' : ''"
                                             style="height: {{ $row['tasks'] > 0 ? 'max(2px, '.$taskPercent.'%)' : '0' }}"></div>
                                        {{-- Done task bar (foreground) --}}
                                        <div class="w-1/2 rounded-t bg-blue-600 transition-opacity dark:bg-blue-500"
                                             :class="active !== null && active !== {{ $i }} ? 'opacity-40' : ''"
                                             style="height: {{ $row['done'] > 0 ? 'max(2px, '.$donePercent.'%)' : '0' }}"></div>
                                        
                                        {{-- Tooltip --}}
                                        <div x-show="active === {{ $i }}" x-cloak
                                             class="pointer-events-none absolute bottom-full z-10 mb-2 w-max max-w-[12rem] rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg dark:border-slate-700 dark:bg-slate-800 {{ $align }}">
                                            <p class="text-slate-500 dark:text-slate-400">{{ $row['label'] }}</p>
                                            <div class="mt-1 space-y-0.5">
                                                <p class="flex items-center justify-between gap-2">
                                                    <span class="flex items-center gap-1">
                                                        <span class="h-2 w-2 rounded-sm bg-slate-300 dark:bg-slate-700"></span>
                                                        <span>Total</span>
                                                    </span>
                                                    <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row['tasks']) }}</span>
                                                </p>
                                                <p class="flex items-center justify-between gap-2">
                                                    <span class="flex items-center gap-1">
                                                        <span class="h-2 w-2 rounded-sm bg-blue-600 dark:bg-blue-500"></span>
                                                        <span>Selesai</span>
                                                    </span>
                                                    <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row['done']) }}</span>
                                                </p>
                                            </div>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </div>

                        {{-- X-axis labels --}}
                        <div class="mt-2 flex gap-1 text-[11px] text-slate-500 dark:text-slate-400" aria-hidden="true">
                            @foreach ($rows as $i => $row)
                                <span class="relative min-w-0 flex-1">
                                    @if ($showLabel($i))
                                        <span @class([
                                            'absolute top-0 whitespace-nowrap',
                                            'left-0' => $i === 0,
                                            'right-0' => $i === $count - 1 && $i !== 0,
                                            'left-1/2 -translate-x-1/2' => $i !== 0 && $i !== $count - 1,
                                        ])>{{ $row['label'] }}</span>
                                    @endif
                                </span>
                            @endforeach
                        </div>
                        <div class="h-4"></div>
                    </div>
                </div>

                {{-- Legend --}}
                <div class="mt-4 flex flex-wrap items-center gap-4 text-xs text-slate-600 dark:text-slate-400">
                    <div class="flex items-center gap-1.5">
                        <div class="h-3 w-3 rounded bg-slate-300 dark:bg-slate-700"></div>
                        <span>Total Task</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <div class="h-3 w-3 rounded bg-blue-600 dark:bg-blue-500"></div>
                        <span>Selesai</span>
                    </div>
                </div>

                {{-- Data table (accessible) --}}
                <details class="mt-4 text-sm">
                    <summary class="cursor-pointer select-none font-medium text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">Lihat sebagai tabel</summary>
                    <div class="mt-3 max-h-72 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-800">
                        <table class="w-full text-sm">
                            <thead class="sticky top-0 bg-slate-50 dark:bg-slate-800">
                                <tr>
                                    <th scope="col" class="px-3 py-2 text-left text-xs font-medium text-slate-500 dark:text-slate-400">Tanggal</th>
                                    <th scope="col" class="px-3 py-2 text-right text-xs font-medium text-slate-500 dark:text-slate-400">Total Task</th>
                                    <th scope="col" class="px-3 py-2 text-right text-xs font-medium text-slate-500 dark:text-slate-400">Selesai</th>
                                    <th scope="col" class="px-3 py-2 text-right text-xs font-medium text-slate-500 dark:text-slate-400">%</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach ($rows as $row)
                                    @php $percent = $row['tasks'] > 0 ? round(($row['done'] / $row['tasks']) * 100) : 0; @endphp
                                    <tr>
                                        <td class="px-3 py-2 text-slate-700 dark:text-slate-300">{{ $row['label'] }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row['tasks']) }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row['done']) }}</td>
                                        <td class="px-3 py-2 text-right tabular-nums font-medium text-blue-700 dark:text-blue-400">{{ $percent }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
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
                <x-searchable-select
                    id="filter-pelaku"
                    name="pelaku"
                    :selected="$filters['pelaku']"
                    :options="collect([['id' => $asmId, 'name' => 'Saya']])
                        ->concat($salesOptions->map(fn($s) => ['id' => $s->id, 'name' => $s->name . ($s->trashed() ? ' (dihapus)' : '')]))
                        ->pluck('name', 'id')
                        ->prepend('Semua', '')
                        ->all()"
                    placeholder="Semua"
                    empty-text="Tidak ada pelaku"
                    class="mt-1.5"
                />
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-area" value="Area" />
                <x-searchable-select
                    id="filter-area"
                    name="area"
                    :selected="$filters['area']"
                    :options="$areaOptions->pluck('name', 'id')->prepend('Semua', '')->all()"
                    placeholder="Semua"
                    empty-text="Tidak ada area"
                    class="mt-1.5"
                />
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-jenis" value="Jenis" />
                <x-searchable-select
                    id="filter-jenis"
                    name="jenis"
                    :selected="$filters['jenis']"
                    :options="collect(TaskHistoryService::KINDS)->prepend('Semua', '')->all()"
                    placeholder="Semua"
                    empty-text="Tidak ada jenis"
                    class="mt-1.5"
                />
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-status" value="Status" />
                <x-searchable-select
                    id="filter-status"
                    name="status"
                    :selected="$filters['status']"
                    :options="collect(DailyTaskStatus::cases())->mapWithKeys(fn($st) => [$st->value => $st->label()])->prepend('Semua', '')->all()"
                    placeholder="Semua"
                    empty-text="Tidak ada status"
                    class="mt-1.5"
                />
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-hasil" value="Hasil kunjungan" />
                <x-searchable-select
                    id="filter-hasil"
                    name="hasil"
                    :selected="$filters['hasil']"
                    :options="collect(VisitResult::cases())->mapWithKeys(fn($r) => [$r->value => $r->label()])->prepend('Semua', '')->all()"
                    placeholder="Semua"
                    empty-text="Tidak ada hasil"
                    class="mt-1.5"
                />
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
                    {{ $paginator->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'item']) }}
                </div>
            @endif
        @endif
    </section>
</x-asm-layout>
