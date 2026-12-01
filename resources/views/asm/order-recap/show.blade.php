{{--
    Detail Order Sales (Rekap Order ASM).
    Variabel: $order
--}}
@php
    use App\Enums\OrderStatus;
    use App\Models\Order;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-asm-layout title="Detail Order" :flash="false">
    <div x-data="{
            verifyDialog: false,
            rejectDialog: false,
            rejectNote: '',
            submitting: false,
            trigger: null,
            askVerify(el) {
                this.trigger = el; this.submitting = false; this.verifyDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.verifyDialog);
            },
            askReject(el) {
                this.trigger = el; this.rejectNote = ''; this.submitting = false; this.rejectDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.rejectDialog);
            },
            closeVerify() {
                if (! this.verifyDialog || this.submitting) return;
                this.verifyDialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            closeReject() {
                if (! this.rejectDialog || this.submitting) return;
                this.rejectDialog = false; this.rejectNote = '';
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
         }" x-on:keydown.escape.window="closeVerify(); closeReject();">

        <x-page-header label="TRANSAKSI" title="Detail Order" :subtitle="$order->number">
            <x-slot:actions>
                @if ($order->status === OrderStatus::MenungguVerifikasi)
                    <x-page-header-button x-on:click="askVerify($el)" variant="primary">Validasi</x-page-header-button>
                    <x-page-header-button x-on:click="askReject($el)" variant="outline">Tolak</x-page-header-button>
                @endif
                <x-page-header-button variant="outline" :href="route('asm.order-recap.index')">Kembali</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            {{-- Info order --}}
            <section class="{{ $card }} p-5 sm:p-6">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Informasi Order</h2>
                
                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Nomor Order</dt>
                        <dd class="mt-1 font-mono text-sm font-semibold text-blue-700 dark:text-blue-400">{{ $order->number }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Tanggal Order</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $order->order_date->locale('id')->isoFormat('dddd, D MMMM YYYY') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Sales</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $order->creator?->name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Status</dt>
                        <dd class="mt-1 text-sm font-semibold {{ $order->status->textClass() }}">{{ $order->status_label }}</dd>
                    </div>
                </dl>

                <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <h3 class="text-xs font-semibold text-slate-500 dark:text-slate-400">Outlet</h3>
                    <p class="mt-1 font-semibold text-slate-900 dark:text-slate-100">{{ $order->outlet?->name ?? '-' }}</p>
                    <p class="text-sm text-slate-600 dark:text-slate-400">{{ $order->outlet?->code }} · {{ $order->area?->name }}</p>
                    @if ($order->outlet?->address)
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $order->outlet->address }}</p>
                    @endif
                    <p class="mt-1 text-xs font-medium {{ $order->outlet?->order_status?->textClass() }}">{{ $order->outlet?->order_status_label }}</p>
                </div>

                <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <h3 class="text-xs font-semibold text-slate-500 dark:text-slate-400">Sumber Order</h3>
                    <p class="mt-1 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $order->source_label }}</p>
                    @if ($order->visit)
                        <p class="text-sm text-slate-600 dark:text-slate-400">
                            Dari kunjungan pukul {{ Order::clock($order->visit->check_in_at) }}
                        </p>
                    @endif
                </div>

                @if ($order->notes)
                    <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <h3 class="text-xs font-semibold text-slate-500 dark:text-slate-400">Catatan</h3>
                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ $order->notes }}</p>
                    </div>
                @endif

                @if ($order->status === OrderStatus::Terverifikasi && $order->verified_by)
                    <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <h3 class="text-xs font-semibold text-slate-500 dark:text-slate-400">Divalidasi oleh</h3>
                        <p class="mt-1 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $order->verifier?->name ?? '-' }}</p>
                        <p class="text-sm text-slate-600 dark:text-slate-400">{{ $order->verified_at?->locale('id')->isoFormat('D MMMM YYYY, HH:mm') }}</p>
                    </div>
                @endif

                @if ($order->status === OrderStatus::Ditolak)
                    <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <h3 class="text-xs font-semibold text-slate-500 dark:text-slate-400">Ditolak oleh</h3>
                        <p class="mt-1 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $order->verifier?->name ?? '-' }}</p>
                        <p class="text-sm text-slate-600 dark:text-slate-400">{{ $order->verified_at?->locale('id')->isoFormat('D MMMM YYYY, HH:mm') }}</p>
                        @if ($order->rejection_note)
                            <p class="mt-2 text-sm text-red-700 dark:text-red-400"><span class="font-semibold">Alasan:</span> {{ $order->rejection_note }}</p>
                        @endif
                    </div>
                @endif
            </section>

            {{-- Item order --}}
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Item Order</h2>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                            <tr>
                                <th class="px-5 py-3">Produk</th>
                                <th class="px-5 py-3 text-right">Jumlah</th>
                                <th class="px-5 py-3 text-right">Harga</th>
                                <th class="px-5 py-3 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($order->items as $item)
                                <tr>
                                    <td class="px-5 py-3">
                                        <span class="font-medium text-slate-900 dark:text-slate-100">{{ $item->product?->name ?? '-' }}</span>
                                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $item->product?->sku }}</span>
                                    </td>
                                    <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ number_format($item->quantity, 0, ',', '.') }} {{ $item->unit }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ Order::rupiah($item->unit_price) }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums font-semibold text-slate-900 dark:text-slate-100">{{ Order::rupiah($item->line_total) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="border-t-2 border-slate-300 bg-slate-50 font-semibold dark:border-slate-700 dark:bg-slate-800/50">
                            <tr>
                                <td colspan="3" class="px-5 py-3 text-right text-slate-900 dark:text-slate-100">Total</td>
                                <td class="px-5 py-3 text-right tabular-nums text-lg text-slate-900 dark:text-slate-100">{{ Order::rupiah($order->total) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        </x-page-overlap>

        {{-- Dialog validasi --}}
        <template x-if="verifyDialog">
            <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="verify-title">
                <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                    <div class="fixed inset-0 bg-slate-900/75 transition-opacity dark:bg-slate-950/90" x-on:click="closeVerify()"></div>
                    <span class="hidden sm:inline-block sm:h-screen sm:align-middle">&#8203;</span>
                    <div class="inline-block w-full max-w-md transform overflow-hidden rounded-xl bg-white text-left align-bottom shadow-xl transition-all dark:bg-slate-900 sm:my-8 sm:align-middle" x-ref="verifyDialog" x-on:keydown.tab="trap($event, $refs.verifyDialog)">
                        <form method="post" action="{{ route('asm.order-recap.verify', $order) }}" x-on:submit="submitting = true">
                            @csrf
                            <div class="p-6">
                                <h3 id="verify-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Validasi Order</h3>
                                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                                    Validasi order <span class="font-semibold font-mono">{{ $order->number }}</span>? Stok akan dikurangi dan tidak bisa dibatalkan.
                                </p>
                            </div>
                            <div class="flex gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <button type="button" x-on:click="closeVerify()" :disabled="submitting" class="flex-1 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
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

        {{-- Dialog tolak --}}
        <template x-if="rejectDialog">
            <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="reject-title">
                <div class="flex min-h-screen items-end justify-center px-4 pb-20 pt-4 text-center sm:block sm:p-0">
                    <div class="fixed inset-0 bg-slate-900/75 transition-opacity dark:bg-slate-950/90" x-on:click="closeReject()"></div>
                    <span class="hidden sm:inline-block sm:h-screen sm:align-middle">&#8203;</span>
                    <div class="inline-block w-full max-w-md transform overflow-hidden rounded-xl bg-white text-left align-bottom shadow-xl transition-all dark:bg-slate-900 sm:my-8 sm:align-middle" x-ref="rejectDialog" x-on:keydown.tab="trap($event, $refs.rejectDialog)">
                        <form method="post" action="{{ route('asm.order-recap.reject', $order) }}" x-on:submit="submitting = true">
                            @csrf
                            <div class="p-6">
                                <h3 id="reject-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Tolak Order</h3>
                                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                                    Tolak order <span class="font-semibold font-mono">{{ $order->number }}</span>? Stok tidak akan dikurangi.
                                </p>
                                <div class="mt-4">
                                    <label for="note" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Alasan penolakan <span class="text-red-600">*</span></label>
                                    <textarea name="note" id="note" rows="4" required maxlength="500" x-model="rejectNote" placeholder="Jelaskan alasan penolakan..." class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400"></textarea>
                                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Maksimal 500 karakter</p>
                                </div>
                            </div>
                            <div class="flex gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4 dark:border-slate-800 dark:bg-slate-800/50">
                                <button type="button" x-on:click="closeReject()" :disabled="submitting" class="flex-1 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
                                    Batal
                                </button>
                                <button type="submit" :disabled="submitting || rejectNote.trim() === ''" class="flex-1 rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-red-600 dark:hover:bg-red-500">
                                    <span x-show="! submitting">Tolak</span>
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
