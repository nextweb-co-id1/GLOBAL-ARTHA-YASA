{{--
    Riwayat Tugas (Sales, READ-ONLY): task & kunjungan milik sales sendiri dalam satu periode,
    dikelompokkan per tanggal. Data dari TaskHistoryService (gabungan task & kunjungan di luar jadwal).
    Variabel: $filters, $periods, $areaOptions, $hasAreas,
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
    $listParams = array_filter(array_intersect_key($filters, array_flip(['area', 'jenis', 'status', 'hasil', 'q'])), fn ($v) => $v !== '');

    $avg = $stats['avg_duration'];
@endphp

<x-sales-layout title="Riwayat Tugas" :flash="false">
    <x-page-header label="KUNJUNGAN" title="Riwayat Tugas" subtitle="Riwayat task dan kunjungan Anda.">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400" data-testid="period-label">Periode: {{ $filters['label'] }}</p>

        <x-slot:actions>
            {{-- Filter periode (otomatis). --}}
            <form method="GET" action="{{ route('sales.task-history.index') }}" role="search" aria-label="Filter periode"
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
                Anda belum punya area kerja hari ini. Riwayat area sebelumnya tetap tampil.
            </p>
        @endunless

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total task</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['tasks']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $stats['percent'] }}% selesai</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Terlewat</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $num($stats['missed']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Task tidak dikunjungi</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Kunjungan di luar jadwal</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['unplanned']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tanpa task</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Rata-rata durasi kunjungan</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $avg !== null ? Visit::formatMinutes($avg) : '-' }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dari {{ $num($stats['visits_with_duration']) }} kunjungan selesai</p>
            </div>
        </div>
    </x-page-overlap>

    {{-- Kartu utama --}}
    <section aria-label="Daftar riwayat" class="{{ $card }} mt-6 p-4 sm:p-6">
        <x-filter-bar :action="route('sales.task-history.index')" label="Filter riwayat"
                      grid="md:grid-cols-3 lg:grid-cols-5"
                      :hidden="$periodParams"
                      :active="$hasFilters"
                      :clear-url="route('sales.task-history.index', $periodParams)"
                      :summary="'Menampilkan '.$num($paginator->count()).' dari '.$num($total).' item'">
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
                            <table class="w-full min-w-[880px] text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 dark:border-slate-800">
                                        <th scope="col" class="{{ $th }} w-16 pl-6">Jam</th>
                                        <th scope="col" class="{{ $th }}">Area</th>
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
                                                <p class="text-slate-700 dark:text-slate-300">{{ $item['area'] ?? '-' }}</p>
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
                                                    <a href="{{ route('sales.visits.show', $item['visit_id']) }}" class="{{ $link }}" aria-label="Lihat kunjungan {{ $item['outlet_name'] }}">Lihat</a>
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
                                    <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{{ $item['time'] ?? '-' }}{{ $item['area'] ? ' · '.$item['area'] : '' }} · {{ $item['kind_label'] }}</p>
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
                                        <a href="{{ route('sales.visits.show', $item['visit_id']) }}" class="{{ $link }} mt-1 inline-flex min-h-[44px] items-center text-sm" aria-label="Lihat kunjungan {{ $item['outlet_name'] }}">Lihat kunjungan</a>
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
</x-sales-layout>
