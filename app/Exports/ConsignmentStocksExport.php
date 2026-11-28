<?php

namespace App\Exports;

use App\Models\ConsignmentStock;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Lap. Stok "konsinyasi": sisa titipan per outlet & produk saat ini. Query dari FieldReportService::consignmentStocks(). */
class ConsignmentStocksExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Sisa titipan';
    }

    public function headings(): array
    {
        return ['Area', 'Kode outlet', 'Nama outlet', 'SKU', 'Produk', 'Satuan', 'Sisa titipan', 'Harga titip', 'Nilai', 'Titip terakhir'];
    }

    /** @param  ConsignmentStock  $stock */
    public function map($stock): array
    {
        return [
            $stock->outlet?->area?->name,
            $stock->outlet?->code,
            $stock->outlet?->name,
            $stock->product?->sku,
            $stock->product?->name,
            $stock->product?->unit?->label(),
            (int) $stock->quantity,
            (int) $stock->unit_price,
            (int) $stock->value,
            ExportTime::wibDate($stock->last_titip_at),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'G' => '#,##0',
            'H' => RupiahFormat::FORMAT,
            'I' => RupiahFormat::FORMAT,
            'J' => 'dd/mm/yyyy',
        ];
    }
}
