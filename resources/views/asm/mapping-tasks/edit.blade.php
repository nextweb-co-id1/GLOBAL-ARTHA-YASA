{{--
    Ubah task (hanya task dijadwalkan, tanggal >= hari ini): tanggal, outlet, urutan, catatan.
    Sales tetap. Outlet harus aktif di area sales pada tanggal task (dicek ulang di TaskMappingService).
    Variabel: $task, $outlets (outlet di area sales pada tanggal task), $area (Area|null).
--}}
@php
    use App\Models\DailyTask;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $readonly = 'mt-1.5 flex min-h-[44px] items-center rounded-md border border-slate-200 bg-slate-50 px-3 text-base text-slate-900 lg:text-sm dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-100';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $btnPrimary = 'inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $date = $task->task_date->toDateString();
    $backUrl = route('asm.mapping-tasks.index', $date === DailyTask::today() ? [] : ['date' => $date]);
    $selectedOutlet = (string) old('outlet_id', $task->outlet_id);
@endphp

<x-asm-layout title="Ubah Task" :breadcrumbs="[
    ['label' => 'Mapping Task', 'url' => route('asm.mapping-tasks.index')],
    ['label' => 'Ubah'],
]" :flash="false">
    <x-page-header label="PENUGASAN" title="Ubah Task" :subtitle="$task->sales?->name.' · '.$task->outlet?->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$backUrl">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <form method="POST" action="{{ route('asm.mapping-tasks.update', $task) }}" novalidate
              x-data="{ submitting: false }" x-on:submit="submitting = true" x-on:pageshow.window="submitting = false">
            @csrf
            @method('PUT')

            <section aria-labelledby="task-heading" class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                    <h2 id="task-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data task</h2>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Hanya task berstatus Dijadwalkan yang bisa diubah.</p>
                </div>

                <div class="grid grid-cols-1 gap-5 p-5 sm:p-6 md:grid-cols-2">
                    <div class="min-w-0">
                        <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Sales</p>
                        <p class="{{ $readonly }}">{{ $task->sales?->name }} <span class="ml-1 text-slate-500 dark:text-slate-400">{{ '@'.$task->sales?->username }}</span></p>
                        <p class="{{ $hint }}">Area pada tanggal task: {{ $area?->name ?? '-' }}</p>
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="task_date" value="Tanggal" />
                        <x-text-input id="task_date" name="task_date" type="date" class="mt-1.5 block w-full" :min="DailyTask::today()"
                                      :value="old('task_date', $date)" required />
                        <p class="{{ $hint }}">Pindah tanggal: task ditaruh di urutan terakhir, kecuali urutan diubah.</p>
                        <x-input-error :messages="$errors->get('task_date')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="outlet_id" value="Outlet" />
                        <x-select-input id="outlet_id" name="outlet_id" class="mt-1.5 block w-full" required>
                            @foreach ($outlets as $o)
                                <option value="{{ $o->id }}" @selected($selectedOutlet === (string) $o->id)>{{ $o->name }} ({{ $o->code }})</option>
                            @endforeach
                        </x-select-input>
                        <p class="{{ $hint }}">Outlet aktif di area sales pada tanggal task.</p>
                        <x-input-error :messages="$errors->get('outlet_id')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0">
                        <x-input-label for="sequence" value="Urutan kunjungan" />
                        <x-text-input id="sequence" name="sequence" type="text" data-min="1" data-max="999" inputmode="numeric" data-angka class="mt-1.5 block w-full"
                                      :value="old('sequence', $task->sequence)" />
                        <x-input-error :messages="$errors->get('sequence')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0 md:col-span-2">
                        <x-input-label for="notes">Catatan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                        <textarea id="notes" name="notes" rows="3" maxlength="500" class="{{ $textarea }}">{{ old('notes', $task->notes) }}</textarea>
                        <p class="{{ $hint }}">Maksimal 500 karakter.</p>
                        <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-3 border-t border-slate-200 px-5 py-4 sm:px-6 md:flex-row md:justify-end dark:border-slate-800">
                    <a href="{{ $backUrl }}" class="{{ $btnOutline }}">Batal</a>
                    <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="submitting">
                        <span x-text="submitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
                    </button>
                </div>
            </section>
        </form>
    </x-page-overlap>
</x-asm-layout>
