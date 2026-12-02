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

<div class="shrink-0 border-t border-slate-200 py-4 pl-4 pr-[9px] transition-[padding] duration-200 ease-out motion-reduce:transition-none lg:[.sidebar-collapsed_&]:py-3 dark:border-slate-800">
    {{-- Profil: avatar + nama + jabatan (collapsed: hanya avatar bulat, sama seperti ikon menu) --}}
    @if ($profileUrl)
        <a href="{{ $profileUrl }}"
           aria-label="Profil: {{ $name }}, {{ $title }}"
           {!! $tooltip !!}
           class="flex h-10 items-center gap-3 overflow-hidden rounded-md px-[10px] text-sm transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 lg:[.sidebar-collapsed_&]:w-10 lg:[.sidebar-collapsed_&]:justify-center lg:[.sidebar-collapsed_&]:px-0 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500">
            {{-- Avatar inisial --}}
            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-700 text-sm font-semibold text-white dark:bg-blue-600"
                 aria-hidden="true">
                {{ $initials }}
            </div>

            {{-- Nama + jabatan (hilang saat collapsed) --}}
            <div class="{{ $fadeText }} min-w-0 flex-1 leading-tight">
                <p class="truncate font-medium text-slate-900 dark:text-slate-100" @if ($nameTitle) title="{{ $nameTitle }}" @endif>
                    {{ $name }}
                </p>
                <p class="truncate text-xs text-slate-500 dark:text-slate-400" @if ($titleTitle) title="{{ $titleTitle }}" @endif>
                    {{ $title }}
                </p>
            </div>
        </a>
    @else
        <div class="flex h-10 items-center gap-3 overflow-hidden px-[10px] lg:[.sidebar-collapsed_&]:justify-center lg:[.sidebar-collapsed_&]:px-0">
            {{-- Avatar inisial --}}
            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-700 text-sm font-semibold text-white dark:bg-blue-600"
                 aria-hidden="true">
                {{ $initials }}
            </div>

            {{-- Nama + jabatan (hilang saat collapsed) --}}
            <div class="{{ $fadeText }} min-w-0 flex-1 leading-tight">
                <p class="truncate font-medium text-slate-900 dark:text-slate-100" @if ($nameTitle) title="{{ $nameTitle }}" @endif>
                    {{ $name }}
                </p>
                <p class="truncate text-xs text-slate-500 dark:text-slate-400" @if ($titleTitle) title="{{ $titleTitle }}" @endif>
                    {{ $title }}
                </p>
            </div>
        </div>
    @endif

    {{-- Tombol Keluar (collapsed: hanya ikon bulat seperti ikon menu, tanpa border kotak) --}}
    <button type="button"
            aria-label="Keluar"
            aria-haspopup="dialog"
            {!! $tooltip !!}
            x-on:click="hideTip(); $dispatch('open-logout-modal', { trigger: $el })"
            class="mt-1 flex h-10 w-full items-center gap-3 overflow-hidden rounded-md border border-slate-200 bg-white px-[10px] text-sm font-medium text-red-700 transition-colors hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-2 lg:[.sidebar-collapsed_&]:w-10 lg:[.sidebar-collapsed_&]:justify-center lg:[.sidebar-collapsed_&]:border-0 lg:[.sidebar-collapsed_&]:bg-transparent lg:[.sidebar-collapsed_&]:px-0 lg:[.sidebar-collapsed_&]:hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950 dark:focus-visible:ring-red-400 dark:focus-visible:ring-offset-slate-900 dark:lg:[.sidebar-collapsed_&]:bg-transparent dark:lg:[.sidebar-collapsed_&]:hover:bg-slate-800">
        <x-icon name="arrow-left-on-rectangle" class="shrink-0" />
        <span class="{{ $fadeText }}">Keluar</span>
    </button>
</div>
