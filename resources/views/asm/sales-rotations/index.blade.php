{{--
    Rotasi Area Sales (ASM): mengikuti halaman Rotasi Area ASM master (struktur, tampilan, dialog),
    dengan filter otomatis (x-filter-bar). Status = teks berwarna, bukan badge.
--}}
@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $rotations Dikirim controller (->paginate()->withQueryString()). */
    use App\Http\Controllers\Asm\SalesRotationController;
    use App\Models\SalesAreaRotation;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $v) => number_format($v, 0, ',', '.');

    // Teks status berwarna (tanpa badge).
    $statusText = [
        SalesAreaRotation::STATUS_RUNNING => 'text-emerald-700 dark:text-emerald-400',
        SalesAreaRotation::STATUS_SCHEDULED => 'text-blue-700 dark:text-blue-400',
        SalesAreaRotation::STATUS_FINISHED => 'text-slate-500 dark:text-slate-400',
    ];

    $avatar = 'inline-flex shrink-0 items-center justify-center rounded-full bg-blue-100 font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400';

    $btnPrimary = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg bg-blue-800 px-4 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';

    $activeCount = collect($filters)->filter(fn ($value) => $value !== '')->count();
    $hasFilters = $activeCount > 0;
    $today = SalesAreaRotation::today();

    // Rotasi yang sudah diakhiri hari ini (tombol Akhiri): secara tanggal masih "berjalan"
    // sampai akhir hari, tetapi ditampilkan sebagai berakhir dan tidak bisa diakhiri lagi.
    $endedToday = fn (SalesAreaRotation $r) => $r->ended_by !== null && $r->end_date?->toDateString() === $today;
    $statusOf = fn (SalesAreaRotation $r) => $endedToday($r)
        ? ['label' => 'Berakhir hari ini', 'class' => $statusText[SalesAreaRotation::STATUS_FINISHED]]
        : ['label' => $r->status_label, 'class' => $statusText[$r->status]];

    // Data dialog Akhiri / Hapus.
    $payload = fn (SalesAreaRotation $r) => [
        'sales' => $r->sales?->name,
        'area' => $r->area?->name,
        'start' => $r->start_date->toDateString(),
        'endUrl' => route('asm.sales-rotations.end', $r),
        'deleteUrl' => route('asm.sales-rotations.destroy', $r),
    ];
@endphp

