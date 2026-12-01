{{--
    Halaman Absensi ASM: (A) absen masuk/pulang milik sendiri + riwayat 7 hari,
    (B) rekap absensi Sales di area dengan filter.
    Variabel: $myAttendance, $myHistory, $startTime, $tolerance, $today, $filters,
              $sales, $stats, $salesOptions, $hasAreas
--}}
@php
    use App\Models\Attendance;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $tz = 'Asia/Jakarta';
    $formatDate = fn ($date) => $date?->timezone($tz)->locale('id')->isoFormat('D MMM');
    $formatDateTime = fn ($date) => $date?->timezone($tz)->locale('id')->isoFormat('D MMM, HH.mm');
    // Baris nama pada stempel foto absen.
    $stampUser = auth()->user()->name.' (@'.auth()->user()->username.')'.(auth()->user()->area?->name ? ' · Area '.auth()->user()->area->name : '');
@endphp

<x-asm-layout title="Absensi" :flash="false">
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
            rawPhoto: null,
            cameraStream: null,
            cameraOn: false,
            cameraStarting: false,
            addressLoading: false,
            clockOffset: {{ now()->getTimestampMs() }} - Date.now(),
            nowLabel: '',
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
                this.rawPhoto = null;
                if (this.photoPreview) URL.revokeObjectURL(this.photoPreview);
                this.photoPreview = null;
                this.photoError = '';
                this.photoBusy = false;
                this.locationError = '';
                this.address = '';
                this.photoDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                await this.$nextTick();
                this.startLocation();
                this.startCamera();
            },
            closePhotoDialog() {
                if (this.photoSubmitting) return;
                this.stopLocation();
                this.stopCam();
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
                {{-- Alamat cukup diambil sekali per dialog (watchPosition memanggil berkali-kali). --}}
                if (! this.latitude || ! this.longitude || this.address || this.addressLoading) return;
                this.addressLoading = true;
                try {
                    const res = await fetch(`https://nominatim.openstreetmap.org/reverse?lat=${this.latitude}&lon=${this.longitude}&format=json&zoom=18&accept-language=id`);
                    const data = await res.json();
                    this.address = data.display_name || '';
                } catch {
                    this.address = '';
                } finally {
                    this.addressLoading = false;
                }
                {{-- Foto sudah diambil sebelum alamat siap: cetak ulang stempel dengan alamat. --}}
                if (this.address && this.rawPhoto && ! this.photoSubmitting) {
                    this.renderStamp().catch(() => {});
                }
            },
            {{-- Kamera langsung dari perangkat (bukan pilih file dari folder/galeri). --}}
            async startCamera() {
                this.photoError = '';
                this.cameraOn = false;
                this.cameraStarting = true;
                try {
                    this.cameraStream = await window.openCamera(this.$refs.cameraVideo, 'user');
                    if (! this.photoDialog) { this.stopCam(); return; }
                    this.cameraOn = true;
                } catch (err) {
                    this.photoError = err.message || 'Kamera tidak bisa dibuka.';
                } finally {
                    this.cameraStarting = false;
                }
            },
            stopCam() {
                window.stopCamera(this.cameraStream, this.$refs.cameraVideo);
                this.cameraStream = null;
                this.cameraOn = false;
            },
            async takePhoto() {
                if (! this.cameraOn || this.photoBusy) return;
                this.photoError = '';
                this.photoBusy = true;
                try {
                    this.rawPhoto = await window.captureFrame(this.$refs.cameraVideo);
                    this.stopCam();
                    await this.renderStamp();
                } catch (err) {
                    this.photoError = err.message || 'Gagal mengambil foto.';
                } finally {
                    this.photoBusy = false;
                }
            },
            async retakePhoto() {
                this.rawPhoto = null;
                this.photoFile = null;
                if (this.photoPreview) URL.revokeObjectURL(this.photoPreview);
                this.photoPreview = null;
                await this.$nextTick();
                this.startCamera();
            },
            {{-- Baris stempel: jenis absen, tanggal & jam WIB, nama, koordinat + akurasi, alamat. --}}
            stampRows() {
                const rows = [
                    { text: (this.photoType === 'in' ? 'ABSEN MASUK' : 'ABSEN PULANG') + ' · ' + window.nowWib(this.clockOffset), bold: true },
                    @js($stampUser),
                ];
                if (this.latitude !== null && this.longitude !== null) {
                    rows.push(`GPS ${this.latitude.toFixed(6)}, ${this.longitude.toFixed(6)} · akurasi ${Math.round(this.accuracy ?? 0)} m`);
                }
                if (this.address) rows.push(this.address);
                return rows;
            },
            async renderStamp() {
                if (! this.rawPhoto) return;
                const stamped = await window.stampPhoto(this.rawPhoto, this.stampRows());
                if (this.photoPreview) URL.revokeObjectURL(this.photoPreview);
                this.photoFile = stamped;
                this.photoPreview = URL.createObjectURL(stamped);
            },
            async submitPhoto() {
                if (! this.canSubmit) return;
                this.photoSubmitting = true;

                {{-- Cetak ulang stempel tepat sebelum kirim supaya jam di foto = jam absen. --}}
                try {
                    await this.renderStamp();
                } catch (err) {
                    this.photoError = err.message || 'Gagal memproses foto.';
                    this.photoSubmitting = false;
                    return;
                }

                const form = new FormData();
                form.append('photo', this.photoFile);
                form.append('latitude', this.latitude.toFixed(7));
                form.append('longitude', this.longitude.toFixed(7));

                const url = this.photoType === 'in' ? '{{ route('asm.absensi.masuk') }}' : '{{ route('asm.absensi.pulang') }}';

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

        <x-page-header label="KEHADIRAN" title="Absensi" subtitle="Kelola absensi masuk/pulang dan pantau kehadiran Sales." />

        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            @unless ($hasAreas)
                <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    Anda belum ditugaskan ke area mana pun. Hubungi Master.
                </p>
            @endunless

            {{-- Bagian A: Absensi Saya --}}
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Absensi Saya</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $formatDateTime(now()->timezone($tz)) }} · Jam masuk {{ $startTime }} @if($tolerance > 0)(toleransi {{ $tolerance }} menit)@endif</p>
                </div>

                <div class="p-5 space-y-4">
                    {{-- Status hari ini --}}
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            @if ($myAttendance?->check_in_at)
                                <dl class="space-y-2">
                                    <div>
                                        <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Masuk</dt>
                                        <dd class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-slate-100">
                                            {{ Attendance::time($myAttendance->check_in_at) }} WIB
                                            @if ($myAttendance->check_in_status === 'tepat_waktu')
                                                <span class="ml-2 text-emerald-700 dark:text-emerald-400">Tepat Waktu</span>
                                            @else
                                                <span class="ml-2 text-red-700 dark:text-red-400">Terlambat {{ \App\Models\Attendance::lateLabel($myAttendance->late_minutes) }}</span>
                                            @endif
                                        </dd>
                                    </div>
                                    @if ($myAttendance->check_out_at)
                                        <div>
                                            <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Pulang</dt>
                                            <dd class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ Attendance::time($myAttendance->check_out_at) }} WIB</dd>
                                        </div>
                                    @endif
                                </dl>
                            @else
                                <p class="text-sm text-slate-500 dark:text-slate-400">Belum absen hari ini.</p>
                            @endif
                        </div>

                        <div class="flex gap-3">
                            @if (!$myAttendance?->check_in_at)
                                <button type="button" x-on:click="openPhotoDialog($el, 'in')"
                                        class="inline-flex h-11 items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                                    Absen Masuk
                                </button>
                            @elseif (!$myAttendance->check_out_at)
                                <button type="button" x-on:click="openPhotoDialog($el, 'out')"
                                        class="inline-flex h-11 items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                                    Absen Pulang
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
                                            <th class="px-3 py-2">Masuk</th>
                                            <th class="px-3 py-2">Status</th>
                                            <th class="px-3 py-2">Pulang</th>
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
                                                            <span class="text-red-700 dark:text-red-400">Terlambat {{ \App\Models\Attendance::lateLabel($att->late_minutes) }}</span>
                                                        @endif
                                                    @else
                                                        <span class="text-slate-500 dark:text-slate-400">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-3 py-2 tabular-nums text-slate-700 dark:text-slate-300">{{ Attendance::time($att->check_out_at) ?? '-' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </section>

            @if ($hasAreas)
                {{-- Bagian B: Kartu statistik Sales --}}
                <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="{{ $card }} p-4">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Sales Aktif</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $stats['aktif'] }}</p>
                    </div>
                    <div class="{{ $card }} p-4">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Hadir</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $stats['hadir'] }}</p>
                    </div>
                    <div class="{{ $card }} p-4">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Terlambat</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $stats['terlambat'] }}</p>
                    </div>
                    <div class="{{ $card }} p-4">
                        <p class="text-xs text-slate-500 dark:text-slate-400">Belum Absen</p>
                        <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $stats['belum_absen'] }}</p>
                    </div>
                </section>

                {{-- Header untuk bagian Absensi Sales --}}
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">Absensi Sales</h2>
                    <a href="{{ route('asm.absensi.rekap.index') }}" class="inline-flex h-11 w-full items-center justify-center whitespace-nowrap rounded-lg border border-slate-300 bg-white px-5 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                        Rekap Bulanan
                    </a>
                </div>

                {{-- Filter --}}
                <section class="{{ $card }} p-5">
                    <form method="get" action="{{ route('asm.absensi.index') }}" class="space-y-4" x-data="{ autoSubmit(el) { el.form.submit(); } }">
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <label for="tanggal" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Tanggal</label>
                                <input type="date" name="tanggal" id="tanggal" value="{{ $filters['tanggal'] }}" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            </div>
                            <div>
                                <label for="sales" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sales</label>
                                <select name="sales" id="sales" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                    <option value="">Semua Sales</option>
                                    @foreach ($salesOptions as $s)
                                        <option value="{{ $s->id }}" @selected($filters['sales'] === $s->id)>{{ $s->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="status" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Status</label>
                                <select name="status" id="status" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                    <option value="">Semua Status</option>
                                    <option value="tepat_waktu" @selected($filters['status'] === 'tepat_waktu')>Tepat Waktu</option>
                                    <option value="terlambat" @selected($filters['status'] === 'terlambat')>Terlambat</option>
                                    <option value="belum_pulang" @selected($filters['status'] === 'belum_pulang')>Belum Pulang</option>
                                    <option value="belum_absen" @selected($filters['status'] === 'belum_absen')>Belum Absen</option>
                                </select>
                            </div>
                        </div>
                    </form>
                </section>

                {{-- Tabel desktop --}}
                <section class="{{ $card }} hidden md:block">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                <tr>
                                    <th class="px-5 py-3">Sales</th>
                                    <th class="px-5 py-3">Masuk</th>
                                    <th class="px-5 py-3">Keterangan</th>
                                    <th class="px-5 py-3">Pulang</th>
                                    <th class="px-5 py-3">Area</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th class="px-5 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @forelse ($sales as $row)
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                        <td class="px-5 py-3">
                                            <p class="font-medium text-slate-900 dark:text-slate-100">{{ $row['user']->name }}</p>
                                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ '@'.$row['user']->username }}</p>
                                        </td>
                                        <td class="px-5 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $row['check_in_time'] ?? '-' }}</td>
                                        <td class="px-5 py-3">
                                            @if ($row['attendance']?->check_in_at)
                                                @if ($row['attendance']->check_in_status === 'tepat_waktu')
                                                    <span class="text-emerald-700 dark:text-emerald-400">Tepat Waktu</span>
                                                @else
                                                    <span class="text-red-700 dark:text-red-400">Terlambat {{ \App\Models\Attendance::lateLabel($row['late_minutes']) }}</span>
                                                @endif
                                            @else
                                                <span class="text-slate-500 dark:text-slate-400">-</span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3 tabular-nums text-slate-700 dark:text-slate-300">{{ $row['check_out_time'] ?? '-' }}</td>
                                        <td class="px-5 py-3 text-slate-700 dark:text-slate-300">{{ $row['area'] ?? '-' }}</td>
                                        <td class="px-5 py-3">
                                            @php
                                                $statusClass = match ($row['filter_status']) {
                                                    'tepat_waktu' => 'text-emerald-700 dark:text-emerald-400',
                                                    'terlambat' => 'text-red-700 dark:text-red-400',
                                                    'belum_pulang' => 'text-amber-700 dark:text-amber-400',
                                                    'belum_absen' => 'text-slate-500 dark:text-slate-400',
                                                    default => 'text-slate-700 dark:text-slate-300',
                                                };
                                                $statusLabel = match ($row['filter_status']) {
                                                    'tepat_waktu' => 'Tepat Waktu',
                                                    'terlambat' => 'Terlambat',
                                                    'belum_pulang' => 'Belum Pulang',
                                                    'belum_absen' => 'Belum Absen',
                                                    default => $row['status']->label(),
                                                };
                                            @endphp
                                            <span class="font-medium {{ $statusClass }}">{{ $statusLabel }}</span>
                                        </td>
                                        <td class="px-5 py-3">
                                            @if ($row['attendance'])
                                                <a href="{{ route('asm.absensi.show', $row['attendance']) }}" class="inline-flex items-center text-blue-700 hover:text-blue-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">
                                                    <x-icon name="chevron-right" class="h-5 w-5" />
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-5 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                            Tidak ada data absensi Sales.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- Kartu mobile --}}
                <section class="space-y-3 md:hidden">
                    @forelse ($sales as $row)
                        <div class="{{ $card }} p-4">
                            <a href="{{ $row['attendance'] ? route('asm.absensi.show', $row['attendance']) : '#' }}" class="block space-y-1">
                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $row['user']->name }}</p>
                                <p class="text-sm text-slate-500 dark:text-slate-400">{{ '@'.$row['user']->username }}</p>
                                @if ($row['attendance']?->check_in_at)
                                    <p class="text-sm text-slate-700 dark:text-slate-300">
                                        <span class="font-medium">Masuk:</span> {{ $row['check_in_time'] }}
                                        @if ($row['attendance']->check_in_status === 'tepat_waktu')
                                            <span class="text-emerald-700 dark:text-emerald-400">(Tepat Waktu)</span>
                                        @else
                                            <span class="text-red-700 dark:text-red-400">(Terlambat {{ \App\Models\Attendance::lateLabel($row['late_minutes']) }})</span>
                                        @endif
                                    </p>
                                    <p class="text-sm text-slate-700 dark:text-slate-300">
                                        <span class="font-medium">Pulang:</span> {{ $row['check_out_time'] ?? '-' }}
                                    </p>
                                @else
                                    <p class="text-sm text-slate-500 dark:text-slate-400">Belum absen</p>
                                @endif
                                @if ($row['area'])
                                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $row['area'] }}</p>
                                @endif
                            </a>
                        </div>
                    @empty
                        <div class="{{ $card }} p-8 text-center">
                            <p class="text-sm text-slate-500 dark:text-slate-400">Tidak ada data absensi Sales.</p>
                        </div>
                    @endforelse
                </section>
            @endif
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
                
                <h2 id="photo-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100" x-text="photoType === 'in' ? 'Absen Masuk' : 'Absen Pulang'">Absen</h2>
                
                <div class="mt-4 space-y-4">
                    {{-- Waktu (WIB, waktu server) --}}
                    <div>
                        <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Waktu</p>
                        <p class="mt-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-medium tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                           x-init="nowLabel = window.nowWib(clockOffset); setInterval(() => nowLabel = window.nowWib(clockOffset), 1000)"
                           x-text="nowLabel"></p>
                    </div>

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
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Tanggal, jam (WIB), nama, koordinat GPS, dan alamat otomatis dicetak di foto.</p>
                        {{-- Layar kamera (video langsung, dicerminkan seperti kamera depan) / hasil foto. --}}
                        <div class="relative mt-1.5 flex h-72 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-900 dark:border-slate-800">
                            <video x-ref="cameraVideo" x-show="cameraOn && ! photoPreview" autoplay playsinline muted
                                   class="h-full w-full object-cover" style="transform: scaleX(-1)" aria-label="Kamera"></video>
                            <img x-cloak x-show="photoPreview" x-bind:src="photoPreview" alt="Hasil foto selfie" class="h-full w-full object-contain">
                            <p x-show="! cameraOn && ! photoPreview" class="px-4 text-center text-sm text-slate-300"
                               x-text="cameraStarting ? 'Menyalakan kamera...' : 'Kamera belum menyala.'">Menyalakan kamera...</p>
                        </div>

                        <button type="button" x-show="! photoPreview" x-on:click="cameraOn ? takePhoto() : startCamera()"
                                x-bind:disabled="photoBusy || cameraStarting"
                                class="mt-3 inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500">
                            <x-icon name="camera" />
                            <span x-text="photoBusy ? 'Memproses foto...' : (cameraOn ? 'Ambil Foto' : (cameraStarting ? 'Menyalakan kamera...' : 'Buka Kamera'))">Ambil Foto</span>
                        </button>
                        <button type="button" x-cloak x-show="photoPreview" x-on:click="retakePhoto()" x-bind:disabled="photoSubmitting"
                                class="mt-3 inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500">
                            <x-icon name="camera" />
                            Foto Ulang
                        </button>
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
</x-asm-layout>
