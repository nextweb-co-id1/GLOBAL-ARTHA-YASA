@php
    use App\Enums\OutletOrderStatus;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $mapButton = 'inline-flex h-10 w-10 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 shadow-sm transition-colors hover:bg-slate-50 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-60 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $textTab = 'inline-flex min-h-[44px] items-center border-b-2 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 lg:min-h-0 lg:pb-2 dark:focus-visible:ring-blue-500';
    $mobileTab = 'inline-flex h-10 items-center justify-center rounded-md text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500';
    $actionLink = 'inline-flex min-h-[44px] items-center rounded text-sm font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 lg:min-h-0 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';

    $config = [
        'endpoint' => route('master.tagging-map.outlets'),
        'locationUrl' => route('master.outlets.location', ['outlet' => '__ID__']),
        'filters' => $filters,
    ];
@endphp

<x-master-layout title="Tagging Map" :flash="false">
    {{-- Esc didengar di fase capture: setelah popup pernah dibuka, handler keyboard Leaflet
         menelan Esc di container peta (stopPropagation), jadi listener biasa tidak menerimanya. --}}
    <div x-data="taggingMap(@js($config))" x-on:keydown.escape.window.capture="cancelTagging()"
         x-on:filter-bar:change="applyFilters($event.detail)">
        <x-page-header label="WILAYAH" title="Tagging Map" subtitle="Pantau dan tandai lokasi semua outlet.">
            @include('master.tagging-map._view-switch')
        </x-page-header>

        <x-page-overlap>
            {{-- Mobile/tablet: tab Peta | Daftar + tombol Filter --}}
            @include('master.tagging-map._mobile-bar', ['mapPanel' => 'panel-map', 'listPanel' => 'panel-list', 'filterPanel' => 'map-filters'])

            <section aria-label="Peta outlet" x-fill-viewport class="{{ $card }} overflow-hidden lg:flex lg:h-[calc(100vh-220px)] lg:min-h-[560px]">
                {{-- ========================================================
                     Panel kiri: filter, ringkasan, daftar.
                     Mobile: filter tampil lewat tombol "Filter" (di atas peta / daftar).
                ======================================================== --}}
                <div id="panel-list" role="region" aria-label="Daftar outlet"
                     x-bind:class="mobileTab === 'list' || showFilters ? 'flex' : 'hidden lg:flex'"
                     class="min-h-0 flex-col lg:w-[340px] lg:shrink-0 lg:border-r lg:border-slate-200 dark:lg:border-slate-800">
                    {{-- Filter otomatis: pola <x-filter-bar> yang sama dengan /master/outlets, tetapi
                         mode client (data peta dimuat lewat fetch, filter disimpan ke URL oleh JS). --}}
                    <div id="map-filters" x-bind:class="showFilters ? 'block' : 'hidden lg:block'"
                         class="border-b border-slate-200 p-4 dark:border-slate-800">
                        <x-filter-bar client :action="route('master.tagging-map.index')" label="Filter outlet" grid="grid-cols-2">
                            <x-filter-search id="map-q" class="col-span-2" name="q" :value="$filters['q']"
                                             placeholder="Nama, kode, atau alamat" />
                            <div class="col-span-2 min-w-0">
                                <x-input-label for="map-area" value="Area" />
                                <x-searchable-select id="map-area" name="area" :options="$areaOptions"
                                                     :selected="$filters['area']" placeholder="Semua area"
                                                     empty-text="Tidak ada area" class="mt-1.5" />
                            </div>
                            <div class="min-w-0">
                                <x-input-label for="map-status" value="Status order" />
                                <x-select-input id="map-status" name="status" class="mt-1.5 block h-11 w-full">
                                    <option value="">Semua</option>
                                    @foreach (OutletOrderStatus::cases() as $st)
                                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                                    @endforeach
                                    <option value="ec" @selected($filters['status'] === 'ec')>EC (NOO + ROO)</option>
                                </x-select-input>
                            </div>
                            <div class="min-w-0">
                                <x-input-label for="map-aktif" value="Aktif" />
                                <x-select-input id="map-aktif" name="aktif" class="mt-1.5 block h-11 w-full">
                                    <option value="">Semua</option>
                                    <option value="aktif" @selected($filters['aktif'] === 'aktif')>Aktif</option>
                                    <option value="nonaktif" @selected($filters['aktif'] === 'nonaktif')>Nonaktif</option>
                                </x-select-input>
                            </div>
                        </x-filter-bar>
                    </div>

                    <div x-bind:class="mobileTab === 'list' ? 'flex' : 'hidden lg:flex'" class="min-h-0 flex-1 flex-col">
                    {{-- Ringkasan & tab daftar --}}
                    <div class="border-b border-slate-200 px-4 pt-3 dark:border-slate-800">
                        <p class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite">
                            <span x-show="loading">Memuat data outlet...</span>
                            <span x-show="! loading" x-text="`${number(mapped.length)} outlet di peta · ${number(unmapped.length)} outlet belum punya titik lokasi`"></span>
                        </p>
                        <div class="mt-2 flex gap-5" role="tablist" aria-label="Daftar outlet">
                            <button type="button" role="tab" x-bind:aria-selected="listTab === 'mapped'" x-on:click="listTab = 'mapped'"
                                    x-bind:class="listTab === 'mapped' ? 'border-blue-800 text-blue-800 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100'"
                                    class="{{ $textTab }}" x-text="`Di peta (${number(mapped.length)})`">Di peta</button>
                            <button type="button" role="tab" x-bind:aria-selected="listTab === 'unmapped'" x-on:click="listTab = 'unmapped'"
                                    x-bind:class="listTab === 'unmapped' ? 'border-blue-800 text-blue-800 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100'"
                                    class="{{ $textTab }}" x-text="`Belum ditandai (${number(unmapped.length)})`">Belum ditandai</button>
                        </div>
                    </div>

                    {{-- Daftar (scroll di dalam panel) --}}
                    <div class="max-h-[60vh] min-h-0 flex-1 overflow-y-auto lg:max-h-none">
                        <p x-show="loadError" x-text="loadError" role="alert" class="px-4 py-6 text-sm text-red-700 dark:text-red-400"></p>

                        {{-- Di peta --}}
                        <ul x-show="listTab === 'mapped' && ! loadError" class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-for="o in mapped" :key="o.id">
                                <li>
                                    <button type="button" x-on:click="focusOutlet(o.id)" x-bind:disabled="!! tagging"
                                            class="block w-full px-4 py-3 text-left hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-60 dark:hover:bg-slate-800/60 dark:focus-visible:bg-slate-800/60 dark:focus-visible:ring-blue-500">
                                        <span class="block break-words text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="o.name"></span>
                                        <span class="block text-xs text-slate-500 dark:text-slate-400" x-text="subtitle(o)"></span>
                                        <span class="mt-0.5 block text-xs font-bold">
                                            <span x-bind:class="statusClass(o)" x-text="statusLabel(o)"></span>
                                            <span x-show="! o.is_active" class="font-normal text-red-700 dark:text-red-400">· Nonaktif</span>
                                        </span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                        <p x-show="listTab === 'mapped' && ! loading && ! loadError && mapped.length === 0"
                           class="px-4 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada outlet yang ditandai di peta.</p>

                        {{-- Belum ditandai --}}
                        <ul x-show="listTab === 'unmapped' && ! loadError" class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-for="o in unmapped" :key="o.id">
                                <li class="flex items-start justify-between gap-3 px-4 py-3"
                                    x-bind:class="tagging && tagging.id === o.id ? 'bg-blue-50 dark:bg-blue-500/10' : ''">
                                    <div class="min-w-0">
                                        <p class="break-words text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="o.name"></p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400" x-text="subtitle(o)"></p>
                                        <p class="mt-0.5 text-xs font-bold">
                                            <span x-bind:class="statusClass(o)" x-text="statusLabel(o)"></span>
                                            <span x-show="! o.is_active" class="font-normal text-red-700 dark:text-red-400">· Nonaktif</span>
                                        </p>
                                    </div>
                                    <button type="button" x-on:click="startTagging(o.id)" class="{{ $actionLink }} shrink-0 whitespace-nowrap">Tandai di peta</button>
                                </li>
                            </template>
                        </ul>
                        <p x-show="listTab === 'unmapped' && ! loading && ! loadError && unmapped.length === 0"
                           class="px-4 py-6 text-sm text-slate-500 dark:text-slate-400">Semua outlet sudah ditandai.</p>
                    </div>
                    </div>
                </div>

                {{-- ========================================================
                     Peta
                ======================================================== --}}
                {{-- Mobile: tinggi berhenti di atas bottom nav (x-fit-above-nav, fallback CSS 100dvh). --}}
                <div id="panel-map" role="region" aria-label="Peta"
                     x-bind:class="mobileTab === 'map' ? 'flex' : 'hidden lg:flex'"
                     x-fit-above-nav
                     class="h-[max(360px,calc(100dvh-24rem-env(safe-area-inset-bottom)))] min-h-[360px] min-w-0 flex-col lg:h-auto lg:min-h-0 lg:flex-1">
                    {{-- Bar mode tagging (di atas peta) --}}
                    <div x-cloak x-show="tagging" class="flex shrink-0 flex-wrap items-center justify-between gap-x-4 gap-y-2 bg-blue-900 px-4 py-3 text-white" role="status" aria-live="polite">
                        <div class="min-w-0 text-sm">
                            <p x-show="tagging && tagging.lat === null" x-text="tagging ? `Klik di peta untuk menandai lokasi ${tagging.name}.` : ''"></p>
                            <p x-show="tagging && tagging.lat !== null" class="font-semibold tabular-nums"
                               x-text="tagging && tagging.lat !== null ? `Lat ${tagging.lat.toFixed(7)}, Lng ${tagging.lng.toFixed(7)}` : ''"></p>
                            <p x-show="tagging && tagging.error" x-text="tagging ? tagging.error : ''" role="alert" class="mt-0.5 text-red-200"></p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <button type="button" x-show="tagging && tagging.lat !== null" x-on:click="saveLocation()"
                                    x-bind:disabled="tagging && tagging.saving"
                                    class="inline-flex h-10 items-center rounded-md bg-white px-4 text-sm font-semibold text-blue-900 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-blue-900 disabled:cursor-wait disabled:opacity-70"
                                    x-text="tagging && tagging.saving ? 'Menyimpan...' : 'Simpan lokasi'">Simpan lokasi</button>
                            <button type="button" x-ref="taggingCancel" x-on:click="cancelTagging()"
                                    x-bind:disabled="tagging && tagging.saving"
                                    class="inline-flex h-10 items-center rounded-md border border-white/40 px-4 text-sm font-semibold text-white hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white disabled:opacity-60">Batal</button>
                        </div>
                    </div>

                    <div class="relative min-h-0 flex-1">
                        <div x-ref="map" class="absolute inset-0 z-0" x-bind:class="{ 'map-tagging': !! tagging }"></div>

                        {{-- Memuat / gagal --}}
                        <div x-show="(! ready || loading) && ! loadError"
                             class="pointer-events-none absolute inset-0 z-[1000] flex items-center justify-center bg-white/60 text-sm font-medium text-slate-700 dark:bg-slate-900/60 dark:text-slate-200">
                            Memuat peta...
                        </div>
                        <div x-cloak x-show="loadError" class="absolute inset-0 z-[1000] flex items-center justify-center bg-slate-50 px-6 text-center text-sm text-red-700 dark:bg-slate-900 dark:text-red-400" x-text="loadError"></div>

                        {{-- Tidak ada marker: area tanpa outlet / outlet belum bertitik (peta tetap tampil). --}}
                        <div x-cloak x-show="ready && emptyMessage" role="status"
                             class="pointer-events-none absolute inset-x-0 top-3 z-[1000] flex justify-center px-16">
                            <p class="rounded-md border border-slate-200 bg-white/95 px-3 py-2 text-center text-sm font-medium text-slate-700 shadow-sm dark:border-slate-800 dark:bg-slate-900/95 dark:text-slate-200"
                               x-text="emptyMessage"></p>
                        </div>

                        {{-- Kontrol kanan atas --}}
                        <div class="absolute right-3 top-3 z-[1000] flex flex-col gap-2">
                            <button type="button" class="{{ $mapButton }}" aria-label="Lokasi saya" title="Lokasi saya"
                                    x-on:click="locateMe()" x-bind:disabled="locating || ! ready">
                                <x-icon name="map-pin" />
                            </button>
                            <button type="button" class="{{ $mapButton }}" aria-label="Tampilkan semua outlet" title="Tampilkan semua"
                                    x-on:click="fitAll()" x-bind:disabled="! ready">
                                <x-icon name="arrows-pointing-out" />
                            </button>
                        </div>

                        {{-- Legenda kiri bawah --}}
                        <div class="pointer-events-none absolute bottom-6 left-3 z-[1000] rounded-md border border-slate-200 bg-white/95 px-3 py-2 text-xs shadow-sm dark:border-slate-800 dark:bg-slate-900/95">
                            <ul class="space-y-1">
                                <template x-for="item in legend" :key="item.key">
                                    <li class="flex items-center gap-2 text-slate-700 dark:text-slate-300">
                                        <span class="inline-block h-3 w-3 shrink-0 rounded-full border-2 border-white shadow-sm dark:border-slate-900" x-bind:style="`background-color: ${item.color}`" aria-hidden="true"></span>
                                        <span x-text="item.label"></span>
                                        <span class="ml-auto pl-2 font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="number(item.count)"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>
                </div>
            </section>
        </x-page-overlap>

        {{-- Toast --}}
        <div x-cloak x-show="toast.show"
             x-transition:enter="transition duration-150 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-2 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
             x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             x-bind:role="toast.type === 'error' ? 'alert' : 'status'"
             x-bind:class="toast.type === 'error'
                 ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300'
                 : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300'"
             class="fixed bottom-[max(1.5rem,env(safe-area-inset-bottom))] left-1/2 z-[1100] w-[calc(100%-2rem)] max-w-sm -translate-x-1/2 rounded-lg border px-4 py-3 text-sm font-medium shadow-sm"
             x-text="toast.text"></div>
    </div>
</x-master-layout>
