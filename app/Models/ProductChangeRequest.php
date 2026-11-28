<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan perubahan data SKU yang sudah disetujui (oleh Logistik). Dibuat lewat
 * App\Services\ProductChangeRequestService, diputuskan Master (ProductChangeApprovalHandler).
 */
class ProductChangeRequest extends Model
{
    public const FIELD_LABELS = [
        'name' => 'Nama produk',
        'category' => 'Kategori',
        'unit' => 'Satuan',
        'unit_content' => 'Isi per satuan',
        'barcode' => 'Barcode',
        'selling_price' => 'Harga jual',
        'min_stock' => 'Stok minimum',
        'description' => 'Deskripsi',
    ];

    protected $fillable = [
        'product_id', 'submitted_by', 'changes', 'reason', 'status',
        'decided_by', 'decided_at', 'rejection_note', 'applied_at',
    ];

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
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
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
     * Isi kolom changes (lihat catatan di OutletChangeRequest::changeSet()).
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function changeSet(): array
    {
        return (array) ($this->getAttribute('changes') ?? []);
    }

    public static function fieldLabel(string $field): string
    {
        return self::FIELD_LABELS[$field] ?? $field;
    }

    /** Nilai tampilan: satuan -> label, harga -> Rupiah. */
    public static function display(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        return match ($field) {
            'unit' => \App\Enums\ProductUnit::tryFrom((string) $value)?->label() ?? (string) $value,
            'selling_price' => Product::rupiah((int) $value),
            'unit_content', 'min_stock' => number_format((int) $value, 0, ',', '.'),
            default => (string) $value,
        };
    }
}
