<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Product;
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
        $products = Product::query()->orderBy('sku')->get(['id', 'sku', 'name']);
        $filters = $report->filters($request->query(), $areas, $creators);
        $stockRequestFilters = $report->stockRequestFilters($request->query());
        $allFilters = $filters + $stockRequestFilters;

        return view('master.logistics-report.index', [
            'filters' => $allFilters,
            'areas' => $areas,
            'creators' => $creators,
            'products' => $products,
            'periods' => MasterDashboardService::PERIODS,
            'types' => LogisticsReportService::TYPE_LABELS,
            'summary' => $report->summary($filters['from'], $filters['to'], $filters['area']),
            'history' => $report->history($filters),
            'submissions' => $report->submissions($filters['from'], $filters['to']),
            'stockRequests' => $report->stockRequests($allFilters),
            'shipments' => $report->shipments($filters),
        ]);
    }
}
