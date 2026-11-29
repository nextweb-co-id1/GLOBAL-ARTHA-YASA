<?php

namespace App\Approvals\Handlers;

use App\Approvals\ApprovalException;
use App\Approvals\ApprovalItem;
use App\Approvals\Contracts\ConfirmableApproval;
use App\Enums\RequestStatus;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use App\Services\OutletChangeRequestService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Perubahan data outlet dari ASM/Sales: disetujui -> nilai "new" diterapkan ke outlet
 * (hanya field yang diizinkan di config approvals.outlet_change_fields), applied_at diisi.
 * Koordinat berubah -> location_updated_by/at ikut diisi. Foto baru (disk privat) disalin ke
 * disk public sebagai foto outlet; foto lama dihapus setelah transaksi selesai.
 * Data outlet berubah sejak diajukan -> master wajib mencentang konfirmasi (ConfirmableApproval).
 */
class OutletChangeApprovalHandler extends BaseApprovalHandler implements ConfirmableApproval
{
    public const DRIFT_WARNING = 'Data outlet sudah berubah sejak diajukan. Nilai saat ini akan ditimpa oleh nilai yang diajukan.';

    public function key(): string
    {
        return 'outlet_change';
    }

    public function label(): string
    {
        return 'Perubahan data outlet';
    }

    public function query(): Builder
    {
        return OutletChangeRequest::query();
    }

    public function with(): array
    {
        return [
            'outlet' => fn ($q) => $q->select('id', 'code', 'name', 'area_id', 'deleted_at'),
            'outlet.area:id,name',
            'submitter:id,name,role',
            'decider:id,name',
        ];
    }

    public function pendingQuery(array $filters = []): Builder
    {
        return $this->filtered($this->query()->where('outlet_change_requests.status', RequestStatus::Pending->value), $filters)
            ->orderBy('outlet_change_requests.created_at')
            ->orderBy('outlet_change_requests.id');
    }

