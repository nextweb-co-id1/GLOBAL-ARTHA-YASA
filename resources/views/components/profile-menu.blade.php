{{--
    Menu profil di topbar panel (master, ASM, ...): tombol ikon polos -> dropdown kecil berisi
    identitas pengguna, "Profil Saya", dan "Keluar" (membuka <x-logout-modal>).

    Pola dasar sama dengan <x-dropdown> (Breeze): x-data open, click.outside, transisi skala,
    panel absolute z-50 mt-2 rata kanan. Ditambah aksesibilitas pola menu-button:
    - tombol: aria-haspopup="menu", aria-expanded, aria-controls;
    - Enter/Spasi/klik membuka & memfokus item pertama; Panah bawah/atas membuka ke item pertama/terakhir;
    - di dalam menu: Panah bawah/atas berputar, Home/End, Esc menutup & fokus kembali ke tombol,
      Tab menutup (fokus lanjut normal); klik di luar menutup; pindah halaman (pageshow/bfcache) menutup.

    Props: profileRoute (nama route profil), profileActive (pola route aktif profil).
--}}
@props(['profileRoute', 'profileActive'])
@php
    $user = auth()->user();
    $userName = $user?->name ?? 'Pengguna';
    // Jabatan bila diisi, selain itu nama role lengkap (mis. "Area Sales Manager").
    $userRole = filled($user?->position) ? $user->position : ($user?->roleName() ?? '');
    $initial = mb_strtoupper(mb_substr(trim($userName), 0, 1)) ?: 'U';
    $onProfile = request()->routeIs($profileActive);
    $item = 'flex h-10 w-full items-center gap-3 px-4 text-left text-sm transition-colors focus:outline-none';
@endphp

<div {{ $attributes->merge(['class' => 'relative']) }}
     x-data="{
         open: false,
         items() { return [...this.$refs.menu.querySelectorAll('[role=menuitem]')]; },
         openMenu(at = 'first') {
             this.open = true;
             this.$nextTick(() => {
                 const items = this.items();
                 (at === 'last' ? items[items.length - 1] : items[0])?.focus();
             });
         },
         close(restoreFocus = true) {
             if (! this.open) return;
             this.open = false;
             if (restoreFocus) this.$refs.button.focus();
         },
         toggle() { this.open ? this.close() : this.openMenu(); },
         move(step) {
             const items = this.items();
             if (! items.length) return;
             const i = items.indexOf(document.activeElement);
             items[(i + step + items.length) % items.length].focus();
         },
         edge(last) { const items = this.items(); (last ? items[items.length - 1] : items[0])?.focus(); },
     }"
     x-on:click.outside="close(false)"
     x-on:keydown.escape.stop="close()"
     x-on:pageshow.window="open = false"
     data-testid="profile-menu">
    <button type="button" x-ref="button"
            aria-label="Menu profil" title="Menu profil"
            aria-haspopup="menu" aria-controls="profile-menu-list" aria-expanded="false"
            x-bind:aria-expanded="open.toString()"
            x-on:click="toggle()"
            x-on:keydown.arrow-down.prevent="openMenu('first')"
            x-on:keydown.arrow-up.prevent="openMenu('last')"
            @class([
                'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full transition-colors hover:bg-slate-100 focus:outline-none focus-visible:bg-slate-100 focus-visible:ring-2 focus-visible:ring-blue-700 lg:h-10 lg:w-10 dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800 dark:focus-visible:ring-blue-500',
                'text-blue-800 dark:text-blue-400' => $onProfile,
                'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white' => ! $onProfile,
            ])
            x-bind:class="open && 'bg-slate-100 dark:bg-slate-800'">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="h-5 w-5">
            <circle cx="12" cy="8" r="4" />
            <path d="M4 20c0-3.6 3.6-6 8-6s8 2.4 8 6" />
        </svg>
    </button>

    <div x-cloak x-show="open" x-ref="menu" id="profile-menu-list" role="menu" aria-label="Menu profil"
         x-on:keydown.arrow-down.prevent="move(1)"
         x-on:keydown.arrow-up.prevent="move(-1)"
         x-on:keydown.home.prevent="edge(false)"
         x-on:keydown.end.prevent="edge(true)"
         x-on:keydown.tab="close(false)"
         x-transition:enter="transition ease-out duration-150 motion-reduce:transition-none"
         x-transition:enter-start="scale-95 opacity-0"
         x-transition:enter-end="scale-100 opacity-100"
         x-transition:leave="transition ease-in duration-75 motion-reduce:transition-none"
         x-transition:leave-start="scale-100 opacity-100"
         x-transition:leave-end="scale-95 opacity-0"
         class="absolute right-0 z-50 mt-2 w-64 max-w-[calc(100vw-2rem)] origin-top-right overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-800 dark:bg-slate-900">
        {{-- Identitas (bukan item menu) --}}
        <div class="flex items-center gap-3 border-b border-slate-200 px-4 pb-3 pt-2 dark:border-slate-800" role="none">
            <span class="inline-flex size-9 shrink-0 select-none items-center justify-center rounded-full bg-blue-700 text-sm font-semibold text-white dark:bg-blue-500 dark:text-slate-950" aria-hidden="true">{{ $initial }}</span>
            <div class="min-w-0 leading-tight">
                <p class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $userName }}</p>
                @if (filled($userRole))
                    <p class="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{{ $userRole }}</p>
                @endif
            </div>
        </div>

        <div class="py-1" role="none">
            <a href="{{ route($profileRoute) }}" role="menuitem" tabindex="-1"
               @if ($onProfile) aria-current="page" @endif
               @class([
                   $item,
                   'font-semibold text-blue-800 dark:text-blue-400' => $onProfile,
                   'text-slate-700 dark:text-slate-200' => ! $onProfile,
                   'hover:bg-slate-50 focus:bg-slate-100 dark:hover:bg-slate-800 dark:focus:bg-slate-800',
               ])>
                <x-icon name="user-circle" class="h-5 w-5 shrink-0" />
                Profil Saya
            </a>
            <button type="button" role="menuitem" tabindex="-1" aria-haspopup="dialog"
                    x-on:click="close(false); $dispatch('open-logout-modal', { trigger: $refs.button })"
                    class="{{ $item }} font-medium text-red-700 hover:bg-red-50 focus:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/60 dark:focus:bg-red-950/60">
                <x-icon name="arrow-left-on-rectangle" class="h-5 w-5 shrink-0" />
                Keluar
            </button>
        </div>
    </div>
</div>
