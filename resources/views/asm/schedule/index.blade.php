{{--
    Jadwal Area (ASM, READ-ONLY): pantau kunjungan semua sales milik ASM di area ASM pada satu tanggal.
    Data awal dari server ($payload, sama dengan respons asm/schedule/data); daftar, statistik, dan
    marker dirender Alpine (komponen scheduleMap, resources/js/maps/schedule-map.js) dan diperbarui
    otomatis tiap 60 detik untuk tanggal hari ini (hanya saat tab aktif).
    Desktop: panel daftar 380px + peta. Mobile: tab teks "Daftar" | "Peta".
--}}
@php
    use App\Enums\DailyTaskStatus;
    use App\Http\Controllers\Asm\ScheduleController;
    use App\Models\DailyTask;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $stats = $payload['stats'];
    $today = DailyTask::today();
    $date = $filters['date'];

    $navButton = 'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $mobileTab = 'inline-flex min-h-[44px] items-center border-b-2 px-1 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500';
    $mapButton = 'inline-flex h-10 w-10 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 shadow-sm transition-colors hover:bg-slate-50 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:opacity-60 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $pageQuery = fn (string $d) => array_filter(['date' => $d === $today ? '' : $d, 'sales' => $filters['sales'], 'status' => $filters['status']], fn ($v) => $v !== '');
    $mappingUrl = route('asm.mapping-tasks.index', $date === $today ? [] : ['date' => $date]);

    $config = [
        'endpoint' => route('asm.schedules.data'),
        'pageUrl' => route('asm.schedules.index'),
        'today' => $today,
        'filters' => ['sales' => $filters['sales'], 'status' => $filters['status']],
        'initial' => $payload,
    ];
@endphp

