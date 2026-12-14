<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TaskHistoryService;
use App\Support\AsmScope;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

/**
 * Riwayat Tugas (role ASM, READ-ONLY): task & kunjungan dalam satu periode untuk ASM sendiri
 * dan sales miliknya (users.asm_id), di area ASM (AsmScope). Logika di TaskHistoryService.
 */
class TaskHistoryController extends Controller
{
    public function index(Request $request, TaskHistoryService $service): View
    {
        $asm = $request->user();
        $scope = AsmScope::for($asm);

        // Pelaku: ASM sendiri + semua sales miliknya (termasuk nonaktif/terhapus: riwayatnya tetap ada).
        $sales = User::withTrashed()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asm->id)
            ->orderBy('name')
            ->get(['id', 'name', 'deleted_at']);
        $users = $sales->prepend($asm);
        $areas = $scope->areas();

        $filters = $service->filters($request->query(), $users, $areas);
        $result = $service->history(
            $users->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $scope->areaIds(),
            $filters,
            (int) $request->query('page', 1),
            route('asm.task-history.index'),
        );
        $result['paginator']->appends(array_filter([
            'periode' => $filters['period'] === TaskHistoryService::DEFAULT_PERIOD ? '' : $filters['period'],
            'dari' => $filters['period'] === 'custom' ? $filters['dari'] : '',
            'sampai' => $filters['period'] === 'custom' ? $filters['sampai'] : '',
            'pelaku' => $filters['pelaku'], 'area' => $filters['area'], 'jenis' => $filters['jenis'],
            'status' => $filters['status'], 'hasil' => $filters['hasil'], 'q' => $filters['q'],
        ], fn ($v) => $v !== ''));

        // Data untuk chart (count per tanggal)
        $chartData = $this->prepareChartData($result['groups'], $filters);

        return view('asm.task-history.index', [
            'filters' => $filters,
            'periods' => TaskHistoryService::PERIODS,
            'salesOptions' => $sales->reject(fn (User $u) => $u->id === $asm->id)->values(),
            'areaOptions' => $areas,
            'hasAreas' => $scope->hasAreas(),
            'asmId' => $asm->id,
            'chartData' => $chartData,
        ] + $result);
    }

    public function export(Request $request, TaskHistoryService $service): Response
    {
        $asm = $request->user();
        $scope = AsmScope::for($asm);

        $sales = User::withTrashed()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asm->id)
            ->orderBy('name')
            ->get(['id', 'name', 'deleted_at']);
        $users = $sales->prepend($asm);
        $areas = $scope->areas();

        $filters = $service->filters($request->query(), $users, $areas);
        
        // Get all data (no pagination)
        $rows = $service->lightRows(
            $users->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $scope->areaIds(),
            $filters
        );

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Riwayat Tugas');

        // Header
        $headers = ['No', 'Tanggal', 'Jam', 'Pelaku', 'Area', 'Outlet', 'Jenis', 'Status', 'Hasil', 'Durasi', 'Jarak'];
        $sheet->fromArray($headers, null, 'A1');
        
        // Style header
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E40AF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ];
        $sheet->getStyle('A1:K1')->applyFromArray($headerStyle);
        $sheet->getRowDimension(1)->setRowHeight(25);

        // Hydrate data
        $pageRows = collect($rows->take(5000)); // Limit untuk prevent memory issue
        $items = $service->hydrateForExport($pageRows);

        // Data rows
        $row = 2;
        foreach ($items as $index => $item) {
            $sheet->fromArray([
                $index + 1,
                $item['date'],
                $item['time'] ?? '-',
                $item['actor'] ?? '-',
                $item['area'] ?? '-',
                $item['outlet_name'] ?? '-',
                $item['kind_label'],
                $item['status_label'],
                $item['result_label'] ?? '-',
                $item['duration'] ?? '-',
                $item['distance'] ?? '-',
            ], null, "A{$row}");
            $row++;
        }

        // Auto-size columns
        foreach (range('A', 'K') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Borders for all data
        $sheet->getStyle("A1:K".($row - 1))->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]],
        ]);

        $writer = new Xlsx($spreadsheet);
        $filename = 'riwayat-tugas-' . $filters['dari'] . '-' . $filters['sampai'] . '.xlsx';

        $temp = tmpfile();
        $tempPath = stream_get_meta_data($temp)['uri'];
        $writer->save($tempPath);

        return response()->make(file_get_contents($tempPath), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Prepare data for chart visualization
     */
    private function prepareChartData($groups, $filters): array
    {
        $dates = [];
        $taskCounts = [];
        $doneCounts = [];

        foreach ($groups as $group) {
            $dates[] = \Carbon\Carbon::parse($group['date'])->format('d/m');
            $taskCounts[] = $group['tasks'];
            $doneCounts[] = $group['done'];
        }

        return [
            'dates' => $dates,
            'tasks' => $taskCounts,
            'done' => $doneCounts,
        ];
    }
}
