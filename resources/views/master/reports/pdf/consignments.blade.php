@extends('master.reports.pdf.layout')
@section('info')
<div class="info-row"><strong>Periode:</strong> {{ $filters['label'] }}</div>
@endsection
@section('content')
<table>
<thead><tr><th>Tanggal</th><th>No. Dok</th><th>Outlet</th><th>Produk</th><th class="text-right">Qty</th><th class="text-right">Harga</th></tr></thead>
<tbody>
@foreach($items as $item)
<tr>
<td class="number">{{ $item->document_created_at }}</td>
<td class="number">{{ $item->document_number }}</td>
<td>{{ $item->outlet_name }}</td>
<td>{{ Str::limit($item->product_name, 30) }}</td>
<td class="text-right number">{{ $item->quantity }}</td>
<td class="text-right number">{{ number_format($item->unit_price, 0, ',', '.') }}</td>
</tr>
@endforeach
</tbody>
</table>
@endsection
