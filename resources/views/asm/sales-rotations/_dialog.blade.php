{{--
    Dialog konfirmasi rotasi sales (Alpine): "Akhiri" (tanggal selesai = hari ini) dan "Hapus".
    Satu komponen dialog untuk kedua aksi, sama dengan dialog Rotasi Area ASM master.
    Mobile: panel muncul dari bawah; desktop: di tengah. Tutup dengan Escape, klik overlay, atau Batal.

    State induk: dialog, mode ('end' | 'delete'), target {sales, area, start, endUrl, deleteUrl},
    submitting, close(), trap(), $refs.dialog.
--}}
@php
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogDanger = $dialogBtn.' bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500 dark:focus-visible:ring-red-400';
@endphp

<div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
    <div x-show="dialog" x-on:click="close()" aria-hidden="true"
         x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/60"></div>

    <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="rotation-dialog-title" aria-describedby="rotation-dialog-desc"
         x-on:keydown.tab="trap($event)"
         x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
         class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">

        {{-- Akhiri rotasi berjalan --}}
        <template x-if="mode === 'end'">
            <form method="POST" x-bind:action="target.endUrl" x-on:submit="submitting = true">
                @csrf
                @method('PATCH')
                <h2 id="rotation-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Akhiri rotasi</h2>
                <p id="rotation-dialog-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    Akhiri rotasi <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.sales"></span>
                    di area <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.area"></span>?
                    Sales ini langsung dihitung tanpa area, kecuali punya rotasi lain.
                </p>

                {{-- Tanggal selesai selalu hari ini (WIB); server memakai hari ini bila end_date tidak dikirim. --}}
                <dl class="mt-4 flex justify-between gap-4 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm dark:border-slate-800 dark:bg-slate-800/50">
                    <dt class="text-slate-500 dark:text-slate-400">Tanggal selesai</dt>
                    <dd class="font-semibold text-slate-900 dark:text-slate-100">{{ \App\Models\SalesAreaRotation::formatDate(\Carbon\CarbonImmutable::parse(\App\Models\SalesAreaRotation::today())) }} (hari ini)</dd>
                </dl>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" class="{{ $dialogDanger }}" x-bind:disabled="submitting"
                            x-text="submitting ? 'Memproses...' : 'Ya, akhiri'"></button>
                </div>
            </form>
        </template>

        {{-- Hapus rotasi terjadwal --}}
        <template x-if="mode === 'delete'">
            <form method="POST" x-bind:action="target.deleteUrl" x-on:submit="submitting = true">
                @csrf
                @method('DELETE')
                <h2 id="rotation-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Hapus rotasi</h2>
                <p id="rotation-dialog-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    Hapus rotasi terjadwal <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.sales"></span>
                    di area <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.area"></span>?
                    Rotasi ini belum dimulai dan akan dihapus permanen.
                </p>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" class="{{ $dialogDanger }}" x-bind:disabled="submitting"
                            x-text="submitting ? 'Menghapus...' : 'Ya, hapus'"></button>
                </div>
            </form>
        </template>
    </div>
</div>
