@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $outlets Dikirim controller (->paginate()->withQueryString()). */
    use App\Enums\OutletOrderStatus;
    use App\Enums\OutletType;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    // Kartu statistik yang bisa diklik (menerapkan filter).
    $cardLink = $card.' block p-5 transition-colors hover:border-blue-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:hover:border-slate-700 dark:hover:bg-slate-800/60 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $cardActive = 'border-blue-700 dark:border-blue-500';

    $statusText = fn (bool $active) => $active
        ? 'text-emerald-700 dark:text-emerald-400'
        : 'text-red-700 dark:text-red-400';
    $locationText = fn (bool $has) => $has
        ? 'text-emerald-700 dark:text-emerald-400'
        : 'text-red-700 dark:text-red-400';

    // Link aksi: target sentuh 44px di layar kecil.
    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';

    $hasFilters = collect($filters)->contains(fn ($value) => $value !== '');
    $num = fn (int $n) => number_format($n, 0, ',', '.');

    // Link kartu statistik: angka kartu = outlet aktif, jadi filter aktif ikut diterapkan.
    $statUrl = fn (string $status) => route('master.outlets.index', ['status' => $status, 'aktif' => 'aktif']);

    // Data untuk dialog konfirmasi (ubah status / hapus).
    $payload = fn ($o) => [
        'name' => $o->name,
        'code' => $o->code,
        'statusUrl' => route('master.outlets.status', $o),
        'deleteUrl' => route('master.outlets.destroy', $o),
        'active' => (bool) $o->is_active,
    ];
@endphp

