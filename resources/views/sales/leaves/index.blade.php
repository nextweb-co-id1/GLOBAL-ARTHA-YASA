{{-- Cuti / sakit / izin milik Sales yang login. --}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $range = fn ($l) => $l->start_date->equalTo($l->end_date)
        ? $l->start_date->locale('id')->isoFormat('D MMM YYYY')
        : $l->start_date->locale('id')->isoFormat('D MMM').' – '.$l->end_date->locale('id')->isoFormat('D MMM YYYY');
    $days = fn ($l) => \App\Services\LeaveRequestService::days($l);
    $kpis = [
        ['label' => 'Menunggu', 'value' => $stats['pending'], 'class' => 'text-amber-700 dark:text-amber-400', 'status' => 'pending'],
        ['label' => 'Disetujui', 'value' => $stats['approved'], 'class' => 'text-emerald-700 dark:text-emerald-400', 'status' => 'approved'],
        ['label' => 'Ditolak', 'value' => $stats['rejected'], 'class' => 'text-red-700 dark:text-red-400', 'status' => 'rejected'],
    ];
@endphp

<x-sales-layout title="Cuti / Sakit / Izin" :flash="false">
    <x-page-header label="KEHADIRAN" title="Cuti / Sakit / Izin" subtitle="Ajukan dan pantau pengajuan Anda. Keputusan oleh ASM.">
        <x-slot:actions>
            <x-page-header-button :href="route('sales.leaves.create')">Ajukan</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        @unless ($hasAsm)
            <p role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                Akun Anda belum terhubung ke ASM. Pengajuan tetap tersimpan, hubungi ASM / Master agar bisa diputuskan.
            </p>
        @endunless

        <div class="grid grid-cols-3 gap-3 sm:gap-4">
            @foreach ($kpis as $kpi)
                <a href="{{ route('sales.leaves.index', $status === $kpi['status'] ? [] : ['status' => $kpi['status']]) }}"
                   @class([$card, 'block p-4 hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:p-5 dark:hover:border-slate-600',
                           'border-blue-700 ring-1 ring-blue-700 dark:border-blue-500 dark:ring-blue-500' => $status === $kpi['status']])>
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $kpi['label'] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $kpi['class'] }}">{{ $kpi['value'] }}</p>
                </a>
            @endforeach
        </div>

        <section aria-label="Daftar pengajuan" class="{{ $card }}">
            @if ($leaves->isEmpty())
                <div class="px-4 py-12 text-center">
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ $status ? 'Tidak ada pengajuan dengan status ini.' : 'Belum ada pengajuan.' }}</p>
                    @unless ($status)
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ajukan cuti, sakit, atau izin lewat tombol Ajukan.</p>
                    @endunless
                </div>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-800" data-testid="leave-list">
                    @foreach ($leaves as $l)
                        <li>
                            <a href="{{ route('sales.leaves.show', $l) }}" class="flex items-start justify-between gap-3 px-5 py-4 hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 sm:px-6 dark:hover:bg-slate-800/50">
                                <div class="min-w-0">
                                    <p class="font-semibold {{ $l->typeClass() }}">{{ $l->typeLabel() }} <span class="font-normal text-slate-500 dark:text-slate-400">· {{ $days($l) }} hari</span></p>
                                    <p class="text-sm text-slate-900 dark:text-slate-100">{{ $range($l) }}</p>
                                    <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ $l->reason }}</p>
                                </div>
                                <span class="shrink-0 text-sm font-bold {{ $l->statusClass() }}">{{ $l->statusLabel() }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($leaves->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">{{ $leaves->onEachSide(1)->links('pagination.master') }}</div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-sales-layout>
