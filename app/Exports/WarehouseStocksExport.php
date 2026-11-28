<?php

namespace App\Exports;

use App\Enums\StockStatus;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Lap. Stok "gudang": stok produk per area saat ini. Query dari FieldReportService::warehouseStocks(). */
class WarehouseStocksExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Stok gudang';
    }

    public function headings(): array
    {
        return ['Area', 'SKU', 'Produk', 'Kategori', 'Satuan', 'Stok', 'Stok minimum', 'Status', 'Terakhir berubah'];
    }

    /** @param  Product  $row  dengan kolom tambahan area_name, stock_qty, stock_updated_at */
    public function map($row): array
    {
        $qty = (int) $row->stock_qty;
        $min = (int) $row->min_stock;
        $updated = $row->stock_updated_at ? CarbonImmutable::parse((string) $row->stock_updated_at, 'UTC') : null;

        return [
            $row->area_name,
            $row->sku,
            $row->name,
            $row->category,
            $row->unit?->label(),
            $qty,
            $min,
            StockStatus::for($qty, $min)->label(),
            ExportTime::wib($updated),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'F' => '#,##0',
            'G' => '#,##0',
            'I' => 'dd/mm/yyyy hh:mm',
        ];
    }
}
