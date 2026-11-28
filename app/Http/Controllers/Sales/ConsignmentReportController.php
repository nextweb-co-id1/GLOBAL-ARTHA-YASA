<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ConsignmentContext;
use App\Http\Requests\Asm\StoreConsignmentReportRequest;
use App\Models\ConsignmentDocument;
use App\Models\Outlet;
use App\Services\ConsignmentService;
use App\Services\VisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lapor terjual konsinyasi (Sales): pilih outlet yang punya stok konsinyasi, isi jumlah terjual
 * per produk (maks sisa tersedia) + pembayaran (nominal, tanggal bayar, bukti nota lunas), simpan.
 * Buatan Sales MENUNGGU persetujuan ASM (Report Konsinyasi ASM); baru saat disetujui stok
 * konsinyasi outlet berkurang, total menjadi tagihan, dan pembayaran tercatat.
 */
class ConsignmentReportController extends Controller
{
    use ConsignmentContext;

    public function __construct(
        private readonly ConsignmentService $service,
        private readonly VisitService $visits,
    ) {}

    /** Pilih outlet (hanya outlet dengan stok konsinyasi > 0). */
    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($this->areaId($user) === null) {
            return redirect()->route('sales.consignments.index')->with('error', self::NO_AREA_MESSAGE);
        }

        $visit = $this->visitParam($request);

        return view('sales.consignments.create', [
            'title' => 'Lapor Terjual',
            'subtitle' => 'Pilih outlet yang melaporkan barang titipan terjual.',
            'empty' => 'Belum ada outlet dengan stok konsinyasi di area kerja Anda.',
            'outlets' => $this->stockOutletRows($user, fn (Outlet $o) => route('sales.consignments.report.create.form', ['outlet' => $o->id, 'visit' => $visit])),
        ]);
    }

    /** Form lapor terjual satu outlet. ?visit={id} = dari kunjungan berjalan. */
    public function form(Request $request, Outlet $outlet): View|RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $visit = $this->formVisit($request, $user, $outlet);
        if ($visit instanceof RedirectResponse) {
            return $visit;
        }

        $outlet->loadMissing('area:id,name');

        return view('sales.consignments.items-form', [
            'mode' => 'lapor',
            'outlet' => $outlet,
            'visit' => $visit,
            'products' => $this->service->outletStockLines($outlet),
            'summary' => $this->service->outletSummary($outlet),
        ]);
    }

    public function store(StoreConsignmentReportRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $document = $this->service->createLapor(
            $user,
            $outlet,
            $request->validated('items'),
            $this->storeVisit($request, $user, $outlet),
            $request->validated('notes'),
            (int) $request->validated('payment_amount'),
            $request->validated('paid_at'),
            $request->hasPayment() ? $request->file('payment_proof') : null,
            $request->validated('payment_notes'),
        );

        $paid = (int) $document->payment_amount;
        $message = ConsignmentController::createdMessage($document)
            .' Total terjual '.ConsignmentDocument::rupiah($document->total)
            .($paid > 0 ? ', dibayar '.ConsignmentDocument::rupiah($paid) : ', belum ada pembayaran')
            .'. Stok konsinyasi dan tagihan outlet berubah setelah disetujui ASM.';

        return redirect()->route('sales.consignments.documents.show', $document)->with('success', $message);
    }
}
