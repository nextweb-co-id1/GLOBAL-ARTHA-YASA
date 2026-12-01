{{--
    Rekap Order (ASM): verifikasi order yang dibuat Sales di area ASM.
    Order yang dibuat ASM sendiri sudah langsung terverifikasi, tidak masuk sini.
    Variabel: $orders, $stats, $recapBySales, $filters, $salesOptions, $hasAreas
--}}
@php
    use App\Enums\OrderStatus;
    use App\Models\Order;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-asm-layout title="Rekap Order" :flash="false">
    <div x-data="{
            bulkDialog: false,
            rejectDialog: false,
            selectedOrders: [],
            rejectOrderId: null,
            rejectNote: '',
            submitting: false,
            trigger: null,
            toggleOrder(id) {
                const idx = this.selectedOrders.indexOf(id);
                if (idx === -1) this.selectedOrders.push(id);
                else this.selectedOrders.splice(idx, 1);
            },
            toggleAll(ids, checked) {
                this.selectedOrders = checked ? [...ids] : [];
            },
            askBulk(el) {
                if (this.selectedOrders.length === 0) return;
                this.trigger = el; this.bulkDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.bulkDialog);
            },
            askReject(el, orderId) {
                this.trigger = el; this.rejectOrderId = orderId; this.rejectNote = '';
                this.submitting = false; this.rejectDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.rejectDialog);
            },
            closeBulk() {
                if (! this.bulkDialog || this.submitting) return;
                this.bulkDialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            closeReject() {
                if (! this.rejectDialog || this.submitting) return;
                this.rejectDialog = false; this.rejectOrderId = null; this.rejectNote = '';
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            trap(e, dialogRef) {
                const items = [...dialogRef.querySelectorAll('button:not([disabled]), input, textarea')].filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }" x-on:keydown.escape.window="closeBulk(); closeReject();">

        <x-page-header label="TRANSAKSI" title="Rekap Order" subtitle="Verifikasi order dari Sales di area Anda.">
            <x-slot:actions>
                <button type="button" x-on:click="askBulk($el)" x-show="selectedOrders.length > 0" class="inline-flex h-12 items-center justify-center rounded-lg bg-emerald-700 px-5 text-base font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 dark:bg-emerald-600 dark:hover:bg-emerald-500 dark:focus-visible:ring-emerald-500 dark:focus-visible:ring-offset-slate-900">
                    Validasi Terpilih (<span x-text="selectedOrders.length"></span>)
                </button>
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            @unless ($hasAreas)
                <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    Anda belum ditugaskan ke area mana pun. Hubungi Master.
                </p>
            @endunless

            @if ($hasAreas)
                {{-- Kartu statistik --}}
                <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="{{ $card }} p-4">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Menunggu Validasi</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $stats['pending_count'] }}</p>
                    </div>
                    <div class="{{ $card }} p-4">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Nilai Menunggu</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ Order::rupiah($stats['pending_value']) }}</p>
                    </div>
                    <div class="{{ $card }} p-4">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Divalidasi</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $stats['verified'] }}</p>
                    </div>
                    <div class="{{ $card }} p-4">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Ditolak</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $stats['rejected'] }}</p>
                    </div>
                </section>

                {{-- Rekap per Sales --}}
                @if ($recapBySales->isNotEmpty())
                    <section class="{{ $card }}">
                        <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                            <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Rekap per Sales</h2>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                    <tr>
                                        <th class="px-5 py-3">Sales</th>
                                        <th class="px-5 py-3 text-right">Total Order</th>
                                        <th class="px-5 py-3 text-right">Total Nilai</th>
                                        <th class="px-5 py-3 text-right">Menunggu</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach ($recapBySales as $recap)
                                        <tr>
                                            <td class="px-5 py-3 font-medium text-slate-900 dark:text-slate-100">{{ $recap->sales_name }}</td>
                                            <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ number_format($recap->total_count, 0, ',', '.') }}</td>
                                            <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ Order::rupiah($recap->total_value) }}</td>
                                            <td class="px-5 py-3 text-right tabular-nums font-semibold text-amber-700 dark:text-amber-400">{{ number_format($recap->pending_count, 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif

                {{-- Filter --}}
                <section class="{{ $card }} p-5">
                    <form method="get" action="{{ route('asm.order-recap.index') }}" class="space-y-4" x-data="{ autoSubmit(el) { el.form.submit(); } }">
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                            <div>
                                <label for="dari" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Dari</label>
                                <input type="date" name="dari" id="dari" value="{{ $filters['dari'] }}" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            </div>
                            <div>
                                <label for="sampai" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sampai</label>
                                <input type="date" name="sampai" id="sampai" value="{{ $filters['sampai'] }}" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            </div>
                            <div>
                                <label for="sales" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sales</label>
                                <select name="sales" id="sales" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                    <option value="">Semua Sales</option>
                                    @foreach ($salesOptions as $sales)
                                        <option value="{{ $sales->id }}" @selected($filters['sales'] === $sales->id)>{{ $sales->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="status" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Status</label>
                                <select name="status" id="status" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                    <option value="{{ OrderStatus::MenungguVerifikasi->value }}" @selected($filters['status'] === OrderStatus::MenungguVerifikasi->value)>Menunggu</option>
                                    <option value="{{ OrderStatus::Terverifikasi->value }}" @selected($filters['status'] === OrderStatus::Terverifikasi->value)>Divalidasi</option>
                                    <option value="{{ OrderStatus::Ditolak->value }}" @selected($filters['status'] === OrderStatus::Ditolak->value)>Ditolak</option>
                                </select>
                            </div>
                            <div>
                                <label for="q" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Cari</label>
                                <input type="search" name="q" id="q" value="{{ $filters['q'] }}" placeholder="No. order / outlet" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400">
                            </div>
                        </div>
                    </form>
                </section>

                {{-- Daftar order --}}
                <section class="{{ $card }}">
                    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Daftar Order</h2>
                    </div>

                    @if ($orders->isEmpty())
                        <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Tidak ada order dalam periode ini.</p>
                    @else
                        {{-- Desktop: tabel --}}
                        <div class="hidden overflow-x-auto lg:block">
                            <table class="w-full text-sm">
                                <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                    <tr>
                                        @if ($filters['status'] === OrderStatus::MenungguVerifikasi->value)
                                            <th class="w-12 px-5 py-3">
                                                <input type="checkbox" x-on:change="toggleAll(@js($orders->where('status', OrderStatus::MenungguVerifikasi)->pluck('id')->all()), $el.checked)" class="rounded border-slate-300 text-blue-700 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800">
                                            </th>
                                        @endif
                                        <th class="px-5 py-3">No. Order</th>
                                        <th class="px-5 py-3">Tanggal</th>
                                        <th class="px-5 py-3">Sales</th>
                                        <th class="px-5 py-3">Outlet</th>
                                        <th class="px-5 py-3 text-right">Item</th>
                                        <th class="px-5 py-3 text-right">Total</th>
                                        <th class="px-5 py-3">Status</th>
                                        <th class="w-12 px-5 py-3"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach ($orders as $order)
                                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                            @if ($filters['status'] === OrderStatus::MenungguVerifikasi->value)
                                                <td class="px-5 py-3">
                                                    @if ($order->status === OrderStatus::MenungguVerifikasi)
                                                        <input type="checkbox" x-model="selectedOrders" value="{{ $order->id }}" class="rounded border-slate-300 text-blue-700 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800">
                                                    @endif
                                                </td>
                                            @endif
                                            <td class="px-5 py-3 font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $order->number }}</td>
                                            <td class="px-5 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $order->order_date->locale('id')->isoFormat('D MMM') }}</td>
                                            <td class="px-5 py-3 text-slate-700 dark:text-slate-300">{{ $order->creator?->name ?? '-' }}</td>
                                            <td class="px-5 py-3">
                                                <span class="font-medium text-slate-900 dark:text-slate-100">{{ $order->outlet?->name ?? '-' }}</span>
                                                <span class="text-xs text-slate-500 dark:text-slate-400"> · {{ $order->outlet?->code }}</span>
                                            </td>
                                            <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $order->items_count }}</td>
                                            <td class="px-5 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-slate-100">{{ Order::rupiah($order->total) }}</td>
                                            <td class="px-5 py-3 font-semibold {{ $order->status->textClass() }}">{{ $order->status_label }}</td>
                                            <td class="px-5 py-3">
                                                <a href="{{ route('asm.order-recap.show', $order) }}" class="text-blue-700 hover:text-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-blue-400 dark:hover:text-blue-300">
                                                    <x-icon name="chevron-right" />
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Mobile: kartu --}}
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800 lg:hidden">
                            @foreach ($orders as $order)
                                <li class="px-5 py-4">
                                    <div class="flex items-start gap-3">
                                        @if ($filters['status'] === OrderStatus::MenungguVerifikasi->value && $order->status === OrderStatus::MenungguVerifikasi)
                                            <input type="checkbox" x-model="selectedOrders" value="{{ $order->id }}" class="mt-1 rounded border-slate-300 text-blue-700 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800">
                                        @endif
                                        <div class="min-w-0 flex-1">
                                            <a href="{{ route('asm.order-recap.show', $order) }}" class="block space-y-1">
                                                <p class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-400">{{ $order->number }}</p>
                                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $order->outlet?->name ?? '-' }}</p>
                                                <p class="text-sm text-slate-600 dark:text-slate-400">
                                                    {{ $order->creator?->name ?? '-' }} · {{ $order->order_date->locale('id')->isoFormat('D MMM') }}
                                                </p>
                                                <p class="text-sm">
                                                    <span class="font-semibold text-slate-900 dark:text-slate-100">{{ Order::rupiah($order->total) }}</span>
                                                    <span class="text-slate-500 dark:text-slate-400"> · {{ $order->items_count }} item</span>
                                                </p>
                                                <p class="text-sm font-semibold {{ $order->status->textClass() }}">{{ $order->status_label }}</p>
                                            </a>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>

                        {{-- Paginasi --}}
                        @if ($orders->hasPages())
                            <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                                {{ $orders->links() }}
                            </div>
                        @endif
                    @endif
                </section>
            @endif
        </x-page-overlap>

        {{-- Dialog validasi massal --}}
        <template x-if="bulkDialog">
            <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="bulk-title">
                <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                    <div class="fixed inset-0 bg-slate-900/75 transition-opacity dark:bg-slate-950/90" x-on:click="closeBulk()"></div>
                    <span class="hidden sm:inline-block sm:h-screen sm:align-middle">&#8203;</span>
                    <div class="inline-block w-full max-w-md transform overflow-hidden rounded-xl bg-white text-left align-bottom shadow-xl transition-all dark:bg-slate-900 sm:my-8 sm:align-middle" x-ref="bulkDialog" x-on:keydown.tab="trap($event, $refs.bulkDialog)">
                        <form method="post" action="{{ route('asm.order-recap.verify-bulk') }}" x-on:submit="submitting = true">
                            @csrf
                            <template x-for="id in selectedOrders" :key="id">
                                <input type="hidden" name="orders[]" :value="id">
                            </template>
                            <input type="hidden" name="dari" value="{{ $filters['dari'] }}">
                            <input type="hidden" name="sampai" value="{{ $filters['sampai'] }}">
                            <input type="hidden" name="status" value="{{ $filters['status'] }}">
                            <input type="hidden" name="sales" value="{{ $filters['sales'] }}">
                            <input type="hidden" name="q" value="{{ $filters['q'] }}">
                            <div class="p-6">
                                <h3 id="bulk-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Validasi Order Terpilih</h3>
                                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                                    Validasi <span x-text="selectedOrders.length" class="font-semibold"></span> order terpilih? Stok akan dikurangi dan tidak bisa dibatalkan.
                                </p>
                            </div>
                            <div class="flex gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <button type="button" x-on:click="closeBulk()" :disabled="submitting" class="flex-1 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
                                    Batal
                                </button>
                                <button type="submit" :disabled="submitting" class="flex-1 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-emerald-600 dark:hover:bg-emerald-500">
                                    <span x-show="! submitting">Validasi</span>
                                    <span x-show="submitting">Memproses...</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>
    </div>
</x-asm-layout>
