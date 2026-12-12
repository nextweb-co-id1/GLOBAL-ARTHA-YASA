@extends('master.reports.pdf.layout')
@section('info')
<div class="info-row"><strong>Periode:</strong> {{ $filters['label'] }}</div>
@endsection
@section('content')
<table>
<thead><tr><th>Tanggal</th><th>Sales</th><th>Outlet</th><th>Area</th><th>Status</th></tr></thead>
<tbody>
@foreach($tasks as $task)
<tr>
<td class="number">{{ $task->scheduled_date->format('d/m/Y') }}</td>
<td>{{ $task->user?->name ?? '-' }}</td>
<td>{{ $task->outlet?->name ?? '-' }}</td>
<td>{{ $task->outlet?->area?->name ?? '-' }}</td>
<td>{{ $task->status->label() }}</td>
</tr>
@endforeach
</tbody>
</table>
@endsection
