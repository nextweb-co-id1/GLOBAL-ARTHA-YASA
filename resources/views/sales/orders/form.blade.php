{{--
    Form order (Take Order & Order manual). Checklist SKU (cari + filter kategori), jumlah − / +
    (min 1, maks stok tersedia di area outlet), catatan, ringkasan sticky (di atas bottom nav di mobile),
    dialog konfirmasi sebelum simpan. Alpine "orderForm" (resources/js/orders.js).
    Variabel: $outlet (dengan area), $visit (Visit|null, Take Order), $products (array ringan), $categories.
--}}
@php
    use App\Models\Visit;
    use Illuminate\Support\Facades\Route;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btnPrimary = 'inline-flex h-12 w-full items-center justify-center rounded-lg bg-blue-800 px-6 text-base font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnStep = 'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white text-lg font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogPrimary = $dialogBtn.' bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500';

    // Halaman Kunjungan Sales dibuat terpisah: pakai bila route-nya sudah ada.
    $visitsUrl = null;
    if ($visit) {
        $visitsUrl = match (true) {
            Route::has('sales.visits.index') => route('sales.visits.index'),
            Route::has('sales.visits.show') => route('sales.visits.show', $visit),
            default => route('sales.orders.index'),
        };
    }
    $backUrl = $visit ? $visitsUrl : route('sales.orders.create');
    $oldItems = collect(old('items', []))->filter(fn ($q) => is_scalar($q))->all();
@endphp

