{{-- Rekap Absensi Sales ASM - Halaman utama rekap bulanan --}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-asm-layout title="Rekap Absensi Sales" :breadcrumbs="[
    ['label' => 'Absensi', 'url' => route('asm.absensi.index')],
    ['label' => 'Rekap Bulanan'],
]">
    <x-page-header label="KEHADIRAN" title="Rekap Absensi Sales" subtitle="Rekap kehadiran Sales dalam satu periode.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('asm.absensi.index')">Kembali</x-page-header-button>
            @if($sales->isNotEmpty())
                <x-page-header-button variant="primary" :href="route('asm.absensi.rekap.export', request()->query())">Unduh Excel</x-page-header-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        @unless ($hasAreas)
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                Anda belum ditugaskan ke area mana pun. Hubungi Master.
            </p>
        @endunless

        @if ($hasAreas)
            {{-- Kartu statistik --}}
            <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Rata-rata Kehadiran</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums @if($stats['avg_percent'] >= 95) text-emerald-700 dark:text-emerald-400 @elseif($stats['avg_percent'] >= 80) text-amber-700 dark:text-amber-400 @else text-red-700 dark:text-red-400 @endif">
                        {{ $stats['avg_percent'] }}%
                    </p>
                </div>
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Total Terlambat</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $stats['total_late_days'] }} hari</p>
                </div>
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Total Tidak Hadir</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $stats['total_absent'] }} hari</p>
                </div>
                <div class="{{ $card }} p-4">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Paling Sering Terlambat</p>
                    @if($stats['most_late'])
                        <p class="mt-1 text-sm font-bold text-slate-900 dark:text-slate-100">{{ $stats['most_late']['name'] }}</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $stats['most_late']['count'] }} hari</p>
                    @else
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">-</p>
                    @endif
                </div>
            </section>

            {{-- Filter --}}
            <section class="{{ $card }} p-5">
                <form method="get" action="{{ route('asm.absensi.rekap.index') }}" class="space-y-4" x-data="{ autoSubmit(el) { el.form.submit(); } }">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label for="bulan" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Bulan</label>
                            <input type="month" name="bulan" id="bulan" value="{{ request('bulan', substr($filters['from'], 0, 7)) }}" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        </div>
                        <div>
                            <label for="sales" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sales</label>
                            <select name="sales" id="sales" x-on:change="autoSubmit($el)" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                                <option value="">Semua Sales</option>
                                @foreach ($salesOptions as $s)
                                    <option value="{{ $s->id }}" @selected($filters['sales'] === $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </form>
            </section>

            {{-- Tabel desktop --}}
            <section class="{{ $card }} hidden md:block">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                            <tr>
                                <th class="px-5 py-3">Sales</th>
                                <th class="px-5 py-3 text-right">Hari Kerja</th>
                                <th class="px-5 py-3 text-right">Hadir</th>
                                <th class="px-5 py-3 text-right">Terlambat</th>
                                <th class="px-5 py-3 text-right">Tidak Hadir</th>
                                <th class="px-5 py-3 text-right">Kehadiran</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($sales as $row)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="px-5 py-3 font-medium text-slate-900 dark:text-slate-100">{{ $row['user']->name }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $row['work_days'] }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $row['present'] }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">
                                        {{ $row['late_days'] }} hari
                                        @if($row['late_minutes'] > 0)
                                            <span class="text-xs text-slate-500 dark:text-slate-400">({{ \App\Models\Attendance::lateLabel($row['late_minutes']) }})</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ $row['absent'] }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums font-semibold @if($row['percent'] >= 95) text-emerald-700 dark:text-emerald-400 @elseif($row['percent'] >= 80) text-amber-700 dark:text-amber-400 @else text-red-700 dark:text-red-400 @endif">
                                        {{ $row['percent'] !== null ? $row['percent'].'%' : '-' }}
                                    </td>
                                    <td class="px-5 py-3">
                                        <a href="{{ route('asm.absensi.rekap.show', ['sales' => $row['user']->id] + request()->query()) }}" class="inline-flex items-center text-blue-700 hover:text-blue-800 dark:text-blue-400">
                                            <x-icon name="chevron-right" class="h-5 w-5" />
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-5 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                        Tidak ada data rekap absensi.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Kartu mobile --}}
            <section class="space-y-3 md:hidden">
                @forelse ($sales as $row)
                    <div class="{{ $card }} p-4">
                        <a href="{{ route('asm.absensi.rekap.show', ['sales' => $row['user']->id] + request()->query()) }}" class="block space-y-1">
                            <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $row['user']->name }}</p>
                            <p class="text-sm text-slate-700 dark:text-slate-300">Kehadiran: 
                                <span class="font-semibold @if($row['percent'] >= 95) text-emerald-700 dark:text-emerald-400 @elseif($row['percent'] >= 80) text-amber-700 dark:text-amber-400 @else text-red-700 dark:text-red-400 @endif">
                                    {{ $row['percent'] !== null ? $row['percent'].'%' : '-' }}
                                </span>
                            </p>
                            <p class="text-sm text-slate-500 dark:text-slate-400">
                                Hadir: {{ $row['present'] }} | Terlambat: {{ $row['late_days'] }} | Tidak hadir: {{ $row['absent'] }}
                            </p>
                        </a>
                    </div>
                @empty
                    <div class="{{ $card }} p-8 text-center">
                        <p class="text-sm text-slate-500 dark:text-slate-400">Tidak ada data rekap absensi.</p>
                    </div>
                @endforelse
            </section>
        @endif
    </x-page-overlap>
</x-asm-layout>
