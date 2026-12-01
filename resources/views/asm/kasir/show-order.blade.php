{{--
    Kasir - Detail Order: info order + riwayat pembayaran + form catat pembayaran.
    Variabel: $bill (Order), $remaining, $isFullyPaid
--}}
@php
    use App\Models\Order;
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-asm-layout title="Detail Tagihan Order" :flash="false">
    <x-page-header label="TRANSAKSI" title="Detail Tagihan Order">
        <x-slot:breadcrumbs>
            <li><a href="{{ route('asm.kasir.index') }}" class="text-blue-700 hover:text-blue-800 dark:text-blue-400">Kasir</a></li>
            <li>{{ $bill->number }}</li>
        </x-slot:breadcrumbs>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        {{-- Info Order --}}
        <section class="{{ $card }} p-5">
            <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Informasi Order</h2>
            <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-slate-600 dark:text-slate-400">No. Order</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900 dark:text-slate-100">{{ $bill->number }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-600 dark:text-slate-400">Tanggal</dt>
                    <dd class="mt-0.5 text-slate-900 dark:text-slate-100">{{ \Carbon\Carbon::parse($bill->order_date)->isoFormat('D MMMM Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-600 dark:text-slate-400">Outlet</dt>
                    <dd class="mt-0.5 text-slate-900 dark:text-slate-100">{{ $bill->outlet->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-600 dark:text-slate-400">Sales</dt>
                    <dd class="mt-0.5 text-slate-900 dark:text-slate-100">{{ $bill->creator->name ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-600 dark:text-slate-400">Total</dt>
                    <dd class="mt-0.5 text-lg font-bold text-slate-900 dark:text-slate-100">{{ Order::rupiah($bill->total) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-600 dark:text-slate-400">Sudah Dibayar</dt>
                    <dd class="mt-0.5 text-lg font-semibold text-emerald-700 dark:text-emerald-400">{{ Order::rupiah($bill->paid_amount) }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-xs text-slate-600 dark:text-slate-400">Sisa Tagihan</dt>
                    <dd class="mt-0.5 text-2xl font-bold {{ $isFullyPaid ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400' }}">
                        {{ Order::rupiah($remaining) }}
                        @if ($isFullyPaid)
                            <span class="ml-2 text-sm font-semibold text-emerald-700 dark:text-emerald-400">(Lunas)</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        {{-- Riwayat Pembayaran --}}
        @if ($bill->payments->isNotEmpty())
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Riwayat Pembayaran</h2>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($bill->payments as $payment)
                        <div class="p-5">
                            <div class="flex items-start justify-between gap-4">
                                <div class="flex-1">
                                    <p class="font-semibold text-slate-900 dark:text-slate-100">{{ Order::rupiah($payment->amount) }}</p>
                                    <p class="mt-0.5 text-sm text-slate-700 dark:text-slate-300">
                                        {{ \Carbon\Carbon::parse($payment->paid_at)->isoFormat('D MMMM Y') }} · {{ $payment->methodLabel }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-600 dark:text-slate-400">
                                        Dicatat oleh {{ $payment->creator->name ?? '-' }}
                                    </p>
                                    @if ($payment->notes)
                                        <p class="mt-2 text-sm text-slate-700 dark:text-slate-300">{{ $payment->notes }}</p>
                                    @endif
                                </div>
                                @if ($payment->proof_path)
                                    <a href="{{ route('asm.kasir.payment-proof', $payment->id) }}" target="_blank" class="text-sm font-medium text-blue-700 hover:text-blue-800 dark:text-blue-400">Lihat Bukti</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Form Catat Pembayaran --}}
        @unless ($isFullyPaid)
            <section class="{{ $card }} p-5">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Catat Pembayaran</h2>
                <form method="post" action="{{ route('asm.kasir.pay-order', $bill->id) }}" enctype="multipart/form-data" class="mt-4 space-y-4" x-data="{ method: '{{ old('method', 'tunai') }}' }">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="paid_at" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Tanggal Pembayaran <span class="text-red-600">*</span></label>
                            <input type="date" name="paid_at" id="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('paid_at') border-red-500 @enderror">
                            @error('paid_at')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="method" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Metode Pembayaran <span class="text-red-600">*</span></label>
                            <select name="method" id="method" x-model="method" required class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('method') border-red-500 @enderror">
                                <option value="tunai">Tunai</option>
                                <option value="transfer">Transfer</option>
                            </select>
                            @error('method')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="amount" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Nominal <span class="text-red-600">*</span></label>
                            <input type="text" inputmode="numeric" data-angka name="amount" id="amount" value="{{ old('amount') }}" data-min="1" data-max="{{ $remaining }}" required placeholder="Maks {{ Order::rupiah($remaining) }}" class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('amount') border-red-500 @enderror">
                            @error('amount')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div x-show="method === 'transfer'">
                            <label for="proof" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Bukti Pembayaran <span class="text-red-600" x-show="method === 'transfer'">*</span></label>
                            <input type="file" name="proof" id="proof" accept=".jpg,.jpeg,.png,.pdf" x-bind:required="method === 'transfer'" class="mt-1 block w-full text-sm text-slate-700 file:mr-4 file:rounded-lg file:border-0 file:bg-blue-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-blue-700 hover:file:bg-blue-100 dark:text-slate-300 dark:file:bg-blue-900 dark:file:text-blue-300 @error('proof') text-red-600 @enderror">
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">JPG, PNG, atau PDF. Maks 2 MB.</p>
                            @error('proof')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label for="notes" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan</label>
                            <textarea name="notes" id="notes" rows="2" maxlength="500" class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('notes') border-red-500 @enderror">{{ old('notes') }}</textarea>
                            @error('notes')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2 dark:bg-blue-600 dark:hover:bg-blue-500">
                            Catat Pembayaran
                        </button>
                        <a href="{{ route('asm.kasir.index') }}" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
                            Kembali
                        </a>
                    </div>
                </form>
            </section>
        @endunless
    </x-page-overlap>
</x-asm-layout>
