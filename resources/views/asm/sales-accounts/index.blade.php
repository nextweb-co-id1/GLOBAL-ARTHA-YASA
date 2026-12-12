{{--
    Akun Sales (ASM): ajukan & pantau akun sales milik ASM yang login. Gaya mengikuti halaman
    Pengguna master; filter otomatis (x-filter-bar). Status = teks berwarna, bukan badge.
--}}
@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $sales Dikirim controller (->paginate()->withQueryString()). */
    use App\Http\Controllers\Asm\SalesAccountController;
    use App\Models\User;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $statusText = [
        User::APPROVAL_APPROVED => 'text-emerald-700 dark:text-emerald-400',
        User::APPROVAL_PENDING => 'text-amber-700 dark:text-amber-400',
        User::APPROVAL_REJECTED => 'text-red-700 dark:text-red-400',
    ];
    $statusLabel = fn (User $u) => $statuses[$u->approval_status] ?? $u->approval_status;
    $date = fn ($d) => $d?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY');

    $avatar = 'inline-flex shrink-0 items-center justify-center rounded-full bg-blue-100 font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400';
    $btnPrimary = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg bg-blue-800 px-4 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';

    $hasFilters = collect($filters)->contains(fn ($v) => $v !== '');
    $kpis = [
        ['label' => 'Total sales', 'value' => $stats['total'], 'class' => 'text-blue-700 dark:text-blue-400', 'note' => 'Semua pengajuan Anda', 'approval' => ''],
        ['label' => 'Aktif', 'value' => $stats['approved'], 'class' => 'text-emerald-700 dark:text-emerald-400', 'note' => 'Disetujui Master', 'approval' => User::APPROVAL_APPROVED],
        ['label' => 'Menunggu persetujuan', 'value' => $stats['pending'], 'class' => 'text-amber-700 dark:text-amber-400', 'note' => 'Belum bisa login', 'approval' => User::APPROVAL_PENDING],
        ['label' => 'Ditolak', 'value' => $stats['rejected'], 'class' => 'text-red-700 dark:text-red-400', 'note' => 'Perlu direvisi', 'approval' => User::APPROVAL_REJECTED],
    ];
    $kpiLink = 'block min-w-0 p-4 transition-colors hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:p-5 dark:hover:border-slate-600 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-950';
@endphp

