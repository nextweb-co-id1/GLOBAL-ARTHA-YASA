<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rotasi area Sales: satu sales bertugas di satu area dalam periode start_date s/d end_date.
 * end_date null = berjalan tanpa batas. Diatur ASM pemilik sales (users.asm_id).
 *
 * Aturan (dijaga App\Services\SalesRotationService):
 * - Satu SALES hanya satu area pada periode yang sama (periode sales yang sama tidak beririsan).
 * - Satu area boleh berisi banyak sales.
 *
 * Status dihitung dari tanggal (zona waktu Asia/Jakarta), sama dengan AsmAreaRotation:
 * - terjadwal : start_date > hari ini
 * - berjalan  : start_date <= hari ini dan (end_date null atau end_date >= hari ini)
 * - selesai   : end_date < hari ini
 *
 * @property CarbonInterface $start_date
 * @property CarbonInterface|null $end_date
 */
class SalesAreaRotation extends Model
{
    /** @use HasFactory<\Database\Factories\SalesAreaRotationFactory> */
    use HasFactory;

    public const TIMEZONE = AsmAreaRotation::TIMEZONE;

    public const STATUS_SCHEDULED = AsmAreaRotation::STATUS_SCHEDULED;

    public const STATUS_RUNNING = AsmAreaRotation::STATUS_RUNNING;

    public const STATUS_FINISHED = AsmAreaRotation::STATUS_FINISHED;

    public const STATUS_LABELS = [
        self::STATUS_RUNNING => 'Berjalan',
        self::STATUS_SCHEDULED => 'Terjadwal',
        self::STATUS_FINISHED => 'Selesai',
    ];

    protected $fillable = [
        'sales_id',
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

    /** Tanggal hari ini (WIB), Y-m-d. */
    public static function today(): string
    {
        return AsmAreaRotation::today();
    }

    // ---------------------------------------------------------------------
    // Relasi
    // ---------------------------------------------------------------------

    public function sales(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_id')->withTrashed();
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

    /** "1 Nov 2026 – 31 Jan 2027" atau "1 Nov 2026 – sekarang". */
    protected function periodLabel(): Attribute
    {
        return Attribute::get(fn () => self::formatDate($this->start_date).' – '
            .($this->end_date ? self::formatDate($this->end_date) : 'sekarang'));
    }

    public static function formatDate(?CarbonInterface $date): ?string
    {
        return AsmAreaRotation::formatDate($date);
    }

    // ---------------------------------------------------------------------
    // Scope
    // ---------------------------------------------------------------------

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
     * Rotasi lain milik SALES yang sama yang periodenya beririsan dengan [$start, $end]
     * ($end null = tanpa batas). Beririsan jika awal_lain <= akhir_ini DAN
     * (akhir_lain null ATAU akhir_lain >= awal_ini).
     */
    public function scopeOverlappingForSales(Builder $query, int $salesId, string $start, ?string $end, ?int $ignoreId = null): void
    {
        $query->where('sales_id', $salesId)
            ->when($end !== null, fn (Builder $q) => $q->whereDate('start_date', '<=', $end))
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start))
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId));
    }

    /** Rotasi milik sales dari ASM tertentu (users.asm_id), termasuk sales nonaktif/terhapus. */
    public function scopeOwnedByAsm(Builder $query, int $asmId): void
    {
        $query->whereIn('sales_id', User::withTrashed()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asmId)
            ->select('id'));
    }

    /** Urutan status: berjalan, terjadwal, selesai. */
    public function scopeOrderByStatus(Builder $query): void
    {
        $today = self::today();

        $query->orderByRaw(
            'CASE WHEN DATE(start_date) > ? THEN 2 WHEN end_date IS NOT NULL AND DATE(end_date) < ? THEN 3 ELSE 1 END',
            [$today, $today]
        );
    }
}
