<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Services\MasterDashboardService;
use App\Support\AsmScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard ASM: angka & widget sama dengan dashboard master, dibatasi area milik ASM
 * (rotasi yang berjalan hari ini, lewat AsmScope). Filter area lain lewat URL -> 404.
 */
class DashboardController extends Controller
{
    public function index(Request $request, MasterDashboardService $dashboard): View
    {
        $scope = AsmScope::for($request->user());
        $areas = $scope->areas();

        // ?area= hanya boleh area milik ASM ini.
        $areaParam = $request->query('area');
        if (filled($areaParam)) {
            $scope->ensureArea(is_scalar($areaParam) ? (string) $areaParam : null);
        }

        $filters = $dashboard->filters($request->query(), $areas);
        $areaLabel = $filters['area_name'] ?? ($scope->hasAreas() ? $scope->label() : 'Belum ada area');
        $filters['label'] = 'Periode: '.MasterDashboardService::rangeLabel($filters['from'], $filters['to']).' · Area: '.$areaLabel;

        return view('asm.dashboard', [
            'filters' => $filters,
            'areas' => $areas,
            'periods' => MasterDashboardService::PERIODS,
            'hasAreas' => $scope->hasAreas(),
            // Satu area terpilih, atau semua area milik ASM ([] bila belum ada -> semua angka 0).
            'data' => $dashboard->summary($filters['from'], $filters['to'], $filters['area'] !== null ? [$filters['area']] : $scope->areaIds()),
            'omzetTrend' => $dashboard->omzetTrend($filters['from'], $filters['to'], $filters['area'] !== null ? [$filters['area']] : $scope->areaIds()),
        ]);
    }
}