<x-sales-layout :title="$visit ? 'Take Order' : 'Buat Order'" :breadcrumbs="$visit ? [
    ['label' => 'Kunjungan', 'url' => $visitsUrl],
    ['label' => 'Take Order'],
] : [
    ['label' => 'Order', 'url' => route('sales.orders.index')],
    ['label' => 'Buat order'],
]" :flash="false">
    <x-page-header label="TRANSAKSI" :title="$visit ? 'Take Order' : 'Buat Order'" :subtitle="$outlet->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$backUrl">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap>
        <form method="POST" action="{{ route('sales.orders.store', $outlet) }}" novalidate x-ref="form"
              x-data="orderForm(@js(['products' => $products, 'initial' => $oldItems]))"
              x-on:submit="ask($event)" x-on:pageshow.window="submitting = false"
              x-on:keydown.escape.window="close()" class="space-y-4">
            @csrf
            @if ($visit)
                <input type="hidden" name="visit_id" value="{{ $visit->id }}">
            @endif
            <template x-for="l in lines" x-bind:key="l.id">
                <input type="hidden" x-bind:name="'items[' + l.id + ']'" x-bind:value="l.qty">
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
                    <p class="text-xs font-semibold uppercase tracking-wider text-blue-700 dark:text-blue-400">Order dari kunjungan {{ Visit::clock($visit->check_in_at) }}</p>
                @endif
                <h2 id="outlet-title" class="mt-1 break-words text-lg font-bold text-slate-900 dark:text-slate-100">{{ $outlet->name }}</h2>
                <p class="mt-0.5 flex flex-wrap gap-x-3 text-sm">
                    <span class="text-slate-500 dark:text-slate-400">{{ $outlet->code }}</span>
                    <span class="text-slate-500 dark:text-slate-400">{{ $outlet->area?->name }}</span>
                    <span class="font-bold {{ $outlet->order_status?->textClass() }}">{{ $outlet->order_status_label }}</span>
                </p>
            </section>

            {{-- Checklist SKU --}}
            <section aria-labelledby="products-title" class="{{ $card }}">
                <div class="space-y-3 border-b border-slate-200 p-4 sm:p-5 dark:border-slate-800">
                    <h2 id="products-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Produk</h2>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="min-w-0 sm:col-span-2">
                            <x-input-label for="product-q" value="Cari produk" />
                            <x-text-input id="product-q" type="search" class="mt-1.5 block h-11 w-full" x-model.debounce.200ms="q" placeholder="Nama atau SKU..." autocomplete="off" />
                        </div>
                        <div class="min-w-0">
                            <x-input-label for="product-category" value="Kategori" />
                            <x-select-input id="product-category" class="mt-1.5 block h-11 w-full" x-model="category">
                                <option value="">Semua</option>
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat }}">{{ $cat }}</option>
                                @endforeach
                            </x-select-input>
                        </div>
                    </div>
                </div>

                @if ($products->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Belum ada produk aktif yang bisa dipesan.</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="p in list" x-bind:key="p.id">
                            <li class="px-4 py-3 sm:px-5" x-bind:class="p.stock < 1 ? 'opacity-60' : (isSelected(p) ? 'bg-blue-50/60 dark:bg-blue-500/5' : '')">
                                <div class="flex items-start gap-3">
                                    <input type="checkbox" x-bind:id="'product-' + p.id" x-bind:checked="isSelected(p)" x-bind:disabled="p.stock < 1"
                                           x-on:change="toggle(p)"
                                           class="mt-0.5 h-5 w-5 shrink-0 rounded border-slate-300 text-blue-800 focus:ring-blue-700 disabled:cursor-not-allowed dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500 dark:focus:ring-blue-500">
                                    <label x-bind:for="'product-' + p.id" class="min-w-0 flex-1" x-bind:class="p.stock < 1 ? 'cursor-not-allowed' : 'cursor-pointer'">
                                        <span class="block break-words font-semibold text-slate-900 dark:text-slate-100" x-text="p.name"></span>
                                        <span class="mt-0.5 flex flex-wrap gap-x-3 text-xs">
                                            <span class="text-slate-500 dark:text-slate-400" x-text="p.sku"></span>
                                            <span class="text-slate-500 dark:text-slate-400" x-text="p.unit"></span>
                                            <span class="font-semibold tabular-nums text-slate-700 dark:text-slate-300" x-text="rupiah(p.price)"></span>
                                            <span class="font-medium tabular-nums" x-bind:class="p.stock < 1 ? 'text-red-700 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'" x-text="'Stok: ' + $angka(p.stock)"></span>
                                        </span>
                                    </label>
                                </div>

                                <div x-show="isSelected(p)" x-cloak class="mt-2 flex flex-wrap items-center justify-between gap-3 pl-8">
                                    <div class="flex items-center gap-2" role="group" x-bind:aria-label="'Jumlah ' + p.name">
                                        <button type="button" class="{{ $btnStep }}" x-on:click="step(p, -1)" x-bind:disabled="selected[p.id] <= 1" x-bind:aria-label="'Kurangi ' + p.name">−</button>
                                        <input type="text" inputmode="numeric" data-angka x-bind:value="$angka(selected[p.id])"
                                               x-on:change="setQty(p, $event.target.value); $event.target.value = $angka(selected[p.id])"
                                               x-bind:aria-label="'Jumlah ' + p.name"
                                               class="h-11 w-20 rounded-md border-slate-300 bg-white text-center text-base tabular-nums text-slate-900 shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500">
                                        <button type="button" class="{{ $btnStep }}" x-on:click="step(p, 1)" x-bind:disabled="selected[p.id] >= p.stock" x-bind:aria-label="'Tambah ' + p.name">+</button>
                                    </div>
                                    <p class="text-sm font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="rupiah((selected[p.id] || 0) * p.price)"></p>
                                </div>
                            </li>
                        </template>
                        <li x-show="list.length === 0" x-cloak class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Tidak ada produk yang cocok.</li>
                    </ul>
                @endif
                <x-input-error :messages="$errors->get('items')" class="px-4 pb-4 sm:px-5" />
            </section>

            {{-- Catatan --}}
            <section class="{{ $card }} p-4 sm:p-5">
                <x-input-label for="notes">Catatan order <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <textarea id="notes" name="notes" rows="3" maxlength="1000" class="{{ $textarea }}" placeholder="Mis. kirim sebelum jam 10">{{ old('notes') }}</textarea>
                <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
            </section>

            {{-- Ringkasan (sticky) --}}
            <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">Order akan menunggu verifikasi ASM. Stok baru dipotong setelah order diverifikasi.</p>

            <section aria-label="Ringkasan order" class="{{ $card }} sticky bottom-[calc(88px+env(safe-area-inset-bottom))] z-20 flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5 lg:bottom-4">
                <p class="text-sm text-slate-700 dark:text-slate-300" aria-live="polite">
                    <span class="tabular-nums" x-text="count + ' produk · ' + $angka(totalQty) + ' unit · '">0 produk · 0 unit · </span>
                    <span class="font-bold tabular-nums text-slate-900 dark:text-slate-100" x-text="'Total ' + rupiah(total)">Total Rp 0</span>
                </p>
                <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="! count || submitting">
                    <span x-text="submitting ? 'Menyimpan...' : 'Simpan Order'">Simpan Order</span>
                </button>
            </section>

            {{-- Dialog konfirmasi --}}
            <div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
                <div x-show="dialog" x-on:click="close()" aria-hidden="true" class="absolute inset-0 bg-slate-900/60"></div>
                <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="order-confirm-title"
                     x-on:keydown.tab="trap($event)"
                     class="relative flex max-h-[85vh] w-full max-w-md flex-col rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
                    <h2 id="order-confirm-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Simpan order?</h2>
                    <p class="mt-1 break-words text-sm text-slate-600 dark:text-slate-400">{{ $outlet->name }} · {{ $outlet->code }}</p>

                    <ul class="mt-4 min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto border-y border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                        <template x-for="l in lines" x-bind:key="l.id">
                            <li class="flex justify-between gap-3 py-2">
                                <span class="min-w-0">
                                    <span class="block break-words font-medium text-slate-900 dark:text-slate-100" x-text="l.name"></span>
                                    <span class="block text-xs tabular-nums text-slate-500 dark:text-slate-400" x-text="l.qty + ' × ' + rupiah(l.price) + ' (' + l.unit + ')'"></span>
                                </span>
                                <span class="shrink-0 font-semibold tabular-nums text-slate-900 dark:text-slate-100" x-text="rupiah(l.subtotal)"></span>
                            </li>
                        </template>
                    </ul>
                    <p class="mt-3 flex justify-between text-base font-bold text-slate-900 dark:text-slate-100">
                        <span>Total</span><span class="tabular-nums" x-text="rupiah(total)"></span>
                    </p>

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
