<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan cuti / sakit / izin oleh Sales (diputuskan ASM-nya) atau ASM (diputuskan Master,
 * lihat AsmLeaveApprovalHandler). Pengajuan baru selalu "pending".
 *
 * Aturan:
 *  - tanggal selesai >= tanggal mulai, maksimal MAX_DAYS hari;
 *  - cuti & izin mulai hari ini atau nanti; sakit boleh mundur sampai SICK_BACKDATE_DAYS hari;
 *  - tidak boleh beririsan dengan pengajuan lain yang menunggu / disetujui;
 *  - batal hanya oleh pengaju sendiri selama masih menunggu.
 */
class LeaveRequestService
{
    public const ATTACHMENT_DIR = 'leave-requests';
    public const ATTACHMENT_DISK = 'private';

    public const MAX_DAYS = 30;

    public const SICK_BACKDATE_DAYS = 7;

    public function submit(User $user, LeaveType $type, string $start, string $end, string $reason, ?UploadedFile $attachment = null): LeaveRequest
    {
        $today = CarbonImmutable::parse(AttendanceStatusService::today(), AttendanceStatusService::TIMEZONE);
        $from = CarbonImmutable::parse($start, AttendanceStatusService::TIMEZONE)->startOfDay();
        $to = CarbonImmutable::parse($end, AttendanceStatusService::TIMEZONE)->startOfDay();
        $earliest = $type === LeaveType::Sakit ? $today->subDays(self::SICK_BACKDATE_DAYS) : $today;

        $errors = array_filter([
            'user' => $user->isSales() || $user->isAsm() ? null : 'Hanya Sales dan ASM yang mengajukan cuti/sakit/izin.',
            'start_date' => $from->lt($earliest)
                ? ($type === LeaveType::Sakit
                    ? 'Tanggal mulai sakit paling lambat '.self::SICK_BACKDATE_DAYS.' hari ke belakang.'
                    : 'Tanggal mulai tidak boleh sebelum hari ini.')
                : null,
            'end_date' => $to->lt($from)
                ? 'Tanggal selesai tidak boleh sebelum tanggal mulai.'
                : ($from->diffInDays($to) + 1 > self::MAX_DAYS ? 'Maksimal '.self::MAX_DAYS.' hari per pengajuan.' : null),
            'reason' => mb_strlen(trim($reason)) < 5 ? 'Alasan wajib diisi (minimal 5 karakter).' : null,
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Disk private: surat dokter dll. hanya dibuka lewat private.files.show (pemilik, ASM atasan, Master).
        $path = $attachment?->store(self::ATTACHMENT_DIR, self::ATTACHMENT_DISK);

        try {
            return DB::transaction(function () use ($user, $type, $from, $to, $reason, $path) {
                // Kunci baris user supaya dua pengajuan bersamaan tidak lolos cek irisan.
                User::query()->whereKey($user->id)->lockForUpdate()->first();

                $overlap = LeaveRequest::query()
                    ->where('user_id', $user->id)
                    ->whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value])
                    ->overlapping($from->toDateString(), $to->toDateString())
                    ->first();
                if ($overlap) {
                    throw ValidationException::withMessages([
                        'start_date' => 'Tanggal beririsan dengan pengajuan '.mb_strtolower($overlap->typeLabel()).' lain ('
                            .$overlap->start_date->locale('id')->isoFormat('D MMM').' – '.$overlap->end_date->locale('id')->isoFormat('D MMM YYYY')
                            .', '.mb_strtolower($overlap->statusLabel()).').',
                    ]);
                }

                return LeaveRequest::create([
                    'user_id' => $user->id,
                    'type' => $type,
                    'start_date' => $from->toDateString(),
                    'end_date' => $to->toDateString(),
                    'reason' => trim($reason),
                    'attachment_path' => $path,
                ]);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk(self::ATTACHMENT_DISK)->delete($path);
            }
            throw $e;
        }
    }

    /** Batal = status "cancelled" + cancelled_at (riwayat tetap ada), sama dengan pengajuan ASM. */
    public function cancel(LeaveRequest $leave, User $by): void
    {
        DB::transaction(function () use ($leave, $by) {
            $locked = LeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->user_id !== (int) $by->id) {
                throw ValidationException::withMessages(['leave' => 'Hanya pengaju yang bisa membatalkan pengajuan ini.']);
            }
            if ($locked->status !== LeaveStatus::Pending) {
                throw ValidationException::withMessages(['leave' => 'Pengajuan sudah diputuskan, tidak bisa dibatalkan.']);
            }
            $locked->forceFill(['status' => LeaveStatus::Cancelled, 'cancelled_at' => now()])->save();
        });
    }

    /**
     * ASM memutuskan cuti/sakit/izin Sales bawahannya (users.asm_id). $note wajib bila ditolak.
     * Keputusan dicatat di approval_logs (type "sales_leave").
     */
    public function decideBySalesAsm(LeaveRequest $leave, User $asm, bool $approve, ?string $note = null): LeaveRequest
    {
        $note = trim((string) $note);
        if (! $approve && mb_strlen($note) < 5) {
            throw ValidationException::withMessages(['note' => 'Catatan penolakan wajib diisi (minimal 5 karakter).']);
        }

        return DB::transaction(function () use ($leave, $asm, $approve, $note) {
            /** @var LeaveRequest $locked */
            $locked = LeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->with('user')->firstOrFail();
            $owner = $locked->user;
            if (! $asm->isAsm() || ! $owner?->isSales() || (int) $owner->asm_id !== (int) $asm->id) {
                throw ValidationException::withMessages(['leave' => 'Hanya ASM atasan Sales ini yang bisa memutuskan pengajuan.']);
            }
            if ($locked->status !== LeaveStatus::Pending) {
                throw ValidationException::withMessages(['leave' => 'Pengajuan ini sudah diputuskan.']);
            }

            $locked->forceFill([
                'status' => $approve ? LeaveStatus::Approved : LeaveStatus::Rejected,
                'approver_id' => $asm->id,
                'decided_at' => now(),
                'rejection_note' => $approve ? null : $note,
            ])->save();

            \App\Models\ApprovalLog::create([
                'type' => 'sales_leave',
                'subject_type' => $locked->getMorphClass(),
                'subject_id' => $locked->id,
                'action' => $approve ? \App\Models\ApprovalLog::APPROVED : \App\Models\ApprovalLog::REJECTED,
                'note' => $note === '' ? null : $note,
                'actor_id' => $asm->id,
            ]);

            return $locked;
        });
    }

    /** Jumlah hari (inklusif). */
    public static function days(LeaveRequest $leave): int
    {
        return (int) $leave->start_date->diffInDays($leave->end_date) + 1;
    }

    /** URL lampiran (disk private; data lama di public tetap bisa dibuka) atau null. */
    public static function attachmentUrl(LeaveRequest $leave): ?string
    {
        $path = $leave->attachment_path;
        if (blank($path)) {
            return null;
        }
        if (Storage::disk(self::ATTACHMENT_DISK)->exists($path)) {
            return route('private.files.show', ['path' => $path]);
        }

        return Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null;
    }
}
