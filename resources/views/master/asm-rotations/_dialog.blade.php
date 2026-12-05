{{--
    Dialog konfirmasi rotasi (Alpine): "Akhiri" (dengan input tanggal selesai) dan "Hapus".
    Mobile: panel muncul dari bawah; desktop: di tengah. Tanpa ikon, tanpa blur.
    Tutup dengan Escape (di elemen induk), klik overlay, atau Batal. Fokus dikunci (trap).

    State induk: dialog, mode ('end' | 'delete'), target {asm, area, status, period, start, endUrl, deleteUrl},
    endDate, submitting, close(), trap(), $refs.dialog (tombol Batal ditandai data-dialog-cancel).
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
                    Akhiri rotasi <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.asm"></span>
                    di area <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.area"></span>?
                    Area ini akan tidak punya ASM setelah tanggal tersebut, kecuali ada rotasi lain.
                </p>

                <div class="mt-4">
                    <x-input-label for="rotation-end-date" value="Tanggal selesai" />
                    <x-text-input id="rotation-end-date" type="date" name="end_date" class="mt-1.5 block w-full" data-dialog-autofocus
                                  x-model="endDate" x-bind:min="target.start" max="{{ \App\Models\AsmAreaRotation::today() }}" required />
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Paling lambat hari ini, tidak sebelum tanggal mulai rotasi.</p>
                </div>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" class="{{ $dialogDanger }}" x-bind:disabled="submitting || ! endDate"
                            x-text="submitting ? 'Memproses...' : 'Ya, akhiri'"></button>
                </div>
            </form>
        </template>

        {{-- Hapus rotasi (soft delete). Pesan menjelaskan dampak sesuai status. --}}
        <template x-if="mode === 'delete'">
            <form method="POST" x-bind:action="target.deleteUrl" x-on:submit="submitting = true">
                @csrf
                @method('DELETE')
                <h2 id="rotation-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Hapus rotasi</h2>
                <div id="rotation-dialog-desc" class="mt-2 space-y-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    <p>
                        Rotasi <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.asm"></span>
                        di area <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.area"></span>
                        (<span x-text="target.period"></span>).
                    </p>
                    <p x-show="target.status === 'selesai'" class="font-medium text-slate-900 dark:text-slate-100">
                        Rotasi ini sudah selesai dan dipakai pada riwayat laporan. Yakin ingin menghapus?
                    </p>
                    <p x-show="target.status === 'berjalan'" class="font-medium text-slate-900 dark:text-slate-100">
                        Rotasi ini sedang berjalan. Jika dihapus, <span x-text="target.asm"></span> langsung tidak bisa
                        melihat data area <span x-text="target.area"></span> lagi. Yakin ingin menghapus?
                    </p>
                    <p x-show="target.status === 'terjadwal'" class="font-medium text-slate-900 dark:text-slate-100">
                        Rotasi ini belum dimulai. Yakin ingin menghapus?
                    </p>
                    <p class="text-xs">Rotasi yang dihapus tidak tampil di daftar dan tidak dipakai untuk akses ASM, tetapi tetap tersimpan di database.</p>
                </div>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" class="{{ $dialogDanger }}" x-bind:disabled="submitting"
                            x-text="submitting ? 'Menghapus...' : 'Ya, hapus'"></button>
                </div>
            </form>
        </template>
    </div>
</div>
