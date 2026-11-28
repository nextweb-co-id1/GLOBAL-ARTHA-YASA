<?php

namespace App\Services;

use App\Enums\DailyTaskStatus;
use App\Enums\VisitStatus;
use App\Models\Area;
use App\Models\ConsignmentStock;
use App\Models\DailyTask;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use App\Support\ReportScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lap. Tugas, Lap. Visit, Map Visit, dan Lap. Stok (Export Laporan master & Export Laporan Area ASM).
 *
 * - Tugas    : task kunjungan harian (daily_tasks) di periode task_date; status efektif (termasuk terlewat).
 * - Visit    : kunjungan (visits) dengan check-in di periode (tanggal WIB; check_in_at disimpan UTC).
 * - Map Visit: kunjungan yang punya titik GPS check-in, dengan koordinat outlet & tautan Google Maps.
 * - Stok     : "gudang" = saldo product_stocks per produk (aktif & disetujui) per area aktif, saat ini;
 *              "konsinyasi" = sisa titipan (consignment_stocks > 0) per outlet, saat ini.
 *
 * Semua dibatasi area efektif (App\Support\ReportScope): area terpilih atau seluruh scope ASM.
 */
class FieldReportService
{
    public const STOCK_KINDS = [
        'gudang' => 'Stok gudang per area',
        'konsinyasi' => 'Sisa titipan di outlet',
    ];

    public function __construct(private MasterDashboardService $dashboard) {}

    /**
     * Filter bersama: periode, area, petugas (sales/ASM), status (divalidasi per laporan), jenis stok.
     *
     * @param  array<string, mixed>  $query
     * @param  list<int>|null  $scope  area yang boleh dilihat (null = semua)
     * @return array<string, mixed>
     */
    public function filters(array $query, ?array $scope = null): array
    {
        $get = fn (string $key) => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $areas = $this->areas($scope);
        $kind = $get('jenis');

        return $this->dashboard->filters($query, $areas) + ReportScope::keys($scope, $areas) + [
            'user' => ctype_digit($get('petugas')) ? (int) $get('petugas') : null,
            'status' => $get('status'),
            'kind' => array_key_exists($kind, self::STOCK_KINDS) ? $kind : 'gudang',
        ];
    }

    // ------------------------------------------------------------------
    // Lap. Tugas
    // ------------------------------------------------------------------

    /** @param  array<string, mixed>  $filters */
    public function tasks(array $filters): Builder
    {
        $status = in_array($filters['status'], DailyTaskStatus::values(), true) ? $filters['status'] : null;

        return DailyTask::query()
            ->whereBetween('daily_tasks.task_date', [$filters['from']->toDateString(), $filters['to']->toDateString()])
            ->tap(fn (Builder $q) => ReportScope::apply($q, 'daily_tasks.area_id', $filters))
            ->when($filters['user'] !== null, fn (Builder $q) => $q->where('daily_tasks.sales_id', $filters['user']))
            ->when($status !== null, fn (Builder $q) => $q->effectiveStatus($status))
            ->with([
                'area:id,name',
                'outlet:id,code,name,deleted_at',
                'sales:id,name,role,deleted_at',
                'asm:id,name,deleted_at',
                'creator:id,name,deleted_at',
                Visit::SUMMARY_COLUMNS,
            ])
            ->orderBy('daily_tasks.task_date')
            ->orderBy('daily_tasks.sales_id')
            ->orderBy('daily_tasks.sequence')
            ->orderBy('daily_tasks.id');
    }

    /** @param  array<string, mixed>  $filters */
    public function tasksFilename(array $filters): string
    {
        return 'lap-tugas-'.$filters['dari'].'_'.$filters['sampai'].'.xlsx';
    }

    // ------------------------------------------------------------------
    // Lap. Visit & Map Visit
    // ------------------------------------------------------------------

    /** @param  array<string, mixed>  $filters */
    public function visits(array $filters): Builder
    {
        $start = CarbonImmutable::parse($filters['from']->toDateString(), Visit::TIMEZONE)->startOfDay()->utc();
        $end = CarbonImmutable::parse($filters['to']->toDateString(), Visit::TIMEZONE)->addDay()->startOfDay()->utc();
        $status = in_array($filters['status'], VisitStatus::values(), true) ? $filters['status'] : null;

        return Visit::query()
            ->where('visits.check_in_at', '>=', $start->toDateTimeString())
            ->where('visits.check_in_at', '<', $end->toDateTimeString())
            ->tap(fn (Builder $q) => ReportScope::apply($q, 'visits.area_id', $filters))
            ->when($filters['user'] !== null, fn (Builder $q) => $q->where('visits.user_id', $filters['user']))
            ->when($status !== null, fn (Builder $q) => $q->where('visits.status', $status))
            ->with([
                'area:id,name',
                'outlet:id,code,name,latitude,longitude,deleted_at',
                'user:id,name,role,deleted_at',
            ])
            ->withCount('orders')
            ->orderBy('visits.check_in_at')
            ->orderBy('visits.id');
    }

