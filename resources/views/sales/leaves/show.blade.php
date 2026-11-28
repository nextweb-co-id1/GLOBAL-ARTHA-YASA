{{-- Detail pengajuan cuti / sakit / izin (Sales). Batal hanya selama menunggu. --}}
@php
    $l = $leave;
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $dt = 'text-sm text-slate-500 dark:text-slate-400';
    $dd = 'mt-0.5 font-semibold text-slate-900 dark:text-slate-100';
    $date = fn ($d) => $d->locale('id')->isoFormat('dddd, D MMMM YYYY');
    $isPending = $l->status->value === 'pending';
@endphp

<x-sales-layout :title="'Pengajuan '.$l->typeLabel()" :breadcrumbs="[
    ['label' => 'Cuti / Sakit / Izin', 'url' => route('sales.leaves.index')],
    ['label' => 'Detail'],
]" :flash="false">
    <x-page-header label="KEHADIRAN" :title="'Pengajuan '.$l->typeLabel()" :subtitle="$days.' hari'">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.leaves.index')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <section class="{{ $card }} p-5 sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="{{ $dt }}">Status</p>
                    <p class="mt-0.5 text-2xl font-bold {{ $l->statusClass() }}">{{ $l->statusLabel() }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        {{ $l->decided_at ? 'Oleh '.($l->approver?->name ?? 'ASM').' · '.$l->decided_at->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH:mm') : 'Menunggu keputusan ASM.' }}
                    </p>
                </div>
                @if ($isPending)
                    @include('partials.confirm-delete', [
                        'action' => route('sales.leaves.destroy', $l),
                        'button' => 'Batalkan pengajuan',
                        'title' => 'Batalkan pengajuan',
                        'message' => 'Pengajuan '.mb_strtolower($l->typeLabel()).' ini akan dihapus dan tidak dikirim ke ASM.',
                        'confirm' => 'Ya, batalkan',
                    ])
                @endif
            </div>
            @if ($l->status->value === 'rejected' && $l->rejection_note)
                <div role="note" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    <p class="font-semibold">Catatan penolakan</p>
                    <p class="mt-1 whitespace-pre-line">{{ $l->rejection_note }}</p>
                </div>
            @endif
        </section>

        <section class="{{ $card }}">
            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 p-5 sm:grid-cols-2 sm:p-6">
                <div><dt class="{{ $dt }}">Jenis</dt><dd class="{{ $dd }} {{ $l->typeClass() }}">{{ $l->typeLabel() }}</dd></div>
                <div><dt class="{{ $dt }}">Lama</dt><dd class="{{ $dd }}">{{ $days }} hari</dd></div>
                <div><dt class="{{ $dt }}">Mulai</dt><dd class="{{ $dd }}">{{ $date($l->start_date) }}</dd></div>
                <div><dt class="{{ $dt }}">Selesai</dt><dd class="{{ $dd }}">{{ $date($l->end_date) }}</dd></div>
                <div class="sm:col-span-2"><dt class="{{ $dt }}">Alasan</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $l->reason }}</dd></div>
                <div class="sm:col-span-2"><dt class="{{ $dt }}">Lampiran</dt><dd class="{{ $dd }}">
                    @if ($attachmentUrl)
                        <a href="{{ $attachmentUrl }}" target="_blank" rel="noopener" class="text-blue-700 hover:underline dark:text-blue-400">Lihat lampiran</a>
                    @else
                        <span class="font-normal text-slate-500 dark:text-slate-400">Tidak ada</span>
                    @endif
                </dd></div>
                <div><dt class="{{ $dt }}">Diajukan</dt><dd class="{{ $dd }}">{{ $l->created_at->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH:mm') }}</dd></div>
            </dl>
        </section>
    </x-page-overlap>
</x-sales-layout>
