<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Export Laporan (role master), semua area. Daftar laporan di config/reports.php:
 * - Lap. Order (Per order / Per item)
 * - Lap. Piutang (Ringkasan per outlet / Detail transaksi) — sumber konsinyasi, modul Kasir belum ada
 * - Lap. Konsinyasi (per item dokumen titip/lapor/retur)
 * - Lap. Tugas, Lap. Visit, Map Visit, Lap. Stok (gudang per area / sisa titipan outlet)
 *
 * Aksi unduh ada di trait ExportsReports (dipakai juga Export Laporan Area ASM).
 */
class ReportController extends Controller
{
    use ExportsReports;

    public function index(Request $request): View
    {
        return view('master.reports.index', $this->reportPageData($request) + ['routePrefix' => 'master.reports']);
    }

    protected function reportScope(Request $request): ?array
    {
        return null;
    }
}
