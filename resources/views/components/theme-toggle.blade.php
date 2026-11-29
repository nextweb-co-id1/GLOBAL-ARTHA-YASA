{{--
    Tombol ikon pengganti tema (terang <-> gelap).
    - Mode terang: ikon bulan (klik = pindah ke gelap).
    - Mode gelap: ikon matahari (klik = pindah ke terang).
    Ikon yang tampil diatur lewat class dark: (mengikuti class "dark" di <html>), jadi sudah
    benar sejak awal halaman dimuat. Label aksesibilitas diatur oleh komponen Alpine
    `themeToggle` (resources/js/theme.js).
    Atribut tambahan (mis. class) dipasang ke pembungkus, ukuran tombol tetap 40x40px.
    variant: "outline" (default; halaman login & navigasi Sales/Logistik) | "ghost" (topbar panel:
    ikon polos tanpa border/bayangan, latar bulat tipis saat hover/focus, ring saat focus-visible).
--}}
@props(['variant' => 'outline'])
@php
    $buttonClass = $variant === 'ghost'
        ? 'relative inline-flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:bg-slate-100 focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white dark:focus-visible:bg-slate-800 dark:focus-visible:ring-blue-500'
        : 'relative inline-flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full border border-slate-200 bg-white text-slate-600 shadow-sm transition-colors hover:bg-slate-50 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:shadow-none dark:hover:bg-slate-800 dark:hover:text-white dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
@endphp
<div {{ $attributes }}>
    <button type="button"
            x-data="themeToggle"
            x-on:click="toggle()"
            x-bind:aria-label="label"
            x-bind:title="label"
            aria-label="Ganti tema tampilan"
            title="Ganti tema tampilan"
            class="{{ $buttonClass }}">
        {{-- Bulan: tampil di mode terang --}}
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
             class="absolute h-5 w-5 rotate-0 scale-100 opacity-100 transition-all duration-200 ease-out motion-reduce:transition-none dark:-rotate-90 dark:scale-75 dark:opacity-0">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
        </svg>

        {{-- Matahari: tampil di mode gelap --}}
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
             class="absolute h-5 w-5 rotate-90 scale-75 opacity-0 transition-all duration-200 ease-out motion-reduce:transition-none dark:rotate-0 dark:scale-100 dark:opacity-100">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41" />
        </svg>
    </button>
</div>
