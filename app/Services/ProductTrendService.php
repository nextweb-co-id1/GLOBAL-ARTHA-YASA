<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\DailyTask;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tren penjualan produk: terjual N hari terakhir vs N hari sebelumnya.
 *
 * Terjual = jumlah order_items dari order TERVERIFIKASI, periode berdasarkan orders.order_date
 * (aturan sama dengan MasterDashboardService::ordersInPeriod()). quantity dalam satuan jual produk.
 */
class ProductTrendService
{
    /** Perubahan di bawah ini (dalam persen, mutlak) dianggap stabil. */
    public const STABLE_THRESHOLD = 5;

    /** Pilihan periode halaman Produk (query ?periode=): value => label. */
    public const PERIODS = [
        '7_hari' => '7 hari terakhir',
        '30_hari' => '30 hari terakhir',
        '90_hari' => '90 hari terakhir',
        'bulan_ini' => 'Bulan ini',
    ];

    public const DEFAULT_PERIOD = '30_hari';

    /** @var array<string, mixed> cache per request */
    private array $cache = [];

    /**
     * Query jumlah terjual per produk dalam rentang tanggal (inklusif) dan area.
     * Kolom hasil: product_id, qty. Bisa dipakai joinSub() untuk urutan.
     */
    public function soldQuery(CarbonInterface $from, CarbonInterface $to, int|array|null $areaId = null): Builder
    {
        return MasterDashboardService::ordersInPeriod($from, $to, MasterDashboardService::normalizeAreas($areaId))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->groupBy('oi.product_id')
            ->select('oi.product_id', DB::raw('SUM(oi.quantity) as qty'), DB::raw('SUM(oi.line_total) as omzet'));
    }

    /**
     * Jumlah terjual per produk: Collection [product_id => qty].
     *
     * @return Collection<int, int>
     */
    public function sold(CarbonInterface $from, CarbonInterface $to, int|array|null $areaId = null): Collection
    {
        return $this->soldQuery($from, $to, $areaId)->pluck('qty', 'product_id')->map(fn ($qty) => (int) $qty);
    }

    /**
     * Terjual periode ini vs periode sebelumnya + tren, per produk yang punya penjualan.
     *
     * @return Collection<int, array{current: int, previous: int, trend: string, percent: ?int}>
     *         key = product_id; trend: naik | turun | stabil; percent null bila sebelumnya 0.
     */
    public function ranking(int $days = 30, int|array|null $areaId = null): Collection
    {
        $key = "ranking:{$days}:".(is_array($areaId) ? implode(',', $areaId) : $areaId);

        return $this->cache[$key] ??= (function () use ($days, $areaId) {
            [$from, $to, $prevFrom, $prevTo] = $this->periods($days);
            $current = $this->sold($from, $to, $areaId);
            $previous = $this->sold($prevFrom, $prevTo, $areaId);

            return $current->keys()->merge($previous->keys())->unique()
                ->mapWithKeys(fn ($id) => [$id => self::trend((int) ($current[$id] ?? 0), (int) ($previous[$id] ?? 0))])
                ->sortByDesc('current');
        })();
    }

    /**
     * @return array{current: int, previous: int, trend: string, percent: ?int}
     */
    public static function trend(int $current, int $previous): array
    {
        if ($previous === 0) {
            return ['current' => $current, 'previous' => 0, 'trend' => $current > 0 ? 'naik' : 'stabil', 'percent' => null];
        }

        $percent = (int) round(($current - $previous) / $previous * 100);

        return [
            'current' => $current,
            'previous' => $previous,
            'trend' => match (true) {
                $percent >= self::STABLE_THRESHOLD => 'naik',
                $percent <= -self::STABLE_THRESHOLD => 'turun',
                default => 'stabil',
            },
            'percent' => $percent,
        ];
    }

    /**
     * Rentang periode halaman Produk + periode pembanding (sama panjang, tepat sebelumnya;
     * aturan sama dengan tren Produk Terlaris di dashboard Master). "Hari ini" = WIB.
     *
     * @return array{period: string, label: string, days: int, from: CarbonImmutable, to: CarbonImmutable, prevFrom: CarbonImmutable, prevTo: CarbonImmutable}
     */
    public function range(?string $period): array
    {
        $period = array_key_exists((string) $period, self::PERIODS) ? (string) $period : self::DEFAULT_PERIOD;
        $to = CarbonImmutable::parse(DailyTask::today());
        $from = match ($period) {
            '7_hari' => $to->subDays(6),
            '90_hari' => $to->subDays(89),
            'bulan_ini' => $to->startOfMonth(),
            default => $to->subDays(29),
        };
        $days = (int) $from->diffInDays($to) + 1;

        return [
            'period' => $period,
            'label' => self::PERIODS[$period],
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'prevFrom' => $from->subDays($days),
            'prevTo' => $from->subDay(),
        ];
    }

