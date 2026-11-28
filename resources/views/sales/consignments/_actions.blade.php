{{--
    Pilihan aksi konsinyasi untuk satu outlet: Titip, Lapor terjual, Pembayaran, Retur.
    Lapor/Retur nonaktif bila tidak ada stok konsinyasi, Pembayaran nonaktif bila tidak ada sisa tagihan.
    Dipakai halaman menu konsinyasi kunjungan, bottom sheet kunjungan berjalan, dan detail stok outlet.
    Variabel: $outlet (Outlet|int id), $summary (ConsignmentService::outletSummary), $visit (Visit|null),
    $titipLabel (opsional, default "Titip Barang").
--}}
@php
    use App\Models\ConsignmentDocument;

    $outletId = is_object($outlet) ? $outlet->id : (int) $outlet;
    $params = fn () => array_filter(['outlet' => $outletId, 'visit' => $visit?->id]);
    $hasStock = $summary['units'] > 0;
    $hasDebt = $summary['outstanding'] > 0;
    $num = fn (int $n) => number_format($n, 0, ',', '.');

    $actions = [
        ['label' => $titipLabel ?? 'Titip Barang', 'icon' => 'arrow-down-tray', 'enabled' => true,
         'url' => route('sales.consignments.titip.create.form', $params()), 'hint' => 'Titipkan barang dari stok area'],
        ['label' => 'Lapor Terjual', 'icon' => 'document-text', 'enabled' => $hasStock,
         'url' => route('sales.consignments.report.create.form', $params()), 'hint' => $hasStock ? 'Sisa titipan '.$num($summary['units']).' unit' : 'Tidak ada stok konsinyasi'],
        ['label' => 'Pembayaran', 'icon' => 'banknotes', 'enabled' => $hasDebt,
         'url' => route('sales.consignments.payments.create.form', $params()), 'hint' => $hasDebt ? 'Sisa tagihan '.ConsignmentDocument::rupiah($summary['outstanding']) : 'Tidak ada sisa tagihan'],
        ['label' => 'Retur', 'icon' => 'arrows-right-left', 'enabled' => $hasStock,
         'url' => route('sales.consignments.return.create.form', $params()), 'hint' => $hasStock ? 'Tarik barang dari outlet' : 'Tidak ada stok konsinyasi'],
    ];

    $base = 'flex min-h-[64px] items-center gap-3 rounded-lg border px-4 py-3 text-left';
    $on = $base.' border-slate-200 bg-white hover:border-blue-500 hover:bg-blue-50/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-blue-400 dark:hover:bg-blue-500/5 dark:focus-visible:ring-blue-500';
    $off = $base.' cursor-not-allowed border-dashed border-slate-200 bg-slate-50 opacity-60 dark:border-slate-800 dark:bg-slate-900/50';
@endphp

<ul class="grid grid-cols-1 gap-2 sm:grid-cols-2" role="list">
    @foreach ($actions as $a)
        <li>
            @if ($a['enabled'])
                <a href="{{ $a['url'] }}" class="{{ $on }}">
                    <x-icon :name="$a['icon']" class="h-6 w-6 shrink-0 text-blue-700 dark:text-blue-400" />
                    <span class="min-w-0">
                        <span class="block font-semibold text-slate-900 dark:text-slate-100">{{ $a['label'] }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $a['hint'] }}</span>
                    </span>
                </a>
            @else
                <span class="{{ $off }}" aria-disabled="true">
                    <x-icon :name="$a['icon']" class="h-6 w-6 shrink-0 text-slate-400 dark:text-slate-500" />
                    <span class="min-w-0">
                        <span class="block font-semibold text-slate-500 dark:text-slate-400">{{ $a['label'] }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $a['hint'] }}</span>
                    </span>
                </span>
            @endif
        </li>
    @endforeach
</ul>
