<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\Area;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Halaman "Absensi Pengguna" (role master, READ-ONLY): filter, baris harian, dan rekap
 * bulanan. Status per hari dihitung AttendanceStatusService.
 *
 * Pengguna yang dihitung: ASM & Sales yang aktif, approved, dan tidak terhapus.
 * Area pengguna: area akun (users.area_id); ASM tanpa area akun memakai area rotasi
 * (asm_area_rotations) yang berjalan pada periode itu.
 *
 * Query tetap: pengguna (+area), rotasi ASM, absensi, izin, dan cek "ada data" (tanpa N+1).
 */
class AttendanceReportService
{
    public const VIEWS = ['harian' => 'Harian', 'bulanan' => 'Rekap bulanan'];

    public const ROLES = [User::ROLE_ASM => 'ASM', User::ROLE_SALES => 'Sales'];

    public function __construct(private AttendanceStatusService $statuses) {}

    // =========================================================================
    // FILTER
    // =========================================================================

    /**
     * @param  array<string, mixed>  $query
     * @param  Collection<int, Area>  $areas  pilihan area
     * @return array{view: string, date: string, month: string, area: ?int, role: string, q: string}
     */
    public function filters(array $query, Collection $areas): array
    {
        $get = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        $today = AttendanceStatusService::today();

        $view = $get('tampilan');
        $date = $get('tanggal');
        $month = $get('bulan');
        $area = $get('area');
        $role = $get('role');

        $validDate = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1]);
        $validMonth = preg_match('/^(\d{4})-(\d{2})$/', $month, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12;

        return [
            'view' => array_key_exists($view, self::VIEWS) ? $view : 'harian',
            'date' => $validDate ? $date : $today,
            'month' => $validMonth ? $month : substr($today, 0, 7),
            'area' => ctype_digit($area) && $areas->contains('id', (int) $area) ? (int) $area : null,
            'role' => array_key_exists($role, self::ROLES) ? $role : '',
            'q' => mb_substr($get('q'), 0, 100),
        ];
    }

    // =========================================================================
    // HARIAN
    // =========================================================================

    /**
     * @param  array{date: string, area: ?int, role: string, q: string}  $filters
     * @return array<string, mixed>
     */
    public function daily(array $filters): array
    {
        $date = $filters['date'];
        $today = AttendanceStatusService::today();
        $users = $this->users($filters, $date, $date);
        $asmAreas = $this->asmAreaNames($users, $date, $date);
        $statuses = $this->statuses->forUsers($users, $date, ['area:id,name']);

        $rows = $users->map(function (User $user) use ($statuses, $asmAreas) {
            $s = $statuses->get($user->id);
            /** @var Attendance|null $a */
            $a = $s['attendance'];

            return [
                'user' => $user,
                'area' => $a?->area?->name ?? $this->userArea($user, $asmAreas),
                'status' => $s['status'],
                'attendance' => $a,
                'leave' => $s['leave'],
                'in' => Attendance::time($a?->check_in_at),
                'out' => Attendance::time($a?->check_out_at),
                'in_map' => $a ? Attendance::mapUrl($a->check_in_latitude, $a->check_in_longitude) : null,
                'out_map' => $a ? Attendance::mapUrl($a->check_out_latitude, $a->check_out_longitude) : null,
                'duration' => $a?->work_duration,
                'photos' => array_filter(['in' => $a?->check_in_photo_url, 'out' => $a?->check_out_photo_url]),
                'note' => $s['leave']?->reason ?? $a?->notes,
            ];
        });

        $count = fn (AttendanceStatus ...$st) => $rows->filter(fn ($r) => in_array($r['status'], $st, true))->count();
        $present = $count(AttendanceStatus::Hadir, AttendanceStatus::Terlambat);
        $holiday = $count(AttendanceStatus::Libur);

        // Urut: Tidak hadir / Belum absen, Terlambat, lainnya; dalam grup urut nama.
        $rank = fn (AttendanceStatus $s) => match ($s) {
            AttendanceStatus::TidakHadir, AttendanceStatus::BelumAbsen => 0,
            AttendanceStatus::Terlambat => 1,
            default => 2,
        };
        $sorted = $rows->sortBy([
            fn ($a, $b) => $rank($a['status']) <=> $rank($b['status']),
            fn ($a, $b) => strcasecmp($a['user']->name, $b['user']->name),
        ])->values();

        // Filter pencarian sebelum pagination
        $filtered = $this->search($sorted, $filters['q']);

        $day = CarbonImmutable::parse($date)->locale('id');

        return [
            'date' => $date,
            'dateLabel' => $day->isoFormat('dddd, D MMMM YYYY'),
            'isToday' => $date === $today,
            'isUpcoming' => $date >= $today, // belum lewat: "Belum absen", bukan "Tidak hadir"
            'isWorkDay' => AttendanceStatusService::isWorkDay($date),
            'prevDate' => $day->subDay()->toDateString(),
            'nextDate' => $day->addDay()->toDateString(),
            'rows' => $this->paginate($filtered),
            'total' => $filtered->count(),
            'stats' => [
                'present' => $present,
                'late' => $count(AttendanceStatus::Terlambat),
                'leave' => $count(AttendanceStatus::Cuti, AttendanceStatus::Sakit, AttendanceStatus::Izin),
                'absent' => $count(AttendanceStatus::TidakHadir),
                'pending' => $count(AttendanceStatus::BelumAbsen),
                'total' => $rows->count(),
                'percent' => AttendanceStatusService::percent($present, $rows->count() - $holiday) ?? 0,
            ],
            'hasData' => $this->hasData(),
        ];
    }

    // =========================================================================
    // REKAP BULANAN
    // =========================================================================

    /**
     * @param  array{month: string, area: ?int, role: string, q: string}  $filters
     * @return array<string, mixed>
     */
    public function monthly(array $filters): array
    {
        $start = CarbonImmutable::parse($filters['month'].'-01')->locale('id');
        $from = $start->toDateString();
        $to = $start->endOfMonth()->toDateString();

        $users = $this->users($filters, $from, $to);
        $asmAreas = $this->asmAreaNames($users, $from, $to);
        $recap = $this->statuses->monthlyRecap($users, $filters['month']);

        $rows = $users->map(fn (User $user) => ['user' => $user, 'area' => $this->userArea($user, $asmAreas)] + $recap->get($user->id))
            ->sortBy([
                // Kehadiran terendah dulu; tanpa hari kerja (null) di akhir.
                fn ($a, $b) => ($a['percent'] ?? PHP_INT_MAX) <=> ($b['percent'] ?? PHP_INT_MAX),
                fn ($a, $b) => strcasecmp($a['user']->name, $b['user']->name),
            ])->values();

        $total = [];
        foreach (['work_days', 'present', 'late', 'izin', 'sakit', 'cuti', 'absent'] as $key) {
            $total[$key] = (int) $rows->sum($key);
        }
        $total['percent'] = AttendanceStatusService::percent($total['present'], $total['work_days']);

        // Filter pencarian sebelum pagination
        $filtered = $this->search($rows, $filters['q']);

        return [
            'month' => $filters['month'],
            'monthLabel' => $start->isoFormat('MMMM YYYY'),
            'isCurrentMonth' => $filters['month'] === substr(AttendanceStatusService::today(), 0, 7),
            'rows' => $this->paginate($filtered),
            'total' => $filtered->count(),
            'totals' => $total,
            'hasData' => $this->hasData(),
        ];
    }

    // =========================================================================
    // Bantuan
    // =========================================================================

    /**
     * ASM & Sales operasional, difilter role dan area (area akun, atau untuk ASM: area
     * rotasi yang beririsan dengan periode).
     *
     * @param  array{area: ?int, role: string}  $filters
     * @return Collection<int, User>
     */
    private function users(array $filters, string $from, string $to): Collection
    {
        $roles = $filters['role'] !== '' ? [$filters['role']] : array_keys(self::ROLES);

        return User::query()
            ->operational()
            ->whereIn('role', $roles)
            ->when($filters['area'] !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('area_id', $filters['area'])
                ->orWhere(fn (Builder $asm) => $asm
                    ->where('role', User::ROLE_ASM)
                    ->whereExists(fn ($r) => $this->rotationsBetween($r->from('asm_area_rotations'), $from, $to)
                        ->whereColumn('asm_area_rotations.asm_id', 'users.id')
                        ->where('asm_area_rotations.area_id', $filters['area'])))))
            ->with('area:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'role', 'area_id']);
    }

    /**
     * Nama area rotasi per ASM (tanpa area akun) yang beririsan dengan periode (1 query).
     *
     * @return Collection<int, string> asm_id => "Area A, Area B"
     */
    private function asmAreaNames(Collection $users, string $from, string $to): Collection
    {
        $asmIds = $users->filter(fn (User $u) => $u->role === User::ROLE_ASM && $u->area_id === null)->pluck('id');
        if ($asmIds->isEmpty()) {
            return collect();
        }

        return $this->rotationsBetween(DB::table('asm_area_rotations'), $from, $to)
            ->join('areas', 'areas.id', '=', 'asm_area_rotations.area_id')
            ->whereIn('asm_area_rotations.asm_id', $asmIds)
            ->orderBy('areas.name')
            ->get(['asm_area_rotations.asm_id', 'areas.name'])
            ->groupBy('asm_id')
            ->map(fn (Collection $rows) => $rows->pluck('name')->unique()->implode(', '));
    }

    /** Rotasi (tidak terhapus) yang beririsan dengan [from, to] (end_date null = tanpa batas). */
    private function rotationsBetween($query, string $from, string $to)
    {
        return $query->whereNull('asm_area_rotations.deleted_at')
            ->whereDate('asm_area_rotations.start_date', '<=', $to)
            ->where(fn ($q) => $q->whereNull('asm_area_rotations.end_date')
                ->orWhereDate('asm_area_rotations.end_date', '>=', $from));
    }

    private function userArea(User $user, Collection $asmAreas): ?string
    {
        return $user->area?->name ?? $asmAreas->get($user->id);
    }

    /** Cari nama / username (tidak mengubah statistik). */
    private function search(Collection $rows, string $q): Collection
    {
        if ($q === '') {
            return $rows;
        }
        $needle = mb_strtolower(ltrim($q, '@'));

        return $rows->filter(fn ($r) => str_contains(mb_strtolower($r['user']->name), $needle)
            || str_contains(mb_strtolower((string) $r['user']->username), $needle))->values();
    }

    /** Sudah ada data absensi / izin sama sekali? (untuk empty state) */
    private function hasData(): bool
    {
        return Attendance::query()->exists() || LeaveRequest::query()->exists();
    }

    /**
     * Ubah Collection menjadi LengthAwarePaginator.
     * Per page: 10 (untuk pagination muncul lebih cepat).
     */
    private function paginate(Collection $items): LengthAwarePaginator
    {
        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $total = $items->count();
        
        // Jika halaman melebihi jumlah halaman, arahkan ke halaman terakhir
        $lastPage = max(1, (int) ceil($total / $perPage));
        if ($currentPage > $lastPage) {
            $currentPage = $lastPage;
        }

        $offset = ($currentPage - 1) * $perPage;
        $currentItems = $items->slice($offset, $perPage)->values();

        return new LengthAwarePaginator(
            $currentItems,
            $total,
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );
    }
}
