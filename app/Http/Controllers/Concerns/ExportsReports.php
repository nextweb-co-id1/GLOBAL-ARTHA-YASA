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
use Illuminate\Http\Request;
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
}
