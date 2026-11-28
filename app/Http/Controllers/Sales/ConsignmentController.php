<?php

namespace App\Http\Controllers\Sales;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ConsignmentContext;
use App\Http\Requests\Asm\StoreConsignmentRequest;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use App\Services\ConsignmentService;
use App\Services\VisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Konsinyasi (role Sales): ringkasan, Titip Barang (manual & dari kunjungan), riwayat dokumen,
 * detail dokumen, stok konsinyasi per outlet, dan menu konsinyasi kunjungan. Mirror dari
 * App\Http\Controllers\Asm\ConsignmentController; logika inti di ConsignmentService.
 *
 * Dokumen buatan Sales MENUNGGU validasi ASM (stok/tagihan baru berubah saat divalidasi).
 * Outlet di luar area kerja hari ini -> 404. Dokumen milik user lain -> 404.
 */
class ConsignmentController extends Controller
{
    use ConsignmentContext;

    public const PERIODS = [
        'hari_ini' => 'Hari ini',
        '7_hari' => '7 hari terakhir',
        'bulan_ini' => 'Bulan ini',
        'bulan_lalu' => 'Bulan lalu',
    ];

    public const DEFAULT_PERIOD = 'bulan_ini';

    public function __construct(
        private readonly ConsignmentService $service,
        private readonly VisitService $visits,
    ) {}

    /** Halaman utama Konsinyasi: ringkasan area kerja (stok & tagihan) dan dokumen milik sendiri. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $areaId = $this->areaId($user);
        [$monthStart, $monthEnd] = $this->periodRange('bulan_ini');

        $stockStats = ConsignmentStock::query()
            ->join('outlets', 'outlets.id', '=', 'consignment_stocks.outlet_id')
            ->where('consignment_stocks.quantity', '>', 0)
            ->where('outlets.area_id', $areaId ?? 0)
            ->selectRaw('COUNT(DISTINCT consignment_stocks.outlet_id) as outlet_count')
            ->selectRaw('COALESCE(SUM(consignment_stocks.quantity), 0) as unit_count')
            ->selectRaw('COALESCE(SUM(consignment_stocks.quantity * consignment_stocks.unit_price), 0) as total_value')
            ->toBase()
            ->first();

        $outletIds = $areaId ? Outlet::query()->where('area_id', $areaId)->pluck('id')->all() : [];
        $balances = $outletIds ? $this->service->balances($outletIds) : collect();

        $documents = ConsignmentDocument::query()->createdBy($user->id);
        $monthDocs = (clone $documents)->inPeriod($monthStart, $monthEnd)
            ->groupBy('type')->selectRaw('type, COUNT(*) as total')->pluck('total', 'type');

        $payments = ConsignmentPayment::query()->createdBy($user->id);

        return view('sales.consignments.index', [
            'stats' => [
                'outlets' => (int) $stockStats->outlet_count,
                'units' => (int) $stockStats->unit_count,
                'value' => (int) $stockStats->total_value,
                'outstanding' => (int) $balances->sum('outstanding'),
                'debtors' => $balances->filter(fn ($b) => $b['outstanding'] > 0)->count(),
                'paidThisMonth' => (int) (clone $payments)->validated()->inPeriod($monthStart, $monthEnd)->sum('amount'),
                'pending' => (clone $documents)->pending()->count() + (clone $payments)->pending()->count(),
                'titip' => (int) ($monthDocs[ConsignmentDocumentType::Titip->value] ?? 0),
                'lapor' => (int) ($monthDocs[ConsignmentDocumentType::Lapor->value] ?? 0),
                'retur' => (int) ($monthDocs[ConsignmentDocumentType::Retur->value] ?? 0),
                'documents' => (int) $monthDocs->sum(),
            ],
        ]);
    }

    /** Riwayat dokumen konsinyasi milik Sales ini. Filter: jenis, periode, cari, status, outlet. */
    public function documentsIndex(Request $request): View
    {
        $user = $request->user();
        $filters = $this->filters($request);
        $jenis = is_string($v = $request->query('jenis')) && in_array($v, ConsignmentDocumentType::values(), true) ? $v : '';
        $filters['jenis'] = $jenis;
        [$from, $to] = $this->periodRange($filters['periode']);

        $documents = ConsignmentDocument::query()
            ->createdBy($user->id)
            ->inPeriod($from, $to)
            ->search($filters['q'])
            ->when($jenis !== '', fn ($q) => $q->where('type', $jenis))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['outlet'] !== '', fn ($q) => $q->where('outlet_id', (int) $filters['outlet']))
            ->with('outlet:id,code,name,deleted_at', 'creator:id,name,deleted_at')
            ->withCount('items')
            ->withSum('items', 'quantity')
            ->orderByDesc('document_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('sales.consignments.documents', [
            'documents' => $documents,
            'filters' => $filters,
            'periodLabel' => self::PERIODS[$filters['periode']],
            'outlets' => $this->visits->visitableOutlets($user)
                ->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /** Riwayat titip -> riwayat dokumen dengan filter jenis titip. */
    public function titipIndex(Request $request): RedirectResponse
    {
        $query = collect($request->query())->only(['periode', 'q', 'status', 'outlet', 'page'])->all();

        return redirect()->route('sales.consignments.documents', ['jenis' => ConsignmentDocumentType::Titip->value] + $query);
    }

    /** Titip manual: pilih outlet aktif di area kerja Sales. */
    public function titipCreate(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($this->areaId($user) === null) {
            return redirect()->route('sales.consignments.index')->with('error', self::NO_AREA_MESSAGE);
        }

        $visit = $this->visitParam($request);
        $outlets = $this->visits->visitableOutlets($user)
            ->with('area:id,name')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'address', 'latitude', 'longitude', 'area_id']);

