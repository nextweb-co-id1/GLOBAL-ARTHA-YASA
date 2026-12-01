{{-- Alasan & bukti terlambat (detail absensi Sales / ASM). Variabel: $attendance --}}
@if ($attendance->check_in_status === 'terlambat')
    <div class="sm:col-span-2">
        <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Alasan Terlambat</dt>
        <dd class="mt-1 whitespace-pre-line text-sm text-slate-900 dark:text-slate-100">{{ $attendance->late_reason ?: '-' }}</dd>
    </div>
    <div class="sm:col-span-2">
        <dt class="text-xs font-medium text-slate-500 dark:text-slate-400">Bukti Terlambat</dt>
        <dd class="mt-1 text-sm">
            @if ($attendance->late_proof_url)
                @if ($attendance->lateProofIsPdf())
                    <a href="{{ $attendance->late_proof_url }}" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline dark:text-blue-400">Buka bukti (PDF)</a>
                @else
                    <a href="{{ $attendance->late_proof_url }}" target="_blank" rel="noopener" class="inline-block">
                        <img src="{{ $attendance->late_proof_url }}" alt="Bukti terlambat" class="max-h-64 rounded-lg border border-slate-200 object-contain dark:border-slate-800">
                    </a>
                @endif
            @else
                <span class="text-slate-500 dark:text-slate-400">Tidak ada</span>
            @endif
        </dd>
    </div>
@endif
