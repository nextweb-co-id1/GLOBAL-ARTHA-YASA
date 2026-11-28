{{--
    Pilih outlet untuk dikunjungi (outlet aktif di area kerja Sales hari ini). Bila izin lokasi diberikan, daftar
    diurutkan dari yang terdekat beserta jaraknya; bila ditolak, urut nama. Cari di browser.
    Variabel: $outlets (array ringan untuk Alpine "visitStart").
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btnPick = 'inline-flex h-11 shrink-0 items-center justify-center rounded-lg bg-blue-800 px-4 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
@endphp

<x-sales-layout title="Mulai Kunjungan" :breadcrumbs="[
    ['label' => 'Kunjungan', 'url' => route('sales.visits.index')],
    ['label' => 'Pilih outlet'],
]" :flash="false">
    <div x-data="visitStart(@js(['outlets' => $outlets]))">
        <x-page-header label="KUNJUNGAN" title="Pilih Outlet" subtitle="Pilih outlet yang sedang Anda kunjungi.">
            <x-slot:actions>
                <x-page-header-button variant="outline" :href="route('sales.visits.index')">Kembali</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap>
            <section aria-label="Daftar outlet" class="{{ $card }}">
                <div class="space-y-2 border-b border-slate-200 p-4 sm:p-5 dark:border-slate-800">
                    <x-input-label for="outlet-q" value="Cari outlet" />
                    <x-text-input id="outlet-q" type="search" class="block h-11 w-full" x-model.debounce.200ms="q" placeholder="Nama, kode, atau alamat..." autocomplete="off" />
                    <p class="text-xs text-slate-500 dark:text-slate-400" aria-live="polite">
                        <span x-show="locating">Mencari lokasi Anda untuk mengurutkan outlet terdekat...</span>
                        <span x-show="! locating && position" x-cloak>Diurutkan dari yang terdekat.</span>
                        <span x-show="! locating && ! position" x-cloak class="text-amber-700 dark:text-amber-400" x-text="(geoError ? geoError + ' ' : '') + 'Diurutkan berdasarkan nama.'"></span>
                    </p>
                </div>

                @if ($outlets->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Belum ada outlet aktif di area kerja Anda hari ini.</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="o in list" x-bind:key="o.id">
                            <li class="flex items-center gap-3 px-4 py-3 sm:px-5">
                                <div class="min-w-0 flex-1">
                                    <p class="break-words font-semibold text-slate-900 dark:text-slate-100">
                                        <span x-text="o.name"></span>
                                        <span class="ml-1 text-xs font-normal text-slate-500 dark:text-slate-400" x-text="o.code"></span>
                                    </p>
                                    <p class="truncate text-xs text-slate-500 dark:text-slate-400" x-show="o.address" x-text="o.address"></p>
                                    <p class="mt-0.5 flex flex-wrap gap-x-3 text-xs">
                                        <span class="font-bold" x-bind:class="o.statusClass" x-text="o.statusLabel"></span>
                                        <span class="font-semibold tabular-nums text-slate-700 dark:text-slate-300" x-show="o.distance !== null" x-text="formatDistance(o.distance)"></span>
                                        <span class="text-amber-700 dark:text-amber-400" x-show="o.lat === null">Tanpa titik lokasi</span>
                                        <span class="font-medium text-blue-700 dark:text-blue-400" x-show="o.planned">Ada task hari ini</span>
                                    </p>
                                </div>
                                <a x-bind:href="o.url" class="{{ $btnPick }}" x-bind:aria-label="'Pilih ' + o.name">Pilih</a>
                            </li>
                        </template>
                        <li x-show="list.length === 0" x-cloak class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Tidak ada outlet yang cocok.</li>
                    </ul>
                @endif
            </section>
        </x-page-overlap>
    </div>
</x-sales-layout>
