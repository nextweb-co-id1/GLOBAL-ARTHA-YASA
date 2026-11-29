{{--
    Footer sidebar desktop (semua panel: master, ASM, ...): baris profil + tombol Keluar.

    Geometri sama dengan item menu di atasnya, supaya ikon segaris saat sidebar diciutkan (72px):
    - kontainer pl-4 pr-[15px] (menu: pl-4 pr-[9px] + 6px scrollbar-gutter) -> lebar isi sama;
    - tiap baris h-10, rounded-md, px tetap; saat diciutkan lebarnya w-10 (40px) -> pusat di x=36px;
    - ikon/avatar tidak pernah bergeser (rata kiri, padding tetap), hanya teks yang memudar
      ($fadeText) dan terpotong rapi oleh overflow-hidden -> tidak ada teks yang "melompat";
    - tanpa border/kotak tambahan; pemisah atas sama dengan garis pemisah grup menu.
    Saat diciutkan keduanya memakai tooltip menu ($tooltip; teks dari data-tip / aria-label).

    Butuh: $panel (profileRoute, profileActive), $fadeText, $tooltip.
--}}
@php
    $user = auth()->user();
    $userName = $user?->name ?? 'Pengguna';
    // Jabatan bila diisi (mis. "Supervisor Area"), selain itu label role ("ASM", "Master").
    $userRole = filled($user?->position) ? $user->position : ($user?->roleLabel() ?? $panel['root']);
    $initial = mb_strtoupper(mb_substr(trim($userName), 0, 1)) ?: 'U';
    $onProfile = request()->routeIs($panel['profileActive']);
@endphp

<div class="shrink-0 space-y-1 border-t border-slate-200 py-3 pl-4 pr-[15px] dark:border-slate-800" data-testid="sidebar-footer">
    {{-- Profil: avatar 28px (lingkaran) di tengah area 40x40, sejajar ikon menu. --}}
    <a href="{{ route($panel['profileRoute']) }}"
       aria-label="Profil: {{ $userName }} ({{ $userRole }})" data-tip="{{ $userName }}"
       @if ($onProfile) aria-current="page" @endif
       {!! $tooltip !!}
       @class([
           'flex h-10 items-center gap-2 overflow-hidden rounded-md px-[6px] transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 lg:[.sidebar-collapsed_&]:w-10 dark:focus-visible:ring-blue-500',
           'bg-blue-50 dark:bg-blue-500/10' => $onProfile,
           'hover:bg-slate-50 dark:hover:bg-slate-800' => ! $onProfile,
       ])>
        <span class="inline-flex size-7 shrink-0 select-none items-center justify-center rounded-full bg-blue-700 text-xs font-semibold text-white dark:bg-blue-500 dark:text-slate-950" aria-hidden="true">{{ $initial }}</span>
        <span class="{{ $fadeText }} min-w-0 flex-1 leading-tight" aria-hidden="true">
            <span @class(['block truncate text-sm font-medium', 'text-blue-800 dark:text-blue-400' => $onProfile, 'text-slate-900 dark:text-slate-100' => ! $onProfile])>{{ $userName }}</span>
            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $userRole }}</span>
        </span>
    </a>

    {{-- Keluar: membuka konfirmasi <x-logout-modal>. Ikon merah 20px di posisi yang sama dengan ikon menu. --}}
    <button type="button" aria-label="Keluar" aria-haspopup="dialog" {!! $tooltip !!}
            x-on:click="hideTip(); $dispatch('open-logout-modal', { trigger: $el })"
            class="flex h-10 w-full items-center gap-3 overflow-hidden rounded-md px-[10px] text-sm font-medium text-red-700 transition-colors hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-red-600 lg:[.sidebar-collapsed_&]:w-10 dark:text-red-400 dark:hover:bg-red-950/60 dark:focus-visible:ring-red-400">
        <x-icon name="arrow-left-on-rectangle" />
        <span class="{{ $fadeText }}">Keluar</span>
    </button>
</div>
