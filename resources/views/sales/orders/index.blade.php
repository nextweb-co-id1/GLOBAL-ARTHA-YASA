{{--
    Riwayat Order (Sales): order yang dibuat Sales ini. Statistik untuk periode terpilih (default bulan ini),
    filter otomatis (periode, cari, status, sumber). Desktop: tabel; mobile: kartu.
    Variabel: $orders (paginator), $filters, $periodLabel, $stats.
--}}
@php
    use App\Enums\OrderSource;
    use App\Enums\OrderStatus;
    use App\Http\Controllers\Asm\OrderController;
    use App\Models\Order;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $th = 'px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $hasFilters = $filters['q'] !== '' || $filters['status'] !== '' || $filters['sumber'] !== '';
    $periodParam = $filters['periode'] === OrderController::DEFAULT_PERIOD ? [] : ['periode' => $filters['periode']];
    $dateLabel = fn ($d) => $d->locale('id')->isoFormat('D MMM YYYY');
@endphp

<x-sales-layout title="Order" :flash="false">
    <x-page-header label="TRANSAKSI" title="Order" subtitle="Riwayat order yang Anda buat.">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400">Periode: {{ $periodLabel }}</p>
        <x-slot:actions>
            <x-page-header-button :href="route('sales.orders.create')">Buat Order</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total order</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['count']) }}</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total nilai</p>
                <p class="mt-1 break-words text-xl font-bold tabular-nums text-slate-900 sm:text-2xl dark:text-slate-100">{{ Order::rupiah($stats['value']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tanpa order dibatalkan</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Terverifikasi</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $num($stats['verified']) }}</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Menunggu verifikasi</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['pending']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Oleh ASM</p>
            </div>
        </div>
    </x-page-overlap>

    <section aria-label="Daftar order" class="{{ $card }} mt-6 p-4 sm:p-6">
        <x-filter-bar :action="route('sales.orders.index')" label="Filter order"
                      grid="md:grid-cols-2 lg:grid-cols-4"
                      :active="$hasFilters"
                      :clear-url="route('sales.orders.index', $periodParam)"
                      :summary="'Menampilkan '.$num($orders->count()).' dari '.$num($orders->total()).' order'">
            <div class="min-w-0">
                <x-input-label for="filter-periode" value="Periode" />
                <x-select-input id="filter-periode" name="periode" class="mt-1.5 block h-11 w-full">
                    @foreach (OrderController::PERIODS as $value => $label)
                        <option value="{{ $value }}" @selected($filters['periode'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <x-filter-search name="q" :value="$filters['q']" placeholder="Nomor order atau outlet..." />
            <div class="min-w-0">
                <x-input-label for="filter-status" value="Status" />
                <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach (OrderStatus::cases() as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </x-select-input>
            </div>
            <div class="min-w-0">
                <x-input-label for="filter-sumber" value="Sumber" />
                <x-select-input id="filter-sumber" name="sumber" class="mt-1.5 block h-11 w-full">
                    <option value="">Semua</option>
                    @foreach (OrderSource::cases() as $src)
                        <option value="{{ $src->value }}" @selected($filters['sumber'] === $src->value)>{{ $src->label() }}</option>
                    @endforeach
                </x-select-input>
            </div>
        </x-filter-bar>

        @if ($orders->isEmpty())
            <div class="-mx-4 mt-4 border-t border-slate-200 px-4 py-12 text-center sm:-mx-6 dark:border-slate-800">
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    {{ $hasFilters ? 'Tidak ada order yang cocok dengan filter.' : 'Belum ada order pada periode ini.' }}
                </p>
            </div>
        @else
            {{-- Desktop: tabel --}}
            <div class="-mx-4 mt-4 hidden overflow-x-auto border-t border-slate-200 sm:-mx-6 md:block dark:border-slate-800">
                <table class="w-full min-w-[880px] text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800">
                            <th scope="col" class="{{ $th }} pl-6">Nomor</th>
                            <th scope="col" class="{{ $th }}">Tanggal</th>
                            <th scope="col" class="{{ $th }}">Outlet</th>
                            <th scope="col" class="{{ $th }} text-right">Jumlah item</th>
                            <th scope="col" class="{{ $th }} text-right">Total</th>
                            <th scope="col" class="{{ $th }}">Sumber</th>
                            <th scope="col" class="{{ $th }}">Status</th>
                            <th scope="col" class="{{ $th }} pr-6 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($orders as $order)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="whitespace-nowrap py-3 pl-6 pr-3 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $order->number }}</td>
                                <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $dateLabel($order->order_date) }}</td>
                                <td class="min-w-[12rem] px-3 py-3">
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $order->outlet?->code }}</p>
                                    <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $order->outlet?->name ?? '-' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $num($order->items_count) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ Order::rupiah($order->total) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-slate-700 dark:text-slate-300">{{ $order->source_label }}</td>
                                <td class="whitespace-nowrap px-3 py-3 font-bold {{ $order->status->textClass() }}">{{ $order->status_label }}</td>
                                <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                    <a href="{{ route('sales.orders.show', $order) }}" class="{{ $link }}" aria-label="Detail order {{ $order->number }}">Detail</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile: kartu --}}
            <ul class="-mx-4 mt-4 divide-y divide-slate-100 border-t border-slate-200 md:hidden dark:divide-slate-800 dark:border-slate-800">
                @foreach ($orders as $order)
                    <li>
                        <a href="{{ route('sales.orders.show', $order) }}"
                           class="block px-4 py-3 hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:bg-slate-800/50 dark:focus-visible:ring-blue-500">
                            <span class="flex items-start justify-between gap-3">
                                <span class="min-w-0">
                                    <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $order->number }} · {{ $dateLabel($order->order_date) }}</span>
                                    <span class="block break-words font-semibold text-slate-900 dark:text-slate-100">{{ $order->outlet?->name ?? '-' }}</span>
                                </span>
                                <span class="shrink-0 text-sm font-bold {{ $order->status->textClass() }}">{{ $order->status_label }}</span>
                            </span>
                            <span class="mt-0.5 flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                                <span class="text-slate-600 dark:text-slate-400">{{ $num($order->items_count) }} produk · {{ $order->source_label }}</span>
                                <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ Order::rupiah($order->total) }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>

            @if ($orders->hasPages())
                <div class="-mx-4 mt-2 border-t border-slate-200 px-4 pt-4 sm:-mx-6 sm:px-6 dark:border-slate-800">
                    {{ $orders->onEachSide(1)->links('pagination.master') }}
                </div>
            @endif
        @endif
    </section>
</x-sales-layout>
