{{--
    Halaman check-in (mobile-first): info outlet, peta kecil (titik outlet, posisi pengguna, radius),
    status lokasi langsung (watchPosition), foto toko (dikompres di browser), tombol Check-in.
    Tombol aktif hanya bila lokasi & foto sesuai aturan; server tetap memeriksa ulang (VisitService).
    Variabel: $outlet, $task (DailyTask|null), $config (untuk Alpine "visitCheckIn").
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btnPrimary = 'inline-flex h-12 w-full items-center justify-center rounded-lg bg-blue-800 px-6 text-base font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 md:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-base font-semibold text-slate-900 hover:bg-slate-50 focus-within:ring-2 focus-within:ring-blue-700 focus-within:ring-offset-2 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-within:ring-blue-500 dark:focus-within:ring-offset-slate-900';
    $tone = [
        'emerald' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300',
        'red' => 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300',
        'amber' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300',
        'slate' => 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300',
    ];
@endphp

<x-sales-layout :title="'Check-in '.$outlet->name" :breadcrumbs="[
    ['label' => 'Kunjungan', 'url' => route('sales.visits.index')],
    ['label' => 'Check-in'],
]" :flash="false">
    <x-page-header label="KUNJUNGAN" title="Check-in" :subtitle="$outlet->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.visits.start')">Ganti outlet</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap>
        <form method="POST" action="{{ route('sales.visits.check-in.store', $outlet) }}" enctype="multipart/form-data" novalidate
              x-data="visitCheckIn(@js($config))" data-gps-dummy-lat="{{ $outlet->latitude }}" data-gps-dummy-lng="{{ $outlet->longitude }}" x-on:submit="submit($event)" x-on:pageshow.window="submitting = false"
              class="space-y-4">
            @csrf
            <input type="hidden" name="latitude" x-bind:value="position ? position.lat.toFixed(7) : ''">
            <input type="hidden" name="longitude" x-bind:value="position ? position.lng.toFixed(7) : ''">
            <input type="hidden" name="accuracy" x-bind:value="position ? position.accuracy.toFixed(1) : ''">
            {{-- Foto hasil kompresi (diisi JS lewat DataTransfer). --}}
            <input type="file" name="photo" x-ref="photoInput" class="hidden" tabindex="-1" aria-hidden="true">

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    <ul class="space-y-1">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Outlet & peta --}}
            <section aria-labelledby="outlet-title" class="{{ $card }} overflow-hidden">
                <div class="p-4 sm:p-5">
                    <h2 id="outlet-title" class="break-words text-lg font-bold text-slate-900 dark:text-slate-100">{{ $outlet->name }}</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $outlet->code }} · {{ $outlet->area?->name }}</p>
                    @if (filled($outlet->address))
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $outlet->address }}</p>
                    @endif
                    <p class="mt-1 text-sm font-bold {{ $outlet->order_status?->textClass() }}">{{ $outlet->order_status_label }}</p>
                    <p class="mt-1 text-sm {{ $task ? 'font-medium text-blue-700 dark:text-blue-400' : 'text-slate-500 dark:text-slate-400' }}">
                        {{ $task ? 'Task hari ini, urutan '.$task->sequence.' — akan ditandai berjalan.' : 'Kunjungan tanpa task.' }}
                    </p>
                </div>
                <div class="relative h-56 border-t border-slate-200 sm:h-72 dark:border-slate-800">
                    <div x-ref="map" class="absolute inset-0 z-0" role="img" aria-label="Peta titik outlet dan posisi Anda"></div>
                    <div x-cloak x-show="mapError" x-text="mapError" class="absolute inset-0 z-[1000] flex items-center justify-center bg-slate-50 text-sm text-red-700 dark:bg-slate-900 dark:text-red-400"></div>
                </div>
            </section>

            {{-- Foto toko --}}
            <section aria-labelledby="photo-title" class="{{ $card }} p-4 sm:p-5">
                <h2 id="photo-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Foto toko</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">Foto bagian depan toko. Foto dikecilkan otomatis sebelum dikirim.</p>

                <div class="mt-3" x-show="photoPreview" x-cloak>
                    <img x-bind:src="photoPreview" alt="Pratinjau foto toko" class="max-h-72 w-full rounded-lg border border-slate-200 object-contain dark:border-slate-800">
                </div>

                <label class="{{ $btnOutline }} mt-3">
                    <x-icon name="camera" />
                    <span x-text="photoBusy ? 'Memproses foto...' : (photoReady ? 'Ambil Ulang Foto' : 'Ambil Foto Toko')">Ambil Foto Toko</span>
                    <input type="file" accept="image/*" capture="environment" class="sr-only" x-on:change="pickPhoto($event)" x-bind:disabled="photoBusy">
                </label>
                <p x-cloak x-show="photoError" x-text="photoError" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-400"></p>
                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Jika kamera tidak terbuka, izinkan akses kamera untuk browser ini. Lokasi dan kamera hanya bekerja di HTTPS atau localhost.</p>
            </section>

            {{-- Status & tombol (menempel di bawah layar pada mobile) --}}
            <section aria-label="Check-in" class="{{ $card }} sticky bottom-[calc(88px+env(safe-area-inset-bottom))] z-20 space-y-3 p-4 sm:p-5 lg:static">
                <p role="status" aria-live="polite" class="rounded-lg border px-3 py-2 text-sm font-semibold"
                   x-bind:class="{{ Js::from($tone) }}[status.tone]" x-text="status.text">Mencari lokasi Anda...</p>
                <p class="text-xs text-slate-500 dark:text-slate-400" x-show="accuracyText" x-text="accuracyText"></p>
                <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="! canSubmit">
                    <span x-text="submitting ? 'Mengirim...' : 'Check-in'">Check-in</span>
                </button>
                <p class="text-xs text-slate-500 dark:text-slate-400" x-show="! canSubmit && ! submitting">
                    Tombol aktif setelah lokasi sesuai dan foto toko diambil.
                </p>
            </section>
        </form>
    </x-page-overlap>
</x-sales-layout>
