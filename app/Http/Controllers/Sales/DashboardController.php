<?php

namespace App\Http\Controllers\Sales;

use App\Enums\DailyTaskStatus;
use App\Enums\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Models\DailyTask;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceStatusService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beranda Sales: status absen hari ini, ringkasan task kunjungan hari ini, dan pengajuan
 * cuti/izin yang menunggu.
 */
class DashboardController extends Controller
{
    public function index(Request $request, AttendanceStatusService $attendance): View
    {
        /** @var User $user */
        $user = $request->user();
        $today = AttendanceStatusService::today();
        $todayStatus = $attendance->forUsers(collect([$user]), $today)->first();

        $tasks = DailyTask::query()->forSales($user->id)->onDate($today)->toBase()
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return view('sales.dashboard', [
            'greetingName' => filled($user->nickname) ? $user->nickname : $user->name,
            'todayLabel' => CarbonImmutable::now(AttendanceStatusService::TIMEZONE)->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'areaName' => $user->currentArea()?->name ?? '-',
            'status' => $todayStatus['status'],
            'attendance' => $todayStatus['attendance'],
            'leave' => $todayStatus['leave'],
            'tasks' => [
                'total' => (int) $tasks->sum(),
                'done' => (int) ($tasks[DailyTaskStatus::Selesai->value] ?? 0),
                'running' => (int) ($tasks[DailyTaskStatus::Berjalan->value] ?? 0),
            ],
            'pendingLeaves' => LeaveRequest::query()->where('user_id', $user->id)
                ->where('status', LeaveStatus::Pending->value)->count(),
        ]);
    }
}
