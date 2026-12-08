<?php

namespace App\Services;

use App\Models\Area;
use App\Models\DailyTask;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Data halaman "Daily Task per Area" (master, READ-ONLY): filter, query daftar (dipaginasi oleh
 * controller), kartu ringkasan dan rekap per Sales. Semua hitungan di sini (bukan di Blade).
 *
 * Aturan:
 * - Filter area memakai area TASK (daily_tasks.area_id = area outlet saat task dibuat), bukan
 *   area ASM/Sales saat ini, jadi rotasi yang berganti tidak mengubah riwayat.
 * - "Terlewat" & "Belum dikerjakan" dihitung dengan hari ini WIB (DailyTask::today()).
 * - Task milik Sales/outlet/ASM yang dihapus tetap tampil (relasi withTrashed).
 * - Ringkasan & rekap: query agregat (SUM CASE), bukan memuat semua task.
 */
class DailyTaskSummaryService
{
    /** Nilai filter status di query string => label. */
    public const STATUS_FILTERS = [
        DailyTask::PROGRESS_DONE => 'Selesai',
        DailyTask::PROGRESS_PENDING => 'Belum dikerjakan',
        DailyTask::PROGRESS_MISSED => 'Terlewat',
    ];

    /** Status lama (sebelum halaman dirapikan) yang masih mungkin ada di bookmark/link. */
    private const LEGACY_STATUS = [
        'dijadwalkan' => DailyTask::PROGRESS_PENDING,
        'berjalan' => DailyTask::PROGRESS_PENDING,
    ];

    /**
     * Filter tervalidasi dari query string. Nilai yang bukan string (mis. ?date[]=x) atau
     * formatnya salah diabaikan, tidak pernah membuat error.
     *
     * @param  array<string, mixed>  $query
     * @return array{q: string, date: string, sampai: string, area: string, asm: string, sales: string, status: string}
     */
    public function filters(array $query): array
    {
        $str = fn (string $key) => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $id = fn (string $key) => ctype_digit($str($key)) && strlen($str($key)) <= 18 ? $str($key) : '';

        $date = self::validDate($str('date')) ?: DailyTask::today();
        $to = self::validDate($str('sampai'));
        if ($to !== '' && $to < $date) {
            [$date, $to] = [$to, $date];
        }
        if ($to === $date) {
            $to = '';
        }

        $status = $str('status');
        $status = self::LEGACY_STATUS[$status] ?? $status;

        return [
            'q'      => mb_substr($str('q'), 0, 100),
            'date'   => $date,
            'sampai' => $to,
            'area'   => $id('area'),
            'asm'    => $id('asm'),
            'sales'  => $id('sales'),
            'status' => array_key_exists($status, self::STATUS_FILTERS) ? $status : '',
        ];
    }

