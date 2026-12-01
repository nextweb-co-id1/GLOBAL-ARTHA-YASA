<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Logika absen masuk/pulang untuk ASM dan Sales (nanti).
 * Foto disimpan di storage/app/private/attendances, diakses lewat route terproteksi.
 */
class AttendanceService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const PHOTO_DISK = 'public';

    public const PHOTO_DIR = 'attendances';

    /** Bukti terlambat (disk private). */
    public const LATE_PROOF_DIR = 'attendance-late-proofs';

    /**
     * Batas absen datang tepat waktu hari ini (jam masuk + toleransi, WIB). Lewat dari menit ini
     * = terlambat (lihat calculateLateStatus: check-in dibulatkan ke bawah per menit).
     */
    public function lateDeadline(?string $date = null): CarbonImmutable
    {
        $date ??= CarbonImmutable::now(self::TIMEZONE)->toDateString();
        $startTime = (string) $this->settings->get('attendance_start_time', '08:00');
        $tolerance = max(0, min(120, (int) $this->settings->get('attendance_late_tolerance', 0)));
        [$hour, $minute] = array_map('intval', explode(':', $startTime) + [1 => 0]);

        return CarbonImmutable::parse($date, self::TIMEZONE)->setTime($hour, $minute)->addMinutes($tolerance);
    }

    public function __construct(private SettingService $settings) {}

    /**
     * Sebutan absen sesuai peran: Sales "absen pagi/sore" (dokumen alur), lainnya "absen masuk/pulang".
     */
    public static function label(User $user, string $kind): string
    {
        if ($user->isSales()) {
            return $kind === 'in' ? 'absen pagi' : 'absen sore';
        }

        return $kind === 'in' ? 'absen masuk' : 'absen pulang';
    }

    /**
     * Absen masuk. Waktu check-in diambil dari server (WIB).
     * Status terlambat dihitung dan disimpan (tidak dihitung ulang bila pengaturan berubah).
     *
     * Bila terlambat: $lateReason & $lateProof (opsional) disimpan. Dengan $requireLateReason = true
     * (Sales), absen terlambat tanpa alasan (min. 5 karakter) ditolak.
     *
     * @throws \InvalidArgumentException bila sudah absen masuk hari ini / terlambat tanpa alasan
     */
    public function checkIn(
        User $user,
        UploadedFile $photo,
        float $latitude,
        float $longitude,
        ?string $lateReason = null,
        ?UploadedFile $lateProof = null,
        bool $requireLateReason = false,
    ): Attendance {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $date = $now->toDateString();

        $existing = Attendance::query()
            ->where('user_id', $user->id)
            ->where('date', $date)
            ->first();

        if ($existing?->check_in_at !== null) {
            throw new \InvalidArgumentException('Anda sudah '.self::label($user, 'in').' hari ini.');
        }

        [$status, $lateMinutes] = $this->calculateLateStatus($now, $date);

        $lateReason = trim((string) $lateReason);
        if ($status === 'terlambat' && $requireLateReason && mb_strlen($lateReason) < 5) {
            throw new \InvalidArgumentException('Anda terlambat '.Attendance::lateLabel($lateMinutes).'. Alasan terlambat wajib diisi (minimal 5 karakter).');
        }
        // Alasan & bukti hanya dicatat bila memang terlambat.
        $lateProofPath = $status === 'terlambat' ? $lateProof?->store(self::LATE_PROOF_DIR, 'private') : null;

        $photoPath = $this->storePhoto($photo, $user->id, $date, 'in');

        $data = [
            'user_id' => $user->id,
            'date' => $date,
            // Sales: area tempat bertugas hari ini (rotasi/penempatan aktif); lainnya: area di profil.
            'area_id' => $user->isSales() ? ($user->currentArea()?->id ?? $user->area_id) : $user->area_id,
            // Simpan dalam zona aplikasi (UTC): Eloquent menulis jam dinding apa adanya, jadi jam WIB
            // tanpa konversi akan terbaca +7 jam saat ditampilkan (Attendance::time()).
            'check_in_at' => $now->setTimezone(config('app.timezone')),
            'check_in_latitude' => $latitude,
            'check_in_longitude' => $longitude,
            'check_in_photo_path' => $photoPath,
            'check_in_status' => $status,
            'late_minutes' => $lateMinutes,
            'late_reason' => $status === 'terlambat' && $lateReason !== '' ? $lateReason : null,
            'late_proof_path' => $lateProofPath,
        ];

        if ($existing) {
            $existing->update($data);

            return $existing->fresh();
        }

        return Attendance::query()->create($data);
    }

    /**
     * Absen pulang. Hanya bisa setelah absen masuk di hari yang sama.
     *
     * @throws \InvalidArgumentException bila belum absen masuk atau sudah absen pulang
     */
    public function checkOut(User $user, UploadedFile $photo, float $latitude, float $longitude): Attendance
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $date = $now->toDateString();

        $attendance = Attendance::query()
            ->where('user_id', $user->id)
            ->where('date', $date)
            ->first();

        if (! $attendance || $attendance->check_in_at === null) {
            throw new \InvalidArgumentException('Anda belum '.self::label($user, 'in').' hari ini.');
        }

        if ($attendance->check_out_at !== null) {
            throw new \InvalidArgumentException('Anda sudah '.self::label($user, 'out').' hari ini.');
        }

        $photoPath = $this->storePhoto($photo, $user->id, $date, 'out');

        $attendance->update([
            'check_out_at' => $now->setTimezone(config('app.timezone')),
            'check_out_latitude' => $latitude,
            'check_out_longitude' => $longitude,
            'check_out_photo_path' => $photoPath,
        ]);

        return $attendance->fresh();
    }

    /**
     * Hitung status terlambat dan jumlah menit keterlambatan.
     * Bandingkan jam check-in (WIB, per menit, detik diabaikan) dengan jam masuk + toleransi.
     * Jam masuk dan toleransi dibaca dari settings (bisa diubah Master).
     *
     * @return array{0: 'tepat_waktu'|'terlambat', 1: int} [status, late_minutes]
     */
    public function calculateLateStatus(CarbonImmutable $checkInTime, string $date): array
    {
        $deadline = $this->lateDeadline($date);

        // Bulatkan check-in ke bawah per menit (detik diabaikan)
        $checkIn = $checkInTime->timezone(self::TIMEZONE)->startOfMinute();

        if ($checkIn->lte($deadline)) {
            return ['tepat_waktu', 0];
        }

        $lateMinutes = (int) $deadline->diffInMinutes($checkIn);

        return ['terlambat', $lateMinutes];
    }

    /**
     * Absensi hari ini untuk user.
     */
    public function getTodayAttendance(User $user): ?Attendance
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();

        return Attendance::query()
            ->where('user_id', $user->id)
            ->where('date', $today)
            ->first();
    }

    /**
     * Riwayat absensi x hari terakhir (termasuk hari ini), urutkan terbaru dulu.
     *
     * @return \Illuminate\Support\Collection<int, Attendance>
     */
    public function getRecentHistory(User $user, int $days = 7): \Illuminate\Support\Collection
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();
        $from = CarbonImmutable::parse($today, self::TIMEZONE)->subDays($days - 1)->toDateString();

        return Attendance::query()
            ->where('user_id', $user->id)
            ->whereBetween('date', [$from, $today])
            ->orderByDesc('date')
            ->get();
    }

    /**
     * Simpan foto absensi ke storage public (untuk akses langsung via URL).
     */
    private function storePhoto(UploadedFile $photo, int $userId, string $date, string $type): string
    {
        $disk = Storage::disk(self::PHOTO_DISK);
        $filename = sprintf('%s_%s_%s_%s.%s', $userId, str_replace('-', '', $date), $type, uniqid(), $photo->getClientOriginalExtension());
        $path = self::PHOTO_DIR.'/'.$filename;

        $disk->put($path, $photo->get());

        return $path;
    }

    // =========================================================================
    // Rekap Bulanan
    // =========================================================================

    /**
     * Rekap absensi banyak user dalam satu periode.
     * Hanya hari kerja sampai hari ini yang dihitung (hari belum lewat diabaikan).
     * Hari sebelum joined_at user juga diabaikan.
     *
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return \Illuminate\Support\Collection<int, array{
     *     user: User,
     *     work_days: int,
     *     present: int,
     *     late_days: int,
     *     late_minutes: int,
     *     absent: int,
     *     cuti: int,
     *     izin: int,
     *     sakit: int,
     *     no_check_out: int,
     *     percent: ?int,
     *     days: array<string, array>
     * }>
     */
    public function monthlyRecap(\Illuminate\Support\Collection $users, string $from, string $to): \Illuminate\Support\Collection
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->toDateString();
        $userIds = $users->pluck('id')->values();

        // Query semua absensi dalam periode
        $attendances = Attendance::query()
            ->whereIn('user_id', $userIds)
            ->whereBetween('date', [$from, min($to, $today)])
            ->get()
            ->groupBy('user_id')
            ->map(fn ($items) => $items->keyBy(fn ($a) => $a->date->toDateString()));

        // Query semua leave yang overlap dengan periode
        $leaves = \App\Models\LeaveRequest::query()
            ->approved()
            ->overlapping($from, min($to, $today))
            ->whereIn('user_id', $userIds)
            ->get()
            ->groupBy('user_id');

        $workDays = $this->getWorkDays();

        return $users->map(function (User $user) use ($from, $to, $today, $attendances, $leaves, $workDays) {
            $userAttendances = $attendances->get($user->id, collect());
            $userLeaves = $leaves->get($user->id, collect());

            $stats = [
                'work_days' => 0,
                'present' => 0,
                'late_days' => 0,
                'late_minutes' => 0,
                'absent' => 0,
                'cuti' => 0,
                'izin' => 0,
                'sakit' => 0,
                'no_check_out' => 0,
                'days' => [],
            ];

            $start = CarbonImmutable::parse($from, self::TIMEZONE);
            $end = CarbonImmutable::parse(min($to, $today), self::TIMEZONE);
            $joinedAt = $user->joined_at ? CarbonImmutable::parse($user->joined_at, self::TIMEZONE) : null;

            for ($date = $start; $date->lte($end); $date = $date->addDay()) {
                $dateStr = $date->toDateString();
                
                // Skip jika sebelum bergabung atau bukan hari kerja
                if ($joinedAt && $date->lt($joinedAt)) {
                    continue;
                }

                $isWorkDay = in_array($date->dayOfWeekIso, $workDays, true);
                if (!$isWorkDay) {
                    continue;
                }

                $attendance = $userAttendances->get($dateStr);
                $leave = $userLeaves->first(fn ($l) => $l->covers($dateStr));

                $stats['work_days']++;

                if ($leave) {
                    // Ada leave yang disetujui
                    match ($leave->type->value) {
                        'cuti' => $stats['cuti']++,
                        'izin' => $stats['izin']++,
                        'sakit' => $stats['sakit']++,
                        default => null,
                    };
                } elseif ($attendance && $attendance->check_in_at) {
                    // Hadir
                    $stats['present']++;
                    
                    if ($attendance->check_in_status === 'terlambat') {
                        $stats['late_days']++;
                        $stats['late_minutes'] += $attendance->late_minutes ?? 0;
                    }

                    if (!$attendance->check_out_at) {
                        $stats['no_check_out']++;
                    }
                } else {
                    // Tidak hadir
                    $stats['absent']++;
                }

                $stats['days'][$dateStr] = [
                    'attendance' => $attendance,
                    'leave' => $leave,
                    'is_work_day' => $isWorkDay,
                ];
            }

            // Persentase: Hadir / (Hari Kerja - Cuti/Izin/Sakit) × 100%
            $effectiveWorkDays = $stats['work_days'] - $stats['cuti'] - $stats['izin'] - $stats['sakit'];
            $stats['percent'] = $effectiveWorkDays > 0 ? (int) round(($stats['present'] / $effectiveWorkDays) * 100) : null;

            return array_merge(['user' => $user], $stats);
        });
    }

    /**
     * Get work days dari settings (default Senin-Sabtu: 1,2,3,4,5,6).
     *
     * @return array<int>
     */
    private function getWorkDays(): array
    {
        $workDays = (string) $this->settings->get('attendance_work_days', '1,2,3,4,5,6');
        
        return array_values(array_map('intval', array_filter(
            explode(',', $workDays),
            fn ($day) => ctype_digit(trim($day)) && (int) trim($day) >= 1 && (int) trim($day) <= 7
        )));
    }
}
