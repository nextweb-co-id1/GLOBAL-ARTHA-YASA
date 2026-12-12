<?php

namespace App\Http\Controllers\Concerns;

use App\Exports\ConsignmentItemsExport;
use App\Exports\ConsignmentStocksExport;
use App\Exports\OrderItemsExport;
use App\Exports\OrdersExport;
use App\Exports\ReceivableDetailSheet;
use App\Exports\ReceivablesExport;
use App\Exports\ReceivableSummarySheet;
use App\Exports\TasksExport;
use App\Exports\VisitMapExport;
use App\Exports\VisitsExport;
use App\Exports\WarehouseStocksExport;
use App\Services\ConsignmentReportService;
use App\Services\FieldReportService;
use App\Services\MasterDashboardService;
use App\Services\OrderReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Aksi Export Laporan bersama master & ASM. Controller pemakai menentukan batas area lewat
 * reportScope(): null = semua area (master), list id = area ASM (App\Support\AsmScope).
 *
 * Laporan: Order, Piutang, Konsinyasi, Tugas, Visit, Map Visit, Stok.
 */
trait ExportsReports
{
    /** @return list<int>|null */
    abstract protected function reportScope(Request $request): ?array;

    /** Data halaman Export Laporan. @return array<string, mixed> */
    protected function reportPageData(Request $request): array
    {
        $scope = $this->reportScope($request);
        $orders = app(OrderReportService::class);
        $consignments = app(ConsignmentReportService::class);
        $field = app(FieldReportService::class);

        return [
            'filters' => $orders->filters($request->query(), $scope),
            'consignmentFilters' => $consignments->filters($request->query(), $scope),
            'fieldFilters' => $field->filters($request->query(), $scope),
            'periods' => MasterDashboardService::PERIODS,
            'kinds' => OrderReportService::KINDS,
            'stockKinds' => FieldReportService::STOCK_KINDS,
            'areas' => $orders->areas($scope),
            'creators' => $orders->creators($scope),
            'outlets' => $orders->outlets($scope),
            'consignmentOutlets' => $consignments->outlets($scope),
            'officers' => $field->officers($scope),
        ];
    }

