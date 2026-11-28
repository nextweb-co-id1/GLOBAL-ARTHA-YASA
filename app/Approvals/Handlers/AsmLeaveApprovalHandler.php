<?php

namespace App\Approvals\Handlers;

use App\Approvals\ApprovalItem;
use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceStatusService;
use App\Services\MasterDashboardService;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Cuti / sakit / izin milik ASM (leave_requests.status = pending, user.role = asm).
 * Cuti/sakit/izin SALES tidak masuk ke sini: itu diputuskan ASM (dibuat terpisah).
 * Area ASM: area akun, atau area rotasi yang dipegang hari ini.
 */
class AsmLeaveApprovalHandler extends BaseApprovalHandler
{
    public function key(): string
    {
        return 'asm_leave';
    }

    public function label(): string
    {
        return 'Cuti/izin ASM';
    }

    public function query(): Builder
    {
        return LeaveRequest::query()
            ->whereHas('user', fn (Builder $u) => $u->where('role', User::ROLE_ASM));
    }

    public function with(): array
    {
        return [
            'user' => fn ($q) => $q->select('id', 'name', 'username', 'role', 'area_id', 'deleted_at'),
            'user.area:id,name',
            'user.activeAreas:areas.id,areas.name',
            'approver:id,name',
        ];
    }

    public function pendingQuery(array $filters = []): Builder
    {
        return $this->filtered($this->query()->where('leave_requests.status', LeaveStatus::Pending->value), $filters)
            ->orderBy('leave_requests.created_at')
            ->orderBy('leave_requests.id');
    }

    public function historyQuery(array $filters = []): Builder
    {
        $status = $this->decidedStatus($filters);

        return $this->filtered($this->whereDecidedHere($this->query()), $filters)
            ->whereIn('leave_requests.status', $status ? [$status] : [LeaveStatus::Approved->value, LeaveStatus::Rejected->value])
            ->orderByDesc('leave_requests.decided_at')
            ->orderByDesc('leave_requests.id');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $q = $this->search($filters);
        $area = $this->area($filters);

        return $query
            ->with($this->with())
            ->when($area !== null, fn (Builder $b) => $b->whereHas('user', fn (Builder $u) => $u
                ->where('area_id', $area)
                ->orWhereHas('activeAreas', fn (Builder $a) => $a->where('areas.id', $area))))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('leave_requests.reason', 'like', $this->like($q))
                ->orWhere('leave_requests.type', 'like', $this->like($q))
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $this->like($q)))));
    }

    /** @param  LeaveRequest  $model */
    public function toItem(Model $model): ApprovalItem
    {
        $pending = $model->status === LeaveStatus::Pending;

        return new ApprovalItem(
            id: $model->id,
            type: $this->key(),
            typeLabel: $this->label(),
            title: $model->type->label().' · '.($model->user?->name ?? '-'),
            summary: $model->type->label().' · '.MasterDashboardService::rangeLabel($model->start_date, $model->end_date),
            submitter: $model->user?->name,
            submitter_role: self::roleLabel($model->user),
            area: $this->areaName($model->user),
            submitted_at: $this->submittedAt($model),
            status: $model->status->value,
            decided_by: $pending ? null : $model->approver?->name,
            decided_at: $pending ? null : $model->decided_at,
            note: $model->status === LeaveStatus::Rejected ? $model->rejection_note : null,
        );
    }

    private function areaName(?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        if ($user->area) {
            return $user->area->name;
        }
        $names = $user->activeAreas->pluck('name')->unique()->implode(', ');

        return $names !== '' ? $names : null;
    }

    /** Cuti/izin milik ASM itu sendiri. */
    public function submitterUser(Model $model): ?User
    {
        return $model->user;
    }

    public function submittedAt(Model $model): CarbonInterface
    {
        return $model->created_at;
    }

    public function isPending(Model $model): bool
    {
        return $model->status === LeaveStatus::Pending;
    }

    public function detailView(): string
    {
        return 'master.approvals.details.asm-leave';
    }

    /** @param  LeaveRequest  $model */
    public function detailData(Model $model): array
    {
        $dates = CarbonPeriod::create($model->start_date->toDateString(), $model->end_date->toDateString());
        $workDays = 0;
        $days = 0;
        foreach ($dates as $date) {
            $days++;
            $workDays += AttendanceStatusService::isWorkDay($date->toDateString()) ? 1 : 0;
        }

        $attachment = null;
        // Lampiran ASM disimpan di disk private (Asm\LeaveRequestController); data lama mungkin di public.
        if (filled($model->attachment_path)) {
            if (Storage::disk('private')->exists($model->attachment_path)) {
                $attachment = route('private.files.show', ['path' => $model->attachment_path]);
            } elseif (Storage::disk('public')->exists($model->attachment_path)) {
                $attachment = Storage::disk('public')->url($model->attachment_path);
            }
        }

        return [
            'days' => $days,
            'workDays' => $workDays,
            'attachmentUrl' => $attachment,
            // Area yang dipegang hari ini dari rotasi aktif.
            'heldAreas' => $model->user?->activeAreas->pluck('name')->unique()->values()->all() ?? [],
        ];
    }

    /** @param  LeaveRequest  $model */
    public function approve(Model $model, User $by): void
    {
        $model->forceFill([
            'status' => LeaveStatus::Approved,
            'approver_id' => $by->id,
            'decided_at' => now(),
            'rejection_note' => null,
        ])->save();
    }

    /** @param  LeaveRequest  $model */
    public function reject(Model $model, User $by, string $note): void
    {
        $model->forceFill([
            'status' => LeaveStatus::Rejected,
            'approver_id' => $by->id,
            'decided_at' => now(),
            'rejection_note' => $note,
        ])->save();
    }
}
