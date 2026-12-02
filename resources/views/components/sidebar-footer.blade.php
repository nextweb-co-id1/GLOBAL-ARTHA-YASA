{{--
    Footer sidebar: avatar inisial + nama + jabatan pengguna, tombol Keluar.
    Rapi saat collapsed (avatar & ikon Keluar berukuran sama dengan ikon menu, tooltip saat hover).

    Props:
      - profileUrl: URL halaman profil (atau null jika belum ada halaman profil)
--}}
@props(['profileUrl'])

@php
    $user = auth()->user();
    if (! $user) return; // Guard: tidak render bila tidak ada user login

    $name = $user->name ?? 'Pengguna';
    $title = $user->position ?: match ($user->role) {
        'master' => 'Master',
        'asm' => 'Area Sales Manager',
        'sales' => 'Sales',
        'logistik' => 'Logistik',
        default => 'Pengguna',
    };

    // Avatar inisial: ambil huruf pertama dari setiap kata di nama (max 2 huruf)
    $initials = collect(explode(' ', $name))
        ->take(2)
        ->map(fn($word) => mb_strtoupper(mb_substr($word, 0, 1)))
        ->join('');
    if (empty($initials)) $initials = '?';

    // Teks yang memudar saat collapsed (sama seperti menu)
    $fadeText = 'whitespace-nowrap transition-opacity duration-150 delay-100 motion-reduce:transition-none lg:[.sidebar-collapsed_&]:opacity-0 lg:[.sidebar-collapsed_&]:duration-75 lg:[.sidebar-collapsed_&]:delay-0';

    // Tooltip (hanya muncul saat sidebar collapsed)
    $tooltip = 'x-on:mouseenter="showTip($el)" x-on:mouseleave="hideTip()" x-on:focus="showTip($el)" x-on:blur="hideTip()"';

    // Truncate dengan title untuk tooltip built-in browser
    $nameTitle = mb_strlen($name) > 20 ? $name : '';
    $titleTitle = mb_strlen($title) > 20 ? $title : '';
@endphp

<div class="shrink-0 border-t border-slate-200 py-4 pl-4 pr-[9px] dark:border-slate-800">
    <div class="space-y-1">
        {{-- Profil: avatar + nama + jabatan (pola SAMA PERSIS dengan menu items) --}}
        @if ($profileUrl)
            <a href="{{ $profileUrl }}"
               aria-label="Profil: {{ $name }}, {{ $title }}"
               {!! $tooltip !!}
               class="flex h-10 items-center gap-3 overflow-hidden rounded-md px-[10px] text-sm text-slate-700 transition-colors hover:bg-slate-50 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 lg:[.sidebar-collapsed_&]:w-10 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white dark:focus-visible:ring-blue-500">
                {{-- Avatar inisial (shrink-0 seperti ikon menu) --}}
                <span class="shrink-0">
                    <div class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-700 text-[11px] font-semibold text-white dark:bg-blue-600"
                         aria-hidden="true">
                        {{ $initials }}
                    </div>
                </span>

                {{-- Nama + jabatan (hilang saat collapsed, sama seperti teks menu) --}}
                <div class="{{ $fadeText }} min-w-0 flex-1 leading-tight">
                    <p class="truncate text-sm font-medium" @if ($nameTitle) title="{{ $nameTitle }}" @endif>
                        {{ $name }}
                    </p>
                    <p class="truncate text-xs text-slate-500 dark:text-slate-400" @if ($titleTitle) title="{{ $titleTitle }}" @endif>
                        {{ $title }}
                    </p>
                </div>
            </a>
        @else
            <div class="flex h-10 items-center gap-3 overflow-hidden px-[10px] text-sm lg:[.sidebar-collapsed_&]:w-10">
                {{-- Avatar inisial --}}
                <span class="shrink-0">
                    <div class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-700 text-[11px] font-semibold text-white dark:bg-blue-600"
                         aria-hidden="true">
                        {{ $initials }}
                    </div>
                </span>

                {{-- Nama + jabatan (hilang saat collapsed) --}}
                <div class="{{ $fadeText }} min-w-0 flex-1 leading-tight text-slate-700 dark:text-slate-300">
                    <p class="truncate text-sm font-medium" @if ($nameTitle) title="{{ $nameTitle }}" @endif>
                        {{ $name }}
                    </p>
                    <p class="truncate text-xs text-slate-500 dark:text-slate-400" @if ($titleTitle) title="{{ $titleTitle }}" @endif>
                        {{ $title }}
                    </p>
                </div>
            </div>
        @endif

        {{-- Tombol Keluar (pola SAMA PERSIS dengan menu items, tapi warna merah) --}}
        <button type="button"
                aria-label="Keluar"
                aria-haspopup="dialog"
                {!! $tooltip !!}
                x-on:click="hideTip(); $dispatch('open-logout-modal', { trigger: $el })"
                class="flex h-10 w-full items-center gap-3 overflow-hidden rounded-md px-[10px] text-sm font-medium text-red-700 transition-colors hover:bg-red-50 hover:text-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-red-600 lg:[.sidebar-collapsed_&]:w-10 dark:text-red-400 dark:hover:bg-red-950 dark:hover:text-red-300 dark:focus-visible:ring-red-400">
            <x-icon name="arrow-left-on-rectangle" class="shrink-0" />
            <span class="{{ $fadeText }}">Keluar</span>
        </button>
    </div>
</div>
