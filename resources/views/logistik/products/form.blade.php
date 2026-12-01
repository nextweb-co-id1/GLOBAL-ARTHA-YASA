{{--
    Form ajukan / ubah / revisi SKU (Logistik). Variabel: $product, $mode ('create'|'edit'|'change'),
    $units (value => label), $categories (untuk saran kategori).
    'change' = ajukan perubahan data SKU yang sudah disetujui (tanpa SKU & foto, alasan wajib).
--}}
@php
    $isCreate = $mode === 'create';
    $isChange = $mode === 'change';
    $isRejected = ! $isCreate && ! $isChange && $product->approval_status?->value === 'rejected';
    $pageTitle = $isCreate ? 'Ajukan SKU Baru' : ($isChange ? 'Ajukan Perubahan SKU' : ($isRejected ? 'Revisi SKU' : 'Ubah Pengajuan SKU'));
    $action = $isCreate ? route('logistik.products.store')
        : ($isChange ? route('logistik.products.change-request.store', $product) : route('logistik.products.update', $product));
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $optional = 'font-normal text-slate-500 dark:text-slate-400';
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800';
    $cardBody = 'grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2';
    $input = 'mt-1.5 block w-full';
    $photoUrl = $isCreate ? null : $product->photo_url;
    $unit = (string) old('unit', $product->unit?->value ?? 'pcs');
@endphp

