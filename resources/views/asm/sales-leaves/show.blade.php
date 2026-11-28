{{--
    Detail cuti/sakit/izin Sales untuk ASM atasannya: data pengajuan, keputusan (setujui / tolak
    dengan catatan), riwayat keputusan. Variabel dari Asm\SalesLeaveController@show.
--}}
@php
    $l = $leave;
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $dt = 'text-sm text-slate-500 dark:text-slate-400';
    $dd = 'mt-0.5 font-semibold text-slate-900 dark:text-slate-100';
    $time = fn ($d) => $d?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm');
    $date = fn ($d) => $d->locale('id')->isoFormat('dddd, D MMMM YYYY');
    $btn = 'inline-flex h-11 items-center justify-center rounded-lg px-5 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60';
@endphp

<x-asm-layout title="Cuti / Sakit / Izin Sales" :breadcrumbs="[
    ['label' => 'Approval', 'url' => route('asm.approval.index')],
    ['label' => 'Cuti Sales'],
]" :flash="false">
    <x-page-header label="PERSETUJUAN" :title="$l->typeLabel().' · '.($l->user?->name ?? '-')"
                   :subtitle="'Diajukan '.$time($l->created_at)">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('asm.approval.index')">Kembali ke Approval</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <section class="{{ $card }} p-5 sm:p-6">
            <p class="{{ $dt }}">Status</p>
            <p class="mt-0.5 text-2xl font-bold {{ $l->statusClass() }}" data-testid="sales-leave-status">{{ $l->statusLabel() }}</p>
            @if (! $pending && $l->decided_at)
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Oleh {{ $l->approver?->name ?? '-' }} · {{ $time($l->decided_at) }}</p>
            @endif
            @if ($l->rejection_note)
                <p class="mt-2 text-sm text-red-700 dark:text-red-400">Catatan: {{ $l->rejection_note }}</p>
            @endif
        </section>

        <section class="{{ $card }}">
            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 p-5 sm:grid-cols-2 sm:p-6">
                <div><dt class="{{ $dt }}">Sales</dt><dd class="{{ $dd }}">{{ $l->user?->name }}
                    <span class="font-normal text-slate-500 dark:text-slate-400">{{ '@'.$l->user?->username }}{{ $l->user?->area ? ' · '.$l->user->area->name : '' }}</span></dd></div>
                <div><dt class="{{ $dt }}">Jenis</dt><dd class="{{ $dd }} {{ $l->typeClass() }}">{{ $l->typeLabel() }} · {{ $days }} hari</dd></div>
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
            </dl>
        </section>

        @if ($pending)
            <section class="{{ $card }}" x-data="{ rejecting: @js($errors->has('note')), submitting: false }">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Keputusan</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Disetujui = tercatat cuti/sakit/izin di absensi Sales pada tanggal tersebut.</p>
                </div>
                <div x-show="! rejecting" class="flex flex-col-reverse gap-3 px-5 py-4 sm:flex-row sm:justify-end sm:px-6">
                    <button type="button" x-on:click="rejecting = true"
                            class="{{ $btn }} border border-red-300 bg-white text-red-700 hover:bg-red-50 focus-visible:ring-red-600 dark:border-red-800 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950">Tolak</button>
                    <form method="POST" action="{{ route('asm.sales-leaves.approve', $l) }}" x-on:submit="submitting = true">
                        @csrf
                        <button type="submit" x-bind:disabled="submitting"
                                class="{{ $btn }} w-full bg-emerald-700 text-white hover:bg-emerald-800 focus-visible:ring-emerald-600 sm:w-auto dark:bg-emerald-600 dark:hover:bg-emerald-500">Setujui</button>
                    </form>
                </div>
                <form x-cloak x-show="rejecting" method="POST" action="{{ route('asm.sales-leaves.reject', $l) }}" x-on:submit="submitting = true" class="space-y-3 px-5 py-4 sm:px-6">
                    @csrf
                    <x-input-label for="note" value="Catatan penolakan" />
                    <textarea id="note" name="note" rows="3" maxlength="500" required
                              class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('note') }}</textarea>
                    <x-input-error :messages="$errors->get('note')" />
                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" x-on:click="rejecting = false" class="{{ $btn }} border border-slate-300 text-slate-900 dark:border-slate-700 dark:text-slate-100">Batal</button>
                        <button type="submit" x-bind:disabled="submitting" class="{{ $btn }} bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600">Tolak pengajuan</button>
                    </div>
                </form>
            </section>
        @endif

        @if ($logs->isNotEmpty())
            <section class="{{ $card }}">
                <h2 class="border-b border-slate-200 px-5 py-4 text-base font-semibold text-slate-900 sm:px-6 dark:border-slate-800 dark:text-slate-100">Riwayat</h2>
                <ol class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($logs as $log)
                        <li class="px-5 py-3 text-sm sm:px-6">
                            <span @class(['font-semibold', 'text-emerald-700 dark:text-emerald-400' => $log->action === 'approved', 'text-red-700 dark:text-red-400' => $log->action === 'rejected'])>{{ $log->actionLabel() }}</span>
                            oleh {{ $log->actor?->name ?? '-' }} · {{ $time($log->created_at) }}
                            @if ($log->note)<p class="text-slate-500 dark:text-slate-400">{{ $log->note }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </x-page-overlap>
</x-asm-layout>
