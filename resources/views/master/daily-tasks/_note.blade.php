{{--
    Kolom "Keterangan" Daily Task (master): hasil kunjungan + jarak + "Di luar radius" / "Tanpa titik
    lokasi" (visits._task-visit), alasan batal, atau instruksi ASM. Variabel: $task (dengan visit ringkas).
--}}
@php $hasNotes = filled($task->notes); @endphp
@if ($task->progress === \App\Models\DailyTask::PROGRESS_CANCELLED)
    <p class="truncate" title="{{ $task->cancelled_reason }}">{{ $task->cancelled_reason ? 'Batal: '.$task->cancelled_reason : 'Dibatalkan' }}</p>
@elseif ($task->visit)
    @include('visits._task-visit', ['visit' => $task->visit, 'url' => route('master.visits.show', $task->visit)])
@elseif ($hasNotes)
    <p class="truncate" title="{{ $task->notes }}">{{ $task->notes }}</p>
@else
    <span>-</span>
@endif
