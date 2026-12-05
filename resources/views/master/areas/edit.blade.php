@php
    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    $dd = 'mt-1 min-w-0 break-words text-sm font-medium text-slate-900 dark:text-slate-100';
    $muted = 'font-normal text-slate-500 dark:text-slate-400';
    $formatDateTime = fn ($date) => $date?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm');
    $asms = $area->currentAsms;
@endphp

<x-master-layout title="Ubah Area" :breadcrumbs="[
    ['label' => 'Area', 'url' => route('master.areas.index')],
    ['label' => 'Ubah'],
]" :flash="false">
    <x-page-header title="Ubah Area" :subtitle="$area->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('master.areas.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    {{-- Kartu form naik menimpa header band, lalu kartu Ringkasan. --}}
    <x-page-overlap class="space-y-6">
        @include('master.users._flash')
        @include('master.areas._form', ['mode' => 'edit'])

        <section aria-labelledby="area-summary-heading" class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                <h2 id="area-summary-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Ringkasan</h2>
            </div>
            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2 sm:px-6">
                <div class="min-w-0">
                    <dt class="{{ $dt }}">ASM aktif hari ini</dt>
                    <dd class="{{ $dd }}">
                        @if ($asms->isNotEmpty())
                            @foreach ($asms as $asm)
                                <span class="block">{{ $asm->name }} <span class="{{ $muted }}">{{ '@'.$asm->username }}{{ $asm->is_active && $asm->isApproved() ? '' : ' · nonaktif' }}</span></span>
                            @endforeach
                        @else
                            <span class="text-amber-700 dark:text-amber-400">Belum ada</span>
                        @endif
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Jumlah pengguna</dt>
                    <dd class="{{ $dd }} tabular-nums">{{ number_format($area->users_count, 0, ',', '.') }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Dibuat</dt>
                    <dd class="{{ $dd }}">{{ $formatDateTime($area->created_at) ?? '-' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Terakhir diubah</dt>
                    <dd class="{{ $dd }}">{{ $formatDateTime($area->updated_at) ?? '-' }}</dd>
                </div>
            </dl>
        </section>
    </x-page-overlap>
</x-master-layout>
