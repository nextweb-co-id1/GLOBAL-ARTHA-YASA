{{--
    Detail absensi milik Sales yang login (absen pagi / absen sore).
    Variabel: $attendance (dengan relasi user, area)
--}}
@php
    use App\Models\Attendance;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $tz = 'Asia/Jakarta';
    $formatDateTime = fn ($date) => $date?->timezone($tz)->locale('id')->isoFormat('dddd, D MMMM YYYY, HH.mm');
@endphp

<x-sales-layout title="Detail Absensi" :breadcrumbs="[
    ['label' => 'Absensi', 'url' => route('sales.attendance.index')],
    ['label' => 'Detail'],
]">
    <x-page-header label="KEHADIRAN" :title="'Detail Absensi'" :subtitle="$attendance->date->locale('id')->isoFormat('dddd, D MMMM YYYY')">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.attendance.index')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        {{-- Informasi Pengguna --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Informasi</h2>
            </div>
            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Nama</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $attendance->user->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Username</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ '@'.$attendance->user->username }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Role</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $attendance->user->roleLabel() }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Tanggal</dt>
                    <dd class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $attendance->date->timezone($tz)->locale('id')->isoFormat('dddd, D MMMM YYYY') }}</dd>
                </div>
                @if ($attendance->area)
                    <div>
                        <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Area</dt>
                        <dd class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $attendance->area->name }}</dd>
                    </div>
                @endif
                {{-- Verifikasi ASM atasan (attendances.verified_by / verified_at) --}}
                <div>
                    <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Verifikasi ASM</dt>
                    <dd class="mt-1 text-sm font-semibold">
                        @if ($attendance->verified_at)
                            <span class="text-emerald-700 dark:text-emerald-400">Terverifikasi</span>
                            <span class="block text-xs font-normal text-slate-500 dark:text-slate-400">
                                oleh {{ $attendance->verifier?->name ?? '-' }} · {{ $formatDateTime($attendance->verified_at) }} WIB
                            </span>
                        @else
                            <span class="text-amber-700 dark:text-amber-400">Belum diverifikasi</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        {{-- Absen Pagi --}}
        @if ($attendance->check_in_at)
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Absen Pagi</h2>
                </div>
                <div class="p-5 space-y-4">
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Waktu</dt>
                            <dd class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $formatDateTime($attendance->check_in_at) }} WIB</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Status</dt>
                            <dd class="mt-1 text-sm font-semibold">
                                @if ($attendance->check_in_status === 'tepat_waktu')
                                    <span class="text-emerald-700 dark:text-emerald-400">Tepat Waktu</span>
                                @else
                                    <span class="text-red-700 dark:text-red-400">Terlambat {{ \App\Models\Attendance::lateLabel($attendance->late_minutes) }}</span>
                                @endif
                            </dd>
                        </div>
                        @include('attendances._late-reason')
                        @if ($attendance->check_in_latitude && $attendance->check_in_longitude)
                            <div>
                                <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Koordinat</dt>
                                <dd class="mt-1 text-sm text-slate-700 dark:text-slate-300">
                                    {{ number_format($attendance->check_in_latitude, 6) }}, {{ number_format($attendance->check_in_longitude, 6) }}
                                    @if (Attendance::mapUrl($attendance->check_in_latitude, $attendance->check_in_longitude))
                                        <a href="{{ Attendance::mapUrl($attendance->check_in_latitude, $attendance->check_in_longitude) }}" target="_blank" rel="noopener" class="ml-2 text-blue-700 hover:underline dark:text-blue-400">[Buka peta]</a>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    </dl>

                    @if ($attendance->check_in_photo_url)
                        <div>
                            <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Foto Pagi</p>
                            <img src="{{ $attendance->check_in_photo_url }}" alt="Foto absen pagi" class="mt-2 max-h-96 w-full rounded-lg border border-slate-200 object-contain dark:border-slate-800">
                        </div>
                    @endif

                    @if ($attendance->check_in_latitude && $attendance->check_in_longitude)
                        <div>
                            <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Peta Lokasi Pagi</p>
                            <div id="map-in" class="mt-2 h-64 rounded-lg border border-slate-200 dark:border-slate-800"></div>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        {{-- Absen Sore --}}
        @if ($attendance->check_out_at)
            <section class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Absen Sore</h2>
                </div>
                <div class="p-5 space-y-4">
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Waktu</dt>
                            <dd class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $formatDateTime($attendance->check_out_at) }} WIB</dd>
                        </div>
                        @if ($attendance->work_duration)
                            <div>
                                <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Lama Kerja</dt>
                                <dd class="mt-1 text-sm font-medium text-slate-900 dark:text-slate-100">{{ $attendance->work_duration }}</dd>
                            </div>
                        @endif
                        @if ($attendance->check_out_latitude && $attendance->check_out_longitude)
                            <div>
                                <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Koordinat</dt>
                                <dd class="mt-1 text-sm text-slate-700 dark:text-slate-300">
                                    {{ number_format($attendance->check_out_latitude, 6) }}, {{ number_format($attendance->check_out_longitude, 6) }}
                                    @if (Attendance::mapUrl($attendance->check_out_latitude, $attendance->check_out_longitude))
                                        <a href="{{ Attendance::mapUrl($attendance->check_out_latitude, $attendance->check_out_longitude) }}" target="_blank" rel="noopener" class="ml-2 text-blue-700 hover:underline dark:text-blue-400">[Buka peta]</a>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    </dl>

                    @if ($attendance->check_out_photo_url)
                        <div>
                            <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Foto Sore</p>
                            <img src="{{ $attendance->check_out_photo_url }}" alt="Foto absen sore" class="mt-2 max-h-96 w-full rounded-lg border border-slate-200 object-contain dark:border-slate-800">
                        </div>
                    @endif

                    @if ($attendance->check_out_latitude && $attendance->check_out_longitude)
                        <div>
                            <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Peta Lokasi Sore</p>
                            <div id="map-out" class="mt-2 h-64 rounded-lg border border-slate-200 dark:border-slate-800"></div>
                        </div>
                    @endif
                </div>
            </section>
        @endif
    </x-page-overlap>

    @if (($attendance->check_in_latitude && $attendance->check_in_longitude) || ($attendance->check_out_latitude && $attendance->check_out_longitude))
        @push('scripts')
            <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    @if ($attendance->check_in_latitude && $attendance->check_in_longitude)
                        const mapIn = L.map('map-in', { scrollWheelZoom: false }).setView([{{ $attendance->check_in_latitude }}, {{ $attendance->check_in_longitude }}], 15);
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            maxZoom: 19,
                            attribution: '© OpenStreetMap'
                        }).addTo(mapIn);
                        L.marker([{{ $attendance->check_in_latitude }}, {{ $attendance->check_in_longitude }}]).addTo(mapIn)
                            .bindPopup('Lokasi Absen Pagi').openPopup();
                    @endif

                    @if ($attendance->check_out_latitude && $attendance->check_out_longitude)
                        const mapOut = L.map('map-out', { scrollWheelZoom: false }).setView([{{ $attendance->check_out_latitude }}, {{ $attendance->check_out_longitude }}], 15);
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            maxZoom: 19,
                            attribution: '© OpenStreetMap'
                        }).addTo(mapOut);
                        L.marker([{{ $attendance->check_out_latitude }}, {{ $attendance->check_out_longitude }}]).addTo(mapOut)
                            .bindPopup('Lokasi Absen Sore').openPopup();
                    @endif
                });
            </script>
        @endpush
    @endif
</x-sales-layout>
