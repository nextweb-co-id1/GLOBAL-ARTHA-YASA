@extends('master.reports.pdf.layout')
@section('info')
<div class="info-row"><strong>Periode:</strong> {{ $filters['label'] }}</div>
@endsection
@section('content')
<table>
<thead><tr><th>Tanggal</th><th>No. Dok</th><th>Jenis</th><th>Outlet</th><th>Produk</th><th class="text-right">Qty</th><th class="text-right">Harga</th><th class="text-right">Subtotal</th></tr></thead>
<tbody>
@foreach($items as $item)
<tr>
<td class="number">{{ $item->document?->document_date?->format('d/m/Y') }}</td>
<td class="number">{{ $item->document?->number }}</td>
<td>{{ $item->document?->type_label }}</td>
<td>{{ $item->document?->outlet?->name ?? '-' }}</td>
<td>{{ Str::limit($item->product?->name ?? '-', 30) }}</td>
<td class="text-right number">{{ (int) $item->quantity }}</td>
<td class="text-right number">{{ number_format((int) $item->unit_price, 0, ',', '.') }}</td>
<td class="text-right number">{{ number_format((int) $item->line_total, 0, ',', '.') }}</td>
</tr>
@endforeach
</tbody>
</table>
@endsection
