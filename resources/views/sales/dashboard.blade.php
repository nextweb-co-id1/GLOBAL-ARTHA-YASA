{{--
    Beranda Sales: kartu absen hari ini (aksi utama), ringkasan task kunjungan hari ini,
    dan pengajuan cuti/izin yang menunggu.
--}}
@php
    use App\Enums\AttendanceStatus;
    use App\Models\Attendance;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btn = 'inline-flex h-11 w-full items-center justify-center rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 sm:w-auto';
    $btnPrimary = $btn.' bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500';
    $btnOutline = $btn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800';
    $checkedIn = $attendance?->check_in_at !== null;
    $checkedOut = $attendance?->check_out_at !== null;
    $onLeave = $leave !== null;
@endphp

<x-sales-layout title="Beranda" :flash="false">
    <x-page-header label="BERANDA" :title="'Halo, '.$greetingName" :subtitle="$todayLabel.' · Area '.$areaName" />

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- Absen hari ini --}}
        <section aria-labelledby="today-attendance" class="{{ $card }} p-5 sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="today-attendance" class="text-sm text-slate-500 dark:text-slate-400">Absen hari ini</h2>
                    <p class="mt-0.5 text-2xl font-bold {{ $status->textClass() }}">{{ $status->label() }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        @if ($onLeave)
                            {{ $leave->typeLabel() }} disetujui, tidak perlu absen.
                        @else
                            Pagi: <span class="font-semibold tabular-nums">{{ Attendance::time($attendance?->check_in_at) ?? '—' }}</span>
                            · Sore: <span class="font-semibold tabular-nums">{{ Attendance::time($attendance?->check_out_at) ?? '—' }}</span>
                        @endif
                    </p>
                </div>
                @unless ($onLeave)
                    @if (! $checkedIn)
                        <a href="{{ route('sales.attendance.index') }}" class="{{ $btnPrimary }}">Absen pagi</a>
                    @elseif (! $checkedOut)
                        <a href="{{ route('sales.attendance.index') }}" class="{{ $btnOutline }}">Absen sore</a>
                    @endif
                @endunless
            </div>
        </section>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {{-- Task hari ini --}}
            <section aria-labelledby="today-tasks" class="{{ $card }} p-5">
                <h2 id="today-tasks" class="text-sm text-slate-500 dark:text-slate-400">Task kunjungan hari ini</h2>
                <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">
                    {{ $tasks['done'] }}<span class="text-lg font-semibold text-slate-400 dark:text-slate-500"> / {{ $tasks['total'] }}</span>
                </p>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                    {{ $tasks['total'] === 0 ? 'Belum ada task dari ASM untuk hari ini.' : 'Selesai'.($tasks['running'] ? ' · '.$tasks['running'].' sedang berjalan' : '') }}
                </p>
                @if (Route::has('sales.tasks.index'))
                    <a href="{{ route('sales.tasks.index') }}" class="mt-3 inline-block text-sm font-medium text-blue-700 hover:underline dark:text-blue-400">Buka jadwal</a>
                @endif
            </section>

            {{-- Cuti / izin --}}
            <section aria-labelledby="leave-summary" class="{{ $card }} p-5">
                <h2 id="leave-summary" class="text-sm text-slate-500 dark:text-slate-400">Cuti / sakit / izin menunggu</h2>
                <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $pendingLeaves }}</p>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Diputuskan ASM Anda.</p>
                <div class="mt-3 flex gap-4">
                    <a href="{{ route('sales.leaves.create') }}" class="text-sm font-medium text-blue-700 hover:underline dark:text-blue-400">Ajukan</a>
                    <a href="{{ route('sales.leaves.index') }}" class="text-sm font-medium text-blue-700 hover:underline dark:text-blue-400">Riwayat</a>
                </div>
            </section>
        </div>
    </x-page-overlap>
</x-sales-layout>
