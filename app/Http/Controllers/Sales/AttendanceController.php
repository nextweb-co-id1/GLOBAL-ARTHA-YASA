<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\AttendancePhotoRequest;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\AttendanceStatusService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Absensi Sales: absen pagi (check-in) dan absen sore (check-out) milik sendiri + riwayat 7 hari.
 * Logika memakai AttendanceService yang sama dengan ASM. Bila hari ini ada cuti/sakit/izin yang
 * sudah disetujui, Sales tidak perlu (dan tidak bisa) absen. Detail absensi orang lain -> 404.
 */
class AttendanceController extends Controller
{
    public function __construct(
        private AttendanceService $service,
        private SettingService $settings,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('sales.attendance.index', [
            'myAttendance' => $this->service->getTodayAttendance($user),
            'myHistory' => $this->service->getRecentHistory($user, 7),
            'startTime' => $this->settings->get('attendance_start_time', '08:00'),
            'tolerance' => (int) $this->settings->get('attendance_late_tolerance', 0),
            'today' => AttendanceStatusService::today(),
            'area' => $user->currentArea(),
            'leave' => $this->approvedLeaveToday($user),
            // Pengajuan sakit/izin/cuti hari ini yang masih menunggu ASM.
            'pendingLeave' => LeaveRequest::query()->where('user_id', $user->id)
                ->where('status', \App\Enums\LeaveStatus::Pending->value)
                ->coveringDate(AttendanceStatusService::today())->latest('id')->first(),
            // Batas tepat waktu (epoch ms) untuk penanda "terlambat" di dialog absen datang.
            'lateDeadlineMs' => $this->service->lateDeadline()->getTimestampMs(),
            'leaveTypes' => [\App\Enums\LeaveType::Sakit->value => 'Sakit', \App\Enums\LeaveType::Izin->value => 'Izin', \App\Enums\LeaveType::Cuti->value => 'Cuti'],
            'sickBackdate' => \App\Services\LeaveRequestService::SICK_BACKDATE_DAYS,
        ]);
    }

    /** Absen pagi (POST). Foto dan lokasi wajib. */
    public function checkIn(AttendancePhotoRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $this->ensureNotOnLeave($request->user());

            $attendance = $this->service->checkIn(
                $request->user(),
                $request->file('photo'),
                (float) $data['latitude'],
                (float) $data['longitude'],
                $data['late_reason'] ?? null,
                $request->file('late_proof'),
                requireLateReason: true,
            );
        } catch (\InvalidArgumentException $e) {
            return $this->failed($e->getMessage());
        }

        $statusLabel = $attendance->check_in_status === 'tepat_waktu'
            ? 'tepat waktu'
            : 'terlambat '.Attendance::lateLabel($attendance->late_minutes);

        return redirect()->route('sales.attendance.index')
            ->with('success', 'Absen pagi berhasil pukul '.Attendance::time($attendance->check_in_at).' WIB ('.$statusLabel.').');
    }

    /** Absen sore (POST). Hanya setelah absen pagi di hari yang sama. */
    public function checkOut(AttendancePhotoRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $attendance = $this->service->checkOut(
                $request->user(),
                $request->file('photo'),
                (float) $data['latitude'],
                (float) $data['longitude']
            );
        } catch (\InvalidArgumentException $e) {
            return $this->failed($e->getMessage());
        }

        return redirect()->route('sales.attendance.index')
            ->with('success', 'Absen sore berhasil pukul '.Attendance::time($attendance->check_out_at).' WIB.');
    }

    /** Detail absensi milik sendiri. Milik orang lain -> 404. */
    public function show(Request $request, Attendance $attendance): View
    {
        abort_unless($attendance->user_id === $request->user()->id, 404);

        $attendance->load('user:id,name,username,role', 'area:id,name');

        return view('sales.attendance.show', ['attendance' => $attendance]);
    }

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------

    private function approvedLeaveToday(User $user): ?LeaveRequest
    {
        return LeaveRequest::query()
            ->where('user_id', $user->id)
            ->approved()
            ->coveringDate(AttendanceStatusService::today())
            ->orderByDesc('start_date')
            ->first();
    }

    /** @throws \InvalidArgumentException bila hari ini ada cuti/sakit/izin yang disetujui */
    private function ensureNotOnLeave(User $user): void
    {
        $leave = $this->approvedLeaveToday($user);

        if ($leave) {
            throw new \InvalidArgumentException('Hari ini Anda '.strtolower($leave->typeLabel()).' (disetujui). Tidak perlu absen.');
        }
    }

    /** Gagal absen: pesan tampil sebagai flash error (juga di error bag "attendance"). */
    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('sales.attendance.index')
            ->with('error', $message)
            ->withErrors(['attendance' => $message]);
    }
}
