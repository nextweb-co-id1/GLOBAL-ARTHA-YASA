@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';

    // <dl> berbentuk grid: 1 kolom di mobile, 2 kolom mulai sm.
    $dl = 'grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2';
    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    // Nilai: $dd (warna normal) atau $ddBase + warna sendiri (role/status), supaya class warna tidak bentrok.
    $ddBase = 'mt-1 min-w-0 break-words text-sm';
    $dd = $ddBase.' font-medium text-slate-900 dark:text-slate-100';
    $muted = 'font-normal text-slate-500 dark:text-slate-400';

    // Teks berwarna (tanpa badge), sama dengan halaman daftar.
    $roleText = [
        'asm' => 'text-blue-700 dark:text-blue-400',
        'logistik' => 'text-amber-700 dark:text-amber-400',
    ];
    $activeText = fn (bool $active) => $active ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400';
    $approvalText = [
        'approved' => 'text-emerald-700 dark:text-emerald-400',
        'pending' => 'text-amber-700 dark:text-amber-400',
        'rejected' => 'text-red-700 dark:text-red-400',
    ];

    $formatDate = fn ($date) => $date?->locale('id')->isoFormat('D MMM YYYY');
    $formatDateTime = fn ($date) => $date?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm');

    // Aksi di kartu "Tindakan": tombol teks, target sentuh 44px di layar kecil.
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-semibold hover:underline focus:outline-none focus-visible:ring-2 lg:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';

    $payload = [
        'name' => $user->name,
        'username' => $user->username,
        'statusUrl' => route('master.users.status', $user),
        'resetUrl' => route('master.users.reset-password', $user),
        'deleteUrl' => route('master.users.destroy', $user),
        'active' => (bool) $user->is_active,
        'activeSales' => $user->role === 'asm' ? (int) $user->active_sales_count : 0,
        'salesCount' => $user->role === 'asm' ? $user->sales->count() : 0,
    ];

    // Nilai lengkap hanya dirender untuk master; selain itu tetap tersamar.
    $secrets = [
        'nik' => [
            'masked' => $user->nik_masked,
            'full' => $canReveal ? $user->nik : null,
        ],
        'bni' => [
            'masked' => $user->bni_account_masked,
            'full' => $canReveal ? $user->bni_account_number : null,
        ],
    ];

    $areaName = $user->area?->name;
    $areaInactive = $user->area && ! $user->area->is_active;
    $longEmail = mb_strlen((string) $user->email) > 28;
@endphp

