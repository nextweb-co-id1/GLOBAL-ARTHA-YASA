{{--
    Form tambah / ubah rotasi area sales. Satu kartu "Data rotasi", grid 2 kolom mulai md.
    Variabel: $rotation, $salesOptions, $areaOptions (area ASM),
    $salesInfo (JSON: sales_id => {current: {area, since, ...}|null, active: {area, since, until, status}|null}),
    $mode ('create' | 'edit').

    Rotasi berjalan (ubah): Sales, Area, dan Tanggal mulai tampil read-only;
    hanya Tanggal selesai & Catatan yang bisa diubah.
--}}
@php
    use App\Models\SalesAreaRotation;

    $isCreate = $mode === 'create';
    $locked = ! $isCreate && $rotation->isRunning();

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $readonly = 'mt-1.5 flex min-h-[44px] items-center rounded-md border border-slate-200 bg-slate-50 px-3 text-base text-slate-900 lg:text-sm dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-100';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';

    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $selectedSales = (string) old('sales_id', $rotation->sales_id);
    $selectedArea = (string) old('area_id', $rotation->area_id);

    // Opsi <x-searchable-select>: hanya sales aktif milik ASM & area ASM saat ini (dari controller).
    $salesSelectOptions = $salesOptions->mapWithKeys(fn ($s) => [$s->id => $s->name.' ('.$s->username.')'])->all();
    $salesNames = $salesOptions->pluck('name', 'id')->all();
    $areaSelectOptions = $areaOptions->pluck('name', 'id')->all();
@endphp

