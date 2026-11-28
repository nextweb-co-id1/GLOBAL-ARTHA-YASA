<?php

namespace App\Http\Controllers\Sales;

use App\Enums\DailyTaskStatus;
use App\Http\Controllers\Controller;
use App\Models\DailyTask;
use App\Models\User;
use App\Services\AttendanceStatusService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Jadwal Area (Sales, read-only): jadwal kunjungan SEMUA sales di area kerja hari ini
 * (dokumen: "melihat jadwal kunjungan hari ini all sales wilayah"), dikelompokkan per sales.
 */
class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $area = $user->currentArea();
        $today = AttendanceStatusService::today();
        // Tanggal tidak valid (mis. 2026-13-45) -> hari ini, bukan error 500.
        $raw = $request->query('tanggal');
        try {
            $parsed = is_string($raw) ? CarbonImmutable::createFromFormat('!Y-m-d', $raw) : false;
        } catch (\Throwable) {
            $parsed = false;
        }
        $date = $parsed && $parsed->toDateString() === $raw ? $raw : $today;
        $day = CarbonImmutable::parse($date);

        $tasks = $area ? DailyTask::query()->inArea($area->id)->onDate($date)
            ->with(['outlet:id,code,name,address', 'sales:id,name', 'asm:id,name'])
            ->orderByRaw('sequence IS NULL')->orderBy('sequence')->orderBy('id')
            ->get() : collect();

        $groups = $tasks->groupBy('sales_id')
            ->map(fn ($items) => [
                'sales' => $items->first()->sales,
                'isMe' => (int) $items->first()->sales_id === (int) $user->id,
                'tasks' => $items,
                'done' => $items->filter(fn (DailyTask $t) => $t->status === DailyTaskStatus::Selesai)->count(),
                'active' => $items->reject(fn (DailyTask $t) => $t->status === DailyTaskStatus::Dibatalkan)->count(),
            ])
            // Jadwal sendiri di atas, lalu nama sales.
            ->sortBy(fn (array $g) => [$g['isMe'] ? 0 : 1, mb_strtolower($g['sales']?->name ?? '')])
            ->values();

        return view('sales.schedules.index', [
            'groups' => $groups,
            'areaName' => $area?->name,
            'date' => $date,
            'isToday' => $date === $today,
            'dateLabel' => $day->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'prevDate' => $day->subDay()->toDateString(),
            'nextDate' => $day->addDay()->toDateString(),
            'total' => $tasks->count(),
        ]);
    }
}
