{{--
    Detail stok konsinyasi satu outlet: sisa per produk, tagihan (Tagihan / Dibayar / Sisa),
    tombol Lapor terjual, Bayar, Retur, Titip lagi, dan riwayat dokumen konsinyasi outlet.
    Variabel: $outlet (dengan area), $stocks (collection), $documents (paginator), $summary (outletSummary).
--}}
@php
    use App\Models\ConsignmentDocument;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $th = 'px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $date = fn ($d) => $d->locale('id')->isoFormat('D MMM YYYY');
    $totalQty = (int) $stocks->sum('quantity');
    $totalValue = (int) $stocks->sum(fn ($s) => $s->quantity * $s->unit_price);
@endphp

<x-sales-layout title="Stok Outlet" :breadcrumbs="[
    ['label' => 'Konsinyasi', 'url' => route('sales.consignments.index')],
    ['label' => 'Stok konsinyasi', 'url' => route('sales.consignments.stock')],
    ['label' => $outlet->name],
]" :flash="false">
    <x-page-header label="TRANSAKSI" title="{{ $outlet->name }}" :subtitle="$outlet->code.' · '.$outlet->area?->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.consignments.stock')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-3">
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Jumlah produk</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stocks->count()) }}</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Sisa unit</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($totalQty) }}</p>
            </div>
            <div class="{{ $card }} col-span-2 p-5 lg:col-span-1">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Nilai titipan</p>
                <p class="mt-1 break-words text-xl font-bold tabular-nums text-slate-900 sm:text-2xl dark:text-slate-100">{{ ConsignmentDocument::rupiah($totalValue) }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-5">
            <section aria-labelledby="bill-title" class="{{ $card }} p-4 sm:p-5 lg:col-span-2">
                <h2 id="bill-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Tagihan</h2>
                <dl class="mt-3 grid grid-cols-3 gap-3">
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Tagihan</dt>
                        <dd class="break-words text-base font-bold tabular-nums text-slate-900 sm:text-lg dark:text-slate-100">{{ ConsignmentDocument::rupiah($summary['billed']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Dibayar</dt>
                        <dd class="break-words text-base font-bold tabular-nums text-emerald-700 sm:text-lg dark:text-emerald-400">{{ ConsignmentDocument::rupiah($summary['paid']) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Sisa</dt>
                        <dd class="break-words text-base font-bold tabular-nums text-amber-700 sm:text-lg dark:text-amber-400">{{ ConsignmentDocument::rupiah($summary['receivable']) }}</dd>
                    </div>
                </dl>
                @if ($summary['pending'] > 0)
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::rupiah($summary['pending']) }} pembayaran menunggu validasi.</p>
                @endif
            </section>
            <section aria-label="Aksi konsinyasi" class="{{ $card }} p-4 sm:p-5 lg:col-span-3">
                @include('sales.consignments._actions', ['outlet' => $outlet, 'summary' => $summary, 'visit' => null, 'titipLabel' => 'Titip lagi'])
            </section>
        </div>

        <section aria-labelledby="stock-title" class="{{ $card }}">
            <div class="flex items-baseline justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                <h2 id="stock-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Sisa stok titipan</h2>
                <span class="text-sm tabular-nums text-slate-500 dark:text-slate-400">{{ $num($stocks->count()) }} produk</span>
            </div>

            @if ($stocks->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Tidak ada sisa titipan di outlet ini.</p>
            @else
                {{-- Desktop --}}
                <div class="hidden overflow-x-auto sm:block">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800">
                                <th scope="col" class="{{ $th }} pl-5">Produk</th>
                                <th scope="col" class="{{ $th }}">SKU</th>
                                <th scope="col" class="{{ $th }} text-right">Sisa</th>
                                <th scope="col" class="{{ $th }} text-right">Harga titip</th>
                                <th scope="col" class="{{ $th }}">Titip terakhir</th>
                                <th scope="col" class="{{ $th }} pr-5 text-right">Nilai</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($stocks as $stock)
                                <tr>
                                    <td class="py-3 pl-5 pr-3 font-semibold text-slate-900 dark:text-slate-100">{{ $stock->product_name ?? $stock->product?->name }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-500 dark:text-slate-400">{{ $stock->sku ?? $stock->product?->sku }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($stock->quantity) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ ConsignmentDocument::rupiah($stock->unit_price) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $stock->last_titip_at?->locale('id')->isoFormat('D MMM YYYY') ?? '-' }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-5 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($stock->value) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile --}}
                <ul class="divide-y divide-slate-100 sm:hidden dark:divide-slate-800">
                    @foreach ($stocks as $stock)
                        <li class="flex justify-between gap-3 px-4 py-3 text-sm">
                            <span class="min-w-0">
                                <span class="block break-words font-semibold text-slate-900 dark:text-slate-100">{{ $stock->product_name ?? $stock->product?->name }}</span>
                                <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $stock->sku ?? $stock->product?->sku }} · {{ $num($stock->quantity) }} unit</span>
                            </span>
                            <span class="shrink-0 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($stock->value) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section aria-labelledby="docs-title" class="{{ $card }} p-4 sm:p-6">
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="docs-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Dokumen konsinyasi Anda</h2>
                <span class="text-sm tabular-nums text-slate-500 dark:text-slate-400">{{ $num($documents->total()) }} dokumen</span>
            </div>

            @if ($documents->isEmpty())
                <p class="py-10 text-center text-sm text-slate-600 dark:text-slate-400">Belum ada dokumen konsinyasi Anda di outlet ini.</p>
            @else
                {{-- Desktop --}}
                <div class="mt-4 hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800">
                                <th scope="col" class="{{ $th }} pl-3">Nomor</th>
                                <th scope="col" class="{{ $th }}">Tanggal</th>
                                <th scope="col" class="{{ $th }}">Jenis</th>
                                <th scope="col" class="{{ $th }}">Status</th>
                                <th scope="col" class="{{ $th }} text-right">Nilai</th>
                                <th scope="col" class="{{ $th }} pr-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($documents as $document)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="whitespace-nowrap py-3 pl-3 pr-3 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $document->number }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $date($document->document_date) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $document->type->textClass() }}">{{ $document->type_label }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $document->status->textClass() }}">{{ $document->status_label }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($document->total) }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-3 text-right">
                                        @if ($document->created_by === auth()->id())
                                            <a href="{{ route('sales.consignments.documents.show', $document) }}" class="{{ $link }}">Detail</a>
                                        @else
                                            <span class="text-slate-400 dark:text-slate-500">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile --}}
                <ul class="mt-4 divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                    @foreach ($documents as $document)
                        <li class="flex justify-between gap-3 py-3 text-sm">
                            <span class="min-w-0">
                                <span class="block break-words font-semibold text-slate-900 dark:text-slate-100">{{ $document->number }}</span>
                                <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $date($document->document_date) }} · {{ $document->type_label }}</span>
                            </span>
                            <span class="shrink-0 text-right">
                                <span class="block font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($document->total) }}</span>
                                <span class="block text-xs font-bold {{ $document->status->textClass() }}">{{ $document->status_label }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>

                @if ($documents->hasPages())
                    <div class="mt-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                        {{ $documents->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-sales-layout>
