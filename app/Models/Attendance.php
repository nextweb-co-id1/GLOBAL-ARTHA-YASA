<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Services\AttendanceStatusService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Absensi harian satu pengguna (ASM: masuk/pulang, Sales: pagi/sore). Satu baris per
 * user per tanggal (unique). Diisi lewat fitur absen di role masing-masing (nanti).
 * Status harian dihitung App\Services\AttendanceStatusService (tidak disimpan).
 *
 * @property Carbon $date
 * @property Carbon|null $check_in_at
 * @property Carbon|null $check_out_at
 */
class Attendance extends Model
{
    /** @use HasFactory<\Database\Factories\AttendanceFactory> */
    use HasFactory;

    public const TIMEZONE = 'Asia/Jakarta';

    public const PHOTO_DIR = 'attendances';

    protected $fillable = [
        'user_id',
        'date',
        'area_id',
        'check_in_at',
        'check_in_latitude',
        'check_in_longitude',
        'check_in_photo_path',
        'check_in_status',
        'late_minutes',
        'late_reason',
        'late_proof_path',
        'check_out_at',
        'check_out_latitude',
        'check_out_longitude',
        'check_out_photo_path',
        'notes',
        'verified_by',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class, // disimpan "Y-m-d"
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'verified_at' => 'datetime',
            'check_in_latitude' => 'float',
            'check_in_longitude' => 'float',
            'check_out_latitude' => 'float',
            'check_out_longitude' => 'float',
        ];
    }

    // ------------------------------------------------------------------
    // Relasi
    // ------------------------------------------------------------------

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    // ------------------------------------------------------------------
    // Accessor
    // ------------------------------------------------------------------

    /** Lama kerja, mis. "8 j 15 m". Null bila belum check-in/check-out. */
    protected function workDuration(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->check_in_at || ! $this->check_out_at || $this->check_out_at->lt($this->check_in_at)) {
                return null;
            }
            $minutes = (int) $this->check_in_at->diffInMinutes($this->check_out_at);

            return intdiv($minutes, 60).' j '.($minutes % 60).' m';
        });
    }

    /** Check-in lewat jam masuk + toleransi (config/attendance.php). */
    protected function isLate(): Attribute
    {
        return Attribute::get(fn () => $this->check_in_at !== null && $this->date !== null
            && AttendanceStatusService::isLateAt($this->check_in_at, $this->date->toDateString()));
    }

    protected function checkInPhotoUrl(): Attribute
    {
        return Attribute::get(fn () => self::photoUrl($this->check_in_photo_path));
    }

    protected function checkOutPhotoUrl(): Attribute
    {
        return Attribute::get(fn () => self::photoUrl($this->check_out_photo_path));
    }

    /** URL bukti terlambat (disk private, lewat private.files.show) atau null. */
    protected function lateProofUrl(): Attribute
    {
        return Attribute::get(fn () => filled($this->late_proof_path) && Storage::disk('private')->exists($this->late_proof_path)
            ? route('private.files.show', ['path' => $this->late_proof_path])
            : null);
    }

    /** Bukti terlambat berupa PDF (ditampilkan sebagai tautan, bukan gambar). */
    public function lateProofIsPdf(): bool
    {
        return str_ends_with(strtolower((string) $this->late_proof_path), '.pdf');
    }

    /** Jam lokal (WIB), mis. "07.45". */
    public static function time(?\DateTimeInterface $at): ?string
    {
        return $at ? Carbon::instance($at)->timezone(self::TIMEZONE)->format('H.i') : null;
    }

    /**
     * Durasi keterlambatan dalam jam & menit, mis. 80 -> "1 jam 20 menit", 45 -> "45 menit",
     * 120 -> "2 jam". 0 atau kurang -> "0 menit".
     */
    public static function lateLabel(?int $minutes): string
    {
        $minutes = max(0, (int) $minutes);
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        if ($hours === 0) {
            return $rest.' menit';
        }

        return $rest === 0 ? $hours.' jam' : $hours.' jam '.$rest.' menit';
    }

    /** Link Google Maps untuk koordinat, null bila tidak lengkap. */
    public static function mapUrl(?float $lat, ?float $lng): ?string
    {
        return $lat === null || $lng === null ? null : 'https://www.google.com/maps?q='.$lat.','.$lng;
    }

    private static function photoUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }
        $disk = Storage::disk('public');

        return $disk->exists($path) ? $disk->url($path) : null;
    }
}
