<?php

namespace App\Approvals\Handlers;

use App\Approvals\ApprovalException;
use App\Approvals\ApprovalItem;
use App\Enums\RequestStatus;
use App\Models\Product;
use App\Models\ProductChangeRequest;
use App\Models\User;
use App\Services\ProductChangeRequestService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Perubahan data SKU yang sudah disetujui (dari Logistik): disetujui -> nilai "new" diterapkan
 * ke produk (hanya field ProductChangeRequestService::FIELDS), applied_at diisi.
 * Produk tidak terikat area: bila filter area dipilih, jenis ini tidak ditampilkan.
 */
class ProductChangeApprovalHandler extends BaseApprovalHandler
{
    public function key(): string
    {
        return 'product_change';
    }

    public function label(): string
    {
        return 'Perubahan SKU';
    }

    public function query(): Builder
    {
        return ProductChangeRequest::query();
    }

    public function with(): array
    {
        return ['product:id,sku,name,deleted_at', 'submitter:id,name,role', 'decider:id,name'];
    }

    public function pendingQuery(array $filters = []): Builder
    {
        return $this->filtered($this->query()->where('product_change_requests.status', RequestStatus::Pending->value), $filters)
            ->orderBy('product_change_requests.created_at')
            ->orderBy('product_change_requests.id');
    }

    public function historyQuery(array $filters = []): Builder
    {
        $status = $this->decidedStatus($filters);

        return $this->filtered($this->whereDecidedHere($this->query()), $filters)
            ->whereIn('product_change_requests.status', $status ? [$status] : [RequestStatus::Approved->value, RequestStatus::Rejected->value])
            ->orderByDesc('product_change_requests.decided_at')
            ->orderByDesc('product_change_requests.id');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $q = $this->search($filters);

        return $query
            ->with($this->with())
            ->when($this->area($filters) !== null, fn (Builder $b) => $b->whereRaw('1 = 0'))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('product_change_requests.reason', 'like', $this->like($q))
                ->orWhereHas('product', fn (Builder $p) => $p->withTrashed()->where('name', 'like', $this->like($q))->orWhere('sku', 'like', $this->like($q)))
                ->orWhereHas('submitter', fn (Builder $u) => $u->where('name', 'like', $this->like($q)))));
    }

    /** @param  ProductChangeRequest  $model */
    public function toItem(Model $model): ApprovalItem
    {
        $pending = $model->isPending();

        return new ApprovalItem(
            id: $model->id,
            type: $this->key(),
            typeLabel: $this->label(),
            title: $model->product?->name ?? '-',
            summary: ($model->product?->sku ?? '-').' · '.collect(array_keys($model->changeSet()))->map(fn ($f) => mb_strtolower(ProductChangeRequest::fieldLabel($f)))->join(', '),
            submitter: $model->submitter?->name,
            submitter_role: self::roleLabel($model->submitter),
            area: null,
            submitted_at: $this->submittedAt($model),
            status: $model->status->value,
            decided_by: $pending ? null : $model->decider?->name,
            decided_at: $pending ? null : $model->decided_at,
            note: $model->status === RequestStatus::Rejected ? $model->rejection_note : null,
        );
    }

    public function submitterUser(Model $model): ?User
    {
        return $model->submitter;
    }

    public function submittedAt(Model $model): CarbonInterface
    {
        return $model->created_at;
    }

    /** @param  ProductChangeRequest  $model */
    public function isPending(Model $model): bool
    {
        return $model->isPending();
    }

    public function detailView(): string
    {
        return 'master.approvals.details.product-change';
    }

    /** @param  ProductChangeRequest  $model */
    public function detailData(Model $model): array
    {
        $product = Product::withTrashed()->find($model->product_id);
        $model->setRelation('product', $product);
        $rows = [];
        foreach ($model->changeSet() as $field => $change) {
            $current = $product ? ProductChangeRequestService::normalize($product->getAttribute($field)) : null;
            $rows[] = [
                'field' => $field,
                'label' => ProductChangeRequest::fieldLabel($field),
                'current' => $current,
                'new' => $change['new'] ?? null,
                'drifted' => $current !== ($change['old'] ?? null),
            ];
        }

        return ['rows' => $rows];
    }

    /** @param  ProductChangeRequest  $model */
    public function approve(Model $model, User $by): void
    {
        $product = Product::query()->whereKey($model->product_id)->lockForUpdate()->first();
        if (! $product) {
            throw new ApprovalException('Produk sudah dihapus, perubahan tidak bisa diterapkan. Tolak pengajuan ini.');
        }

        $values = [];
        foreach ($model->changeSet() as $field => $change) {
            if (in_array($field, ProductChangeRequestService::FIELDS, true) && array_key_exists('new', (array) $change)) {
                $values[$field] = $change['new'];
            }
        }
        $product->forceFill($values)->save();

        $model->forceFill([
            'status' => RequestStatus::Approved,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'rejection_note' => null,
            'applied_at' => now(),
        ])->save();
    }

    /** @param  ProductChangeRequest  $model */
    public function reject(Model $model, User $by, string $note): void
    {
        $model->forceFill([
            'status' => RequestStatus::Rejected,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'rejection_note' => $note,
        ])->save();
    }
}
