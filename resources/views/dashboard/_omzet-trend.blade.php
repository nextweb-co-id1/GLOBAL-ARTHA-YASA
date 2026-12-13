{{--
    Grafik trend omzet harian/bulanan untuk dashboard (master & ASM).
    Data dari MasterDashboardService::omzetTrend(). Pattern sama dengan _daily-chart produk:
    batang CSS warna solid (emerald untuk omzet), tooltip hover/fokus, tabel untuk screen reader.
    
    Variabel: $trend (array dari omzetTrend dengan keys: bucket, max, total, rows)
--}}
@php
    $rows = $trend['rows'];
    $count = count($rows);
    $max = $trend['max'];
    $total = $trend['total'];
    $bucket = $trend['bucket']; // 'daily' atau 'monthly'
    
    $labelEvery = max(1, (int) ceil($count / 8));
    $showLabel = fn (int $i) => $i === 0 || $i === $count - 1 || ($i % $labelEvery === 0 && $count - 1 - $i >= $labelEvery / 2);
    
    $rp = fn (int $v) => 'Rp'.number_format($v, 0, ',', '.');
    $rpShort = function (int $v) use ($rp) {
        $short = fn (float $n, string $unit) => 'Rp'.rtrim(rtrim(number_format($n, 1, ',', '.'), '0'), ',').' '.$unit;
        return match (true) {
            $v >= 1_000_000_000 => $short($v / 1_000_000_000, 'M'),
            $v >= 1_000_000 => $short($v / 1_000_000, 'jt'),
            default => $rp($v),
        };
    };
    
    $muted = 'text-slate-500 dark:text-slate-400';
    $bucketLabel = $bucket === 'monthly' ? 'Per bulan' : 'Per hari';
@endphp

<div data-testid="omzet-trend-chart" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
        <div>
            <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Trend Omzet</h3>
            <p class="mt-0.5 text-sm {{ $muted }}">{{ $bucketLabel }}</p>
        </div>
        <div class="text-right">
            <p class="text-xs font-medium {{ $muted }}">Total Omzet</p>
            <p class="mt-0.5 text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $rpShort($total) }}</p>
        </div>
    </div>

    @if ($max === 0)
        <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-10 text-center dark:border-slate-700 dark:bg-slate-800">
            <p class="text-sm text-slate-600 dark:text-slate-400">Belum ada penjualan pada periode ini.</p>
        </div>
    @else
        <div class="flex gap-2" x-data="{ active: null }" @mouseleave="active = null">
            {{-- Y-axis labels --}}
            <div class="flex h-48 w-16 shrink-0 flex-col justify-between text-right text-[11px] tabular-nums {{ $muted }}" aria-hidden="true">
                <span class="-mt-1.5">{{ $rpShort($max) }}</span>
                <span>{{ $rpShort(intdiv($max, 2)) }}</span>
                <span class="-mb-1.5">0</span>
            </div>

            {{-- Chart area --}}
            <div class="min-w-0 flex-1">
                <div class="relative h-48">
                    {{-- Grid lines --}}
                    <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                        <div class="border-t border-dashed border-slate-200 dark:border-slate-800"></div>
                        <div class="border-t border-dashed border-slate-200 dark:border-slate-800"></div>
                        <div class="border-t border-slate-300 dark:border-slate-700"></div>
                    </div>

                    {{-- Bars --}}
                    <ol class="relative flex h-full items-end gap-[2px]" role="list" aria-label="Omzet {{ $bucketLabel }}">
                        @foreach ($rows as $i => $row)
                            @php
                                $align = match (true) {
                                    $i < $count * 0.2 => 'left-0',
                                    $i >= $count * 0.8 => 'right-0',
                                    default => 'left-1/2 -translate-x-1/2',
                                };
                            @endphp
                            <li class="relative flex h-full min-w-0 flex-1 cursor-default items-end focus:outline-none"
                                tabindex="0" aria-label="{{ $row['title'] }}: {{ $rp($row['omzet']) }}"
                                @mouseenter="active = {{ $i }}" @focus="active = {{ $i }}" @blur="active = null">
                                <div class="w-full rounded-t bg-emerald-600 transition-opacity dark:bg-emerald-500"
                                     :class="active !== null && active !== {{ $i }} ? 'opacity-40' : ''"
                                     style="height: {{ $row['omzet'] > 0 ? 'max(2px, '.$row['percent'].'%)' : '0' }}"></div>
                                
                                {{-- Tooltip --}}
                                <div x-show="active === {{ $i }}" x-cloak
                                     class="pointer-events-none absolute bottom-full z-10 mb-2 w-max max-w-[14rem] rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg dark:border-slate-700 dark:bg-slate-800 {{ $align }}">
                                    <p class="{{ $muted }}">{{ $row['title'] }}</p>
                                    <p class="mt-0.5 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $rp($row['omzet']) }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>

                {{-- X-axis labels --}}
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

        {{-- Data table (accessible) --}}
        <details class="mt-4 text-sm">
            <summary class="cursor-pointer select-none font-medium text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">Lihat sebagai tabel</summary>
            <div class="mt-3 max-h-72 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-800">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-slate-50 dark:bg-slate-800">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-left text-xs font-medium {{ $muted }}">{{ $bucket === 'monthly' ? 'Bulan' : 'Tanggal' }}</th>
                            <th scope="col" class="px-3 py-2 text-right text-xs font-medium {{ $muted }}">Omzet</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($rows as $row)
                            <tr>
                                <td class="px-3 py-2 text-slate-700 dark:text-slate-300">{{ $row['title'] }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $rp($row['omzet']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</div>