<x-master-layout title="Outlet" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'status',
            target: { name: '', code: '', statusUrl: '', deleteUrl: '', active: true },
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

        {{-- 1. Header band --}}
        <x-page-header label="WILAYAH" title="Outlet" subtitle="Kelola data toko pelanggan beserta lokasinya.">
            <x-slot:actions>
                <x-page-header-button :href="route('master.outlets.create')">Tambah Outlet</x-page-header-button>
            </x-slot:actions>
        </x-page-header>

        {{-- 2-3. Alert & kartu statistik (hanya outlet aktif), menimpa header band --}}
        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total outlet</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['total']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $num($stats['belum_order']) }} belum order</p>
                </div>
                <a href="{{ $statUrl('noo') }}" @class([$cardLink, $cardActive => $filters['status'] === 'noo'])
                   aria-label="Tampilkan outlet NOO">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">NOO</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['noo']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Pembelian pertama</p>
                </a>
                <a href="{{ $statUrl('roo') }}" @class([$cardLink, $cardActive => $filters['status'] === 'roo'])
                   aria-label="Tampilkan outlet ROO">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">ROO</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $num($stats['roo']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Repeat order</p>
                </a>
                <a href="{{ $statUrl('ec') }}" @class([$cardLink, $cardActive => $filters['status'] === 'ec'])
                   aria-label="Tampilkan outlet EC (NOO dan ROO)">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">EC (Effective Call)</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-900 dark:text-blue-400">{{ $num($stats['ec']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">NOO + ROO</p>
                </a>
            </div>
        </x-page-overlap>

        {{-- Alert: outlet aktif tanpa titik lokasi --}}
        @if ($stats['without_location'] > 0)
            <div role="status" class="mt-6 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                <p class="min-w-0">{{ $num($stats['without_location']) }} outlet belum punya titik lokasi.</p>
                <a href="{{ route('master.outlets.index', ['aktif' => 'aktif', 'tanpa_lokasi' => 1]) }}"
                   class="inline-flex min-h-[44px] items-center rounded font-semibold underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-700 sm:min-h-0 dark:focus-visible:ring-amber-400">Tampilkan</a>
            </div>
        @endif

        {{-- 4. Kartu utama --}}
        <section aria-label="Daftar outlet" class="{{ $card }} mt-6 p-4 sm:p-6">
            {{-- Filter otomatis (query string, bisa di-bookmark) + ringkasan & "Hapus filter" --}}
            <x-filter-bar :action="route('master.outlets.index')" label="Filter outlet"
                          :active="$hasFilters"
                          :hidden="['tanpa_lokasi' => $filters['tanpa_lokasi']]">
                <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']"
                                 placeholder="Nama, kode, pemilik, no HP, atau alamat" />
                {{-- Area dengan searchable select --}}
                <div class="min-w-0">
                    <x-input-label for="filter-area" value="Area" />
                    <x-searchable-select
                        id="filter-area"
                        name="area"
                        :selected="$filters['area']"
                        :options="$areaOptions"
                        placeholder="Pilih area"
                        empty-text="Tidak ada area"
                        class="mt-1.5"
                    />
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-status" value="Status order" />
                    <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach (OutletOrderStatus::cases() as $st)
                            <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                        @endforeach
                        <option value="ec" @selected($filters['status'] === 'ec')>EC (NOO + ROO)</option>
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-type" value="Tipe" />
                    <x-select-input id="filter-type" name="type" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        @foreach (OutletType::cases() as $t)
                            <option value="{{ $t->value }}" @selected($filters['type'] === $t->value)>{{ $t->label() }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div class="min-w-0">
                    <x-input-label for="filter-aktif" value="Aktif" />
                    <x-select-input id="filter-aktif" name="aktif" class="mt-1.5 block h-11 w-full">
                        <option value="">Semua</option>
                        <option value="aktif" @selected($filters['aktif'] === 'aktif')>Aktif</option>
                        <option value="nonaktif" @selected($filters['aktif'] === 'nonaktif')>Nonaktif</option>
                    </x-select-input>
                </div>
            </x-filter-bar>

            @if ($outlets->isEmpty())
                <div class="px-4 py-12 text-center">
                    @if ($totalOutlets === 0)
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada outlet.</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tambahkan outlet lewat tombol Tambah Outlet di atas.</p>
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada outlet yang cocok dengan filter.</p>
                        <a href="{{ route('master.outlets.index') }}"
                           class="mt-2 inline-flex min-h-[44px] items-center rounded text-sm font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:min-h-0 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500">Hapus filter</a>
                    @endif
                </div>
            @else
                {{-- Desktop & tablet (md ke atas): tabel. Scroll horizontal hanya di dalam kotak ini. --}}
                <div class="-mx-4 mt-2 hidden overflow-x-auto sm:-mx-6 md:block">
                    <table class="w-full min-w-[1080px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <th scope="col" class="w-12 py-3 pl-6 pr-3">No</th>
                                <th scope="col" class="px-3 py-3">Outlet</th>
                                <th scope="col" class="px-3 py-3">Pemilik</th>
                                <th scope="col" class="px-3 py-3">Area</th>
                                <th scope="col" class="px-3 py-3">Tipe</th>
                                <th scope="col" class="px-3 py-3">Status order</th>
                                <th scope="col" class="px-3 py-3 text-right">Order</th>
                                <th scope="col" class="px-3 py-3">Lokasi</th>
                                <th scope="col" class="px-3 py-3">Aktif</th>
                                <th scope="col" class="py-3 pl-3 pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($outlets as $o)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="py-3 pl-6 pr-3 tabular-nums text-slate-500 dark:text-slate-400">{{ $outlets->firstItem() + $loop->index }}</td>
                                    <td class="min-w-[13rem] px-3 py-3">
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $o->code }}</p>
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $o->name }}</p>
                                    </td>
                                    <td class="min-w-[10rem] px-3 py-3">
                                        <p class="text-slate-900 dark:text-slate-100">{{ $o->owner_name ?: '-' }}</p>
                                        @if ($o->phone)
                                            <p class="whitespace-nowrap text-xs text-slate-500 dark:text-slate-400">{{ $o->phone }}</p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $o->area?->name ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-slate-600 dark:text-slate-400">{{ $o->type_label }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $o->order_status->textClass() }}">{{ $o->order_status_label }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-slate-600 dark:text-slate-400">{{ $o->order_count > 0 ? $num($o->order_count) : '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-medium {{ $locationText($o->has_location) }}">{{ $o->has_location ? 'Sudah ditandai' : 'Belum' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $statusText($o->is_active) }}">{{ $o->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-6 text-right">
                                        <div class="inline-flex items-center gap-4">
                                            <a href="{{ route('master.outlets.show', $o) }}" class="{{ $actionLink }}" aria-label="Detail {{ $o->name }}">Detail</a>
                                            <a href="{{ route('master.outlets.edit', $o) }}" class="{{ $actionLink }}" aria-label="Ubah {{ $o->name }}">Ubah</a>
                                            <button type="button" class="{{ $o->is_active ? $actionDanger : $actionLink }}"
                                                    aria-label="{{ ($o->is_active ? 'Nonaktifkan ' : 'Aktifkan ').$o->name }}"
                                                    x-on:click="ask('status', {{ Js::from($payload($o)) }}, $el)">
                                                {{ $o->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                            <button type="button" class="{{ $actionDanger }}"
                                                    aria-label="Hapus {{ $o->name }}"
                                                    x-on:click="ask('delete', {{ Js::from($payload($o)) }}, $el)">
                                                Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile (di bawah md): kartu --}}
                <ul class="mt-4 space-y-3 md:hidden">
                    @foreach ($outlets as $o)
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 break-words font-bold text-slate-900 dark:text-slate-100">{{ $o->name }}</p>
                                <span class="shrink-0 text-sm font-bold {{ $statusText($o->is_active) }}">{{ $o->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </div>
                            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $o->code }} · {{ $o->area?->name ?? '-' }}</p>

                            <dl class="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Pemilik</dt>
                                    <dd class="min-w-0 break-words text-right text-slate-900 dark:text-slate-100">{{ $o->owner_name ?: '-' }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">No HP</dt>
                                    <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">{{ $o->phone ?: '-' }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Tipe</dt>
                                    <dd class="min-w-0 text-right text-slate-900 dark:text-slate-100">{{ $o->type_label }}</dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Status order</dt>
                                    <dd class="min-w-0 text-right font-bold {{ $o->order_status->textClass() }}">
                                        {{ $o->order_status_label }}@if ($o->order_count > 0)<span class="font-normal text-slate-500 dark:text-slate-400"> · {{ $num($o->order_count) }} order</span>@endif
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="text-slate-500 dark:text-slate-400">Lokasi</dt>
                                    <dd class="min-w-0 text-right font-medium {{ $locationText($o->has_location) }}">{{ $o->has_location ? 'Sudah ditandai' : 'Belum' }}</dd>
                                </div>
                            </dl>

                            <div class="mt-2 flex flex-wrap items-center justify-end gap-x-4">
                                <a href="{{ route('master.outlets.show', $o) }}" class="{{ $actionLink }}" aria-label="Detail {{ $o->name }}">Detail</a>
                                <a href="{{ route('master.outlets.edit', $o) }}" class="{{ $actionLink }}" aria-label="Ubah {{ $o->name }}">Ubah</a>
                                <button type="button" class="{{ $o->is_active ? $actionDanger : $actionLink }}"
                                        aria-label="{{ ($o->is_active ? 'Nonaktifkan ' : 'Aktifkan ').$o->name }}"
                                        x-on:click="ask('status', {{ Js::from($payload($o)) }}, $el)">
                                    {{ $o->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                                <button type="button" class="{{ $actionDanger }}"
                                        aria-label="Hapus {{ $o->name }}"
                                        x-on:click="ask('delete', {{ Js::from($payload($o)) }}, $el)">
                                    Hapus
                                </button>
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Paginasi global --}}
                {{ $outlets->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'outlet']) }}
            @endif
        </section>

        {{-- 5. Dialog konfirmasi (ubah status / hapus) --}}
        @include('master.outlets._confirm-dialog')
    </div>
</x-master-layout>
