<?php

namespace App\Http\Controllers\Master;

use App\Enums\ProductApprovalStatus;
use App\Enums\ProductUnit;
use App\Enums\StockStatus;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\ConsignmentDocument;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Services\ProductTrendService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Produk (role master): pantau SKU, penjualan, tren, dan stok per area. READ-ONLY (index & show).
 * SKU & stok diinput Logistik lalu disetujui Master lewat menu Approval.
 *
 * Aturan angka:
 * - Terjual & omzet = order TERVERIFIKASI saja (ProductTrendService::soldQuery, sama dengan dashboard
 *   Master), periode berdasarkan orders.order_date dengan "hari ini" WIB. Konsinyasi tidak dihitung.
 * - Tren = periode terpilih vs periode sebelumnya yang sama panjang.
 * - Stok = saldo product_stocks (diubah hanya lewat StockService), satu area atau total semua area.
 * - Daftar default: SKU yang sudah disetujui (aktif & nonaktif, nonaktif diberi keterangan). SKU menunggu
 *   approval / ditolak tidak bisa dijual sehingga disembunyikan; tampil lewat ?approval=pending|rejected.
 */
class ProductController extends Controller
{
    public const PER_PAGE = 15;

    /** Urutan daftar: value => label. Default "best" (Terlaris). */
    public const SORTS = [
        'best' => 'Terlaris',
        'worst' => 'Paling tidak laku',
        'omzet' => 'Omzet tertinggi',
        'stock_asc' => 'Stok terendah',
        'name' => 'Nama A–Z',
    ];

    public const DEFAULT_SORT = 'best';

    public function __construct(private readonly ProductTrendService $trends)
    {
    }

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $areaId = $filters['area'] === '' ? null : (int) $filters['area'];
        $range = $this->trends->range($filters['periode']);

        $products = $this->listQuery($filters, $areaId, $range)
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Semua area: stok merah bila ada area aktif di bawah minimum -> stok per area (1 query / halaman).
        $activeAreaIds = Area::where('is_active', true)->pluck('id')->all();
        if ($areaId === null) {
            $products->getCollection()->load('stocks:id,product_id,area_id,quantity');
        }

