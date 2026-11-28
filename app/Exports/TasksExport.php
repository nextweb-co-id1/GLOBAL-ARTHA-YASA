<?php

namespace App\Exports;

use App\Models\DailyTask;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Lap. Tugas: satu baris per task kunjungan harian. Query dari FieldReportService::tasks(). */
class TasksExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Tugas';
    }

    public function headings(): array
    {
        return [
            'Tanggal', 'Area', 'Sales', 'Urutan', 'Kode outlet', 'Nama outlet', 'Status', 'Check-in', 'Selesai',
            'Hasil kunjungan', 'Jarak check-in (m)', 'Di luar radius', 'Dibuat oleh', 'Catatan', 'Alasan batal',
        ];
    }

    /** @param  DailyTask  $task */
    public function map($task): array
    {
        $visit = $task->visit;

        return [
            Date::dateTimeToExcel($task->task_date),
            $task->area?->name,
            $task->sales?->name,
            (int) $task->sequence,
            $task->outlet?->code,
            $task->outlet?->name,
            $task->effective_status_label,
            ExportTime::wib($task->checked_in_at ?? $visit?->check_in_at),
            ExportTime::wib($task->completed_at ?? $visit?->check_out_at),
            $visit?->result?->label(),
            $visit?->check_in_distance !== null ? (int) round($visit->check_in_distance) : null,
            $visit ? ($visit->outside_radius ? 'Ya' : 'Tidak') : null,
            $task->creator?->name ?? $task->asm?->name,
            $task->notes,
            $task->cancelled_reason,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => 'dd/mm/yyyy',
            'H' => 'dd/mm/yyyy hh:mm',
            'I' => 'dd/mm/yyyy hh:mm',
            'K' => '#,##0',
        ];
    }
}
