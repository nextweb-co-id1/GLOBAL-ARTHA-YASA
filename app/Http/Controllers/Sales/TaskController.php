<?php

namespace App\Http\Controllers\Sales;

use App\Enums\DailyTaskStatus;
use App\Http\Controllers\Controller;
use App\Models\DailyTask;
use App\Models\User;
use App\Models\Visit;
use App\Services\VisitService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Jadwal & Task (Sales): task kunjungan milik sales untuk satu tanggal (default hari ini, WIB),
 * urut sequence. Task dibuat ASM (Mapping Task); Sales hanya mengerjakan lewat Check-in.
 *
 * Aksi per task (hanya hari ini):
 * - dijadwalkan & tidak ada kunjungan berjalan & outlet boleh dikunjungi -> "Check-in" (sales.visits.check-in);
 * - berjalan dengan kunjungan berjalan milik sendiri -> "Lanjutkan" (sales.visits.report).
 */
class TaskController extends Controller
{
    public function index(Request $request, VisitService $visits): View
    {
        /** @var User $user */
        $user = $request->user();
        $today = DailyTask::today();
        $date = $this->date($request->query('tanggal')) ?? $today;
        $day = CarbonImmutable::parse($date, Visit::TIMEZONE);

        $tasks = DailyTask::query()
            ->forSales($user->id)
            ->onDate($date)
            ->with(['outlet:id,code,name,address,area_id,order_status,deleted_at,is_active', 'area:id,name', 'asm:id,name', Visit::SUMMARY_COLUMNS])
            ->orderByRaw('sequence IS NULL')->orderBy('sequence')->orderBy('id')
            ->get();

        $active = $visits->activeVisitFor($user);
        $isToday = $date === $today;
        $visitableIds = $isToday
            ? $visits->visitableOutlets($user)->whereIn('id', $tasks->pluck('outlet_id'))->pluck('id')->all()
            : [];

        $rows = $tasks->map(function (DailyTask $task) use ($active, $isToday, $visitableIds) {
            $status = $task->effective_status;
            $action = null;
            $note = null;

            if ($isToday && $status === DailyTaskStatus::Dijadwalkan) {
                if (! in_array($task->outlet_id, $visitableIds, true)) {
                    $note = 'Outlet tidak aktif atau di luar area kerja Anda hari ini.';
                } elseif ($active) {
                    $note = 'Selesaikan kunjungan berjalan dulu.';
                } else {
                    $action = ['label' => 'Check-in', 'url' => route('sales.visits.check-in', $task->outlet_id)];
                }
            } elseif ($active && $task->visit && (int) $task->visit->id === (int) $active->id) {
                $action = ['label' => 'Lanjutkan', 'url' => route('sales.visits.report', $active)];
            }

            return ['task' => $task, 'status' => $status, 'action' => $action, 'note' => $note];
        });

        $counted = $tasks->reject(fn (DailyTask $t) => $t->status === DailyTaskStatus::Dibatalkan);

        return view('sales.tasks.index', [
            'rows'      => $rows,
            'date'      => $date,
            'isToday'   => $isToday,
            'dateLabel' => $day->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'prevDate'  => $day->subDay()->toDateString(),
            'nextDate'  => $day->addDay()->toDateString(),
            'active'    => $active?->loadMissing('outlet:id,name,deleted_at'),
            'done'      => $counted->where('status', DailyTaskStatus::Selesai)->count(),
            'total'     => $counted->count(),
            'hasArea'   => $user->currentArea() !== null,
        ]);
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
