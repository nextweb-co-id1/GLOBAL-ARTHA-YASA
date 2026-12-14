<?php

namespace App\Services;

use App\Enums\DailyTaskStatus;
use App\Enums\VisitResult;
use App\Enums\VisitStatus;
use App\Models\Area;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat Tugas: daftar gabungan task (daily_tasks, + kunjungan tertautnya) dan kunjungan
 * DI LUAR JADWAL (visits tanpa daily_task_id) dalam satu periode. Dipakai ASM sekarang, Sales nanti.
 *
 * Cara kerja (tanpa N+1, total & filter tetap benar):
 * 1. Dua query RINGAN (hanya kolom kunci & pengurut) dengan semua filter di SQL:
 *    task + kunjungan tertaut (LEFT JOIN, kunjungan terbaru yang tidak dibatalkan) dan kunjungan tanpa task.
 * 2. Digabung & diurutkan di PHP: tanggal terbaru dulu, lalu jam check-in (tanpa jam di akhir).
 *    Statistik & ringkasan per tanggal dihitung dari baris ringan ini (seluruh hasil filter).
 * 3. Hanya item di halaman aktif (30) yang dimuat lengkap dengan eager load.
 *
 * Kunjungan yang tertaut task hanya muncul sebagai item Task (tidak dobel).
 */
class TaskHistoryService
{
    public const PER_PAGE = 30;

    public const TIMEZONE = 'Asia/Jakarta';

    public const KIND_TASK = 'task';

    public const KIND_UNPLANNED = 'luar_jadwal';

    public const KINDS = [
        self::KIND_TASK => 'Task',
        self::KIND_UNPLANNED => 'Di luar jadwal',
    ];

    public const PERIODS = [
        '7_hari' => '7 hari terakhir',
        'bulan_ini' => 'Bulan ini',
        'bulan_lalu' => 'Bulan lalu',
        'custom' => 'Pilih tanggal',
    ];

    public const DEFAULT_PERIOD = '7_hari';

    public const MAX_CUSTOM_DAYS = 366;

    // ------------------------------------------------------------------
    // Filter
    // ------------------------------------------------------------------

