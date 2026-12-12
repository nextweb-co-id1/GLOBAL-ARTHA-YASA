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
<td class="number">{{ $task->task_date?->format('d/m/Y') ?? '-' }}</td>
<td>{{ $task->sales?->name ?? '-' }}</td>
<td>{{ $task->outlet?->name ?? '-' }}</td>
<td>{{ $task->area?->name ?? $task->outlet?->area?->name ?? '-' }}</td>
<td>{{ $task->effective_status_label }}</td>
</tr>
@endforeach
</tbody>
</table>
@endsection
