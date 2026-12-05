@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $areas Dikirim controller (->paginate()->withQueryString()). */
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';

    // Teks status berwarna (tanpa badge), sama dengan halaman Pengguna.
    $statusText = fn (bool $active) => $active
        ? 'text-emerald-700 dark:text-emerald-400'
        : 'text-red-700 dark:text-red-400';

    $btnPrimary = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg bg-blue-800 px-4 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    // Link aksi: target sentuh 44px di layar kecil.
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';

    $hasFilters = collect($filters)->contains(fn ($value) => $value !== '');

    // ASM aktif hari ini = semua ASM dengan rotasi berjalan (satu area boleh beberapa ASM).
    // ASM yang tidak bisa bekerja (nonaktif / belum disetujui) diberi tanda "(nonaktif)".
    $asmName = fn ($a) => $a->currentAsms->pluck('name')->join(', ');

    // Data dialog ubah status.
    $payload = fn ($a) => [
        'name' => $a->name,
        'url' => route('master.areas.status', $a),
        'active' => (bool) $a->is_active,
        'asm' => $asmName($a),
    ];
@endphp

<x-master-layout title="Area" :flash="false">
    <div x-data="{
            dialog: false,
            target: { name: '', url: '', active: true, asm: null },
            trigger: null,
            submitting: false,
            ask(data, el) {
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

        <x-page-header title="Area" subtitle="Kelola wilayah kerja yang dipakai untuk rotasi ASM, pengguna, dan outlet.">
            <x-slot:actions>
                <x-page-header-button :href="route('master.areas.create')">Tambah Area</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        {{-- Alert & kartu statistik, menimpa header band --}}
        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total area</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ number_format($stats['total'], 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Semua area</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Area aktif</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ number_format($stats['active'], 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Bisa dipilih di form</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Area nonaktif</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ number_format($stats['inactive'], 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tidak digunakan</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Area tanpa ASM</p>
                    <p @class([
                        'mt-1 text-3xl font-bold tabular-nums',
                        'text-amber-700 dark:text-amber-400' => $stats['uncovered'] > 0,
                        'text-slate-700 dark:text-slate-300' => $stats['uncovered'] === 0,
                    ])>{{ number_format($stats['uncovered'], 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Belum ada rotasi hari ini</p>
                </div>
            </div>
        </x-page-overlap>

        {{-- Kartu utama --}}
        <section aria-label="Daftar area" class="{{ $card }} mt-6 p-4 sm:p-6">
            {{-- Filter dengan component filter-bar --}}
            <x-filter-bar :action="route('master.areas.index')" 
                          label="Filter area"
                          grid="sm:grid-cols-2 md:grid-cols-4"
                          :active="$hasFilters"
                          :summary="$areas->isEmpty() ? null : ($areas->total().' dari '.number_format($totalAreas, 0, ',', '.').' area')">
                
                {{-- Pencarian --}}
                <div class="sm:col-span-2">
                    <x-input-label for="filter-q" value="Cari nama atau kode" />
                    <x-text-input id="filter-q" type="search" name="q" :value="$filters['q']" class="mt-1.5 block w-full"
                                  placeholder="Cari nama atau keterangan area..." autocomplete="off" />
                </div>

                {{-- Status --}}
                <div>
                    <x-input-label for="filter-status" value="Status" />
                    <x-select-input id="filter-status" name="status" class="mt-1.5 block w-full">
                        <option value="">Semua</option>
                        <option value="aktif" @selected($filters['status'] === 'aktif')>Aktif</option>
                        <option value="nonaktif" @selected($filters['status'] === 'nonaktif')>Nonaktif</option>
                    </x-select-input>
                </div>

                {{-- Penugasan ASM --}}
                <div>
                    <x-input-label for="filter-assignment" value="Penugasan" />
                    <x-select-input id="filter-assignment" name="assignment" class="mt-1.5 block w-full">
                        <option value="">Semua</option>
                        <option value="ada_asm" @selected($filters['assignment'] === 'ada_asm')>Ada ASM</option>
                        <option value="tanpa_asm" @selected($filters['assignment'] === 'tanpa_asm')>Tanpa ASM</option>
                    </x-select-input>
                </div>
            </x-filter-bar>

            @if ($areas->isEmpty())
                <div class="mt-6 border-t border-slate-200 px-4 py-12 text-center dark:border-slate-800">
                    @if ($totalAreas === 0)
                        <p class="text-sm text-slate-600 dark:text-slate-400">Belum ada area.</p>
                        <a href="{{ route('master.areas.create') }}" class="{{ $btnPrimary }} mt-4">Tambah Area</a>
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada area yang cocok dengan filter.</p>
                        @if ($hasFilters)
                            <a href="{{ route('master.areas.index') }}" class="{{ $btnOutline }} mt-4">Reset filter</a>
                        @endif
                    @endif
                </div>
            @else
                {{-- Desktop & tablet (md ke atas): tabel --}}
                <div class="-mx-4 mt-6 hidden overflow-x-auto sm:-mx-6 md:block">
                    <table class="w-full min-w-[680px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="w-12 py-3 pl-6 pr-3">No</th>
                                <th scope="col" class="w-full px-3 py-3">Nama area</th>
                                <th scope="col" class="whitespace-nowrap px-3 py-3">ASM aktif hari ini</th>
                                <th scope="col" class="whitespace-nowrap px-3 py-3">Jumlah pengguna</th>
                                <th scope="col" class="px-3 py-3">Status</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($areas as $a)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3 tabular-nums text-slate-500 dark:text-slate-400">{{ $areas->firstItem() + $loop->index }}</td>
                                    {{-- Nama mengisi sisa lebar; keterangan dipotong 1 baris (max-w-0 + truncate). --}}
                                    <td class="w-full min-w-[12rem] max-w-0 px-3 py-3">
                                        <p class="truncate font-semibold text-slate-900 dark:text-slate-100">{{ $a->name }}</p>
                                        @if (filled($a->description))
                                            <p class="truncate text-xs text-slate-500 dark:text-slate-400" title="{{ $a->description }}">{{ $a->description }}</p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3">
                                        @if ($a->currentAsms->isNotEmpty())
                                            @foreach ($a->currentAsms as $asmUser)
                                                <span class="block text-slate-900 dark:text-slate-100">{{ $asmUser->name }}@unless ($asmUser->is_active && $asmUser->isApproved())<span class="text-xs text-slate-500 dark:text-slate-400"> (nonaktif)</span>@endunless</span>
                                            @endforeach
                                        @else
                                            <span class="font-medium text-amber-700 dark:text-amber-400">Belum ada</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 tabular-nums text-slate-600 dark:text-slate-400">{{ number_format($a->users_count, 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $statusText((bool) $a->is_active) }}">{{ $a->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <div class="inline-flex items-center gap-4">
                                            <a href="{{ route('master.areas.edit', $a) }}" class="{{ $actionLink }}" aria-label="Ubah area {{ $a->name }}">Ubah</a>
                                            <button type="button" class="{{ $a->is_active ? $actionDanger : $actionLink }}"
                                                    aria-label="{{ ($a->is_active ? 'Nonaktifkan' : 'Aktifkan').' area '.$a->name }}"
                                                    x-on:click="ask({{ Js::from($payload($a)) }}, $el)">
                                                {{ $a->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile (di bawah md): kartu --}}
                <ul class="mt-6 space-y-3 md:hidden">
                    @foreach ($areas as $a)
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 break-words font-bold text-slate-900 dark:text-slate-100">{{ $a->name }}</p>
                                <span class="shrink-0 text-sm font-bold {{ $statusText((bool) $a->is_active) }}">{{ $a->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </div>
                            @if (filled($a->description))
                                <p class="mt-0.5 break-words text-sm text-slate-600 dark:text-slate-400">{{ $a->description }}</p>
                            @endif

                            <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="shrink-0 text-slate-500 dark:text-slate-400">ASM aktif hari ini</dt>
                                    <dd class="min-w-0 break-words text-right">
                                        @if ($a->currentAsms->isNotEmpty())
                                            @foreach ($a->currentAsms as $asmUser)
                                                <span class="block text-slate-900 dark:text-slate-100">{{ $asmUser->name }}@unless ($asmUser->is_active && $asmUser->isApproved())<span class="text-xs text-slate-500 dark:text-slate-400"> (nonaktif)</span>@endunless</span>
                                            @endforeach
                                        @else
                                            <span class="font-medium text-amber-700 dark:text-amber-400">Belum ada</span>
                                        @endif
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="shrink-0 text-slate-500 dark:text-slate-400">Jumlah pengguna</dt>
                                    <dd class="text-right tabular-nums text-slate-900 dark:text-slate-100">{{ number_format($a->users_count, 0, ',', '.') }}</dd>
                                </div>
                            </dl>

                            <div class="mt-2 flex flex-wrap items-center justify-end gap-x-4">
                                <a href="{{ route('master.areas.edit', $a) }}" class="{{ $actionLink }}" aria-label="Ubah area {{ $a->name }}">Ubah</a>
                                <button type="button" class="{{ $a->is_active ? $actionDanger : $actionLink }}"
                                        aria-label="{{ ($a->is_active ? 'Nonaktifkan' : 'Aktifkan').' area '.$a->name }}"
                                        x-on:click="ask({{ Js::from($payload($a)) }}, $el)">
                                    {{ $a->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Ringkasan & paginasi global --}}
                {{ $areas->onEachSide(1)->links('vendor.pagination.app') }}
            @endif
        </section>

        @include('master.areas._status-dialog')
    </div>
</x-master-layout>
