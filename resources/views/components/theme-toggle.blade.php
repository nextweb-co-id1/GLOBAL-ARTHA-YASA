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
            class="relative inline-flex h-10 w-20 shrink-0 items-center rounded-full border border-slate-200 bg-white p-0.5 shadow-sm transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-9 lg:w-[4.5rem] dark:border-slate-700 dark:bg-slate-900 dark:shadow-none dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
        
        {{-- Toggle Slider (bergerak dari kiri ke kanan) --}}
        <span class="pointer-events-none absolute left-0.5 top-0.5 h-9 w-9 rounded-full bg-slate-100 shadow-sm ring-1 ring-slate-900/5 transition-transform duration-200 ease-out motion-reduce:transition-none dark:translate-x-10 dark:bg-slate-800 dark:ring-slate-100/10 lg:h-8 lg:w-8 lg:dark:translate-x-9"
              aria-hidden="true"></span>

        {{-- Icons container with proper spacing --}}
        <span class="relative z-10 flex h-full w-full items-center justify-between px-1">
            {{-- Icon Matahari (kiri) - aktif saat light mode --}}
            <span class="flex h-9 w-9 shrink-0 items-center justify-center transition-colors duration-200 lg:h-8 lg:w-8"
                  :class="document.documentElement.classList.contains('dark') ? 'text-slate-500 dark:text-slate-500' : 'text-amber-500'"
                  aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 lg:h-3.5 lg:w-3.5">
                    <circle cx="12" cy="12" r="4" />
                    <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41" />
                </svg>
            </span>

            {{-- Icon Bulan (kanan) - aktif saat dark mode --}}
            <span class="flex h-9 w-9 shrink-0 items-center justify-center transition-colors duration-200 lg:h-8 lg:w-8"
                  :class="document.documentElement.classList.contains('dark') ? 'text-blue-400 dark:text-blue-400' : 'text-slate-400'"
                  aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 lg:h-3.5 lg:w-3.5">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
                </svg>
            </span>
        </span>
    </button>
</div>
