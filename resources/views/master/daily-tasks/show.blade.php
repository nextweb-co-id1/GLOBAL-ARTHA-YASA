{{--
    Detail task harian (master, READ-ONLY): info task, outlet + peta kecil (titik outlet & titik
    check-in), jarak check-in, foto kunjungan (dialog; lewat route terproteksi visits.*), hasil kunjungan.
    Tidak ada tombol tambah/ubah/hapus.
--}}
@php
    use App\Enums\VisitStatus;
    use App\Models\Visit;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $row = 'flex justify-between gap-4 px-4 py-2.5 sm:px-5';
    $dt = 'shrink-0 text-slate-500 dark:text-slate-400';
    $dd = 'min-w-0 break-words text-right text-slate-900 dark:text-slate-100';
    $h2 = 'border-b border-slate-200 px-4 py-3 text-base font-semibold text-slate-900 sm:px-5 dark:border-slate-800 dark:text-slate-100';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';

    $outlet = $task->outlet;
    $sales = $task->sales;
    $asm = $task->asm ?? $task->creator;
    $dateLabel = $task->task_date->locale('id')->isoFormat('dddd, D MMMM YYYY');
    $userNote = fn ($u) => $u === null ? '' : ($u->trashed() ? ' (dihapus)' : (isset($u->is_active) && ! $u->is_active ? ' (nonaktif)' : ''));
    $wib = fn ($at) => $at?->copy()->setTimezone(Visit::TIMEZONE)->locale('id')->isoFormat('D MMM YYYY, HH.mm');

    $photos = $visit
        ? collect($visit->check_in_photo_path ? [['url' => $visit->check_in_photo_url, 'label' => 'Foto check-in']] : [])
            ->merge($visit->photos->values()->map(fn ($p, $i) => ['url' => $p->url, 'label' => 'Foto kunjungan '.($i + 1)]))
            ->values()
        : collect();
@endphp

