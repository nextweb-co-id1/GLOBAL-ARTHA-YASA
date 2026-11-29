<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Services\OutletChangeRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan perubahan data outlet dari ASM/Sales. Dibuat lewat
 * App\Services\OutletChangeRequestService, diterapkan ke outlet saat disetujui Master
 * (OutletChangeApprovalHandler).
 *
 * changes: {"field": {"old": nilai saat diajukan, "new": nilai yang diajukan}}, hanya field
 * yang berubah dan diizinkan (config approvals.outlet_change_fields).
 */
class OutletChangeRequest extends Model
{
    use HasFactory;
    /** Label field yang bisa diajukan. */
    public const FIELD_LABELS = [
        'name' => 'Nama outlet',
        'owner_name' => 'Nama pemilik',
        'phone' => 'Nomor WhatsApp',
        'type' => 'Tipe outlet',
        'address' => 'Alamat',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
    ];

    protected $fillable = [
        'outlet_id',
        'submitted_by',
        'changes',
        'reason',
        'status',
        'decided_by',
        'decided_at',
        'rejection_note',
        'applied_at',
        'photo_path',
        'cancelled_at',
    ];

    /** Folder foto pengajuan di disk privat (lihat photoDisk()). */
    public const PHOTO_DIR = 'outlet-change-requests';

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'status' => RequestStatus::class,
            'decided_at' => 'datetime',
            'applied_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Disk foto yang diajukan: privat (tidak bisa dibuka lewat URL publik). Foto baru
     * disalin ke disk public (foto outlet) hanya saat pengajuan disetujui.
     */
    public static function photoDisk(): string
    {
        return 'local';
    }

    public function hasPhoto(): bool
    {
        return filled($this->photo_path);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function scopePending(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), RequestStatus::Pending->value);
    }

    public function isPending(): bool
    {
        return $this->status === RequestStatus::Pending;
    }

    /**
     * Isi kolom changes. Di DALAM model selalu pakai ini (bukan $this->changes): Eloquent
     * punya properti internal protected $changes yang menimpa akses atribut dari dalam class.
     * Dari luar model, $request->changes tetap aman.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function changeSet(): array
    {
        return (array) ($this->getAttribute('changes') ?? []);
    }

    /** Koordinat ikut diajukan berubah? */
    public function changesLocation(): bool
    {
        $changes = $this->changeSet();

        return array_key_exists('latitude', $changes) || array_key_exists('longitude', $changes);
    }

    /**
     * Field yang nilai outlet SEKARANG berbeda dari nilai lama saat diajukan
     * (outlet diubah orang lain setelah pengajuan dibuat).
     *
     * @return list<string>
     */
    public function driftedFields(?Outlet $outlet): array
    {
        if (! $outlet) {
            return [];
        }

        $drifted = [];
        foreach ($this->changeSet() as $field => $change) {
            $old = OutletChangeRequestService::normalize($field, $change['old'] ?? null);
            $current = OutletChangeRequestService::normalize($field, $outlet->getAttribute($field));
            if ($old !== $current) {
                $drifted[] = $field;
            }
        }

        return $drifted;
    }

    public static function fieldLabel(string $field): string
    {
        return self::FIELD_LABELS[$field] ?? $field;
    }

    public function statusLabel(): string
    {
        return $this->status->label();
    }

    public function statusClass(): string
    {
        return $this->status->textClass();
    }
}
