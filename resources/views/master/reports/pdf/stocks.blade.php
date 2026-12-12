@extends('master.reports.pdf.layout')
@section('info')
<div class="info-row"><strong>Jenis:</strong> {{ $kind === 'konsinyasi' ? 'Stok Konsinyasi' : 'Stok Gudang' }}</div>
@endsection
@section('content')
<table>
<thead><tr><th>SKU</th><th>Produk</th><th>{{ $kind === 'konsinyasi' ? 'Outlet' : 'Area' }}</th><th class="text-right">Qty</th></tr></thead>
<tbody>
@foreach($stocks as $stock)
<tr>
<td class="number small">{{ $stock->product_sku ?? '-' }}</td>
<td>{{ Str::limit($stock->product_name ?? '-', 35) }}</td>
<td>{{ $stock->area_name ?? $stock->outlet_name ?? '-' }}</td>
<td class="text-right number">{{ $stock->quantity ?? 0 }}</td>
</tr>
@endforeach
</tbody>
</table>
@endsection
