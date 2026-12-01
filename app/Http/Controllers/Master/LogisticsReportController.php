<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Services\LogisticsReportService;
use App\Services\MasterDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Laporan Logistik (role master): rekap & riwayat mutasi stok serta pengajuan SKU dari
 * Logistik. READ-ONLY. Filter lewat query string:
 * - header : ?periode=bulan_ini&area=3 (atau periode=custom&dari=Y-m-d&sampai=Y-m-d)
 * - riwayat: ?q=...&jenis=stok_masuk&oleh=5 (&produk=ID)
 * Semua hitungan ada di LogisticsReportService.
 */
class LogisticsReportController extends Controller
{
    public function index(Request $request, LogisticsReportService $report): View
    {
        $areas = Area::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $creators = $report->creators();
        $filters = $report->filters($request->query(), $areas, $creators);

        return view('master.logistics-report.index', [
            'filters' => $filters,
            'areas' => $areas,
            'creators' => $creators,
            'periods' => MasterDashboardService::PERIODS,
            'types' => LogisticsReportService::TYPE_LABELS,
            'summary' => $report->summary($filters['from'], $filters['to'], $filters['area']),
            'history' => $report->history($filters),
            'submissions' => $report->submissions($filters['from'], $filters['to']),
            'stockRequests' => $report->stockRequests($filters['from'], $filters['to'], $filters['area']),
            'shipments' => $report->shipments($filters['from'], $filters['to'], $filters['area']),
        ]);
    }
}
