<?php

namespace App\Services;

use App\Enums\ProductApprovalStatus;
use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\ConsignmentDocument;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Logistik (role master, READ-ONLY): rekap & riwayat mutasi stok serta pengajuan
 * SKU dari user Logistik. Semua hitungan memakai query agregat + eager load (tanpa N+1).
 *
 * Periode & label memakai aturan yang sama dengan Dashboard (MasterDashboardService::filters).
 * Tanggal di DB (created_at) disimpan UTC; batas periode dihitung per hari Asia/Jakarta.
 *
 * Pengiriman (dokumen alur: "Laporan logistik berupa pengiriman dan input data Stok") = barang keluar
 * dari stok area ke outlet: order terverifikasi & titip konsinyasi tervalidasi, per dokumen (shipments()).
 */
class LogisticsReportService
{
    public const PER_PAGE = 20;

    public const SUBMISSION_LIMIT = 10;

    /** Jenis yang dihitung sebagai stok keluar (nilai absolut). */
    public const OUT_TYPES = [StockMovementType::Order, StockMovementType::KonsinyasiTitip];

    /** Label jenis mutasi di laporan ini: value => label. */
    public const TYPE_LABELS = [
        'stok_masuk' => 'Stok masuk',
        'penyesuaian' => 'Penyesuaian',
        'order' => 'Order',
        'retur' => 'Retur',
        'konsinyasi_titip' => 'Titip konsinyasi',
        'konsinyasi_kembali' => 'Kembali konsinyasi',
    ];

    public function __construct(private MasterDashboardService $dashboard) {}

    // =========================================================================
    // FILTER
    // =========================================================================

    /**
     * Filter header (periode & area, sama dengan Dashboard) + filter riwayat mutasi
     * (q = SKU/nama, jenis, oleh, produk = id produk).
     *
     * @param  array<string, mixed>  $query
     * @param  Collection<int, Area>  $areas  area aktif (pilihan filter)
     * @param  Collection<int, User>  $creators  pilihan "Oleh"
     * @return array<string, mixed>
     */
    public function filters(array $query, Collection $areas, Collection $creators): array
    {
        $filters = $this->dashboard->filters($query, $areas);
        $get = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';

        $type = $get('jenis');
        $user = $get('oleh');
        $product = $get('produk');

        return $filters + [
            'q' => mb_substr($get('q'), 0, 100),
            'type' => array_key_exists($type, self::TYPE_LABELS) ? $type : '',
            'user' => ctype_digit($user) && $creators->contains('id', (int) $user) ? (int) $user : null,
            'product' => ctype_digit($product) ? (int) $product : null,
        ];
    }

    /**
     * User yang pernah membuat mutasi stok (pilihan filter "Oleh").
     *
     * @return Collection<int, User>
     */
    public function creators(): Collection
    {
        return User::withTrashed()
            ->whereIn('id', StockMovement::query()->whereNotNull('created_by')->select('created_by')->distinct())
            ->orderBy('name')
            ->get(['id', 'name', 'role']);
    }

