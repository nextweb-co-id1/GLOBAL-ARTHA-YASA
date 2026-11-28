<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\DailyTask;
use App\Models\User;
use App\Models\Visit;
use App\Services\TaskHistoryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Riwayat Tugas (Sales, READ-ONLY): task & kunjungan milik sales sendiri dalam satu periode.
 * Logika di TaskHistoryService (sama dengan ASM). Area yang boleh dilihat = semua area tempat
 * sales ini pernah punya task/kunjungan + area kerja hari ini (sales berotasi antar area).
 */
class TaskHistoryController extends Controller
{
    public function index(Request $request, TaskHistoryService $service): View
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentArea();

        $areaIds = DailyTask::query()->forSales($user->id)->distinct()->pluck('area_id')
            ->merge(Visit::query()->where('user_id', $user->id)->distinct()->pluck('area_id'))
            ->push($current?->id)
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $areas = Area::query()->whereIn('id', $areaIds)->orderBy('name')->get(['id', 'name']);

        $filters = $service->filters($request->query(), collect([$user]), $areas);
        $result = $service->history(
            [(int) $user->id],
            $areas->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $filters,
            (int) $request->query('page', 1),
            route('sales.task-history.index'),
        );
        $result['paginator']->appends(array_filter([
            'periode' => $filters['period'] === TaskHistoryService::DEFAULT_PERIOD ? '' : $filters['period'],
            'dari' => $filters['period'] === 'custom' ? $filters['dari'] : '',
            'sampai' => $filters['period'] === 'custom' ? $filters['sampai'] : '',
            'area' => $filters['area'], 'jenis' => $filters['jenis'],
            'status' => $filters['status'], 'hasil' => $filters['hasil'], 'q' => $filters['q'],
        ], fn ($v) => $v !== ''));

        return view('sales.task-history.index', [
            'filters' => $filters,
            'periods' => TaskHistoryService::PERIODS,
            'areaOptions' => $areas,
            'hasAreas' => $current !== null,
        ] + $result);
    }
}
