@extends('master.reports.pdf.layout')
@section('info')
<div class="info-row"><strong>Jenis:</strong> {{ $kind === 'konsinyasi' ? 'Stok Konsinyasi' : 'Stok Gudang' }}</div>
@endsection
@section('content')
<table>
<thead><tr><th>SKU</th><th>Produk</th><th>{{ $kind === 'konsinyasi' ? 'Outlet' : 'Area' }}</th><th class="text-right">Qty</th></tr></thead>
<tbody>
@foreach($stocks as $stock)
{{-- Gudang: baris Product + alias area_name/stock_qty. Konsinyasi: model ConsignmentStock + relasi outlet/product. --}}
@php
    $isOutlet = $kind === 'konsinyasi';
    $sku = $isOutlet ? $stock->product?->sku : $stock->sku;
    $productName = $isOutlet ? $stock->product?->name : $stock->name;
    $place = $isOutlet ? $stock->outlet?->name : $stock->area_name;
    $qty = (int) ($isOutlet ? $stock->quantity : $stock->stock_qty);
@endphp
<tr>
<td class="number small">{{ $sku ?? '-' }}</td>
<td>{{ Str::limit($productName ?? '-', 35) }}</td>
<td>{{ $place ?? '-' }}</td>
<td class="text-right number">{{ $qty }}</td>
</tr>
@endforeach
</tbody>
</table>
@endsection
