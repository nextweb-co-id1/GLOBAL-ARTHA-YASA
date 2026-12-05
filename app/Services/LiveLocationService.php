<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Attendance;
use App\Models\DailyTask;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sharelive pengguna (Tagging Map master): lokasi TERAKHIR yang diketahui untuk setiap
 * pengguna lapangan aktif (ASM & Sales).
 *
 * Tidak ada pelacakan GPS terus-menerus: "lokasi terakhir" = titik GPS terbaru yang dihasilkan
 * pengguna dalam periode, dari absen masuk/pagi, absen pulang/sore, check-in kunjungan outlet,
 * dan check-out kunjungan (bila ada koordinatnya). Hanya akun operasional (aktif + disetujui).
 *
 * Status: "aktif" bila titik terakhir <= ACTIVE_MINUTES menit lalu, selain itu "tidak_aktif".
 * Titik sebelum awal periode (hari ini 00.00 WIB, atau 6 hari sebelumnya untuk "7 hari") tidak
 * dipakai: pengguna itu masuk daftar "belum ada lokasi" dan tidak tampil di peta.
 */
class LiveLocationService
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Role yang dipantau (pengguna lapangan). */
    public const ROLES = [User::ROLE_ASM, User::ROLE_SALES];

    /** Batas status Aktif (menit sejak titik terakhir). */
    public const ACTIVE_MINUTES = 5;

    public const STATUS_ACTIVE = 'aktif';

    public const STATUS_INACTIVE = 'tidak_aktif';

    public const PERIOD_TODAY = 'today';

    public const PERIOD_WEEK = '7d';

    public const PERIODS = [
        self::PERIOD_TODAY => 'Hari ini',
        self::PERIOD_WEEK => '7 hari terakhir',
    ];

    public const SOURCE_CHECK_IN = 'absen_masuk';

    public const SOURCE_CHECK_OUT = 'absen_pulang';

    public const SOURCE_VISIT_IN = 'kunjungan_masuk';

    public const SOURCE_VISIT_OUT = 'kunjungan_keluar';

    /** Urutan bila dua titik berjam sama: yang lebih "akhir" dalam alur kerja menang. */
    private const SOURCE_RANK = [
        self::SOURCE_CHECK_IN => 0,
        self::SOURCE_VISIT_IN => 1,
        self::SOURCE_VISIT_OUT => 2,
        self::SOURCE_CHECK_OUT => 3,
    ];

    /**
     * Satu baris per pengguna lapangan aktif. Yang punya lokasi diurutkan dari yang terbaru,
     * lalu yang belum punya lokasi (urut nama).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function locations(string $period = self::PERIOD_TODAY, ?string $role = null, ?int $areaId = null): Collection
    {
        $roles = $role !== null && in_array($role, self::ROLES, true) ? [$role] : self::ROLES;

        $users = User::query()
            ->operational()
            ->whereIn('role', $roles)
            ->with('area:id,name')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'role', 'area_id']);

        if ($users->isEmpty()) {
            return collect();
        }

        $ids = $users->modelKeys();
        $todayWib = CarbonImmutable::parse(DailyTask::today(), self::TIMEZONE)->startOfDay();
        $start = $period === self::PERIOD_WEEK ? $todayWib->subDays(6) : $todayWib;
        $startUtc = $start->utc();

        $points = $this->attendancePoints($ids, $start, $users)
            ->concat($this->visitPoints($ids, $startUtc))
            ->filter(fn (array $p) => $p['at']->greaterThanOrEqualTo($startUtc))
            ->groupBy('user_id')
            ->map(fn (Collection $group) => $group
                ->sort(fn (array $a, array $b) => [$b['at']->getTimestamp(), $b['rank']] <=> [$a['at']->getTimestamp(), $a['rank']])
                ->first());

        $running = Visit::query()
            ->running()
            ->whereIn('user_id', $ids)
            ->where('check_in_at', '>=', $startUtc)
            ->with('outlet:id,name')
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->get(['id', 'user_id', 'outlet_id', 'check_in_at'])
            ->unique('user_id')
            ->keyBy('user_id');

        $todayDate = $todayWib->toDateString();

        return $users
            ->map(fn (User $u) => $this->present($u, $points->get($u->id), $running->get($u->id), $todayDate))
            ->when($areaId !== null, fn (Collection $rows) => $rows->where('area_id', $areaId))
            ->sort(function (array $a, array $b) {
                if ($a['has_location'] !== $b['has_location']) {
                    return $a['has_location'] ? -1 : 1;
                }

                return $a['has_location']
                    ? strcmp((string) $b['recorded_at'], (string) $a['recorded_at'])
                    : strcmp(mb_strtolower($a['name']), mb_strtolower($b['name']));
            })
            ->values();
    }

    /**
     * @param  list<int>  $ids
     * @param  Collection<int, User>  $users
     * @return Collection<int, array<string, mixed>>
     */
    private function attendancePoints(array $ids, CarbonImmutable $start, Collection $users): Collection
    {
        $roles = $users->pluck('role', 'id');

        return Attendance::query()
            ->whereIn('user_id', $ids)
            ->where('date', '>=', $start->toDateString())
            ->where(fn ($q) => $q->whereNotNull('check_in_latitude')->orWhereNotNull('check_out_latitude'))
            ->with('area:id,name')
            ->get(['id', 'user_id', 'area_id', 'check_in_at', 'check_in_latitude', 'check_in_longitude', 'check_out_at', 'check_out_latitude', 'check_out_longitude'])
            ->flatMap(function (Attendance $a) use ($roles) {
                $sales = $roles->get($a->user_id) === User::ROLE_SALES;
                $out = [];

                if ($a->check_in_at && $a->check_in_latitude !== null && $a->check_in_longitude !== null) {
                    $out[] = $this->point($a->user_id, $a->check_in_latitude, $a->check_in_longitude, $a->check_in_at,
                        self::SOURCE_CHECK_IN, $sales ? 'Absen pagi' : 'Absen masuk', $a->area);
                }
                if ($a->check_out_at && $a->check_out_latitude !== null && $a->check_out_longitude !== null) {
                    $out[] = $this->point($a->user_id, $a->check_out_latitude, $a->check_out_longitude, $a->check_out_at,
                        self::SOURCE_CHECK_OUT, $sales ? 'Absen sore' : 'Absen pulang', $a->area);
                }

                return $out;
            });
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    private function visitPoints(array $ids, CarbonImmutable $startUtc): Collection
    {
        return Visit::query()
            ->whereIn('user_id', $ids)
            ->where(fn ($q) => $q->where('check_in_at', '>=', $startUtc)->orWhere('check_out_at', '>=', $startUtc))
            ->with(['outlet:id,name', 'area:id,name'])
            ->get(['id', 'user_id', 'outlet_id', 'area_id', 'check_in_at', 'check_in_latitude', 'check_in_longitude', 'check_out_at', 'check_out_latitude', 'check_out_longitude'])
            ->flatMap(function (Visit $v) {
                $outlet = $v->outlet?->name ?? 'outlet';
                $out = [$this->point($v->user_id, $v->check_in_latitude, $v->check_in_longitude, $v->check_in_at,
                    self::SOURCE_VISIT_IN, "Check-in outlet {$outlet}", $v->area)];

                if ($v->check_out_at && $v->check_out_latitude !== null && $v->check_out_longitude !== null) {
                    $out[] = $this->point($v->user_id, $v->check_out_latitude, $v->check_out_longitude, $v->check_out_at,
                        self::SOURCE_VISIT_OUT, "Check-out outlet {$outlet}", $v->area);
                }

                return $out;
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function point(int $userId, ?float $lat, ?float $lng, \DateTimeInterface $at, string $source, string $label, ?Area $area): array
    {
        return [
            'user_id' => $userId,
            'lat' => $lat,
            'lng' => $lng,
            'at' => CarbonImmutable::instance($at)->utc(),
            'source' => $source,
            'label' => $label,
            'rank' => self::SOURCE_RANK[$source],
            'area' => $area,
        ];
    }

    /**
     * Field yang dikirim ke peta (dibatasi; tanpa data pribadi lain).
     *
     * @param  array<string, mixed>|null  $point
     * @return array<string, mixed>
     */
    private function present(User $u, ?array $point, ?Visit $running, string $todayDate): array
    {
        $hasLocation = $point !== null && $point['lat'] !== null && $point['lng'] !== null;
        $area = ($hasLocation ? $point['area'] : null) ?? $u->area;
        $at = $hasLocation ? $point['at']->setTimezone(self::TIMEZONE) : null;
        $secondsAgo = $at === null ? null : max(0, Carbon::now()->getTimestamp() - $at->getTimestamp());

        return [
            'id' => $u->id,
            'name' => $u->name,
            'role' => $u->role,
            'role_label' => $u->roleLabel(),
            'area_id' => $area?->id,
            'area' => $area?->name,
            'has_location' => $hasLocation,
            'latitude' => $hasLocation ? round((float) $point['lat'], 7) : null,
            'longitude' => $hasLocation ? round((float) $point['lng'], 7) : null,
            'source' => $hasLocation ? $point['source'] : null,
            'source_label' => $hasLocation ? $point['label'] : null,
            'recorded_at' => $at?->toIso8601String(),
            'time' => $at?->format('H.i'),
            'date' => $at?->toDateString(),
            'is_today' => $at !== null && $at->toDateString() === $todayDate,
            'minutes_ago' => $secondsAgo === null ? null : intdiv($secondsAgo, 60),
            'status' => $secondsAgo === null ? null
                : ($secondsAgo <= self::ACTIVE_MINUTES * 60 ? self::STATUS_ACTIVE : self::STATUS_INACTIVE),
            'in_visit' => $running !== null,
            'visit' => $running === null ? null : [
                'id' => $running->id,
                'outlet' => $running->outlet?->name,
                'since' => Carbon::instance($running->check_in_at)->timezone(self::TIMEZONE)->format('H.i'),
                'url' => route('master.visits.show', $running),
            ],
        ];
    }
}
