{{--
    Bar mobile/tablet (di bawah lg) Tagging Map master: tab Peta | Daftar + tombol "Filter".
    Dipakai halaman Outlet & Sharelive (komponen Alpine: mobileTab, showFilters, activeFilterCount).

    Variabel: $mapPanel, $listPanel, $filterPanel (id elemen), $mobileTab (kelas tombol tab).
--}}
<div class="mb-3 flex items-stretch gap-2 lg:hidden">
    <div class="grid min-w-0 flex-1 grid-cols-2 gap-1 rounded-lg border border-slate-200 bg-white p-1 shadow-sm dark:border-slate-800 dark:bg-slate-900"
         role="tablist" aria-label="Tampilan">
        <button type="button" role="tab" aria-controls="{{ $mapPanel }}"
                x-bind:aria-selected="(mobileTab === 'map').toString()"
                x-on:click="mobileTab = 'map'"
                x-bind:class="mobileTab === 'map' ? 'bg-blue-800 text-white dark:bg-blue-600' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'"
                class="{{ $mobileTab }}">Peta</button>
        <button type="button" role="tab" aria-controls="{{ $listPanel }}"
                x-bind:aria-selected="(mobileTab === 'list').toString()"
                x-on:click="mobileTab = 'list'"
                x-bind:class="mobileTab === 'list' ? 'bg-blue-800 text-white dark:bg-blue-600' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'"
                class="{{ $mobileTab }}">Daftar</button>
    </div>
    <button type="button" x-on:click="showFilters = ! showFilters"
            aria-controls="{{ $filterPanel }}" x-bind:aria-expanded="showFilters.toString()"
            x-bind:class="showFilters ? 'border-blue-700 bg-blue-50 text-blue-900 dark:border-blue-500 dark:bg-blue-500/10 dark:text-blue-200' : 'border-slate-200 bg-white text-slate-900 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800'"
            class="inline-flex shrink-0 items-center gap-2 rounded-lg border px-4 text-sm font-semibold shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:focus-visible:ring-blue-500">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
        </svg>
        <span>Filter</span>
        <span x-cloak x-show="activeFilterCount > 0" class="tabular-nums" x-text="`(${activeFilterCount})`"></span>
    </button>
</div>
