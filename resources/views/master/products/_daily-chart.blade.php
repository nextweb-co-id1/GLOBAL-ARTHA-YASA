{{--
    Grafik penjualan harian satu produk (qty dari order terverifikasi), pola sama dengan Grafik Omzet
    dashboard Master (master.dashboard._omzet-trend): batang CSS warna solid (biru), tanpa gradient,
    ikut dark mode, tooltip saat hover / fokus keyboard, dan tabel untuk pembaca layar.
    Variabel: $rows (ProductTrendService::daily), $unit (label satuan).
--}}
@php
    $count = count($rows);
    $max = $count === 0 ? 0 : max(array_column($rows, 'qty'));
    $total = array_sum(array_column($rows, 'qty'));
    $labelEvery = max(1, (int) ceil($count / 8));
    $showLabel = fn (int $i) => $i === 0 || $i === $count - 1 || ($i % $labelEvery === 0 && $count - 1 - $i >= $labelEvery / 2);
    $fmt = fn (int $n) => number_format($n, 0, ',', '.');
    $muted = 'text-slate-500 dark:text-slate-400';
@endphp
<div data-testid="product-daily-chart">
    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-300">Penjualan harian</h3>
        <p class="text-sm {{ $muted }}">Total <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $fmt($total) }}</span> {{ $unit }}</p>
    </div>

    @if ($max === 0)
        <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center text-sm text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">Belum ada penjualan pada periode ini.</p>
    @else
        <div class="flex gap-2" x-data="{ active: null }" @mouseleave="active = null">
            <div class="flex h-48 w-10 shrink-0 flex-col justify-between text-right text-[11px] tabular-nums {{ $muted }}" aria-hidden="true">
                <span class="-mt-1.5">{{ $fmt($max) }}</span>
                <span>{{ $fmt(intdiv($max, 2)) }}</span>
                <span class="-mb-1.5">0</span>
            </div>
            <div class="min-w-0 flex-1">
                <div class="relative h-48">
                    <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                        <div class="border-t border-dashed border-slate-200 dark:border-slate-800"></div>
                        <div class="border-t border-dashed border-slate-200 dark:border-slate-800"></div>
                        <div class="border-t border-slate-300 dark:border-slate-700"></div>
                    </div>
                    <ol class="relative flex h-full items-end gap-[2px]" role="list" aria-label="Terjual per hari">
                        @foreach ($rows as $i => $row)
                            @php
                                $align = match (true) {
                                    $i < $count * 0.2 => 'left-0',
                                    $i >= $count * 0.8 => 'right-0',
                                    default => 'left-1/2 -translate-x-1/2',
                                };
                            @endphp
                            <li class="relative flex h-full min-w-0 flex-1 cursor-default items-end focus:outline-none"
                                tabindex="0" aria-label="{{ $row['title'] }}: {{ $fmt($row['qty']) }} {{ $unit }}"
                                @mouseenter="active = {{ $i }}" @focus="active = {{ $i }}" @blur="active = null">
                                <div class="w-full rounded-t bg-blue-700 transition-opacity dark:bg-blue-500"
                                     :class="active !== null && active !== {{ $i }} ? 'opacity-40' : ''"
                                     style="height: {{ $row['qty'] > 0 ? 'max(2px, '.$row['percent'].'%)' : '0' }}"></div>
                                <div x-show="active === {{ $i }}" x-cloak
                                     class="pointer-events-none absolute bottom-full z-10 mb-2 w-max max-w-[14rem] rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg dark:border-slate-700 dark:bg-slate-800 {{ $align }}">
                                    <p class="{{ $muted }}">{{ $row['title'] }}</p>
                                    <p class="mt-0.5 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $fmt($row['qty']) }} {{ $unit }} · {{ \App\Models\Product::rupiah($row['omzet']) }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
                <div class="mt-2 flex gap-[2px] text-[11px] {{ $muted }}" aria-hidden="true">
                    @foreach ($rows as $i => $row)
                        <span class="relative min-w-0 flex-1">
                            @if ($showLabel($i))
                                <span @class([
                                    'absolute top-0 whitespace-nowrap',
                                    'left-0' => $i === 0,
                                    'right-0' => $i === $count - 1 && $i !== 0,
                                    'left-1/2 -translate-x-1/2' => $i !== 0 && $i !== $count - 1,
                                ])>{{ $row['label'] }}</span>
                            @endif
                        </span>
                    @endforeach
                </div>
                <div class="h-4"></div>
            </div>
        </div>

        <details class="mt-3 text-sm">
            <summary class="cursor-pointer select-none font-medium text-blue-700 hover:underline dark:text-blue-400">Lihat sebagai tabel</summary>
            <div class="mt-3 max-h-72 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-800">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-slate-50 dark:bg-slate-800">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-left text-xs font-medium {{ $muted }}">Tanggal</th>
                            <th scope="col" class="px-3 py-2 text-right text-xs font-medium {{ $muted }}">Terjual</th>
                            <th scope="col" class="px-3 py-2 text-right text-xs font-medium {{ $muted }}">Omzet</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($rows as $row)
                            @continue($row['qty'] === 0)
                            <tr>
                                <td class="px-3 py-2 text-slate-700 dark:text-slate-300">{{ $row['title'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $fmt($row['qty']) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ \App\Models\Product::rupiah($row['omzet']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</div>