        return view('sales.consignments.create', [
            'title' => 'Titip Barang',
            'subtitle' => 'Pilih outlet yang akan menerima barang titipan.',
            'empty' => 'Belum ada outlet aktif di area kerja Anda.',
            'outlets' => $this->pickerRows($outlets, fn (Outlet $o) => route('sales.consignments.titip.create.form', ['outlet' => $o->id, 'visit' => $visit])),
        ]);
    }

    /** Form titip satu outlet. ?visit={id} = Titip Barang dari kunjungan berjalan. */
    public function titipCreateForm(Request $request, Outlet $outlet): View|RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $visit = $this->formVisit($request, $user, $outlet);
        if ($visit instanceof RedirectResponse) {
            return $visit;
        }

        $outlet->loadMissing('area:id,name');
        $available = $this->service->availableAreaStock($outlet->area_id);
        $consigned = ConsignmentStock::query()->where('outlet_id', $outlet->id)
            ->where('quantity', '>', 0)->pluck('quantity', 'product_id');

        $products = Product::query()->approved()->active()
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'category', 'unit', 'unit_content', 'selling_price'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'category' => (string) $p->category,
                'unit' => $p->unit_label,
                'price' => (int) $p->selling_price,
                'stock' => $available[$p->id] ?? 0,
                'consigned' => (int) ($consigned[$p->id] ?? 0),
            ])->values();

        return view('sales.consignments.form', [
            'outlet' => $outlet,
            'visit' => $visit,
            'products' => $products,
            'categories' => $products->pluck('category')->filter()->unique()->sort()->values(),
        ]);
    }

    public function titipStore(StoreConsignmentRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $document = $this->service->createTitip(
            $user,
            $outlet,
            $request->validated('items'),
            $this->storeVisit($request, $user, $outlet),
            $request->validated('notes'),
        );

        return redirect()->route('sales.consignments.documents.show', $document)->with('success', self::createdMessage($document));
    }

    /** Detail dokumen konsinyasi milik sendiri. */
    public function documentShow(Request $request, ConsignmentDocument $document): View
    {
        $this->ensureOwner($request->user(), $document);

        $document->load(ConsignmentDocument::DETAIL_RELATIONS);

        return view('sales.consignments.show', [
            'document' => $document,
            'cancelUrl' => $document->status === ConsignmentStatus::MenungguValidasi
                ? route('sales.consignments.documents.cancel', $document)
                : null,
        ]);
    }

    public function documentCancel(Request $request, ConsignmentDocument $document): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwner($user, $document);

        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            ['reason.required' => 'Alasan pembatalan wajib diisi.', 'reason.max' => 'Alasan maksimal 255 karakter.'],
        );

        $this->service->cancel($document, $user, $data['reason']);

        return redirect()->route('sales.consignments.documents.show', $document)
            ->with('success', "Dokumen {$document->number} dibatalkan.");
    }

    /** Daftar outlet yang punya stok konsinyasi > 0 di area kerja Sales. */
    public function stockIndex(Request $request): View
    {
        $user = $request->user();
        $currentArea = $user->currentArea();
        $get = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';

        $q = Str::limit($get('q'), 100, '');
        $area = $get('area');
        if ($area !== '' && (string) $currentArea?->id !== $area) {
            abort(404);
        }

        $query = ConsignmentStock::query()
            ->join('outlets', 'outlets.id', '=', 'consignment_stocks.outlet_id')
            ->join('areas', 'areas.id', '=', 'outlets.area_id')
            ->where('consignment_stocks.quantity', '>', 0)
            ->whereNull('outlets.deleted_at')
            ->where('outlets.area_id', $currentArea?->id ?? 0);

        $like = '%'.addcslashes($q, '%_\\').'%';
        if ($q !== '') {
            $query->where(fn ($sub) => $sub->where('outlets.name', 'like', $like)->orWhere('outlets.code', 'like', $like));
        }

        $rows = $query
            ->select('outlets.id as outlet_id', 'outlets.code', 'outlets.name', 'areas.name as area_name')
            ->selectRaw('COUNT(*) as sku_count')
            ->selectRaw('SUM(consignment_stocks.quantity) as total_qty')
            ->selectRaw('SUM(consignment_stocks.quantity * consignment_stocks.unit_price) as total_value')
            ->selectRaw('MAX(consignment_stocks.last_titip_at) as last_titip_at')
            ->groupBy('outlets.id', 'outlets.code', 'outlets.name', 'areas.name')
            ->orderBy('outlets.name')
            ->paginate(20)
            ->withQueryString();

        return view('sales.consignments.stock', [
            'rows' => $rows,
            'areas' => collect($currentArea ? [$currentArea] : []),
            'q' => $q,
            'area' => $area,
        ]);
    }

    /** Detail stok konsinyasi satu outlet + tagihan + riwayat dokumen milik Sales ini di outlet itu. */
    public function stockShow(Request $request, Outlet $outlet): View
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);
        $outlet->loadMissing('area:id,name');

        $stocks = ConsignmentStock::query()
            ->join('products', 'products.id', '=', 'consignment_stocks.product_id')
            ->where('consignment_stocks.outlet_id', $outlet->id)
            ->where('consignment_stocks.quantity', '>', 0)
            ->select('consignment_stocks.*', 'products.sku', 'products.name as product_name')
            ->orderBy('products.name')
            ->get();

        $documents = ConsignmentDocument::query()
            ->where('outlet_id', $outlet->id)
            ->createdBy($user->id)
            ->with('creator:id,name,deleted_at')
            ->orderByDesc('document_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('sales.consignments.stock-show', [
            'outlet' => $outlet,
            'stocks' => $stocks,
            'documents' => $documents,
            'summary' => $this->service->outletSummary($outlet),
        ]);
    }

    /** Titip Barang dari kunjungan berjalan. */
    public function takeTitip(Request $request, Visit $visit): RedirectResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('update', $visit), 404);

        if (! $visit->isRunning()) {
            return $this->visitEndedRedirect($visit);
        }

        return redirect()->route('sales.consignments.titip.create.form', [
            'outlet' => $visit->outlet_id,
            'visit' => $visit->id,
        ]);
    }

    /** Pilihan aksi konsinyasi untuk outlet kunjungan berjalan (Titip, Lapor, Bayar, Retur). */
    public function visitMenu(Request $request, Visit $visit): View|RedirectResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('update', $visit), 404);

        if (! $visit->isRunning()) {
            return $this->visitEndedRedirect($visit);
        }

        $visit->loadMissing('outlet:id,code,name,area_id,is_active,deleted_at', 'outlet.area:id,name');
        abort_unless($visit->outlet && $this->visits->canVisit($request->user(), $visit->outlet), 404);

        return view('sales.consignments.visit', [
            'visit' => $visit,
            'outlet' => $visit->outlet,
            'summary' => $this->service->outletSummary($visit->outlet),
        ]);
    }

    // ------------------------------------------------------------------

    /** "Dokumen KSG-... berhasil dibuat dan menunggu validasi ASM." */
    public static function createdMessage(ConsignmentDocument $document): string
    {
        $message = "Dokumen {$document->number} berhasil dibuat";

        return $message.($document->status === ConsignmentStatus::MenungguValidasi
            ? ' dan menunggu validasi ASM.'
            : '.');
    }

    private function ensureOwner(User $user, ConsignmentDocument $document): void
    {
        abort_unless($document->created_by === $user->id, 404);
    }
}
