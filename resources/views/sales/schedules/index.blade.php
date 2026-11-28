{{-- Jadwal Area (Sales, read-only): jadwal kunjungan semua sales di area kerja, per sales. --}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $navLink = 'inline-flex min-h-[40px] items-center rounded-md px-3 text-sm font-medium text-blue-700 hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-slate-800';
@endphp

<x-sales-layout title="Jadwal Area" :flash="false">
    <x-page-header label="KUNJUNGAN" title="Jadwal Area"
                   :subtitle="$areaName ? 'Jadwal kunjungan semua sales di area '.$areaName.' · '.$dateLabel : 'Anda belum punya area kerja.'" />

    <x-page-overlap class="space-y-6">
        <div class="{{ $card }} flex flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-6">
            <a href="{{ route('sales.schedules.index', ['tanggal' => $prevDate]) }}" class="{{ $navLink }}">‹ Kemarin</a>
            <form method="GET" action="{{ route('sales.schedules.index') }}" class="flex items-center gap-2">
                <input type="date" name="tanggal" value="{{ $date }}" aria-label="Tanggal" onchange="this.form.submit()"
                       class="h-10 rounded-md border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                @unless ($isToday)
                    <a href="{{ route('sales.schedules.index') }}" class="{{ $navLink }}">Hari ini</a>
                @endunless
            </form>
            <a href="{{ route('sales.schedules.index', ['tanggal' => $nextDate]) }}" class="{{ $navLink }}">Besok ›</a>
        </div>

        @if ($groups->isEmpty())
            <section class="{{ $card }} px-4 py-12 text-center">
                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada jadwal kunjungan di area ini pada tanggal tersebut.</p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Jadwal dibuat oleh ASM.</p>
            </section>
        @else
            @foreach ($groups as $g)
                <section class="{{ $card }}" data-testid="schedule-group">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">
                            {{ $g['sales']?->name ?? 'Sales terhapus' }}
                            @if ($g['isMe'])<span class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-xs font-bold text-blue-800 dark:bg-blue-500/10 dark:text-blue-300">Saya</span>@endif
                        </h2>
                        <p class="text-sm text-slate-600 dark:text-slate-400"><span class="font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $g['done'] }}/{{ $g['active'] }}</span> selesai</p>
                    </div>
                    <ol class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($g['tasks'] as $t)
                            <li class="flex items-start justify-between gap-3 px-5 py-3 sm:px-6">
                                <div class="flex min-w-0 gap-3">
                                    <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $t->sequence ?? '–' }}</span>
                                    <div class="min-w-0">
                                        <p class="break-words font-medium text-slate-900 dark:text-slate-100">{{ $t->outlet?->name ?? 'Outlet terhapus' }}</p>
                                        <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ $t->outlet?->code }} · {{ $t->outlet?->address }}</p>
                                    </div>
                                </div>
                                <span class="shrink-0 text-sm font-bold {{ $t->effective_status?->textClass() }}">{{ $t->effective_status_label }}</span>
                            </li>
                        @endforeach
                    </ol>
                    @if ($g['isMe'])
                        <div class="border-t border-slate-200 px-5 py-3 text-right sm:px-6 dark:border-slate-800">
                            <a href="{{ route('sales.tasks.index', ['tanggal' => $date]) }}" class="text-sm font-semibold text-blue-700 hover:underline dark:text-blue-400">Kerjakan task saya</a>
                        </div>
                    @endif
                </section>
            @endforeach
        @endif
    </x-page-overlap>
</x-sales-layout>
