<?php

namespace App\Exports;

use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Map Visit: titik GPS check-in tiap kunjungan + titik outlet, dengan tautan Google Maps
 * (bisa diklik di Excel). Query dari FieldReportService::visitMap().
 */
class VisitMapExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithMapping, WithTitle
{
    /** Kolom berisi tautan Google Maps. */
    private const LINK_COLUMNS = ['J', 'M'];

    public function __construct(private Builder $query) {}

    public static function mapsUrl(?float $lat, ?float $lng): ?string
    {
        return $lat !== null && $lng !== null
            ? 'https://www.google.com/maps?q='.self::coord($lat).','.self::coord($lng)
            : null;
    }

    private static function coord(float $value): string
    {
        return rtrim(rtrim(number_format($value, 7, '.', ''), '0'), '.');
    }

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Map Visit';
    }

    public function headings(): array
    {
        return [
            'Tanggal', 'Check-in', 'Petugas', 'Area', 'Kode outlet', 'Nama outlet', 'Status',
            'Latitude check-in', 'Longitude check-in', 'Peta check-in',
            'Latitude outlet', 'Longitude outlet', 'Peta outlet', 'Jarak (m)', 'Di luar radius',
        ];
    }

    /** @param  Visit  $visit */
    public function map($visit): array
    {
        $outletLat = $visit->outlet?->latitude !== null ? (float) $visit->outlet->latitude : null;
        $outletLng = $visit->outlet?->longitude !== null ? (float) $visit->outlet->longitude : null;

        return [
            ExportTime::wibDate($visit->check_in_at),
            ExportTime::wib($visit->check_in_at),
            $visit->user?->name,
            $visit->area?->name,
            $visit->outlet?->code,
            $visit->outlet?->name,
            $visit->status_label,
            $visit->check_in_latitude,
            $visit->check_in_longitude,
            self::mapsUrl($visit->check_in_latitude, $visit->check_in_longitude),
            $outletLat,
            $outletLng,
            self::mapsUrl($outletLat, $outletLng),
            $visit->check_in_distance !== null ? (int) round($visit->check_in_distance) : null,
            VisitsExport::radiusLabel($visit),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => 'dd/mm/yyyy',
            'B' => 'hh:mm',
            'H' => '0.0000000',
            'I' => '0.0000000',
            'K' => '0.0000000',
            'L' => '0.0000000',
            'N' => '#,##0',
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $last = $sheet->getHighestRow();
                foreach (self::LINK_COLUMNS as $column) {
                    for ($row = 2; $row <= $last; $row++) {
                        $cell = $sheet->getCell($column.$row);
                        $url = (string) $cell->getValue();
                        if (str_starts_with($url, 'https://')) {
                            $cell->getHyperlink()->setUrl($url);
                        }
                    }
                }
            },
        ];
    }
}