<x-asm-layout title="Rotasi Area Sales" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'end',
            target: { sales: '', area: '', start: '', endUrl: '', deleteUrl: '' },
            trigger: null,
            submitting: false,
            ask(mode, data, el) {
                this.mode = mode;
                this.target = data;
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

        <x-page-header label="PENUGASAN" title="Rotasi Area Sales" subtitle="Atur area kerja setiap sales di wilayah Anda.">
            <x-slot:actions>
                @if ($hasAreas)
                    <x-page-header-button :href="route('asm.sales-rotations.create')">Tambah Rotasi</x-page-header-button>
                @else
                    {{-- Belum memegang area: tombol tidak aktif + info. --}}
                    <x-page-header-button disabled aria-disabled="true" aria-describedby="no-area-info" class="cursor-not-allowed opacity-60">Tambah Rotasi</x-page-header-button>
                @endif
            </x-slot:actions>
        </x-page-header>

        {{-- Alert & kartu statistik, menimpa header band --}}
        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            @unless ($hasAreas)
                <p id="no-area-info" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    {{ SalesRotationController::NO_AREA_MESSAGE }}
                </p>
            @endunless

            {{-- Error validasi dialog Akhiri (mis. format tanggal) --}}
            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Sales bertugas</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">
                        {{ $num($stats['assigned']) }} <span class="text-lg font-semibold text-slate-500 dark:text-slate-400">dari {{ $num($stats['sales']) }} sales</span>
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Punya area hari ini</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Sales tanpa area</p>
                    <p @class([
                        'mt-1 text-3xl font-bold tabular-nums',
                        'text-red-700 dark:text-red-400' => $stats['unassigned'] > 0,
                        'text-slate-700 dark:text-slate-300' => $stats['unassigned'] === 0,
                    ])>{{ $num($stats['unassigned']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Perlu ditugaskan</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Rotasi terjadwal</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['scheduled']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Mulai dalam waktu dekat</p>
                </div>
            </div>
        </x-page-overlap>

        {{-- Sales tanpa rotasi berjalan hari ini --}}
        @if ($unassignedSales->isNotEmpty())
            <div role="status" class="mt-6 flex flex-col gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 sm:flex-row sm:items-center sm:justify-between sm:gap-4 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                <p class="min-w-0 break-words">{{ $unassignedSales->count() }} sales belum punya area: {{ $unassignedSales->pluck('name')->join(', ') }}.</p>
                @if ($hasAreas)
                    <a href="{{ route('asm.sales-rotations.create', ['sales_id' => $unassignedSales->first()->id]) }}"
                       class="inline-flex min-h-[44px] shrink-0 items-center rounded font-semibold text-amber-900 underline hover:text-amber-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-700 sm:min-h-0 dark:text-amber-200 dark:hover:text-amber-100">Tugaskan sekarang</a>
                @endif
            </div>
        @endif

        {{-- Kartu utama --}}
        <section aria-label="Daftar rotasi" class="{{ $card }} mt-6 p-4 sm:p-6">
            {{-- Filter otomatis (query string, bisa di-bookmark); info jumlah ada di pagination di bawah. --}}
            <x-filter-bar :action="route('asm.sales-rotations.index')" label="Filter rotasi"
                          :active="$hasFilters" clear-label="Atur ulang" mobile-toggle :active-count="$activeCount"
                          grid="md:grid-cols-2 lg:grid-cols-4">
                <x-filter-search name="q" :value="$filters['q']" placeholder="Nama atau username sales" />
                <div class="min-w-0">
                    <x-input-label for="filter-sales" value="Sales" />
                    <x-searchable-select
                        id="filter-sales"
                        name="sales"
                        :selected="$filters['sales']"
                        :options="$salesOptions->pluck('name', 'id')->prepend('Semua sales', '')->all()"
                        placeholder="Semua sales"
                        empty-text="Tidak ada sales"
                        class="mt-1.5"
                    />
                </div>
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
                        <option value="">Berjalan &amp; Akan datang</option>
                        <option value="semua" @selected($filters['status'] === 'semua')>Semua</option>
                        <option value="berjalan" @selected($filters['status'] === 'berjalan')>Berjalan</option>
                        <option value="terjadwal" @selected($filters['status'] === 'terjadwal')>Akan datang</option>
                        <option value="selesai" @selected($filters['status'] === 'selesai')>Selesai</option>
                    </x-select-input>
                </div>
            </x-filter-bar>

            @if ($rotations->isEmpty())
                <div class="px-4 py-12 text-center">
                    @if ($totalRotations === 0)
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada rotasi area sales.</p>
                        @if ($hasAreas)
                            <a href="{{ route('asm.sales-rotations.create') }}" class="{{ $btnPrimary }} mt-4">Tambah Rotasi</a>
                        @endif
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada rotasi yang cocok dengan filter.</p>
                        @if ($hasFilters)
                            <a href="{{ route('asm.sales-rotations.index') }}" class="{{ $actionLink }} mt-2">Atur ulang</a>
                        @else
                            <a href="{{ route('asm.sales-rotations.index', ['status' => 'semua']) }}" class="{{ $btnOutline }} mt-4">Lihat semua rotasi</a>
                        @endif
                    @endif
                </div>
            @else
                {{-- Desktop & tablet (md ke atas): tabel --}}
                <div class="-mx-4 mt-2 hidden overflow-x-auto sm:-mx-6 md:block">
                    <table class="w-full min-w-[880px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="w-12 py-3 pl-6 pr-3">No</th>
                                <th scope="col" class="px-3 py-3">Sales</th>
                                <th scope="col" class="px-3 py-3">Area</th>
                                <th scope="col" class="px-3 py-3">Periode</th>
                                <th scope="col" class="px-3 py-3">Durasi</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="w-full px-3 py-3">Catatan</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($rotations as $r)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3 tabular-nums text-slate-500 dark:text-slate-400">{{ $rotations->firstItem() + $loop->index }}</td>
                                    <td class="min-w-[10rem] px-3 py-3">
                                        <div class="flex items-center gap-3">
                                            <span class="{{ $avatar }} h-8 w-8 text-xs" aria-hidden="true">{{ $r->sales?->initials() }}</span>
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $r->sales?->name }}</p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ '@'.$r->sales?->username }}{{ $r->sales?->trashed() ? ' · dihapus' : '' }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-900 dark:text-slate-100">{{ $r->area?->name }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $r->period_label }}</td>
                                    <td class="min-w-[6.5rem] px-3 py-3 text-slate-600 dark:text-slate-400">{{ $r->duration_label }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $statusOf($r)['class'] }}">{{ $statusOf($r)['label'] }}</td>
                                    {{-- Catatan mengisi sisa lebar (max-w-0 + truncate), tidak pernah mendorong kolom Aksi. --}}
                                    <td class="w-full min-w-[5rem] max-w-0 px-3 py-3 text-slate-600 dark:text-slate-400">
                                        <p class="truncate" @if ($r->notes) title="{{ $r->notes }}" @endif>{{ $r->notes ?: '-' }}</p>
                                    </td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        @include('asm.sales-rotations._actions', ['r' => $r])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile (di bawah md): kartu --}}
                <ul class="mt-4 space-y-3 md:hidden">
                    @foreach ($rotations as $r)
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-start gap-3">
                                <span class="{{ $avatar }} h-10 w-10 text-sm" aria-hidden="true">{{ $r->sales?->initials() }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="min-w-0 break-words font-bold text-slate-900 dark:text-slate-100">{{ $r->sales?->name }}</p>
                                        <span class="shrink-0 text-sm font-bold {{ $statusOf($r)['class'] }}">{{ $statusOf($r)['label'] }}</span>
                                    </div>
                                    <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{{ '@'.$r->sales?->username }} · {{ $r->area?->name }}</p>
                                </div>
                            </div>

                            <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="shrink-0 text-slate-500 dark:text-slate-400">Periode</dt>
                                    <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">{{ $r->period_label }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="shrink-0 text-slate-500 dark:text-slate-400">Durasi</dt>
                                    <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">{{ $r->duration_label }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="shrink-0 text-slate-500 dark:text-slate-400">Catatan</dt>
                                    <dd class="min-w-0 break-words text-right text-slate-900 dark:text-slate-100">{{ $r->notes ?: '-' }}</dd>
                                </div>
                            </dl>

                            <div class="mt-2 flex justify-end">
                                @include('asm.sales-rotations._actions', ['r' => $r])
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Paginasi global (sama dengan /asm/sales-accounts): info di kiri, kontrol di kanan. --}}
                {{ $rotations->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'rotasi']) }}
            @endif
        </section>

        @include('asm.sales-rotations._dialog')
    </div>
</x-asm-layout>
