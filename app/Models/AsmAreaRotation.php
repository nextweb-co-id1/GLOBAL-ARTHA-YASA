<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Rotasi area ASM: satu ASM memegang satu area dalam periode start_date s/d end_date.
 * end_date null = berjalan tanpa batas.
 *
 * Aturan (dijaga AsmRotationService):
 * - Satu area BOLEH dipegang beberapa ASM pada tanggal yang sama.
 * - Satu ASM BOLEH memegang beberapa area sekaligus, tetapi TIDAK BOLEH punya dua rotasi di
 *   AREA YANG SAMA dengan tanggal beririsan.
 * - Hapus = soft delete (deleted_at): tidak tampil di daftar dan tidak dipakai AsmScope.
 *
 * Status dihitung dari tanggal (zona waktu Asia/Jakarta):
 * - terjadwal : start_date > hari ini
 * - berjalan  : start_date <= hari ini dan (end_date null atau end_date >= hari ini)
 * - selesai   : end_date < hari ini
 *
 * @property CarbonInterface $start_date
 * @property CarbonInterface|null $end_date
 */
class AsmAreaRotation extends Model
{
    /** @use HasFactory<\Database\Factories\AsmAreaRotationFactory> */
    use HasFactory;
    use SoftDeletes;

    public const TIMEZONE = 'Asia/Jakarta';

    public const STATUS_SCHEDULED = 'terjadwal';

    public const STATUS_RUNNING = 'berjalan';

    public const STATUS_FINISHED = 'selesai';

    public const STATUS_LABELS = [
        self::STATUS_RUNNING => 'Berjalan',
        self::STATUS_SCHEDULED => 'Akan datang',
        self::STATUS_FINISHED => 'Selesai',
    ];

