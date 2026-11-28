{{--
    Form outlet Sales. mode 'create': daftarkan outlet baru di area kerja (lokasi wajib, foto opsional).
    mode 'change': ajukan perubahan data outlet (approval Master) + alasan.
    Variabel: $outlet, $mode, $areaName, $types.
--}}
@php
    $isCreate = $mode === 'create';
    $title = $isCreate ? 'Daftarkan Outlet Baru' : 'Ajukan Perubahan Data';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $optional = 'font-normal text-slate-500 dark:text-slate-400';
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $cardBody = 'grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2';
    $input = 'mt-1.5 block w-full';
    $back = $isCreate ? route('sales.outlets.index') : route('sales.outlets.show', $outlet);
@endphp

<x-sales-layout :title="$title" :breadcrumbs="[
    ['label' => 'Outlet', 'url' => route('sales.outlets.index')],
    ['label' => $isCreate ? 'Baru' : 'Ajukan perubahan'],
]" :flash="false">
    <x-page-header label="KUNJUNGAN" :title="$title"
                   :subtitle="$isCreate ? 'Outlet langsung aktif di area '.$areaName.'. Order pertama menjadikannya NOO.' : $outlet->name.' · data berubah setelah disetujui Master.'">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$back">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @foreach (['changes', 'outlet_id', 'submitted_by'] as $key)
            @if ($errors->has($key))
                <p role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300">{{ $errors->first($key) }}</p>
            @endif
        @endforeach

        <form method="POST" enctype="multipart/form-data" novalidate
              action="{{ $isCreate ? route('sales.outlets.store') : route('sales.outlets.change-request.store', $outlet) }}"
              x-data="{ submitting: false }" x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
              class="flex flex-col gap-6">
            @csrf

            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Data outlet</h2>
                </div>
                <div class="{{ $cardBody }}">
                    <div class="min-w-0">
                        <x-input-label for="name" value="Nama outlet" />
                        <x-text-input id="name" name="name" type="text" class="{{ $input }}" :value="old('name', $outlet->name)" required maxlength="100" />
                        <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="type" value="Tipe" />
                        <x-select-input id="type" name="type" class="{{ $input }} h-11" required>
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}" @selected(old('type', $outlet->type?->value ?? $outlet->type) === $value)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                        <x-input-error :messages="$errors->get('type')" class="mt-1.5" />
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="owner_name">Nama pemilik <span class="{{ $optional }}">(opsional)</span></x-input-label>
                        <x-text-input id="owner_name" name="owner_name" type="text" class="{{ $input }}" :value="old('owner_name', $outlet->owner_name)" maxlength="100" />
                        <x-input-error :messages="$errors->get('owner_name')" class="mt-1.5" />
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="phone">No HP / WhatsApp <span class="{{ $optional }}">(opsional)</span></x-input-label>
                        <x-text-input id="phone" name="phone" type="tel" inputmode="tel" class="{{ $input }}" :value="old('phone', $outlet->phone)" placeholder="08xxxxxxxxxx" />
                        <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
                    </div>
                    <div class="min-w-0 md:col-span-2">
                        <x-input-label for="address" value="Alamat" />
                        <textarea id="address" name="address" rows="2" maxlength="500" required
                                  class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('address', $outlet->address) }}</textarea>
                        <x-input-error :messages="$errors->get('address')" class="mt-1.5" />
                    </div>
                </div>
            </section>

            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Titik lokasi {{ $isCreate ? '' : '(opsional)' }}</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $isCreate ? 'Wajib. Berdiri di depan outlet lalu ketuk "Gunakan lokasi saya".' : 'Ubah hanya bila titik outlet salah.' }}</p>
                </div>
                <div class="p-5 sm:p-6">
                    <x-location-picker :lat="old('latitude', $outlet->latitude)" :lng="old('longitude', $outlet->longitude)" />
                </div>
            </section>

            <section class="{{ $card }}">
                <div class="{{ $cardBody }}">
                    @if ($isCreate)
                        <div class="min-w-0">
                            <x-input-label for="photo">Foto tampak depan <span class="{{ $optional }}">(opsional)</span></x-input-label>
                            <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" capture="environment"
                                   class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-blue-800 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                            <p class="{{ $hint }}">JPG, PNG, atau WEBP, maks. 2 MB.</p>
                            <x-input-error :messages="$errors->get('photo')" class="mt-1.5" />
                        </div>
                        <div class="min-w-0">
                            <x-input-label for="notes">Catatan <span class="{{ $optional }}">(opsional)</span></x-input-label>
                            <textarea id="notes" name="notes" rows="3" maxlength="500"
                                      class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('notes') }}</textarea>
                            <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
                        </div>
                    @else
                        <div class="min-w-0 md:col-span-2">
                            <x-input-label for="reason" value="Alasan perubahan" />
                            <textarea id="reason" name="reason" rows="2" maxlength="500" required placeholder="Mis. Nomor HP pemilik ganti"
                                      class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('reason') }}</textarea>
                            <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
                        </div>
                    @endif
                </div>
            </section>

            <div class="flex flex-col-reverse gap-3 md:flex-row md:justify-end">
                <a href="{{ $back }}" class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 md:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">Batal</a>
                <button type="submit" x-bind:disabled="submitting"
                        class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60 md:w-auto dark:bg-blue-600 dark:hover:bg-blue-500">
                    <span x-text="submitting ? 'Menyimpan...' : @js($isCreate ? 'Daftarkan outlet' : 'Ajukan perubahan')">{{ $isCreate ? 'Daftarkan outlet' : 'Ajukan perubahan' }}</span>
                </button>
            </div>
        </form>
    </x-page-overlap>
</x-sales-layout>
