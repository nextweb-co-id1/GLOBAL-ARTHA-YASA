{{--
    Form tambah / ubah rotasi area ASM. Satu kartu "Data rotasi", grid 2 kolom mulai md.
    Variabel: $rotation, $asmOptions & $areaOptions ([id => label] untuk <x-searchable-select>;
    hanya ASM operasional & area aktif), $asmRotations (JSON: asm_id => [{area, period, status}]
    rotasi berjalan/akan datang lain milik ASM itu), $areaHolders (JSON: area_id => [{asm, ...}]
    ASM yang memegang area hari ini), $mode ('create' | 'edit').

    Aturan: satu area boleh dipegang beberapa ASM; satu ASM boleh memegang beberapa area, tetapi
    tidak boleh punya dua rotasi di area yang sama dengan tanggal beririsan.
    Rotasi berjalan (ubah): ASM, Area, dan Tanggal mulai read-only.
--}}
@php
    use App\Models\AsmAreaRotation;

    $isCreate = $mode === 'create';
    $locked = ! $isCreate && $rotation->isRunning();

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $readonly = 'mt-1.5 flex min-h-[44px] items-center rounded-md border border-slate-200 bg-slate-50 px-3 text-base text-slate-900 lg:text-sm dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-100';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';

    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $selectedAsm = (string) old('asm_id', $rotation->asm_id);
    $selectedArea = (string) old('area_id', $rotation->area_id);
@endphp

<form method="POST" novalidate
      action="{{ $isCreate ? route('master.asm-rotations.store') : route('master.asm-rotations.update', $rotation) }}"
      x-data="{
          asm: @js($selectedAsm),
          area: @js($selectedArea),
          asmRotations: @js($asmRotations),
          holders: @js($areaHolders),
          submitting: false,
          get asmInfo() {
              if (! this.asm) return [];
              return this.asmRotations[this.asm] ?? [];
          },
          get holderNames() {
              const list = this.area ? (this.holders[this.area] ?? []) : [];
              return list.map(h => h.asm).filter(name => name).join(', ');
          },
      }"
      x-on:searchable-select:change="
          if ($event.detail.name === 'asm_id') asm = $event.detail.value;
          if ($event.detail.name === 'area_id') area = $event.detail.value;
      "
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
                    Satu area boleh dipegang beberapa ASM, dan satu ASM boleh memegang beberapa area. Yang tidak boleh: ASM yang sama di area yang sama dengan tanggal beririsan.
                @endif
            </p>
        </div>

        @if (! $isCreate && $rotation->isFinished())
            <p role="status" class="mx-5 mt-5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700 sm:mx-6 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
                Rotasi ini sudah selesai dan dipakai pada riwayat laporan. Perubahan tanggal ikut mengubah riwayat akses ASM.
            </p>
        @endif

        @error('rotation')
            <p role="alert" class="mx-5 mt-5 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 sm:mx-6 dark:border-red-900 dark:bg-red-950 dark:text-red-300">{{ $message }}</p>
        @enderror

        <div class="grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2">
            {{-- ASM --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">ASM</p>
                    <p class="{{ $readonly }}">{{ $rotation->asm?->name }} <span class="ml-1 text-slate-500 dark:text-slate-400">{{ '@'.$rotation->asm?->username }}</span></p>
                @else
                    <x-input-label for="asm_id" value="ASM" />
                    <x-searchable-select id="asm_id" name="asm_id" :options="$asmOptions" :selected="$selectedAsm"
                                         placeholder="Pilih ASM" empty-text="Tidak ada ASM" :required="true"
                                         aria-describedby="asm-info" class="mt-1.5" />
                    {{-- Rotasi lain ASM ini (berjalan / akan datang): bantu hindari tanggal beririsan. --}}
                    <div id="asm-info" class="{{ $hint }}" x-show="asm" x-cloak>
                        <p x-show="asmInfo.length === 0">Belum punya rotasi berjalan atau akan datang lainnya.</p>
                        <template x-if="asmInfo.length > 0">
                            <div>
                                <p>Rotasi lain ASM ini (di area yang sama, tanggal tidak boleh beririsan):</p>
                                <ul class="mt-0.5 list-disc pl-4">
                                    <template x-for="(r, i) in asmInfo" :key="i">
                                        <li x-text="`${r.area} · ${r.period} (${r.status})`"></li>
                                    </template>
                                </ul>
                            </div>
                        </template>
                    </div>
                    @if (empty($asmOptions))
                        <p class="{{ $hint }}">Belum ada ASM aktif yang disetujui.</p>
                    @endif
                    <x-input-error :messages="$errors->get('asm_id')" class="mt-1.5" />
                @endif
            </div>

            {{-- Area --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Area</p>
                    <p class="{{ $readonly }}">{{ $rotation->area?->name }}</p>
                @else
                    <x-input-label for="area_id" value="Area" />
                    <x-searchable-select id="area_id" name="area_id" :options="$areaOptions" :selected="$selectedArea"
                                         placeholder="Pilih area" empty-text="Tidak ada area" :required="true" class="mt-1.5" />
                    <x-input-error :messages="$errors->get('area_id')" class="mt-1.5" />

                    {{-- Area sudah dipegang ASM lain hari ini: boleh (satu area boleh beberapa ASM). --}}
                    <p x-show="holderNames" x-cloak role="status"
                       class="mt-3 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2.5 text-sm text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-300">
                        Area ini hari ini juga dipegang <span class="font-semibold" x-text="holderNames"></span>.
                        Boleh: satu area bisa dipegang lebih dari satu ASM.
                    </p>
                @endif
            </div>

            {{-- Tanggal mulai --}}
            <div class="min-w-0">
                @if ($locked)
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Tanggal mulai</p>
                    <p class="{{ $readonly }}">{{ AsmAreaRotation::formatDate($rotation->start_date) }}</p>
                @else
                    <x-input-label for="start_date" value="Tanggal mulai" />
                    <x-text-input id="start_date" name="start_date" type="date" class="mt-1.5 block w-full"
                                  :value="old('start_date', $rotation->start_date?->toDateString())" required />
                    <x-input-error :messages="$errors->get('start_date')" class="mt-1.5" />
                @endif
            </div>

            @if ($isCreate)
                {{-- ASM masih punya rotasi berjalan: bisa diakhiri otomatis sehari sebelum tanggal mulai. --}}
                <div class="min-w-0 md:col-span-2" x-show="asmInfo.some(r => r.status === 'Berjalan' && r.area_id === area)" x-cloak>
                    <label class="flex min-h-[44px] cursor-pointer items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-800 sm:min-h-0 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                        <input type="checkbox" name="end_previous" value="1" @checked(old('end_previous'))
                               class="mt-0.5 h-4 w-4 shrink-0 rounded border-amber-400 text-blue-800 focus:ring-blue-700 dark:border-amber-700 dark:bg-slate-900 dark:text-blue-500">
                        <span>Akhiri rotasi ASM ini yang sedang berjalan di area ini sehari sebelum tanggal mulai rotasi baru</span>
                    </label>
                </div>
            @endif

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
            <a href="{{ route('master.asm-rotations.index') }}" class="{{ $btnOutline }}">Batal</a>
            <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="submitting">
                <span x-text="submitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
            </button>
        </div>
    </section>
</form>
