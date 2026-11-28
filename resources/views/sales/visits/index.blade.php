{{--
    Kunjungan Hari Ini (Sales). Mobile-first: kartu kunjungan berjalan (durasi bertambah langsung),
    lalu daftar kunjungan hari ini. Selama ada kunjungan berjalan, "Mulai Kunjungan" tidak aktif.
    Variabel: $active (Visit|null), $visits, $hasAreas, $pendingTasks, $today.
--}}
@php
    use App\Enums\VisitStatus;
    use App\Http\Controllers\Sales\VisitController;
    use App\Models\Visit;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btnPrimary = 'inline-flex h-12 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-base font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $textDanger = 'inline-flex min-h-[44px] items-center justify-center rounded px-2 text-sm font-semibold text-red-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 dark:text-red-400 dark:focus-visible:ring-red-400';
    $canStart = $hasAreas && $active === null;
@endphp

<x-sales-layout title="Kunjungan Hari Ini" :flash="false">
    <div x-data="{
            dialog: false,
            reason: '',
            submitting: false,
            trigger: null,
            ask(el) {
                this.trigger = el; this.reason = ''; this.submitting = false; this.dialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.dialog);
            },
            close() {
                if (! this.dialog || this.submitting) return;
                this.dialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            trap(e) {
                const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled]), textarea')].filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }" x-on:keydown.escape.window="close()">

        <x-page-header label="KUNJUNGAN" title="Kunjungan Hari Ini" :subtitle="$today">
            <x-slot:actions>
                @if ($canStart)
                    <x-page-header-button :href="route('sales.visits.start')">Mulai Kunjungan</x-page-header-button>
                @else
                    <x-page-header-button disabled aria-disabled="true" aria-describedby="start-info" class="cursor-not-allowed opacity-60">Mulai Kunjungan</x-page-header-button>
                @endif
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            @unless ($hasAreas)
                <p id="start-info" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    {{ VisitController::NO_AREA_MESSAGE }}
                </p>
            @endunless

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">{{ $errors->first() }}</div>
            @endif

            @if ($pendingTasks > 0 && ! $active)
                <p role="status" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-medium text-blue-800 shadow-sm dark:border-blue-900 dark:bg-blue-950 dark:text-blue-300">
                    <span>Ada {{ $pendingTasks }} task dijadwalkan hari ini.</span>
                    <a href="{{ route('sales.tasks.index') }}" class="rounded font-semibold underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700">Lihat Jadwal &amp; Task</a>
                </p>
            @endif

            {{-- Kunjungan berjalan --}}
            @if ($active)
                <section aria-labelledby="active-title" class="{{ $card }} border-l-4 border-l-blue-600 p-5 sm:p-6 dark:border-l-blue-500"
                         x-data="{
                            start: {{ $active->check_in_at->getTimestamp() * 1000 }},
                            now: Date.now(),
                            timer: null,
                            init() { this.timer = setInterval(() => { this.now = Date.now(); }, 1000); },
                            destroy() { clearInterval(this.timer); },
                            get label() {
                                const s = Math.max(0, Math.floor((this.now - this.start) / 1000));
                                const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
                                const pad = (n) => String(n).padStart(2, '0');
                                return (h ? h + ':' + pad(m) : m) + ':' + pad(sec);
                            },
                         }">
                    <p @if ($hasAreas) id="start-info" @endif class="text-xs font-semibold uppercase tracking-wider text-blue-700 dark:text-blue-400">Kunjungan berjalan</p>
                    <h2 id="active-title" class="mt-1 break-words text-xl font-bold text-slate-900 dark:text-slate-100">{{ $active->outlet?->name }}</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $active->outlet?->code }}{{ $active->task ? ' · Task urutan '.$active->task->sequence : ' · Tanpa task' }}</p>
                    @if (filled($active->task?->notes))
                        <p class="mt-2 break-words text-sm text-slate-700 dark:text-slate-300"><span class="font-semibold">Instruksi ASM:</span> {{ $active->task->notes }}</p>
                    @endif

                    <dl class="mt-4 grid grid-cols-2 gap-4">
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Check-in</dt>
                            <dd class="text-lg font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ Visit::clock($active->check_in_at) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Durasi</dt>
                            <dd class="text-lg font-semibold tabular-nums text-blue-700 dark:text-blue-400" x-text="label" aria-live="off">{{ $active->duration_label }}</dd>
                        </div>
                    </dl>
                    @if ($active->outside_radius || $active->no_outlet_location)
                        <p class="mt-2 text-xs font-medium text-amber-700 dark:text-amber-400">{{ $active->no_outlet_location ? 'Tanpa titik lokasi' : 'Di luar radius' }}</p>
                    @endif

                    <div class="mt-4">
                        @include('sales.visits._orders', ['visit' => $active])
                    </div>

                    <div class="mt-5 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <a href="{{ route('sales.visits.report', $active) }}" class="{{ $btnPrimary }}">Isi Laporan &amp; Selesai</a>
                        <button type="button" class="{{ $textDanger }}" x-on:click="ask($el)">Batalkan kunjungan</button>
                    </div>
                </section>
            @endif

            {{-- Daftar kunjungan hari ini --}}
            <section aria-labelledby="today-title" class="{{ $card }}">
                <div class="flex items-baseline justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <h2 id="today-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Kunjungan hari ini</h2>
                    <span class="text-sm tabular-nums text-slate-500 dark:text-slate-400">{{ $visits->count() }} kunjungan</span>
                </div>

                @if ($visits->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-600 dark:text-slate-400">Belum ada kunjungan hari ini.</p>
                @else
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($visits as $v)
                            <li>
                                <a href="{{ route('sales.visits.show', $v) }}"
                                   class="flex items-start gap-4 px-5 py-3 hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 dark:hover:bg-slate-800/50 dark:focus-visible:bg-slate-800/50 dark:focus-visible:ring-blue-500">
                                    <span class="w-12 shrink-0 pt-0.5 text-sm font-semibold tabular-nums text-slate-700 dark:text-slate-300">{{ Visit::clock($v->check_in_at) }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block break-words font-semibold text-slate-900 dark:text-slate-100">{{ $v->outlet?->name }}</span>
                                        <span class="mt-0.5 flex flex-wrap gap-x-3 text-sm">
                                            @if ($v->status === VisitStatus::Selesai)
                                                <span class="font-bold {{ $v->result?->textClass() }}">{{ $v->result_label }}</span>
                                            @else
                                                <span class="font-bold {{ $v->status->textClass() }}">{{ $v->status_label }}</span>
                                            @endif
                                            @if ($v->status !== VisitStatus::Dibatalkan)
                                                <span class="tabular-nums text-slate-500 dark:text-slate-400">{{ $v->duration_label }}</span>
                                            @endif
                                        </span>
                                        @if ($v->outside_radius)
                                            <span class="block text-xs font-medium text-amber-700 dark:text-amber-400">Di luar radius</span>
                                        @elseif ($v->no_outlet_location)
                                            <span class="block text-xs font-medium text-amber-700 dark:text-amber-400">Tanpa titik lokasi</span>
                                        @endif
                                    </span>
                                    <span class="shrink-0 pt-0.5 text-slate-400 dark:text-slate-500" aria-hidden="true"><x-icon name="chevron-right" /></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </x-page-overlap>

        @if ($active)
            @include('sales.visits._cancel-dialog', ['visit' => $active])
        @endif
    </div>
</x-sales-layout>
