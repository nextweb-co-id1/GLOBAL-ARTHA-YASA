{{--
    Beranda Logistik: kartu ringkasan, aksi cepat, stok yang perlu perhatian (menipis/habis di
    salah satu area aktif), dan pengajuan stok terbaru milik user.
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $date = fn ($d) => $d?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH:mm');
    $link = 'text-sm font-medium text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 rounded dark:text-blue-400';
    $kpiLink = 'block min-w-0 p-4 transition-colors hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:p-5 dark:hover:border-slate-600 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-950';

    $kpis = [
        ['label' => 'SKU aktif', 'value' => $stats['products'], 'class' => 'text-blue-700 dark:text-blue-400', 'note' => 'Di '.$num($stats['areas']).' area aktif', 'url' => route('logistik.stocks.index')],
        ['label' => 'Stok perlu perhatian', 'value' => $stats['attention'], 'class' => 'text-amber-700 dark:text-amber-400', 'note' => $num($stats['out']).' SKU habis di suatu area', 'url' => route('logistik.stocks.index', ['stock' => 'menipis'])],
        ['label' => 'Pengajuan menunggu', 'value' => $stats['pending'], 'class' => 'text-blue-700 dark:text-blue-400', 'note' => 'Stok & SKU milik Anda', 'url' => route('logistik.approval-history.index', ['status' => 'pending'])],
        ['label' => 'Ditolak', 'value' => $stats['rejected'], 'class' => 'text-red-700 dark:text-red-400', 'note' => 'Cek catatan Master', 'url' => route('logistik.approval-history.index', ['status' => 'rejected'])],
    ];
    $actions = [
        ['label' => 'Input Stok', 'desc' => 'Ajukan stok masuk per area', 'icon' => 'arrow-down-tray', 'url' => route('logistik.stock-inputs.create')],
        ['label' => 'Edit Stok', 'desc' => 'Koreksi angka stok', 'icon' => 'clipboard-document-list', 'url' => route('logistik.stock-edits.create')],
        ['label' => 'SKU Baru', 'desc' => 'Ajukan produk baru', 'icon' => 'cube', 'url' => route('logistik.products.create')],
    ];
@endphp

<x-logistik-layout title="Beranda" :flash="false">
    <x-page-header label="BERANDA" :title="'Halo, '.$greetingName" :subtitle="$todayLabel" />

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <a href="{{ $kpi['url'] }}" class="{{ $card }} {{ $kpiLink }}">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $kpi['label'] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $kpi['class'] }}">{{ $num($kpi['value']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $kpi['note'] }}</p>
                </a>
            @endforeach
        </div>

        {{-- Aksi cepat --}}
        <section aria-labelledby="quick-actions" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <h2 id="quick-actions" class="sr-only">Aksi cepat</h2>
            @foreach ($actions as $a)
                <a href="{{ $a['url'] }}" class="{{ $card }} flex items-center gap-3 p-4 hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:hover:border-slate-600">
                    <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400">
                        <x-icon :name="$a['icon']" class="h-5 w-5" />
                    </span>
                    <span class="min-w-0">
                        <span class="block font-semibold text-slate-900 dark:text-slate-100">{{ $a['label'] }}</span>
                        <span class="block text-sm text-slate-500 dark:text-slate-400">{{ $a['desc'] }}</span>
                    </span>
                </a>
            @endforeach
        </section>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- Stok perlu perhatian --}}
            <section aria-labelledby="attention-heading" class="{{ $card }}">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 id="attention-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Stok perlu perhatian</h2>
                    <a href="{{ route('logistik.stocks.index') }}" class="{{ $link }}">Lihat stok</a>
                </div>
                @if ($attention->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-500 dark:text-slate-400">Semua stok aman di area aktif.</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($attention as $row)
                            <li class="flex items-center justify-between gap-3 px-5 py-3">
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900 dark:text-slate-100">{{ $row['product']->name }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $row['product']->sku }} · {{ $num($row['areas']) }} area</p>
                                </div>
                                <span class="shrink-0 text-sm font-bold {{ $row['status']->textClass() }}">{{ $row['status']->label() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Pengajuan stok terbaru --}}
            <section aria-labelledby="recent-heading" class="{{ $card }}">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 id="recent-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Pengajuan stok terbaru</h2>
                    <a href="{{ route('logistik.approval-history.index') }}" class="{{ $link }}">Riwayat</a>
                </div>
                @if ($recent->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-500 dark:text-slate-400">Belum ada pengajuan stok.</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($recent as $r)
                            @php $route = $r->type->value === 'input' ? 'logistik.stock-inputs.show' : 'logistik.stock-edits.show'; @endphp
                            <li>
                                <a href="{{ route($route, $r) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-slate-900 dark:text-slate-100">{{ $r->product?->name ?? '-' }}</p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">
                                            <span class="{{ $r->typeClass() }} font-semibold">{{ $r->typeLabel() }}</span>
                                            · {{ $r->area?->name ?? '-' }} · {{ $date($r->created_at) }}
                                        </p>
                                    </div>
                                    <span class="shrink-0 text-sm font-bold {{ $r->statusClass() }}">{{ $r->statusLabel() }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </x-page-overlap>
</x-logistik-layout>
