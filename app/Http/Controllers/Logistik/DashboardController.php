<?php

namespace App\Http\Controllers\Logistik;

use App\Enums\ProductApprovalStatus;
use App\Enums\RequestStatus;
use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\AttendanceStatusService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beranda Logistik: ringkasan stok semua area aktif, pengajuan yang menunggu / ditolak milik
 * user yang login, dan pengajuan terbaru.
 */
class DashboardController extends Controller
{
    public const RECENT_LIMIT = 6;

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $activeAreaIds = Area::where('is_active', true)->pluck('id')->all();
        $activeProducts = fn () => Product::query()->approved()->active();

        $myStock = StockRequest::query()->where('submitted_by', $user->id);
        $stockCounts = (clone $myStock)->toBase()
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $skuCounts = Product::query()->where('created_by', $user->id)->toBase()
            ->selectRaw('approval_status, COUNT(*) AS total')->groupBy('approval_status')->pluck('total', 'approval_status');

        // Produk aktif dengan stok menipis/habis di salah satu area aktif (status terburuk).
        $products = $activeProducts()->with('stocks:id,product_id,area_id,quantity')
            ->orderBy('name')->get(['id', 'sku', 'name', 'unit', 'unit_content', 'min_stock']);
        $attention = $products
            ->map(fn (Product $p) => ['product' => $p] + $p->stockSummary($activeAreaIds))
            ->filter(fn (array $row) => $row['status'] !== StockStatus::Aman)
            ->sortBy([
                fn (array $a, array $b) => ($a['status'] === StockStatus::Habis ? 0 : 1) <=> ($b['status'] === StockStatus::Habis ? 0 : 1),
                fn (array $a, array $b) => strcasecmp($a['product']->name, $b['product']->name),
            ])
            ->values();

        return view('logistik.dashboard', [
            'greetingName' => filled($user->nickname) ? $user->nickname : $user->name,
            'todayLabel' => CarbonImmutable::now(AttendanceStatusService::TIMEZONE)->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'stats' => [
                'products' => $products->count(),
                'areas' => count($activeAreaIds),
                'attention' => $attention->count(),
                'out' => $attention->filter(fn (array $row) => $row['status'] === StockStatus::Habis)->count(),
                'pending' => (int) ($stockCounts[RequestStatus::Pending->value] ?? 0) + (int) ($skuCounts[ProductApprovalStatus::Pending->value] ?? 0),
                'rejected' => (int) ($stockCounts[RequestStatus::Rejected->value] ?? 0) + (int) ($skuCounts[ProductApprovalStatus::Rejected->value] ?? 0),
            ],
            'attention' => $attention->take(self::RECENT_LIMIT),
            'recent' => (clone $myStock)->with(['product:id,sku,name,unit,unit_content', 'area:id,name'])
                ->latest()->orderByDesc('id')->limit(self::RECENT_LIMIT)->get(),
        ]);
    }
}
