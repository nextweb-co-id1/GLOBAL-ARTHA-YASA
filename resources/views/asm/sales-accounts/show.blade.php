{{--
    Detail akun Sales (ASM, read-only). Pola sama dengan detail Pengguna master, ditambah kartu
    "Status pengajuan". NIK & rekening selalu tersamar untuk ASM. Tombol Revisi hanya bila ditolak.
--}}
@php
    use App\Models\User;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';
    $dl = 'grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2';
    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    $ddBase = 'mt-1 min-w-0 break-words text-sm';
    $dd = $ddBase.' font-medium text-slate-900 dark:text-slate-100';
    $muted = 'font-normal text-slate-500 dark:text-slate-400';

    $statusLabels = \App\Http\Controllers\Asm\SalesAccountController::STATUSES;
    $statusText = [
        User::APPROVAL_APPROVED => 'text-emerald-700 dark:text-emerald-400',
        User::APPROVAL_PENDING => 'text-amber-700 dark:text-amber-400',
        User::APPROVAL_REJECTED => 'text-red-700 dark:text-red-400',
    ];
    $status = $user->approval_status;

    $formatDate = fn ($date) => $date?->locale('id')->isoFormat('D MMM YYYY');
    $formatDateTime = fn ($date) => $date?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm');
    $longEmail = mb_strlen((string) $user->email) > 28;
@endphp

