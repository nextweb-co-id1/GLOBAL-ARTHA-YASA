<?php

namespace App\Http\Controllers\Logistik;

use App\Enums\StockRequestType;

/** Input Stok: ajukan tambahan stok masuk per produk per area (approval Master). */
class StockInputController extends StockRequestController
{
    protected function type(): StockRequestType
    {
        return StockRequestType::Input;
    }

    protected function routeName(): string
    {
        return 'logistik.stock-inputs';
    }
}
