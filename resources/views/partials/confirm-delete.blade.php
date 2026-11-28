{{--
    Tombol + dialog konfirmasi hapus/batal (Alpine, mandiri). Gaya sama dengan dialog master:
    mobile muncul dari bawah, desktop di tengah. Escape / klik overlay / Batal = tutup.
    Variabel: $action (URL DELETE), $button (teks tombol pemicu), $title, $message, $confirm (teks tombol ya).
--}}
@php
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
@endphp

<div x-data="{ open: false, submitting: false }" x-on:keydown.escape.window="open = false" class="contents">
    <button type="button" x-on:click="open = true; $nextTick(() => $refs.cancel.focus())"
            class="{{ $dialogBtn }} w-full border border-red-300 bg-white text-red-700 hover:bg-red-50 focus-visible:ring-red-600 sm:w-auto dark:border-red-900 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950">
        {{ $button }}
    </button>

    <template x-teleport="body">
        <div x-cloak x-show="open" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
            <div x-on:click="open = false" aria-hidden="true" class="absolute inset-0 bg-slate-900/60"></div>
            <div role="dialog" aria-modal="true" aria-labelledby="confirm-delete-title"
                 class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
                <h2 id="confirm-delete-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $title }}</h2>
                <p class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">{{ $message }}</p>
                <form method="POST" action="{{ $action }}" x-on:submit="submitting = true"
                      class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    @csrf
                    @method('DELETE')
                    <button type="button" x-ref="cancel" x-on:click="open = false" x-bind:disabled="submitting"
                            class="{{ $dialogBtn }} border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">Batal</button>
                    <button type="submit" x-bind:disabled="submitting"
                            class="{{ $dialogBtn }} bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500"
                            x-text="submitting ? 'Memproses...' : @js($confirm)">{{ $confirm }}</button>
                </form>
            </div>
        </div>
    </template>
</div>
