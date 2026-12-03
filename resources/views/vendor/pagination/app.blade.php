{{--
    Pagination global aplikasi (bahasa Indonesia).
    Otomatis dipakai semua halaman yang memakai ->links() tanpa parameter.
    
    Desktop: Info di KIRI, kontrol (nomor + panah) di KANAN dalam satu baris
    Mobile: Info di atas, kontrol di bawah (hanya panah + "Hal x dari y")
    Jika 1 halaman: info saja tanpa kontrol
    
    Custom item label: $paginator->links('vendor.pagination.app', ['itemLabel' => 'pengguna'])
--}}
@php
    // Parameter custom untuk label item (default: "data")
    $itemLabel = $itemLabel ?? 'data';
    
    // Info: "Menampilkan 1–15 dari 19 pengguna"
    $infoText = sprintf(
        'Menampilkan %s–%s dari %s %s',
        number_format($paginator->firstItem() ?? 0, 0, ',', '.'),
        number_format($paginator->lastItem() ?? 0, 0, ',', '.'),
        number_format($paginator->total(), 0, ',', '.'),
        $itemLabel
    );
    
    // Styling tombol
    $btnBase = 'inline-flex h-9 min-w-[36px] items-center justify-center rounded-lg px-2 text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-1 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnLink = $btnBase.' border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800';
    $btnDisabled = $btnBase.' cursor-not-allowed border border-slate-200 bg-slate-50 text-slate-400 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-600';
    $btnActive = $btnBase.' border border-blue-800 bg-blue-800 text-white hover:bg-blue-900 dark:border-blue-600 dark:bg-blue-600 dark:hover:bg-blue-500';
    
    // Icon chevron (SVG inline)
    $iconPrev = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>';
    $iconNext = '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>';
@endphp

@if ($paginator->hasPages())
    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        {{-- Info (kiri di desktop, atas di mobile) --}}
        <p class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite">
            {{ $infoText }}
        </p>

        {{-- Kontrol pagination (kanan di desktop, bawah di mobile) --}}
        <nav role="navigation" aria-label="Navigasi halaman" class="flex items-center justify-end gap-1">
            {{-- Tombol Sebelumnya --}}
            @if ($paginator->onFirstPage())
                <span class="{{ $btnDisabled }}" aria-disabled="true" aria-label="Halaman sebelumnya">
                    {!! $iconPrev !!}
                    <span class="ml-1 hidden sm:inline">Sebelumnya</span>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $btnLink }}" aria-label="Halaman sebelumnya">
                    {!! $iconPrev !!}
                    <span class="ml-1 hidden sm:inline">Sebelumnya</span>
                </a>
            @endif

            {{-- Mobile: Hal x dari y --}}
            <span class="mx-2 text-sm text-slate-600 md:hidden dark:text-slate-400">
                Hal {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}
            </span>

            {{-- Desktop: Nomor halaman dengan ellipsis --}}
            <div class="hidden items-center gap-1 md:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        {{-- Ellipsis "…" --}}
                        <span class="px-2 text-slate-500 dark:text-slate-400" aria-hidden="true">{{ $element }}</span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span class="{{ $btnActive }}" aria-current="page" aria-label="Halaman {{ $page }}, halaman saat ini">
                                    {{ $page }}
                                </span>
                            @else
                                <a href="{{ $url }}" class="{{ $btnLink }}" aria-label="Ke halaman {{ $page }}">
                                    {{ $page }}
                                </a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            {{-- Tombol Berikutnya --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $btnLink }}" aria-label="Halaman berikutnya">
                    <span class="mr-1 hidden sm:inline">Berikutnya</span>
                    {!! $iconNext !!}
                </a>
            @else
                <span class="{{ $btnDisabled }}" aria-disabled="true" aria-label="Halaman berikutnya">
                    <span class="mr-1 hidden sm:inline">Berikutnya</span>
                    {!! $iconNext !!}
                </span>
            @endif
        </nav>
    </div>
@else
    {{-- Hanya 1 halaman: tampilkan info saja --}}
    <p class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite">
        {{ $infoText }}
    </p>
@endif