        return view('master.products.index', [
            'products'      => $products,
            'filters'       => $filters,
            'areaId'        => $areaId,
            'range'         => $range,
            'activeAreaIds' => $activeAreaIds,
            'stats'         => $this->stats($areaId, $range),
            'totalProducts' => Product::count(),
            'categories'    => Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'units'         => collect(ProductUnit::cases())->mapWithKeys(fn (ProductUnit $u) => [$u->value => $u->label()]),
            'areaOptions'   => ['' => 'Semua area'] + Area::orderBy('name')->get(['id', 'name', 'is_active'])
                ->mapWithKeys(fn (Area $a) => [(string) $a->id => $a->name.($a->is_active ? '' : ' (nonaktif)')])->all(),
            'sorts'         => self::SORTS,
            'periods'       => ProductTrendService::PERIODS,
        ]);
    }

    public function show(Request $request, Product $product): View
    {
        $filters = $this->filters($request);
        $areaId = $filters['area'] === '' ? null : (int) $filters['area'];
        $range = $this->trends->range($filters['periode']);

        $product->load([
            'stocks:id,product_id,area_id,quantity,updated_at',
            'creator:id,name,username',
            'approver:id,name,username',
        ]);

        // Semua area aktif + area lain yang punya baris stok (mis. area sudah nonaktif).
        $stockByArea = $product->stocks->keyBy('area_id');
        $areas = Area::query()
            ->where('is_active', true)
            ->orWhereIn('id', $stockByArea->keys())
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $stockRows = $areas->map(function (Area $area) use ($stockByArea, $product) {
            $stock = $stockByArea->get($area->id);
            $quantity = (int) ($stock?->quantity ?? 0);

            return [
                'area' => $area,
                'quantity' => $quantity,
                'status' => StockStatus::for($quantity, (int) $product->min_stock),
                'updated_at' => $stock?->updated_at,
            ];
        });

        // Riwayat mutasi + siapa yang mengajukan / menyetujui (dari dokumen asal mutasi).
        $movements = $product->movements()
            ->with([
                'area:id,name',
                'creator:id,name,username',
                'reference' => fn (MorphTo $morph) => $morph->morphWith([
                    StockRequest::class => ['submitter:id,name', 'decider:id,name'],
                    Order::class => ['creator:id,name', 'verifier:id,name'],
                    ConsignmentDocument::class => ['creator:id,name', 'validator:id,name'],
                ]),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (StockMovement $m) => ['movement' => $m] + $this->movementActors($m));

        $sold = $this->trends->sold($range['from'], $range['to'], $areaId);
        $previous = $this->trends->sold($range['prevFrom'], $range['prevTo'], $areaId);

        return view('master.products.show', [
            'product'   => $product,
            'filters'   => $filters,
            'range'     => $range,
            'areaId'    => $areaId,
            'areaOptions' => ['' => 'Semua area'] + Area::orderBy('name')->get(['id', 'name'])
                ->mapWithKeys(fn (Area $a) => [(string) $a->id => $a->name])->all(),
            'periods'   => ProductTrendService::PERIODS,
            // Status total: hanya area aktif yang pernah diberi stok SKU ini.
            'summary'   => $product->stockSummary(Area::where('is_active', true)->whereIn('id', $stockByArea->keys())->pluck('id')->all()),
            'stockRows' => $stockRows,
            'movements' => $movements,
            // Pengajuan stok menunggu approval untuk produk ini, per jenis.
            'pendingStockRequests' => StockRequest::query()->pending()->where('product_id', $product->id)
                ->selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type')->map(fn ($n) => (int) $n),
            'trend'     => ProductTrendService::trend((int) ($sold[$product->id] ?? 0), (int) ($previous[$product->id] ?? 0)),
            'omzet'     => (int) ($this->trends->soldQuery($range['from'], $range['to'], $areaId)
                ->where('oi.product_id', $product->id)->first()?->omzet ?? 0),
            'daily'     => $this->trends->daily($product->id, $range['from'], $range['to'], $areaId),
            'topOutlets' => $this->trends->topOutlets($product->id, $range['from'], $range['to'], $areaId),
            // 10 order terverifikasi terakhir yang berisi produk ini.
            'recentOrders' => OrderItem::query()
                ->where('product_id', $product->id)
                ->whereHas('order', fn (Builder $q) => $q->verified())
                ->with('order:id,number,order_date,outlet_id', 'order.outlet:id,code,name,deleted_at')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->orderByDesc('orders.order_date')
                ->orderByDesc('orders.id')
                ->limit(10)
                ->get(['order_items.*']),
        ]);
    }

    // ------------------------------------------------------------------

    /**
     * Daftar produk + kolom sold_qty, sold_omzet, prev_qty (periode & area) dan stock_qty.
     * Satu query (join subquery agregat), tanpa N+1.
     *
     * @param  array{q: string, periode: string, area: string, category: string, unit: string, sort: string, approval: string}  $filters
     */
    private function listQuery(array $filters, ?int $areaId, array $range): Builder
    {
        $query = Product::query()
            ->withStockQuantity($areaId)
            ->leftJoinSub($this->trends->soldQuery($range['from'], $range['to'], $areaId), 'sold', 'sold.product_id', '=', 'products.id')
            ->leftJoinSub($this->trends->soldQuery($range['prevFrom'], $range['prevTo'], $areaId), 'prev', 'prev.product_id', '=', 'products.id')
            ->selectRaw('COALESCE(sold.qty, 0) as sold_qty, COALESCE(sold.omzet, 0) as sold_omzet, COALESCE(prev.qty, 0) as prev_qty')
            ->when($filters['approval'] === '',
                fn (Builder $q) => $q->approved(),
                fn (Builder $q) => $q->where('products.approval_status', $filters['approval']))
            ->search($filters['q'])
            ->when($filters['category'] !== '', fn (Builder $q) => $q->category($filters['category']))
            ->when($filters['unit'] !== '', fn (Builder $q) => $q->where('products.unit', $filters['unit']));

        $stock = Product::stockExpression($areaId)->getValue($query->getGrammar());

        match ($filters['sort']) {
            'worst' => $query->orderByRaw('COALESCE(sold.qty, 0) ASC'),
            'omzet' => $query->orderByRaw('COALESCE(sold.omzet, 0) DESC')->orderByRaw('COALESCE(sold.qty, 0) DESC'),
            'stock_asc' => $query->orderByRaw("{$stock} ASC"),
            'name' => null,
            default => $query->orderByRaw('COALESCE(sold.qty, 0) DESC')->orderByRaw('COALESCE(sold.omzet, 0) DESC'),
        };

        return $query->orderBy('products.name')->orderBy('products.id');
    }

    /**
     * Kartu ringkasan (mengikuti periode & area).
     *
     * @return array{active: int, inactive: int, pending: int, best: ?array{product: Product, qty: int}, qty: int, omzet: int, unsold: int}
     */
    private function stats(?int $areaId, array $range): array
    {
        $active = fn () => Product::query()->approved()->active();
        $sold = $this->trends->sold($range['from'], $range['to'], $areaId);

        // Terlaris: aturan sama dengan Produk Terlaris dashboard (qty terbanyak, lalu nama).
        $best = Product::withTrashed()
            ->joinSub($this->trends->soldQuery($range['from'], $range['to'], $areaId), 'sold', 'sold.product_id', '=', 'products.id')
            ->orderByDesc('sold.qty')
            ->orderBy('products.name')
            ->first(['products.id', 'products.name', 'products.sku', 'products.unit', 'products.deleted_at', 'sold.qty']);

        return [
            'active'   => $active()->count(),
            'inactive' => Product::query()->approved()->where('is_active', false)->count(),
            'pending'  => Product::query()->where('approval_status', ProductApprovalStatus::Pending->value)->count(),
            'best'     => $best ? ['product' => $best, 'qty' => (int) $best->qty] : null,
            ...$this->trends->totals($range['from'], $range['to'], $areaId),
            'unsold'   => $active()->whereNotIn('id', $sold->filter(fn (int $qty) => $qty > 0)->keys()->all())->count(),
        ];
    }

    /**
     * "Oleh" & "Disetujui oleh" untuk satu mutasi stok, dari dokumen asalnya.
     *
     * @return array{by: ?string, approvedBy: ?string, link: ?string}
     */
    private function movementActors(StockMovement $m): array
    {
        $ref = $m->reference;

        return match (true) {
            $ref instanceof StockRequest => ['by' => $ref->submitter?->name, 'approvedBy' => $ref->decider?->name ?? $m->creator?->name, 'link' => null],
            $ref instanceof Order => ['by' => $ref->creator?->name, 'approvedBy' => $ref->verifier?->name, 'link' => route('master.orders.show', $ref->id)],
            $ref instanceof ConsignmentDocument => ['by' => $ref->creator?->name, 'approvedBy' => $ref->validator?->name, 'link' => null],
            default => ['by' => $m->creator?->name, 'approvedBy' => null, 'link' => null],
        };
    }

    /**
     * Filter tervalidasi. Nilai bukan string (mis. ?q[]=x) atau tidak dikenal diabaikan.
     *
     * @return array{q: string, periode: string, area: string, category: string, unit: string, sort: string, approval: string}
     */
    private function filters(Request $request): array
    {
        $get = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $area = $get('area');
        $periode = $get('periode');
        $sort = $get('sort');
        $unit = $get('unit');
        $approval = $get('approval');

        return [
            'q'        => mb_substr($get('q'), 0, 100),
            'periode'  => array_key_exists($periode, ProductTrendService::PERIODS) ? $periode : ProductTrendService::DEFAULT_PERIOD,
            'area'     => ctype_digit($area) && strlen($area) <= 18 ? $area : '',
            'category' => mb_substr($get('category'), 0, 50),
            'unit'     => in_array($unit, array_column(ProductUnit::cases(), 'value'), true) ? $unit : '',
            'sort'     => array_key_exists($sort, self::SORTS) ? $sort : self::DEFAULT_SORT,
            // Hanya dari link Approval / Laporan Logistik: tampilkan SKU menunggu / ditolak.
            'approval' => in_array($approval, [ProductApprovalStatus::Pending->value, ProductApprovalStatus::Rejected->value], true) ? $approval : '',
        ];
    }
}
