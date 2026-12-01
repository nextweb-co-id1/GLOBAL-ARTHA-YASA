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
    // Baris nama pada stempel foto absen.
    $stampUser = auth()->user()->name.' (@'.auth()->user()->username.')'.($area ? ' · Area '.$area->name : '');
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
            rawPhoto: null,
            cameraStream: null,
            cameraOn: false,
            cameraStarting: false,
            addressLoading: false,
            clockOffset: {{ now()->getTimestampMs() }} - Date.now(),
            nowLabel: '',
            nowMs: Date.now(),
            trigger: null,

            {{-- Terlambat: batas tepat waktu (jam masuk + toleransi). Lewat 1 menit = terlambat (sama dengan server). --}}
            lateDeadlineMs: {{ $lateDeadlineMs }},
            lateReason: '',
            lateProofName: '',
            get lateMinutesNow() {
                return Math.floor((this.nowMs + this.clockOffset - this.lateDeadlineMs) / 60000);
            },
            get isLateNow() {
                return this.photoType === 'in' && this.lateMinutesNow >= 1;
            },
            lateLabel(m) {
                const h = Math.floor(m / 60), r = m % 60;
                return h === 0 ? `${r} menit` : (r === 0 ? `${h} jam` : `${h} jam ${r} menit`);
            },
            tickNow() {
                this.nowMs = Date.now();
                this.nowLabel = window.nowWib(this.clockOffset);
            },

            {{-- Dialog sakit / izin / cuti (form biasa ke sales.leaves.store, kembali ke halaman ini). --}}
            leaveDialog: @js(old('from') === 'attendance'),
            leaveType: @js(old('type', 'sakit')),
            leaveSubmitting: false,
            leaveTrigger: null,
            openLeaveDialog(el, type) {
                this.leaveTrigger = el;
                this.leaveType = type;
                this.leaveSubmitting = false;
                this.leaveDialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$nextTick(() => this.$refs.leaveReason?.focus());
            },
            closeLeaveDialog() {
                if (this.leaveSubmitting) return;
                this.leaveDialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.leaveTrigger);
            },

            get canSubmit() {
                return this.latitude !== null && this.longitude !== null &&
                       this.accuracy !== null && this.accuracy <= 100 &&
                       this.photoFile !== null && !this.photoSubmitting &&
                       (! this.isLateNow || this.lateReason.trim().length >= 5);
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
                this.lateReason = '';
                this.lateProofName = '';
                if (this.$refs.lateProof) this.$refs.lateProof.value = '';
                this.tickNow();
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
                    { text: (this.photoType === 'in' ? 'ABSEN PAGI' : 'ABSEN SORE') + ' · ' + window.nowWib(this.clockOffset), bold: true },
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
                if (this.isLateNow) {
                    form.append('late_reason', this.lateReason.trim());
                    const proof = this.$refs.lateProof?.files?.[0];
                    if (proof) form.append('late_proof', proof);
                }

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
         x-init="setInterval(() => tickNow(), 1000)"
         x-on:keydown.escape.window="closePhotoDialog(); closeLeaveDialog()">

        <x-page-header label="KEHADIRAN" title="Absensi" subtitle="Absen datang (pagi) saat mulai kerja, absen pulang (sore) saat selesai, atau ajukan sakit / izin." />

        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            {{-- Error validasi (mis. foto/lokasi) yang tidak ikut flash "error". --}}
            @if ($errors->any() && ! session('error') && old('from') !== 'attendance')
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
                                                <span class="ml-2 text-red-700 dark:text-red-400">Terlambat {{ \App\Models\Attendance::lateLabel($myAttendance->late_minutes) }}</span>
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
                                @if ($myAttendance->late_reason)
                                    <p class="mt-2 text-sm text-slate-700 dark:text-slate-300"><span class="font-medium">Alasan terlambat:</span> {{ $myAttendance->late_reason }}</p>
                                @endif
                                @if ($myAttendance->check_out_at)
                                    <p class="mt-3 text-sm font-medium text-emerald-700 dark:text-emerald-400">Absen hari ini lengkap.</p>
                                @endif
                            @elseif ($leave)
                                <p class="text-sm text-slate-700 dark:text-slate-300">
                                    Hari ini Anda <span class="font-semibold">{{ strtolower($leave->typeLabel()) }}</span> (disetujui). Tidak perlu absen.
                                </p>
                            @elseif ($pendingLeave)
                                <p class="text-sm text-slate-700 dark:text-slate-300">
                                    Pengajuan <span class="font-semibold">{{ strtolower($pendingLeave->typeLabel()) }}</span> hari ini menunggu persetujuan ASM.
                                    <a href="{{ route('sales.leaves.show', $pendingLeave) }}" class="font-medium text-blue-700 hover:underline dark:text-blue-400">Lihat pengajuan</a>
                                </p>
                            @else
                                <p class="text-sm text-slate-500 dark:text-slate-400">Belum absen hari ini.</p>
                            @endif
                        </div>
                    </div>

                    {{--
                        Pilihan absen: Absen Datang (pagi), Absen Pulang (sore), Sakit, Izin.
                        Terlambat otomatis terdeteksi saat Absen Datang lewat jam masuk + toleransi
                        (wajib alasan, bukti opsional). Sakit/Izin = pengajuan ke ASM (sakit wajib bukti).
                    --}}
                    @php
                        $checkedIn = (bool) $myAttendance?->check_in_at;
                        $checkedOut = (bool) $myAttendance?->check_out_at;
                        $onLeave = (bool) $leave;
                        $canIn = ! $checkedIn && ! $onLeave;
                        $canOut = $checkedIn && ! $checkedOut;
                        // Sakit/izin hanya bila hari ini belum absen datang dan belum ada pengajuan hari ini.
                        $canLeave = ! $checkedIn && ! $onLeave && ! $pendingLeave;
                        $options = [
                            ['key' => 'in', 'label' => 'Absen Datang', 'sub' => 'Absen pagi · selfie + GPS', 'icon' => 'arrow-right-on-rectangle', 'enabled' => $canIn,
                             'tone' => 'blue', 'note' => $checkedIn ? 'Sudah absen '.Attendance::time($myAttendance->check_in_at) : ($onLeave ? 'Sedang '.mb_strtolower($leave->typeLabel()) : null)],
                            ['key' => 'out', 'label' => 'Absen Pulang', 'sub' => 'Absen sore · selfie + GPS', 'icon' => 'arrow-left-on-rectangle', 'enabled' => $canOut,
                             'tone' => 'blue', 'note' => $checkedOut ? 'Sudah absen '.Attendance::time($myAttendance->check_out_at) : (! $checkedIn ? 'Absen datang dulu' : null)],
                            ['key' => 'sakit', 'label' => 'Sakit', 'sub' => 'Alasan + bukti (wajib)', 'icon' => 'heart', 'enabled' => $canLeave,
                             'tone' => 'amber', 'note' => $checkedIn ? 'Sudah absen datang' : ($pendingLeave ? 'Ada pengajuan menunggu' : ($onLeave ? 'Sudah disetujui' : null))],
                            ['key' => 'izin', 'label' => 'Izin', 'sub' => 'Alasan + bukti (opsional)', 'icon' => 'document-text', 'enabled' => $canLeave,
                             'tone' => 'amber', 'note' => $checkedIn ? 'Sudah absen datang' : ($pendingLeave ? 'Ada pengajuan menunggu' : ($onLeave ? 'Sudah disetujui' : null))],
                        ];
                    @endphp
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Pilih Absen</h3>
                        <div class="mt-2 grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="attendance-options">
                            @foreach ($options as $opt)
                                @php
                                    $click = in_array($opt['key'], ['in', 'out'], true)
                                        ? "openPhotoDialog(\$el, '{$opt['key']}')"
                                        : "openLeaveDialog(\$el, '{$opt['key']}')";
                                    $toneOn = $opt['tone'] === 'blue'
                                        ? 'border-blue-200 bg-blue-50 text-blue-900 hover:border-blue-400 hover:bg-blue-100 dark:border-blue-900 dark:bg-blue-500/10 dark:text-blue-200 dark:hover:border-blue-700'
                                        : 'border-amber-200 bg-amber-50 text-amber-900 hover:border-amber-400 hover:bg-amber-100 dark:border-amber-900 dark:bg-amber-500/10 dark:text-amber-200 dark:hover:border-amber-700';
                                @endphp
                                <button type="button" @if ($opt['enabled']) x-on:click="{{ $click }}" @else disabled aria-disabled="true" @endif
                                        data-option="{{ $opt['key'] }}"
                                        @class([
                                            'flex min-h-[96px] flex-col items-start gap-1 rounded-xl border p-4 text-left transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900',
                                            $toneOn => $opt['enabled'],
                                            'cursor-not-allowed border-slate-200 bg-slate-50 text-slate-400 dark:border-slate-800 dark:bg-slate-800/40 dark:text-slate-500' => ! $opt['enabled'],
                                        ])>
                                    <x-icon :name="$opt['icon']" class="h-6 w-6" />
                                    <span class="text-sm font-semibold">{{ $opt['label'] }}</span>
                                    <span class="text-xs opacity-80">{{ $opt['enabled'] || ! $opt['note'] ? $opt['sub'] : $opt['note'] }}</span>
                                </button>
                            @endforeach
                        </div>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                            Absen datang lewat jam {{ $startTime }}@if($tolerance > 0) (+{{ $tolerance }} menit toleransi)@endif otomatis tercatat <span class="font-medium text-red-700 dark:text-red-400">terlambat</span> dan wajib menyertakan alasan.
                            Untuk cuti atau melihat riwayat pengajuan, buka <a href="{{ route('sales.leaves.index') }}" class="font-medium text-blue-700 hover:underline dark:text-blue-400">Cuti / Sakit / Izin</a>.
                        </p>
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
                                                            <span class="text-red-700 dark:text-red-400">Terlambat {{ \App\Models\Attendance::lateLabel($att->late_minutes) }}</span>
                                                            @if ($att->late_reason)
                                                                <span class="block max-w-[16rem] truncate text-xs text-slate-500 dark:text-slate-400" title="{{ $att->late_reason }}">Alasan: {{ $att->late_reason }}</span>
                                                            @endif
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
                 class="relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">

                <h2 id="photo-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100" x-text="photoType === 'in' ? 'Absen Datang (Pagi)' : 'Absen Pulang (Sore)'">Absen</h2>
                
                <div class="mt-4 space-y-4">
                    {{-- Waktu (WIB, waktu server) --}}
                    <div>
                        <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Waktu</p>
                        <p class="mt-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-medium tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                           x-text="nowLabel"></p>
                        {{-- Status saat ini (absen datang): tepat waktu / terlambat --}}
                        <p x-show="photoType === 'in'" class="mt-1.5 text-sm font-semibold"
                           x-bind:class="isLateNow ? 'text-red-700 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400'"
                           x-text="isLateNow ? `Terlambat ${lateLabel(lateMinutesNow)} (jam masuk {{ $startTime }}{{ $tolerance > 0 ? ', toleransi '.$tolerance.' menit' : '' }})` : 'Tepat waktu'"></p>
                    </div>

                    {{-- Terlambat: alasan wajib + bukti opsional --}}
                    <div x-cloak x-show="isLateNow" class="space-y-3 rounded-lg border border-red-200 bg-red-50 p-3 dark:border-red-900 dark:bg-red-950/40">
                        <div>
                            <label for="late_reason" class="text-sm font-medium text-slate-800 dark:text-slate-200">Alasan terlambat <span class="text-red-700 dark:text-red-400">*</span></label>
                            <textarea id="late_reason" x-model="lateReason" rows="2" maxlength="1000"
                                      placeholder="Mis. ban motor bocor di jalan, macet karena kecelakaan, dll."
                                      class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"></textarea>
                            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400" x-show="lateReason.trim().length < 5">Wajib diisi, minimal 5 karakter.</p>
                        </div>
                        <div>
                            <label for="late_proof" class="text-sm font-medium text-slate-800 dark:text-slate-200">Bukti <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></label>
                            <input id="late_proof" x-ref="lateProof" type="file" accept="image/*,application/pdf"
                                   x-on:change="lateProofName = $event.target.files?.[0]?.name || ''"
                                   class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-white file:px-3 file:py-2 file:text-sm file:font-semibold file:text-blue-800 hover:file:bg-blue-50 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">Foto kejadian / surat keterangan. JPG, PNG, WEBP, atau PDF, maks. 5 MB.</p>
                        </div>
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

        {{-- Dialog Sakit / Izin (pengajuan ke ASM). Error validasi -> dialog terbuka lagi dengan isian lama. --}}
        @php
            $todayDate = \App\Services\AttendanceStatusService::today();
            $leaveErrors = old('from') === 'attendance' ? $errors : new \Illuminate\Support\ViewErrorBag;
            $field = 'mt-1.5 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100';
        @endphp
        <div x-cloak x-show="leaveDialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
            <div x-show="leaveDialog" x-on:click="closeLeaveDialog()" aria-hidden="true" class="absolute inset-0 bg-slate-900/60"></div>

            <form x-ref="leaveDialogEl" x-show="leaveDialog" role="dialog" aria-modal="true" aria-labelledby="leave-dialog-title"
                  method="POST" action="{{ route('sales.leaves.store') }}" enctype="multipart/form-data" novalidate
                  x-on:keydown.tab="trap($event, $refs.leaveDialogEl)"
                  x-on:submit="leaveSubmitting = true"
                  class="relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
                @csrf
                <input type="hidden" name="from" value="attendance">

                <h2 id="leave-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100" x-text="`Ajukan ${leaveType === 'sakit' ? 'Sakit' : (leaveType === 'izin' ? 'Izin' : 'Cuti')}`">Ajukan</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Dikirim ke ASM Anda untuk disetujui. Setelah disetujui, Anda tidak perlu absen pada tanggal tersebut.</p>

                <div class="mt-4 space-y-4">
                    <fieldset>
                        <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis</legend>
                        <div class="mt-1.5 grid grid-cols-3 gap-2">
                            @foreach ($leaveTypes as $value => $label)
                                <label class="flex min-h-[44px] cursor-pointer items-center justify-center rounded-lg border px-3 text-sm font-semibold"
                                       x-bind:class="leaveType === @js($value) ? 'border-blue-700 bg-blue-50 text-blue-800 dark:border-blue-500 dark:bg-blue-500/10 dark:text-blue-300' : 'border-slate-300 text-slate-700 dark:border-slate-700 dark:text-slate-300'">
                                    <input type="radio" name="type" value="{{ $value }}" x-model="leaveType" class="sr-only">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$leaveErrors->get('type')" class="mt-1.5" />
                    </fieldset>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="min-w-0">
                            <label for="leave_start" class="text-sm font-medium text-slate-700 dark:text-slate-300">Dari tanggal</label>
                            <input id="leave_start" name="start_date" type="date" value="{{ old('start_date', $todayDate) }}" class="{{ $field }}" required>
                        </div>
                        <div class="min-w-0">
                            <label for="leave_end" class="text-sm font-medium text-slate-700 dark:text-slate-300">Sampai tanggal</label>
                            <input id="leave_end" name="end_date" type="date" value="{{ old('end_date', $todayDate) }}" class="{{ $field }}" required>
                        </div>
                    </div>
                    <x-input-error :messages="array_merge($leaveErrors->get('start_date'), $leaveErrors->get('end_date'))" class="-mt-2" />
                    <p class="-mt-2 text-xs text-slate-500 dark:text-slate-400">
                        <span x-show="leaveType === 'sakit'">Sakit boleh diajukan mundur sampai {{ $sickBackdate }} hari.</span>
                        <span x-show="leaveType !== 'sakit'">Izin & cuti mulai hari ini atau nanti.</span>
                    </p>

                    <div>
                        <label for="leave_reason" class="text-sm font-medium text-slate-700 dark:text-slate-300">Alasan <span class="text-red-700 dark:text-red-400">*</span></label>
                        <textarea id="leave_reason" x-ref="leaveReason" name="reason" rows="3" maxlength="1000" required
                                  x-bind:placeholder="leaveType === 'sakit' ? 'Mis. demam tinggi, periksa ke dokter.' : 'Mis. mengurus dokumen keluarga.'"
                                  class="{{ $field }}">{{ old('from') === 'attendance' ? old('reason') : '' }}</textarea>
                        <x-input-error :messages="$leaveErrors->get('reason')" class="mt-1.5" />
                    </div>

                    <div>
                        <label for="leave_attachment" class="text-sm font-medium text-slate-700 dark:text-slate-300">
                            Bukti
                            <span x-show="leaveType === 'sakit'" class="text-red-700 dark:text-red-400">* (surat dokter / foto)</span>
                            <span x-show="leaveType !== 'sakit'" class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span>
                        </label>
                        <input id="leave_attachment" name="attachment" type="file" accept="image/*,application/pdf" x-bind:required="leaveType === 'sakit'"
                               class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-blue-800 hover:file:bg-blue-100 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">JPG, PNG, WEBP, atau PDF, maks. 5 MB.</p>
                        <x-input-error :messages="$leaveErrors->get('attachment')" class="mt-1.5" />
                    </div>
                </div>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" x-on:click="closeLeaveDialog()" x-bind:disabled="leaveSubmitting"
                            class="inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-5 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:opacity-50 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500">
                        Batal
                    </button>
                    <button type="submit" x-bind:disabled="leaveSubmitting"
                            class="inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500">
                        <span x-text="leaveSubmitting ? 'Mengirim...' : 'Kirim Pengajuan'">Kirim Pengajuan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-sales-layout>
