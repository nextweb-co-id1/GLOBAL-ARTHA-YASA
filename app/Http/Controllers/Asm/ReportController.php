<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Support\AsmScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Export Laporan Area (ASM): laporan yang sama dengan Export Laporan master (Order, Piutang,
 * Konsinyasi, Tugas, Visit, Map Visit, Stok), dibatasi area rotasi ASM yang berjalan hari ini
 * (AsmScope). Area di luar scope yang dikirim lewat URL diabaikan (tetap dibatasi area ASM).
 */
class ReportController extends Controller
{
    use ExportsReports;

    public function index(Request $request): View
    {
        $scope = AsmScope::for($request->user());

        return view('asm.reports.index', $this->reportPageData($request) + [
            'routePrefix' => 'asm.reports',
            'hasAreas' => $scope->hasAreas(),
            'areaLabel' => $scope->label(),
        ]);
    }

    protected function reportScope(Request $request): ?array
    {
        return AsmScope::for($request->user())->areaIds();
    }
}
