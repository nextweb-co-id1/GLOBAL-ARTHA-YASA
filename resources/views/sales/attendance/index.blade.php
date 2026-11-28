{{--
    Halaman Absensi Sales: absen pagi / absen sore milik sendiri + riwayat 7 hari.
    Variabel: $myAttendance, $myHistory, $startTime, $tolerance, $today, $area, $leave (cuti/sakit/izin disetujui hari ini)
--}}
@php
    use App\Models\Attendance;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $tz = 'Asia/Jakarta';
    $formatDate = fn ($date) => $date?->timezone($tz)->locale('id')->isoFormat('D MMM');
    $formatDateTime = fn ($date) => $date?->timezone($tz)->locale('id')->isoFormat('D MMM, HH.mm');
@endphp

<x-sales-layout title="Absensi" :flash="false">
    <div x-data="{
            photoDialog: false,
            photoType: '',
            photoSrc: '',
            photoSubmitting: false,
            latitude: null,
            longitude: null,
            accuracy: null,
            address: '',
            locationError: '',
            photoFile: null,
            photoPreview: null,
            photoError: '',
            photoBusy: false,
            trigger: null,
            get canSubmit() {
                return this.latitude !== null && this.longitude !== null && 
                       this.accuracy !== null && this.accuracy <= 100 &&
                       this.photoFile !== null && !this.photoSubmitting;
            },
            async openPhotoDialog(el, type) {
                this.trigger = el;
                this.photoType = type;
                this.photoSubmitting = false;
                this.photoFile = null;
                this.photoPreview = null;
                this.photoError = '';
                this.photoBusy = false;
                this.locationError = '';
                this.address = '';
                this.photoDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                await this.$nextTick();
                this.startLocation();
            },
            closePhotoDialog() {
                if (this.photoSubmitting) return;
                this.stopLocation();
                this.photoDialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            startLocation() {
                if (! navigator.geolocation) {
                    this.locationError = 'Browser tidak mendukung GPS.';
                    return;
                }
                this.watchId = navigator.geolocation.watchPosition(
                    pos => {
                        this.latitude = pos.coords.latitude;
                        this.longitude = pos.coords.longitude;
                        this.accuracy = pos.coords.accuracy;
                        this.locationError = '';
                        this.fetchAddress();
                    },
                    err => {
                        this.locationError = err.code === 1 ? 'Izinkan akses lokasi untuk melanjutkan.' : 
                                           err.code === 2 ? 'Lokasi tidak tersedia.' : 
                                           'Timeout mendapatkan lokasi.';
                    },
                    { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
                );
            },
            stopLocation() {
                if (this.watchId) {
                    navigator.geolocation.clearWatch(this.watchId);
                    this.watchId = null;
                }
            },
            async fetchAddress() {
                if (! this.latitude || ! this.longitude) return;
                try {
                    const res = await fetch(`https://nominatim.openstreetmap.org/reverse?lat=${this.latitude}&lon=${this.longitude}&format=json&zoom=18`);
                    const data = await res.json();
                    this.address = data.display_name || `${this.latitude.toFixed(6)}, ${this.longitude.toFixed(6)}`;
                } catch {
                    this.address = `${this.latitude.toFixed(6)}, ${this.longitude.toFixed(6)}`;
                }
            },
            async pickPhoto(event) {
                const file = event.target.files?.[0];
                if (! file) return;
                this.photoError = '';
                this.photoBusy = true;

                try {
                    const compressed = await this.compressImage(file);
                    this.photoFile = compressed;
                    this.photoPreview = URL.createObjectURL(compressed);
                } catch (err) {
                    this.photoError = err.message || 'Gagal memproses foto.';
                } finally {
                    this.photoBusy = false;
                }
            },
            async compressImage(file) {
                return new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onload = e => {
                        const img = new Image();
                        img.onload = () => {
                            const maxWidth = 1280;
                            const scale = img.width > maxWidth ? maxWidth / img.width : 1;
                            const canvas = document.createElement('canvas');
                            canvas.width = img.width * scale;
                            canvas.height = img.height * scale;
                            const ctx = canvas.getContext('2d');
                            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                            canvas.toBlob(blob => {
                                if (! blob) return reject(new Error('Gagal mengompres foto.'));
                                resolve(new File([blob], file.name, { type: 'image/jpeg' }));
                            }, 'image/jpeg', 0.8);
                        };
                        img.onerror = () => reject(new Error('Gagal membaca foto.'));
                        img.src = e.target.result;
                    };
                    reader.onerror = () => reject(new Error('Gagal membaca file.'));
                    reader.readAsDataURL(file);
                });
            },
            async submitPhoto() {
                if (! this.canSubmit) return;
                this.photoSubmitting = true;

                const form = new FormData();
                form.append('photo', this.photoFile);
                form.append('latitude', this.latitude.toFixed(7));
                form.append('longitude', this.longitude.toFixed(7));

                const url = this.photoType === 'in' ? '{{ route('sales.attendance.check-in') }}' : '{{ route('sales.attendance.check-out') }}';

                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: form
                    });
                    if (res.redirected) {
                        window.location.href = res.url;
                    } else {
                        const data = await res.json();
                        this.photoError = data.message || 'Terjadi kesalahan.';
                        this.photoSubmitting = false;
                    }
                } catch {
                    this.photoError = 'Gagal mengirim data.';
                    this.photoSubmitting = false;
                }
            },
            trap(e, dialogRef) {
                const items = [...dialogRef.querySelectorAll('button:not([disabled]), input, textarea')].filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }"
         x-on:keydown.escape.window="closePhotoDialog()">

        <x-page-header label="KEHADIRAN" title="Absensi" subtitle="Absen pagi saat mulai kerja dan absen sore saat selesai kerja." />

        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            {{-- Error validasi (mis. foto/lokasi) yang tidak ikut flash "error". --}}
            @if ($errors->any() && ! session('error'))
                <p role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    {{ $errors->first() }}
                </p>
            @endif

            @unless ($area)
                <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    Anda belum ditugaskan ke area mana pun. Hubungi ASM / Master.
                </p>
            @endunless

            {{-- Absensi Saya --}}
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Absensi Saya</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $formatDateTime(now()->timezone($tz)) }} · Jam masuk {{ $startTime }} @if($tolerance > 0)(toleransi {{ $tolerance }} menit)@endif @if($area)· Area {{ $area->name }}@endif</p>
                </div>

                <div class="p-5 space-y-4">
                    {{-- Status hari ini --}}
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            @if ($myAttendance?->check_in_at)
                                <dl class="space-y-2">
                                    <div>
                                        <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Absen Pagi</dt>
                                        <dd class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-slate-100">
                                            {{ Attendance::time($myAttendance->check_in_at) }} WIB
                                            @if ($myAttendance->check_in_status === 'tepat_waktu')
                                                <span class="ml-2 text-emerald-700 dark:text-emerald-400">Tepat Waktu</span>
                                            @else
                                                <span class="ml-2 text-red-700 dark:text-red-400">Terlambat {{ $myAttendance->late_minutes }} menit</span>
                                            @endif
                                        </dd>
                                    </div>
                                    @if ($myAttendance->check_out_at)
                                        <div>
                                            <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Absen Sore</dt>
                                            <dd class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ Attendance::time($myAttendance->check_out_at) }} WIB</dd>
                                        </div>
                                    @endif
                                </dl>
                                @if ($myAttendance->check_out_at)
                                    <p class="mt-3 text-sm font-medium text-emerald-700 dark:text-emerald-400">Absen hari ini lengkap.</p>
                                @endif
                            @elseif ($leave)
                                <p class="text-sm text-slate-700 dark:text-slate-300">
                                    Hari ini Anda <span class="font-semibold">{{ strtolower($leave->typeLabel()) }}</span> (disetujui). Tidak perlu absen.
                                </p>
                            @else
                                <p class="text-sm text-slate-500 dark:text-slate-400">Belum absen hari ini.</p>
                            @endif
                        </div>

                        <div class="flex gap-3">
                            @if ($leave && ! $myAttendance?->check_in_at)
                                {{-- Cuti/sakit/izin disetujui: tidak ada tombol absen. --}}
                            @elseif (! $myAttendance?->check_in_at)
                                <button type="button" x-on:click="openPhotoDialog($el, 'in')"
                                        class="inline-flex h-11 items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                                    Absen pagi sekarang
                                </button>
                            @elseif (!$myAttendance->check_out_at)
                                <button type="button" x-on:click="openPhotoDialog($el, 'out')"
                                        class="inline-flex h-11 items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                                    Absen sore sekarang
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- Riwayat 7 hari --}}
                    @if ($myHistory->isNotEmpty())
                        <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                            <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Riwayat 7 Hari Terakhir</h3>
                            <div class="mt-3 overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                        <tr>
                                            <th class="px-3 py-2">Tanggal</th>
                                            <th class="px-3 py-2">Pagi</th>
                                            <th class="px-3 py-2">Status</th>
                                            <th class="px-3 py-2">Sore</th>
                                            <th class="px-3 py-2"><span class="sr-only">Detail</span></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                        @foreach ($myHistory as $att)
                                            <tr>
                                                <td class="px-3 py-2 font-medium text-slate-900 dark:text-slate-100">{{ $formatDate($att->date) }}</td>
                                                <td class="px-3 py-2 tabular-nums text-slate-700 dark:text-slate-300">{{ Attendance::time($att->check_in_at) ?? '-' }}</td>
                                                <td class="px-3 py-2">
                                                    @if ($att->check_in_at)
                                                        @if ($att->check_in_status === 'tepat_waktu')
                                                            <span class="text-emerald-700 dark:text-emerald-400">Tepat Waktu</span>
                                                        @else
                                                            <span class="text-red-700 dark:text-red-400">Terlambat {{ $att->late_minutes }}m</span>
                                                        @endif
                                                    @else
                                                        <span class="text-slate-500 dark:text-slate-400">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-3 py-2 tabular-nums text-slate-700 dark:text-slate-300">{{ Attendance::time($att->check_out_at) ?? '-' }}</td>
                                                <td class="px-3 py-2 text-right">
                                                    <a href="{{ route('sales.attendance.show', $att) }}" aria-label="Detail absensi {{ $formatDate($att->date) }}" class="inline-flex items-center text-blue-700 hover:text-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">
                                                        <x-icon name="chevron-right" class="h-5 w-5" />
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </section>

        </x-page-overlap>

        {{-- Dialog foto & lokasi --}}
        <div x-cloak x-show="photoDialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
            <div x-show="photoDialog" x-on:click="closePhotoDialog()" aria-hidden="true"
                 x-transition:enter="transition-opacity duration-150" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                 x-transition:leave="transition-opacity duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                 class="absolute inset-0 bg-slate-900/60"></div>

            <div x-ref="photoDialogEl" x-show="photoDialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="photo-dialog-title"
                 x-on:keydown.tab="trap($event, $refs.photoDialogEl)"
                 x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
                 x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
                 class="relative w-full max-w-lg rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
                
                <h2 id="photo-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100" x-text="photoType === 'in' ? 'Absen Pagi' : 'Absen Sore'">Absen</h2>
                
                <div class="mt-4 space-y-4">
                    {{-- Lokasi --}}
                    <div>
                        <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Lokasi</p>
                        <div class="mt-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <template x-if="latitude && longitude">
                                <div>
                                    <p class="font-medium text-slate-900 dark:text-slate-100" x-text="`${latitude.toFixed(6)}, ${longitude.toFixed(6)}`"></p>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400" x-text="address || 'Mengambil alamat...'"></p>
                                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Akurasi: <span x-text="accuracy ? Math.round(accuracy) + ' meter' : '-'"></span></p>
                                </div>
                            </template>
                            <template x-if="! latitude || ! longitude">
                                <p class="text-slate-500 dark:text-slate-400" x-text="locationError || 'Mencari lokasi Anda...'">Mencari lokasi...</p>
                            </template>
                        </div>
                    </div>

                    {{-- Foto --}}
                    <div>
                        <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Foto Selfie</p>
                        <div x-show="photoPreview" x-cloak class="mt-1.5">
                            <img x-bind:src="photoPreview" alt="Pratinjau foto" class="max-h-64 w-full rounded-lg border border-slate-200 object-contain dark:border-slate-800">
                        </div>
                        <label class="mt-3 inline-flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus-within:ring-2 focus-within:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-within:ring-blue-500">
                            <x-icon name="camera" />
                            <span x-text="photoBusy ? 'Memproses foto...' : (photoPreview ? 'Ambil Ulang' : 'Ambil Foto')">Ambil Foto</span>
                            <input type="file" accept="image/*" capture="user" class="sr-only" x-on:change="pickPhoto($event)" x-bind:disabled="photoBusy">
                        </label>
                        <p x-cloak x-show="photoError" x-text="photoError" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-400"></p>
                    </div>
                </div>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" x-on:click="closePhotoDialog()" x-bind:disabled="photoSubmitting"
                            class="inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-5 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:opacity-50 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500">
                        Batal
                    </button>
                    <button type="button" x-on:click="submitPhoto()" x-bind:disabled="! canSubmit"
                            class="inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500">
                        <span x-text="photoSubmitting ? 'Mengirim...' : 'Kirim'">Kirim</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-sales-layout>
