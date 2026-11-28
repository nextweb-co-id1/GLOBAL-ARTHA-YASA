{{--
    Jadwal & Task (Sales): task kunjungan milik sendiri untuk satu tanggal, urut sequence.
    Task dibuat ASM (Mapping Task); Sales mengerjakan lewat Check-in. Baris task memakai pola
    Mapping/Jadwal ASM: urutan, outlet, instruksi ASM, status efektif, ringkasan kunjungan (visits._task-visit).
    Variabel: $rows (task, status, action, note), $date, $isToday, $dateLabel, $prevDate, $nextDate,
    $active (Visit|null), $done, $total, $hasArea.
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $navLink = 'inline-flex min-h-[40px] items-center rounded-md px-3 text-sm font-medium text-blue-700 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $btnPrimary = 'inline-flex h-11 shrink-0 items-center justify-center rounded-lg bg-blue-800 px-4 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
@endphp

<x-sales-layout title="Jadwal & Task" :flash="false">
    <x-page-header label="KUNJUNGAN" :title="'Jadwal & Task'" :subtitle="$dateLabel">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.visits.index')">Kunjungan Hari Ini</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        @unless ($hasArea)
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                {{ \App\Http\Controllers\Sales\VisitController::NO_AREA_MESSAGE }}
            </p>
        @endunless

        <div class="{{ $card }} flex flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-6">
            <a href="{{ route('sales.tasks.index', ['tanggal' => $prevDate]) }}" class="{{ $navLink }}">‹ Sebelumnya</a>
            <form method="GET" action="{{ route('sales.tasks.index') }}" class="flex items-center gap-2">
                <input type="date" name="tanggal" value="{{ $date }}" aria-label="Tanggal" onchange="this.form.submit()"
                       class="h-10 rounded-md border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                <noscript><button type="submit" class="{{ $navLink }}">Tampilkan</button></noscript>
                @unless ($isToday)
                    <a href="{{ route('sales.tasks.index') }}" class="{{ $navLink }}">Hari ini</a>
                @endunless
            </form>
            <a href="{{ route('sales.tasks.index', ['tanggal' => $nextDate]) }}" class="{{ $navLink }}">Berikutnya ›</a>
        </div>

        @if ($isToday && $active)
            <p role="status" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-medium text-blue-800 shadow-sm dark:border-blue-900 dark:bg-blue-950 dark:text-blue-300">
                <span>Kunjungan berjalan di <span class="font-semibold">{{ $active->outlet?->name }}</span>.</span>
                <a href="{{ route('sales.visits.report', $active) }}" class="rounded font-semibold underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700">Lanjutkan</a>
            </p>
        @endif

        <section aria-labelledby="tasks-title" class="{{ $card }}">
            <div class="flex items-baseline justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 id="tasks-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Task {{ $isToday ? 'hari ini' : 'tanggal ini' }}</h2>
                <span class="text-sm tabular-nums text-slate-500 dark:text-slate-400" data-testid="task-progress">{{ $done }}/{{ $total }} selesai</span>
            </div>

            @if ($rows->isEmpty())
                <div class="px-5 py-12 text-center">
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada task pada tanggal ini.</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Task kunjungan dibuat oleh ASM. Kunjungan di luar jadwal bisa dimulai dari halaman Kunjungan.</p>
                </div>
            @else
                <ol class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($rows as $row)
                        @php
                            $task = $row['task'];
                            $status = $row['status'];
                            $outlet = $task->outlet;
                            $visit = $task->visit;
                        @endphp
                        <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:justify-between" data-testid="task-row">
                            <div class="flex min-w-0 gap-3">
                                <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $task->sequence ?? '–' }}</span>
                                <div class="min-w-0">
                                    <p class="break-words font-semibold text-slate-900 dark:text-slate-100">
                                        {{ $outlet?->name ?? 'Outlet terhapus' }}
                                        @if ($outlet?->trashed())<span class="font-normal text-slate-500 dark:text-slate-400">(dihapus)</span>@endif
                                    </p>
                                    <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ $outlet?->code }}{{ filled($outlet?->address) ? ' · '.$outlet->address : '' }}</p>
                                    <p class="mt-0.5 flex flex-wrap gap-x-3 text-sm">
                                        <span class="font-bold {{ $status?->textClass() }}">{{ $task->effective_status_label }}</span>
                                        @if ($outlet?->order_status)
                                            <span class="font-medium {{ $outlet->order_status->textClass() }}">{{ $outlet->order_status_label }}</span>
                                        @endif
                                    </p>
                                    @if (filled($task->notes))
                                        <p class="mt-1 break-words text-sm text-slate-700 dark:text-slate-300"><span class="font-semibold">Instruksi ASM:</span> {{ $task->notes }}</p>
                                    @endif
                                    @if ($task->cancelled_reason)
                                        <p class="mt-1 break-words text-xs text-slate-500 dark:text-slate-400">Alasan batal: {{ $task->cancelled_reason }}</p>
                                    @endif
                                    @include('visits._task-visit', ['visit' => $visit, 'url' => $visit ? route('sales.visits.show', $visit) : null])
                                    @if ($row['note'])
                                        <p class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-400">{{ $row['note'] }}</p>
                                    @endif
                                </div>
                            </div>
                            @if ($row['action'])
                                <a href="{{ $row['action']['url'] }}" class="{{ $btnPrimary }} w-full sm:w-auto"
                                   aria-label="{{ $row['action']['label'] }} {{ $outlet?->name }}">{{ $row['action']['label'] }}</a>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </x-page-overlap>
</x-sales-layout>
