{{--
    Pagination global aplikasi (bahasa Indonesia).
    Otomatis dipakai semua halaman yang memakai ->links() tanpa parameter.

    Responsif terhadap LEBAR WADAH (container queries, plugin @tailwindcss/container-queries), bukan layar:
    - Wadah lebar (>= 40rem / 640px; lebih lebar jika nomor halaman banyak, lihat $tiers): info di KIRI ("Menampilkan 1–15 dari 19 pengguna"), kontrol di KANAN
      (Sebelumnya, nomor halaman dengan ellipsis, Berikutnya). Sama dengan tampilan desktop sebelumnya.
    - Wadah sempit: SATU baris ringkas: "1–10 dari 28" di kiri; di kanan tombol ikon sebelumnya,
      "Hal 1 dari 3", tombol ikon berikutnya. Tanpa nomor halaman, tidak ada yang terlipat/keluar kartu.
    - Hanya 1 halaman: info saja tanpa kontrol.

    Parameter opsional:
    - itemLabel : label item, mis. ['itemLabel' => 'pengguna'] (default "data").
    - compact   : true = selalu versi ringkas (mis. kolom sempit), false/kosong = otomatis menurut lebar wadah.

    Contoh: $paginator->links('vendor.pagination.app', ['itemLabel' => 'percakapan', 'compact' => true])
--}}
@php
    $itemLabel = $itemLabel ?? 'data';
    $compact = (bool) ($compact ?? false);
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');

    // Info lengkap: "Menampilkan 1–15 dari 19 pengguna"; ringkas: "1–15 dari 19".
    $range = $fmt($paginator->firstItem() ?? 0).'–'.$fmt($paginator->lastItem() ?? 0);
    $infoText = sprintf('Menampilkan %s dari %s %s', $range, $fmt($paginator->total()), $itemLabel);
    $shortInfo = $range.' dari '.$fmt($paginator->total());
    $pageText = 'Hal '.$fmt($paginator->currentPage()).' dari '.$fmt($paginator->lastPage());

    // Batas lebar wadah untuk versi lebar: minimal 40rem, lebih besar jika deretan nomor halaman panjang,
    // supaya info tidak terlipat dan kontrol tidak keluar kartu. Perkiraan: tombol Sebelumnya/Berikutnya
    // ±250px, tiap nomor/ellipsis ±40px, info ±7.5px per huruf, plus jarak dan padding.
    $slots = 0;
    foreach ($elements as $element) {
        $slots += is_array($element) ? count($element) : 1;
    }
    $needPx = 250 + 40 * $slots + (int) ceil(7.5 * mb_strlen($infoText)) + 32;
    // Kelas ditulis lengkap (bukan dirangkai) supaya terbaca oleh Tailwind.
    $tiers = [
        640 => ['@[40rem]:flex', 'flex @[40rem]:hidden'],
        768 => ['@[48rem]:flex', 'flex @[48rem]:hidden'],
        896 => ['@[56rem]:flex', 'flex @[56rem]:hidden'],
        1024 => ['@[64rem]:flex', 'flex @[64rem]:hidden'],
    ];
    [$wideClass, $narrowClass] = end($tiers);
    foreach ($tiers as $px => $classes) {
        if ($needPx <= $px) {
            [$wideClass, $narrowClass] = $classes;
            break;
        }
    }
    if ($compact) {
        $narrowClass = 'flex';
    }

    // Styling tombol
    $btnBase = 'inline-flex h-9 min-w-[36px] items-center justify-center rounded-lg px-2 text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-1 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnLink = $btnBase.' border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';
    $btnDisabled = $btnBase.' cursor-not-allowed border border-slate-200 bg-slate-50 text-slate-400 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-600';
    $btnActive = $btnBase.' border border-blue-800 bg-blue-800 text-white hover:bg-blue-900 dark:border-blue-600 dark:bg-blue-600 dark:hover:bg-blue-500';
    $btnIcon = ' w-9 shrink-0 px-0';

    // Icon chevron (SVG inline)
    $iconPrev = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>';
    $iconNext = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>';
@endphp