<x-asm-layout title="Jadwal Area" :flash="false">
    <div x-data="scheduleMap(@js($config))">
        <x-page-header label="PENUGASAN" title="Jadwal Area" subtitle="Pantau kunjungan sales di wilayah Anda.">
            <x-slot:actions>
                <x-page-header-button variant="outline" :href="$mappingUrl">Atur di Mapping Task</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        {{-- Alert, tanggal & statistik, menimpa header band --}}
        <x-page-overlap class="space-y-4">
            @unless ($hasAreas)
                <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    {{ ScheduleController::NO_AREA_MESSAGE }}
                </p>
            @endunless

            {{-- Pemilih tanggal: ‹ [tanggal] › + Hari ini --}}
            <section aria-label="Pilih tanggal" class="{{ $card }} p-4 sm:p-6">
                <div class="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                    <div class="min-w-0 md:w-[28rem]">
                        <div class="flex items-baseline justify-between gap-3">
                            <x-input-label for="schedule-date" value="Tanggal" />
                            @if ($date !== $today)
                                <a href="{{ route('asm.schedules.index', $pageQuery($today)) }}" x-bind:href="dateUrl(@js($today))" class="{{ $link }} text-sm">Hari ini</a>
                            @endif
                        </div>
                        <div class="mt-1.5 flex items-center gap-2">
                            <a href="{{ route('asm.schedules.index', $pageQuery($dateInfo['prev'])) }}" x-bind:href="dateUrl(@js($dateInfo['prev']))"
                               class="{{ $navButton }}" aria-label="Hari sebelumnya" title="Hari sebelumnya"><x-icon name="chevron-left" /></a>
                            <x-text-input id="schedule-date" type="date" :value="$date" class="block h-11 min-w-0 flex-1" required
                                          x-on:change="if ($event.target.value) window.location.href = dateUrl($event.target.value)" />
                            <a href="{{ route('asm.schedules.index', $pageQuery($dateInfo['next'])) }}" x-bind:href="dateUrl(@js($dateInfo['next']))"
                               class="{{ $navButton }}" aria-label="Hari berikutnya" title="Hari berikutnya"><x-icon name="chevron-right" /></a>
                        </div>
                        <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ $dateInfo['label'] }}{{ $date === $today ? ' (hari ini)' : '' }}</p>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400" aria-live="polite">
                        <span x-text="'Diperbarui ' + data.updated_at">Diperbarui {{ $payload['updated_at'] }}</span>
                        @if ($payload['is_today'])
                            <span>· otomatis tiap 60 detik</span>
                        @endif
                        <span x-cloak x-show="refreshError" x-text="'· ' + refreshError" class="text-red-700 dark:text-red-400"></span>
                    </p>
                </div>
            </section>

            {{-- Statistik (seluruh tanggal, tanpa filter) --}}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total kunjungan</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400" x-text="number(stats.total)">{{ $num($stats['total']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="number(stats.cancelled) + ' dibatalkan'">{{ $num($stats['cancelled']) }} dibatalkan</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Selesai</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400" x-text="number(stats.done)">{{ $num($stats['done']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="(stats.total ? Math.round(stats.done / stats.total * 100) : 0) + '% dari total'">{{ $stats['total'] ? (int) round($stats['done'] / $stats['total'] * 100) : 0 }}% dari total</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Sedang berjalan</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400" x-text="number(stats.running)">{{ $num($stats['running']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Sudah check-in</p>
                </div>
                <div class="{{ $card }} p-5">
                    @if ($payload['is_past'])
                        <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Terlewat</p>
                        <p class="mt-1 text-3xl font-bold tabular-nums text-red-700 dark:text-red-400" x-text="number(stats.missed)">{{ $num($stats['missed']) }}</p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tidak dikunjungi</p>
                    @else
                        <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Belum dikunjungi</p>
                        <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400" x-text="number(stats.pending)">{{ $num($stats['pending']) }}</p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Masih dijadwalkan</p>
                    @endif
                </div>
            </div>
        </x-page-overlap>

        {{-- Empty state --}}
        <section x-show="stats.total === 0" @if ($stats['total'] > 0) style="display: none" @endif class="{{ $card }} mt-6 px-4 py-12 text-center">
            <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada jadwal kunjungan pada {{ $dateInfo['label'] }}.</p>
            <a href="{{ $mappingUrl }}" class="{{ $link }} mt-2 inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Atur di Mapping Task</a>
        </section>

        {{-- Kartu utama: daftar + peta --}}
        <div x-show="stats.total > 0" @if ($stats['total'] === 0) style="display: none" @endif class="mt-6">
            {{-- Tab mobile (di bawah lg): Daftar | Peta --}}
            <div class="mb-3 flex gap-6 border-b border-slate-200 lg:hidden dark:border-slate-800" role="tablist" aria-label="Tampilan">
                <button type="button" role="tab" id="tab-list" aria-controls="panel-list"
                        x-bind:aria-selected="(mobileTab === 'list').toString()" x-on:click="mobileTab = 'list'"
                        x-bind:class="mobileTab === 'list' ? 'border-blue-800 text-blue-800 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100'"
                        class="{{ $mobileTab }}">Daftar</button>
                <button type="button" role="tab" id="tab-map" aria-controls="panel-map"
                        x-bind:aria-selected="(mobileTab === 'map').toString()" x-on:click="mobileTab = 'map'"
                        x-bind:class="mobileTab === 'map' ? 'border-blue-800 text-blue-800 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100'"
                        class="{{ $mobileTab }}">Peta</button>
            </div>

            <section aria-label="Jadwal kunjungan" class="{{ $card }} overflow-hidden lg:flex lg:h-[calc(100vh-240px)] lg:min-h-[560px]">
                {{-- ====================== Panel daftar ====================== --}}
                <div id="panel-list" role="region" aria-label="Daftar kunjungan"
                     x-bind:class="mobileTab === 'list' ? 'flex' : 'hidden lg:flex'"
                     class="min-h-0 flex-col lg:w-[380px] lg:shrink-0 lg:border-r lg:border-slate-200 dark:lg:border-slate-800">
                    {{-- Filter kecil (tanpa reload) --}}
                    <div class="grid grid-cols-2 gap-3 border-b border-slate-200 p-4 dark:border-slate-800" role="search" aria-label="Filter kunjungan">
                        <div class="min-w-0">
                            <x-input-label for="schedule-sales" value="Sales" />
                            <x-searchable-select id="schedule-sales" name="sales" class="mt-1.5" x-model="filters.sales"
                                :options="$salesOptions->pluck('name', 'id')->prepend('Semua sales', '')->all()"
                                :selected="$filters['sales']" />
                        </div>
                        <div class="min-w-0">
                            <x-input-label for="schedule-status" value="Status" />
                            <x-searchable-select id="schedule-status" name="status" class="mt-1.5" x-model="filters.status"
                                :options="collect(\App\Enums\DailyTaskStatus::cases())->pluck('value')->mapWithKeys(fn($v) => [$v => \App\Enums\DailyTaskStatus::from($v)->label()])->prepend('Semua status', '')->all()"
                                :selected="$filters['status']" />
                        </div>
                        <p class="col-span-2 text-xs text-slate-500 dark:text-slate-400" aria-live="polite">
                            <span x-text="number(tasks.length) + ' kunjungan'"></span><span x-show="unmappedCount > 0" x-text="' · ' + number(unmappedCount) + ' belum ada titik lokasi'"></span><span x-show="filters.sales" x-cloak> · garis menunjukkan urutan kunjungan</span>
                        </p>
                    </div>

                    {{-- Daftar per area → per sales --}}
                    <div class="max-h-[70vh] min-h-0 flex-1 overflow-y-auto lg:max-h-none" x-bind:aria-busy="loading.toString()">
                        <p x-show="tasks.length === 0" x-cloak class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">Tidak ada kunjungan yang cocok dengan filter.</p>

                        <template x-for="area in groups" x-bind:key="area.id">
                            <div>
                                <h2 class="sticky top-0 z-10 border-b border-slate-200 bg-slate-50 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-800 dark:text-slate-400" x-text="area.name"></h2>

                                <template x-for="s in area.sales" x-bind:key="area.id + '-' + s.id">
                                    <div class="border-b border-slate-200 dark:border-slate-800">
                                        {{-- Baris sales --}}
                                        <div class="px-4 pb-2 pt-3">
                                            <div class="flex items-baseline justify-between gap-3">
                                                <h3 class="min-w-0 break-words text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="s.name"></h3>
                                                <span class="shrink-0 text-xs font-medium tabular-nums text-slate-700 dark:text-slate-300" x-text="s.done + '/' + s.total"></span>
                                            </div>
                                            <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"
                                                 role="progressbar" aria-valuemin="0" aria-valuemax="100"
                                                 x-bind:aria-valuenow="s.percent" x-bind:aria-label="'Progres ' + s.name">
                                                <div class="h-full rounded-full bg-emerald-600" x-bind:style="'width: ' + s.percent + '%'"></div>
                                            </div>
                                            <p class="mt-1 break-words text-xs font-medium" x-bind:class="s.summary.cls" x-text="s.summary.text"></p>
                                        </div>

                                        {{-- Outlet urut sequence --}}
                                        <ol class="pb-2">
                                            <template x-for="t in s.tasks" x-bind:key="t.id">
                                                <li>
                                                    <template x-if="hasPoint(t)">
                                                        <button type="button" x-on:click="focusTask(t.id)"
                                                                x-bind:aria-label="'Lihat ' + t.outlet.name + ' di peta'"
                                                                class="flex w-full items-start gap-3 px-4 py-2 text-left hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/60 dark:focus-visible:bg-slate-800/60 dark:focus-visible:ring-blue-500">
                                                            @include('asm.schedule._task')
                                                        </button>
                                                    </template>
                                                    <template x-if="! hasPoint(t)">
                                                        <div class="flex items-start gap-3 px-4 py-2">
                                                            @include('asm.schedule._task')
                                                        </div>
                                                    </template>
                                                    {{-- Link di luar tombol (tidak boleh <a> di dalam <button>), sejajar teks outlet. --}}
                                                    <template x-if="t.visit">
                                                        <a x-bind:href="t.visit.url" x-bind:aria-label="'Lihat kunjungan ' + t.outlet.name"
                                                           class="mb-2 ml-[52px] inline-flex min-h-[32px] items-center rounded text-xs font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">Lihat kunjungan</a>
                                                    </template>
                                                </li>
                                            </template>
                                        </ol>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- ====================== Peta ====================== --}}
                {{-- Mobile: tinggi berhenti di atas bottom nav (x-fit-above-nav, fallback CSS 100dvh). --}}
                <div id="panel-map" role="region" aria-label="Peta kunjungan"
                     x-bind:class="mobileTab === 'map' ? 'flex' : 'hidden lg:flex'"
                     x-fit-above-nav
                     class="h-[max(360px,calc(100dvh-24rem-env(safe-area-inset-bottom)))] min-h-[360px] min-w-0 flex-col lg:h-auto lg:min-h-0 lg:flex-1">
                    <div class="relative min-h-0 flex-1">
                        <div x-ref="map" class="absolute inset-0 z-0"></div>

                        <div x-show="! ready && ! mapError"
                             class="pointer-events-none absolute inset-0 z-[1000] flex items-center justify-center bg-white/60 text-sm font-medium text-slate-700 dark:bg-slate-900/60 dark:text-slate-200">
                            Memuat peta...
                        </div>
                        <div x-cloak x-show="mapError" x-text="mapError" role="alert"
                             class="absolute inset-0 z-[1000] flex items-center justify-center bg-slate-50 px-6 text-center text-sm text-red-700 dark:bg-slate-900 dark:text-red-400"></div>

                        {{-- Kontrol kanan atas --}}
                        <div class="absolute right-3 top-3 z-[1000]">
                            <button type="button" class="{{ $mapButton }}" aria-label="Tampilkan semua outlet" title="Tampilkan semua"
                                    x-on:click="fitAll()" x-bind:disabled="! ready">
                                <x-icon name="arrows-pointing-out" />
                            </button>
                        </div>

                        {{-- Legenda kiri bawah --}}
                        <div class="pointer-events-none absolute bottom-6 left-3 z-[1000] rounded-md border border-slate-200 bg-white/95 px-3 py-2 text-xs shadow-sm dark:border-slate-800 dark:bg-slate-900/95">
                            <ul class="space-y-1">
                                <template x-for="item in legend" x-bind:key="item.key">
                                    <li class="flex items-center gap-2 text-slate-700 dark:text-slate-300">
                                        <span class="inline-block h-3 w-3 shrink-0 rounded-full border-2 border-white shadow-sm dark:border-slate-900" x-bind:style="'background-color: ' + item.color" aria-hidden="true"></span>
                                        <span x-text="item.label"></span>
                                        <span class="ml-auto pl-2 font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="number(item.count)"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-asm-layout>