    /**
     * Filter tervalidasi dari query string. Pelaku hanya dari $users (selain itu diabaikan),
     * area hanya dari $areas.
     *
     * @param  array<string, mixed>  $query
     * @param  Collection<int, User>  $users  pelaku yang boleh dilihat
     * @param  Collection<int, Area>  $areas  area yang boleh dilihat
     * @return array{period: string, from: string, to: string, dari: string, sampai: string, label: string, pelaku: string, area: string, jenis: string, status: string, hasil: string, q: string}
     */
    public function filters(array $query, Collection $users, Collection $areas): array
    {
        $get = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        $today = CarbonImmutable::parse(DailyTask::today(), self::TIMEZONE);

        $period = array_key_exists($get('periode'), self::PERIODS) ? $get('periode') : self::DEFAULT_PERIOD;
        [$from, $to] = match ($period) {
            'bulan_ini' => [$today->startOfMonth(), $today],
            'bulan_lalu' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'custom' => $this->customRange($get('dari'), $get('sampai'), $today),
            default => [$today->subDays(6), $today],
        };

        $pelaku = $get('pelaku');
        $area = $get('area');
        $status = $get('status');
        $hasil = $get('hasil');

        return [
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'dari' => $from->toDateString(),
            'sampai' => $to->toDateString(),
            'label' => MasterDashboardService::rangeLabel($from, $to),
            'pelaku' => ctype_digit($pelaku) && $users->contains('id', (int) $pelaku) ? $pelaku : '',
            'area' => ctype_digit($area) && $areas->contains('id', (int) $area) ? $area : '',
            'jenis' => array_key_exists($get('jenis'), self::KINDS) ? $get('jenis') : '',
            'status' => in_array($status, DailyTaskStatus::values(), true) ? $status : '',
            'hasil' => in_array($hasil, VisitResult::values(), true) ? $hasil : '',
            'q' => mb_substr($get('q'), 0, 100),
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function customRange(string $dari, string $sampai, CarbonImmutable $today): array
    {
        $parse = fn (string $v) => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? CarbonImmutable::parse($v, self::TIMEZONE) : null;

        $from = $parse($dari);
        $to = $parse($sampai);
        if (! $from && ! $to) {
            return [$today->subDays(6), $today];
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

    /** Apakah ada filter daftar aktif (selain periode). */
    public static function hasListFilters(array $filters): bool
    {
        return collect(['pelaku', 'area', 'jenis', 'status', 'hasil', 'q'])->contains(fn ($k) => $filters[$k] !== '');
    }

    // ------------------------------------------------------------------
    // Data
    // ------------------------------------------------------------------

    /**
     * @param  list<int>  $userIds  pelaku yang boleh dilihat
     * @param  list<int>  $areaIds  area yang boleh dilihat ([] = tanpa hasil)
     * @return array{paginator: LengthAwarePaginator, groups: Collection, stats: array<string, mixed>, total: int}
     */
    public function history(array $userIds, array $areaIds, array $filters, int $page = 1, ?string $path = null): array
    {
        $rows = $this->lightRows($userIds, $areaIds, $filters);

        $stats = $this->stats($rows);
        $daySummary = $rows->groupBy('date')->map(fn (Collection $day) => [
            'done' => $day->where('kind', self::KIND_TASK)->where('status', DailyTaskStatus::Selesai->value)->count(),
            'tasks' => $day->where('kind', self::KIND_TASK)->count(),
        ]);

        $page = max(1, $page);
        $pageRows = $rows->forPage($page, self::PER_PAGE)->values();
        $items = $this->hydrate($pageRows);

        $paginator = new LengthAwarePaginator($items, $rows->count(), self::PER_PAGE, $page, [
            'path' => $path ?? request()->url(),
            'pageName' => 'page',
        ]);

        // Kelompok per tanggal (hanya item di halaman ini; ringkasan memakai seluruh hasil filter).
        $groups = $items->groupBy('date')->map(fn (Collection $dayItems, string $date) => [
            'date' => $date,
            'label' => self::dayLabel($date),
            'items' => $dayItems->values(),
            'done' => $daySummary[$date]['done'] ?? 0,
            'tasks' => $daySummary[$date]['tasks'] ?? 0,
        ])->values();

        return ['paginator' => $paginator, 'groups' => $groups, 'stats' => $stats, 'total' => $rows->count()];
    }

    /**
     * Baris ringan gabungan, sudah difilter & diurutkan.
     *
     * @return Collection<int, object{kind: string, id: int, visit_id: ?int, date: string, status: string, check_in_ts: ?int, duration: ?int, sequence: ?int}>
     */
    public function lightRows(array $userIds, array $areaIds, array $filters): Collection
    {
        if ($userIds === [] || $areaIds === []) {
            return collect();
        }

        $users = $filters['pelaku'] !== '' ? array_values(array_intersect($userIds, [(int) $filters['pelaku']])) : $userIds;
        $areas = $filters['area'] !== '' ? array_values(array_intersect($areaIds, [(int) $filters['area']])) : $areaIds;

        $outletIds = $filters['q'] !== ''
            ? Outlet::withTrashed()->where(fn ($q) => $q
                ->where('name', 'like', '%'.addcslashes($filters['q'], '%_\\').'%')
                ->orWhere('code', 'like', '%'.addcslashes($filters['q'], '%_\\').'%'))->select('id')
            : null;

        $rows = collect();
        if ($filters['jenis'] !== self::KIND_UNPLANNED) {
            $rows = $rows->merge($this->taskRows($users, $areas, $filters, $outletIds));
        }
        if ($filters['jenis'] !== self::KIND_TASK) {
            $rows = $rows->merge($this->unplannedRows($users, $areas, $filters, $outletIds));
        }

        // Tanggal terbaru dulu; dalam satu tanggal: jam check-in (tanpa jam di akhir, lalu urutan task).
        return $rows->sort(function ($a, $b) {
            return [$b->date, $a->check_in_ts === null ? 1 : 0, $a->check_in_ts ?? 0, $a->sequence ?? PHP_INT_MAX, $a->kind, $a->id]
                <=> [$a->date, $b->check_in_ts === null ? 1 : 0, $b->check_in_ts ?? 0, $b->sequence ?? PHP_INT_MAX, $b->kind, $b->id];
        })->values();
    }

    /** Task di periode + kunjungan tertaut (terbaru, tidak dibatalkan). */
    private function taskRows(array $users, array $areas, array $filters, $outletIds): Collection
    {
        $today = DailyTask::today();
        $cancelled = VisitStatus::Dibatalkan->value;

        $query = DB::table('daily_tasks as t')
            ->leftJoin('visits as v', function (JoinClause $j) use ($cancelled) {
                $j->on('v.daily_task_id', '=', 't.id')
                    ->whereRaw('v.id = (select max(v2.id) from visits v2 where v2.daily_task_id = t.id and v2.status <> ?)', [$cancelled]);
            })
            ->whereBetween('t.task_date', [$filters['from'], $filters['to']])
            ->whereIn('t.sales_id', $users)
            ->whereIn('t.area_id', $areas)
            ->when($outletIds, fn (Builder $q) => $q->whereIn('t.outlet_id', $outletIds))
            ->when($filters['hasil'] !== '', fn (Builder $q) => $q->where('v.result', $filters['hasil']));

        // Status efektif (aturan sama dengan DailyTask::scopeEffectiveStatus).
        match ($filters['status']) {
            '' => null,
            DailyTaskStatus::Terlewat->value => $query->where('t.status', DailyTaskStatus::Dijadwalkan->value)->where('t.task_date', '<', $today),
            DailyTaskStatus::Dijadwalkan->value => $query->where('t.status', DailyTaskStatus::Dijadwalkan->value)->where('t.task_date', '>=', $today),
            default => $query->where('t.status', $filters['status']),
        };

        return $query->get([
            't.id', 't.task_date', 't.status', 't.sequence', 't.checked_in_at',
            'v.id as visit_id', 'v.check_in_at', 'v.check_out_at',
        ])->map(fn ($r) => (object) [
            'kind' => self::KIND_TASK,
            'id' => (int) $r->id,
            'visit_id' => $r->visit_id ? (int) $r->visit_id : null,
            'date' => substr((string) $r->task_date, 0, 10),
            'status' => DailyTaskStatus::effective(DailyTaskStatus::from($r->status), substr((string) $r->task_date, 0, 10), $today)->value,
            'check_in_ts' => self::ts($r->check_in_at ?? $r->checked_in_at),
            'duration' => self::minutes($r->check_in_at, $r->check_out_at),
            'sequence' => $r->sequence !== null ? (int) $r->sequence : null,
        ]);
    }

    /** Kunjungan tanpa task dengan check-in di periode (tanggal WIB). */
    private function unplannedRows(array $users, array $areas, array $filters, $outletIds): Collection
    {
        // Status task yang tidak berlaku untuk kunjungan tanpa task -> kosong.
        if (in_array($filters['status'], [DailyTaskStatus::Dijadwalkan->value, DailyTaskStatus::Terlewat->value], true)) {
            return collect();
        }

        $start = CarbonImmutable::parse($filters['from'], self::TIMEZONE)->startOfDay()->utc();
        $end = CarbonImmutable::parse($filters['to'], self::TIMEZONE)->addDay()->startOfDay()->utc();

        return DB::table('visits as v')
            ->whereNull('v.daily_task_id')
            ->where('v.check_in_at', '>=', $start->toDateTimeString())
            ->where('v.check_in_at', '<', $end->toDateTimeString())
            ->whereIn('v.user_id', $users)
            ->whereIn('v.area_id', $areas)
            ->when($outletIds, fn (Builder $q) => $q->whereIn('v.outlet_id', $outletIds))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('v.status', $filters['status']))
            ->when($filters['hasil'] !== '', fn (Builder $q) => $q->where('v.result', $filters['hasil']))
            ->get(['v.id', 'v.status', 'v.check_in_at', 'v.check_out_at'])
            ->map(fn ($r) => (object) [
                'kind' => self::KIND_UNPLANNED,
                'id' => (int) $r->id,
                'visit_id' => (int) $r->id,
                'date' => CarbonImmutable::parse($r->check_in_at, 'UTC')->setTimezone(self::TIMEZONE)->toDateString(),
                'status' => $r->status,
                'check_in_ts' => self::ts($r->check_in_at),
                'duration' => self::minutes($r->check_in_at, $r->check_out_at),
                'sequence' => null,
            ]);
    }

    /**
     * Statistik seluruh hasil filter: total task + % selesai, terlewat, kunjungan di luar jadwal,
     * rata-rata durasi kunjungan selesai (task tertaut & di luar jadwal).
     */
    private function stats(Collection $rows): array
    {
        $tasks = $rows->where('kind', self::KIND_TASK);
        $done = $tasks->where('status', DailyTaskStatus::Selesai->value)->count();
        $durations = $rows->pluck('duration')->filter(fn ($m) => $m !== null);

        return [
            'tasks' => $tasks->count(),
            'done' => $done,
            'percent' => $tasks->count() > 0 ? (int) round($done / $tasks->count() * 100) : 0,
            'missed' => $tasks->where('status', DailyTaskStatus::Terlewat->value)->count(),
            'unplanned' => $rows->where('kind', self::KIND_UNPLANNED)->count(),
            'avg_duration' => $durations->isNotEmpty() ? (int) round($durations->avg()) : null,
            'visits_with_duration' => $durations->count(),
        ];
    }

    /**
     * Muat lengkap item di halaman ini (eager load, tanpa N+1) dan bentuk data tampilan.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function hydrate(Collection $pageRows): Collection
    {
        $taskIds = $pageRows->where('kind', self::KIND_TASK)->pluck('id');
        $visitIds = $pageRows->pluck('visit_id')->filter()->unique();

        $tasks = DailyTask::query()->whereIn('id', $taskIds)
            ->with(['outlet:id,code,name,deleted_at', 'sales:id,name,role,deleted_at', 'area:id,name'])
            ->get()->keyBy('id');
        $visits = Visit::query()->whereIn('id', $visitIds)
            ->with(['outlet:id,code,name,deleted_at', 'user:id,name,role,deleted_at', 'area:id,name'])
            ->get()->keyBy('id');

        return $pageRows->map(function ($row) use ($tasks, $visits) {
            $visit = $row->visit_id ? $visits->get($row->visit_id) : null;

            if ($row->kind === self::KIND_TASK) {
                $task = $tasks->get($row->id);
                $status = DailyTaskStatus::from($row->status);
                $actor = $task?->sales;
                $outlet = $task?->outlet;
                $area = $task?->area;
                $statusLabel = $status->label();
                $statusClass = $status->textClass();
                $time = Visit::clock($visit?->check_in_at ?? $task?->checked_in_at);
            } else {
                $status = VisitStatus::from($row->status);
                $actor = $visit?->user;
                $outlet = $visit?->outlet;
                $area = $visit?->area;
                $statusLabel = $status->label();
                $statusClass = $status->textClass();
                $time = Visit::clock($visit?->check_in_at);
            }

            return [
                'kind' => $row->kind,
                'kind_label' => self::KINDS[$row->kind],
                'id' => $row->id,
                'date' => $row->date,
                'time' => $time,
                'actor' => $actor?->name,
                'actor_role' => $actor?->roleLabel(),
                'area' => $area?->name,
                'outlet_code' => $outlet?->code,
                'outlet_name' => $outlet?->name,
                'status_label' => $statusLabel,
                'status_class' => $statusClass,
                'result_label' => $visit?->result?->label(),
                'result_class' => $visit?->result?->textClass(),
                'duration' => $row->duration !== null ? Visit::formatMinutes($row->duration) : null,
                'distance' => $visit ? Visit::formatDistance($visit->check_in_distance) : null,
                'outside_radius' => (bool) $visit?->outside_radius,
                'no_location' => (bool) $visit?->no_outlet_location,
                'visit_id' => $visit?->id,
            ];
        });
    }

    /**
     * Public method for export (same as hydrate but accessible from controller)
     */
    public function hydrateForExport(Collection $pageRows): Collection
    {
        return $this->hydrate($pageRows);
    }

    // ------------------------------------------------------------------

    /** "Hari ini", "Kemarin", atau "Senin, 23 Nov 2026". */
    public static function dayLabel(string $date): string
    {
        $today = DailyTask::today();

        return match ($date) {
            $today => 'Hari ini',
            CarbonImmutable::parse($today)->subDay()->toDateString() => 'Kemarin',
            default => CarbonImmutable::parse($date)->locale('id')->isoFormat('dddd, D MMM YYYY'),
        };
    }

    private static function ts(?string $utc): ?int
    {
        return $utc ? CarbonImmutable::parse($utc, 'UTC')->getTimestamp() : null;
    }

    /** Durasi kunjungan selesai (menit), null bila belum selesai. */
    private static function minutes(?string $in, ?string $out): ?int
    {
        if (! $in || ! $out) {
            return null;
        }

        return (int) floor(max(0, CarbonImmutable::parse($out, 'UTC')->getTimestamp() - CarbonImmutable::parse($in, 'UTC')->getTimestamp()) / 60);
    }
}
