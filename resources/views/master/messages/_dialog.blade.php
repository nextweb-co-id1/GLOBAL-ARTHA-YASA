{{--
    Dialog halaman percakapan (pola sama dengan dialog halaman Pengguna/Approval).
    Mode: 'image' (pratinjau lampiran gambar), 'close' (tandai selesai), 'reopen' (buka kembali).
    Butuh state Alpine induk: dialog, mode, image {url, name}, submitting, close(), trap(), $refs.dialog.
    Butuh: $thread, $listQuery (opsional: filter daftar yang dibawa setelah redirect).
--}}
@php
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogPrimary = $dialogBtn.' bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500';
    $dialogTitle = 'text-lg font-semibold text-slate-900 dark:text-slate-100';
    $dialogDesc = 'mt-2 text-sm text-slate-600 dark:text-slate-400';
@endphp

<div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
    <div x-show="dialog" x-on:click="close()" aria-hidden="true"
         x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/60"></div>

    <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="thread-dialog-title" aria-describedby="thread-dialog-desc"
         x-on:keydown.tab="trap($event)"
         x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
         x-bind:class="mode === 'image' ? 'sm:max-w-3xl' : 'sm:max-w-md'"
         class="relative max-h-[92vh] w-full overflow-y-auto rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">

        {{-- Pratinjau gambar --}}
        <template x-if="mode === 'image'">
            <div>
                <h2 id="thread-dialog-title" class="{{ $dialogTitle }} break-all" x-text="image.name"></h2>
                <p id="thread-dialog-desc" class="sr-only">Pratinjau lampiran gambar.</p>
                <img x-bind:src="image.url" x-bind:alt="'Lampiran ' + image.name"
                     class="mt-4 max-h-[70vh] w-full rounded-lg border border-slate-200 bg-slate-50 object-contain dark:border-slate-800 dark:bg-slate-950">
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}">Tutup</button>
                    <a x-bind:href="image.url + '?unduh=1'" class="{{ $dialogPrimary }}">Unduh</a>
                </div>
            </div>
        </template>

        {{-- Tandai selesai --}}
        <template x-if="mode === 'close'">
            <div>
                <h2 id="thread-dialog-title" class="{{ $dialogTitle }}">Tandai selesai</h2>
                <p id="thread-dialog-desc" class="{{ $dialogDesc }}">Percakapan ini tidak bisa dibalas sampai dibuka kembali.</p>
                <form method="POST" action="{{ route('master.messages.close', [$thread] + ($listQuery ?? [])) }}" x-on:submit="submitting = true"
                      class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    @csrf
                    @method('PATCH')
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" class="{{ $dialogPrimary }}" x-bind:disabled="submitting" x-text="submitting ? 'Memproses...' : 'Ya, tandai selesai'">Ya, tandai selesai</button>
                </form>
            </div>
        </template>

        {{-- Buka kembali --}}
        <template x-if="mode === 'reopen'">
            <div>
                <h2 id="thread-dialog-title" class="{{ $dialogTitle }}">Buka kembali percakapan</h2>
                <p id="thread-dialog-desc" class="{{ $dialogDesc }}">Percakapan bisa dibalas lagi oleh Master dan ASM.</p>
                <form method="POST" action="{{ route('master.messages.reopen', [$thread] + ($listQuery ?? [])) }}" x-on:submit="submitting = true"
                      class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    @csrf
                    @method('PATCH')
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" class="{{ $dialogPrimary }}" x-bind:disabled="submitting" x-text="submitting ? 'Memproses...' : 'Ya, buka kembali'">Ya, buka kembali</button>
                </form>
            </div>
        </template>
    </div>
</div>
