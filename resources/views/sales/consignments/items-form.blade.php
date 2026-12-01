{{--
    Form Lapor terjual & Retur konsinyasi (manual & dari kunjungan). Daftar produk yang dititipkan
    di outlet: nama + SKU, "Sisa di outlet", harga titip, jumlah − / + (maks sisa tersedia), subtotal.
    Retur: kondisi Baik/Rusak per baris + alasan wajib. Ringkasan sticky + dialog konfirmasi.
    Memakai Alpine "consignmentItemsForm" (resources/js/consignments.js).
    Variabel: $mode ('lapor'|'retur'), $outlet (dengan area), $visit (Visit|null),
    $products (ConsignmentService::outletStockLines), $summary (outletSummary).
--}}
@php
    use App\Models\ConsignmentDocument;
    use App\Models\Visit;

    $isRetur = $mode === 'retur';
    $title = $isRetur ? 'Retur Barang' : 'Lapor Terjual';
    $action = $isRetur ? route('sales.consignments.return.store', $outlet) : route('sales.consignments.report.store', $outlet);
    $backUrl = $visit ? (Route::has('sales.visits.index') ? route('sales.visits.index') : route('sales.consignments.index')) : ($isRetur ? route('sales.consignments.return.create') : route('sales.consignments.report.create'));

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btnPrimary = 'inline-flex h-12 w-full items-center justify-center rounded-lg bg-blue-800 px-6 text-base font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnStep = 'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white text-lg font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $radio = 'h-4 w-4 border-slate-300 text-blue-800 focus:ring-blue-700 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500 dark:focus:ring-blue-500';
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogPrimary = $dialogBtn.' bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500';

    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $oldItems = collect(old('items', []))->filter(fn ($v) => is_scalar($v) || is_array($v))->all();
@endphp

