{{--
    Panel verifikasi absensi Sales oleh ASM atasannya (jenis "absen" di Approval ASM).
    Di-include di asm/attendances/show; tidak tampil untuk absensi milik ASM sendiri.
    Variabel: $attendance (Attendance dengan relasi user)
--}}
@php
    use App\Http\Controllers\Asm\SalesAttendanceVerificationController as Verification;
    use App\Models\ApprovalLog;

    $canVerify = Verification::canVerify(auth()->user(), $attendance);
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btn = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $verifiedNote = $canVerify && $attendance->verified_at
        ? ApprovalLog::query()->where('type', Verification::LOG_TYPE)
            ->where('subject_type', $attendance->getMorphClass())->where('subject_id', $attendance->id)
            ->latest('created_at')->value('note')
        : null;
    $query = request()->query('from') === 'approval' ? ['from' => 'approval'] : [];
@endphp

@if ($canVerify)
    <section aria-labelledby="verification-title" class="{{ $card }}">
        <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <h2 id="verification-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Verifikasi ASM</h2>
        </div>
        <div class="p-5">
            @if ($attendance->verified_at)
                <p class="text-sm font-semibold text-emerald-700 dark:text-emerald-400">Terverifikasi</p>
                <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">
                    oleh {{ $attendance->verifier?->name ?? '-' }} ·
                    {{ $attendance->verified_at->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMMM YYYY, HH.mm') }} WIB
                </p>
                @if ($verifiedNote)
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Catatan: {{ $verifiedNote }}</p>
                @endif
            @elseif (! $attendance->check_in_at)
                <p class="text-sm text-slate-600 dark:text-slate-400">Belum ada absen masuk, belum bisa diverifikasi.</p>
            @else
                <form method="POST" action="{{ route('asm.sales-attendances.verify', ['attendance' => $attendance->id] + $query) }}"
                      x-data="{ submitting: false }" x-on:submit="submitting = true" class="space-y-3">
                    @csrf
                    <p class="text-sm text-slate-700 dark:text-slate-300">
                        Periksa foto, lokasi, dan jam absen di atas. Verifikasi menandai absensi ini sudah dicek ASM.
                        @unless ($attendance->check_out_at)
                            <span class="font-semibold text-amber-700 dark:text-amber-400">Sales belum absen pulang.</span>
                        @endunless
                    </p>
                    <div>
                        <label for="verification-note" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan (opsional)</label>
                        <textarea id="verification-note" name="note" rows="2" maxlength="500"
                                  class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">{{ old('note') }}</textarea>
                        @error('note')
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" x-bind:disabled="submitting"
                            class="{{ $btn }} w-full bg-emerald-700 text-white hover:bg-emerald-800 focus-visible:ring-emerald-600 sm:w-auto dark:bg-emerald-600 dark:hover:bg-emerald-500">
                        Verifikasi absensi
                    </button>
                </form>
            @endif
        </div>
    </section>
@endif
