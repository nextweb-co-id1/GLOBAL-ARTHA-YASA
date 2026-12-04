{{--
    Dialog konfirmasi (Alpine) untuk halaman daftar & detail pengguna.
    Mobile: panel muncul dari bawah. Desktop: di tengah. Tanpa ikon, tanpa blur.
    Tutup dengan Escape (di elemen induk), klik overlay, atau tombol Batal. Fokus dikunci (trap).

    Butuh state Alpine di elemen induk: dialog, mode ('status' | 'delete'), target, submitting,
    close(), trap(), dan $refs.dialog (tombol Batal ditandai data-dialog-cancel).
    target: { name, username, statusUrl, deleteUrl, active, activeSales, salesCount }
--}}
@php
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogDanger = 'bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500 dark:focus-visible:ring-red-400';
    $dialogPrimary = 'bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500';
    $dialogNotice = 'mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300';
@endphp

<div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
    <div x-show="dialog" x-on:click="close()" aria-hidden="true"
         x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/60"></div>

    <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-desc"
         x-on:keydown.tab="trap($event)"
         x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
         class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">

        {{-- Ubah status --}}
        <template x-if="mode === 'status'">
            <div>
                <h2 id="confirm-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100"
                    x-text="target.active ? 'Nonaktifkan akun' : 'Aktifkan akun'"></h2>
                <p id="confirm-dialog-desc" class="mt-2 text-sm text-slate-600 dark:text-slate-400"
                   x-text="target.active
                       ? `${target.name} (${target.username}) tidak akan bisa masuk ke aplikasi sampai diaktifkan kembali.`
                       : `${target.name} (${target.username}) akan bisa masuk ke aplikasi lagi.`"></p>

                <p x-show="target.active && target.activeSales > 0" role="alert" class="{{ $dialogNotice }}"
                   x-text="`ASM ini membawahi ${target.activeSales} sales aktif.`"></p>

                <form method="POST" x-bind:action="target.statusUrl" x-on:submit="submitting = true"
                      class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    @csrf
                    @method('PATCH')
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" x-bind:disabled="submitting"
                            x-bind:class="target.active ? @js($dialogDanger) : @js($dialogPrimary)"
                            class="{{ $dialogBtn }}"
                            x-text="submitting ? 'Memproses...' : (target.active ? 'Ya, nonaktifkan' : 'Ya, aktifkan')"></button>
                </form>
            </div>
        </template>

        {{-- Hapus (soft delete) --}}
        <template x-if="mode === 'delete'">
            <div>
                <h2 id="confirm-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Hapus akun</h2>
                <p id="confirm-dialog-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    Hapus akun <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.username"></span>?
                    Akun tidak akan muncul lagi di daftar dan tidak bisa login. Riwayat datanya tetap tersimpan.
                </p>

                <p x-show="target.salesCount > 0" role="alert" class="{{ $dialogNotice }}"
                   x-text="`ASM ini masih membawahi ${target.salesCount} sales. Pindahkan sales-nya dulu.`"></p>

                <form method="POST" x-bind:action="target.deleteUrl" x-on:submit="submitting = true"
                      class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    @csrf
                    @method('DELETE')
                    <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                    <button type="submit" x-bind:disabled="submitting || target.salesCount > 0"
                            class="{{ $dialogBtn }} {{ $dialogDanger }}"
                            x-text="submitting ? 'Menghapus...' : 'Ya, hapus'"></button>
                </form>
            </div>
        </template>

        {{-- Reset password --}}
        <template x-if="mode === 'reset'">
            <div>
                <h2 id="confirm-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Reset password</h2>
                <p id="confirm-dialog-desc" class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                    Masukkan password baru untuk akun <span class="font-semibold text-slate-900 dark:text-slate-100" x-text="target.username"></span>.
                </p>

                <form method="POST" x-bind:action="target.resetUrl" x-on:submit="submitting = true"
                      class="mt-4">
                    @csrf
                    
                    {{-- Password baru --}}
                    <div>
                        <label for="reset-password" class="block text-sm font-medium text-slate-900 dark:text-slate-100">
                            Password baru
                        </label>
                        <input type="password" 
                               id="reset-password" 
                               name="password" 
                               required 
                               minlength="8"
                               class="mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500"
                               placeholder="Minimal 8 karakter"
                               x-bind:disabled="submitting">
                        <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Minimal 8 karakter. Pengguna harus mengganti password saat login pertama kali.</p>
                    </div>

                    {{-- Buttons --}}
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                        <button type="submit" x-bind:disabled="submitting"
                                class="{{ $dialogBtn }} {{ $dialogPrimary }}"
                                x-text="submitting ? 'Mereset...' : 'Reset password'"></button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</div>