<x-master-layout title="Detail Pengguna" :breadcrumbs="[
    ['label' => 'Pengguna', 'url' => route('master.users.index')],
    ['label' => 'Detail'],
]" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'status',
            target: @js($payload),
            trigger: null,
            submitting: false,
            ask(mode, el) {
                this.mode = mode;
                this.trigger = el;
                this.submitting = false;
                this.dialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.dialog);
            },
            close() {
                if (! this.dialog || this.submitting) return;
                this.dialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger);
            },
            trap(e) {
                if (! this.$refs.dialog) return;
                const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex=\'-1\'])')]
                    .filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }"
         x-on:keydown.escape.window="close()">

        <x-page-header title="Detail Pengguna" subtitle="Profil, data kepegawaian, rekening, dan status akun.">
            <x-slot:actions>
                <x-page-header-button :href="route('master.users.edit', $user)">Ubah</x-page-header-button>
                <x-page-header-button variant="outline" :href="route('master.users.index')">Kembali ke daftar</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        {{-- Alert + kartu ringkasan (naik menimpa header band) + kartu detail. --}}
        <x-page-overlap class="space-y-6">
            @include('master.users._flash')

            {{-- 1. Kartu ringkasan --}}
            <section aria-label="Ringkasan pengguna" class="{{ $card }} flex flex-col xl:flex-row">
                <div class="flex min-w-0 items-center gap-4 p-5 xl:w-[38%] xl:shrink-0">
                    <span class="inline-flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-blue-100 text-lg font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400" aria-hidden="true">{{ $user->initials() }}</span>
                    <div class="min-w-0">
                        <p class="break-words text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $user->name }}</p>
                        <p class="mt-0.5 break-words text-sm text-slate-500 dark:text-slate-400">
                            {{ '@'.$user->username }}@if ($user->nickname) · {{ $user->nickname }}@endif
                        </p>
                        <p class="mt-1 text-sm font-bold">
                            <span class="{{ $roleText[$user->role] ?? $roleText['asm'] }}">{{ $user->roleName() }}</span>
                            <span class="font-normal text-slate-400 dark:text-slate-500" aria-hidden="true">·</span>
                            <span class="{{ $activeText((bool) $user->is_active) }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span>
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
                        <dd class="{{ $dd }}">{{ $areaName ?? '-' }}</dd>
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

            {{-- 2. Kartu detail: 1 kolom, 2 kolom mulai lg; tinggi kartu sebaris disamakan. --}}
            <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-2">
                {{-- Data pribadi --}}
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
                            <dd class="{{ $dd }}">
                                @include('master.users._secret-value', ['secret' => $secrets['nik'], 'label' => 'NIK'])
                            </dd>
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

                {{-- Data kepegawaian --}}
                <section aria-labelledby="card-pegawai-heading" class="{{ $card }}">
                    <div class="{{ $cardHeader }}">
                        <h2 id="card-pegawai-heading" class="{{ $cardTitle }}">Data kepegawaian</h2>
                    </div>
                    <dl class="{{ $dl }}">
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Role</dt>
                            <dd class="{{ $ddBase }} font-bold {{ $roleText[$user->role] ?? $roleText['asm'] }}">{{ $user->roleName() }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Jabatan</dt>
                            <dd class="{{ $dd }}">{{ $user->position ?: '-' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Area tugas</dt>
                            <dd class="{{ $dd }}">
                                {{ $areaName ?? '-' }}
                                @if ($areaInactive)
                                    <span class="{{ $muted }}">(area nonaktif)</span>
                                @endif
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Tanggal gabung</dt>
                            <dd class="{{ $dd }}">{{ $formatDate($user->joined_at) ?? '-' }}</dd>
                        </div>
                        @if ($user->isAsm())
                            <div class="min-w-0 sm:col-span-2">
                                <dt class="{{ $dt }}">Area aktif (rotasi)</dt>
                                <dd class="{{ $dd }}">{{ $user->activeAreas->isNotEmpty() ? $user->activeAreas->pluck('name')->join(', ') : '-' }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>

                {{-- Rekening --}}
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
                            <dd class="{{ $dd }}">
                                @include('master.users._secret-value', ['secret' => $secrets['bni'], 'label' => 'nomor rekening'])
                            </dd>
                        </div>
                    </dl>
                </section>

                {{-- Status akun --}}
                <section aria-labelledby="card-status-heading" class="{{ $card }}">
                    <div class="{{ $cardHeader }}">
                        <h2 id="card-status-heading" class="{{ $cardTitle }}">Status akun</h2>
                    </div>
                    <dl class="{{ $dl }}">
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Status aktif</dt>
                            <dd class="{{ $ddBase }} font-bold {{ $activeText((bool) $user->is_active) }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Status approval</dt>
                            <dd class="{{ $ddBase }} font-bold {{ $approvalText[$user->approval_status] ?? $approvalText['pending'] }}">{{ $user->isPendingApproval() ? 'Menunggu' : $user->approvalLabel() }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Dibuat oleh</dt>
                            <dd class="{{ $dd }}">
                                @if ($user->creator)
                                    {{ $user->creator->name }}
                                    <span class="{{ $muted }}">{{ '@'.$user->creator->username }}{{ $user->creator->trashed() ? ' · dihapus' : '' }}</span>
                                @else
                                    -
                                @endif
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="{{ $dt }}">Tanggal dibuat</dt>
                            <dd class="{{ $dd }}">{{ $formatDateTime($user->created_at) ?? '-' }}</dd>
                        </div>
                        @if ($user->approver || $user->approved_at)
                            <div class="min-w-0 sm:col-span-2">
                                <dt class="{{ $dt }}">Disetujui oleh</dt>
                                <dd class="{{ $dd }}">
                                    {{ $user->approver?->name ?? '-' }}
                                    @if ($user->approved_at)
                                        <span class="{{ $muted }}">· {{ $formatDateTime($user->approved_at) }}</span>
                                    @endif
                                </dd>
                            </div>
                        @endif
                        @if ($user->isRejected() && filled($user->rejection_note))
                            <div class="min-w-0 sm:col-span-2">
                                <dt class="{{ $dt }}">Catatan penolakan</dt>
                                <dd class="{{ $dd }} whitespace-pre-line">{{ $user->rejection_note }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>

                {{-- Sales bawahan (khusus ASM), lebar penuh --}}
                @if ($user->isAsm())
                    <section aria-labelledby="card-sales-heading" class="{{ $card }} lg:col-span-2">
                        <div class="{{ $cardHeader }} flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                            <h2 id="card-sales-heading" class="{{ $cardTitle }}">Sales bawahan</h2>
                            @if ($user->sales->isNotEmpty())
                                <p class="text-sm text-slate-500 dark:text-slate-400">{{ $user->sales->count() }} sales, {{ $user->active_sales_count }} aktif</p>
                            @endif
                        </div>

                        @if ($user->sales->isEmpty())
                            <p class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">Belum ada sales di bawah ASM ini.</p>
                        @else
                            {{-- Desktop & tablet: tabel ringkas (read-only, akun Sales dikelola terpisah) --}}
                            <div class="hidden overflow-x-auto md:block">
                                <table class="w-full text-left text-sm">
                                    <thead>
                                        <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                            <th scope="col" class="py-3 pl-5 pr-3">Nama</th>
                                            <th scope="col" class="px-3 py-3">Username</th>
                                            <th scope="col" class="px-3 py-3">Area</th>
                                            <th scope="col" class="py-3 pl-3 pr-5">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                        @foreach ($user->sales as $sales)
                                            <tr>
                                                <td class="py-2.5 pl-5 pr-3 font-medium text-slate-900 dark:text-slate-100">{{ $sales->name }}</td>
                                                <td class="whitespace-nowrap px-3 py-2.5 text-slate-600 dark:text-slate-400">{{ $sales->username }}</td>
                                                <td class="whitespace-nowrap px-3 py-2.5 text-slate-600 dark:text-slate-400">{{ $sales->area?->name ?? '-' }}</td>
                                                <td class="whitespace-nowrap py-2.5 pl-3 pr-5 font-bold {{ $activeText((bool) $sales->is_active) }}">{{ $sales->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            {{-- Mobile: daftar --}}
                            <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
                                @foreach ($user->sales as $sales)
                                    <li class="flex items-start justify-between gap-3 px-5 py-3">
                                        <div class="min-w-0">
                                            <p class="break-words text-sm font-medium text-slate-900 dark:text-slate-100">{{ $sales->name }}</p>
                                            <p class="break-all text-xs text-slate-500 dark:text-slate-400">{{ '@'.$sales->username }}</p>
                                        </div>
                                        <span class="shrink-0 text-sm font-bold {{ $activeText((bool) $sales->is_active) }}">{{ $sales->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif

                {{-- Tindakan (aksi berbahaya), lebar penuh, paling bawah --}}
                <section aria-labelledby="card-actions-heading" class="{{ $card }} lg:col-span-2">
                    <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
                        <div class="min-w-0">
                            <h2 id="card-actions-heading" class="{{ $cardTitle }}">Tindakan</h2>
                            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Perubahan di sini memengaruhi akses login akun ini.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-6">
                            <button type="button" x-on:click="ask('status', $el)" class="{{ $actionLink }}">
                                {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                            <button type="button" x-on:click="ask('reset', $el)" class="{{ $actionLink }}">Reset password</button>
                            <button type="button" x-on:click="ask('delete', $el)" class="{{ $actionDanger }}">Hapus</button>
                        </div>
                    </div>
                </section>
            </div>
        </x-page-overlap>

        @include('master.users._confirm-dialog')
    </div>
</x-master-layout>
