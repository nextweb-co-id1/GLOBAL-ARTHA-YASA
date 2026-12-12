<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ConsignmentReportService;
use App\Services\FieldReportService;
use App\Services\OrderReportService;
use App\Support\AsmScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Export Laporan (role master), semua area. Daftar laporan di config/reports.php:
 * - Lap. Order (Per order / Per item)
 * - Lap. Piutang (Ringkasan per outlet / Detail transaksi) — sumber konsinyasi, modul Kasir belum ada
 * - Lap. Konsinyasi (per item dokumen titip/lapor/retur)
 * - Lap. Tugas, Lap. Visit, Map Visit, Lap. Stok (gudang per area / sisa titipan outlet)
 *
 * Halaman memakai satu filter (tanggal, area, ASM, Sales) yang ikut dibawa setiap tombol unduh.
 * Parameter yang dikirim ke endpoint unduhan:
 * - periode=custom, dari, sampai : periode (dibaca MasterDashboardService::filters()).
 * - area                         : area terpilih.
 * - asm                          : dibaca reportScope() -> laporan dibatasi ke area aktif ASM tsb.
 * - dibuat_oleh (Order) / petugas (Tugas, Visit, Map Visit) : Sales terpilih.
 * Jumlah data di tiap kartu dihitung dengan service & parameter yang sama dengan unduhan.
 *
 * Aksi unduh ada di trait ExportsReports (dipakai juga Export Laporan Area ASM).
 */
class ReportController extends Controller
{
    use ExportsReports;

    public function __construct(
        private readonly OrderReportService $orderService,
        private readonly ConsignmentReportService $consignmentService,
        private readonly FieldReportService $fieldService,
    ) {}

    public function index(Request $request): View
    {
        $get = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';

        $asm = $this->selectedAsm($get('asm'));
        $scope = $asm ? AsmScope::for($asm)->areaIds() : null;

        // Periode & area dinormalkan oleh service yang sama dengan endpoint unduhan.
        $period = $this->orderService->filters([
            'periode' => 'custom',
            'dari' => $get('dari'),
            'sampai' => $get('sampai'),
            'area' => $get('area'),
        ], $scope);

        $sales = $this->selectedSales($get('sales'), $asm, $period['area']);

        $filters = [
            'dari' => $period['dari'],
            'sampai' => $period['sampai'],
            'area' => $period['area'] === null ? '' : (string) $period['area'],
            'asm' => $asm ? (string) $asm->id : '',
            'sales' => $sales ? (string) $sales->id : '',
        ];

        $downloads = $this->downloadParams($filters);

        return view('master.reports.index', [
            'filters' => $filters,
            'downloads' => $downloads,
            'counts' => $this->counts($downloads),
            'areaOptions' => $this->orderService->areas(null)->pluck('name', 'id')->all(),
            'asmOptions' => $this->asmOptions($filters['area']),
            'salesOptions' => $this->salesOptions($asm, $filters['area']),
            'routePrefix' => 'master.reports',
        ]);
    }

    /** Master: semua area, kecuali parameter "asm" diisi -> area aktif ASM tersebut. */
    protected function reportScope(Request $request): ?array
    {
        $asm = $this->selectedAsm(is_string($request->query('asm')) ? trim($request->query('asm')) : '');

        return $asm ? AsmScope::for($asm)->areaIds() : null;
    }

    // ------------------------------------------------------------------
    // Filter
    // ------------------------------------------------------------------

    private function selectedAsm(string $id): ?User
    {
        if (! ctype_digit($id)) {
            return null;
        }

        return User::query()->where('role', User::ROLE_ASM)->find((int) $id);
    }

    /** Sales harus ber-role sales dan berada di bawah ASM / di area terpilih (bila diisi). */
    private function selectedSales(string $id, ?User $asm, ?int $areaId): ?User
    {
        if (! ctype_digit($id)) {
            return null;
        }

        $sales = User::query()->where('role', User::ROLE_SALES)->find((int) $id);

        if (! $sales
            || ($asm && (int) $sales->asm_id !== $asm->id)
            || ($areaId !== null && (int) $sales->area_id !== $areaId)) {
            return null;
        }

        return $sales;
    }

    /**
     * Query string untuk setiap tombol unduh (nilai kosong tidak dikirim).
     *
     * @param  array{dari: string, sampai: string, area: string, asm: string, sales: string}  $filters
     * @return array<string, array<string, string>>
     */
    private function downloadParams(array $filters): array
    {
        $clean = fn (array $params) => array_filter($params, fn ($v) => $v !== '' && $v !== null);

        $base = ['periode' => 'custom', 'dari' => $filters['dari'], 'sampai' => $filters['sampai'],
            'area' => $filters['area'], 'asm' => $filters['asm']];
        $areaOnly = ['area' => $filters['area'], 'asm' => $filters['asm']];

        // Jenis laporan (jenis) & status order dikirim oleh tombol / kolom di kartu masing-masing.
        return [
            'orders' => $clean($base + ['dibuat_oleh' => $filters['sales']]),
            'receivables' => $clean($base),
            'consignments' => $clean($base),
            'tasks' => $clean($base + ['petugas' => $filters['sales']]),
            'visits' => $clean($base + ['petugas' => $filters['sales']]),
            'stocks' => $clean($areaOnly),
        ];
    }

    /**
     * Jumlah baris tiap laporan, dihitung persis seperti endpoint unduhan (Order: status default Terverifikasi).
     *
     * @param  array<string, array<string, string>>  $downloads
     * @return array<string, int>
     */
    private function counts(array $downloads): array
    {
        $filters = function (object $service, string $key, array $extra = []) use ($downloads) {
            $params = $extra + $downloads[$key];

            return $service->filters($params, $this->reportScope(new Request($params)));
        };
        $order = $this->orderService;
        $cons = $this->consignmentService;
        $field = $this->fieldService;

        return [
            'orders' => $order->orders($filters($order, 'orders'))->count(),
            'receivables_summary' => $cons->receivableSummary($filters($cons, 'receivables', ['jenis' => 'ringkasan']))->count(),
            'receivables_detail' => $cons->receivableDetail($filters($cons, 'receivables', ['jenis' => 'detail']))->count(),
            'consignments' => $cons->consignmentItems($filters($cons, 'consignments'))->count(),
            'tasks' => $field->tasks($filters($field, 'tasks'))->count(),
            'visits' => $field->visits($filters($field, 'visits'))->count(),
            'visit_map' => $field->visitMap($filters($field, 'visits'))->count(),
            'stocks' => $field->warehouseStocks($filters($field, 'stocks', ['jenis' => 'gudang']))->count(),
            'consignment_stocks' => $field->consignmentStocks($filters($field, 'stocks', ['jenis' => 'konsinyasi']))->count(),
        ];
    }

    // ------------------------------------------------------------------
    // Pilihan dropdown (bertingkat: Area -> ASM -> Sales)
    // ------------------------------------------------------------------

    /** @return array<int|string, string> */
    private function asmOptions(string $area): array
    {
        return User::query()
            ->where('role', User::ROLE_ASM)
            ->when($area !== '', fn ($q) => $q->whereHas('activeAreas', fn ($a) => $a->where('areas.id', (int) $area)))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /** @return array<int|string, string> */
    private function salesOptions(?User $asm, string $area): array
    {
        return User::query()
            ->where('role', User::ROLE_SALES)
            ->when($asm, fn ($q) => $q->where('asm_id', $asm->id))
            ->when($area !== '', fn ($q) => $q->where('area_id', (int) $area))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
