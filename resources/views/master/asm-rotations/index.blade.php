@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $rotations Dikirim controller (->paginate()->withQueryString()). */
    use App\Models\AsmAreaRotation;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    // Kartu statistik yang bisa diklik (menerapkan filter status), pola /master/outlets.
    $cardLink = $card.' block p-5 transition-colors hover:border-blue-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:hover:border-slate-700 dark:hover:bg-slate-800/60 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $cardActive = 'border-blue-700 dark:border-blue-500';

    // Teks status berwarna (tanpa badge): Berjalan hijau, Akan datang biru, Selesai abu-abu.
    $statusText = [
        AsmAreaRotation::STATUS_RUNNING => 'text-emerald-700 dark:text-emerald-400',
        AsmAreaRotation::STATUS_SCHEDULED => 'text-blue-700 dark:text-blue-400',
        AsmAreaRotation::STATUS_FINISHED => 'text-slate-500 dark:text-slate-400',
    ];

    $avatar = 'inline-flex shrink-0 items-center justify-center rounded-full bg-blue-100 font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400';

    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';

    $activeCount = collect($filters)->filter(fn ($value) => $value !== '')->count();
    $hasFilters = $activeCount > 0;
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $today = AsmAreaRotation::today();

    $statUrl = fn (string $status) => route('master.asm-rotations.index', ['status' => $status]);

    // "1 Nov 2026 – 31 Jan 2027" / "... – tanpa batas"
    $period = fn (AsmAreaRotation $r) => AsmAreaRotation::formatDate($r->start_date).' – '
        .($r->end_date ? AsmAreaRotation::formatDate($r->end_date) : 'tanpa batas');
    $days = fn (AsmAreaRotation $r) => $r->duration_days === null ? 'Tanpa batas' : $num($r->duration_days).' hari';

    // Data dialog Akhiri / Hapus.
    $payload = fn (AsmAreaRotation $r) => [
        'asm' => $r->asm?->name,
        'area' => $r->area?->name,
        'status' => $r->status,
        'period' => $period($r),
        'start' => $r->start_date->toDateString(),
        'endUrl' => route('master.asm-rotations.end', $r),
        'deleteUrl' => route('master.asm-rotations.destroy', $r),
    ];
@endphp