<x-logistik-layout :title="$pageTitle" :breadcrumbs="[
    ['label' => 'Input SKU', 'url' => route('logistik.products.index')],
    ['label' => $isCreate ? 'Ajukan' : ($isChange ? 'Ajukan perubahan' : ($isRejected ? 'Revisi' : 'Ubah'))],
]" :flash="false">
    <x-page-header label="PRODUK" :title="$pageTitle"
                   :subtitle="$isChange ? $product->sku.' · data berubah setelah disetujui Master.' : ($isRejected ? 'Perbaiki data sesuai catatan Master, lalu ajukan ulang.' : 'SKU bisa dipakai untuk stok & order setelah disetujui Master.')">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$isCreate ? route('logistik.products.index') : route('logistik.products.show', $product)">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        @if ($isRejected && $product->rejection_note)
            <div role="note" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                <p class="font-semibold">Catatan penolakan Master</p>
                <p class="mt-1 whitespace-pre-line">{{ $product->rejection_note }}</p>
            </div>
        @endif

        @foreach (['changes', 'product_id', 'submitted_by'] as $key)
            @if ($errors->has($key))
                <p role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300">{{ $errors->first($key) }}</p>
            @endif
        @endforeach

        <form method="POST" enctype="multipart/form-data" novalidate
              action="{{ $action }}"
              x-data="{ submitting: false, unit: @js($unit) }"
              x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
              class="flex flex-col gap-6">
            @csrf
            @if (! $isCreate && ! $isChange)
                @method('PUT')
            @endif

            <section aria-labelledby="card-product-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="card-product-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data produk</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Identitas produk yang tampil di stok, order, dan laporan.</p>
                </div>
                <div class="{{ $cardBody }}">
                    <div class="min-w-0 md:col-span-2">
                        <x-input-label for="name" value="Nama produk" />
                        <x-text-input id="name" name="name" type="text" class="{{ $input }}" :value="old('name', $product->name)" required maxlength="150" autocomplete="off" />
                        <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                    </div>

                    @unless ($isChange)
                    <div class="min-w-0">
                        <x-input-label for="sku">SKU <span class="{{ $optional }}">(opsional)</span></x-input-label>
                        <x-text-input id="sku" name="sku" type="text" class="{{ $input }} uppercase" :value="old('sku', $isCreate ? '' : $product->sku)"
                                      maxlength="50" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="sku-hint" />
                        <p id="sku-hint" class="{{ $hint }}">{{ $isCreate ? 'Kosongkan untuk nomor otomatis (PRD-0001).' : 'Kosongkan untuk tetap memakai SKU sekarang.' }}</p>
                        <x-input-error :messages="$errors->get('sku')" class="mt-1.5" />
                    </div>
                    @endunless

                    <div class="min-w-0">
                        <x-input-label for="category">Kategori <span class="{{ $optional }}">(opsional)</span></x-input-label>
                        <x-text-input id="category" name="category" type="text" class="{{ $input }}" :value="old('category', $product->category)"
                                      maxlength="50" list="category-options" autocomplete="off" />
                        <datalist id="category-options">
                            @foreach ($categories as $c)
                                <option value="{{ $c }}"></option>
                            @endforeach
                        </datalist>
                        <x-input-error :messages="$errors->get('category')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="unit" value="Satuan" />
                        <x-select-input id="unit" name="unit" class="{{ $input }} h-11" x-model="unit" required>
                            @foreach ($units as $value => $label)
                                <option value="{{ $value }}" @selected($unit === $value)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                        <x-input-error :messages="$errors->get('unit')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0" x-show="unit !== 'pcs'">
                        <x-input-label for="unit_content">Isi per satuan (pcs) <span class="{{ $optional }}">(opsional)</span></x-input-label>
                        <x-text-input id="unit_content" name="unit_content" type="text" inputmode="numeric" data-angka data-min="1" class="{{ $input }}"
                                      :value="old('unit_content', $product->unit_content)" aria-describedby="unit-content-hint" />
                        <p id="unit-content-hint" class="{{ $hint }}">Mis. 24 untuk 1 dus isi 24 pcs.</p>
                        <x-input-error :messages="$errors->get('unit_content')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="barcode">Barcode <span class="{{ $optional }}">(opsional)</span></x-input-label>
                        <x-text-input id="barcode" name="barcode" type="text" inputmode="numeric" class="{{ $input }}" :value="old('barcode', $product->barcode)" maxlength="50" autocomplete="off" />
                        <x-input-error :messages="$errors->get('barcode')" class="mt-1.5" />
                    </div>
                </div>
            </section>

            <section aria-labelledby="card-price-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="card-price-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Harga & stok minimum</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Harga jual per satuan dipakai untuk omzet. Stok minimum menandai stok "Menipis" di tiap area.</p>
                </div>
                <div class="{{ $cardBody }}">
                    <div class="min-w-0">
                        <x-input-label for="selling_price" value="Harga jual per satuan (Rp)" />
                        <x-text-input id="selling_price" name="selling_price" type="text" inputmode="numeric" data-angka data-min="1" class="{{ $input }}"
                                      :value="old('selling_price', $product->selling_price ?: '')" required maxlength="15" placeholder="15.000" />
                        <x-input-error :messages="$errors->get('selling_price')" class="mt-1.5" />
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="min_stock" value="Stok minimum per area" />
                        <x-text-input id="min_stock" name="min_stock" type="text" inputmode="numeric" data-angka data-min="0" class="{{ $input }}"
                                      :value="old('min_stock', $product->min_stock ?? 0)" required />
                        <x-input-error :messages="$errors->get('min_stock')" class="mt-1.5" />
                    </div>
                </div>
            </section>

            <section aria-labelledby="card-extra-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="card-extra-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $isChange ? 'Deskripsi & alasan' : 'Foto & deskripsi' }}</h2>
                </div>
                <div class="{{ $cardBody }}">
                    @if ($isChange)
                    <div class="min-w-0">
                        <x-input-label for="reason" value="Alasan perubahan" />
                        <textarea id="reason" name="reason" rows="4" maxlength="500" required placeholder="Mis. Harga naik dari distributor per 1 Desember"
                                  class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('reason') }}</textarea>
                        <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
                    </div>
                    @else
                    <div class="min-w-0"
                         x-data="{
                             preview: null, name: '', size: '', error: '',
                             pick(e) {
                                 const f = e.target.files[0];
                                 if (this.preview) URL.revokeObjectURL(this.preview);
                                 this.preview = null; this.name = ''; this.size = ''; this.error = '';
                                 if (! f) return;
                                 if (! ['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) { this.error = 'Format harus JPG, PNG, atau WEBP.'; e.target.value = ''; return; }
                                 if (f.size > 2 * 1024 * 1024) { this.error = 'Ukuran foto ' + (f.size / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB, melebihi batas 2 MB.'; e.target.value = ''; return; }
                                 this.preview = URL.createObjectURL(f);
                                 this.name = f.name;
                                 this.size = f.size < 1048576 ? Math.round(f.size / 1024).toLocaleString('id-ID') + ' KB' : (f.size / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB';
                             },
                             clear() { if (this.preview) URL.revokeObjectURL(this.preview); this.preview = null; this.name = ''; this.size = ''; this.$refs.photo.value = ''; },
                         }">
                        <x-input-label for="photo">Foto produk <span class="{{ $optional }}">(opsional)</span></x-input-label>
                        <div x-show="preview" x-cloak class="mt-1.5 flex items-center gap-4 rounded-xl border border-blue-200 bg-blue-50/60 p-3 shadow-sm dark:border-blue-900 dark:bg-blue-950/30">
                            <img x-bind:src="preview" alt="Pratinjau foto produk yang dipilih" class="h-28 w-28 shrink-0 rounded-lg border border-white object-cover shadow-md dark:border-slate-700">
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-semibold text-blue-800 dark:text-blue-300">{{ $photoUrl ? 'Foto baru (mengganti foto saat ini)' : 'Foto dipilih' }}</p>
                                <p class="mt-0.5 truncate text-sm font-medium text-slate-900 dark:text-slate-100" x-text="name"></p>
                                <p class="text-xs text-slate-500 dark:text-slate-400" x-text="size"></p>
                                <button type="button" x-on:click="clear()" class="mt-2 text-sm font-semibold text-red-700 hover:underline dark:text-red-400">Batalkan foto ini</button>
                            </div>
                        </div>
                        <p x-show="error" x-cloak x-text="error" role="alert" class="mt-1.5 text-sm font-semibold text-red-700 dark:text-red-400"></p>
                        @if ($photoUrl)
                            <img src="{{ $photoUrl }}" alt="Foto {{ $product->name }} saat ini" class="mt-1.5 h-24 w-24 rounded-lg border border-slate-200 object-cover dark:border-slate-800">
                            <label class="mt-2 inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                <input type="checkbox" name="remove_photo" value="1" class="rounded border-slate-300 text-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900">
                                Hapus foto saat ini
                            </label>
                        @endif
                        <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="photo-hint"
                               x-ref="photo" x-on:change="pick($event)"
                               class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-blue-800 hover:file:bg-blue-100 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                        <p id="photo-hint" class="{{ $hint }}">JPG, PNG, atau WEBP, maks. 2 MB.</p>
                        <x-input-error :messages="$errors->get('photo')" class="mt-1.5" />
                    </div>
                    @endif
                    <div class="min-w-0">
                        <x-input-label for="description">Deskripsi <span class="{{ $optional }}">(opsional)</span></x-input-label>
                        <textarea id="description" name="description" rows="4" maxlength="2000"
                                  class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('description', $product->description) }}</textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-1.5" />
                    </div>
                </div>
            </section>

            <div class="flex flex-col-reverse gap-3 md:flex-row md:justify-end">
                <a href="{{ $isCreate ? route('logistik.products.index') : route('logistik.products.show', $product) }}"
                   class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">Batal</a>
                <button type="submit" x-bind:disabled="submitting"
                        class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500">
                    @php $submitLabel = $isCreate ? 'Ajukan' : ($isChange ? 'Ajukan perubahan' : ($isRejected ? 'Ajukan ulang' : 'Simpan perubahan')); @endphp
                    <span x-text="submitting ? 'Mengirim...' : @js($submitLabel)">{{ $submitLabel }}</span>
                </button>
            </div>
        </form>
    </x-page-overlap>
</x-logistik-layout>