<div class="@container" data-pagination @if ($compact) data-pagination-compact @endif>
    @if ($paginator->hasPages())
        @unless ($compact)
            {{-- Wadah lebar: info kiri, kontrol + nomor halaman kanan --}}
            <div class="hidden items-center justify-between gap-3 {{ $wideClass }}" data-pagination-wide>
                <p class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite">{{ $infoText }}</p>

                <nav role="navigation" aria-label="Navigasi halaman" class="flex items-center justify-end gap-1">
                    @if ($paginator->onFirstPage())
                        <span class="{{ $btnDisabled }}" aria-disabled="true" aria-label="Halaman sebelumnya">
                            {!! $iconPrev !!}
                            <span class="ml-1">Sebelumnya</span>
                        </span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $btnLink }}" aria-label="Halaman sebelumnya">
                            {!! $iconPrev !!}
                            <span class="ml-1">Sebelumnya</span>
                        </a>
                    @endif

                    <div class="flex items-center gap-1">
                        @foreach ($elements as $element)
                            @if (is_string($element))
                                <span class="px-2 text-slate-500 dark:text-slate-400" aria-hidden="true">{{ $element }}</span>
                            @endif

                            @if (is_array($element))
                                @foreach ($element as $page => $url)
                                    @if ($page == $paginator->currentPage())
                                        <span class="{{ $btnActive }}" aria-current="page" aria-label="Halaman {{ $page }}, halaman saat ini">{{ $page }}</span>
                                    @else
                                        <a href="{{ $url }}" class="{{ $btnLink }}" aria-label="Ke halaman {{ $page }}">{{ $page }}</a>
                                    @endif
                                @endforeach
                            @endif
                        @endforeach
                    </div>

                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $btnLink }}" aria-label="Halaman berikutnya">
                            <span class="mr-1">Berikutnya</span>
                            {!! $iconNext !!}
                        </a>
                    @else
                        <span class="{{ $btnDisabled }}" aria-disabled="true" aria-label="Halaman berikutnya">
                            <span class="mr-1">Berikutnya</span>
                            {!! $iconNext !!}
                        </span>
                    @endif
                </nav>
            </div>
        @endunless

        {{-- Wadah sempit / compact: satu baris ringkas --}}
        <div class="{{ $narrowClass }} min-w-0 items-center justify-between gap-2" data-pagination-narrow>
            <p class="min-w-0 truncate whitespace-nowrap text-sm tabular-nums text-slate-600 dark:text-slate-400" title="{{ $infoText }}">
                <span aria-hidden="true">{{ $shortInfo }}</span><span class="sr-only">{{ $infoText }}</span>
            </p>

            <nav role="navigation" aria-label="Navigasi halaman" class="flex shrink-0 items-center gap-1">
                @if ($paginator->onFirstPage())
                    <span class="{{ $btnDisabled.$btnIcon }}" aria-disabled="true" aria-label="Sebelumnya">{!! $iconPrev !!}</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $btnLink.$btnIcon }}" aria-label="Sebelumnya">{!! $iconPrev !!}</a>
                @endif

                <span class="whitespace-nowrap px-1.5 text-sm tabular-nums text-slate-600 dark:text-slate-400">{{ $pageText }}</span>

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $btnLink.$btnIcon }}" aria-label="Berikutnya">{!! $iconNext !!}</a>
                @else
                    <span class="{{ $btnDisabled.$btnIcon }}" aria-disabled="true" aria-label="Berikutnya">{!! $iconNext !!}</span>
                @endif
            </nav>
        </div>
    @else
        {{-- Hanya 1 halaman: info saja (ringkas di wadah sempit) --}}
        @unless ($compact)
            <p class="hidden text-sm text-slate-600 @[40rem]:block dark:text-slate-400" aria-live="polite">{{ $infoText }}</p>
        @endunless
        <p class="{{ $compact ? 'block' : 'block @[40rem]:hidden' }} truncate text-sm tabular-nums text-slate-600 dark:text-slate-400" title="{{ $infoText }}">
            <span aria-hidden="true">{{ $shortInfo }} {{ $itemLabel }}</span><span class="sr-only">{{ $infoText }}</span>
        </p>
    @endif
</div>
