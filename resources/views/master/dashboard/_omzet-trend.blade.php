{{--
    Grafik omzet per hari/bulan (MasterDashboardService::omzetTrend), hanya di dashboard Master.
    Satu seri -> satu warna (biru, sama dengan batang Omzet per SKU), tanpa legenda; judul menamai seri.
    Batang tipis, ujung atas membulat, jarak 2px; garis bantu samar. Arahkan kursor / fokus keyboard
    ke kolom untuk melihat tanggal & nilai. Tabel di bawah grafik untuk pembaca layar / angka persis.
    Butuh dari _panel: $card, $cardHeader, $cardTitle, $cardDesc, $emptyText, $rp, $rpShort, $muted.
--}}
@php
    $trendRows = $omzetTrend['rows'];
    $trendCount = count($trendRows);
    // Label sumbu-X selektif: maksimal ±8 label, selalu termasuk yang pertama & terakhir.
    $labelEvery = max(1, (int) ceil($trendCount / 8));
    $showLabel = fn (int $i) => $i === 0 || $i === $trendCount - 1 || ($i % $labelEvery === 0 && $trendCount - 1 - $i >= $labelEvery / 2);
    $unit = $omzetTrend['bucket'];
@endphp
<section aria-labelledby="panel-omzet-trend" class="{{ $card }}" data-testid="omzet-trend">
    <div class="{{ $cardHeader }} flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="panel-omzet-trend" class="{{ $cardTitle }}">Grafik Omzet</h2>
            <p class="{{ $cardDesc }}">Omzet order terverifikasi per {{ $unit }}.</p>
        </div>
        <p class="text-sm {{ $muted }}">Total <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100" title="{{ $rp($omzetTrend['total']) }}">{{ $rpShort($omzetTrend['total']) }}</span></p>
    </div>

    <div class="p-5">
        @if ($omzetTrend['max'] === 0)
            <p class="{{ $emptyText }}">Belum ada omzet pada periode ini.</p>
        @else
            <div class="flex gap-2" x-data="{ active: null }" @mouseleave="active = null">
                {{-- Sumbu-Y: maksimum, tengah, nol --}}
                <div class="flex h-56 w-14 shrink-0 flex-col justify-between text-right text-[11px] tabular-nums {{ $muted }}" aria-hidden="true">
                    <span class="-mt-1.5">{{ $rpShort($omzetTrend['max']) }}</span>
                    <span>{{ $rpShort(intdiv($omzetTrend['max'], 2)) }}</span>
                    <span class="-mb-1.5">0</span>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="relative h-56">
                        {{-- Garis bantu (samar) --}}
                        <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                            <div class="border-t border-dashed border-slate-200 dark:border-slate-800"></div>
                            <div class="border-t border-dashed border-slate-200 dark:border-slate-800"></div>
                            <div class="border-t border-slate-300 dark:border-slate-700"></div>
                        </div>

                        <ol class="relative flex h-full items-end gap-[2px]" role="list" aria-label="Omzet per {{ $unit }}">
                            @foreach ($trendRows as $i => $row)
                                @php
                                    $align = match (true) {
                                        $i < $trendCount * 0.2 => 'left-0',
                                        $i >= $trendCount * 0.8 => 'right-0',
                                        default => 'left-1/2 -translate-x-1/2',
                                    };
                                @endphp
                                {{-- Seluruh kolom = area sentuh (lebih besar dari batangnya). --}}
                                <li class="relative flex h-full min-w-0 flex-1 cursor-default items-end focus:outline-none"
                                    tabindex="0"
                                    aria-label="{{ $row['title'] }}: {{ $rp($row['omzet']) }}"
                                    @mouseenter="active = {{ $i }}" @focus="active = {{ $i }}" @blur="active = null">
                                    <div class="w-full rounded-t bg-blue-700 transition-opacity dark:bg-blue-500"
                                         :class="active !== null && active !== {{ $i }} ? 'opacity-40' : ''"
                                         style="height: {{ $row['omzet'] > 0 ? 'max(2px, '.$row['percent'].'%)' : '0' }}"></div>

                                    <div x-show="active === {{ $i }}" x-cloak
                                         class="pointer-events-none absolute bottom-full z-10 mb-2 w-max max-w-[14rem] rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg dark:border-slate-700 dark:bg-slate-800 {{ $align }}">
                                        <p class="{{ $muted }}">{{ $row['title'] }}</p>
                                        <p class="mt-0.5 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $rp($row['omzet']) }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>

                    {{-- Sumbu-X: label selektif --}}
                    <div class="mt-2 flex gap-[2px] text-[11px] {{ $muted }}" aria-hidden="true">
                        @foreach ($trendRows as $i => $row)
                            <span class="relative min-w-0 flex-1">
                                @if ($showLabel($i))
                                    <span @class([
                                        'absolute top-0 whitespace-nowrap',
                                        'left-0' => $i === 0,
                                        'right-0' => $i === $trendCount - 1 && $i !== 0,
                                        'left-1/2 -translate-x-1/2' => $i !== 0 && $i !== $trendCount - 1,
                                    ])>{{ $row['label'] }}</span>
                                @endif
                            </span>
                        @endforeach
                    </div>
                    <div class="h-4"></div>
                </div>
            </div>

            <details class="mt-4 text-sm">
                <summary class="cursor-pointer select-none font-medium text-blue-700 hover:underline dark:text-blue-400">Lihat sebagai tabel</summary>
                <div class="mt-3 max-h-72 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-800">
                    <table class="w-full text-sm">
                        <thead class="sticky top-0 bg-slate-50 dark:bg-slate-800">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-left text-xs font-medium {{ $muted }}">{{ ucfirst($unit) }}</th>
                                <th scope="col" class="px-3 py-2 text-right text-xs font-medium {{ $muted }}">Omzet</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($trendRows as $row)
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
</section>
