{{--
    Panel keputusan ASM atas dokumen/pembayaran konsinyasi buatan Sales (validasi / tolak) + riwayat.
    Dipakai asm/sales-consignments/show & payment (di bawah partial detail bersama).

    Variabel:
      $pending      : bool, masih menunggu validasi
      $subjectLabel : mis. "titip", "retur", "pembayaran"
      $number       : nomor dokumen
      $effect       : teks efek bila divalidasi
      $validateUrl  : URL POST validasi;  $rejectUrl: URL POST tolak (field "note")
      $logs         : Collection<ApprovalLog>
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $time = fn ($t) => $t?->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm');
@endphp

<div class="mt-4 space-y-4">
    @if ($pending)
        <section aria-labelledby="decision-title" class="{{ $card }}" x-data="{ submitting: false, note: @js(old('note', '')) }">
            <div class="border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                <h2 id="decision-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Keputusan ASM</h2>
                <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{{ ucfirst($subjectLabel) }} <span class="font-semibold">{{ $number }}</span> dibuat Sales dan menunggu validasi Anda.</p>
            </div>
            <div class="grid gap-4 p-4 sm:p-5 lg:grid-cols-2">
                <form method="POST" action="{{ $validateUrl }}" x-on:submit="submitting = true" class="space-y-3">
                    @csrf
                    <p class="text-sm text-slate-700 dark:text-slate-300">{{ $effect }}</p>
                    <button type="submit" x-bind:disabled="submitting"
                            class="{{ $btn }} w-full bg-emerald-700 text-white hover:bg-emerald-800 focus-visible:ring-emerald-600 sm:w-auto dark:bg-emerald-600 dark:hover:bg-emerald-500">
                        Validasi {{ $subjectLabel }}
                    </button>
                </form>
                <form method="POST" action="{{ $rejectUrl }}" x-on:submit="submitting = true" class="space-y-3">
                    @csrf
                    <div>
                        <label for="decision-note" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Alasan penolakan <span class="text-red-600">*</span></label>
                        <textarea id="decision-note" name="note" rows="3" maxlength="500" required x-model="note"
                                  placeholder="Mis. jumlah tidak sesuai nota"
                                  class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder-slate-400"></textarea>
                        @error('note')
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" x-bind:disabled="submitting || ! note.trim()"
                            class="{{ $btn }} w-full bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 sm:w-auto dark:bg-red-600 dark:hover:bg-red-500">
                        Tolak {{ $subjectLabel }}
                    </button>
                </form>
            </div>
        </section>
    @endif

    @if ($logs->isNotEmpty())
        <section aria-labelledby="decision-log-title" class="{{ $card }}">
            <h2 id="decision-log-title" class="border-b border-slate-200 px-4 py-3 text-base font-semibold text-slate-900 sm:px-5 dark:border-slate-800 dark:text-slate-100">Riwayat Keputusan</h2>
            <ol class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($logs as $log)
                    <li class="px-4 py-3 text-sm sm:px-5">
                        <span @class(['font-semibold', 'text-emerald-700 dark:text-emerald-400' => $log->action === 'approved', 'text-red-700 dark:text-red-400' => $log->action === 'rejected'])>{{ $log->action === 'approved' ? 'Divalidasi' : $log->actionLabel() }}</span>
                        <span class="text-slate-700 dark:text-slate-300">oleh {{ $log->actor?->name ?? '-' }} · {{ $time($log->created_at) }}</span>
                        @if ($log->note)<p class="text-slate-500 dark:text-slate-400">{{ $log->note }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