<x-master-layout title="Detail Task" :breadcrumbs="[
    ['label' => 'Daily Task per Area', 'url' => route('master.daily-tasks.index')],
    ['label' => 'Detail Task'],
]" :flash="false">
    <div x-data="{
            viewer: false,
            photo: { url: '', label: '' },
            trigger: null,
            open(p, el) { this.photo = p; this.trigger = el; this.viewer = true; document.documentElement.classList.add('overflow-hidden'); this.$focusDialog(() => this.$refs.viewer); },
            close() { if (! this.viewer) return; this.viewer = false; document.documentElement.classList.remove('overflow-hidden'); this.$focusSafely(this.trigger); },
         }" x-on:keydown.escape.window="close()">

        <x-page-header label="DAILY TASK" :title="$outlet?->name ?? 'Detail Task'" :subtitle="$dateLabel">
            <x-slot:actions>
                <x-page-header-button variant="outline" :href="$backUrl">Kembali</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap class="space-y-4">
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                {{-- Info task --}}
                <section aria-labelledby="task-title" class="{{ $card }}">
                    <h2 id="task-title" class="{{ $h2 }}">Info Task</h2>
                    <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Tanggal</dt><dd class="{{ $dd }}">{{ $dateLabel }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Status</dt><dd class="{{ $dd }} font-bold {{ $task->progress_class }}">{{ $task->progress_label }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Urutan kunjungan</dt><dd class="{{ $dd }} tabular-nums">{{ $task->sequence ?? '-' }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Sales</dt><dd class="{{ $dd }}">{{ $sales?->name ?? '-' }}{{ $userNote($sales) }}@if ($sales)<span class="block text-xs text-slate-500 dark:text-slate-400">{{ '@'.$sales->username }}</span>@endif</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">ASM pembuat</dt><dd class="{{ $dd }}">{{ $asm?->name ?? '-' }}{{ $userNote($asm) }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Instruksi ASM</dt><dd class="{{ $dd }}">{{ $task->notes ?: '-' }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Check-in</dt><dd class="{{ $dd }} tabular-nums">{{ $wib($visit?->check_in_at ?? $task->checked_in_at) ?? '-' }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Selesai</dt><dd class="{{ $dd }} tabular-nums">{{ $wib($visit?->check_out_at ?? $task->completed_at) ?? '-' }}</dd></div>
                        @if ($task->cancelled_reason)
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Alasan batal</dt><dd class="{{ $dd }}">{{ $task->cancelled_reason }}</dd></div>
                        @endif
                    </dl>
                </section>

                {{-- Outlet + peta --}}
                <section aria-labelledby="outlet-title" class="{{ $card }} overflow-hidden" x-data="visitMap(@js($map))">
                    <div class="border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                        <h2 id="outlet-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Outlet &amp; Lokasi</h2>
                        <p class="mt-0.5 flex flex-wrap gap-x-4 text-xs text-slate-600 dark:text-slate-400">
                            <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-blue-900" aria-hidden="true"></span>Titik outlet</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-emerald-600" aria-hidden="true"></span>Titik check-in</span>
                        </p>
                    </div>
                    <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Outlet</dt>
                            <dd class="{{ $dd }}">
                                @if ($outlet && ! $outlet->trashed())
                                    <a href="{{ route('master.outlets.show', $outlet) }}" class="{{ $link }}">{{ $outlet->name }}</a>
                                @else
                                    {{ $outlet?->name ?? '-' }} <span class="text-slate-500 dark:text-slate-400">(dihapus)</span>
                                @endif
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $outlet?->code }}</span>
                            </dd>
                        </div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Area task</dt><dd class="{{ $dd }}">{{ $task->area?->name ?? '-' }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Alamat</dt><dd class="{{ $dd }}">{{ $outlet?->address ?: '-' }}</dd></div>
                        <div class="{{ $row }}">
                            <dt class="{{ $dt }}">Jarak check-in</dt>
                            <dd class="{{ $dd }}">
                                @if (! $visit)
                                    -
                                @elseif ($map['outlet'] === null)
                                    <span class="font-medium text-amber-700 dark:text-amber-400">Outlet tanpa titik lokasi</span>
                                @else
                                    <span class="tabular-nums">{{ Visit::formatDistance($distance) ?? '-' }}</span>
                                    @if ($visit->outside_radius)
                                        <span class="block text-xs font-medium text-amber-700 dark:text-amber-400">Di luar radius (maks {{ $map['maxDistance'] }} m)</span>
                                    @endif
                                @endif
                            </dd>
                        </div>
                    </dl>
                    <div class="relative h-64 border-t border-slate-200 lg:h-72 dark:border-slate-800">
                        <div x-ref="map" class="absolute inset-0 z-0" role="img" aria-label="Peta titik outlet dan titik check-in"></div>
                        <div x-cloak x-show="mapError" x-text="mapError" class="absolute inset-0 z-[1000] flex items-center justify-center bg-slate-50 text-sm text-red-700 dark:bg-slate-900 dark:text-red-400"></div>
                    </div>
                    @if ($map['outlet'] === null && $map['checkIn'] === null)
                        <p class="px-4 py-2 text-xs text-slate-500 sm:px-5 dark:text-slate-400">Belum ada titik outlet maupun titik check-in.</p>
                    @endif
                </section>
            </div>

            {{-- Hasil kunjungan --}}
            <section aria-labelledby="visit-title" class="{{ $card }}">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                    <h2 id="visit-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Hasil Kunjungan</h2>
                    @if ($visit)
                        <a href="{{ route('master.visits.show', $visit) }}" class="{{ $link }} inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Detail kunjungan lengkap</a>
                    @endif
                </div>
                @if ($visit)
                    <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Status kunjungan</dt><dd class="{{ $dd }} font-bold {{ $visit->status->textClass() }}">{{ $visit->status_label }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Hasil</dt><dd class="{{ $dd }} font-bold {{ $visit->result?->textClass() }}">{{ $visit->result_label }}</dd></div>
                        @if ($visit->status !== VisitStatus::Dibatalkan)
                            <div class="{{ $row }}"><dt class="{{ $dt }}">Durasi</dt><dd class="{{ $dd }}">{{ $visit->duration_label }}</dd></div>
                        @endif
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Catatan kunjungan</dt><dd class="{{ $dd }}">{{ $visit->notes ?: '-' }}</dd></div>
                        <div class="{{ $row }}"><dt class="{{ $dt }}">Akurasi GPS</dt><dd class="{{ $dd }}">{{ $visit->check_in_accuracy !== null ? '±'.(int) round($visit->check_in_accuracy).' m' : '-' }}</dd></div>
                    </dl>
                @else
                    <p class="px-4 py-6 text-sm text-slate-500 sm:px-5 dark:text-slate-400">
                        {{ $task->progress === \App\Models\DailyTask::PROGRESS_MISSED ? 'Outlet tidak dikunjungi pada tanggal task.' : 'Belum ada kunjungan untuk task ini.' }}
                    </p>
                @endif
            </section>

            {{-- Foto kunjungan --}}
            @if ($photos->isNotEmpty())
                <section aria-labelledby="photos-title" class="{{ $card }} p-4 sm:p-5">
                    <h2 id="photos-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Foto Kunjungan</h2>
                    <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($photos as $p)
                            <li>
                                <button type="button" x-on:click="open({{ Js::from($p) }}, $el)" aria-label="Perbesar {{ $p['label'] }}"
                                        class="block w-full overflow-hidden rounded-lg border border-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:border-slate-800 dark:focus-visible:ring-blue-500">
                                    <img src="{{ $p['url'] }}" alt="{{ $p['label'] }}" loading="lazy" class="aspect-square w-full bg-slate-100 object-cover dark:bg-slate-800">
                                </button>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $p['label'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </x-page-overlap>

        {{-- Dialog foto besar --}}
        <div x-cloak x-show="viewer" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div x-show="viewer" x-on:click="close()" aria-hidden="true" class="absolute inset-0 bg-slate-900/80"></div>
            <div x-ref="viewer" x-show="viewer" role="dialog" aria-modal="true" aria-labelledby="viewer-title" tabindex="-1"
                 class="relative w-full max-w-3xl rounded-xl bg-white p-3 shadow-sm dark:bg-slate-900">
                <div class="mb-2 flex items-center justify-between gap-3">
                    <h2 id="viewer-title" class="text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="photo.label"></h2>
                    <button type="button" x-on:click="close()" data-dialog-autofocus
                            class="inline-flex min-h-[44px] items-center rounded px-2 text-sm font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:focus-visible:ring-blue-500">Tutup</button>
                </div>
                <img x-bind:src="photo.url" x-bind:alt="photo.label" class="max-h-[75vh] w-full rounded-lg object-contain">
            </div>
        </div>
    </div>
</x-master-layout>
