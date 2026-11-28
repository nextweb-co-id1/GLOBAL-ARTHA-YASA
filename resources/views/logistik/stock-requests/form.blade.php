{{--
    Form ajukan / ubah pengajuan Input Stok atau Edit Stok.
    Variabel: $stockRequest, $mode ('create'|'edit'), $from (pengajuan ditolak yang diajukan ulang),
    $products (SKU aktif), $areas (area aktif), $stockMap ({"productId:areaId": stok}), $route, $isInput.
--}}
@php
    $isCreate = $mode === 'create';
    $title = $isInput ? 'Input Stok' : 'Edit Stok';
    $pageTitle = $isCreate ? 'Ajukan '.$title : 'Ubah Pengajuan '.$title;
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $input = 'mt-1.5 block w-full';
    $attachmentUrl = $isCreate ? null : $stockRequest->attachment_url;
@endphp

<x-logistik-layout :title="$pageTitle" :breadcrumbs="[
    ['label' => $title, 'url' => route($route.'.index')],
    ['label' => $isCreate ? 'Ajukan' : 'Ubah'],
]" :flash="false">
    <x-page-header label="STOK" :title="$pageTitle"
                   :subtitle="$isInput ? 'Tambahkan jumlah stok yang masuk ke gudang area.' : 'Isi angka stok yang benar hasil hitung fisik.'">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$isCreate ? route($route.'.index') : route($route.'.show', $stockRequest)">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        @if ($from)
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                Mengajukan ulang pengajuan yang ditolak.
                @if ($from->rejection_note)
                    Catatan Master: <span class="font-semibold">{{ $from->rejection_note }}</span>
                @endif
            </p>
        @endif

        @if ($errors->has('submitted_by') || $errors->has('status'))
            <p role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                {{ $errors->first('submitted_by') ?: $errors->first('status') }}
            </p>
        @endif

        <form method="POST" enctype="multipart/form-data" novalidate
              action="{{ $isCreate ? route($route.'.store') : route($route.'.update', $stockRequest) }}"
              x-data="{
                  submitting: false,
                  product: @js((string) old('product_id', $stockRequest->product_id ?? '')),
                  area: @js((string) old('area_id', $stockRequest->area_id ?? '')),
                  qty: @js((string) old('quantity', $stockRequest->quantity ?? '')),
                  stocks: @js((object) $stockMap),
                  isInput: @js($isInput),
                  get current() { return (this.product && this.area) ? (this.stocks[this.product + ':' + this.area] ?? 0) : null },
                  get after() {
                      if (this.current === null || this.qty === '' || isNaN(parseInt(this.qty))) return null;
                      return this.isInput ? this.current + parseInt(this.qty) : parseInt(this.qty);
                  },
                  fmt(n) { return new Intl.NumberFormat('id-ID').format(n) },
              }"
              x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
              class="flex flex-col gap-6">
            @csrf
            @unless ($isCreate)
                @method('PUT')
            @endunless

            <section aria-labelledby="card-stock-heading" class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                    <h2 id="card-stock-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data stok</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Hanya SKU aktif yang sudah disetujui dan area aktif.</p>
                </div>
                <div class="grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2">
                    <div class="min-w-0 md:col-span-2">
                        <x-input-label for="product_id" value="Produk" />
                        <x-select-input id="product_id" name="product_id" class="{{ $input }} h-11" x-model="product" required>
                            <option value="">Pilih produk</option>
                            @foreach ($products as $p)
                                <option value="{{ $p->id }}" @selected((string) old('product_id', $stockRequest->product_id) === (string) $p->id)>{{ $p->name }} — {{ $p->sku }} ({{ $p->unit_label }})</option>
                            @endforeach
                        </x-select-input>
                        <x-input-error :messages="$errors->get('product_id')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="area_id" value="Area" />
                        <x-select-input id="area_id" name="area_id" class="{{ $input }} h-11" x-model="area" required>
                            <option value="">Pilih area</option>
                            @foreach ($areas as $a)
                                <option value="{{ $a->id }}" @selected((string) old('area_id', $stockRequest->area_id) === (string) $a->id)>{{ $a->name }}</option>
                            @endforeach
                        </x-select-input>
                        <x-input-error :messages="$errors->get('area_id')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="quantity" :value="$isInput ? 'Jumlah stok masuk' : 'Stok baru (hasil hitung)'" />
                        <x-text-input id="quantity" name="quantity" type="number" inputmode="numeric" min="{{ $isInput ? 1 : 0 }}" step="1"
                                      class="{{ $input }}" :value="old('quantity', $stockRequest->quantity)" x-model="qty" required aria-describedby="quantity-hint" />
                        <p id="quantity-hint" class="{{ $hint }}">{{ $isInput ? 'Jumlah yang ditambahkan, dalam satuan produk.' : 'Angka stok yang benar sekarang, bukan selisihnya.' }}</p>
                        <x-input-error :messages="$errors->get('quantity')" class="mt-1.5" />
                    </div>

                    {{-- Ringkasan stok (live) --}}
                    <div class="md:col-span-2" aria-live="polite">
                        <dl x-show="current !== null" x-cloak class="grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-4 text-sm dark:bg-slate-800/50">
                            <div>
                                <dt class="text-slate-500 dark:text-slate-400">Stok saat ini</dt>
                                <dd class="text-xl font-bold tabular-nums text-slate-900 dark:text-slate-100" x-text="current !== null ? fmt(current) : '-'"></dd>
                            </div>
                            <div>
                                <dt class="text-slate-500 dark:text-slate-400">Stok setelah disetujui</dt>
                                <dd class="text-xl font-bold tabular-nums text-blue-700 dark:text-blue-400" x-text="after !== null ? fmt(after) : '-'"></dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </section>

            <section aria-labelledby="card-reason-heading" class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                    <h2 id="card-reason-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Alasan & bukti</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Dibaca Master saat memutuskan pengajuan.</p>
                </div>
                <div class="grid grid-cols-1 gap-y-5 p-5 sm:p-6">
                    <div class="min-w-0">
                        <x-input-label for="reason" value="Alasan" />
                        <textarea id="reason" name="reason" rows="3" maxlength="1000" required
                                  placeholder="{{ $isInput ? 'Mis. Kiriman pabrik, surat jalan SJ-0123' : 'Mis. Hasil stock opname 24 Nov, selisih karena barang rusak' }}"
                                  class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('reason', $stockRequest->reason) }}</textarea>
                        <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="attachment">Lampiran <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                        @if ($attachmentUrl)
                            <p class="mt-1.5 text-sm">
                                <a href="{{ $attachmentUrl }}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline dark:text-blue-400">Lihat lampiran saat ini</a>
                            </p>
                            <label class="mt-2 inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                <input type="checkbox" name="remove_attachment" value="1" class="rounded border-slate-300 text-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900">
                                Hapus lampiran saat ini
                            </label>
                        @endif
                        <input id="attachment" name="attachment" type="file" accept="image/jpeg,image/png,image/webp,application/pdf"
                               aria-describedby="attachment-hint"
                               class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-blue-800 hover:file:bg-blue-100 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                        <p id="attachment-hint" class="{{ $hint }}">Foto surat jalan / bukti opname. JPG, PNG, WEBP, atau PDF, maks. 4 MB.{{ $attachmentUrl ? ' File baru menggantikan lampiran lama.' : '' }}</p>
                        <x-input-error :messages="$errors->get('attachment')" class="mt-1.5" />
                    </div>
                </div>
            </section>

            <div class="flex flex-col-reverse gap-3 md:flex-row md:justify-end">
                <a href="{{ $isCreate ? route($route.'.index') : route($route.'.show', $stockRequest) }}"
                   class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">Batal</a>
                <button type="submit" x-bind:disabled="submitting"
                        class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500">
                    <span x-text="submitting ? 'Mengirim...' : @js($isCreate ? 'Ajukan' : 'Simpan perubahan')">{{ $isCreate ? 'Ajukan' : 'Simpan perubahan' }}</span>
                </button>
            </div>
        </form>
    </x-page-overlap>
</x-logistik-layout>