<x-asm-layout title="Detail Sales" :breadcrumbs="[
    ['label' => 'Akun Sales', 'url' => route('asm.sales-accounts.index')],
    ['label' => 'Detail'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Detail Sales" subtitle="Data akun sales dan status pengajuannya.">
        <x-slot:actions>
            @if ($user->isRejected())
                <x-page-header-button :href="route('asm.sales-accounts.edit', $user)">Revisi</x-page-header-button>
            @endif
            <x-page-header-button variant="outline" :href="route('asm.sales-accounts.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- 1. Kartu ringkasan --}}
        <section aria-label="Ringkasan sales" class="{{ $card }} flex flex-col xl:flex-row">
            <div class="flex min-w-0 items-center gap-4 p-5 xl:w-[38%] xl:shrink-0">
                <span class="inline-flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-blue-100 text-lg font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400" aria-hidden="true">{{ $user->initials() }}</span>
                <div class="min-w-0">
                    <p class="break-words text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $user->name }}</p>
                    <p class="mt-0.5 break-words text-sm text-slate-500 dark:text-slate-400">
                        {{ '@'.$user->username }}@if ($user->nickname) · {{ $user->nickname }}@endif
                    </p>
                    <p class="mt-1 text-sm font-bold">
                        <span class="text-slate-700 dark:text-slate-300">{{ $user->roleName() }}</span>
                        <span class="font-normal text-slate-400 dark:text-slate-500" aria-hidden="true">·</span>
                        <span class="{{ $statusText[$status] ?? '' }}" data-testid="sales-status">{{ $statusLabels[$status] ?? $status }}</span>
                    </p>
                </div>
            </div>

            <dl class="grid flex-1 grid-cols-2 content-center gap-x-6 gap-y-4 border-t border-slate-200 p-5 sm:grid-cols-4 xl:border-l xl:border-t-0 dark:border-slate-800">
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Jabatan</dt>
                    <dd class="{{ $dd }}">{{ $user->position ?: '-' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Area tugas</dt>
                    <dd class="{{ $dd }}">{{ $user->area?->name ?? '-' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Tanggal gabung</dt>
                    <dd class="{{ $dd }}">{{ $formatDate($user->joined_at) ?? '-' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">No. HP</dt>
                    <dd class="{{ $dd }} whitespace-nowrap">{{ $user->phone ?: '-' }}</dd>
                </div>
            </dl>
        </section>

        {{-- 2. Status pengajuan --}}
        <section aria-labelledby="card-status-heading" class="{{ $card }}">
            <div class="{{ $cardHeader }}">
                <h2 id="card-status-heading" class="{{ $cardTitle }}">Status pengajuan</h2>
            </div>
            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Status</dt>
                    <dd class="{{ $ddBase }} font-bold {{ $statusText[$status] ?? '' }}">{{ $statusLabels[$status] ?? $status }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Diajukan</dt>
                    <dd class="{{ $dd }}">{{ $formatDateTime($user->created_at) ?? '-' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Diputuskan oleh</dt>
                    <dd class="{{ $dd }}">
                        @if ($user->isPendingApproval())
                            <span class="{{ $muted }}">Menunggu persetujuan Master</span>
                        @else
                            {{ $user->approver?->name ?? '-' }}
                            @if ($user->approved_at)
                                <span class="block {{ $muted }}">{{ $formatDateTime($user->approved_at) }}</span>
                            @endif
                        @endif
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="{{ $dt }}">Catatan penolakan</dt>
                    <dd class="{{ $dd }} whitespace-pre-line font-normal {{ $user->isRejected() ? 'text-red-700 dark:text-red-400' : '' }}" data-testid="sales-rejection-note">{{ $user->isRejected() ? ($user->rejection_note ?: '-') : '-' }}</dd>
                </div>
            </dl>
            @if ($user->isPendingApproval())
                <p class="border-t border-slate-200 px-5 py-3 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400">Akun belum bisa dipakai login sampai disetujui Master.</p>
            @elseif ($user->isRejected())
                <p class="border-t border-slate-200 px-5 py-3 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400">
                    Perbaiki data sesuai catatan lalu ajukan ulang lewat tombol
                    <a href="{{ route('asm.sales-accounts.edit', $user) }}" class="rounded font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400">Revisi</a>.
                </p>
            @endif
        </section>

        {{-- 3. Kartu detail: 1 kolom, 2 kolom mulai lg; tinggi kartu sebaris disamakan. --}}
        <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-2">
            <section aria-labelledby="card-pribadi-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="card-pribadi-heading" class="{{ $cardTitle }}">Data pribadi</h2>
                </div>
                <dl class="{{ $dl }}">
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Nama lengkap</dt>
                        <dd class="{{ $dd }}">{{ $user->name }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Nama panggilan</dt>
                        <dd class="{{ $dd }}">{{ $user->nickname ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">NIK (KTP)</dt>
                        <dd class="{{ $dd }} tabular-nums">{{ $user->nik_masked ?? '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">No. HP</dt>
                        <dd class="{{ $dd }}">{{ $user->phone ?: '-' }}</dd>
                    </div>
                    <div @class(['min-w-0', 'sm:col-span-2' => $longEmail])>
                        <dt class="{{ $dt }}">Email</dt>
                        <dd class="{{ $dd }} break-all">{{ $user->email ?: '-' }}</dd>
                    </div>
                </dl>
            </section>

            <section aria-labelledby="card-pegawai-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="card-pegawai-heading" class="{{ $cardTitle }}">Data kepegawaian</h2>
                </div>
                <dl class="{{ $dl }}">
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Role</dt>
                        <dd class="{{ $dd }}">{{ $user->roleName() }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Jabatan</dt>
                        <dd class="{{ $dd }}">{{ $user->position ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Area tugas</dt>
                        <dd class="{{ $dd }}">
                            {{ $user->area?->name ?? '-' }}
                            @if ($user->area && ! $user->area->is_active)
                                <span class="{{ $muted }}">(area nonaktif)</span>
                            @endif
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Tanggal gabung</dt>
                        <dd class="{{ $dd }}">{{ $formatDate($user->joined_at) ?? '-' }}</dd>
                    </div>
                </dl>
            </section>

            <section aria-labelledby="card-rekening-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="card-rekening-heading" class="{{ $cardTitle }}">Rekening</h2>
                </div>
                <dl class="{{ $dl }}">
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Bank / e-wallet</dt>
                        <dd class="{{ $dd }}">{{ $user->payment_provider_label ?? '-' }}</dd>
                    </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Nama pemilik</dt>
                            <dd class="{{ $dd }}">{{ $user->account_holder_name ?? '-' }}</dd>
                        </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Nomor rekening / akun</dt>
                        <dd class="{{ $dd }} tabular-nums">{{ $user->bni_account_masked ?? '-' }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </x-page-overlap>
</x-asm-layout>
