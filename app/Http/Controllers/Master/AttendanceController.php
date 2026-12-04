<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Services\AttendanceReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Absensi Pengguna (role master): pantau kehadiran ASM & Sales. READ-ONLY.
 * Absen (ASM: masuk/pulang, Sales: pagi/sore) dan pengajuan izin dibuat nanti di role
 * masing-masing. Filter lewat query string:
 *   ?tampilan=harian&tanggal=Y-m-d | ?tampilan=bulanan&bulan=Y-m, plus &area=ID&role=asm|sales&q=...
 */
class AttendanceController extends Controller
{
    public function index(Request $request, AttendanceReportService $report): View
    {
        $areas = Area::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $filters = $report->filters($request->query(), $areas);

        $daily = $filters['view'] === 'harian' ? $report->daily($filters) : null;
        $monthly = $filters['view'] === 'bulanan' ? $report->monthly($filters) : null;

        // Tambahkan query string ke pagination
        if ($daily) {
            $daily['rows']->withQueryString();
        }
        if ($monthly) {
            $monthly['rows']->withQueryString();
        }

        return view('master.attendances.index', [
            'filters' => $filters,
            'areas' => $areas,
            'views' => AttendanceReportService::VIEWS,
            'roles' => AttendanceReportService::ROLES,
            'daily' => $daily,
            'monthly' => $monthly,
        ]);
    }
}
