<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Models\ApprovalLog;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AsmApprovalInboxService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Verifikasi absensi Sales oleh ASM atasannya (users.asm_id), jenis "absen" di kotak masuk
 * Approval ASM. Detail (foto, GPS, jam, terlambat) tetap di asm.absensi.show yang memuat panel
 * verifikasi (asm.sales-attendances._verification).
 *
 * Mengisi attendances.verified_by / verified_at (kolom bawaan). Tidak ada status "ditolak":
 * catatan opsional ASM disimpan di approval_logs (type 'sales_attendance').
 * Absensi Sales milik ASM lain / milik non-Sales -> 404.
 */
class SalesAttendanceVerificationController extends Controller
{
    public const LOG_TYPE = 'sales_attendance';

    public function __construct(private readonly AsmApprovalInboxService $inbox) {}

    public function verify(Request $request, Attendance $attendance): RedirectResponse
    {
        /** @var User $asm */
        $asm = $request->user();
        abort_unless(self::canVerify($asm, $attendance), 404);

        $data = $request->validate(
            ['note' => ['nullable', 'string', 'max:500']],
            ['note.max' => 'Catatan maksimal 500 karakter.'],
        );
        $note = trim((string) ($data['note'] ?? ''));

        $back = $request->query('from') === 'approval'
            ? route('asm.approval.index')
            : route('asm.absensi.show', $attendance);

        $done = DB::transaction(function () use ($attendance, $asm, $note) {
            $locked = Attendance::query()->whereKey($attendance->id)->lockForUpdate()->firstOrFail();
            // Aturan sama dengan kotak masuk Approval (jendela hari, awal rotasi, hari ini setelah absen sore).
            if ($locked->verified_at !== null || ! $this->inbox->pendingAbsenQuery($asm)->whereKey($locked->id)->exists()) {
                return false;
            }

            $locked->forceFill(['verified_by' => $asm->id, 'verified_at' => now()])->save();

            ApprovalLog::create([
                'type' => self::LOG_TYPE,
                'subject_type' => $locked->getMorphClass(),
                'subject_id' => $locked->id,
                'action' => ApprovalLog::APPROVED,
                'note' => $note === '' ? null : $note,
                'actor_id' => $asm->id,
            ]);

            return true;
        });

        if (! $done) {
            return redirect()->route('asm.absensi.show', $attendance)
                ->with('error', 'Absensi ini sudah diverifikasi atau belum bisa diverifikasi (belum absen sore / di luar periode verifikasi).');
        }

        $this->inbox->forgetMenuCount($asm);

        return redirect($back)->with('success', 'Absensi '.($attendance->user?->name ?? 'Sales').' diverifikasi.');
    }

    /** Absensi milik Sales bawahan ASM ini (users.asm_id). */
    public static function canVerify(User $asm, Attendance $attendance): bool
    {
        // Query sendiri: relasi user di halaman detail dimuat dengan kolom terbatas (tanpa asm_id).
        return $asm->isAsm() && User::query()
            ->whereKey($attendance->user_id)
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asm->id)
            ->exists();
    }
}