    protected $fillable = [
        'asm_id',
        'area_id',
        'start_date',
        'end_date',
        'notes',
        'created_by',
        'ended_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * Tanggal hari ini (WIB) dalam format Y-m-d, dipakai semua perhitungan status.
     */
    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    // ---------------------------------------------------------------------
    // Relasi
    // ---------------------------------------------------------------------

    public function asm(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asm_id')->withTrashed();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }

    // ---------------------------------------------------------------------
    // Status & label
    // ---------------------------------------------------------------------

    /**
     * Status pada tanggal tertentu (default hari ini).
     */
    public function statusOn(?string $date = null): string
    {
        $date ??= self::today();

        return match (true) {
            $this->start_date->toDateString() > $date => self::STATUS_SCHEDULED,
            $this->end_date !== null && $this->end_date->toDateString() < $date => self::STATUS_FINISHED,
            default => self::STATUS_RUNNING,
        };
    }

    protected function status(): Attribute
    {
        return Attribute::get(fn () => $this->statusOn());
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => self::STATUS_LABELS[$this->status]);
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function isRunning(): bool
    {
        return $this->status === self::STATUS_RUNNING;
    }

    public function isFinished(): bool
    {
        return $this->status === self::STATUS_FINISHED;
    }

    /**
     * Durasi periode, mis. "3 bulan 12 hari"; tanpa tanggal selesai: "Sejak 1 Nov 2026".
     * Dihitung inklusif (1–1 Nov = 1 hari).
     */
    protected function durationLabel(): Attribute
    {
        return Attribute::get(function () {
            if ($this->end_date === null) {
                return 'Sejak '.self::formatDate($this->start_date);
            }

            $start = CarbonImmutable::parse($this->start_date->toDateString());
            $end = CarbonImmutable::parse($this->end_date->toDateString())->addDay();
            $diff = $start->diff($end);

            $parts = [];
            if ($diff->y > 0) {
                $parts[] = $diff->y.' tahun';
            }
            if ($diff->m > 0) {
                $parts[] = $diff->m.' bulan';
            }
            if ($diff->d > 0) {
                $parts[] = $diff->d.' hari';
            }

            return $parts === [] ? '1 hari' : implode(' ', $parts);
        });
    }

    /**
     * Durasi dalam hari (inklusif: 1–1 Nov = 1 hari). Tanpa tanggal selesai: null.
     */
    protected function durationDays(): Attribute
    {
        return Attribute::get(fn () => $this->end_date === null ? null
            : (int) CarbonImmutable::parse($this->start_date->toDateString())
                ->diffInDays(CarbonImmutable::parse($this->end_date->toDateString())) + 1);
    }

    /**
     * Periode, mis. "1 Nov 2026 – 31 Jan 2027" atau "1 Nov 2026 – sekarang".
     */
    protected function periodLabel(): Attribute
    {
        return Attribute::get(fn () => self::formatDate($this->start_date).' – '
            .($this->end_date ? self::formatDate($this->end_date) : 'sekarang'));
    }

    public static function formatDate(?CarbonInterface $date): ?string
    {
        return $date?->locale('id')->isoFormat('D MMM YYYY');
    }

    // ---------------------------------------------------------------------
    // Scope
    // ---------------------------------------------------------------------

    /**
     * Rotasi yang berjalan pada tanggal tertentu.
     */
    public function scopeActiveOn(Builder $query, ?string $date = null): void
    {
        $date ??= self::today();

        $query->whereDate('start_date', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date));
    }

    public function scopeScheduled(Builder $query): void
    {
        $query->whereDate('start_date', '>', self::today());
    }

    public function scopeRunning(Builder $query): void
    {
        $query->activeOn(self::today());
    }

    public function scopeFinished(Builder $query): void
    {
        $query->whereNotNull('end_date')->whereDate('end_date', '<', self::today());
    }

    /**
     * Rotasi lain di area yang sama yang periodenya beririsan dengan [$start, $end]
     * ($end null = tanpa batas). Dua periode beririsan jika
     * awal_lain <= akhir_ini DAN (akhir_lain null ATAU akhir_lain >= awal_ini).
     */
    public function scopeOverlapping(Builder $query, int $areaId, string $start, ?string $end, ?int $ignoreId = null): void
    {
        $query->where('area_id', $areaId)
            ->when($end !== null, fn (Builder $q) => $q->whereDate('start_date', '<=', $end))
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start))
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId));
    }

    /**
     * Rotasi lain milik ASM yang sama DI AREA YANG SAMA yang periodenya beririsan dengan
     * [$start, $end] ($end null = tanpa batas). Hanya kombinasi ASM + area + tanggal ini yang
     * bentrok; ASM yang sama di area lain pada tanggal yang sama boleh.
     */
    public function scopeOverlappingForAsm(Builder $query, int $asmId, int $areaId, string $start, ?string $end, ?int $ignoreId = null): void
    {
        $query->where('asm_id', $asmId)
            ->where('area_id', $areaId)
            ->when($end !== null, fn (Builder $q) => $q->whereDate('start_date', '<=', $end))
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start))
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId));
    }

    /**
     * Rotasi yang periodenya beririsan dengan rentang tanggal [$from, $to] (filter daftar).
     * Salah satu batas boleh null (tanpa batas di sisi itu).
     */
    public function scopeIntersecting(Builder $query, ?string $from, ?string $to): void
    {
        $query->when($to !== null, fn (Builder $q) => $q->whereDate('start_date', '<=', $to))
            ->when($from !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereNull('end_date')->orWhereDate('end_date', '>=', $from)));
    }

    /**
     * Urutan status: berjalan, akan datang (terjadwal), selesai (dihitung dari tanggal).
     */
    public function scopeOrderByStatus(Builder $query): void
    {
        $today = self::today();

        $query->orderByRaw(
            // DATE() supaya aman di MySQL & SQLite (SQLite menyimpan "Y-m-d H:i:s").
            'CASE WHEN DATE(start_date) > ? THEN 2 WHEN end_date IS NOT NULL AND DATE(end_date) < ? THEN 3 ELSE 1 END',
            [$today, $today]
        );
    }
}