<x-master-layout title="Rotasi Area ASM" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'end',
            target: { asm: '', area: '', status: '', period: '', start: '', endUrl: '', deleteUrl: '' },
            endDate: @js($today),
            trigger: null,
            submitting: false,
            ask(mode, data, el) {
                this.mode = mode;
                this.target = data;
                this.endDate = @js($today);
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

        <x-page-header label="PENUGASAN" title="Rotasi Area ASM" subtitle="Atur area kerja tiap Area Sales Manager per periode.">
            <x-slot:actions>
                <x-page-header-button :href="route('master.asm-rotations.create')">Tambah Rotasi</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        {{-- Alert & kartu ringkasan, menimpa header band --}}
        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <a href="{{ $statUrl(AsmAreaRotation::STATUS_RUNNING) }}" @class([$cardLink, $cardActive => $filters['status'] === AsmAreaRotation::STATUS_RUNNING])
                   aria-label="Tampilkan rotasi berjalan hari ini">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Rotasi Berjalan Hari Ini</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $num($stats['running']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Sedang memegang area</p>
                </a>
                <a href="{{ $statUrl(AsmAreaRotation::STATUS_SCHEDULED) }}" @class([$cardLink, $cardActive => $filters['status'] === AsmAreaRotation::STATUS_SCHEDULED])
                   aria-label="Tampilkan rotasi akan datang">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Akan Datang</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['scheduled']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Mulai setelah hari ini</p>
                </a>
                <a href="{{ $statUrl(AsmAreaRotation::STATUS_FINISHED) }}" @class([$cardLink, $cardActive => $filters['status'] === AsmAreaRotation::STATUS_FINISHED])
                   aria-label="Tampilkan rotasi selesai">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Selesai</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-slate-700 dark:text-slate-300">{{ $num($stats['finished']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Riwayat rotasi</p>
                </a>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Area Tanpa ASM Hari Ini</p>
                    <p @class([
                        'mt-1 text-3xl font-bold tabular-nums',
                        'text-red-700 dark:text-red-400' => $stats['uncovered'] > 0,
                        'text-slate-700 dark:text-slate-300' => $stats['uncovered'] === 0,
                    ])>{{ $num($stats['uncovered']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">dari {{ $num($stats['areas']) }} area aktif</p>
                </div>
            </div>
        </x-page-overlap>

        {{-- Area aktif tanpa ASM hari ini --}}
        @if ($uncoveredAreas->isNotEmpty())
            <div role="status" class="mt-6 flex flex-col gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:gap-4 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                <p class="min-w-0 break-words">{{ $num($uncoveredAreas->count()) }} area belum punya ASM hari ini: {{ $uncoveredAreas->pluck('name')->join(', ') }}.</p>
                <a href="{{ route('master.asm-rotations.create', ['area_id' => $uncoveredAreas->first()->id]) }}"
                   class="inline-flex min-h-[44px] shrink-0 items-center rounded font-semibold text-amber-900 underline hover:text-amber-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-700 sm:min-h-0 dark:text-amber-200 dark:hover:text-amber-100">Tugaskan sekarang</a>
            </div>
        @endif

        {{-- Kartu utama --}}
        <section aria-label="Daftar rotasi" class="{{ $card }} mt-6 p-4 sm:p-6">
            {{-- Filter otomatis (query string, bisa di-bookmark) + ringkasan & "Atur ulang" --}}
            <x-filter-bar :action="route('master.asm-rotations.index')" label="Filter rotasi"
                          :active="$hasFilters" clear-label="Atur ulang" mobile-toggle :active-count="$activeCount"
                          :summary="$num($rotations->total()).' rotasi ditemukan'"
                          grid="md:grid-cols-2 lg:grid-cols-4">
                <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']"
                                 placeholder="Nama atau username ASM" />
                <div class="min-w-0">
                    <x-input-label for="filter-asm" value="ASM" />
                    <x-searchable-select id="filter-asm" name="asm" :options="$asmOptions" :selected="$filters['asm']"
                                         placeholder="Semua ASM" empty-text="Tidak ada ASM" class="mt-1.5" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-area" value="Area" />
                    <x-searchable-select id="filter-area" name="area" :options="$areaOptions" :selected="$filters['area']"
                                         placeholder="Semua area" empty-text="Tidak ada area" class="mt-1.5" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-status" value="Status" />
                    <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        <option value="{{ AsmAreaRotation::STATUS_RUNNING }}" @selected($filters['status'] === AsmAreaRotation::STATUS_RUNNING)>Berjalan</option>
                        <option value="{{ AsmAreaRotation::STATUS_SCHEDULED }}" @selected($filters['status'] === AsmAreaRotation::STATUS_SCHEDULED)>Akan datang</option>
                        <option value="{{ AsmAreaRotation::STATUS_FINISHED }}" @selected($filters['status'] === AsmAreaRotation::STATUS_FINISHED)>Selesai</option>
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-dari" value="Dari tanggal" />
                    <x-text-input id="filter-dari" type="date" name="dari" :value="$filters['dari']" class="mt-1.5 block h-11 w-full"
                                  aria-describedby="filter-range-hint" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-sampai" value="Sampai tanggal" />
                    <x-text-input id="filter-sampai" type="date" name="sampai" :value="$filters['sampai']" class="mt-1.5 block h-11 w-full"
                                  aria-describedby="filter-range-hint" />
                </div>
                <p id="filter-range-hint" class="text-xs text-slate-500 md:col-span-2 lg:col-span-1 lg:self-end lg:pb-3 dark:text-slate-400">
                    Rotasi yang periodenya beririsan dengan rentang tanggal.
                </p>
            </x-filter-bar>

            @if ($rotations->isEmpty())
                {{-- Empty state (pola /master/outlets) --}}
                <div class="px-4 py-12 text-center">
                    @if ($totalRotations === 0)
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada rotasi area.</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tambahkan rotasi lewat tombol Tambah Rotasi di atas.</p>
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada rotasi yang cocok dengan filter.</p>
                        <a href="{{ route('master.asm-rotations.index') }}"
                           class="mt-2 inline-flex min-h-[44px] items-center rounded text-sm font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:min-h-0 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">Atur ulang</a>
                    @endif
                </div>
            @else
                {{-- Desktop & tablet (md ke atas): tabel. Scroll horizontal hanya di dalam kotak ini. --}}
                <div class="-mx-4 mt-2 hidden overflow-x-auto sm:-mx-6 md:block">
                    <table class="w-full min-w-[960px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="w-12 py-3 pl-6 pr-3">No</th>
                                <th scope="col" class="px-3 py-3">ASM</th>
                                <th scope="col" class="px-3 py-3">Area</th>
                                <th scope="col" class="px-3 py-3">Tanggal</th>
                                <th scope="col" class="px-3 py-3 text-right">Durasi</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="w-full px-3 py-3">Catatan</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($rotations as $r)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3 tabular-nums text-slate-500 dark:text-slate-400">{{ $rotations->firstItem() + $loop->index }}</td>
                                    <td class="min-w-[12rem] px-3 py-3">
                                        <div class="flex items-center gap-3">
                                            <span class="{{ $avatar }} h-8 w-8 text-xs" aria-hidden="true">{{ $r->asm?->initials() }}</span>
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $r->asm?->name }}</p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ '@'.$r->asm?->username }}{{ $r->asm?->trashed() ? ' · dihapus' : '' }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-900 dark:text-slate-100">
                                        {{ $r->area?->name }}@if ($r->area && ! $r->area->is_active)<span class="text-xs text-slate-500 dark:text-slate-400"> (nonaktif)</span>@endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $period($r) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-600 dark:text-slate-400">{{ $days($r) }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $statusText[$r->status] }}">{{ $r->status_label }}</td>
                                    {{-- Catatan mengisi sisa lebar (max-w-0 + truncate) dan tooltip berisi teks lengkap. --}}
                                    <td class="w-full min-w-[6rem] max-w-0 px-3 py-3 text-slate-600 dark:text-slate-400">
                                        <p class="truncate" @if ($r->notes) title="{{ $r->notes }}" @endif>{{ $r->notes ?: '-' }}</p>
                                    </td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        @include('master.asm-rotations._actions', ['r' => $r])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile (di bawah md): kartu per rotasi --}}
                <ul class="mt-4 space-y-3 md:hidden">
                    @foreach ($rotations as $r)
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-start gap-3">
                                <span class="{{ $avatar }} h-10 w-10 text-sm" aria-hidden="true">{{ $r->asm?->initials() }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="min-w-0 break-words font-bold text-slate-900 dark:text-slate-100">{{ $r->asm?->name }}</p>
                                        <span class="shrink-0 text-sm font-bold {{ $statusText[$r->status] }}">{{ $r->status_label }}</span>
                                    </div>
                                    <p class="mt-0.5 break-words text-sm text-slate-500 dark:text-slate-400">{{ '@'.$r->asm?->username }} · {{ $r->area?->name }}</p>
                                </div>
                            </div>

                            <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="shrink-0 text-slate-500 dark:text-slate-400">Tanggal</dt>
                                    <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">{{ $period($r) }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="shrink-0 text-slate-500 dark:text-slate-400">Durasi</dt>
                                    <dd class="min-w-0 text-right tabular-nums text-slate-900 dark:text-slate-100">{{ $days($r) }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="shrink-0 text-slate-500 dark:text-slate-400">Catatan</dt>
                                    <dd class="min-w-0 break-words text-right text-slate-900 dark:text-slate-100">{{ $r->notes ?: '-' }}</dd>
                                </div>
                            </dl>

                            <div class="mt-2 flex justify-end">
                                @include('master.asm-rotations._actions', ['r' => $r])
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Paginasi global (sama dengan /master/outlets) --}}
                {{ $rotations->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'rotasi']) }}
            @endif
        </section>

        @include('master.asm-rotations._dialog')
    </div>
</x-master-layout>
