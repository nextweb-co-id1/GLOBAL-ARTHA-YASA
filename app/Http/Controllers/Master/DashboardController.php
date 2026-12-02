<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Services\MasterDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Dashboard role master. Filter periode & area lewat query string
     * (?periode=bulan_ini&area=3, atau ?periode=custom&dari=Y-m-d&sampai=Y-m-d).
     * Semua hitungan ada di MasterDashboardService.
     */
    public function index(Request $request, MasterDashboardService $dashboard): View
    {
        $areas = Area::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $filters = $dashboard->filters($request->query(), $areas);

        return view('master.dashboard', [
            'filters' => $filters,
            'areas' => $areas,
            'periods' => MasterDashboardService::PERIODS,
            'data' => $dashboard->summary($filters['from'], $filters['to'], $filters['area']),
            // Grafik omzet hanya di dashboard Master (ASM tidak mengirim ini -> panel tidak tampil).
            'omzetTrend' => $dashboard->omzetTrend($filters['from'], $filters['to'], $filters['area']),
        ]);
    }
}
