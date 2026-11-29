{{--
    Dialog keputusan approval (pola sama dengan dialog konfirmasi halaman Pengguna).
    Mobile: panel dari bawah. Desktop: di tengah. Fokus dikunci (trap), Escape/overlay/Batal menutup.
    Butuh state Alpine induk: dialog, mode ('approve' | 'reject'), submitting, note, close(), trap().
    Butuh: $handler, $item, $detail (opsional 'approveConfirm': kalimat akibat persetujuan).
    Opsional: $approvalWarning (ConfirmableApproval) -> peringatan + centang konfirmasi wajib.
--}}
@php
    $dialogBtn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $dialogOutline = $dialogBtn.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $dialogApprove = $dialogBtn.' bg-emerald-700 text-white hover:bg-emerald-800 focus-visible:ring-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 dark:focus-visible:ring-emerald-400';
    $dialogDanger = $dialogBtn.' bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500 dark:focus-visible:ring-red-400';
    $params = [$item->type, $item->id];
@endphp

<div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
    <div x-show="dialog" x-on:click="close()" aria-hidden="true"
         x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-slate-900/60"></div>

    <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="decision-dialog-title" aria-describedby="decision-dialog-desc"
         x-on:keydown.tab="trap($event)"
         x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
         class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">

        {{-- Setujui --}}
        <template x-if="mode === 'approve'">
            <div>
                <h2 id="decision-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Setujui pengajuan</h2>
                <p id="decision-dialog-desc" class="mt-2 break-words text-sm text-slate-600 dark:text-slate-400">
                    Setujui {{ mb_strtolower($handler->label()) }}: <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $item->summary }}</span>?
                </p>
                {{-- Akibat persetujuan dari handler (opsional), mis. angka stok akhir. --}}
                @if (filled($detail['approveConfirm'] ?? null))
                    <p class="mt-2 break-words text-sm font-semibold text-slate-900 dark:text-slate-100" data-testid="approve-confirm">{{ $detail['approveConfirm'] }}</p>
                @endif
                <form method="POST" action="{{ route('master.approvals.approve', $params) }}" x-on:submit="submitting = true"
                      x-data="{ confirmed: {{ filled($approvalWarning ?? null) ? 'false' : 'true' }} }">
                    @csrf
                    @if (filled($approvalWarning ?? null))
                        <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200" data-testid="approve-warning">
                            <p class="break-words">{{ $approvalWarning }}</p>
                            <label class="mt-2 flex min-h-[44px] cursor-pointer items-start gap-2 font-semibold sm:min-h-0">
                                <input type="checkbox" name="confirm" value="1" x-model="confirmed" required
                                       class="mt-0.5 size-4 rounded border-amber-400 text-emerald-700 focus:ring-emerald-600 dark:border-amber-700 dark:bg-slate-950">
                                <span>Saya sudah memeriksa dan tetap ingin menerapkan perubahan ini.</span>
                            </label>
                        </div>
                    @endif
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                        <button type="submit" class="{{ $dialogApprove }}" x-bind:disabled="submitting || ! confirmed"
                                x-text="submitting ? 'Memproses...' : 'Ya, setujui'">Ya, setujui</button>
                    </div>
                </form>
            </div>
        </template>

        {{-- Tolak: catatan wajib --}}
        <template x-if="mode === 'reject'">
            <div>
                <h2 id="decision-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Tolak pengajuan</h2>
                <p id="decision-dialog-desc" class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                    Pengajuan dikembalikan ke pengaju untuk direvisi. Tulis alasan penolakan.
                </p>
                <form method="POST" action="{{ route('master.approvals.reject', $params) }}" x-on:submit="submitting = true" class="mt-4">
                    @csrf
                    <label for="reject-note" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan penolakan</label>
                    <textarea id="reject-note" name="note" rows="4" maxlength="1000" x-model="note" required
                              @error('note') aria-invalid="true" aria-describedby="reject-note-error" @enderror
                              class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500"
                              placeholder="Mis. foto produk buram, mohon unggah ulang."></textarea>
                    @error('note')
                        <p id="reject-note-error" class="mt-1.5 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                    @else
                        <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Minimal 5 karakter.</p>
                    @enderror
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" data-dialog-cancel x-on:click="close()" class="{{ $dialogOutline }}" x-bind:disabled="submitting">Batal</button>
                        <button type="submit" class="{{ $dialogDanger }}" x-bind:disabled="submitting || note.trim().length < 5"
                                x-text="submitting ? 'Memproses...' : 'Ya, tolak'">Ya, tolak</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</div>
