{{--
    Form pengajuan perubahan data outlet.
    Variabel: $outlet (nullable), $allowedFields, $fieldLabels
--}}
@php
    use App\Enums\OutletType;
    
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-asm-layout title="Ajukan Perubahan Outlet" :flash="false">
    <x-page-header label="PENGAJUAN" title="Ajukan Perubahan Outlet" subtitle="Ajukan perubahan data outlet ke Master untuk persetujuan." />

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        <form method="POST" action="{{ route('asm.pengajuan.outlet.store') }}" class="space-y-4" enctype="multipart/form-data"
              x-data="outletChangeFormData">
            @csrf

            {{-- Pilih Outlet --}}
            <section class="{{ $card }} p-5">
                <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Pilih Outlet</h3>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Pilih outlet yang akan diajukan perubahannya.</p>
                
                {{-- Loading overlay --}}
                <div x-show="loading" x-cloak class="mt-4 flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 p-3 dark:border-blue-900 dark:bg-blue-950">
                    <svg class="h-5 w-5 animate-spin text-blue-600 dark:text-blue-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span class="text-sm text-blue-700 dark:text-blue-300">Memuat data outlet...</span>
                </div>
                
                <div class="mt-4" x-show="!selectedOutlet && !loading">
                    <label for="outlet_search" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Cari Outlet</label>
                    <div class="relative mt-1.5">
                        <input type="text" 
                               id="outlet_search" 
                               placeholder="Ketik nama, kode, atau area outlet..."
                               x-model="searchQuery"
                               @input="searchOutlets"
                               @focus="showDropdown = true; searchOutlets()"
                               @keydown.arrow-down.prevent="focusNext"
                               @keydown.arrow-up.prevent="focusPrev"
                               @keydown.enter.prevent="selectFocused"
                               @keydown.escape="showDropdown = false"
                               class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 @error('outlet_id') border-red-500 @enderror">
                        
                        {{-- Dropdown hasil pencarian --}}
                        <div x-show="showDropdown && (searchResults.length > 0 || searching || noResults)"
                             x-cloak
                             @click.away="showDropdown = false"
                             class="absolute z-10 mt-1 max-h-60 w-full overflow-auto rounded-lg border border-slate-300 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-800">
                            
                            {{-- Loading --}}
                            <div x-show="searching" class="px-4 py-3 text-sm text-slate-600 dark:text-slate-400">
                                Mencari...
                            </div>
                            
                            {{-- No results --}}
                            <div x-show="noResults && !searching" class="px-4 py-3 text-sm text-slate-600 dark:text-slate-400">
                                Outlet tidak ditemukan di area Anda.
                            </div>
                            
                            {{-- Results --}}
                            <template x-for="(outlet, index) in searchResults" :key="outlet.id">
                                <button type="button"
                                        @click="selectOutlet(outlet)"
                                        :class="{'bg-blue-50 dark:bg-blue-950': focusedIndex === index}"
                                        class="block w-full px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-700">
                                    <div class="font-semibold text-slate-900 dark:text-slate-100" x-text="outlet.name"></div>
                                    <div class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">
                                        <span x-text="outlet.code"></span> · <span x-text="outlet.area"></span>
                                    </div>
                                    <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-500" x-text="outlet.address"></div>
                                </button>
                            </template>
                        </div>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Klik input untuk melihat outlet, atau ketik untuk mencari.</p>
                    @error('outlet_id')
                        <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                
                {{-- Selected outlet --}}
                <div x-show="selectedOutlet" class="mt-4">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="font-semibold text-slate-900 dark:text-slate-100" x-text="selectedOutlet?.name"></p>
                            <p class="text-sm text-slate-600 dark:text-slate-400">
                                <span x-text="selectedOutlet?.code"></span> · <span x-text="selectedOutlet?.area"></span>
                            </p>
                        </div>
                        <button type="button" @click="clearOutlet" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                            Ganti
                        </button>
                    </div>
                </div>
                
                <input type="hidden" name="outlet_id" x-model="outletId">
            </section>

            {{-- Form Data Outlet --}}
            <section class="{{ $card }} p-5" x-show="outletId">
                <div class="border-b border-slate-200 pb-4 dark:border-slate-800">
                    <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Data Outlet</h3>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Ubah data yang diperlukan. Field yang diubah akan ditandai.</p>
                </div>

                <div class="mt-5 space-y-4">
                    {{-- Nama Outlet --}}
                    <div>
                        <div class="flex items-baseline gap-2">
                            <label for="name" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Nama Outlet</label>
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
                            <label for="owner_name" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Nama Pemilik</label>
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
                            <label for="phone" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Nomor WhatsApp</label>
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
                            <label for="type" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Tipe Outlet</label>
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
                            <label for="address" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Alamat</label>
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
                                <label for="latitude" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Latitude</label>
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
                                <label for="longitude" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Longitude</label>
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
            <section class="{{ $card }}" x-show="outletId">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Foto Tampak Depan <span class="text-sm font-normal text-slate-500 dark:text-slate-400">(opsional)</span></h3>
                </div>
                <div class="p-5">
                    <p class="text-sm text-slate-600 dark:text-slate-400">Unggah hanya bila foto outlet perlu diganti. Foto lama diganti setelah pengajuan disetujui Master.</p>
                    <label for="photo" class="mt-3 block text-sm font-medium text-slate-700 dark:text-slate-300">Foto baru</label>
                    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp"
                           x-on:change="photoName = $event.target.files[0]?.name ?? ''"
                           @error('photo') aria-invalid="true" aria-describedby="photo-error" @enderror
                           class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:min-h-[44px] file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:text-sm file:font-semibold file:text-slate-800 hover:file:bg-slate-200 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">JPG, PNG, atau WEBP. Maksimal 2 MB.</p>
                    @error('photo')
                        <p id="photo-error" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            {{-- Alasan --}}
            <section class="{{ $card }}" x-show="outletId">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Alasan Perubahan <span class="text-red-600">*</span></h3>
                </div>
                <div class="p-5">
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
            <div class="flex items-center gap-3 border-t border-slate-200 pt-6 dark:border-slate-800" x-show="outletId">
                <button type="submit" x-bind:disabled="!hasChanges() || form.reason.trim() === ''"
                        x-bind:class="hasChanges() && form.reason.trim() !== '' ? 'bg-blue-700 hover:bg-blue-800 dark:bg-blue-600 dark:hover:bg-blue-700' : 'bg-slate-400 cursor-not-allowed dark:bg-slate-700'"
                        class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold text-white shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700">
                    Ajukan Perubahan
                </button>
                <a href="{{ route('asm.pengajuan.index', ['category' => 'outlet']) }}"
                   class="text-sm font-medium text-slate-700 hover:text-slate-900 dark:text-slate-300 dark:hover:text-slate-100">
                    Batal
                </a>
            </div>
        </form>
    </x-page-overlap>

    @php
        $outletData = $outlet ? [
            'id' => $outlet->id,
            'name' => $outlet->name,
            'code' => $outlet->code,
            'area' => $outlet->area->name
        ] : null;
        
        $originalData = $outlet ? [
            'name' => $outlet->name,
            'owner_name' => $outlet->owner_name,
            'phone' => $outlet->phone,
            'type' => $outlet->type->value,
            'address' => $outlet->address,
            'latitude' => $outlet->latitude ? (string)$outlet->latitude : '',
            'longitude' => $outlet->longitude ? (string)$outlet->longitude : '',
        ] : [];
    @endphp

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('outletChangeFormData', () => ({
                outletId: @json($outlet?->id),
                selectedOutlet: @json($outletData),
                original: @json($originalData),
                form: {
                    name: @json($outlet?->name ?? ''),
                    owner_name: @json($outlet?->owner_name ?? ''),
                    phone: @json($outlet?->phone ?? ''),
                    type: @json($outlet?->type->value ?? 'toko'),
                    address: @json($outlet?->address ?? ''),
                    latitude: @json($outlet && $outlet->latitude ? (string)$outlet->latitude : ''),
                    longitude: @json($outlet && $outlet->longitude ? (string)$outlet->longitude : ''),
                    reason: ''
                },
                photoName: '',
                searchQuery: '',
                searchResults: [],
                showDropdown: false,
                searching: false,
                noResults: false,
                focusedIndex: -1,
                loading: false,
                searchUrl: @json(route('asm.pengajuan.outlet.search')),
                detailUrl: @json(route('asm.pengajuan.outlet.detail', ['outlet' => ':id'])),
                searchTimeout: null,
                
                init() {
                    console.log('Alpine component initialized');
                    console.log('Search URL:', this.searchUrl);
                },
                
                async searchOutlets() {
                    console.log('searchOutlets called, query:', this.searchQuery);
                    
                    // Clear previous timeout
                    if (this.searchTimeout) {
                        clearTimeout(this.searchTimeout);
                    }
                    
                    // Debounce dengan timeout
                    this.searchTimeout = setTimeout(async () => {
                        if (!this.selectedOutlet) {
                            this.searching = true;
                            this.noResults = false;
                            
                            console.log('Fetching outlets...');
                            
                            try {
                                const url = this.searchUrl + '?q=' + encodeURIComponent(this.searchQuery);
                                console.log('Fetch URL:', url);
                                
                                const response = await fetch(url);
                                const data = await response.json();
                                
                                console.log('Results:', data.outlets);
                                
                                this.searchResults = data.outlets;
                                this.noResults = this.searchResults.length === 0;
                                this.focusedIndex = -1;
                                this.showDropdown = true;
                            } catch (error) {
                                console.error('Error searching outlets:', error);
                                this.searchResults = [];
                                this.noResults = true;
                            } finally {
                                this.searching = false;
                            }
                        }
                    }, 300);
                },
                
                async selectOutlet(outlet) {
                    this.loading = true;
                    this.showDropdown = false;
                    
                    try {
                        // Load full outlet details via AJAX
                        const url = this.detailUrl.replace(':id', outlet.id);
                        const response = await fetch(url);
                        const data = await response.json();
                        
                        // Set selected outlet info
                        this.selectedOutlet = {
                            id: data.outlet.id,
                            name: data.outlet.name,
                            code: data.outlet.code,
                            area: data.outlet.area
                        };
                        
                        // Set outlet ID for form
                        this.outletId = data.outlet.id;
                        
                        // Populate original data
                        this.original = {
                            name: data.outlet.name,
                            owner_name: data.outlet.owner_name,
                            phone: data.outlet.phone,
                            type: data.outlet.type,
                            address: data.outlet.address,
                            latitude: data.outlet.latitude,
                            longitude: data.outlet.longitude
                        };
                        
                        // Populate form with outlet data
                        this.form = {
                            name: data.outlet.name,
                            owner_name: data.outlet.owner_name,
                            phone: data.outlet.phone,
                            type: data.outlet.type,
                            address: data.outlet.address,
                            latitude: data.outlet.latitude,
                            longitude: data.outlet.longitude,
                            reason: ''
                        };
                        
                        // Clear search
                        this.searchQuery = '';
                        this.searchResults = [];
                        
                    } catch (error) {
                        console.error('Error loading outlet details:', error);
                        alert('Gagal memuat data outlet. Silakan coba lagi.');
                    } finally {
                        this.loading = false;
                    }
                },
                
                clearOutlet() {
                    this.selectedOutlet = null;
                    this.outletId = null;
                    this.searchQuery = '';
                    this.searchResults = [];
                    this.form = {
                        name: '',
                        owner_name: '',
                        phone: '',
                        type: 'toko',
                        address: '',
                        latitude: '',
                        longitude: '',
                        reason: ''
                    };
                    this.original = {};
                    this.photoName = '';
                },
                
                focusNext() {
                    if (this.focusedIndex < this.searchResults.length - 1) {
                        this.focusedIndex++;
                    }
                },
                
                focusPrev() {
                    if (this.focusedIndex > 0) {
                        this.focusedIndex--;
                    }
                },
                
                selectFocused() {
                    if (this.focusedIndex >= 0 && this.focusedIndex < this.searchResults.length) {
                        this.selectOutlet(this.searchResults[this.focusedIndex]);
                    }
                },
                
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
            }));
        });
    </script>
</x-asm-layout>
