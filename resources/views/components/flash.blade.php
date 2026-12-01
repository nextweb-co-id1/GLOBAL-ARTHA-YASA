{{--
    Notifikasi flash (session 'success' / 'error') bergaya kartu melayang:
    ikon bulat bergradien, judul + pesan, tombol tutup, bayangan berlapis.
    - Sukses: hilang sendiri setelah 6 detik (berhenti saat kursor di atasnya), ada garis progres.
    - Gagal: tetap tampil sampai ditutup.
    Pesan hanya dicetak sekali (ada test yang menghitungnya).

    Pakai: <x-flash />  atau  <x-flash class="mb-6" />
--}}
@php
    $items = array_filter([
        'success' => session('success'),
        'error' => session('error'),
    ]);

    $styles = [
        'success' => [
            'role' => 'status',
            'title' => 'Berhasil',
            'ring' => 'ring-emerald-200/80 dark:ring-emerald-800/60',
            'bar' => 'from-emerald-400 to-emerald-600',
            'icon' => 'from-emerald-400 to-emerald-600 shadow-emerald-500/40 ring-emerald-50 dark:ring-emerald-950',
            'titleColor' => 'text-emerald-800 dark:text-emerald-300',
            'progress' => 'bg-emerald-500/70',
            'path' => 'm4.5 12.75 6 6 9-13.5',
        ],
        'error' => [
            'role' => 'alert',
            'title' => 'Gagal',
            'ring' => 'ring-red-200/80 dark:ring-red-800/60',
            'bar' => 'from-red-400 to-red-600',
            'icon' => 'from-red-400 to-red-600 shadow-red-500/40 ring-red-50 dark:ring-red-950',
            'titleColor' => 'text-red-800 dark:text-red-300',
            'progress' => 'bg-red-500/70',
            'path' => 'M12 9v3.75m0 3.75h.008v.008H12v-.008Z',
        ],
    ];
@endphp

@if ($items)
    <div {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }}>
        @foreach ($items as $type => $message)
            @php $s = $styles[$type]; $auto = $type === 'success'; @endphp
            <div x-data="{
                     show: true, paused: false, left: 100, timer: null,
                     init() {
                         if (! {{ $auto ? 'true' : 'false' }}) return;
                         this.timer = setInterval(() => {
                             if (this.paused) return;
                             this.left -= 100 / 60;
                             if (this.left <= 0) { clearInterval(this.timer); this.show = false; }
                         }, 100);
                     },
                     close() { clearInterval(this.timer); this.show = false; },
                 }"
                 x-show="show"
                 x-transition:enter="transition ease-out duration-300 motion-reduce:transition-none"
                 x-transition:enter-start="opacity-0 -translate-y-2 scale-[0.98]"
                 x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                 x-transition:leave="transition ease-in duration-200 motion-reduce:transition-none"
                 x-transition:leave-start="opacity-100 translate-y-0"
                 x-transition:leave-end="opacity-0 -translate-y-2"
                 x-on:mouseenter="paused = true" x-on:mouseleave="paused = false"
                 role="{{ $s['role'] }}"
                 class="flash-card relative overflow-hidden rounded-2xl bg-white ring-1 {{ $s['ring'] }} dark:bg-slate-900">
                {{-- Aksen kiri bergradien --}}
                <span aria-hidden="true" class="absolute inset-y-0 left-0 w-1.5 bg-gradient-to-b {{ $s['bar'] }}"></span>

                <div class="flex items-start gap-3.5 py-3.5 pl-5 pr-3 sm:gap-4 sm:py-4 sm:pl-6">
                    <span aria-hidden="true"
                          class="mt-0.5 inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br text-white shadow-lg ring-4 {{ $s['icon'] }}">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="{{ $s['path'] }}" />
                        </svg>
                    </span>

                    <div class="min-w-0 flex-1 pt-0.5">
                        <p class="text-sm font-bold {{ $s['titleColor'] }}">{{ $s['title'] }}</p>
                        <p class="mt-0.5 text-sm leading-relaxed text-slate-700 dark:text-slate-300">{{ $message }}</p>
                    </div>

                    <button type="button" x-on:click="close()" aria-label="Tutup notifikasi"
                            class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:h-9 sm:w-9 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                        <x-icon name="x-mark" class="h-5 w-5" />
                    </button>
                </div>

                @if ($auto)
                    <span aria-hidden="true" class="absolute inset-x-0 bottom-0 h-1 bg-slate-100 dark:bg-slate-800">
                        <span class="block h-full {{ $s['progress'] }} transition-[width] duration-100 ease-linear" x-bind:style="'width:' + left + '%'"></span>
                    </span>
                @endif
            </div>
        @endforeach
    </div>
@endif
