{{--
    Toggle switch untuk tema (terang <-> gelap).
    - Kiri (matahari): mode terang
    - Kanan (bulan): mode gelap
    Toggle slider bergeser ke posisi yang aktif. Label aksesibilitas diatur oleh komponen Alpine
    `themeToggle` (resources/js/theme.js).
    Atribut tambahan (mis. class) dipasang ke pembungkus.
--}}
<div {{ $attributes }}>
    <button type="button"
            x-data="themeToggle"
            x-on:click="toggle()"
            x-bind:aria-label="label"
            x-bind:title="label"
            aria-label="Ganti tema tampilan"
            title="Ganti tema tampilan"
            class="relative inline-flex h-10 w-[4.5rem] shrink-0 items-center rounded-full border border-slate-200 bg-slate-100 px-1 shadow-sm transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-800 dark:shadow-none dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
        {{-- Icon Matahari (kiri) --}}
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
             class="relative z-10 h-4 w-4 transition-colors dark:text-slate-500"
             :class="document.documentElement.classList.contains('dark') ? 'text-slate-500' : 'text-amber-600'">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41" />
        </svg>

        {{-- Toggle Slider --}}
        <span class="absolute left-0.5 top-0.5 h-9 w-9 rounded-full bg-white shadow-md transition-transform duration-200 ease-out motion-reduce:transition-none dark:translate-x-9 dark:bg-slate-900"
              aria-hidden="true"></span>

        {{-- Icon Bulan (kanan) --}}
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
             class="relative z-10 ml-auto h-4 w-4 transition-colors dark:text-slate-300"
             :class="document.documentElement.classList.contains('dark') ? 'text-slate-300' : 'text-slate-400'">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
        </svg>
    </button>
</div>
