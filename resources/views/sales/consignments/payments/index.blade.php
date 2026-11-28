{{--
    Riwayat pembayaran konsinyasi yang dicatat Sales ini. Filter: periode (tanggal bayar), cari, status, outlet.
    Variabel: $payments (paginator), $filters, $periodLabel, $outlets.
--}}
@php
    use App\Enums\ConsignmentStatus;
    use App\Http\Controllers\Sales\ConsignmentController;
    use App\Models\ConsignmentDocument;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $th = 'px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $hasFilters = $filters['q'] !== '' || $filters['status'] !== '' || $filters['outlet'] !== '';
    $periodParam = $filters['periode'] === ConsignmentController::DEFAULT_PERIOD ? [] : ['periode' => $filters['periode']];
    $dateLabel = fn ($d) => $d->locale('id')->isoFormat('D MMM YYYY');
@endphp

<x-sales-layout title="Riwayat Pembayaran" :breadcrumbs="[
    ['label' => 'Konsinyasi', 'url' => route('sales.consignments.index')],
    ['label' => 'Pembayaran'],
]" :flash="false">
    <x-page-header label="TRANSAKSI" title="Pembayaran" subtitle="Pembayaran tagihan konsinyasi yang Anda catat.">
        <p class="mt-2 text-xs text-blue-100 dark:text-slate-400">Periode: {{ $periodLabel }}</p>
        <x-slot:actions>
            <x-page-header-button :href="route('sales.consignments.payments.create')">Catat Pembayaran</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap>
        @include('master.users._flash')

        <section aria-label="Daftar pembayaran" class="{{ $card }} p-4 sm:p-6">
            <x-filter-bar :action="route('sales.consignments.payments.index')" label="Filter pembayaran"
                          grid="md:grid-cols-2 lg:grid-cols-4"
                          :active="$hasFilters"
                          :clear-url="route('sales.consignments.payments.index', $periodParam)"
                          :summary="'Menampilkan '.$num($payments->count()).' dari '.$num($payments->total()).' pembayaran'">
                <div class="min-w-0">
                    <x-input-label for="filter-periode" value="Periode" />
                    <x-select-input id="filter-periode" name="periode" class="mt-1.5 block h-11 w-full">
                        @foreach (ConsignmentController::PERIODS as $value => $label)
                            <option value="{{ $value }}" @selected($filters['periode'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <x-filter-search name="q" :value="$filters['q']" placeholder="Nomor atau outlet..." />
                <div class="min-w-0">
                    <x-input-label for="filter-status" value="Status" />
                    <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach (ConsignmentStatus::cases() as $st)
                            <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-outlet" value="Outlet" />
                    <x-select-input id="filter-outlet" name="outlet" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach ($outlets as $outlet)
                            <option value="{{ $outlet->id }}" @selected($filters['outlet'] === (string) $outlet->id)>{{ $outlet->name }} ({{ $outlet->code }})</option>
                        @endforeach
                    </x-select-input>
                </div>
            </x-filter-bar>

            @if ($payments->isEmpty())
                <div class="-mx-4 mt-4 border-t border-slate-200 px-4 py-12 text-center sm:-mx-6 dark:border-slate-800">
                    <p class="text-sm text-slate-600 dark:text-slate-400">
                        {{ $hasFilters ? 'Tidak ada pembayaran yang cocok dengan filter.' : 'Belum ada pembayaran pada periode ini.' }}
                    </p>
                </div>
            @else
                {{-- Desktop: tabel --}}
                <div class="-mx-4 mt-4 hidden overflow-x-auto border-t border-slate-200 sm:-mx-6 md:block dark:border-slate-800">
                    <table class="w-full min-w-[820px] text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800">
                                <th scope="col" class="{{ $th }} pl-6">Nomor</th>
                                <th scope="col" class="{{ $th }}">Tanggal bayar</th>
                                <th scope="col" class="{{ $th }}">Outlet</th>
                                <th scope="col" class="{{ $th }} text-right">Nominal</th>
                                <th scope="col" class="{{ $th }}">Metode</th>
                                <th scope="col" class="{{ $th }}">Dibuat oleh</th>
                                <th scope="col" class="{{ $th }}">Status</th>
                                <th scope="col" class="{{ $th }} pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($payments as $payment)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="whitespace-nowrap py-3 pl-6 pr-3 font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $payment->number }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $dateLabel($payment->paid_at) }}</td>
                                    <td class="min-w-[12rem] px-3 py-3">
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $payment->outlet?->code }}</p>
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $payment->outlet?->name ?? '-' }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($payment->amount) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-semibold {{ $payment->method?->textClass() }}">{{ $payment->method_label }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-700 dark:text-slate-300">{{ $payment->creator?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $payment->status->textClass() }}">{{ $payment->status_label }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <a href="{{ route('sales.consignments.payments.show', $payment) }}" class="{{ $link }}" aria-label="Detail pembayaran {{ $payment->number }}">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: kartu --}}
                <ul class="-mx-4 mt-4 divide-y divide-slate-100 border-t border-slate-200 md:hidden dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($payments as $payment)
                        <li>
                            <a href="{{ route('sales.consignments.payments.show', $payment) }}"
                               class="block px-4 py-3 hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:bg-slate-800/50 dark:focus-visible:ring-blue-500">
                                <span class="flex items-start justify-between gap-3">
                                    <span class="min-w-0">
                                        <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $payment->number }} · {{ $dateLabel($payment->paid_at) }}</span>
                                        <span class="block break-words font-semibold text-slate-900 dark:text-slate-100">{{ $payment->outlet?->name ?? '-' }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-bold {{ $payment->status->textClass() }}">{{ $payment->status_label }}</span>
                                </span>
                                <span class="mt-0.5 flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                                    <span class="text-slate-600 dark:text-slate-400">{{ $payment->method_label }}</span>
                                    <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ ConsignmentDocument::rupiah($payment->amount) }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($payments->hasPages())
                    <div class="-mx-4 mt-2 border-t border-slate-200 px-4 pt-4 sm:-mx-6 sm:px-6 dark:border-slate-800">
                        {{ $payments->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-sales-layout>
