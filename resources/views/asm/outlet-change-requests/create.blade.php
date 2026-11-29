{{--
    Form pengajuan perubahan data outlet.
    Variabel: $outlet (nullable), $allowedFields, $fieldLabels
--}}
@php
    use App\Enums\OutletType;
    
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-asm-layout title="Ajukan Perubahan Outlet" :flash="false">
    <div class="mb-4">
        <a href="{{ route('asm.pengajuan.index', ['category' => 'outlet']) }}" class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 dark:text-slate-300 dark:hover:bg-slate-800">
            <x-icon name="arrow-left" class="size-5" />
            Kembali
        </a>
    </div>

    <x-page-header label="PENGAJUAN" title="Ajukan Perubahan Outlet" subtitle="Ajukan perubahan data outlet ke Master untuk persetujuan." />

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        <form method="POST" action="{{ route('asm.pengajuan.outlet.store') }}" class="space-y-4" enctype="multipart/form-data"
              x-data="{
                  outletId: {{ $outlet?->id ?? 'null' }},
                  original: {{ $outlet ? json_encode([
                      'name' => $outlet->name,
                      'owner_name' => $outlet->owner_name,
                      'phone' => $outlet->phone,
                      'type' => $outlet->type->value,
                      'address' => $outlet->address,
                      'latitude' => $outlet->latitude ? (string)$outlet->latitude : '',
                      'longitude' => $outlet->longitude ? (string)$outlet->longitude : '',
                  ]) : '{}' }},
                  form: {
                      name: {{ $outlet ? json_encode($outlet->name) : '""' }},
                      owner_name: {{ $outlet ? json_encode($outlet->owner_name) : '""' }},
                      phone: {{ $outlet ? json_encode($outlet->phone ?? '') : '""' }},
                      type: {{ $outlet ? json_encode($outlet->type->value) : '"toko"' }},
                      address: {{ $outlet ? json_encode($outlet->address) : '""' }},
                      latitude: {{ $outlet && $outlet->latitude ? json_encode((string)$outlet->latitude) : '""' }},
                      longitude: {{ $outlet && $outlet->longitude ? json_encode((string)$outlet->longitude) : '""' }},
                      reason: ''
                  },
                  photoName: '',
                  hasChanges() {
                      if (!this.outletId) return false;
                      if (this.photoName !== '') return true;
                      return Object.keys(this.original).some(key => {
                          const orig = String(this.original[key] ?? '').trim();
                          const curr = String(this.form[key] ?? '').trim();
                          return orig !== curr;
                      });
                  },
                  isChanged(field) {
                      if (!this.outletId) return false;
                      const orig = String(this.original[field] ?? '').trim();
                      const curr = String(this.form[field] ?? '').trim();
                      return orig !== curr;
                  }
              }">
            @csrf

            {{-- Pilih Outlet --}}
            @if (!$outlet)
                <section class="{{ $card }} p-5">
                    <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Pilih Outlet</h3>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Pilih outlet yang akan diajukan perubahannya.</p>
                    
                    <div class="mt-4">
                        <x-input-label for="outlet_search" value="Cari Outlet" />
                        <input type="text" id="outlet_search" placeholder="Ketik nama atau kode outlet..."
                               class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Setelah memilih outlet, form akan terisi otomatis dengan data saat ini.</p>
                    </div>
                    
                    <input type="hidden" name="outlet_id" x-model="outletId">
                    @error('outlet_id')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </section>
            @else
                <section class="{{ $card }} p-5">
                    <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Outlet</h3>
                    <div class="mt-3 flex items-start justify-between gap-4">
                        <div>
                            <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $outlet->name }}</p>
                            <p class="text-sm text-slate-600 dark:text-slate-400">{{ $outlet->code }} · {{ $outlet->area->name }}</p>
                        </div>
                    </div>
                    <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
                </section>
            @endif

            {{-- Form Data Outlet --}}
            <section class="{{ $card }} p-5" x-show="outletId">
                <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Data Outlet</h3>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Ubah data yang diperlukan. Field yang diubah akan ditandai.</p>

                <div class="mt-4 space-y-4">
                    {{-- Nama Outlet --}}
                    <div>
                        <div class="flex items-baseline gap-2">
                            <x-input-label for="name" value="Nama Outlet" />
                            <span x-show="isChanged('name')" class="text-xs font-semibold text-blue-600 dark:text-blue-400">diubah</span>
                        </div>
                        <input type="text" id="name" name="name" x-model="form.name" required
                               class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('name') border-red-500 @enderror">
                        @error('name')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Nama Pemilik --}}
                    <div>
                        <div class="flex items-baseline gap-2">
                            <x-input-label for="owner_name" value="Nama Pemilik" />
                            <span x-show="isChanged('owner_name')" class="text-xs font-semibold text-blue-600 dark:text-blue-400">diubah</span>
                        </div>
                        <input type="text" id="owner_name" name="owner_name" x-model="form.owner_name"
                               class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('owner_name') border-red-500 @enderror">
                        @error('owner_name')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- No. HP --}}
                    <div>
                        <div class="flex items-baseline gap-2">
                            <x-input-label for="phone" value="Nomor WhatsApp" />
                            <span x-show="isChanged('phone')" class="text-xs font-semibold text-blue-600 dark:text-blue-400">diubah</span>
                        </div>
                        <input type="text" id="phone" name="phone" x-model="form.phone"
                               class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('phone') border-red-500 @enderror">
                        @error('phone')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Tipe Outlet --}}
                    <div>
                        <div class="flex items-baseline gap-2">
                            <x-input-label for="type" value="Tipe Outlet" />
                            <span x-show="isChanged('type')" class="text-xs font-semibold text-blue-600 dark:text-blue-400">diubah</span>
                        </div>
                        <select id="type" name="type" x-model="form.type" required
                                class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('type') border-red-500 @enderror">
                            @foreach (OutletType::cases() as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                            @endforeach
                        </select>
                        @error('type')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Alamat --}}
                    <div>
                        <div class="flex items-baseline gap-2">
                            <x-input-label for="address" value="Alamat" />
                            <span x-show="isChanged('address')" class="text-xs font-semibold text-blue-600 dark:text-blue-400">diubah</span>
                        </div>
                        <textarea id="address" name="address" x-model="form.address" rows="3" required
                                  class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('address') border-red-500 @enderror"></textarea>
                        @error('address')
                            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Koordinat --}}
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <div class="flex items-baseline gap-2">
                                <x-input-label for="latitude" value="Latitude" />
                                <span x-show="isChanged('latitude')" class="text-xs font-semibold text-blue-600 dark:text-blue-400">diubah</span>
                            </div>
                            <input type="text" id="latitude" name="latitude" x-model="form.latitude" placeholder="-7.123456"
                                   class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('latitude') border-red-500 @enderror">
                            @error('latitude')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <div class="flex items-baseline gap-2">
                                <x-input-label for="longitude" value="Longitude" />
                                <span x-show="isChanged('longitude')" class="text-xs font-semibold text-blue-600 dark:text-blue-400">diubah</span>
                            </div>
                            <input type="text" id="longitude" name="longitude" x-model="form.longitude" placeholder="112.123456"
                                   class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('longitude') border-red-500 @enderror">
                            @error('longitude')
                                <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Koordinat opsional. Jika diisi, pastikan akurat.</p>
                </div>
            </section>

            {{-- Foto tampak depan baru (opsional, disimpan privat sampai disetujui Master) --}}
            <section class="{{ $card }} p-5" x-show="outletId">
                <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Foto Tampak Depan <span class="text-sm font-normal text-slate-500 dark:text-slate-400">(opsional)</span></h3>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Unggah hanya bila foto outlet perlu diganti. Foto lama diganti setelah pengajuan disetujui Master.</p>
                <label for="photo" class="mt-3 block text-sm font-medium text-slate-700 dark:text-slate-300">Foto baru</label>
                <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp"
                       x-on:change="photoName = $event.target.files[0]?.name ?? ''"
                       @error('photo') aria-invalid="true" aria-describedby="photo-error" @enderror
                       class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:min-h-[44px] file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:text-sm file:font-semibold file:text-slate-800 hover:file:bg-slate-200 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">JPG, PNG, atau WEBP. Maksimal 2 MB.</p>
                @error('photo')
                    <p id="photo-error" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </section>

            {{-- Alasan --}}
            <section class="{{ $card }} p-5" x-show="outletId">
                <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Alasan Perubahan <span class="text-red-600">*</span></h3>
                <div class="mt-3">
                    <textarea id="reason" name="reason" x-model="form.reason" rows="4" required maxlength="500"
                              class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('reason') border-red-500 @enderror"
                              placeholder="Jelaskan alasan perubahan data outlet ini..."></textarea>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        <span x-text="form.reason.length"></span>/500 karakter
                    </p>
                    @error('reason')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            {{-- Tombol --}}
            <div class="flex justify-end gap-3" x-show="outletId">
                <a href="{{ route('asm.pengajuan.index', ['category' => 'outlet']) }}"
                   class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                    Batal
                </a>
                <button type="submit" x-bind:disabled="!hasChanges() || form.reason.trim() === ''"
                        x-bind:class="hasChanges() && form.reason.trim() !== '' ? 'bg-blue-700 hover:bg-blue-800 dark:bg-blue-600 dark:hover:bg-blue-700' : 'bg-slate-400 cursor-not-allowed dark:bg-slate-700'"
                        class="rounded-lg px-4 py-2 text-sm font-semibold text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                    Ajukan Perubahan
                </button>
            </div>
        </form>
    </x-page-overlap>
</x-asm-layout>
