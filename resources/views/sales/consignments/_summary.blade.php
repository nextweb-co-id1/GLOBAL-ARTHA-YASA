{{--
    Ringkasan singkat konsinyasi outlet: sisa titipan & sisa tagihan.
    Variabel: $summary (ConsignmentService::outletSummary).
--}}
@php
    use App\Models\ConsignmentDocument;
@endphp
<dl class="mt-3 grid grid-cols-2 gap-3">
    <div>
        <dt class="text-xs text-slate-500 dark:text-slate-400">Sisa titipan</dt>
        <dd class="text-base font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ number_format($summary['units'], 0, ',', '.') }} unit</dd>
        <dd class="text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::rupiah($summary['value']) }}</dd>
    </div>
    <div>
        <dt class="text-xs text-slate-500 dark:text-slate-400">Sisa tagihan</dt>
        <dd class="text-base font-bold tabular-nums {{ $summary['outstanding'] > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-slate-100' }}">{{ ConsignmentDocument::rupiah($summary['outstanding']) }}</dd>
    </div>
</dl>