    /**
     * Total terjual (qty) & omzet (SUM line_total) semua produk dalam rentang & area.
     *
     * @return array{qty: int, omzet: int}
     */
    public function totals(CarbonInterface $from, CarbonInterface $to, int|array|null $areaId = null): array
    {
        $row = MasterDashboardService::ordersInPeriod($from, $to, MasterDashboardService::normalizeAreas($areaId))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->selectRaw('COALESCE(SUM(oi.quantity), 0) as qty, COALESCE(SUM(oi.line_total), 0) as omzet')
            ->first();

        return ['qty' => (int) ($row->qty ?? 0), 'omzet' => (int) ($row->omzet ?? 0)];
    }

    /**
     * Terjual per hari untuk satu produk (hari tanpa order tetap muncul = 0).
     *
     * @return list<array{date: string, label: string, title: string, qty: int, omzet: int, percent: float}>
     */
    public function daily(int $productId, CarbonInterface $from, CarbonInterface $to, int|array|null $areaId = null): array
    {
        $perDay = MasterDashboardService::ordersInPeriod($from, $to, MasterDashboardService::normalizeAreas($areaId))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->where('oi.product_id', $productId)
            ->groupBy('o.order_date')
            ->selectRaw('o.order_date as day, SUM(oi.quantity) as qty, SUM(oi.line_total) as omzet')
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->day, 0, 10));

        $rows = [];
        for ($day = CarbonImmutable::parse($from->toDateString()); $day->lte($to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $rows[] = [
                'date' => $key,
                'label' => $day->locale('id')->isoFormat('D MMM'),
                'title' => $day->locale('id')->isoFormat('dddd, D MMMM YYYY'),
                'qty' => (int) ($perDay[$key]->qty ?? 0),
                'omzet' => (int) ($perDay[$key]->omzet ?? 0),
            ];
        }
        $max = $rows === [] ? 0 : max(array_column($rows, 'qty'));

        return array_map(fn (array $r) => $r + ['percent' => $max > 0 ? round($r['qty'] / $max * 100, 1) : 0.0], $rows);
    }

    /**
     * Outlet pembeli terbanyak (qty) untuk satu produk.
     *
     * @return Collection<int, object{outlet_id: int, code: ?string, name: ?string, deleted_at: ?string, qty: int, omzet: int, orders: int}>
     */
    public function topOutlets(int $productId, CarbonInterface $from, CarbonInterface $to, int|array|null $areaId = null, int $limit = 5): Collection
    {
        return MasterDashboardService::ordersInPeriod($from, $to, MasterDashboardService::normalizeAreas($areaId))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->join('outlets as ot', 'ot.id', '=', 'o.outlet_id')
            ->where('oi.product_id', $productId)
            ->groupBy('o.outlet_id', 'ot.code', 'ot.name', 'ot.deleted_at')
            ->select('o.outlet_id', 'ot.code', 'ot.name', 'ot.deleted_at')
            ->selectRaw('SUM(oi.quantity) as qty, SUM(oi.line_total) as omzet, COUNT(DISTINCT o.id) as orders')
            ->orderByDesc('qty')
            ->orderBy('ot.name')
            ->limit($limit)
            ->get()
            ->map(function ($r) {
                $r->qty = (int) $r->qty;
                $r->omzet = (int) $r->omzet;
                $r->orders = (int) $r->orders;

                return $r;
            });
    }

    /** Sudah ada order terverifikasi? (halaman produk menampilkan kolom tren bila ya). */
    public function hasData(): bool
    {
        return $this->cache['has'] ??= Order::query()->where('status', OrderStatus::Terverifikasi->value)->exists();
    }

    /**
     * [awal, akhir, awal sebelumnya, akhir sebelumnya], "hari ini" WIB.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    public function periods(int $days = 30): array
    {
        $to = CarbonImmutable::parse(DailyTask::today());
        $from = $to->subDays($days - 1);

        return [$from, $to, $from->subDays($days), $from->subDay()];
    }

    /**
     * Label tren untuk tampilan: ['text' => '+12%', 'label' => 'Naik', 'class' => ...].
     *
     * @param  array{current?: int, trend: string, percent: ?int}|null  $row
     * @return array{label: string, text: string, class: string}|null
     */
    public static function present(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }

        $text = $row['percent'] === null ? '' : ($row['percent'] > 0 ? '+' : '').$row['percent'].'%';

        // Sebelumnya 0 tapi sekarang terjual: tidak ada persentase (tanpa pembagian nol) -> "Baru".
        if ($row['percent'] === null && ($row['current'] ?? 0) > 0) {
            return ['label' => 'Baru', 'text' => '', 'class' => 'text-blue-700 dark:text-blue-400'];
        }

        return match ($row['trend']) {
            'naik' => ['label' => 'Naik', 'text' => $text, 'class' => 'text-emerald-700 dark:text-emerald-400'],
            'turun' => ['label' => 'Turun', 'text' => $text, 'class' => 'text-red-700 dark:text-red-400'],
            default => ['label' => 'Stabil', 'text' => $text, 'class' => 'text-slate-500 dark:text-slate-400'],
        };
    }
}
