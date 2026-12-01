<?php

namespace App\Services;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\DailyTaskStatus;
use App\Enums\OrderStatus;
use App\Enums\OutletOrderStatus;
use App\Enums\VisitStatus;
use App\Models\DailyTask;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data dashboard bersama (master & ASM): filter periode & area, KPI operasional, penjualan &
 * konsinyasi, omzet per SKU, produk terlaris, dan ranking sales/toko.
 *
 * Penjualan = order TERVERIFIKASI saja, periode berdasarkan orders.order_date (lihat
 * ordersInPeriod(); aturan sama dengan ProductTrendService::soldQuery()).
 *
 * Konsinyasi = dokumen & pembayaran TERVALIDASI saja (consignment_documents/_payments):
 * titip di periode (document_date), pembayaran di periode (paid_at), sisa titipan & piutang
 * outlet saat ini (ConsignmentService::receivablesQuery).
 *
 * Semua hitungan memakai query agregat (tanpa N+1).
 */
class MasterDashboardService
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Pilihan periode filter: value => label. */
    public const PERIODS = [
        'hari_ini' => 'Hari ini',
        '7_hari' => '7 hari terakhir',
        'bulan_ini' => 'Bulan ini',
        'bulan_lalu' => 'Bulan lalu',
        'custom' => 'Pilih tanggal',
    ];

    public const DEFAULT_PERIOD = 'bulan_ini';

    /** Rentang "Pilih tanggal" paling panjang (hari). */
    public const MAX_CUSTOM_DAYS = 366;

    public const LIMIT = 10;

    /** @var array<string, bool> hasil Schema::hasTable per request */
    private array $tables = [];

    public function __construct(private ProductTrendService $trends) {}

    // =========================================================================
    // FILTER
    // =========================================================================

    /**
     * Baca filter dari query string. Nilai tidak valid -> default (Bulan ini, semua area).
     *
     * @param  array<string, mixed>  $query
     * @param  Collection<int, \App\Models\Area>  $areas  area aktif (pilihan filter)
     * @return array{period: string, from: Carbon, to: Carbon, dari: string, sampai: string, area: ?int, area_name: ?string, label: string}
     */
    public function filters(array $query, Collection $areas): array
    {
        $today = CarbonImmutable::parse(DailyTask::today(), self::TIMEZONE);
        $period = (string) ($query['periode'] ?? '');
        $period = array_key_exists($period, self::PERIODS) ? $period : self::DEFAULT_PERIOD;

        [$from, $to] = match ($period) {
            'hari_ini' => [$today, $today],
            '7_hari' => [$today->subDays(6), $today],
            'bulan_lalu' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'custom' => $this->customRange($query, $today),
            default => [$today->startOfMonth(), $today],
        };

        $areaParam = (string) ($query['area'] ?? '');
        $area = ctype_digit($areaParam) ? $areas->firstWhere('id', (int) $areaParam) : null;

        return [
            'period' => $period,
            'from' => Carbon::parse($from->toDateString(), self::TIMEZONE),
            'to' => Carbon::parse($to->toDateString(), self::TIMEZONE),
            'dari' => $from->toDateString(),
            'sampai' => $to->toDateString(),
            'area' => $area?->id,
            'area_name' => $area?->name,
            'label' => 'Periode: '.self::rangeLabel($from, $to).' · '.($area?->name ?? 'Semua area'),
        ];
    }

    /**
     * "Pilih tanggal": dari & sampai (Y-m-d). Terbalik -> ditukar; kosong/tidak valid ->
     * bulan ini; lebih dari MAX_CUSTOM_DAYS -> dipotong dari tanggal akhir.
     *
     * @param  array<string, mixed>  $query
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function customRange(array $query, CarbonImmutable $today): array
    {
        $parse = function (mixed $value): ?CarbonImmutable {
            $value = (string) $value;
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return null;
            }

            return CarbonImmutable::parse($value, self::TIMEZONE);
        };

        $from = $parse($query['dari'] ?? null);
        $to = $parse($query['sampai'] ?? null);

        if (! $from && ! $to) {
            return [$today->startOfMonth(), $today];
        }

        $from ??= $to;
        $to ??= $from;

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        if ($from->diffInDays($to) >= self::MAX_CUSTOM_DAYS) {
            $from = $to->subDays(self::MAX_CUSTOM_DAYS - 1);
        }

        return [$from, $to];
    }

    /**
     * "14 Nov 2026", "1–14 Nov 2026", "28 Okt – 3 Nov 2026", "28 Des 2025 – 3 Jan 2026".
     */
    public static function rangeLabel(\DateTimeInterface $from, \DateTimeInterface $to): string
    {
        $from = CarbonImmutable::instance($from)->locale('id');
        $to = CarbonImmutable::instance($to)->locale('id');

        return match (true) {
            $from->isSameDay($to) => $to->isoFormat('D MMM YYYY'),
            $from->isSameMonth($to) => $from->format('j').'–'.$to->isoFormat('D MMM YYYY'),
            $from->isSameYear($to) => $from->isoFormat('D MMM').' – '.$to->isoFormat('D MMM YYYY'),
            default => $from->isoFormat('D MMM YYYY').' – '.$to->isoFormat('D MMM YYYY'),
        };
    }

    // =========================================================================
    // RINGKASAN
    // =========================================================================

    /**
     * Semua angka dashboard untuk periode [from, to] (tanggal, inklusif) dan area.
     *
     * $areas: null = semua area (master); int = satu area; list<int> = beberapa area (mis. area ASM).
     * Daftar KOSONG = tidak ada area -> semua angka 0 (mis. ASM yang belum memegang area).
     *
     * @return array{
     *   total_outlets: int, ec_outlets: int,
     *   active_sales: int, sales_with_tasks: int,
     *   total_tasks: int, completed_tasks: int, completion_rate: int,
     *   total_visits: int, outside_radius_visits: int, missed_tasks: int,
     *   total_omzet: int, omzet_change: array{percent: ?int, text: string, class: string},
     *   total_consignments: int, consignment_stock_value: int, consignments_paid: int, consignment_receivable: int,
     *   omzet_per_sku: list<array{product_id: int, name: string, sku: string, omzet: int, percent: float}>,
     *   top_products: list<array{rank: int, product_id: int, name: string, sku: string, unit: string, quantity: int, trend: array{label: string, text: string, class: string}, percent: float}>,
     *   sales_ranking: array{basis: string, rows: list<array{rank: int, id: int, name: string, area: ?string, visits: int, omzet: ?int}>},
     *   outlet_ranking: array{basis: string, rows: list<array{rank: int, id: int, name: string, code: string, area: ?string, status: ?OutletOrderStatus, order_count: int, omzet: ?int, receivable: int}>}
     * }
     */
    public function summary(Carbon $from, Carbon $to, int|array|null $areas = null): array
    {
        $areaIds = self::normalizeAreas($areas);
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();

        $outlets = $this->outletCounts($areaIds);
        $tasks = $this->taskCounts($from, $to, $areaIds);
        $visits = $this->visitCounts($from, $to, $areaIds);

        // Pembanding omzet: periode sebelumnya dengan panjang yang sama, tepat sebelum $from.
        $days = (int) $from->diffInDays($to) + 1;
        $omzet = $this->totalOmzet($from, $to, $areaIds);
        $previousOmzet = $this->totalOmzet($from->copy()->subDays($days), $from->copy()->subDay(), $areaIds);

        return [
            'total_outlets' => $outlets['total'],
            'ec_outlets' => $outlets['ec'],
            'active_sales' => $this->activeSalesCount($areaIds),
            'sales_with_tasks' => $tasks['sales'],
            'total_tasks' => $tasks['total'],
            'completed_tasks' => $tasks['completed'],
            'completion_rate' => $tasks['total'] > 0 ? (int) round($tasks['completed'] / $tasks['total'] * 100) : 0,
            'total_visits' => $visits['total'],
            'outside_radius_visits' => $visits['outside'],
            'missed_tasks' => $tasks['missed'],
            'total_omzet' => $omzet,
            'omzet_change' => self::change($omzet, $previousOmzet),
            'total_consignments' => $this->totalConsignments($from, $to, $areaIds),
            'consignment_stock_value' => $this->consignmentStockValue($areaIds),
            'consignments_paid' => $this->consignmentsPaid($from, $to, $areaIds),
            'consignment_receivable' => ConsignmentService::totalReceivable($areaIds),
            'omzet_per_sku' => $this->omzetPerSku($from, $to, $areaIds),
            'top_products' => $this->topProducts($from, $to, $areaIds),
            'sales_ranking' => $this->salesRanking($from, $to, $areaIds),
            'outlet_ranking' => $this->outletRanking($from, $to, $areaIds),
        ];
    }

    // =========================================================================
    // OPERASIONAL (tabel sudah ada)
    // =========================================================================

    /**
     * Outlet aktif (tidak terhapus) + EC (NOO + ROO), satu query.
     *
     * @return array{total: int, ec: int}
     */
    private function outletCounts(?array $areaIds): array
    {
        $row = DB::table('outlets')
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->tap(fn ($q) => self::whereAreas($q, 'area_id', $areaIds))
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN order_status IN (?, ?) THEN 1 ELSE 0 END), 0) AS ec', [
                OutletOrderStatus::Noo->value, OutletOrderStatus::Roo->value,
            ])
            ->first();

        return ['total' => (int) $row->total, 'ec' => (int) $row->ec];
    }

    /**
     * Akun sales aktif, approved, tidak terhapus. Filter area lewat area tugas akun.
     */
    private function activeSalesCount(?array $areaIds): int
    {
        return User::query()
            ->where('role', User::ROLE_SALES)
            ->operational()
            ->tap(fn ($q) => self::whereAreas($q, 'area_id', $areaIds))
            ->count();
    }

    /**
     * Task di periode (tanpa yang dibatalkan), satu query:
     * total, selesai, terlewat (dijadwalkan & tanggal sudah lewat, aturan sama dengan
     * DailyTaskStatus::effective()), dan jumlah sales bertugas.
     *
     * @return array{total: int, completed: int, missed: int, sales: int}
     */
    private function taskCounts(Carbon $from, Carbon $to, ?array $areaIds): array
    {
        $row = $this->tasksInPeriod($from, $to, $areaIds)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS completed', [DailyTaskStatus::Selesai->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? AND task_date < ? THEN 1 ELSE 0 END), 0) AS missed', [
                DailyTaskStatus::Dijadwalkan->value, DailyTask::today(),
            ])
            ->selectRaw('COUNT(DISTINCT sales_id) AS sales')
            ->first();

        return [
            'total' => (int) $row->total,
            'completed' => (int) $row->completed,
            'missed' => (int) $row->missed,
            'sales' => (int) $row->sales,
        ];
    }

    /**
     * Kunjungan SELESAI di periode (tanggal check-in WIB) dan area kunjungan (visits.area_id),
     * satu query: total & yang ditandai di luar radius. Tabel belum ada -> 0.
     *
     * @return array{total: int, outside: int}
     */
    private function visitCounts(Carbon $from, Carbon $to, ?array $areaIds): array
    {
        if (! $this->hasTable('visits')) {
            return ['total' => 0, 'outside' => 0];
        }

        $row = $this->visitsInPeriod($from, $to, $areaIds)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN outside_radius = ? THEN 1 ELSE 0 END), 0) AS outside', [true])
            ->first();

        return ['total' => (int) $row->total, 'outside' => (int) $row->outside];
    }

    /**
     * Kunjungan berstatus selesai dengan check-in pada [from, to] (tanggal WIB, inklusif).
     * check_in_at disimpan UTC, jadi batasnya dikonversi dari awal/akhir hari WIB.
     */
    private function visitsInPeriod(Carbon $from, Carbon $to, ?array $areaIds, string $alias = 'visits'): Builder
    {
        $start = CarbonImmutable::parse($from->toDateString(), self::TIMEZONE)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to->toDateString(), self::TIMEZONE)->addDay()->startOfDay()->utc();

        return DB::table("visits as {$alias}")
            ->where("{$alias}.status", VisitStatus::Selesai->value)
            ->where("{$alias}.check_in_at", '>=', $start->toDateTimeString())
            ->where("{$alias}.check_in_at", '<', $end->toDateTimeString())
            ->tap(fn ($q) => self::whereAreas($q, "{$alias}.area_id", $areaIds));
    }

    private function tasksInPeriod(Carbon $from, Carbon $to, ?array $areaIds, string $alias = 'daily_tasks'): Builder
    {
        return DB::table("daily_tasks as {$alias}")
            ->whereBetween("{$alias}.task_date", [$from->toDateString(), $to->toDateString()])
            ->where("{$alias}.status", '!=', DailyTaskStatus::Dibatalkan->value)
            ->tap(fn ($q) => self::whereAreas($q, "{$alias}.area_id", $areaIds));
    }

    // =========================================================================
    // PENJUALAN (order terverifikasi)
    // =========================================================================

    private function hasTable(string $table): bool
    {
        return $this->tables[$table] ??= Schema::hasTable($table);
    }

    /**
     * Order sah di periode: hanya status terverifikasi (stok sudah dipotong), berdasarkan
     * orders.order_date (WIB). Sama dengan ProductTrendService::soldQuery().
     * Kolom: area_id, outlet_id, created_by (pembuat: sales/ASM), total (Rupiah).
     */
    public static function ordersInPeriod(CarbonInterface $from, CarbonInterface $to, ?array $areaIds, string $alias = 'o'): Builder
    {
        return DB::table("orders as {$alias}")
            ->whereBetween("{$alias}.order_date", [$from->toDateString(), $to->toDateString()])
            ->where("{$alias}.status", OrderStatus::Terverifikasi->value)
            ->tap(fn ($q) => self::whereAreas($q, "{$alias}.area_id", $areaIds));
    }

    /**
     * Ada order sah di periode & area ini? Ranking memakai omzet bila ya; bila belum ada
     * (mis. awal pemakaian modul order) tetap memakai kunjungan / order_count.
     */
    private function hasOrderData(Carbon $from, Carbon $to, ?array $areaIds): bool
    {
        $key = 'order-data:'.$from->toDateString().':'.$to->toDateString().':'.json_encode($areaIds);

        return $this->tables[$key] ??= self::ordersInPeriod($from, $to, $areaIds)->exists();
    }

    /** Total omzet (Rupiah) order terverifikasi di periode. */
    private function totalOmzet(Carbon $from, Carbon $to, ?array $areaIds): int
    {
        return (int) self::ordersInPeriod($from, $to, $areaIds)->sum('o.total');
    }

    /** Periode lebih panjang dari ini digambar per bulan, bukan per hari (batang tetap terbaca). */
    public const TREND_MAX_DAILY_BARS = 62;

    /**
     * Grafik omzet (order terverifikasi, sama dengan Total Omzet) per hari di periode, atau per
     * bulan bila periode > TREND_MAX_DAILY_BARS hari. Hari/bulan tanpa order tetap muncul (0),
     * jadi sumbu waktu tidak bolong. Satu query agregat; pengelompokan bulan di PHP supaya
     * sama di MySQL & SQLite (test).
     *
     * @return array{bucket: string, max: int, total: int, rows: list<array{key: string, label: string, title: string, omzet: int, percent: float}>}
     */
    public function omzetTrend(Carbon $from, Carbon $to, int|array|null $areas = null): array
    {
        $areaIds = self::normalizeAreas($areas);
        $from = CarbonImmutable::parse($from->toDateString(), self::TIMEZONE);
        $to = CarbonImmutable::parse($to->toDateString(), self::TIMEZONE);
        $monthly = $from->diffInDays($to) + 1 > self::TREND_MAX_DAILY_BARS;

        $perDay = self::ordersInPeriod($from, $to, $areaIds)
            ->selectRaw('o.order_date AS day, COALESCE(SUM(o.total), 0) AS omzet')
            ->groupBy('o.order_date')
            ->pluck('omzet', 'day');

        $buckets = [];
        $cursor = $monthly ? $from->startOfMonth() : $from;
        while ($cursor->lte($to)) {
            $key = $cursor->format($monthly ? 'Y-m' : 'Y-m-d');
            $buckets[$key] = [
                'key' => $key,
                'label' => $cursor->locale('id')->isoFormat($monthly ? 'MMM YY' : 'D MMM'),
                'title' => $cursor->locale('id')->isoFormat($monthly ? 'MMMM YYYY' : 'dddd, D MMMM YYYY'),
                'omzet' => 0,
            ];
            $cursor = $monthly ? $cursor->addMonth() : $cursor->addDay();
        }

        foreach ($perDay as $day => $omzet) {
            $key = substr((string) $day, 0, $monthly ? 7 : 10);
            if (isset($buckets[$key])) {
                $buckets[$key]['omzet'] += (int) $omzet;
            }
        }

        $max = $buckets === [] ? 0 : max(array_column($buckets, 'omzet'));

        return [
            'bucket' => $monthly ? 'bulan' : 'hari',
            'max' => $max,
            'total' => array_sum(array_column($buckets, 'omzet')),
            'rows' => array_values(array_map(fn (array $b) => $b + [
                'percent' => $max > 0 ? round($b['omzet'] / $max * 100, 1) : 0.0,
            ], $buckets)),
        ];
    }

    /**
     * Perubahan terhadap periode sebelumnya: "+12% dari periode sebelumnya" (emerald bila naik,
     * red bila turun). Tanpa pembanding (sebelumnya 0) -> percent null, teks slate.
     *
     * @return array{percent: ?int, text: string, class: string}
     */
    public static function change(int $current, int $previous): array
    {
        if ($previous === 0) {
            return ['percent' => null, 'text' => 'Belum ada pembanding periode sebelumnya', 'class' => 'text-slate-500 dark:text-slate-400'];
        }

        $percent = (int) round(($current - $previous) / $previous * 100);

        return [
            'percent' => $percent,
            'text' => ($percent > 0 ? '+' : '').$percent.'% dari periode sebelumnya',
            'class' => match (true) {
                $percent > 0 => 'text-emerald-700 dark:text-emerald-400',
                $percent < 0 => 'text-red-700 dark:text-red-400',
                default => 'text-slate-500 dark:text-slate-400',
            },
        ];
    }

    /**
     * 10 SKU teratas berdasarkan omzet (SUM(order_items.line_total)).
     *
     * @return list<array{product_id: int, name: string, sku: string, omzet: int, percent: float}>
     */
    private function omzetPerSku(Carbon $from, Carbon $to, ?array $areaIds): array
    {
        $rows = self::ordersInPeriod($from, $to, $areaIds)
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->join('products as p', 'p.id', '=', 'oi.product_id')
            ->groupBy('p.id', 'p.name', 'p.sku')
            ->select('p.id', 'p.name', 'p.sku', DB::raw('SUM(oi.line_total) AS omzet'))
            ->orderByDesc('omzet')
            ->orderBy('p.name')
            ->limit(self::LIMIT)
            ->get();

        return $this->withPercent($rows->map(fn ($r) => [
            'product_id' => (int) $r->id,
            'name' => $r->name,
            'sku' => $r->sku,
            'omzet' => (int) $r->omzet,
        ])->all(), 'omzet');
    }

    /**
     * 10 produk terlaris (jumlah terjual) + tren vs periode sebelumnya yang sama panjang.
     * Memakai ProductTrendService.
     *
     * @return list<array{rank: int, product_id: int, name: string, sku: string, unit: string, quantity: int, trend: array{label: string, text: string, class: string}, percent: float}>
     */
    private function topProducts(Carbon $from, Carbon $to, ?array $areaIds): array
    {
        $sold = $this->trends->soldQuery($from, $to, $areaIds);

        $rows = Product::withTrashed()
            ->joinSub($sold, 'sold', 'sold.product_id', '=', 'products.id')
            ->orderByDesc('sold.qty')
            ->orderBy('products.name')
            ->limit(self::LIMIT)
            ->get(['products.id', 'products.name', 'products.sku', 'products.unit', 'sold.qty']);

        if ($rows->isEmpty()) {
            return [];
        }

        $days = (int) $from->diffInDays($to) + 1;
        $previous = $this->trends->sold($from->copy()->subDays($days), $from->copy()->subDay(), $areaIds);

        return $this->withPercent($rows->values()->map(fn (Product $p, int $i) => [
            'rank' => $i + 1,
            'product_id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'unit' => $p->unit?->label() ?? '',
            'quantity' => (int) $p->qty,
            'trend' => ProductTrendService::present(ProductTrendService::trend((int) $p->qty, (int) ($previous[$p->id] ?? 0))),
        ])->all(), 'quantity');
    }

    // =========================================================================
    // KONSINYASI (hanya dokumen & pembayaran TERVALIDASI)
    // =========================================================================

    /** Total nilai dokumen TITIP tervalidasi (Rupiah) di periode (document_date) & area dokumen. */
    private function totalConsignments(Carbon $from, Carbon $to, ?array $areaIds): int
    {
        return (int) DB::table('consignment_documents as cd')
            ->where('cd.type', ConsignmentDocumentType::Titip->value)
            ->where('cd.status', ConsignmentStatus::Tervalidasi->value)
            ->whereBetween('cd.document_date', [$from->toDateString(), $to->toDateString()])
            ->tap(fn ($q) => self::whereAreas($q, 'cd.area_id', $areaIds))
            ->sum('cd.total');
    }

    /** Nilai titipan yang masih ada di outlet saat ini (sisa unit × harga titip), area outlet. */
    private function consignmentStockValue(?array $areaIds): int
    {
        return (int) DB::table('consignment_stocks as cs')
            ->join('outlets as cso', 'cso.id', '=', 'cs.outlet_id')
            ->where('cs.quantity', '>', 0)
            ->tap(fn ($q) => self::whereAreas($q, 'cso.area_id', $areaIds))
            ->sum(DB::raw('cs.quantity * cs.unit_price'));
    }

    /** Total pembayaran konsinyasi tervalidasi (Rupiah) di periode (paid_at) & area pembayaran. */
    private function consignmentsPaid(Carbon $from, Carbon $to, ?array $areaIds): int
    {
        return (int) DB::table('consignment_payments as cp')
            ->where('cp.status', ConsignmentStatus::Tervalidasi->value)
            ->whereBetween('cp.paid_at', [$from->toDateString(), $to->toDateString()])
            ->tap(fn ($q) => self::whereAreas($q, 'cp.area_id', $areaIds))
            ->sum('cp.amount');
    }

    // =========================================================================
    // RANKING
    // =========================================================================

    /**
     * 10 sales teratas. Ada order sah di periode -> urut omzet order yang DIBUAT akun itu
     * (sales atau ASM); kolom kunjungan tetap dari kunjungan selesai. Belum ada order sah ->
     * urut kunjungan selesai (hanya akun sales). Area filter = area kunjungan/order.
     *
     * @return array{basis: string, rows: list<array{rank: int, id: int, name: string, area: ?string, visits: int, omzet: ?int}>}
     */
    private function salesRanking(Carbon $from, Carbon $to, ?array $areaIds): array
    {
        $visits = $this->hasTable('visits')
            ? $this->visitsInPeriod($from, $to, $areaIds, 'vi')
                ->groupBy('vi.user_id')
                ->select('vi.user_id as sales_id', DB::raw('COUNT(*) AS visits'))
            // Tabel belum ada: subquery kosong (ranking tetap tampil tanpa error).
            : DB::query()->selectRaw('NULL AS sales_id, 0 AS visits')->whereRaw('1 = 0');

        if ($this->hasOrderData($from, $to, $areaIds)) {
            // Omzet per pembuat order (orders.created_by): sales & ASM.
            $omzet = self::ordersInPeriod($from, $to, $areaIds)
                ->groupBy('o.created_by')
                ->select('o.created_by as sales_id', DB::raw('SUM(o.total) AS omzet'));

            $rows = DB::table('users as u')
                ->joinSub($omzet, 'om', 'om.sales_id', '=', 'u.id')
                ->leftJoinSub($visits, 'v', 'v.sales_id', '=', 'u.id')
                ->leftJoin('areas as a', 'a.id', '=', 'u.area_id')
                ->whereIn('u.role', [User::ROLE_SALES, User::ROLE_ASM])
                ->select('u.id', 'u.name', 'u.role', 'a.name as area', 'om.omzet', DB::raw('COALESCE(v.visits, 0) AS visits'))
                ->orderByDesc('om.omzet')
                ->orderByDesc('visits')
                ->orderBy('u.name')
                ->limit(self::LIMIT)
                ->get();

            return ['basis' => 'omzet', 'rows' => $this->rank($rows, fn ($r) => [
                'id' => (int) $r->id, 'name' => $r->name, 'area' => $r->area,
                'role' => $r->role === User::ROLE_ASM ? 'ASM' : null,
                'visits' => (int) $r->visits, 'omzet' => (int) $r->omzet,
            ])];
        }

        $rows = DB::table('users as u')
            ->joinSub($visits, 'v', 'v.sales_id', '=', 'u.id')
            ->leftJoin('areas as a', 'a.id', '=', 'u.area_id')
            ->where('u.role', User::ROLE_SALES)
            ->select('u.id', 'u.name', 'a.name as area', 'v.visits')
            ->orderByDesc('v.visits')
            ->orderBy('u.name')
            ->limit(self::LIMIT)
            ->get();

        return ['basis' => 'kunjungan', 'rows' => $this->rank($rows, fn ($r) => [
            'id' => (int) $r->id, 'name' => $r->name, 'area' => $r->area, 'role' => null,
            'visits' => (int) $r->visits, 'omzet' => null,
        ])];
    }

    /**
     * 10 outlet teratas (aktif, tidak terhapus). Ada order sah di periode -> urut omzet,
     * Jumlah order = order terverifikasi di periode; belum -> urut order_count (total sepanjang
     * waktu; outlet tanpa order tidak ikut).
     *
     * @return array{basis: string, rows: list<array{rank: int, id: int, name: string, code: string, area: ?string, status: ?OutletOrderStatus, order_count: int, omzet: ?int}>}
     */
    private function outletRanking(Carbon $from, Carbon $to, ?array $areaIds): array
    {
        $base = DB::table('outlets as ou')
            ->leftJoin('areas as a', 'a.id', '=', 'ou.area_id')
            ->whereNull('ou.deleted_at')
            ->where('ou.is_active', true)
            ->tap(fn ($q) => self::whereAreas($q, 'ou.area_id', $areaIds))
            ->select('ou.id', 'ou.name', 'ou.code', 'ou.order_status', 'ou.order_count', 'a.name as area')
            ->limit(self::LIMIT);

        $map = fn (bool $withOmzet) => fn ($r) => [
            'id' => (int) $r->id, 'name' => $r->name, 'code' => $r->code, 'area' => $r->area,
            'status' => OutletOrderStatus::tryFrom((string) $r->order_status),
            'order_count' => (int) ($withOmzet ? $r->period_orders : $r->order_count),
            'omzet' => $withOmzet ? (int) $r->omzet : null,
        ];

        if ($this->hasOrderData($from, $to, $areaIds)) {
            // Omzet per outlet dari orders.outlet_id.
            $omzet = self::ordersInPeriod($from, $to, $areaIds)
                ->groupBy('o.outlet_id')
                ->select('o.outlet_id', DB::raw('SUM(o.total) AS omzet'), DB::raw('COUNT(*) AS period_orders'));

            $rows = $base->joinSub($omzet, 'om', 'om.outlet_id', '=', 'ou.id')
                ->addSelect('om.omzet', 'om.period_orders')
                ->orderByDesc('om.omzet')
                ->orderBy('ou.name')
                ->get();

            return ['basis' => 'omzet', 'rows' => $this->withReceivables($this->rank($rows, $map(true)))];
        }

        $rows = $base->where('ou.order_count', '>', 0)
            ->orderByDesc('ou.order_count')
            ->orderBy('ou.name')
            ->get();

        return ['basis' => 'order_count', 'rows' => $this->withReceivables($this->rank($rows, $map(false)))];
    }

    /**
     * Tambah 'receivable' (sisa piutang konsinyasi, 0 bila tidak ada) ke baris ranking toko.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withReceivables(array $rows): array
    {
        $ids = array_column($rows, 'id');
        $receivables = $ids === []
            ? collect()
            : ConsignmentService::receivablesQuery()->whereIn('ledger.outlet_id', $ids)->get()
                ->mapWithKeys(fn ($r) => [(int) $r->outlet_id => max(0, (int) $r->receivable)]);

        return array_map(fn ($row) => $row + ['receivable' => (int) ($receivables[$row['id']] ?? 0)], $rows);
    }

    // =========================================================================
    // Bantuan
    // =========================================================================

    /**
     * null = semua area; int / list<int> -> list<int> unik.
     *
     * @return list<int>|null
     */
    public static function normalizeAreas(int|array|null $areas): ?array
    {
        if ($areas === null) {
            return null;
        }

        return array_values(array_unique(array_map('intval', (array) $areas)));
    }

    /** Batasi kolom area: null = tanpa batas, [] = tidak ada hasil, selain itu whereIn. */
    public static function whereAreas($query, string $column, ?array $areaIds)
    {
        return match (true) {
            $areaIds === null => $query,
            $areaIds === [] => $query->whereRaw('1 = 0'),
            count($areaIds) === 1 => $query->where($column, $areaIds[0]),
            default => $query->whereIn($column, $areaIds),
        };
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array<string, mixed>>
     */
    private function rank(Collection $rows, callable $map): array
    {
        return $rows->values()->map(fn ($r, int $i) => ['rank' => $i + 1] + $map($r))->all();
    }

    /**
     * Tambah 'percent' (0–100) relatif ke nilai tertinggi, untuk lebar bar.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withPercent(array $rows, string $key): array
    {
        $max = max([0, ...array_column($rows, $key)]);

        return array_map(fn ($row) => $row + [
            'percent' => $max > 0 ? round($row[$key] / $max * 100, 1) : 0.0,
        ], $rows);
    }
}
