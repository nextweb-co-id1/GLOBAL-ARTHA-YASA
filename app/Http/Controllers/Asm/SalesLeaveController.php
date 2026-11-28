<?php

namespace App\Http\Controllers\Asm;

use App\Enums\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Models\ApprovalLog;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AsmApprovalInboxService;
use App\Services\LeaveRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Detail & keputusan cuti/sakit/izin Sales oleh ASM atasannya (users.asm_id). Muncul di kotak masuk
 * Approval ASM (jenis "cuti", AsmApprovalInboxService). Dibuat dari sisi panel Sales; route di
 * routes/asm-sales.php. Pengajuan Sales milik ASM lain -> 404.
 */
class SalesLeaveController extends Controller
{
    public function __construct(
        private readonly LeaveRequestService $leaves,
        private readonly AsmApprovalInboxService $inbox,
    ) {
    }

    public function show(Request $request, LeaveRequest $leave): View
    {
        $this->ensureOwnSales($request->user(), $leave);
        $leave->loadMissing(['user:id,name,username,area_id', 'user.area:id,name', 'approver:id,name']);

        return view('asm.sales-leaves.show', [
            'leave' => $leave,
            'days' => LeaveRequestService::days($leave),
            'pending' => $leave->status === LeaveStatus::Pending,
            'attachmentUrl' => LeaveRequestService::attachmentUrl($leave),
            'logs' => ApprovalLog::query()->where('type', 'sales_leave')
                ->where('subject_type', $leave->getMorphClass())->where('subject_id', $leave->id)
                ->with('actor:id,name')->latest('created_at')->get(),
        ]);
    }

    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        return $this->decide($request, $leave, true);
    }

    public function reject(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']], [
            'note.required' => 'Catatan penolakan wajib diisi.',
            'note.min' => 'Catatan penolakan minimal 5 karakter.',
        ]);

        return $this->decide($request, $leave, false, $request->input('note'));
    }

    private function decide(Request $request, LeaveRequest $leave, bool $approve, ?string $note = null): RedirectResponse
    {
        /** @var User $asm */
        $asm = $request->user();
        $this->ensureOwnSales($asm, $leave);

        try {
            $this->leaves->decideBySalesAsm($leave, $asm, $approve, $note);
        } catch (ValidationException $e) {
            if (isset($e->errors()['note'])) {
                throw $e;
            }

            return redirect()->route('asm.sales-leaves.show', $leave)->with('error', collect($e->errors())->flatten()->first());
        }

        $this->inbox->forgetMenuCount($asm);

        return redirect()->route('asm.approval.index')
            ->with('success', $approve ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.');
    }

    private function ensureOwnSales(User $asm, LeaveRequest $leave): void
    {
        $owner = $leave->user;
        abort_unless($owner && $owner->isSales() && (int) $owner->asm_id === (int) $asm->id, 404);
    }
}
