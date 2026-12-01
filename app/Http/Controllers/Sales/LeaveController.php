<?php

namespace App\Http\Controllers\Sales;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\LeaveRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Cuti / sakit / izin (Sales): ajukan, pantau, dan batalkan selama menunggu. Keputusan oleh
 * ASM atasan (asm_id) di panel ASM. Pengajuan milik user lain -> 404.
 */
class LeaveController extends Controller
{
    public const PER_PAGE = 15;

    public function __construct(private readonly LeaveRequestService $service)
    {
    }

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $status = is_string($request->query('status')) && in_array($request->query('status'), LeaveStatus::values(), true)
            ? $request->query('status') : '';

        $leaves = LeaveRequest::query()->where('user_id', $user->id)
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->with('approver:id,name')
            ->orderByDesc('start_date')->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        $counts = LeaveRequest::query()->where('user_id', $user->id)->toBase()
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return view('sales.leaves.index', [
            'leaves' => $leaves,
            'status' => $status,
            'hasAsm' => $user->asm_id !== null,
            'stats' => [
                'pending' => (int) ($counts[LeaveStatus::Pending->value] ?? 0),
                'approved' => (int) ($counts[LeaveStatus::Approved->value] ?? 0),
                'rejected' => (int) ($counts[LeaveStatus::Rejected->value] ?? 0),
            ],
        ]);
    }

    public function create(): View
    {
        return view('sales.leaves.create', [
            'types' => collect(LeaveType::cases())->mapWithKeys(fn (LeaveType $t) => [$t->value => $t->label()])->all(),
            'maxDays' => LeaveRequestService::MAX_DAYS,
            'sickBackdate' => LeaveRequestService::SICK_BACKDATE_DAYS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(LeaveType::values())],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            // Sakit wajib bukti (surat dokter / foto); izin & cuti opsional.
            'attachment' => ['nullable', 'required_if:type,'.LeaveType::Sakit->value, 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'from' => ['nullable', 'in:attendance'],
        ], [
            'attachment.required_if' => 'Bukti sakit (surat dokter / foto) wajib dilampirkan.',
            'type.required' => 'Pilih jenis pengajuan.',
            'type.in' => 'Jenis pengajuan tidak valid.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date_format' => 'Tanggal mulai tidak valid.',
            'end_date.required' => 'Tanggal selesai wajib diisi.',
            'end_date.date_format' => 'Tanggal selesai tidak valid.',
            'reason.required' => 'Alasan wajib diisi.',
            'reason.min' => 'Alasan minimal 5 karakter.',
            'attachment.mimes' => 'Lampiran harus berformat JPG, PNG, WEBP, atau PDF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        $leave = $this->service->submit(
            $request->user(), LeaveType::from($data['type']), $data['start_date'], $data['end_date'],
            $data['reason'], $request->file('attachment'),
        );

        $message = 'Pengajuan '.mb_strtolower($leave->typeLabel()).' terkirim. Menunggu persetujuan ASM.';

        // Diajukan dari halaman Absensi: kembali ke sana.
        if (($data['from'] ?? null) === 'attendance') {
            return redirect()->route('sales.attendance.index')->with('success', $message);
        }

        return redirect()->route('sales.leaves.show', $leave)->with('success', $message);
    }

    public function show(Request $request, LeaveRequest $leave): View
    {
        $this->ensureOwner($request, $leave);
        $leave->loadMissing('approver:id,name');

        return view('sales.leaves.show', [
            'leave' => $leave,
            'days' => LeaveRequestService::days($leave),
            'attachmentUrl' => LeaveRequestService::attachmentUrl($leave),
        ]);
    }

    public function destroy(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $this->ensureOwner($request, $leave);

        try {
            $this->service->cancel($leave, $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('sales.leaves.show', $leave)->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('sales.leaves.index')->with('success', 'Pengajuan dibatalkan.');
    }

    private function ensureOwner(Request $request, LeaveRequest $leave): void
    {
        abort_unless((int) $leave->user_id === (int) $request->user()->id, 404);
    }
}
