{{-- Rekap Absensi Sales ASM - Detail rincian satu Sales --}}
@php
    use App\Models\Attendance;
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $tz = 'Asia/Jakarta';
    $formatDate = fn ($date) => \Carbon\CarbonImmutable::parse($date, $tz)->locale('id')->isoFormat('dddd, D MMM');
@endphp

<x-asm-layout :title="'Rincian Absensi '.$sales->name" :breadcrumbs="[
    ['label' => 'Absensi', 'url' => route('asm.absensi.index')],
    ['label' => 'Rekap Bulanan', 'url' => route('asm.absensi.rekap.index', request()->query())],
    ['label' => 'Rincian'],
]">
    <x-page-header label="KEHADIRAN" :title="'Rincian Absensi'" :subtitle="$sales->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('asm.absensi.rekap.index', request()->query())">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        {{-- Ringkasan Sales ini --}}
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Hari Kerja</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $recap['work_days'] }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Hadir</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $recap['present'] }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Terlambat</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $recap['late_days'] }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ \App\Models\Attendance::lateLabel($recap['late_minutes']) }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Tidak Hadir</p>
                <p class="mt-1 text-2xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $recap['absent'] }}</p>
            </div>
            <div class="{{ $card }} p-4">
                <p class="text-xs text-slate-500 dark:text-slate-400">Kehadiran</p>
                <p class="mt-1 text-2xl font-bold tabular-nums @if($recap['percent'] >= 95) text-emerald-700 dark:text-emerald-400 @elseif($recap['percent'] >= 80) text-amber-700 dark:text-amber-400 @else text-red-700 dark:text-red-400 @endif">
                    {{ $recap['percent'] !== null ? $recap['percent'].'%' : '-' }}
                </p>
            </div>
        </section>

        {{-- Tabel rincian per hari --}}
        <section class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Rincian Per Hari</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                        <tr>
                            <th class="px-5 py-3">Tanggal</th>
                            <th class="px-5 py-3">Masuk</th>
                            <th class="px-5 py-3">Keterangan</th>
                            <th class="px-5 py-3">Pulang</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($recap['days'] as $dateStr => $day)
                            @php
                                $att = $day['attendance'];
                                $leave = $day['leave'];
                                $isWorkDay = $day['is_work_day'];
                                
                                if ($leave) {
                                    $status = $leave->typeLabel();
                                    $statusClass = $leave->typeClass();
                                } elseif ($att && $att->check_in_at) {
                                    if ($att->check_in_status === 'tepat_waktu') {
                                        $status = 'Tepat Waktu';
                                        $statusClass = 'text-emerald-700 dark:text-emerald-400';
                                    } else {
                                        $status = 'Terlambat '.\App\Models\Attendance::lateLabel($att->late_minutes);
                                        $statusClass = 'text-red-700 dark:text-red-400';
                                    }
                                } elseif ($isWorkDay) {
                                    $status = 'Tidak Hadir';
                                    $statusClass = 'text-red-700 dark:text-red-400';
                                } else {
                                    $status = 'Libur';
                                    $statusClass = 'text-slate-500 dark:text-slate-400';
                                }
                            @endphp
                            <tr class="{{ !$isWorkDay ? 'bg-slate-50 dark:bg-slate-800/30' : 'hover:bg-slate-50 dark:hover:bg-slate-800/50' }}">
                                <td class="px-5 py-3 font-medium {{ !$isWorkDay ? 'text-slate-500 dark:text-slate-400' : 'text-slate-900 dark:text-slate-100' }}">
                                    {{ $formatDate($dateStr) }}
                                </td>
                                <td class="px-5 py-3 tabular-nums {{ !$isWorkDay ? 'text-slate-400 dark:text-slate-500' : 'text-slate-700 dark:text-slate-300' }}">
                                    {{ $att ? Attendance::time($att->check_in_at) : '-' }}
                                </td>
                                <td class="px-5 py-3 font-medium {{ $statusClass }}">{{ $status }}</td>
                                <td class="px-5 py-3 tabular-nums {{ !$isWorkDay ? 'text-slate-400 dark:text-slate-500' : 'text-slate-700 dark:text-slate-300' }}">
                                    {{ $att ? Attendance::time($att->check_out_at) : '-' }}
                                </td>
                                <td class="px-5 py-3">
                                    @if($att)
                                        @if ($att->verified_at)
                                            <span class="mr-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400">Terverifikasi</span>
                                        @endif
                                        <a href="{{ route('asm.absensi.show', $att) }}" class="inline-flex items-center text-blue-700 hover:text-blue-800 dark:text-blue-400">
                                            <x-icon name="chevron-right" class="h-5 w-5" />
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </x-page-overlap>
</x-asm-layout>
