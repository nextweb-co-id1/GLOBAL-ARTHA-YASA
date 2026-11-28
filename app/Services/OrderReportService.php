<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Area;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\User;
use App\Support\ReportScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan Order (Export Laporan master): filter & query bersama untuk export "Per order" dan
 * "Per item". Periode berdasarkan orders.order_date (aturan periode sama dengan dashboard).
 * Dipakai juga Export Laporan Area (ASM) dengan $scope = area ASM (lihat App\Support\ReportScope).
 */
class OrderReportService
{
    public const KINDS = [
        'per_order' => 'Per order',
        'per_item' => 'Per item',
    ];

    public const DEFAULT_STATUS = 'terverifikasi';

    public function __construct(private MasterDashboardService $dashboard) {}

    /**
     * @param  array<string, mixed>  $query
     * @param  list<int>|null  $scope  area yang boleh dilihat (null = semua)
     * @return array{kind: string, period: string, from: \Carbon\Carbon, to: \Carbon\Carbon, dari: string, sampai: string, label: string, area: ?int, area_name: ?string, status: string, user: ?int, outlet: ?int, scope: ?list<int>, scope_label: ?string}
     */
    public function filters(array $query, ?array $scope = null): array
    {
        $get = fn (string $key) => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $areas = $this->areas($scope);
        $period = $this->dashboard->filters($query, $areas) + ReportScope::keys($scope, $areas);

        $kind = $get('jenis');
        // Status: '' (tidak dikirim) -> default Terverifikasi; 'semua' -> semua status.
        $status = $get('status');
        $status = match (true) {
            $status === 'semua' => 'semua',
            in_array($status, OrderStatus::values(), true) => $status,
            default => self::DEFAULT_STATUS,
        };

        return $period + [
            'kind' => array_key_exists($kind, self::KINDS) ? $kind : 'per_order',
            'status' => $status,
            'user' => ctype_digit($get('dibuat_oleh')) ? (int) $get('dibuat_oleh') : null,
            'outlet' => ctype_digit($get('outlet')) ? (int) $get('outlet') : null,
        ];
    }

    /** @param  array<string, mixed>  $filters */
    public function orders(array $filters): Builder
    {
        return $this->apply(Order::query(), $filters, 'orders')
            ->with([
                'area:id,name',
                'outlet:id,code,name,order_status,deleted_at',
                'creator:id,name,role,deleted_at',
                'verifier:id,name,deleted_at',
            ])
            ->withCount('items')
            ->orderBy('order_date')
            ->orderBy('number');
    }

    /** @param  array<string, mixed>  $filters */
    public function items(array $filters): Builder
    {
        return $this->apply(
            OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id')->select('order_items.*'),
            $filters,
            'orders',
        )
            ->with([
                'order:id,number,order_date,status,area_id,outlet_id,created_by',
                'order.area:id,name',
                'order.outlet:id,code,name,deleted_at',
                'order.creator:id,name,deleted_at',
                'product:id,sku,name,deleted_at',
            ])
            ->orderBy('orders.order_date')
            ->orderBy('orders.number')
            ->orderBy('order_items.id');
    }

    public function filename(array $filters): string
    {
        return 'lap-order-'.str_replace('_', '-', $filters['kind']).'-'.$filters['dari'].'_'.$filters['sampai'].'.xlsx';
    }

    // ------------------------------------------------------------------
    // Pilihan filter
    // ------------------------------------------------------------------

    /** @param  list<int>|null  $scope  @return Collection<int, Area> */
    public function areas(?array $scope = null): Collection
    {
        return ReportScope::applyScope(Area::query(), 'id', $scope)->orderBy('name')->get(['id', 'name']);
    }

    /** Akun yang pernah membuat order (di scope). @param  list<int>|null  $scope  @return Collection<int, User> */
    public function creators(?array $scope = null): Collection
    {
        return User::withTrashed()
            ->whereIn('id', ReportScope::applyScope(Order::query(), 'area_id', $scope)->select('created_by')->distinct())
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'deleted_at']);
    }

    /** Outlet yang punya order (di scope). @param  list<int>|null  $scope  @return Collection<int, Outlet> */
    public function outlets(?array $scope = null): Collection
    {
        return Outlet::withTrashed()
            ->whereIn('id', ReportScope::applyScope(Order::query(), 'area_id', $scope)->select('outlet_id')->distinct())
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'deleted_at']);
    }

    // ------------------------------------------------------------------

    /** @param  array<string, mixed>  $filters */
    private function apply(Builder $query, array $filters, string $table): Builder
    {
        return $query
            ->whereBetween("{$table}.order_date", [$filters['from']->toDateString(), $filters['to']->toDateString()])
            ->tap(fn (Builder $q) => ReportScope::apply($q, "{$table}.area_id", $filters))
            ->when($filters['status'] !== 'semua', fn (Builder $q) => $q->where("{$table}.status", $filters['status']))
            ->when($filters['user'] !== null, fn (Builder $q) => $q->where("{$table}.created_by", $filters['user']))
            ->when($filters['outlet'] !== null, fn (Builder $q) => $q->where("{$table}.outlet_id", $filters['outlet']));
    }
}