<form method="POST" novalidate
      action="{{ $isCreate ? route('asm.sales-rotations.store') : route('asm.sales-rotations.update', $rotation) }}"
      x-data="{
          sales: @js($selectedSales),
          info: @js($salesInfo),
          names: @js($salesNames),
          submitting: false,
          get current() { return this.sales ? (this.info[this.sales]?.current ?? null) : null; },
          get active() { return this.sales ? (this.info[this.sales]?.active ?? null) : null; },
          get salesName() { return this.sales ? (this.names[this.sales] ?? '') : ''; },
      }"
      x-on:searchable-select:change="if ($event.detail.name === 'sales_id') sales = $event.detail.value"
      x-on:submit="submitting = true" x-on:pageshow.window="submitting = false">
    @csrf
    @unless ($isCreate)
        @method('PUT')
    @endunless

    <section aria-labelledby="card-rotation-heading" class="{{ $card }}">
        <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
            <h2 id="card-rotation-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data rotasi</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                @if ($locked)
                    Rotasi sedang berjalan: hanya tanggal selesai dan catatan yang bisa diubah.
                @else
                    Satu sales hanya bertugas di satu area pada periode yang sama.
                @endif
            </p>
        </div>

        @error('rotation')
            <p role="alert" class="mx-5 mt-5 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 sm:mx-6 dark:border-red-900 dark:bg-red-950 dark:text-red-300">{{ $message }}</p>
        @enderror

        <div class="grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2">
            {{-- Sales --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sales</p>
                    <p class="{{ $readonly }}">{{ $rotation->sales?->name }} <span class="ml-1 text-slate-500 dark:text-slate-400">{{ '@'.$rotation->sales?->username }}</span></p>
                @else
                    <x-input-label for="sales_id" value="Sales" />
                    <x-searchable-select id="sales_id" name="sales_id" :options="$salesSelectOptions" :selected="$selectedSales"
                                         placeholder="Pilih sales" empty-text="Tidak ada sales" :required="true"
                                         aria-describedby="sales-info" class="mt-1.5" />
                    <p id="sales-info" class="{{ $hint }}" x-show="sales" x-cloak
                       x-text="current ? 'Saat ini bertugas di: ' + current.area + ' sejak ' + current.since : 'Saat ini belum bertugas di area mana pun'"></p>
                    @if ($salesOptions->isEmpty())
                        <p class="{{ $hint }}">Belum ada sales aktif yang disetujui.</p>
                    @endif
                    <x-input-error :messages="$errors->get('sales_id')" class="mt-1.5" />

                    {{-- Sales masih/akan bertugas di area lain --}}
                    <div x-show="active" x-cloak role="status"
                         class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                        <p>
                            <span class="font-semibold" x-text="salesName"></span>
                            <span x-text="active?.status === 'terjadwal' ? 'dijadwalkan di' : 'masih bertugas di'"></span>
                            <span class="font-semibold" x-text="active?.area"></span>
                            <span x-text="active?.status === 'terjadwal' ? 'mulai ' + active?.since : 'sejak ' + active?.since"></span><span x-text="' sampai ' + (active?.until ?? 'sekarang')"></span>.
                        </p>
                        @if ($isCreate)
                            <label class="mt-2 flex min-h-[44px] cursor-pointer items-start gap-3 sm:min-h-0">
                                <input type="checkbox" name="end_previous" value="1" @checked(old('end_previous'))
                                       class="mt-0.5 h-4 w-4 shrink-0 rounded border-amber-400 text-blue-800 focus:ring-blue-700 dark:border-amber-700 dark:bg-slate-900 dark:text-blue-500">
                                <span>Akhiri rotasi sebelumnya sehari sebelum tanggal mulai</span>
                            </label>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Area --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Area</p>
                    <p class="{{ $readonly }}">{{ $rotation->area?->name }}</p>
                @else
                    <x-input-label for="area_id" value="Area" />
                    <x-searchable-select id="area_id" name="area_id" :options="$areaSelectOptions" :selected="$selectedArea"
                                         placeholder="Pilih area" empty-text="Tidak ada area" :required="true" class="mt-1.5" />
                    <p class="{{ $hint }}">Hanya area yang Anda pegang saat ini.</p>
                    <x-input-error :messages="$errors->get('area_id')" class="mt-1.5" />
                @endif
            </div>

            {{-- Tanggal mulai --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Tanggal mulai</p>
                    <p class="{{ $readonly }}">{{ SalesAreaRotation::formatDate($rotation->start_date) }}</p>
                @else
                    <x-input-label for="start_date" value="Tanggal mulai" />
                    <x-text-input id="start_date" name="start_date" type="date" class="mt-1.5 block w-full"
                                  :value="old('start_date', $rotation->start_date?->toDateString())" required />
                    <x-input-error :messages="$errors->get('start_date')" class="mt-1.5" />
                @endif
            </div>

            {{-- Tanggal selesai --}}
            <div class="min-w-0">
                <x-input-label for="end_date">Tanggal selesai <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <x-text-input id="end_date" name="end_date" type="date" class="mt-1.5 block w-full"
                              :value="old('end_date', $rotation->end_date?->toDateString())"
                              :min="$locked ? $rotation->start_date->toDateString() : null"
                              aria-describedby="end-date-hint" />
                <p id="end-date-hint" class="{{ $hint }}">Kosongkan jika belum ditentukan.</p>
                <x-input-error :messages="$errors->get('end_date')" class="mt-1.5" />
            </div>

            {{-- Catatan --}}
            <div class="min-w-0 md:col-span-2">
                <x-input-label for="notes">Catatan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <textarea id="notes" name="notes" rows="3" maxlength="500" class="{{ $textarea }}">{{ old('notes', $rotation->notes) }}</textarea>
                <p class="{{ $hint }}">Maksimal 500 karakter.</p>
                <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
            </div>
        </div>

        <div class="flex flex-col-reverse gap-3 border-t border-slate-200 px-5 py-4 sm:px-6 md:flex-row md:justify-end dark:border-slate-800">
            <a href="{{ route('asm.sales-rotations.index') }}" class="{{ $btnOutline }}">Batal</a>
            <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="submitting">
                <span x-text="submitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
            </button>
        </div>
    </section>
</form>
