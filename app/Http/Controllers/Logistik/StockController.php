<?php

namespace App\Http\Controllers\Logistik;

use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Product;
use App\Models\StockRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Stok Produk (Logistik): saldo stok SKU aktif per area. READ-ONLY; perubahan lewat
 * pengajuan Input Stok / Edit Stok (approval Master).
 */
class StockController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $areas = Area::orderBy('name')->get(['id', 'name', 'is_active']);
        $get = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        $filters = [
            'q' => mb_substr($get('q'), 0, 100),
            'area' => ctype_digit($get('area')) && $areas->contains('id', (int) $get('area')) ? $get('area') : '',
            'stock' => in_array($get('stock'), StockStatus::values(), true) ? $get('stock') : '',
        ];
        $areaId = $filters['area'] === '' ? null : (int) $filters['area'];
        $activeAreaIds = $areas->where('is_active', true)->pluck('id')->all();

        $products = Product::query()->approved()->active()
            ->withStockQuantity($areaId)
            ->search($filters['q'])
            ->when($filters['stock'] !== '', fn (Builder $q) => $q->stockStatus($filters['stock'], $areaId))
            ->with('stocks:id,product_id,area_id,quantity')
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Pengajuan menunggu per produk (dan area terpilih), supaya tidak mengajukan dobel.
        $pending = StockRequest::query()->pending()
            ->whereIn('product_id', $products->getCollection()->pluck('id'))
            ->when($areaId !== null, fn (Builder $q) => $q->where('area_id', $areaId))
            ->selectRaw('product_id, COUNT(*) AS total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');

        return view('logistik.stocks.index', [
            'products' => $products,
            'filters' => $filters,
            'areaId' => $areaId,
            'areas' => $areas,
            'activeAreaIds' => $activeAreaIds,
            'pending' => $pending,
            'stats' => [
                'products' => Product::query()->approved()->active()->count(),
                'low' => Product::query()->approved()->active()->lowStock($areaId)->count(),
                'out' => Product::query()->approved()->active()->outOfStock($areaId)->count(),
                'pending' => StockRequest::query()->pending()
                    ->when($areaId !== null, fn (Builder $q) => $q->where('area_id', $areaId))->count(),
            ],
        ]);
    }
}
