{{--
    Stok konsinyasi (Sales): outlet yang masih punya sisa titipan di area sendiri.
    Variabel: $rows (paginator outlet+agregat), $areas, $q, $area.
--}}
@php
    use Carbon\CarbonImmutable;
    use App\Models\ConsignmentDocument;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $th = 'px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $hasFilters = $q !== '' || $area !== '';
    $last = fn ($value) => $value ? CarbonImmutable::parse($value)->locale('id')->isoFormat('D MMM YYYY') : '-';
@endphp

<x-sales-layout title="Stok Konsinyasi" :breadcrumbs="[
    ['label' => 'Konsinyasi', 'url' => route('sales.consignments.index')],
    ['label' => 'Stok konsinyasi'],
]" :flash="false">
    <x-page-header label="TRANSAKSI" title="Stok konsinyasi" subtitle="Sisa barang titipan di outlet area Anda.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.consignments.index')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap>
        @include('master.users._flash')

        <section aria-label="Daftar stok konsinyasi" class="{{ $card }} p-4 sm:p-6">
            <x-filter-bar :action="route('sales.consignments.stock')" label="Filter stok"
                          grid="md:grid-cols-2"
                          :active="$hasFilters"
                          :clear-url="route('sales.consignments.stock')"
                          :summary="'Menampilkan '.$num($rows->count()).' dari '.$num($rows->total()).' outlet'">
                <x-filter-search name="q" :value="$q" placeholder="Nama atau kode outlet..." />
                <div class="min-w-0">
                    <x-input-label for="filter-area" value="Area" />
                    <x-select-input id="filter-area" name="area" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua area saya</option>
                        @foreach ($areas as $a)
                            <option value="{{ $a->id }}" @selected($area === (string) $a->id)>{{ $a->name }}</option>
                        @endforeach
                    </x-select-input>
                </div>
            </x-filter-bar>

            @if ($rows->isEmpty())
                <div class="-mx-4 mt-4 border-t border-slate-200 px-4 py-12 text-center sm:-mx-6 dark:border-slate-800">
                    <p class="text-sm text-slate-600 dark:text-slate-400">
                        {{ $hasFilters ? 'Tidak ada outlet yang cocok dengan filter.' : 'Belum ada stok konsinyasi di area Anda.' }}
                    </p>
                </div>
            @else
                {{-- Desktop: tabel --}}
                <div class="-mx-4 mt-4 hidden overflow-x-auto border-t border-slate-200 sm:-mx-6 md:block dark:border-slate-800">
                    <table class="w-full min-w-[720px] text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800">
                                <th scope="col" class="{{ $th }} pl-6">Outlet</th>
                                <th scope="col" class="{{ $th }}">Area</th>
                                <th scope="col" class="{{ $th }} text-right">Produk</th>
                                <th scope="col" class="{{ $th }} text-right">Total unit</th>
                                <th scope="col" class="{{ $th }} text-right">Nilai</th>
                                <th scope="col" class="{{ $th }}">Titip terakhir</th>
                                <th scope="col" class="{{ $th }} pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($rows as $row)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="min-w-[12rem] py-3 pl-6 pr-3">
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $row->code }}</p>
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $row->name }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-700 dark:text-slate-300">{{ $row->area_name }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $num($row->sku_count) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row->total_qty) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($row->total_value) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $last($row->last_titip_at) }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <a href="{{ route('sales.consignments.stock.show', $row->outlet_id) }}" class="{{ $link }}" aria-label="Lihat stok {{ $row->name }}">Lihat</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: kartu --}}
                <ul class="-mx-4 mt-4 divide-y divide-slate-100 border-t border-slate-200 md:hidden dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($rows as $row)
                        <li>
                            <a href="{{ route('sales.consignments.stock.show', $row->outlet_id) }}"
                               class="block px-4 py-3 hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:bg-slate-800/50 dark:focus-visible:ring-blue-500">
                                <span class="flex items-start justify-between gap-3">
                                    <span class="min-w-0">
                                        <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $row->code }} · {{ $row->area_name }}</span>
                                        <span class="block break-words font-semibold text-slate-900 dark:text-slate-100">{{ $row->name }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row->total_qty) }} unit</span>
                                </span>
                                <span class="mt-0.5 flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                                    <span class="text-slate-600 dark:text-slate-400">{{ $num($row->sku_count) }} produk · {{ $last($row->last_titip_at) }}</span>
                                    <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($row->total_value) }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($rows->hasPages())
                    <div class="-mx-4 mt-2 border-t border-slate-200 px-4 pt-4 sm:-mx-6 sm:px-6 dark:border-slate-800">
                        {{ $rows->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-sales-layout>