    public function historyQuery(array $filters = []): Builder
    {
        $status = $this->decidedStatus($filters);

        return $this->filtered($this->whereDecidedHere($this->query()), $filters)
            ->whereIn('outlet_change_requests.status', $status ? [$status] : [RequestStatus::Approved->value, RequestStatus::Rejected->value])
            ->orderByDesc('outlet_change_requests.decided_at')
            ->orderByDesc('outlet_change_requests.id');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $q = $this->search($filters);
        $area = $this->area($filters);

        return $query
            ->with($this->with())
            ->when($area !== null, fn (Builder $b) => $b->whereHas('outlet', fn (Builder $o) => $o->where('area_id', $area)))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('outlet_change_requests.reason', 'like', $this->like($q))
                ->orWhereHas('outlet', fn (Builder $o) => $o->where('name', 'like', $this->like($q))->orWhere('code', 'like', $this->like($q)))
                ->orWhereHas('submitter', fn (Builder $u) => $u->where('name', 'like', $this->like($q)))));
    }

    /** @param  OutletChangeRequest  $model */
    public function toItem(Model $model): ApprovalItem
    {
        $pending = $model->isPending();
        $count = count($model->changeSet()) + ($model->hasPhoto() ? 1 : 0);

        return new ApprovalItem(
            id: $model->id,
            type: $this->key(),
            typeLabel: $this->label(),
            title: $model->outlet?->name ?? '-',
            summary: ($model->outlet?->name ?? '-').' · '.$count.' data diubah',
            submitter: $model->submitter?->name,
            submitter_role: self::roleLabel($model->submitter),
            area: $model->outlet?->area?->name,
            submitted_at: $this->submittedAt($model),
            status: $model->status->value,
            decided_by: $pending ? null : $model->decider?->name,
            decided_at: $pending ? null : $model->decided_at,
            note: $model->status === RequestStatus::Rejected ? $model->rejection_note : null,
        );
    }

    /** Perubahan outlet oleh ASM/Sales: submitter. */
    public function submitterUser(Model $model): ?User
    {
        return $model->submitter;
    }

    public function submittedAt(Model $model): CarbonInterface
    {
        return $model->created_at;
    }

    /** @param  OutletChangeRequest  $model */
    public function isPending(Model $model): bool
    {
        return $model->isPending();
    }

    public function detailView(): string
    {
        return 'master.approvals.details.outlet-change';
    }

    /**
     * Baris perubahan: label, nilai lama saat diajukan, nilai outlet saat ini, nilai diajukan,
     * dan penanda bila data sudah berubah sejak diajukan.
     *
     * @param  OutletChangeRequest  $model
     */
    public function detailData(Model $model): array
    {
        // Muat ulang outlet LENGKAP (eager load daftar hanya memilih beberapa kolom).
        $outlet = Outlet::withTrashed()->with('area:id,name')->find($model->outlet_id);
        $model->setRelation('outlet', $outlet);
        $drifted = $model->driftedFields($outlet);
        $rows = [];
        foreach ($model->changeSet() as $field => $change) {
            $rows[] = [
                'field' => $field,
                'label' => OutletChangeRequest::fieldLabel($field),
                'old' => OutletChangeRequestService::normalize($field, $change['old'] ?? null),
                'current' => $outlet ? OutletChangeRequestService::normalize($field, $outlet->getAttribute($field)) : null,
                'new' => OutletChangeRequestService::normalize($field, $change['new'] ?? null),
                'drifted' => in_array($field, $drifted, true),
            ];
        }

        $value = fn (string $field, string $key) => $model->changeSet()[$field][$key] ?? ($outlet ? OutletChangeRequestService::normalize($field, $outlet->getAttribute($field)) : null);
        $location = $model->changesLocation() ? [
            'old' => ['lat' => $value('latitude', 'old'), 'lng' => $value('longitude', 'old')],
            'new' => ['lat' => $value('latitude', 'new'), 'lng' => $value('longitude', 'new')],
        ] : null;

        // Foto: lama = foto outlet saat ini (disk public), baru = foto diajukan (disk privat, lewat route).
        $photo = $model->hasPhoto() ? [
            'old' => $outlet?->photo_url,
            'new' => route('outlet-change-requests.photo', $model),
        ] : null;

        return ['rows' => $rows, 'location' => $location, 'photo' => $photo];
    }

    /** @param  OutletChangeRequest  $model */
    public function approvalWarning(Model $model): ?string
    {
        $outlet = Outlet::query()->whereKey($model->outlet_id)->lockForUpdate()->first();

        return $model->driftedFields($outlet) !== [] ? self::DRIFT_WARNING : null;
    }

    /** @param  OutletChangeRequest  $model */
    public function approve(Model $model, User $by): void
    {
        $outlet = Outlet::query()->whereKey($model->outlet_id)->lockForUpdate()->first();
        if (! $outlet) {
            throw new ApprovalException('Outlet sudah dihapus, perubahan tidak bisa diterapkan. Tolak pengajuan ini.');
        }

        $allowed = OutletChangeRequestService::allowedFields();
        $values = [];
        foreach ($model->changeSet() as $field => $change) {
            if (in_array($field, $allowed, true) && array_key_exists('new', (array) $change)) {
                $values[$field] = $change['new'];
            }
        }
        if ($model->changesLocation()) {
            $values['location_updated_by'] = $by->id;
            $values['location_updated_at'] = now();
        }

        if ($model->hasPhoto()) {
            $newPhoto = $values['photo_path'] = $this->publishPhoto($model);
            $oldPhoto = $outlet->photo_path;
            // Foto lama baru dihapus setelah commit; transaksi batal -> salinan foto baru dihapus.
            DB::afterCommit(fn () => filled($oldPhoto) && Storage::disk('public')->delete($oldPhoto));
            DB::afterRollBack(fn () => Storage::disk('public')->delete($newPhoto));
        }

        $outlet->forceFill($values)->save();

        $model->forceFill([
            'status' => RequestStatus::Approved,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'rejection_note' => null,
            'applied_at' => now(),
        ])->save();
    }

    /**
     * Salin foto diajukan (disk privat) ke disk public sebagai foto outlet. File privat
     * dibiarkan sebagai arsip pengajuan.
     */
    private function publishPhoto(OutletChangeRequest $model): string
    {
        $private = Storage::disk(OutletChangeRequest::photoDisk());
        if (! $private->exists($model->photo_path)) {
            throw new ApprovalException('Foto yang diajukan tidak ditemukan, perubahan tidak bisa diterapkan. Tolak pengajuan ini.');
        }

        $extension = strtolower(pathinfo($model->photo_path, PATHINFO_EXTENSION)) ?: 'jpg';
        $path = Outlet::PHOTO_DIR.'/'.Str::random(40).'.'.$extension;
        if (! Storage::disk('public')->put($path, $private->get($model->photo_path))) {
            throw new ApprovalException('Foto baru gagal disimpan. Coba lagi.');
        }

        return $path;
    }

    /** @param  OutletChangeRequest  $model */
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