<x-asm-layout title="Akun Sales" :flash="false">
    <x-page-header label="PENUGASAN" title="Akun Sales" subtitle="Ajukan dan pantau akun sales di area Anda.">
        <x-slot:actions>
            @if ($hasAreas)
                <x-page-header-button :href="route('asm.sales-accounts.create')">Tambah Sales</x-page-header-button>
            @else
                {{-- Belum memegang area: tombol tidak aktif + info. --}}
                <x-page-header-button disabled aria-disabled="true" aria-describedby="no-area-info" class="cursor-not-allowed opacity-60">Tambah Sales</x-page-header-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        @unless ($hasAreas)
            <p id="no-area-info" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                {{ SalesAccountController::NO_AREA_MESSAGE }}
            </p>
        @endunless

        {{-- Kartu statistik (klik = filter approval) --}}
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <a href="{{ route('asm.sales-accounts.index', array_filter(['approval' => $kpi['approval']])) }}"
                   @class([$card, $kpiLink, 'border-blue-700 ring-1 ring-blue-700 dark:border-blue-500 dark:ring-blue-500' => $filters['approval'] === $kpi['approval'] && $kpi['approval'] !== ''])>
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $kpi['label'] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $kpi['class'] }}">{{ $num($kpi['value']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $kpi['note'] }}</p>
                </a>
            @endforeach
        </div>

        {{-- Kartu utama --}}
        <section aria-label="Daftar akun sales" class="{{ $card }} p-4 sm:p-6">
            <x-filter-bar :action="route('asm.sales-accounts.index')" label="Filter akun sales"
                          :active="$hasFilters" grid="md:grid-cols-2 lg:grid-cols-4">
                <x-filter-search name="q" :value="$filters['q']" placeholder="Nama, username, atau no HP" />
                <div class="min-w-0">
                    <x-input-label for="filter-area" value="Area" />
                    <x-searchable-select
                        id="filter-area"
                        name="area"
                        :selected="$filters['area']"
                        :options="$areaOptions->pluck('name', 'id')->prepend('Semua area', '')->all()"
                        placeholder="Semua area"
                        empty-text="Tidak ada area"
                        class="mt-1.5"
                    />
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-status" value="Status" />
                    <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        <option value="aktif" @selected($filters['status'] === 'aktif')>Aktif</option>
                        <option value="nonaktif" @selected($filters['status'] === 'nonaktif')>Nonaktif</option>
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-approval" value="Approval" />
                    <x-select-input id="filter-approval" name="approval" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($filters['approval'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                </div>
            </x-filter-bar>

            @if ($sales->isEmpty())
                <div class="px-4 py-12 text-center">
                    @if ($stats['total'] === 0)
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada akun sales.</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ajukan akun sales lewat tombol Tambah Sales.</p>
                        @if ($hasAreas)
                            <a href="{{ route('asm.sales-accounts.create') }}" class="{{ $btnPrimary }} mt-4">Tambah Sales</a>
                        @endif
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada akun yang cocok dengan filter.</p>
                        <a href="{{ route('asm.sales-accounts.index') }}" class="mt-2 inline-flex min-h-[44px] items-center rounded text-sm font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:min-h-0 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">Atur ulang</a>
                    @endif
                </div>
            @else
                {{-- Desktop & tablet (md ke atas): tabel. Scroll horizontal hanya di dalam kotak ini. --}}
                <div class="-mx-4 mt-2 hidden overflow-x-auto sm:-mx-6 md:block">
                    <table class="w-full min-w-[820px] text-left text-sm" data-testid="sales-table">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="w-12 py-3 pl-6 pr-3">No</th>
                                <th scope="col" class="px-3 py-3">Nama</th>
                                <th scope="col" class="px-3 py-3">Area</th>
                                <th scope="col" class="px-3 py-3">No. HP</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="px-3 py-3">Approval</th>
                                <th scope="col" class="px-3 py-3">Diajukan</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($sales as $u)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3 tabular-nums text-slate-500 dark:text-slate-400">{{ $sales->firstItem() + $loop->index }}</td>
                                    <td class="min-w-[13rem] px-3 py-3">
                                        <div class="flex items-center gap-3">
                                            <span class="{{ $avatar }} h-8 w-8 text-xs" aria-hidden="true">{{ $u->initials() }}</span>
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $u->name }}</p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ '@'.$u->username }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $u->area?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $u->phone ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $u->is_active ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400' }}">{{ $u->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $statusText[$u->approval_status] ?? '' }}">{{ $statusLabel($u) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600 dark:text-slate-400">{{ $date($u->created_at) }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <div class="inline-flex items-center gap-4">
                                            <a href="{{ route('asm.sales-accounts.show', $u) }}" class="{{ $actionLink }}" aria-label="Detail {{ $u->username }}">Detail</a>
                                            @if ($u->isRejected())
                                                <a href="{{ route('asm.sales-accounts.edit', $u) }}" class="{{ $actionDanger }}" aria-label="Revisi {{ $u->username }}">Revisi</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile (di bawah md): kartu --}}
                <ul class="mt-4 space-y-3 md:hidden">
                    @foreach ($sales as $u)
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-start gap-3">
                                <span class="{{ $avatar }} h-10 w-10 text-sm" aria-hidden="true">{{ $u->initials() }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="min-w-0 break-words font-bold text-slate-900 dark:text-slate-100">{{ $u->name }}</p>
                                        <span class="shrink-0 text-sm font-bold {{ $statusText[$u->approval_status] ?? '' }}">{{ $statusLabel($u) }}</span>
                                    </div>
                                    <p class="mt-0.5 break-all text-sm text-slate-500 dark:text-slate-400">{{ '@'.$u->username }}</p>
                                </div>
                            </div>

                            <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Area</dt>
                                    <dd class="min-w-0 break-words text-right text-slate-900 dark:text-slate-100">{{ $u->area?->name ?? '-' }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">No. HP</dt>
                                    <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">{{ $u->phone ?? '-' }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Status</dt>
                                    <dd class="min-w-0 text-right font-bold {{ $u->is_active ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400' }}">{{ $u->is_active ? 'Aktif' : 'Nonaktif' }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Diajukan</dt>
                                    <dd class="min-w-0 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $date($u->created_at) }}</dd>
                                </div>
                            </dl>

                            <div class="mt-2 flex flex-wrap items-center justify-end gap-x-4">
                                <a href="{{ route('asm.sales-accounts.show', $u) }}" class="{{ $actionLink }}" aria-label="Detail {{ $u->username }}">Detail</a>
                                @if ($u->isRejected())
                                    <a href="{{ route('asm.sales-accounts.edit', $u) }}" class="{{ $actionDanger }}" aria-label="Revisi {{ $u->username }}">Revisi</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Paginasi global --}}
                {{ $sales->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'akun']) }}
            @endif
        </section>
    </x-page-overlap>
</x-asm-layout>