    /** Unduh Lap. Order (.xlsx) sesuai filter (query string). */
    public function orders(Request $request): BinaryFileResponse
    {
        $service = app(OrderReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        $export = $filters['kind'] === 'per_item'
            ? new OrderItemsExport($service->items($filters))
            : new OrdersExport($service->orders($filters));

        return Excel::download($export, $service->filename($filters));
    }

    /** Unduh Lap. Piutang (.xlsx): sheet ringkasan/detail + sheet Info. */
    public function receivables(Request $request): BinaryFileResponse
    {
        $service = app(ConsignmentReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        $sheet = $filters['kind'] === 'detail'
            ? new ReceivableDetailSheet($service->receivableDetail($filters))
            : new ReceivableSummarySheet($service->receivableSummary($filters));

        return Excel::download(
            new ReceivablesExport($sheet, $service->receivableInfo($filters)),
            $service->receivableFilename($filters),
        );
    }

    /** Unduh Lap. Konsinyasi (.xlsx) sesuai filter. */
    public function consignments(Request $request): BinaryFileResponse
    {
        $service = app(ConsignmentReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        return Excel::download(
            new ConsignmentItemsExport($service->consignmentItems($filters)),
            $service->consignmentFilename($filters),
        );
    }

    /** Unduh Lap. Tugas (.xlsx). */
    public function tasks(Request $request): BinaryFileResponse
    {
        $service = app(FieldReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        return Excel::download(new TasksExport($service->tasks($filters)), $service->tasksFilename($filters));
    }

    /** Unduh Lap. Visit (.xlsx). */
    public function visits(Request $request): BinaryFileResponse
    {
        $service = app(FieldReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        return Excel::download(new VisitsExport($service->visits($filters)), $service->visitsFilename($filters));
    }

    /** Unduh Map Visit (.xlsx): koordinat check-in & outlet + tautan Google Maps. */
    public function visitMap(Request $request): BinaryFileResponse
    {
        $service = app(FieldReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        return Excel::download(new VisitMapExport($service->visitMap($filters)), $service->visitMapFilename($filters));
    }

    /** Unduh Lap. Stok (.xlsx): stok gudang per area, atau sisa titipan di outlet. */
    public function stocks(Request $request): BinaryFileResponse
    {
        $service = app(FieldReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        $export = $filters['kind'] === 'konsinyasi'
            ? new ConsignmentStocksExport($service->consignmentStocks($filters))
            : new WarehouseStocksExport($service->warehouseStocks($filters));

        return Excel::download($export, $service->stocksFilename($filters));
    }

    // =========================================================================
    // PDF EXPORTS
    // =========================================================================

    /** Unduh Lap. Order PDF sesuai filter (query string). */
    public function ordersPdf(Request $request): Response
    {
        $service = app(OrderReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        if ($filters['kind'] === 'per_item') {
            $items = $service->items($filters)->get();
            $data = ['items' => $items, 'kind' => 'per_item'];
        } else {
            $orders = $service->orders($filters)->get();
            $data = ['orders' => $orders, 'kind' => 'per_order'];
        }

        $data['filters'] = $filters;
        $data['title'] = 'Laporan Order';

        $pdf = Pdf::loadView('master.reports.pdf.orders', $data);
        $pdf->setPaper('a4', 'landscape');

        return $pdf->download(str_replace('.xlsx', '.pdf', $service->filename($filters)));
    }

    /** Unduh Lap. Piutang PDF. */
    public function receivablesPdf(Request $request): Response
    {
        $service = app(ConsignmentReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        if ($filters['kind'] === 'detail') {
            $items = $service->receivableDetail($filters); // Collection, bukan query builder
            $data = ['items' => $items, 'kind' => 'detail'];
        } else {
            $items = $service->receivableSummary($filters); // Collection, bukan query builder
            $data = ['items' => $items, 'kind' => 'ringkasan'];
        }

        $data['filters'] = $filters;
        $data['info'] = $service->receivableInfo($filters);
        $data['title'] = 'Laporan Piutang';

        $pdf = Pdf::loadView('master.reports.pdf.receivables', $data);
        $pdf->setPaper('a4', 'portrait');

        return $pdf->download(str_replace('.xlsx', '.pdf', $service->receivableFilename($filters)));
    }

    /** Unduh Lap. Konsinyasi PDF. */
    public function consignmentsPdf(Request $request): Response
    {
        $service = app(ConsignmentReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        $data = [
            'items' => $service->consignmentItems($filters)->get(),
            'filters' => $filters,
            'title' => 'Laporan Konsinyasi',
        ];

        $pdf = Pdf::loadView('master.reports.pdf.consignments', $data);
        $pdf->setPaper('a4', 'landscape');

        return $pdf->download(str_replace('.xlsx', '.pdf', $service->consignmentFilename($filters)));
    }

    /** Unduh Lap. Tugas PDF. */
    public function tasksPdf(Request $request): Response
    {
        $service = app(FieldReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        $data = [
            'tasks' => $service->tasks($filters)->get(),
            'filters' => $filters,
            'title' => 'Laporan Tugas',
        ];

        $pdf = Pdf::loadView('master.reports.pdf.tasks', $data);
        $pdf->setPaper('a4', 'landscape');

        return $pdf->download(str_replace('.xlsx', '.pdf', $service->tasksFilename($filters)));
    }

    /** Unduh Lap. Visit PDF. */
    public function visitsPdf(Request $request): Response
    {
        $service = app(FieldReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        $data = [
            'visits' => $service->visits($filters)->get(),
            'filters' => $filters,
            'title' => 'Laporan Visit',
        ];

        $pdf = Pdf::loadView('master.reports.pdf.visits', $data);
        $pdf->setPaper('a4', 'landscape');

        return $pdf->download(str_replace('.xlsx', '.pdf', $service->visitsFilename($filters)));
    }

    /** Unduh Lap. Stok PDF. */
    public function stocksPdf(Request $request): Response
    {
        $service = app(FieldReportService::class);
        $filters = $service->filters($request->query(), $this->reportScope($request));

        if ($filters['kind'] === 'konsinyasi') {
            $stocks = $service->consignmentStocks($filters)->get();
            $data = ['stocks' => $stocks, 'kind' => 'konsinyasi'];
        } else {
            $stocks = $service->warehouseStocks($filters)->get();
            $data = ['stocks' => $stocks, 'kind' => 'gudang'];
        }

        $data['filters'] = $filters;
        $data['title'] = 'Laporan Stok';

        $pdf = Pdf::loadView('master.reports.pdf.stocks', $data);
        $pdf->setPaper('a4', $filters['kind'] === 'konsinyasi' ? 'portrait' : 'landscape');

        return $pdf->download(str_replace('.xlsx', '.pdf', $service->stocksFilename($filters)));
    }
}
