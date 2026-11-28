<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ConsignmentContext;
use App\Http\Requests\Asm\StoreConsignmentReturnRequest;
use App\Models\Outlet;
use App\Services\ConsignmentService;
use App\Services\VisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Retur konsinyasi (Sales): pilih outlet yang punya stok konsinyasi, isi jumlah & kondisi
 * (baik/rusak) per produk dan alasan retur. Buatan Sales MENUNGGU validasi ASM; baru saat
 * divalidasi stok konsinyasi berkurang, item baik kembali ke stok area, item rusak jadi kerugian.
 */
class ConsignmentReturnController extends Controller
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
            'title' => 'Retur Konsinyasi',
            'subtitle' => 'Pilih outlet yang mengembalikan barang titipan.',
            'empty' => 'Belum ada outlet dengan stok konsinyasi di area kerja Anda.',
            'outlets' => $this->stockOutletRows($user, fn (Outlet $o) => route('sales.consignments.return.create.form', ['outlet' => $o->id, 'visit' => $visit])),
        ]);
    }

    /** Form retur satu outlet. ?visit={id} = dari kunjungan berjalan. */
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
            'mode' => 'retur',
            'outlet' => $outlet,
            'visit' => $visit,
            'products' => $this->service->outletStockLines($outlet),
            'summary' => $this->service->outletSummary($outlet),
        ]);
    }

    public function store(StoreConsignmentReturnRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $document = $this->service->createRetur(
            $user,
            $outlet,
            $request->validated('items'),
            $request->validated('reason'),
            $this->storeVisit($request, $user, $outlet),
        );

        return redirect()->route('sales.consignments.documents.show', $document)
            ->with('success', ConsignmentController::createdMessage($document));
    }
}