    /**
     * Batas periode dalam UTC (awal hari dari s.d. akhir hari sampai, waktu Jakarta).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function utcRange(Carbon $from, Carbon $to): array
    {
        return [
            $from->copy()->timezone(MasterDashboardService::TIMEZONE)->startOfDay()->utc(),
            $to->copy()->timezone(MasterDashboardService::TIMEZONE)->endOfDay()->utc(),
        ];
    }

    // =========================================================================
    // KARTU STATISTIK + REKAP PER AREA
    // =========================================================================

    /**
     * Statistik kartu dan rekap per area untuk periode & area terpilih.
     *
     * @return array{stats: array<string, int>, areas: Collection<int, array<string, mixed>>, total: array<string, int>}
     */
    public function summary(Carbon $from, Carbon $to, ?int $areaId): array
    {
        $range = self::utcRange($from, $to);
        $perArea = $this->movementTotalsPerArea($range, $areaId);
        $stock = $this->stockPerArea($areaId);

        // Baris rekap: area terpilih, atau semua area aktif + area lain yang punya mutasi.
        $areas = Area::query()
            ->when($areaId !== null,
                fn (Builder $q) => $q->whereKey($areaId),
                fn (Builder $q) => $q->where('is_active', true)->orWhereIn('id', $perArea->keys()))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $rows = $areas->map(function (Area $area) use ($perArea, $stock) {
            $m = $perArea->get($area->id);
            $s = $stock->get($area->id);

            return [
                'area' => $area,
                'in' => (int) ($m->in_qty ?? 0),
                'adjustment' => (int) ($m->adj_qty ?? 0),
                'out' => (int) ($m->out_qty ?? 0),
                'net' => (int) ($m->net_qty ?? 0),
                'stock' => (int) ($s->stock ?? 0),
                'low' => (int) ($s->low ?? 0),
                'empty' => (int) ($s->empty ?? 0),
            ];
        })->values();

        $total = [];
        foreach (['in', 'adjustment', 'out', 'net', 'stock', 'low', 'empty'] as $key) {
            $total[$key] = (int) $rows->sum($key);
        }

        // SKU unik stok masuk tidak bisa dijumlah per area -> satu query terpisah.
        $inSkus = (int) $this->movements($range, $areaId)
            ->where('type', StockMovementType::StokMasuk->value)
            ->distinct()
            ->count('product_id');

        $submissions = $this->submissionCounts($range);

        return [
            'stats' => [
                'in_qty' => (int) $perArea->sum('in_qty'),
                'in_count' => (int) $perArea->sum('in_count'),
                'in_skus' => $inSkus,
                'adj_count' => (int) $perArea->sum('adj_count'),
                'adj_qty' => (int) $perArea->sum('adj_qty'),
                'out_qty' => (int) $perArea->sum('out_qty'),
                'submissions' => array_sum($submissions),
                'approved' => $submissions[ProductApprovalStatus::Approved->value],
                'pending' => $submissions[ProductApprovalStatus::Pending->value],
                'rejected' => $submissions[ProductApprovalStatus::Rejected->value],
            ],
            'areas' => $rows,
            'total' => $total,
        ];
    }

