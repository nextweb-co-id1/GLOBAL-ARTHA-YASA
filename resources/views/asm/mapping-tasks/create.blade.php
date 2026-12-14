{{--
    Tambah task (banyak outlet sekaligus).
    1) Form GET (tanggal & sales): dikirim ulang otomatis saat berubah; controller mengirim area sales
       pada tanggal itu dan daftar outlet-nya (tanpa AJAX).
    2) Form POST: checklist outlet (cari & filter status di browser), catatan, simpan.
    Variabel: $salesOptions, $selected (User|null), $date, $dateLabel, $area (Area|null), $areaError, $outlets.
--}}
@php
    use App\Enums\OutletOrderStatus;
    use App\Models\DailyTask;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $smallBtn = 'inline-flex min-h-[44px] items-center rounded px-1 text-sm font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 md:min-h-0 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';

    $backUrl = route('asm.mapping-tasks.index', $date === DailyTask::today() ? [] : ['date' => $date]);
    $oldIds = collect(old('outlet_ids', []))->map(fn ($id) => (string) $id)->values();
@endphp

<x-asm-layout title="Tambah Task" :breadcrumbs="[
    ['label' => 'Mapping Task', 'url' => route('asm.mapping-tasks.index')],
    ['label' => 'Tambah'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Tambah Task" subtitle="Pilih sales, tanggal, lalu outlet yang akan dikunjungi.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$backUrl">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- 1. Sales & tanggal (GET) --}}
        <section aria-labelledby="pick-heading" class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                <h2 id="pick-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Sales &amp; tanggal</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Outlet yang bisa dipilih mengikuti area sales pada tanggal task.</p>
            </div>
            <form method="GET" action="{{ route('asm.mapping-tasks.create') }}"
                  x-data="{ submitting: false }"
                  x-on:change="if (! submitting && ($event.target.matches('input[type=date]') || $event.target.hasAttribute('data-searchable-select')) && $event.target.value) { submitting = true; $el.requestSubmit(); }"
                  x-on:pageshow.window="submitting = false"
                  class="grid grid-cols-1 gap-5 p-5 sm:p-6 md:grid-cols-2">
                <div class="min-w-0">
                    <x-input-label for="pick-date" value="Tanggal" />
                    <x-text-input id="pick-date" type="date" name="date" class="mt-1.5 block w-full" :value="$date" :min="DailyTask::today()" required />
                    <p class="{{ $hint }}">{{ $dateLabel }}. Minimal hari ini.</p>
                    <x-input-error :messages="$errors->get('task_date')" class="mt-1.5" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="pick-sales" value="Sales" />
                    <x-searchable-select id="pick-sales" name="sales_id" class="mt-1.5" required
                        :options="$salesOptions->pluck('name', 'id')->prepend('Pilih sales', '')->all()"
                        :selected="(string) ($selected?->id ?? '')" />
                    @if ($selected && $area && ! $areaError)
                        <p class="{{ $hint }}">Area pada tanggal itu: <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $area->name }}</span></p>
                    @endif
                    <x-input-error :messages="$errors->get('sales_id')" class="mt-1.5" />
                </div>
                <noscript><button type="submit" class="{{ $btnOutline }}">Tampilkan outlet</button></noscript>
            </form>
        </section>

        {{-- 2. Outlet (POST) --}}
        @if (! $selected)
            <section class="{{ $card }} px-4 py-12 text-center">
                <p class="text-sm text-slate-600 dark:text-slate-400">Pilih sales untuk menampilkan outlet di areanya.</p>
            </section>
        @elseif ($areaError)
            <p role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">{{ $areaError }}</p>
        @else
            <form method="POST" action="{{ route('asm.mapping-tasks.store') }}" novalidate
                  x-data="{
                      outlets: @js($outlets),
                      selected: @js($oldIds),
                      q: '',
                      status: '',
                      sort: 'name',
                      submitting: false,
                      matches(o) {
                          const term = this.q.trim().toLowerCase();
                          if (this.status && o.status !== this.status) return false;
                          return ! term || [o.name, o.code, o.address].some(v => (v || '').toLowerCase().includes(term));
                      },
                      get visible() { return this.outlets.filter(o => this.matches(o)); },
                      {{-- 'oldest': belum pernah dikunjungi dulu, lalu kunjungan terakhir paling lama. --}}
                      get sorted() {
                          if (this.sort !== 'oldest') return this.outlets;
                          return [...this.outlets].sort((a, b) => (a.lastVisitAt ?? -1) - (b.lastVisitAt ?? -1) || a.name.localeCompare(b.name, 'id'));
                      },
                      selectVisible() {
                          const ids = new Set(this.selected);
                          this.visible.filter(o => ! o.taken).forEach(o => ids.add(String(o.id)));
                          this.selected = [...ids];
                      },
                      clear() { this.selected = []; },
                  }"
                  x-on:submit="submitting = true" x-on:pageshow.window="submitting = false">
                @csrf
                <input type="hidden" name="task_date" value="{{ $date }}">
                <input type="hidden" name="sales_id" value="{{ $selected->id }}">

                <section aria-labelledby="outlet-heading" class="{{ $card }}">
                    <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                        <h2 id="outlet-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Outlet di {{ $area->name }}</h2>
                        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $outlets->count() }} outlet aktif. Outlet yang sudah punya task untuk {{ $selected->name }} di tanggal ini tidak bisa dipilih.</p>
                    </div>

                    <x-input-error :messages="array_merge($errors->get('outlet_ids'), $errors->get('outlet_ids.*'))" class="mx-5 mt-4 sm:mx-6" />

                    @if ($outlets->isEmpty())
                        <p class="px-5 py-12 text-center text-sm text-slate-600 sm:px-6 dark:text-slate-400">Belum ada outlet aktif di area ini.</p>
                    @else
                        {{-- Cari & filter (di browser) --}}
                        <div class="grid grid-cols-1 gap-3 px-5 pt-4 sm:px-6 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                            <div class="min-w-0">
                                <x-input-label for="outlet-search" value="Cari outlet" />
                                <x-text-input id="outlet-search" type="search" class="mt-1.5 block h-11 w-full" x-model="q" placeholder="Nama, kode, atau alamat..." autocomplete="off" />
                            </div>
                            <div class="min-w-0">
                                <x-input-label for="outlet-status" value="Status order" />
                                <x-select-input id="outlet-status" class="mt-1.5 block h-11 w-full" x-model="status">
                                    <option value="">Semua</option>
                                    @foreach (OutletOrderStatus::cases() as $st)
                                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                                    @endforeach
                                </x-select-input>
                            </div>
                            <div class="min-w-0">
                                <x-input-label for="outlet-sort" value="Urutkan" />
                                <x-select-input id="outlet-sort" class="mt-1.5 block h-11 w-full" x-model="sort">
                                    <option value="name">Nama</option>
                                    <option value="oldest">Paling lama tidak dikunjungi</option>
                                </x-select-input>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3 sm:px-6">
                            <p class="text-sm text-slate-600 dark:text-slate-400" aria-live="polite" x-text="'Menampilkan ' + visible.length + ' dari ' + outlets.length + ' outlet'"></p>
                            <div class="flex gap-4">
                                <button type="button" class="{{ $smallBtn }}" x-on:click="selectVisible()">Pilih semua yang tampil</button>
                                <button type="button" class="{{ $smallBtn }}" x-on:click="clear()">Kosongkan</button>
                            </div>
                        </div>

                        <ul class="max-h-[60vh] divide-y divide-slate-100 overflow-y-auto border-t border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                            <template x-for="o in sorted" x-bind:key="o.id">
                                <li x-show="matches(o)">
                                    <label class="flex items-start gap-3 px-5 py-3 sm:px-6"
                                           x-bind:class="o.taken ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50'">
                                        <input type="checkbox" name="outlet_ids[]" x-bind:value="String(o.id)" x-model="selected" x-bind:disabled="o.taken"
                                               class="mt-1 h-5 w-5 shrink-0 rounded border-slate-300 text-blue-800 focus:ring-blue-700 disabled:cursor-not-allowed dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500">
                                        <span class="min-w-0 flex-1">
                                            <span class="flex flex-wrap items-baseline justify-between gap-x-3">
                                                <span class="min-w-0 break-words font-semibold text-slate-900 dark:text-slate-100">
                                                    <span x-text="o.name"></span>
                                                    <span class="ml-1 text-xs font-normal text-slate-500 dark:text-slate-400" x-text="o.code"></span>
                                                </span>
                                                <span class="shrink-0 text-sm font-bold" x-bind:class="o.statusClass" x-text="o.statusLabel"></span>
                                            </span>
                                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400" x-show="o.address" x-text="o.address"></span>
                                            <span class="block text-xs text-slate-500 dark:text-slate-400" x-text="o.lastVisit ? 'Terakhir dikunjungi ' + o.lastVisit : 'Belum pernah dikunjungi'"></span>
                                            <span class="block text-xs font-medium text-slate-600 dark:text-slate-300" x-show="o.taken">Sudah ada task</span>
                                        </span>
                                    </label>
                                </li>
                            </template>
                            <li x-show="visible.length === 0" x-cloak class="px-5 py-8 text-center text-sm text-slate-600 sm:px-6 dark:text-slate-400">Tidak ada outlet yang cocok.</li>
                        </ul>
                    @endif

                    {{-- Catatan --}}
                    <div class="border-t border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                        <x-input-label for="notes">Catatan untuk semua task <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                        <textarea id="notes" name="notes" rows="2" maxlength="500" class="{{ $textarea }}" placeholder="Mis. tawarkan produk baru">{{ old('notes') }}</textarea>
                        <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
                    </div>

                    {{-- Footer ringkasan --}}
                    <div class="sticky bottom-0 flex flex-col gap-3 rounded-b-xl border-t border-slate-200 bg-white px-5 py-4 sm:px-6 md:flex-row md:items-center md:justify-between dark:border-slate-800 dark:bg-slate-900">
                        <p class="text-sm font-medium text-slate-700 dark:text-slate-300" aria-live="polite"><span x-text="selected.length">{{ $oldIds->count() }}</span> outlet dipilih</p>
                        <div class="flex flex-col-reverse gap-3 md:flex-row">
                            <a href="{{ $backUrl }}" class="{{ $btnOutline }}">Batal</a>
                            <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="submitting || selected.length === 0">
                                <span x-text="submitting ? 'Menyimpan...' : 'Simpan task'">Simpan task</span>
                            </button>
                        </div>
                    </div>
                </section>
            </form>
        @endif
    </x-page-overlap>
</x-asm-layout>
