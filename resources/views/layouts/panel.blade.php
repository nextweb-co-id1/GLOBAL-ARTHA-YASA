{{--
    Layout dasar panel (master, ASM, ...): sidebar (collapse + hamburger), top bar, bottom nav pill +
    sheet "Lainnya" (mobile), konfirmasi keluar, tombol kembali ke atas, tema & anti-kedip sidebar.
    Dipakai lewat pembungkus tipis: layouts/master.blade.php, layouts/asm.blade.php.

    $panel:
      label         : teks di bawah nama aplikasi, mis. "Panel Master"
      root          : awal breadcrumb, mis. "Master"
      menu          : App\Support\PanelMenu (config/menus/{panel}.php)
      counts        : angka badge per kunci, mis. ['approvals' => 3, 'messages' => 1] (kunci tak ada = 0)
      pollUrl       : URL JSON {count} untuk angka 'messages' (polling 60 detik), atau null
      dots          : penanda titik hijau per kunci item 'dot', mis. ['activeVisit' => true] (opsional)
      profileRoute  : route halaman profil (ikon profil di top bar)
      profileActive : pola route aktif profil
    Plus variabel komponen layout: $title, $breadcrumbs, $flash, $today, $slot.
--}}
@php
    use App\Support\PanelMenu;

    /** @var PanelMenu $menu */
    $menu = $panel['menu'];

    // Menu dari SATU sumber (config/menus/*): sidebar desktop, bottom nav & sheet mobile.
    $menuGroups = $menu->groups();

    // Angka pada menu (dari view composer per panel). Kunci yang tidak dikirim = 0.
    $menuCounts = array_map('intval', $panel['counts'] ?? []);
    $pollUrl = $panel['pollUrl'] ?? null;
    $menuDots = array_map('boolval', $panel['dots'] ?? []);

    // Komponen angka badge (Alpine "menuCounts", resources/js/menu-counts.js) hanya dipasang bila
    // ada menu tampil yang memakai angka atau ada URL polling. Panel tanpa badge (mis. ASM saat ini)
    // tidak memasang x-data / interval apa pun.
    $usesCounts = $pollUrl !== null || collect($menuGroups)
        ->flatMap(fn (array $group) => $group['items'])
        ->merge($menu->bottomItems())
        ->contains(fn (array $item) => isset($item['count']));

    // Teks di sidebar yang memudar saat sidebar desktop diciutkan (tidak terpotong setengah:
    // memudar cepat saat menyempit, muncul setelah lebar hampir penuh saat melebar).
    $fadeText = 'whitespace-nowrap transition-opacity duration-150 delay-100 motion-reduce:transition-none lg:[.sidebar-collapsed_&]:opacity-0 lg:[.sidebar-collapsed_&]:duration-75 lg:[.sidebar-collapsed_&]:delay-0';

    // Tooltip untuk item sidebar (hanya muncul saat sidebar desktop diciutkan).
    $tooltip = 'x-on:mouseenter="showTip($el)" x-on:mouseleave="hideTip()" x-on:focus="showTip($el)" x-on:blur="hideTip()"';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title }} · {{ $appBrand['name'] }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        <x-theme-script />
        <x-gps-dummy />

        {{-- Status sidebar desktop (diciutkan/tidak) dipasang sebelum CSS dimuat, supaya tidak berkedip. --}}
        <script>
            try {
                if (window.localStorage.getItem('sidebar-collapsed') === '1') {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
            } catch (e) {}
        </script>

        <style>[x-cloak] { display: none !important; }</style>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-slate-50 font-['Inter',ui-sans-serif,system-ui,sans-serif] text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100"
          x-data="{
              collapsed: document.documentElement.classList.contains('sidebar-collapsed'), {{-- desktop --}}
              desktop: window.matchMedia('(min-width: 1024px)').matches,
              tip: { show: false, text: '', x: 0, y: 0 },

              {{-- Sheet 'Lainnya' (mobile) --}}
              sheet: false,
              dragStart: null,
              dragY: 0,
              {{-- Keyboard HP terbuka (fokus di kolom isian): bottom nav disembunyikan. --}}
              typing: false,

              get menuLabel() { return this.collapsed ? 'Perluas menu' : 'Ciutkan menu'; },

              readCollapsed() {
                  try { return window.localStorage.getItem('sidebar-collapsed') === '1'; } catch (e) { return this.collapsed; }
              },
              setCollapsed(value) {
                  this.collapsed = value;
                  this.hideTip();
                  document.documentElement.classList.toggle('sidebar-collapsed', value);
                  try { window.localStorage.setItem('sidebar-collapsed', value ? '1' : '0'); } catch (e) {}
              },
              toggleMenu() {
                  if (this.desktop) this.setCollapsed(! this.collapsed);
              },
              showTip(el) {
                  if (! this.desktop || ! this.collapsed) return;
                  const r = el.getBoundingClientRect();
                  const sidebar = this.$refs.sidebar?.getBoundingClientRect();
                  if (! sidebar) return;
                  this.tip = { show: true, text: el.getAttribute('aria-label'), x: sidebar.right + 8, y: r.top + r.height / 2 };
              },
              hideTip() { this.tip.show = false; },
              onShortcut(event) {
                  {{-- Ctrl + B (atau Cmd + B), kecuali saat mengetik di kolom isian. --}}
                  if (! (event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || event.key.toLowerCase() !== 'b') return;
                  if (event.target.closest('input, textarea, select, [contenteditable]:not([contenteditable=false])')) return;
                  event.preventDefault();
                  this.toggleMenu();
              },

              openSheet() {
                  this.sheet = true;
                  this.dragY = 0;
                  document.documentElement.classList.add('overflow-hidden');
                  this.$focusDialog(() => this.$refs.sheet);
              },
              closeSheet(restoreFocus = true) {
                  if (! this.sheet) return;
                  this.sheet = false;
                  this.dragY = 0;
                  this.dragStart = null;
                  document.documentElement.classList.remove('overflow-hidden');
                  if (restoreFocus) this.$focusSafely(() => this.$refs.moreButton);
              },
              trapSheet(e) {
                  if (! this.$refs.sheet) return;
                  const items = [...this.$refs.sheet.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex=\'-1\'])')]
                      .filter(el => el.offsetParent !== null);
                  if (! items.length) return;
                  const first = items[0], last = items[items.length - 1];
                  if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                  else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
              },
              {{-- Geser ke bawah pada garis pegangan untuk menutup (sederhana). --}}
              onDragStart(e) { this.dragStart = e.touches?.[0]?.clientY ?? null; },
              onDragMove(e) {
                  if (this.dragStart === null) return;
                  this.dragY = Math.max(0, (e.touches?.[0]?.clientY ?? this.dragStart) - this.dragStart);
              },
              onDragEnd() {
                  if (this.dragStart === null) return;
                  const close = this.dragY > 80;
                  this.dragStart = null;
                  this.dragY = 0;
                  if (close) this.closeSheet();
              },

              isTextField(el) {
                  return !! el && typeof el.matches === 'function' && el.matches('textarea, select, [contenteditable]:not([contenteditable=false]), input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]):not([type=reset]):not([type=file]):not([type=range]):not([type=color]):not([type=hidden])');
              },
          }"
          x-init="
              window.matchMedia('(min-width: 1024px)').addEventListener('change', e => {
                  desktop = e.matches;
                  hideTip();
                  if (e.matches) {
                      closeSheet(false);
                      collapsed = readCollapsed();
                      document.documentElement.classList.toggle('sidebar-collapsed', collapsed);
                  }
              });
          "
          x-on:focusin="typing = isTextField($event.target)"
          x-on:focusout="setTimeout(() => { typing = isTextField(document.activeElement); }, 0)"
          x-on:keydown.escape.window="closeSheet(); hideTip()"
          x-on:keydown.window="onShortcut($event)">

        @if ($usesCounts)
        {{-- Angka badge bersama sidebar & bottom nav: counts, short(); polling hanya bila pollUrl ada. --}}
        <div x-data="menuCounts(@js($menuCounts), @js($pollUrl))" class="contents" data-testid="menu-counts">
        @endif

        {{--
            Sidebar (desktop saja; di bawah lg navigasi lewat bottom nav).
            - Tetap, 248px. Saat class "sidebar-collapsed" ada di <html>, menyempit ke 72px (hanya ikon).
              Ikon tidak bergeser saat transisi: padding diatur supaya ikon selalu di tengah lebar 72px.
            - Kolom flex: header & footer tetap; hanya daftar menu (flex-1 min-h-0) yang scroll.
              overflow-x hidden: teks terpotong rapi saat menyempit, tanpa scroll horizontal.
            - Tooltip menu (position fixed) dirender di luar sidebar, jadi tidak terpotong.
        --}}
        <aside id="master-sidebar" x-ref="sidebar"
               aria-label="Menu utama"
               class="fixed inset-y-0 left-0 z-40 hidden w-[248px] flex-col overflow-hidden border-r border-slate-200 bg-white transition-[width] duration-200 ease-out motion-reduce:transition-none lg:flex lg:[.sidebar-collapsed_&]:w-[72px] dark:border-slate-800 dark:bg-slate-900">

            {{-- Identitas (dari pengaturan): logo, atau inisial otomatis dari nama aplikasi.
                 Saat diciutkan hanya logo/inisial (otomatis di tengah 72px). --}}
            <div class="flex h-16 shrink-0 items-center gap-3 overflow-hidden border-b border-slate-200 px-5 dark:border-slate-800">
                <x-app-mark />
                <div class="{{ $fadeText }} min-w-0 leading-tight">
                    <p class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $appBrand['name'] }}</p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $panel['label'] }}</p>
                </div>
            </div>

            {{-- Menu: satu-satunya bagian yang scroll. Scrollbar tipis, tampil saat hover (.sidebar-scroll
                 di app.css). scrollbar-gutter stable memakan 6px di kanan, jadi pr 9px (bukan 15px) supaya
                 lebar item tetap sama. Kiri 16px: ikon selalu di tengah 72px saat diciutkan. --}}
            <nav class="sidebar-scroll min-h-0 flex-1 overflow-y-auto overflow-x-hidden py-4 pl-4 pr-[9px] lg:[.sidebar-collapsed_&]:py-3" aria-label="Navigasi master" x-on:scroll="hideTip()">
                @foreach ($menuGroups as $group)
                    @if ($group['label'])
                        {{-- Label grup; saat diciutkan diganti garis pemisah tipis dengan jarak 8px di atas & bawah
                             (tinggi 17px), supaya seluruh menu muat tanpa scroll mulai tinggi layar 768px. --}}
                        <div class="relative mt-3 h-9 overflow-hidden transition-[height,margin] duration-200 ease-out motion-reduce:transition-none lg:[.sidebar-collapsed_&]:mt-0 lg:[.sidebar-collapsed_&]:h-[17px]">
                            <p class="{{ $fadeText }} absolute bottom-2 left-[10px] text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400">{{ $group['label'] }}</p>
                            <div class="absolute inset-x-0 top-1/2 border-t border-slate-200 opacity-0 transition-opacity duration-150 motion-reduce:transition-none lg:[.sidebar-collapsed_&]:opacity-100 dark:border-slate-800" aria-hidden="true"></div>
                        </div>
                    @endif
                    <ul class="space-y-1">
                        @foreach ($group['items'] as $item)
                            @php
                                $active = PanelMenu::isActive($item);
                                $countKey = $item['count'] ?? null;
                                $count = $countKey ? ($menuCounts[$countKey] ?? 0) : 0;
                                $countLabel = $item['countLabel'] ?? 'menunggu';
                                // Angka diperbarui polling (state bersama "counts"), hanya bila route polling ada.
                                $live = isset($item['poll']) && \Illuminate\Support\Facades\Route::has($item['poll']);
                                $dot = isset($item['dot']) && ($menuDots[$item['dot']] ?? false);
                            @endphp
                            <li>
                                <a href="{{ route($item['route']) }}"
                                   aria-label="{{ $item['label'] }}{{ $count > 0 ? ' ('.$count.' '.$countLabel.')' : '' }}"
                                   @if ($live)
                                       x-bind:aria-label="@js($item['label']) + (counts.{{ $countKey }} > 0 ? ' (' + counts.{{ $countKey }} + ' ' + @js($countLabel) + ')' : '')"
                                   @endif
                                   @if ($active) aria-current="page" @endif
                                   {!! $tooltip !!}
                                   @class([
                                       'relative flex h-10 items-center gap-3 overflow-hidden rounded-md px-[10px] text-sm transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 lg:[.sidebar-collapsed_&]:w-10 dark:focus-visible:ring-blue-500',
                                       'bg-blue-50 font-semibold text-blue-800 dark:bg-blue-500/10 dark:text-blue-400' => $active,
                                       'text-slate-700 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' => ! $active,
                                   ])>
                                    {{-- Saat sidebar diciutkan: titik merah kecil di pojok ikon bila ada yang menunggu. --}}
                                    <span class="relative inline-flex shrink-0">
                                        <x-icon :name="$item['icon']" />
                                        @if ($live)
                                            <span x-show="counts.{{ $countKey }} > 0" @if ($count === 0) style="display: none" @endif class="absolute -right-1 -top-1 hidden h-2 w-2 rounded-full bg-red-600 ring-2 ring-white lg:[.sidebar-collapsed_&]:block dark:bg-red-400 dark:ring-slate-900" aria-hidden="true"></span>
                                        @elseif ($count > 0)
                                            <span class="absolute -right-1 -top-1 hidden h-2 w-2 rounded-full bg-red-600 ring-2 ring-white lg:[.sidebar-collapsed_&]:block dark:bg-red-400 dark:ring-slate-900" aria-hidden="true"></span>
                                        @endif
                                    </span>
                                    <span class="{{ $fadeText }}">{{ $item['label'] }}</span>
                                    @if ($dot)
                                        {{-- Titik hijau (mis. kunjungan berjalan); saat diciutkan tetap terlihat di pojok ikon. --}}
                                        <span class="ml-auto h-2 w-2 shrink-0 rounded-full bg-emerald-500 lg:[.sidebar-collapsed_&]:absolute lg:[.sidebar-collapsed_&]:left-[26px] lg:[.sidebar-collapsed_&]:top-2 dark:bg-emerald-400" data-testid="menu-dot-{{ $item['key'] }}"></span>
                                        <span class="sr-only">({{ $item['dotLabel'] ?? 'aktif' }})</span>
                                    @endif
                                    @if ($live)
                                        <span x-show="counts.{{ $countKey }} > 0" x-text="counts.{{ $countKey }}" @if ($count === 0) style="display: none" @endif class="{{ $fadeText }} ml-auto text-xs font-semibold tabular-nums text-red-700 dark:text-red-400" aria-hidden="true" data-testid="menu-count-{{ $item['route'] }}">{{ $count }}</span>
                                    @elseif ($count > 0)
                                        {{-- Angka menunggu: teks kecil (bukan badge), rata kanan. --}}
                                        <span class="{{ $fadeText }} ml-auto text-xs font-semibold tabular-nums text-red-700 dark:text-red-400" aria-hidden="true" data-testid="menu-count">{{ number_format($count, 0, ',', '.') }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            </nav>

            {{-- Footer: tombol keluar (saat diciutkan hanya ikon, 40x40). Membuka konfirmasi <x-logout-modal>. --}}
            <div class="shrink-0 border-t border-slate-200 py-4 pl-4 pr-[15px] dark:border-slate-800">
                    <button type="button" aria-label="Keluar" aria-haspopup="dialog" {!! $tooltip !!}
                            x-on:click="hideTip(); $dispatch('open-logout-modal', { trigger: $el })"
                            class="flex h-10 w-full items-center justify-center overflow-hidden rounded-md border border-slate-200 bg-white text-sm font-medium text-red-700 transition-colors hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-2 dark:border-slate-800 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950 dark:focus-visible:ring-red-400 dark:focus-visible:ring-offset-slate-900">
                        <x-icon name="arrow-left-on-rectangle" />
                        <span class="ml-2 max-w-[6rem] overflow-hidden whitespace-nowrap transition-[max-width,margin,opacity] duration-200 ease-out motion-reduce:transition-none lg:[.sidebar-collapsed_&]:ml-0 lg:[.sidebar-collapsed_&]:max-w-0 lg:[.sidebar-collapsed_&]:opacity-0">Keluar</span>
                    </button>
            </div>
        </aside>

        {{-- Tooltip menu (sidebar diciutkan). Di luar sidebar + position fixed, jadi tidak terpotong. --}}
        <div x-cloak x-show="tip.show" x-text="tip.text" aria-hidden="true"
             x-bind:style="`top: ${tip.y}px; left: ${tip.x}px`"
             class="pointer-events-none fixed z-50 -translate-y-1/2 whitespace-nowrap rounded bg-slate-900 px-2 py-1 text-xs font-medium text-white shadow-sm dark:bg-slate-100 dark:text-slate-900"></div>

        {{-- Area konten --}}
        <div class="transition-[padding] duration-200 ease-out motion-reduce:transition-none lg:pl-[248px] lg:[.sidebar-collapsed_&]:pl-[72px]">
            {{-- Top bar: 56px di mobile, 64px di desktop --}}
            <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-slate-200 bg-white px-4 sm:px-6 lg:h-16 lg:px-8 dark:border-slate-800 dark:bg-slate-900">
                {{-- Hamburger (desktop saja): ciutkan/perluas sidebar. Di bawah lg navigasi lewat bottom nav. --}}
                <button type="button" x-ref="menuButton" x-on:click="toggleMenu()"
                        aria-controls="master-sidebar" x-bind:aria-expanded="(! collapsed).toString()"
                        x-bind:aria-label="menuLabel" x-bind:title="menuLabel"
                        aria-label="Menu" title="Menu"
                        class="-ml-2.5 hidden h-10 w-10 shrink-0 items-center justify-center rounded-md text-slate-700 transition-colors hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 lg:inline-flex dark:text-slate-200 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500">
                    <x-icon name="bars-3" />
                </button>

                {{-- Judul (mobile & tablet) --}}
                <p class="min-w-0 flex-1 truncate text-base font-semibold text-slate-900 lg:hidden dark:text-slate-100">{{ $title }}</p>

                {{-- Breadcrumb (desktop) --}}
                <nav aria-label="Breadcrumb" class="hidden min-w-0 flex-1 lg:block">
                    <ol class="flex min-w-0 items-center gap-2 text-sm">
                        <li class="shrink-0 text-slate-500 dark:text-slate-400">{{ $panel['root'] }}</li>
                        @foreach ($breadcrumbs as $crumb)
                            <li class="shrink-0 text-slate-400 dark:text-slate-500" aria-hidden="true">/</li>
                            @if ($loop->last)
                                <li class="truncate font-medium text-slate-900 dark:text-slate-100" aria-current="page">{{ $crumb['label'] }}</li>
                            @elseif (! empty($crumb['url']))
                                <li class="shrink-0">
                                    <a href="{{ $crumb['url'] }}" class="rounded text-slate-500 hover:text-slate-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-slate-400 dark:hover:text-slate-100 dark:focus-visible:ring-blue-500">{{ $crumb['label'] }}</a>
                                </li>
                            @else
                                <li class="shrink-0 text-slate-500 dark:text-slate-400">{{ $crumb['label'] }}</li>
                            @endif
                        @endforeach
                    </ol>
                </nav>

                {{-- Tanggal + jam berjalan + zona waktu (WIB) untuk semua role. Jam mengikuti waktu server
                     (selisih dengan jam perangkat dikoreksi), jadi tetap benar walau jam HP salah.
                     Mobile: jam + zona saja; sm ke atas: tanggal juga. --}}
                <p class="shrink-0 text-right text-xs leading-tight text-slate-500 sm:text-sm dark:text-slate-400" data-testid="panel-clock"
                   x-data="{
                       offset: {{ now()->getTimestampMs() }} - Date.now(),
                       time: '',
                       tick() {
                           this.time = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false })
                               .format(new Date(Date.now() + this.offset)).replaceAll(':', '.');
                       },
                   }"
                   x-init="tick(); setInterval(() => tick(), 1000)">
                    <span class="hidden sm:inline">{{ $today }} · </span>
                    <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="time">{{ now('Asia/Jakarta')->format('H.i.s') }}</span>
                    <span class="font-semibold text-slate-700 dark:text-slate-300" title="Waktu Indonesia Barat (Asia/Jakarta, UTC+7)">WIB</span>
                </p>
                <x-theme-toggle class="shrink-0" />

                {{-- Profil: 44px di mobile, 40px di desktop (sama dengan tombol tema) --}}
                @php $onProfile = request()->routeIs($panel['profileActive']); @endphp
                <a href="{{ route($panel['profileRoute']) }}"
                   aria-label="Profil saya" title="Profil saya"
                   @if ($onProfile) aria-current="page" @endif
                   @class([
                       'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md border bg-white shadow-sm transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 lg:w-10 dark:bg-slate-900 dark:shadow-none dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900',
                       'border-blue-800 text-blue-800 dark:border-blue-400 dark:text-blue-400' => $onProfile,
                       'border-slate-200 text-slate-600 hover:bg-slate-50 hover:text-slate-900 dark:border-slate-800 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' => ! $onProfile,
                   ])>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="h-5 w-5">
                        <circle cx="12" cy="8" r="4" />
                        <path d="M4 20c0-3.6 3.6-6 8-6s8 2.4 8 6" />
                    </svg>
                </a>
            </header>

            {{-- Padding bawah:
                 - mobile: bottom nav (64px + jarak 12px) + tombol "Kembali ke atas" di atasnya + safe area,
                   jadi paginasi & tombol form di akhir halaman tidak pernah tertutup;
                 - desktop: ruang tombol "Kembali ke atas" saja. --}}
            <main id="main-content" class="mx-auto max-w-[1600px] px-4 pb-[calc(8.5rem+env(safe-area-inset-bottom))] pt-6 sm:px-6 lg:px-8 lg:pb-[calc(6rem+env(safe-area-inset-bottom))] lg:pt-8">
                {{-- Notifikasi sukses/gagal (flash). Halaman dengan header band
                     (:flash="false") menampilkan pesannya sendiri lewat <x-flash>. --}}
                @if ($flash)
                    <x-flash class="mb-6" />
                @endif

                {{ $slot }}
            </main>
        </div>

        {{-- Navigasi mobile (di bawah lg): bottom nav + sheet "Lainnya". --}}
        @include('layouts.partials.panel-bottom-nav', ['menu' => $menu, 'menuCounts' => $menuCounts, 'menuDots' => $menuDots])
        @include('layouts.partials.panel-more-sheet', ['menu' => $menu, 'menuDots' => $menuDots])

        {{-- Konfirmasi keluar (satu-satunya form POST logout di layout master). --}}
        <x-logout-modal />

        {{--
            Tombol "Kembali ke atas" (semua halaman master).
            - Yang di-scroll adalah window (konten tidak punya overflow-y-auto sendiri).
            - Muncul setelah scroll > 400px. Listener pasif + requestAnimationFrame.
            - Tersembunyi saat sheet mobile atau dialog terbuka. Dialog halaman & sheet sama-sama memberi
              class "overflow-hidden" ke <html>/<body>; dipantau MutationObserver.
            - Mobile: di atas bottom nav (bottom nav 64px + jarak 12px + 12px). Desktop: pojok kanan bawah.
            - z-[25]: di atas konten & top bar (z-20), di bawah bottom nav (z-30), sheet (z-40) dan dialog (z-50).
            - Tampilan: lingkaran 48px blue-900 (gelap: blue-600), ikon chevron-up putih 20px.
        --}}
        <button type="button" x-cloak
                x-data="{
                    shown: false,
                    locked: false,
                    init() {
                        let ticking = false;
                        const update = () => { this.shown = window.scrollY > 400; ticking = false; };
                        window.addEventListener('scroll', () => {
                            if (ticking) return;
                            ticking = true;
                            requestAnimationFrame(update);
                        }, { passive: true });
                        update();

                        const html = document.documentElement, body = document.body;
                        const check = () => {
                            this.locked = html.classList.contains('overflow-hidden') || body.classList.contains('overflow-hidden');
                        };
                        const observer = new MutationObserver(check);
                        observer.observe(html, { attributes: true, attributeFilter: ['class'] });
                        observer.observe(body, { attributes: true, attributeFilter: ['class'] });
                        check();
                    },
                    toTop() {
                        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                        window.scrollTo({ top: 0, behavior: reduce ? 'instant' : 'smooth' });

                        // Fokus pindah ke judul halaman (atau <main>) supaya pengguna keyboard ikut ke atas.
                        const target = document.querySelector('#main-content h1') || document.getElementById('main-content');
                        if (! target) return;
                        if (! target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
                        target.classList.add('focus:outline-none');
                        target.focus({ preventScroll: true });
                    },
                }"
                x-show="shown && ! locked && ! sheet"
                x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none"
                x-transition:enter-start="translate-y-2 opacity-0"
                x-transition:enter-end="translate-y-0 opacity-100"
                x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none"
                x-transition:leave-start="translate-y-0 opacity-100"
                x-transition:leave-end="translate-y-2 opacity-0"
                x-on:click="toTop()"
                aria-label="Kembali ke atas" title="Kembali ke atas"
                class="fixed bottom-[calc(5.5rem+env(safe-area-inset-bottom))] right-4 z-[25] inline-flex h-12 w-12 items-center justify-center rounded-full bg-blue-900 text-white shadow-sm hover:bg-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 focus-visible:ring-offset-slate-50 active:bg-blue-950 lg:bottom-[calc(1.5rem+env(safe-area-inset-bottom))] lg:right-6 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-offset-slate-950 dark:active:bg-blue-700">
            <x-icon name="chevron-up" class="size-5" />
        </button>
        @if ($usesCounts)
        </div>
        @endif
        @stack('scripts')
</body>
</html>