    /** Kunjungan dengan titik GPS check-in. @param  array<string, mixed>  $filters */
    public function visitMap(array $filters): Builder
    {
        return $this->visits($filters)
            ->whereNotNull('visits.check_in_latitude')
            ->whereNotNull('visits.check_in_longitude');
    }

    /** @param  array<string, mixed>  $filters */
    public function visitsFilename(array $filters): string
    {
        return 'lap-visit-'.$filters['dari'].'_'.$filters['sampai'].'.xlsx';
    }

    /** @param  array<string, mixed>  $filters */
    public function visitMapFilename(array $filters): string
    {
        return 'lap-map-visit-'.$filters['dari'].'_'.$filters['sampai'].'.xlsx';
    }

    // ------------------------------------------------------------------
    // Lap. Stok
    // ------------------------------------------------------------------

    /**
     * Stok gudang: satu baris per produk aktif & disetujui per area aktif (area terpilih ikut walau
     * nonaktif). Produk tanpa baris stok di area = 0.
     *
     * @param  array<string, mixed>  $filters
     */
    public function warehouseStocks(array $filters): Builder
    {
        return Product::query()->approved()->active()
            ->crossJoin('areas')
            ->leftJoin('product_stocks as ps', fn ($j) => $j->on('ps.product_id', '=', 'products.id')->on('ps.area_id', '=', 'areas.id'))
            ->when($filters['area'] === null, fn (Builder $q) => $q->where('areas.is_active', true))
            ->tap(fn (Builder $q) => ReportScope::apply($q, 'areas.id', $filters))
            ->select([
                'products.id', 'products.sku', 'products.name', 'products.category', 'products.unit', 'products.min_stock',
                'areas.id as area_id', 'areas.name as area_name',
            ])
            ->selectRaw('COALESCE(ps.quantity, 0) as stock_qty')
            ->selectRaw('ps.updated_at as stock_updated_at')
            ->orderBy('areas.name')
            ->orderBy('areas.id')
            ->orderBy('products.name')
            ->orderBy('products.id');
    }

    /**
     * Sisa titipan (> 0) per outlet & produk; area = area outlet.
     *
     * @param  array<string, mixed>  $filters
     */
    public function consignmentStocks(array $filters): Builder
    {
        return ConsignmentStock::query()
            ->join('outlets', 'outlets.id', '=', 'consignment_stocks.outlet_id')
            ->leftJoin('areas', 'areas.id', '=', 'outlets.area_id')
            ->where('consignment_stocks.quantity', '>', 0)
            ->tap(fn (Builder $q) => ReportScope::apply($q, 'outlets.area_id', $filters))
            ->select('consignment_stocks.*')
            ->with([
                'outlet' => fn ($q) => $q->withTrashed()->select('id', 'code', 'name', 'area_id', 'deleted_at'),
                'outlet.area:id,name',
                'product:id,sku,name,unit,deleted_at',
            ])
            ->orderBy('areas.name')
            ->orderBy('outlets.name')
            ->orderBy('consignment_stocks.id');
    }

    /** @param  array<string, mixed>  $filters */
    public function stocksFilename(array $filters): string
    {
        return 'lap-stok-'.$filters['kind'].'-'.CarbonImmutable::now(Visit::TIMEZONE)->toDateString().'.xlsx';
    }

    // ------------------------------------------------------------------
    // Pilihan filter
    // ------------------------------------------------------------------

    /** @param  list<int>|null  $scope  @return Collection<int, Area> */
    public function areas(?array $scope = null): Collection
    {
        return ReportScope::applyScope(Area::query(), 'id', $scope)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Petugas yang punya task atau kunjungan di scope.
     *
     * @param  list<int>|null  $scope
     * @return Collection<int, User>
     */
    public function officers(?array $scope = null): Collection
    {
        $taskSales = ReportScope::applyScope(DB::table('daily_tasks'), 'area_id', $scope)->select('sales_id')->distinct();
        $visitUsers = ReportScope::applyScope(DB::table('visits'), 'area_id', $scope)->select('user_id')->distinct();

        return User::withTrashed()
            ->where(fn ($q) => $q->whereIn('id', $taskSales)->orWhereIn('id', $visitUsers))
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'deleted_at']);
    }
}