    /** "Y-m-d" yang valid, atau "" (mis. "2026-02-31" / "kemarin" diabaikan). */
    public static function validDate(string $value): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return '';
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 2000 ? $value : '';
    }

    /**
     * Query task sesuai filter (tanpa urutan & eager load).
     *
     * @param  array{q: string, date: string, sampai: string, area: string, asm: string, sales: string, status: string}  $filters
     */
    public function query(array $filters): Builder
    {
        $to = $filters['sampai'] !== '' ? $filters['sampai'] : $filters['date'];

        return DailyTask::query()
            ->when($to === $filters['date'],
                fn (Builder $q) => $q->onDate($filters['date']),
                fn (Builder $q) => $q->whereBetween('daily_tasks.task_date', [$filters['date'], $to]))
            ->when($filters['area'] !== '', fn (Builder $q) => $q->inArea($filters['area']))
            ->when($filters['asm'] !== '', fn (Builder $q) => $q->forAsm($filters['asm']))
            ->when($filters['sales'] !== '', fn (Builder $q) => $q->forSales($filters['sales']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->progress($filters['status']))
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                // Relasi outlet & sales sudah withTrashed: task milik data terhapus tetap bisa dicari.
                $q->where(fn (Builder $w) => $w
                    ->whereHas('outlet', fn (Builder $o) => $o->where(fn (Builder $x) => $x
                        ->where('name', 'like', $term)->orWhere('code', 'like', $term)))
                    ->orWhereHas('sales', fn (Builder $s) => $s->where(fn (Builder $x) => $x
                        ->where('name', 'like', $term)->orWhere('username', 'like', $term))));
            });
    }

    /**
     * Daftar untuk tabel: urut tanggal terbaru, nama Sales, urutan kunjungan (kosong di akhir), id.
     * Eager load semua yang dipakai baris (tanpa N+1).
     */
    public function listQuery(array $filters): Builder
    {
        return $this->query($filters)
            ->select('daily_tasks.*')
            ->with([
                'area:id,name',
                'outlet:id,code,name,area_id,deleted_at',
                'sales:id,name,username,is_active,deleted_at',
                'asm:id,name,username,deleted_at',
                'creator:id,name,deleted_at',
                Visit::SUMMARY_COLUMNS,
            ])
            ->orderByDesc('daily_tasks.task_date')
            ->orderBy(User::withTrashed()->select('name')->whereColumn('users.id', 'daily_tasks.sales_id')->limit(1))
            ->orderByRaw('daily_tasks.sequence is null')
            ->orderBy('daily_tasks.sequence')
            ->orderBy('daily_tasks.id');
    }

    /**
     * Kartu ringkasan sesuai filter. Persentase = selesai / total (0% bila total 0).
     *
     * @return array{total: int, done: int, pending: int, missed: int, cancelled: int, sales: int, percent: int}
     */
    public function stats(array $filters): array
    {
        $row = $this->query($filters)->toBase()
            ->selectRaw('count(*) as total, count(distinct daily_tasks.sales_id) as sales')
            ->selectRaw($this->aggregateSql(), $this->aggregateBindings())
            ->first();

        return $this->numbers($row) + ['sales' => (int) ($row->sales ?? 0)];
    }

    /**
     * Rekap per Sales (filter sama dengan daftar), urut nama.
     *
     * @return Collection<int, array{sales: ?User, total: int, done: int, pending: int, missed: int, cancelled: int, percent: int}>
     */
    public function perSales(array $filters): Collection
    {
        $rows = $this->query($filters)->toBase()
            ->select('daily_tasks.sales_id')
            ->selectRaw('count(*) as total')
            ->selectRaw($this->aggregateSql(), $this->aggregateBindings())
            ->groupBy('daily_tasks.sales_id')
            ->get();

        $users = User::withTrashed()->whereIn('id', $rows->pluck('sales_id'))
            ->get(['id', 'name', 'username', 'is_active', 'deleted_at'])->keyBy('id');

        return $rows
            ->map(fn ($row) => ['sales' => $users->get($row->sales_id)] + $this->numbers($row))
            ->sortBy(fn (array $r) => mb_strtolower((string) $r['sales']?->name))
            ->values();
    }

    /**
     * Pilihan filter (format <x-searchable-select>: value => label).
     * Sales: bila area dipilih, hanya Sales berarea itu atau yang punya task di area itu.
     *
     * @return array{areas: array<string, string>, asms: array<string, string>, sales: array<string, string>}
     */
    public function options(array $filters): array
    {
        $suffix = fn (User $u) => $u->trashed() ? ' · dihapus' : ($u->is_active ? '' : ' · nonaktif');

        return [
            'areas' => ['' => 'Semua area'] + Area::orderBy('name')->get(['id', 'name', 'is_active'])
                ->mapWithKeys(fn (Area $a) => [(string) $a->id => $a->name.($a->is_active ? '' : ' (nonaktif)')])->all(),
            'asms' => ['' => 'Semua ASM'] + User::withTrashed()->where('role', User::ROLE_ASM)
                // ASM terhapus hanya bila masih punya task (riwayat).
                ->where(fn (Builder $q) => $q->whereNull('deleted_at')->orWhereIn('id', DailyTask::query()->select('asm_id')->whereNotNull('asm_id')))
                ->orderBy('name')->get(['id', 'name', 'username', 'is_active', 'deleted_at'])
                ->mapWithKeys(fn (User $u) => [(string) $u->id => "{$u->name} (@{$u->username})".$suffix($u)])->all(),
            'sales' => ['' => 'Semua Sales'] + User::withTrashed()->where('role', User::ROLE_SALES)
                ->where(fn (Builder $q) => $q->whereNull('deleted_at')->orWhereHas('dailyTasks'))
                ->when($filters['area'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('area_id', $filters['area'])
                    ->orWhereHas('dailyTasks', fn (Builder $t) => $t->inArea($filters['area']))))
                ->orderBy('name')->get(['id', 'name', 'username', 'is_active', 'deleted_at'])
                ->mapWithKeys(fn (User $u) => [(string) $u->id => "{$u->name} (@{$u->username})".$suffix($u)])->all(),
        ];
    }

    /**
     * Label & navigasi tanggal (format Indonesia). Panah menggeser sepanjang rentang terpilih.
     *
     * @return array{label: string, isToday: bool, isRange: bool, days: int, prev: array{date: string, sampai: string}, next: array{date: string, sampai: string}}
     */
    public function dateNav(array $filters): array
    {
        $from = CarbonImmutable::parse($filters['date'])->locale('id');
        $to = $filters['sampai'] !== '' ? CarbonImmutable::parse($filters['sampai'])->locale('id') : $from;
        $days = (int) $from->diffInDays($to) + 1;
        $shift = fn (int $n) => [
            'date' => $from->addDays($n)->toDateString(),
            'sampai' => $days > 1 ? $to->addDays($n)->toDateString() : '',
        ];

        $isToday = $days === 1 && $filters['date'] === DailyTask::today();

        return [
            'label' => $days === 1
                ? $from->isoFormat('dddd, D MMMM YYYY').($isToday ? ' (hari ini)' : '')
                : $from->isoFormat($from->year === $to->year ? 'D MMM' : 'D MMM YYYY').' – '.$to->isoFormat('D MMM YYYY')." ({$days} hari)",
            'isToday' => $isToday,
            'isRange' => $days > 1,
            'days' => $days,
            'prev' => $shift(-$days),
            'next' => $shift($days),
        ];
    }

    // ------------------------------------------------------------------

    /** Kolom agregat per kelompok progres (aturan sama dengan DailyTask::scopeProgress). */
    private function aggregateSql(): string
    {
        return "sum(case when daily_tasks.status = 'selesai' then 1 else 0 end) as done, "
            ."sum(case when daily_tasks.status = 'berjalan' or (daily_tasks.status = 'dijadwalkan' and daily_tasks.task_date >= ?) then 1 else 0 end) as pending, "
            ."sum(case when daily_tasks.status = 'dijadwalkan' and daily_tasks.task_date < ? then 1 else 0 end) as missed, "
            ."sum(case when daily_tasks.status = 'dibatalkan' then 1 else 0 end) as cancelled";
    }

    /** @return list<string> */
    private function aggregateBindings(): array
    {
        $today = DailyTask::today();

        return [$today, $today];
    }

    /** @return array{total: int, done: int, pending: int, missed: int, cancelled: int, percent: int} */
    private function numbers(?object $row): array
    {
        $total = (int) ($row->total ?? 0);
        $done = (int) ($row->done ?? 0);

        return [
            'total' => $total,
            'done' => $done,
            'pending' => (int) ($row->pending ?? 0),
            'missed' => (int) ($row->missed ?? 0),
            'cancelled' => (int) ($row->cancelled ?? 0),
            'percent' => self::percent($done, $total),
        ];
    }

    /** Persentase bulat; 0 bila total 0 (tanpa pembagian nol). */
    public static function percent(int $part, int $total): int
    {
        return $total > 0 ? (int) round($part / $total * 100) : 0;
    }
}
