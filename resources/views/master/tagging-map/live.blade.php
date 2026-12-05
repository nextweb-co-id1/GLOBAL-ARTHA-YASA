@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $mapButton = 'inline-flex h-10 w-10 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 shadow-sm transition-colors hover:bg-slate-50 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-60 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $textTab = 'inline-flex min-h-[44px] items-center border-b-2 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 lg:min-h-0 lg:pb-2 dark:focus-visible:ring-blue-500';
    $mobileTab = 'inline-flex h-10 items-center justify-center rounded-md text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500';
    $roleText = [
        'asm' => 'text-violet-700 dark:text-violet-400',
        'sales' => 'text-sky-700 dark:text-sky-400',
    ];

    $config = [
        'endpoint' => route('master.tagging-map.live-data'),
        'refreshSeconds' => $refreshSeconds,
        'activeMinutes' => $activeMinutes,
        'filters' => $filters,
    ];
@endphp

<x-master-layout title="Sharelive Pengguna" :flash="false">
    <div x-data="liveLocationMap(@js($config))" x-on:filter-bar:change="applyFilters($event.detail)">
        <x-page-header label="WILAYAH" title="Tagging Map" subtitle="Sharelive semua pengguna aktif: lokasi terakhir ASM & Sales dari absen dan check-in kunjungan.">
            @include('master.tagging-map._view-switch')
        </x-page-header>

        <x-page-overlap>
            {{-- Mobile/tablet: tab Peta | Daftar + tombol Filter --}}
            @include('master.tagging-map._mobile-bar', ['mapPanel' => 'live-panel-map', 'listPanel' => 'live-panel-list', 'filterPanel' => 'live-filters'])

            <section aria-label="Peta lokasi pengguna" x-fill-viewport class="{{ $card }} overflow-hidden lg:flex lg:h-[calc(100vh-220px)] lg:min-h-[560px]">
                {{-- Panel kiri: filter, ringkasan, daftar. Mobile: filter lewat tombol "Filter". --}}
                <div id="live-panel-list" role="region" aria-label="Daftar pengguna"
                     x-bind:class="mobileTab === 'list' || showFilters ? 'flex' : 'hidden lg:flex'"
                     class="min-h-0 flex-col lg:w-[340px] lg:shrink-0 lg:border-r lg:border-slate-200 dark:lg:border-slate-800">
                    {{-- Pola <x-filter-bar> /master/outlets, mode client (data lewat fetch + polling). --}}
                    <div id="live-filters" x-bind:class="showFilters ? 'block' : 'hidden lg:block'"
                         class="border-b border-slate-200 p-4 dark:border-slate-800">
                        <x-filter-bar client :action="route('master.tagging-map.live')" label="Filter pengguna" grid="grid-cols-2">
                            <x-filter-search id="live-q" class="col-span-2" name="q" :value="$filters['q']"
                                             placeholder="Nama, area, atau outlet" />
                            <div class="col-span-2 min-w-0">
                                <x-input-label for="live-area" value="Area" />
                                <x-searchable-select id="live-area" name="area" :options="$areaOptions"
                                                     :selected="$filters['area']" placeholder="Semua area"
                                                     empty-text="Tidak ada area" class="mt-1.5" />
                            </div>
                            <div class="min-w-0">
                                <x-input-label for="live-role" value="Role" />
                                <x-select-input id="live-role" name="role" class="mt-1.5 block h-11 w-full">
                                    <option value="">Semua</option>
                                    @foreach ($roleOptions as $value => $label)
                                        <option value="{{ $value }}" @selected($filters['role'] === $value)>{{ $label }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                            <div class="min-w-0">
                                <x-input-label for="live-periode" value="Periode" />
                                <x-select-input id="live-periode" name="periode" class="mt-1.5 block h-11 w-full">
                                    @foreach ($periodOptions as $value => $label)
                                        <option value="{{ $value }}" @selected($filters['periode'] === $value)>{{ $label }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                        </x-filter-bar>
                    </div>

                    <div x-bind:class="mobileTab === 'list' ? 'flex' : 'hidden lg:flex'" class="min-h-0 flex-1 flex-col">
                    <div class="border-b border-slate-200 px-4 pt-3 dark:border-slate-800">
                        <p class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite">
                            <span x-show="loading">Memuat lokasi pengguna...</span>
                            <span x-show="! loading" x-text="`${number(located.length)} pengguna di peta · ${number(unlocated.length)} belum ada lokasi`"></span>
                        </p>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400" x-show="lastUpdated">
                            <span x-text="`Diperbarui ${lastUpdated} WIB`"></span>
                            <span x-show="polling">· otomatis tiap {{ $refreshSeconds }} detik</span>
                            <span x-show="! polling">· pembaruan otomatis dijeda</span>
                            <span x-show="refreshing">· memperbarui...</span>
                        </p>
                        <div class="mt-2 flex gap-5" role="tablist" aria-label="Daftar pengguna">
                            <button type="button" role="tab" x-bind:aria-selected="listTab === 'located'" x-on:click="listTab = 'located'"
                                    x-bind:class="listTab === 'located' ? 'border-blue-800 text-blue-800 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100'"
                                    class="{{ $textTab }}" x-text="`Di peta (${number(located.length)})`">Di peta</button>
                            <button type="button" role="tab" x-bind:aria-selected="listTab === 'unlocated'" x-on:click="listTab = 'unlocated'"
                                    x-bind:class="listTab === 'unlocated' ? 'border-blue-800 text-blue-800 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100'"
                                    class="{{ $textTab }}" x-text="`Belum ada lokasi (${number(unlocated.length)})`">Belum ada lokasi</button>
                        </div>
                    </div>

                    <div class="max-h-[60vh] min-h-0 flex-1 overflow-y-auto lg:max-h-none">
                        <p x-show="loadError" x-text="loadError" role="alert" class="px-4 py-6 text-sm text-red-700 dark:text-red-400"></p>

                        <ul x-show="listTab === 'located' && ! loadError" class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-for="u in located" :key="u.id">
                                <li>
                                    <button type="button" x-on:click="focusUser(u.id)"
                                            class="block w-full px-4 py-3 text-left hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/60 dark:focus-visible:bg-slate-800/60 dark:focus-visible:ring-blue-500">
                                        <span class="flex items-baseline justify-between gap-3">
                                            <span class="min-w-0 break-words text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="u.name"></span>
                                            <span class="shrink-0 text-xs font-bold" x-bind:class="statusClass(u)" x-text="statusLabel(u)"></span>
                                        </span>
                                        <span class="block text-xs">
                                            <span class="font-bold" x-bind:class="roleClass(u)" x-text="u.role_label"></span>
                                            <span class="text-slate-500 dark:text-slate-400" x-show="u.area" x-text="`· ${u.area}`"></span>
                                        </span>
                                        <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400"
                                              x-text="`${agoLabel(u)} · ${whenLabel(u)}`" x-bind:title="u.recorded_at"></span>
                                        <span class="mt-0.5 block break-words text-xs text-slate-600 dark:text-slate-300" x-text="u.source_label"></span>
                                        <span x-show="u.in_visit" class="mt-0.5 block text-xs font-semibold text-blue-700 dark:text-blue-400"
                                              x-text="u.visit ? `Sedang kunjungan: ${u.visit.outlet ?? '-'} (sejak ${u.visit.since})` : 'Sedang kunjungan'"></span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                        <p x-show="listTab === 'located' && ! loading && ! loadError && located.length === 0"
                           class="px-4 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada pengguna yang mengirim lokasi pada periode ini.</p>

                        <ul x-show="listTab === 'unlocated' && ! loadError" class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-for="u in unlocated" :key="u.id">
                                <li class="px-4 py-3">
                                    <p class="break-words text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="u.name"></p>
                                    <p class="text-xs">
                                        <span class="font-bold" x-bind:class="roleClass(u)" x-text="u.role_label"></span>
                                        <span class="text-slate-500 dark:text-slate-400" x-show="u.area" x-text="`· ${u.area}`"></span>
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Belum absen / check-in pada periode ini.</p>
                                </li>
                            </template>
                        </ul>
                        <p x-show="listTab === 'unlocated' && ! loading && ! loadError && unlocated.length === 0"
                           class="px-4 py-6 text-sm text-slate-500 dark:text-slate-400">Semua pengguna sudah punya lokasi.</p>
                    </div>
                    </div>
                </div>

                {{-- Peta --}}
                <div id="live-panel-map" role="region" aria-label="Peta"
                     x-bind:class="mobileTab === 'map' ? 'flex' : 'hidden lg:flex'"
                     x-fit-above-nav
                     class="h-[max(360px,calc(100dvh-24rem-env(safe-area-inset-bottom)))] min-h-[360px] min-w-0 flex-col lg:h-auto lg:min-h-0 lg:flex-1">
                    <div class="relative min-h-0 flex-1">
                        <div x-ref="map" class="absolute inset-0 z-0"></div>

                        <div x-show="(! ready || loading) && ! loadError"
                             class="pointer-events-none absolute inset-0 z-[1000] flex items-center justify-center bg-white/60 text-sm font-medium text-slate-700 dark:bg-slate-900/60 dark:text-slate-200">
                            Memuat peta...
                        </div>
                        <div x-cloak x-show="loadError" class="absolute inset-0 z-[1000] flex items-center justify-center bg-slate-50 px-6 text-center text-sm text-red-700 dark:bg-slate-900 dark:text-red-400" x-text="loadError"></div>

                        <div x-cloak x-show="ready && emptyMessage" role="status"
                             class="pointer-events-none absolute inset-x-0 top-3 z-[1000] flex justify-center px-16">
                            <p class="rounded-md border border-slate-200 bg-white/95 px-3 py-2 text-center text-sm font-medium text-slate-700 shadow-sm dark:border-slate-800 dark:bg-slate-900/95 dark:text-slate-200"
                               x-text="emptyMessage"></p>
                        </div>

                        <div class="absolute right-3 top-3 z-[1000] flex flex-col gap-2">
                            <button type="button" class="{{ $mapButton }}" aria-label="Perbarui sekarang" title="Perbarui sekarang"
                                    x-on:click="refresh()" x-bind:disabled="refreshing || loading || ! ready">
                                {{-- Heroicons v2 arrow-path (belum ada di x-icon). --}}
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                                     aria-hidden="true" focusable="false" class="h-5 w-5 shrink-0" x-bind:class="refreshing ? 'animate-spin motion-reduce:animate-none' : ''">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                </svg>
                            </button>
                            <button type="button" class="{{ $mapButton }}" aria-label="Tampilkan semua pengguna" title="Tampilkan semua"
                                    x-on:click="fitAll()" x-bind:disabled="! ready">
                                <x-icon name="arrows-pointing-out" />
                            </button>
                        </div>

                        <div class="pointer-events-none absolute bottom-6 left-3 z-[1000] rounded-md border border-slate-200 bg-white/95 px-3 py-2 text-xs shadow-sm dark:border-slate-800 dark:bg-slate-900/95">
                            <ul class="space-y-1">
                                <template x-for="item in legend" :key="item.key">
                                    <li class="flex items-center gap-2 text-slate-700 dark:text-slate-300">
                                        <span class="inline-block h-3 w-3 shrink-0 rounded-full shadow-sm"
                                              x-bind:class="item.ring ? 'border-[3px] border-slate-500 dark:border-slate-300' : 'border-2 border-white dark:border-slate-900'"
                                              x-bind:style="item.ring ? '' : `background-color: ${item.color}`" aria-hidden="true"></span>
                                        <span x-text="item.label"></span>
                                        <span class="ml-auto pl-2 font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="number(item.count)"></span>
                                    </li>
                                </template>
                                <li class="flex items-center gap-2 text-slate-500 dark:text-slate-400" x-show="filters.periode !== 'today'">
                                    <span class="inline-block h-3 w-3 shrink-0 rounded-full border-2 border-white bg-slate-500 opacity-50 shadow-sm dark:border-slate-900" aria-hidden="true"></span>
                                    <span>Lokasi sebelum hari ini</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </section>
        </x-page-overlap>
    </div>
</x-master-layout>