    /**
     * Total mutasi per area dalam satu query.
     *
     * @param  array{0: Carbon, 1: Carbon}  $range
     * @return Collection<int, object>
     */
    private function movementTotalsPerArea(array $range, ?int $areaId): Collection
    {
        $in = $this->quote(StockMovementType::StokMasuk->value);
        $adj = $this->quote(StockMovementType::Penyesuaian->value);
        $out = implode(', ', array_map(fn (StockMovementType $t) => $this->quote($t->value), self::OUT_TYPES));

        return $this->movements($range, $areaId)
            ->selectRaw("area_id,
                SUM(CASE WHEN type = {$in} THEN quantity ELSE 0 END) as in_qty,
                SUM(CASE WHEN type = {$in} THEN 1 ELSE 0 END) as in_count,
                SUM(CASE WHEN type = {$adj} THEN quantity ELSE 0 END) as adj_qty,
                SUM(CASE WHEN type = {$adj} THEN 1 ELSE 0 END) as adj_count,
                SUM(CASE WHEN type IN ({$out}) THEN ABS(quantity) ELSE 0 END) as out_qty,
                SUM(quantity) as net_qty")
            ->groupBy('area_id')
            ->get()
            ->keyBy('area_id');
    }

    /**
     * Stok saat ini, SKU menipis & SKU habis per area (satu query).
     * Stok: semua produk yang belum dihapus. Menipis/habis: SKU aktif (approved + aktif),
     * aturan sama dengan App\Enums\StockStatus (tanpa baris stok = 0 = habis).
     *
     * @return Collection<int, object>
     */
    private function stockPerArea(?int $areaId): Collection
    {
        $qty = 'COALESCE(ps.quantity, 0)';
        $sku = "p.approval_status = '".ProductApprovalStatus::Approved->value."' AND p.is_active = 1";

        return DB::table('areas as a')
            ->crossJoin('products as p')
            ->leftJoin('product_stocks as ps', fn (JoinClause $j) => $j->on('ps.product_id', '=', 'p.id')->on('ps.area_id', '=', 'a.id'))
            ->whereNull('p.deleted_at')
            ->when($areaId !== null, fn (QueryBuilder $q) => $q->where('a.id', $areaId))
            ->selectRaw("a.id as area_id,
                SUM({$qty}) as stock,
                SUM(CASE WHEN {$sku} AND {$qty} > 0 AND {$qty} <= p.min_stock THEN 1 ELSE 0 END) as low,
                SUM(CASE WHEN {$sku} AND {$qty} <= 0 THEN 1 ELSE 0 END) as empty")
            ->groupBy('a.id')
            ->get()
            ->keyBy('area_id');
    }

    /**
     * Mutasi dalam periode (dan area) sebagai query builder dasar.
     *
     * @param  array{0: Carbon, 1: Carbon}  $range
     */
    private function movements(array $range, ?int $areaId): QueryBuilder
    {
        return DB::table('stock_movements')
            ->whereBetween('created_at', $range)
            ->when($areaId !== null, fn (QueryBuilder $q) => $q->where('area_id', $areaId));
    }

    private function quote(string $value): string
    {
        return DB::connection()->getPdo()->quote($value);
    }

    // =========================================================================
    // RIWAYAT MUTASI
    // =========================================================================

    /**
     * Riwayat mutasi (terbaru dulu, paginasi) + jumlah mutasi periode/area tanpa filter kartu.
     *
     * @param  array<string, mixed>  $filters  hasil filters()
     * @return array{items: LengthAwarePaginator, total: int, filtered: bool}
     */
    public function history(array $filters): array
    {
        $range = self::utcRange($filters['from'], $filters['to']);
        $base = fn () => StockMovement::query()
            ->whereBetween('created_at', $range)
            ->when($filters['area'] !== null, fn (Builder $q) => $q->where('area_id', $filters['area']));

        $query = $base()
            ->when($filters['type'] !== '', fn (Builder $q) => $q->where('type', $filters['type']))
            ->when($filters['user'] !== null, fn (Builder $q) => $q->where('created_by', $filters['user']))
            ->when($filters['product'] !== null, fn (Builder $q) => $q->where('product_id', $filters['product']))
            ->when($filters['q'] !== '', fn (Builder $q) => $q->whereIn('product_id',
                Product::withTrashed()->select('id')->where(function (Builder $p) use ($filters) {
                    $like = '%'.addcslashes($filters['q'], '%_\\').'%';
                    $p->where('sku', 'like', $like)->orWhere('name', 'like', $like);
                })));

        $items = $query
            ->with([
                'product' => fn ($q) => $q->select('id', 'sku', 'name', 'deleted_at'),
                'area:id,name',
                'creator:id,name,role',
                // Referensi mutasi -> nomor dokumen untuk link detail master (order / dokumen konsinyasi).
                'reference' => fn (MorphTo $m) => $m->constrain([
                    Order::class => fn ($o) => $o->select('id', 'number'),
                    ConsignmentDocument::class => fn ($d) => $d->select('id', 'number'),
                ]),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $filtered = $filters['type'] !== '' || $filters['user'] !== null || $filters['product'] !== null || $filters['q'] !== '';

        return [
            'items' => $items,
            'total' => $filtered ? $base()->count() : $items->total(),
            'filtered' => $filtered,
        ];
    }

    // =========================================================================
    // PENGAJUAN STOK (input / edit, diputuskan di halaman Approval)
    // =========================================================================

    public const STOCK_REQUEST_PER_PAGE = 15;

    /**
     * Pengajuan stok terbaru di periode (dan area) dengan pagination dan filter tambahan.
     *
     * @param  array<string, mixed>  $filters  hasil stockRequestFilters()
     * @return LengthAwarePaginator
     */
    public function stockRequests(array $filters): LengthAwarePaginator
    {
        $range = self::utcRange($filters['from'], $filters['to']);

        return StockRequest::query()
            ->whereBetween('created_at', $range)
            ->when($filters['area'] !== null, fn (Builder $q) => $q->where('area_id', $filters['area']))
            ->when($filters['sr_status'] !== '', fn (Builder $q) => $q->where('status', $filters['sr_status']))
            ->when($filters['sr_type'] !== '', fn (Builder $q) => $q->where('type', $filters['sr_type']))
            ->with([
                'product' => fn ($q) => $q->select('id', 'sku', 'name', 'unit', 'deleted_at'),
                'area:id,name',
                'submitter:id,name,role',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::STOCK_REQUEST_PER_PAGE, pageName: 'page_sr')
            ->withQueryString();
    }

    /**
     * Filter untuk pengajuan stok.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function stockRequestFilters(array $query): array
    {
        $get = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';

        $status = $get('sr_status');
        $type = $get('sr_type');

        return [
            'sr_status' => in_array($status, \App\Enums\RequestStatus::values()) ? $status : '',
            'sr_type' => in_array($type, \App\Enums\StockRequestType::values()) ? $type : '',
        ];
    }

    // =========================================================================
    // PENGIRIMAN (barang keluar ke outlet, per dokumen)
    // =========================================================================

    public const SHIPMENT_PER_PAGE = 15;

    /**
     * Pengiriman di periode (dan area) dengan pagination: mutasi keluar (order, titip konsinyasi) 
     * dikelompokkan per dokumen sumber, terbaru dulu.
     *
     * @param  array<string, mixed>  $filters  hasil filters()
     * @return LengthAwarePaginator
     */
    public function shipments(array $filters): LengthAwarePaginator
    {
        $range = self::utcRange($filters['from'], $filters['to']);
        $types = array_map(fn (StockMovementType $t) => $t->value, self::OUT_TYPES);
        $base = fn () => $this->movements($range, $filters['area'])
            ->whereIn('type', $types)
            ->whereNotNull('reference_id');

        $groups = $base()
            ->selectRaw('reference_type, reference_id, type, area_id, MAX(created_at) as shipped_at,
                COUNT(DISTINCT product_id) as sku_count, SUM(ABS(quantity)) as qty')
            ->groupBy('reference_type', 'reference_id', 'type', 'area_id')
            ->orderByDesc('shipped_at')
            ->paginate(self::SHIPMENT_PER_PAGE, pageName: 'page_sh')
            ->withQueryString();

        $orders = Order::query()->with('outlet:id,name')
            ->whereIn('id', collect($groups->items())->where('type', StockMovementType::Order->value)->pluck('reference_id'))
            ->get(['id', 'number', 'outlet_id'])->keyBy('id');
        $documents = ConsignmentDocument::query()->with('outlet:id,name')
            ->whereIn('id', collect($groups->items())->where('type', StockMovementType::KonsinyasiTitip->value)->pluck('reference_id'))
            ->get(['id', 'number', 'outlet_id'])->keyBy('id');
        $areaNames = Area::query()->whereIn('id', collect($groups->items())->pluck('area_id')->unique())->pluck('name', 'id');

        $groups->getCollection()->transform(function (object $g) use ($orders, $documents, $areaNames) {
            $isOrder = $g->type === StockMovementType::Order->value;
            $ref = $isOrder ? $orders->get($g->reference_id) : $documents->get($g->reference_id);

            return [
                'date' => Carbon::parse($g->shipped_at, 'UTC')->timezone('Asia/Jakarta'),
                'type' => $g->type,
                'type_label' => $isOrder ? 'Order' : 'Titip konsinyasi',
                'number' => $ref?->number ?? '#'.$g->reference_id,
                'outlet' => $ref?->outlet?->name,
                'area' => $areaNames[$g->area_id] ?? null,
                'sku_count' => (int) $g->sku_count,
                'quantity' => (int) $g->qty,
            ];
        });

        return $groups;
    }

    // =========================================================================
    // PENGAJUAN SKU
    // =========================================================================

    /**
     * Produk buatan user Logistik di periode (terbaru, maks. SUBMISSION_LIMIT).
     * Produk tidak terikat area, jadi filter area tidak berlaku di sini.
     *
     * @return Collection<int, Product>
     */
    public function submissions(Carbon $from, Carbon $to): Collection
    {
        return $this->submissionQuery(self::utcRange($from, $to))
            ->with(['creator:id,name,role', 'approver:id,name,role'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::SUBMISSION_LIMIT)
            ->get();
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}  $range
     * @return array<string, int> status => jumlah
     */
    private function submissionCounts(array $range): array
    {
        $counts = $this->submissionQuery($range)
            ->toBase()
            ->selectRaw('approval_status, COUNT(*) as total')
            ->groupBy('approval_status')
            ->pluck('total', 'approval_status');

        return collect(ProductApprovalStatus::values())
            ->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)])
            ->all();
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}  $range
     */
    private function submissionQuery(array $range): Builder
    {
        return Product::query()
            ->whereBetween('created_at', $range)
            ->whereIn('created_by', User::withTrashed()->where('role', User::ROLE_LOGISTIK)->select('id'));
    }
}
