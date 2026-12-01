{{-- Form ajukan cuti / sakit / izin (Sales). --}}
@php
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $today = \App\Services\AttendanceStatusService::today();
@endphp

<x-sales-layout title="Ajukan Cuti / Sakit / Izin" :breadcrumbs="[
    ['label' => 'Cuti / Sakit / Izin', 'url' => route('sales.leaves.index')],
    ['label' => 'Ajukan'],
]" :flash="false">
    <x-page-header label="KEHADIRAN" title="Ajukan Cuti / Sakit / Izin" subtitle="Pengajuan dikirim ke ASM Anda untuk diputuskan.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.leaves.index')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <form method="POST" action="{{ route('sales.leaves.store') }}" enctype="multipart/form-data" novalidate
              x-data="{ submitting: false, type: @js(old('type', 'izin')), start: @js(old('start_date', $today)), end: @js(old('end_date', $today)) }"
              x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
              class="flex flex-col gap-6">
            @csrf
            <section class="{{ $card }}">
                <div class="grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2">
                    <fieldset class="md:col-span-2">
                        <legend class="text-sm font-medium text-slate-700 dark:text-slate-300">Jenis</legend>
                        <div class="mt-1.5 grid grid-cols-3 gap-2">
                            @foreach ($types as $value => $label)
                                <label class="flex min-h-[44px] cursor-pointer items-center justify-center rounded-lg border px-3 text-sm font-semibold"
                                       x-bind:class="type === @js($value) ? 'border-blue-700 bg-blue-50 text-blue-800 dark:border-blue-500 dark:bg-blue-500/10 dark:text-blue-300' : 'border-slate-300 text-slate-700 dark:border-slate-700 dark:text-slate-300'">
                                    <input type="radio" name="type" value="{{ $value }}" x-model="type" class="sr-only" @checked(old('type', 'izin') === $value)>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('type')" class="mt-1.5" />
                    </fieldset>

                    <div class="min-w-0">
                        <x-input-label for="start_date" value="Tanggal mulai" />
                        <x-text-input id="start_date" name="start_date" type="date" class="mt-1.5 block w-full" x-model="start"
                                      :value="old('start_date', $today)" required />
                        <x-input-error :messages="$errors->get('start_date')" class="mt-1.5" />
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="end_date" value="Tanggal selesai" />
                        <x-text-input id="end_date" name="end_date" type="date" class="mt-1.5 block w-full" x-model="end" x-bind:min="start"
                                      :value="old('end_date', $today)" required />
                        <x-input-error :messages="$errors->get('end_date')" class="mt-1.5" />
                    </div>
                    <p class="{{ $hint }} -mt-3 md:col-span-2">
                        Maksimal {{ $maxDays }} hari per pengajuan.
                        <span x-show="type === 'sakit'">Sakit boleh diajukan mundur sampai {{ $sickBackdate }} hari.</span>
                        <span x-show="type !== 'sakit'">Cuti & izin mulai hari ini atau nanti.</span>
                    </p>

                    <div class="min-w-0 md:col-span-2">
                        <x-input-label for="reason" value="Alasan" />
                        <textarea id="reason" name="reason" rows="3" maxlength="1000" required
                                  class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('reason') }}</textarea>
                        <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
                    </div>

                    <div class="min-w-0 md:col-span-2">
                        <x-input-label for="attachment">Lampiran <span class="font-normal text-slate-500 dark:text-slate-400" x-text="type === 'sakit' ? '(surat dokter / foto, wajib)' : '(opsional)'">(opsional)</span></x-input-label>
                        <input id="attachment" name="attachment" type="file" accept="image/*,application/pdf"
                               class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-blue-800 hover:file:bg-blue-100 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                        <p class="{{ $hint }}">JPG, PNG, WEBP, atau PDF, maks. 5 MB.</p>
                        <x-input-error :messages="$errors->get('attachment')" class="mt-1.5" />
                    </div>
                </div>
            </section>

            <div class="flex flex-col-reverse gap-3 md:flex-row md:justify-end">
                <a href="{{ route('sales.leaves.index') }}" class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 md:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">Batal</a>
                <button type="submit" x-bind:disabled="submitting"
                        class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:opacity-60 md:w-auto dark:bg-blue-600 dark:hover:bg-blue-500">
                    <span x-text="submitting ? 'Mengirim...' : 'Ajukan'">Ajukan</span>
                </button>
            </div>
        </form>
    </x-page-overlap>
</x-sales-layout>
