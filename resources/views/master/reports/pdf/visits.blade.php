@extends('master.reports.pdf.layout')
@section('info')
<div class="info-row"><strong>Periode:</strong> {{ $filters['label'] }}</div>
@endsection
@section('content')
<table>
<thead><tr><th>Check-in</th><th>Petugas</th><th>Outlet</th><th>Area</th><th>Status</th><th>Hasil</th></tr></thead>
<tbody>
@foreach($visits as $visit)
<tr>
<td class="number small">{{ $visit->check_in_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }}</td>
<td>{{ $visit->user?->name ?? '-' }}</td>
<td>{{ $visit->outlet?->name ?? '-' }}</td>
<td>{{ $visit->outlet?->area?->name ?? '-' }}</td>
<td class="small">{{ $visit->status->label() }}</td>
<td class="small">{{ $visit->result?->label() ?? '-' }}</td>
</tr>
@endforeach
</tbody>
</table>
@endsection
