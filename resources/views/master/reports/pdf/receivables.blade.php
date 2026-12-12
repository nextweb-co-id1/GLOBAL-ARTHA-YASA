@extends('master.reports.pdf.layout')
@section('info')
<div class="info-row"><strong>Jenis:</strong> {{ $kind === 'detail' ? 'Detail Transaksi' : 'Ringkasan per Outlet' }}</div>
<div class="info-row"><strong>Periode:</strong> {{ $filters['label'] }}</div>
@endsection
@section('content')
<table>
<thead><tr><th>Outlet</th><th class="text-right">Piutang</th><th class="text-right">Bayar</th><th class="text-right">Sisa</th></tr></thead>
<tbody>
@foreach($items as $item)
<tr>
<td>{{ $item->outlet_name ?? $item->name ?? '-' }}</td>
<td class="text-right number">{{ number_format($item->total_receivable ?? $item->piutang ?? 0, 0, ',', '.') }}</td>
<td class="text-right number">{{ number_format($item->total_paid ?? $item->bayar ?? 0, 0, ',', '.') }}</td>
<td class="text-right number">{{ number_format($item->balance ?? $item->sisa ?? 0, 0, ',', '.') }}</td>
</tr>
@endforeach
</tbody>
</table>
@endsection
