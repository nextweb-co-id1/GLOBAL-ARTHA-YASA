<?php

namespace App\Exports;

use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Lap. Visit: satu baris per kunjungan. Query dari FieldReportService::visits(). */
class VisitsExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Visit';
    }

    public function headings(): array
    {
        return [
            'Tanggal', 'Check-in', 'Check-out', 'Durasi (menit)', 'Petugas', 'Role', 'Area', 'Kode outlet', 'Nama outlet',
            'Status', 'Hasil', 'Jumlah order', 'Jarak check-in (m)', 'Di luar radius', 'Akurasi GPS (m)',
            'Latitude check-in', 'Longitude check-in', 'Dari jadwal', 'Catatan', 'Alasan batal',
        ];
    }

    /** "Ya" / "Tidak" / "Outlet belum ada titik". */
    public static function radiusLabel(Visit $visit): string
    {
        return $visit->no_outlet_location ? 'Outlet belum ada titik' : ($visit->outside_radius ? 'Ya' : 'Tidak');
    }

    /** @param  Visit  $visit */
    public function map($visit): array
    {
        $minutes = $visit->check_in_at && $visit->check_out_at
            ? (int) floor(max(0, $visit->check_out_at->getTimestamp() - $visit->check_in_at->getTimestamp()) / 60)
            : null;

        return [
            ExportTime::wibDate($visit->check_in_at),
            ExportTime::wib($visit->check_in_at),
            ExportTime::wib($visit->check_out_at),
            $minutes,
            $visit->user?->name,
            $visit->user?->roleLabel(),
            $visit->area?->name,
            $visit->outlet?->code,
            $visit->outlet?->name,
            $visit->status_label,
            $visit->result?->label(),
            (int) $visit->orders_count,
            $visit->check_in_distance !== null ? (int) round($visit->check_in_distance) : null,
            self::radiusLabel($visit),
            $visit->check_in_accuracy !== null ? (int) round($visit->check_in_accuracy) : null,
            $visit->check_in_latitude,
            $visit->check_in_longitude,
            $visit->daily_task_id ? 'Ya' : 'Tidak',
            $visit->notes,
            $visit->cancel_reason,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => 'dd/mm/yyyy',
            'B' => 'hh:mm',
            'C' => 'hh:mm',
            'D' => '#,##0',
            'L' => '#,##0',
            'M' => '#,##0',
            'O' => '#,##0',
            'P' => '0.0000000',
            'Q' => '0.0000000',
        ];
    }
}