<x-sales-layout :title="$title" :breadcrumbs="$visit ? [
    ['label' => 'Kunjungan', 'url' => (Route::has('sales.visits.index') ? route('sales.visits.index') : route('sales.consignments.index'))],
    ['label' => $title],
] : [
    ['label' => 'Konsinyasi', 'url' => route('sales.consignments.index')],
    ['label' => $title],
]" :flash="false">
    <x-page-header label="TRANSAKSI" :title="$title" :subtitle="$outlet->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$backUrl">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap>
        <form method="POST" action="{{ $action }}" novalidate x-ref="form"
              x-data="consignmentItemsForm(@js(['mode' => $mode, 'products' => $products, 'initial' => $oldItems, 'reason' => (string) old('reason', '')]))"
              x-on:submit="ask($event)" x-on:pageshow.window="submitting = false"
              x-on:keydown.escape.window="close()" class="space-y-4">
            @csrf
            @if ($visit)
                <input type="hidden" name="visit_id" value="{{ $visit->id }}">
            @endif
            <template x-for="l in lines" x-bind:key="l.id">
                <span>
                    @if ($isRetur)
                        <input type="hidden" x-bind:name="'items[' + l.id + '][qty]'" x-bind:value="l.qty">
                        <input type="hidden" x-bind:name="'items[' + l.id + '][condition]'" x-bind:value="l.condition">
                    @else
                        <input type="hidden" x-bind:name="'items[' + l.id + ']'" x-bind:value="l.qty">
                    @endif
                </span>
            </template>

            @include('master.users._flash')

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    <ul class="space-y-1">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Outlet --}}
            <section aria-labelledby="outlet-title" class="{{ $card }} p-4 sm:p-5 {{ $visit ? 'border-l-4 border-l-blue-600 dark:border-l-blue-500' : '' }}">
                @if ($visit)
                    <p class="text-xs font-semibold uppercase tracking-wider text-blue-700 dark:text-blue-400">{{ $isRetur ? 'Retur' : 'Lapor terjual' }} dari kunjungan {{ Visit::clock($visit->check_in_at) }}</p>
                @endif
                <h2 id="outlet-title" class="mt-1 break-words text-lg font-bold text-slate-900 dark:text-slate-100">{{ $outlet->name }}</h2>
                <p class="mt-0.5 flex flex-wrap gap-x-3 text-sm">
                    <span class="text-slate-500 dark:text-slate-400">{{ $outlet->code }}</span>
                    <span class="text-slate-500 dark:text-slate-400">{{ $outlet->area?->name }}</span>
                </p>
                <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-700 dark:text-slate-300">
                    <span>Sisa titipan <span class="font-semibold tabular-nums">{{ $num($summary['units']) }} unit · {{ ConsignmentDocument::rupiah($summary['value']) }}</span></span>
                    <span>Sisa tagihan <span class="font-semibold tabular-nums text-amber-700 dark:text-amber-400">{{ ConsignmentDocument::rupiah($summary['outstanding']) }}</span></span>
                </p>
            </section>

            {{-- Produk --}}
            <section aria-labelledby="products-title" class="{{ $card }}">
                <div class="space-y-3 border-b border-slate-200 p-4 sm:p-5 dark:border-slate-800">
                    <div>
                        <h2 id="products-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $isRetur ? 'Barang yang diretur' : 'Barang yang terjual' }}</h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            {{ $isRetur
                                ? 'Barang kondisi baik kembali ke stok area. Barang rusak tidak kembali dan dicatat sebagai kerugian.'
                                : 'Harga mengikuti harga titip terakhir di outlet ini. Total menjadi tagihan outlet.' }}
                        </p>
                    </div>
                    @if ($products->count() > 5)
                        <div>
                            <x-input-label for="product-q" value="Cari produk" />
                            <x-text-input id="product-q" type="search" class="mt-1.5 block h-11 w-full" x-model.debounce.200ms="q" placeholder="Nama atau SKU..." autocomplete="off" />
                        </div>
                    @endif
                </div>

                @if ($products->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Tidak ada stok konsinyasi di outlet ini.</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="p in list" x-bind:key="p.id">
                            <li class="px-4 py-3 sm:px-5" x-bind:class="p.stock < 1 ? 'opacity-60' : ((qty[p.id] || 0) > 0 ? 'bg-blue-50/60 dark:bg-blue-500/5' : '')">
                                <p class="break-words font-semibold text-slate-900 dark:text-slate-100" x-text="p.name"></p>
                                <p class="mt-0.5 flex flex-wrap gap-x-3 text-xs">
                                    <span class="text-slate-500 dark:text-slate-400" x-text="p.sku"></span>
                                    <span class="font-semibold tabular-nums text-slate-700 dark:text-slate-300" x-text="'Harga titip ' + rupiah(p.price)"></span>
                                    <span class="font-medium tabular-nums" x-bind:class="p.stock < 1 ? 'text-red-700 dark:text-red-400' : 'text-blue-700 dark:text-blue-400'" x-text="'Sisa di outlet: ' + $angka(p.stock)"></span>
                                    <span class="tabular-nums text-amber-700 dark:text-amber-400" x-show="p.quantity > p.stock" x-text="'(' + $angka(p.quantity - p.stock) + ' menunggu validasi)'"></span>
                                </p>

                                <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex items-center gap-2" role="group" x-bind:aria-label="'Jumlah ' + p.name">
                                        <button type="button" class="{{ $btnStep }}" x-on:click="step(p, -1)" x-bind:disabled="(qty[p.id] || 0) <= 0" x-bind:aria-label="'Kurangi ' + p.name">−</button>
                                        <input type="text" inputmode="numeric" data-angka x-bind:value="$angka(qty[p.id])" x-bind:disabled="p.stock < 1"
                                               x-on:change="setQty(p, $event.target.value); $event.target.value = $angka(qty[p.id])"
                                               x-bind:aria-label="'Jumlah {{ $isRetur ? 'retur' : 'terjual' }} ' + p.name"
                                               class="h-11 w-20 rounded-md border-slate-300 bg-white text-center text-base tabular-nums text-slate-900 shadow-sm focus:border-blue-700 focus:ring-blue-700 disabled:cursor-not-allowed dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500">
                                        <button type="button" class="{{ $btnStep }}" x-on:click="step(p, 1)" x-bind:disabled="(qty[p.id] || 0) >= p.stock" x-bind:aria-label="'Tambah ' + p.name">+</button>
                                    </div>
                                    @if ($isRetur)
                                        <fieldset class="flex items-center gap-4 text-sm">
                                            <legend class="sr-only" x-text="'Kondisi ' + p.name"></legend>
                                            <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-1.5 text-slate-700 dark:text-slate-300">
                                                <input type="radio" value="baik" class="{{ $radio }}" x-bind:name="'condition-' + p.id" x-model="condition[p.id]"> Baik
                                            </label>
                                            <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-1.5 text-slate-700 dark:text-slate-300">
                                                <input type="radio" value="rusak" class="{{ $radio }}" x-bind:name="'condition-' + p.id" x-model="condition[p.id]"> Rusak
                                            </label>
                                        </fieldset>
                                    @endif
                                    <p class="text-sm font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="rupiah((qty[p.id] || 0) * p.price)"></p>
                                </div>
                            </li>
                        </template>
                        <li x-show="list.length === 0" x-cloak class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Tidak ada produk yang cocok.</li>
                    </ul>
                @endif
                <x-input-error :messages="$errors->get('items')" class="px-4 pb-4 sm:px-5" />
            </section>

            {{-- Alasan (retur) / Catatan (lapor) --}}
            <section class="{{ $card }} p-4 sm:p-5">
                @if ($isRetur)
                    <x-input-label for="reason">Alasan retur <span class="text-red-700 dark:text-red-400">*</span></x-input-label>
                    <textarea id="reason" name="reason" rows="3" maxlength="1000" required x-model="reason" class="{{ $textarea }}" placeholder="Mis. barang tidak laku, kemasan rusak, mendekati kedaluwarsa"></textarea>
                    <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
                @else
                    <x-input-label for="notes">Catatan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                    <textarea id="notes" name="notes" rows="3" maxlength="1000" class="{{ $textarea }}" placeholder="Mis. laporan penjualan minggu ini">{{ old('notes') }}</textarea>
                    <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
                @endif
            </section>

            @unless ($isRetur)
                {{-- Pembayaran (hanya lapor) --}}
                <section x-data="{
                        amountRaw: {{ (int) old('payment_amount', 0) }},
                        amountText: '{{ number_format((int) old('payment_amount', 0), 0, ',', '.') }}',
                        proofName: '',
                        proofPreview: '',
                        proofIsImage: false,
                        fillTotal() {
                            this.amountRaw = total;
                            this.amountText = rupiah(total);
                        },
                        setAmount(value) {
                            const digits = String(value).replace(/[^0-9]/g, '');
                            this.amountRaw = digits ? parseInt(digits, 10) : 0;
                            this.amountText = digits ? rupiah(this.amountRaw) : '';
                        },
                        pickProof(event) {
                            const file = event.target.files[0];
                            this.proofName = file ? file.name : '';
                            this.proofIsImage = file ? /^image\//.test(file.type) : false;
                            this.proofPreview = (file && this.proofIsImage) ? URL.createObjectURL(file) : '';
                        },
                    }"
                        class="{{ $card }} p-4 sm:p-5">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Pembayaran</h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Nominal dibayar outlet untuk laporan ini. Isi 0 bila barang terjual tapi belum dibayar. Maksimal total terjual dan sisa tagihan.</p>

                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="payment_amount">Nominal dibayar <span class="text-red-700 dark:text-red-400">*</span></x-input-label>
                            <div class="mt-1.5 flex gap-2">
                                <input type="text" id="payment_amount" inputmode="numeric" autocomplete="off" :value="amountText"
                                       x-on:input="setAmount($event.target.value)"
                                       placeholder="0"
                                       class="h-11 w-full rounded-md border-slate-300 bg-white px-3 text-base tabular-nums text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500">
                                <button type="button" x-on:click="fillTotal()" :disabled="! total"
                                        class="h-11 shrink-0 rounded-md border border-blue-700 px-3 text-xs font-semibold text-blue-800 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-blue-500 dark:text-blue-400 dark:hover:bg-blue-950">
                                    Isi Sesuai Total
                                </button>
                            </div>
                            <input type="hidden" name="payment_amount" :value="amountRaw">
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Total terjual: <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="rupiah(total)"></span></p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-show="total > amountRaw">Sisa <span class="font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="rupiah(Math.max(0, total - amountRaw))"></span> menjadi piutang outlet setelah laporan divalidasi ASM.</p>
                            <x-input-error :messages="$errors->get('payment_amount')" class="mt-1.5" />
                        </div>
                        <div x-show="amountRaw > 0" x-cloak>
                            <x-input-label for="paid_at">Tanggal pembayaran <span class="text-red-700 dark:text-red-400">*</span></x-input-label>
                            <input type="date" id="paid_at" name="paid_at" value="{{ old('paid_at', now(\App\Models\ConsignmentDocument::TIMEZONE)->toDateString()) }}"
                                   max="{{ now(\App\Models\ConsignmentDocument::TIMEZONE)->toDateString() }}" :required="amountRaw > 0" :disabled="amountRaw < 1"
                                   class="mt-1.5 block h-11 w-full rounded-md border-slate-300 bg-white px-3 text-base text-slate-900 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                            <x-input-error :messages="$errors->get('paid_at')" class="mt-1.5" />
                        </div>
                    </div>

                    <div class="mt-4" x-show="amountRaw > 0" x-cloak>
                        <x-input-label for="payment_proof">Bukti pembayaran / nota lunas <span class="text-red-700 dark:text-red-400">*</span></x-input-label>
                        <input type="file" id="payment_proof" name="payment_proof" accept="image/jpeg,image/png,application/pdf" :required="amountRaw > 0" :disabled="amountRaw < 1"
                               x-on:change="pickProof($event)"
                               class="mt-1.5 block h-11 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-base text-slate-900 shadow-sm file:mr-3 file:rounded-md file:border-0 file:bg-blue-800 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-white hover:file:bg-blue-900 focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Wajib bila nominal lebih dari 0. JPG, PNG, atau PDF. Maksimal 2 MB.</p>
                        <template x-if="proofPreview">
                            <img :src="proofPreview" alt="Pratinjau bukti pembayaran" class="mt-2 max-h-48 w-auto rounded-lg border border-slate-200 dark:border-slate-700">
                        </template>
                        <template x-if="proofName && ! proofIsImage">
                            <p class="mt-2 text-sm font-medium text-slate-700 dark:text-slate-300" x-text="proofName"></p>
                        </template>
                        <x-input-error :messages="$errors->get('payment_proof')" class="mt-1.5" />
                    </div>

                    <div class="mt-4">
                        <x-input-label for="payment_notes">Catatan pembayaran <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                        <textarea id="payment_notes" name="payment_notes" rows="2" maxlength="500" class="{{ $textarea }}" placeholder="Mis. dibayar tunai bersamaan dengan laporan">{{ old('payment_notes') }}</textarea>
                        <x-input-error :messages="$errors->get('payment_notes')" class="mt-1.5" />
                    </div>
                </section>
            @endunless

            {{-- Ringkasan (sticky) --}}
            <section aria-label="Ringkasan" class="{{ $card }} sticky bottom-[calc(88px+env(safe-area-inset-bottom))] z-20 flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5 lg:bottom-4">
                <p class="text-sm text-slate-700 dark:text-slate-300" aria-live="polite">
                    @if ($isRetur)
                        <span class="font-semibold tabular-nums text-emerald-700 dark:text-emerald-400" x-text="goodQty + ' unit kembali ke stok'">0 unit kembali ke stok</span>
                        <span aria-hidden="true">·</span>
                        <span class="font-semibold tabular-nums text-red-700 dark:text-red-400" x-text="damagedQty + ' unit rusak (nilai ' + rupiah(damagedValue) + ')'">0 unit rusak (nilai Rp 0)</span>
                    @else
                        <span class="tabular-nums" x-text="count + ' produk · ' + $angka(totalQty) + ' unit · '">0 produk · 0 unit · </span>
                        <span class="font-bold tabular-nums text-slate-900 dark:text-slate-100" x-text="'Total tagihan ' + rupiah(total)">Total tagihan Rp 0</span>
                    @endif
                    <span class="mt-0.5 block text-xs text-amber-700 dark:text-amber-400">Menunggu validasi ASM; stok konsinyasi dan tagihan berubah setelah divalidasi.</span>
                </p>
                <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="! count || ! ready || submitting">
                    <span x-text="submitting ? 'Menyimpan...' : '{{ $isRetur ? 'Simpan Retur' : 'Simpan Laporan' }}'">{{ $isRetur ? 'Simpan Retur' : 'Simpan Laporan' }}</span>
                </button>
            </section>

            {{-- Dialog konfirmasi --}}
            <div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                <div x-show="dialog" x-on:click="close()" aria-hidden="true" class="absolute inset-0 bg-slate-900/60"></div>
                <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="items-confirm-title"
                     x-on:keydown.tab="trap($event)"
                     class="relative flex max-h-[85vh] w-full max-w-md flex-col rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
                    <h2 id="items-confirm-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $isRetur ? 'Simpan retur?' : 'Simpan lapor terjual?' }}</h2>
                    <p class="mt-1 break-words text-sm text-slate-600 dark:text-slate-400">{{ $outlet->name }} · {{ $outlet->code }}</p>

                    <ul class="mt-4 min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto border-y border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                        <template x-for="l in lines" x-bind:key="l.id">
                            <li class="flex justify-between gap-3 py-2">
                                <span class="min-w-0">
                                    <span class="block break-words font-medium text-slate-900 dark:text-slate-100" x-text="l.name"></span>
                                    <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400" x-text="l.qty + ' × ' + rupiah(l.price)"></span>
                                    @if ($isRetur)
                                        <span class="block text-xs font-bold" x-bind:class="l.condition === 'rusak' ? 'text-red-700 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400'" x-text="l.condition === 'rusak' ? 'Rusak' : 'Baik'"></span>
                                    @endif
                                </span>
                                <span class="shrink-0 font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="rupiah(l.subtotal)"></span>
                            </li>
                        </template>
                    </ul>
                    @if ($isRetur)
                        <p class="mt-3 text-sm text-slate-700 dark:text-slate-300" x-text="goodQty + ' unit kembali ke stok area · ' + damagedQty + ' unit rusak (nilai ' + rupiah(damagedValue) + ')'"></p>
                    @else
                        <p class="mt-3 flex justify-between text-base font-bold text-slate-900 dark:text-slate-100">
                            <span>Total tagihan</span><span class="tabular-nums" x-text="rupiah(total)"></span>
                        </p>
                    @endif

                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Periksa lagi</button>
                        <button type="button" data-dialog-autofocus x-on:click="confirm()" class="{{ $dialogPrimary }}" x-bind:disabled="submitting"
                                x-text="submitting ? 'Menyimpan...' : 'Ya, simpan'"></button>
                    </div>
                </div>
            </div>
        </form>
    </x-page-overlap>
</x-sales-layout>
