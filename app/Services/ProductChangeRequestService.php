<?php

namespace App\Services;

use App\Enums\ProductApprovalStatus;
use App\Enums\ProductUnit;
use App\Models\Product;
use App\Models\ProductChangeRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan perubahan data SKU yang sudah disetujui, oleh Logistik. Produk TIDAK berubah di sini:
 * diterapkan saat Master menyetujui (ProductChangeApprovalHandler). Satu pengajuan menunggu per SKU.
 */
class ProductChangeRequestService
{
    /** Field yang boleh diajukan berubah. */
    public const FIELDS = ['name', 'category', 'unit', 'unit_content', 'barcode', 'selling_price', 'min_stock', 'description'];

    /** @param array<string, mixed> $data nilai baru (field lain diabaikan) */
    public function submit(Product $product, array $data, string $reason, User $by): ProductChangeRequest
    {
        $errors = array_filter([
            'submitted_by' => $by->isLogistik() ? null : 'Hanya akun Logistik yang bisa mengajukan perubahan SKU.',
            'product_id' => $product->trashed() || $product->approval_status !== ProductApprovalStatus::Approved
                ? 'Hanya SKU yang sudah disetujui yang diajukan perubahannya. SKU menunggu/ditolak diubah langsung.' : null,
            'reason' => mb_strlen(trim($reason)) < 5 ? 'Alasan wajib diisi (minimal 5 karakter).' : null,
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Satuan pcs tidak punya isi per satuan.
        if (($data['unit'] ?? null) === ProductUnit::Pcs->value) {
            $data['unit_content'] = null;
        }

        $changes = self::diff($product, $data);
        if ($changes === []) {
            throw ValidationException::withMessages(['changes' => 'Tidak ada data yang berubah.']);
        }

        return DB::transaction(function () use ($product, $changes, $reason, $by) {
            $pending = ProductChangeRequest::query()->pending()->where('product_id', $product->id)->lockForUpdate()->exists();
            if ($pending) {
                throw ValidationException::withMessages(['product_id' => 'Masih ada pengajuan perubahan SKU ini yang menunggu approval.']);
            }

            return ProductChangeRequest::create([
                'product_id' => $product->id,
                'submitted_by' => $by->id,
                'changes' => $changes,
                'reason' => trim($reason),
            ]);
        });
    }

    /** Batalkan pengajuan menunggu milik sendiri. */
    public function cancel(ProductChangeRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by) {
            $locked = ProductChangeRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->submitted_by !== (int) $by->id || ! $locked->isPending()) {
                throw ValidationException::withMessages(['status' => 'Hanya pengajuan milik Anda yang masih menunggu yang bisa dibatalkan.']);
            }
            $locked->delete();
        });
    }

    /** @return array<string, array{old: ?string, new: ?string}> */
    public static function diff(Product $product, array $data): array
    {
        $changes = [];
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $old = self::normalize($product->getAttribute($field));
            $new = self::normalize($data[$field]);
            if ($old !== $new) {
                $changes[$field] = ['old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    public static function normalize(mixed $value): ?string
    {
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return trim((string) $value);
    }
}
