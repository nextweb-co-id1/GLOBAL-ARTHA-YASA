<?php

namespace App\Http\Controllers\Logistik;

use App\Enums\StockRequestType;

/** Edit Stok: ajukan koreksi stok ke angka baru per produk per area (approval Master). */
class StockEditController extends StockRequestController
{
    protected function type(): StockRequestType
    {
        return StockRequestType::Edit;
    }

    protected function routeName(): string
    {
        return 'logistik.stock-edits';
    }
}
