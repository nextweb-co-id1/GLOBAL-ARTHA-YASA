@extends('master.reports.pdf.layout')
@section('info')
<div class="info-row"><strong>Jenis:</strong> {{ $kind === 'detail' ? 'Detail Transaksi' : 'Ringkasan per Outlet' }}</div>
<div class="info-row"><strong>Periode:</strong> {{ $filters['label'] }}</div>
@endsection
@section('content')
{{-- Kolom mengikuti ReceivableSummarySheet / ReceivableDetailSheet (Excel). --}}
@if($kind === 'detail')
<table>
<thead><tr><th>Tanggal</th><th>No. Dok</th><th>Jenis</th><th>Area</th><th>Outlet</th><th class="text-right">Nilai</th><th>Dibuat oleh</th><th>Status</th></tr></thead>
<tbody>
@foreach($items as $item)
<tr>
<td class="number">{{ \Carbon\CarbonImmutable::parse($item->date)->format('d/m/Y') }}</td>
<td class="number">{{ $item->number }}</td>
<td>{{ $item->type }}</td>
<td>{{ $item->area ?? '-' }}</td>
<td>{{ $item->outlet_name ?? '-' }}</td>
<td class="text-right number">{{ number_format((int) $item->amount, 0, ',', '.') }}</td>
<td>{{ $item->creator ?? '-' }}</td>
<td>{{ $item->status }}</td>
</tr>
@endforeach
</tbody>
</table>
@else
<table>
<thead><tr><th>Area</th><th>Outlet</th><th class="text-right">Tagihan</th><th class="text-right">Dibayar</th><th class="text-right">Sisa piutang</th><th class="text-right">Umur (hari)</th></tr></thead>
<tbody>
@foreach($items as $item)
<tr>
<td>{{ $item->area ?? '-' }}</td>
<td>{{ $item->name }} · {{ $item->code }}</td>
<td class="text-right number">{{ number_format((int) $item->billed, 0, ',', '.') }}</td>
<td class="text-right number">{{ number_format((int) $item->paid, 0, ',', '.') }}</td>
<td class="text-right number">{{ number_format((int) $item->receivable, 0, ',', '.') }}</td>
<td class="text-right number">{{ $item->age_days ?? '-' }}</td>
</tr>
@endforeach
</tbody>
</table>
@endif
@endsection
