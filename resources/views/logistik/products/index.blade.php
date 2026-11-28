{{--
    Input SKU (Logistik): semua SKU + status approval. Menunggu & ditolak di atas.
    Ubah/hapus hanya SKU milik sendiri yang belum disetujui (lihat halaman detail).
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $hasFilters = collect($filters)->contains(fn ($v) => $v !== '');
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300';
    $isMineEditable = fn ($p) => (int) $p->created_by === (int) auth()->id() && $p->approval_status->value !== 'approved';
    $kpis = [
        ['label' => 'Total SKU', 'value' => $stats['total'], 'class' => 'text-blue-700 dark:text-blue-400', 'status' => ''],
        ['label' => 'Disetujui', 'value' => $stats['approved'], 'class' => 'text-emerald-700 dark:text-emerald-400', 'status' => 'approved'],
        ['label' => 'Menunggu', 'value' => $stats['pending'], 'class' => 'text-amber-700 dark:text-amber-400', 'status' => 'pending'],
        ['label' => 'Ditolak', 'value' => $stats['rejected'], 'class' => 'text-red-700 dark:text-red-400', 'status' => 'rejected'],
    ];
@endphp

<x-logistik-layout title="Input SKU" :flash="false">
    <x-page-header label="PRODUK" title="Input SKU" subtitle="Ajukan produk baru. SKU bisa dipakai setelah disetujui Master.">
        <x-slot:actions>
            <x-page-header-button :href="route('logistik.products.create')">Ajukan SKU Baru</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <a href="{{ route('logistik.products.index', array_filter(['approval' => $kpi['status']])) }}"
                   @class([$card, 'block p-4 hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:p-5 dark:hover:border-slate-600',
                           'border-blue-700 ring-1 ring-blue-700 dark:border-blue-500 dark:ring-blue-500' => $kpi['status'] !== '' && $filters['approval'] === $kpi['status']])>
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $kpi['label'] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $kpi['class'] }}">{{ $num($kpi['value']) }}</p>
                </a>
            @endforeach
        </div>

        <section aria-label="Daftar SKU" class="{{ $card }}">
            <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <x-filter-bar :action="route('logistik.products.index')" label="Filter SKU" grid="md:grid-cols-2 lg:grid-cols-5"
                              :active="$hasFilters" :summary="'Menampilkan '.$num($products->total()).' SKU'">
                    <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari" placeholder="Nama, SKU, atau barcode" />
                    <div class="min-w-0">
                        <x-input-label for="filter-category" value="Kategori" />
                        <x-select-input id="filter-category" name="category" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c }}" @selected($filters['category'] === $c)>{{ $c }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-approval" value="Status" />
                        <x-select-input id="filter-approval" name="approval" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}" @selected($filters['approval'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-mine" value="Pengaju" />
                        <x-select-input id="filter-mine" name="mine" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            <option value="1" @selected($filters['mine'] === '1')>Milik saya</option>
                        </x-select-input>
                    </div>
                </x-filter-bar>
            </div>

            @if ($products->isEmpty())
                <div class="px-4 py-12 text-center">
                    @if ($hasFilters)
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada SKU yang cocok dengan filter.</p>
                    @else
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada SKU.</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ajukan produk pertama lewat tombol Ajukan SKU Baru.</p>
                    @endif
                </div>
            @else
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[860px] text-left text-sm" data-testid="product-table">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="py-3 pl-6 pr-3">Produk</th>
                                <th scope="col" class="px-3 py-3">Kategori</th>
                                <th scope="col" class="px-3 py-3">Satuan</th>
                                <th scope="col" class="px-3 py-3 text-right">Harga jual</th>
                                <th scope="col" class="px-3 py-3 text-right">Total stok</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($products as $p)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3">
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $p->name }}</p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $p->sku }} · {{ $p->creator?->name ?? '-' }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $p->category ?: '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $p->unit_label }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ \App\Models\Product::rupiah($p->selling_price) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $num((int) $p->stock_qty) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $p->approval_status->textClass() }}">{{ $p->approval_status->label() }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <div class="inline-flex items-center gap-4">
                                            <a href="{{ route('logistik.products.show', $p) }}" class="{{ $actionLink }}" aria-label="Detail {{ $p->name }}">Detail</a>
                                            @if ($isMineEditable($p))
                                                <a href="{{ route('logistik.products.edit', $p) }}" class="{{ $p->approval_status->value === 'rejected' ? $actionDanger : $actionLink }}" aria-label="Ubah {{ $p->name }}">{{ $p->approval_status->value === 'rejected' ? 'Revisi' : 'Ubah' }}</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <ul class="space-y-3 p-4 md:hidden">
                    @foreach ($products as $p)
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="break-words font-bold text-slate-900 dark:text-slate-100">{{ $p->name }}</p>
                                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $p->sku }} · {{ $p->unit_label }}</p>
                                </div>
                                <span class="shrink-0 text-sm font-bold {{ $p->approval_status->textClass() }}">{{ $p->approval_status->label() }}</span>
                            </div>
                            <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ \App\Models\Product::rupiah($p->selling_price) }} · stok {{ $num((int) $p->stock_qty) }}</p>
                            <div class="mt-2 flex justify-end gap-x-5">
                                <a href="{{ route('logistik.products.show', $p) }}" class="{{ $actionLink }}">Detail</a>
                                @if ($isMineEditable($p))
                                    <a href="{{ route('logistik.products.edit', $p) }}" class="{{ $p->approval_status->value === 'rejected' ? $actionDanger : $actionLink }}">{{ $p->approval_status->value === 'rejected' ? 'Revisi' : 'Ubah' }}</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>

                @if ($products->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $products->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-logistik-layout>
