<?php

namespace App\Http\Controllers\Logistik;

use App\Enums\RequestStatus;
use App\Enums\StockRequestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Logistik\StockRequestFormRequest;
use App\Models\Area;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\StockRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pengajuan stok Logistik. Satu controller dasar untuk dua menu:
 *  - Input Stok (StockInputController): tambah stok masuk, quantity = jumlah masuk (> 0);
 *  - Edit Stok  (StockEditController) : koreksi stok, quantity = angka stok BARU (>= 0).
 *
 * Stok baru berubah setelah Master menyetujui (Approval master). Daftar menampilkan pengajuan
 * semua Logistik; ubah & batal hanya untuk milik sendiri yang masih menunggu. Pengajuan yang
 * ditolak tidak diubah (jejak audit) — "Ajukan ulang" membuat pengajuan baru berisi data lama.
 */
abstract class StockRequestController extends Controller
{
    public const PER_PAGE = 15;

    abstract protected function type(): StockRequestType;

    /** Prefix nama route, mis. 'logistik.stock-inputs'. */
    abstract protected function routeName(): string;

    public function __construct(private readonly StockRequestService $service)
    {
    }

    public function index(Request $request): View
    {
        $areas = Area::orderBy('name')->get(['id', 'name']);
        $get = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        $filters = [
            'q' => mb_substr($get('q'), 0, 100),
            'area' => ctype_digit($get('area')) && $areas->contains('id', (int) $get('area')) ? $get('area') : '',
            'status' => in_array($get('status'), RequestStatus::values(), true) ? $get('status') : '',
            'mine' => $get('mine') === '1' ? '1' : '',
        ];

        $base = fn () => StockRequest::query()->where('type', $this->type()->value);

        $requests = $base()
            ->when($filters['q'] !== '', fn (Builder $q) => $q->whereHas('product', fn (Builder $p) => $p->withTrashed()->search($filters['q'])))
            ->when($filters['area'] !== '', fn (Builder $q) => $q->where('area_id', $filters['area']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['mine'] === '1', fn (Builder $q) => $q->where('submitted_by', $request->user()->id))
            ->with(['product:id,sku,name,unit,unit_content', 'area:id,name', 'submitter:id,name', 'decider:id,name'])
            ->latest()
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $counts = $base()->toBase()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return view('logistik.stock-requests.index', [
            ...$this->viewMeta(),
            'requests' => $requests,
            'filters' => $filters,
            'areas' => $areas,
            'statuses' => collect(RequestStatus::cases())->mapWithKeys(fn (RequestStatus $s) => [$s->value => $s->label()])->all(),
            'stats' => [
                'total' => (int) $counts->sum(),
                'pending' => (int) ($counts[RequestStatus::Pending->value] ?? 0),
                'approved' => (int) ($counts[RequestStatus::Approved->value] ?? 0),
                'rejected' => (int) ($counts[RequestStatus::Rejected->value] ?? 0),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        // Prefill dari halaman Stok Produk (?product=&area=) atau "Ajukan ulang" (?from=id).
        $draft = new StockRequest(['type' => $this->type()]);
        $from = ctype_digit((string) $request->query('from'))
            ? StockRequest::query()->where('type', $this->type()->value)->find((int) $request->query('from'))
            : null;
        if ($from) {
            $draft->fill($from->only(['product_id', 'area_id', 'quantity', 'reason']));
        } else {
            $draft->product_id = ctype_digit((string) $request->query('product')) ? (int) $request->query('product') : null;
            $draft->area_id = ctype_digit((string) $request->query('area')) ? (int) $request->query('area') : null;
        }

        return $this->form($draft, 'create', $from);
    }

    public function store(StockRequestFormRequest $request): RedirectResponse
    {
        [$product, $area] = $this->subjects($request);
        $data = $request->validated();
        $user = $request->user();

        $created = $this->type() === StockRequestType::Input
            ? $this->service->submitInput($product, $area, (int) $data['quantity'], $data['reason'], $user, $request->file('attachment'))
            : $this->service->submitEdit($product, $area, (int) $data['quantity'], $data['reason'], $user, $request->file('attachment'));

        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()
            ->route($this->routeName().'.show', $created)
            ->with('success', "Pengajuan {$this->lowerLabel()} {$product->name} di {$area->name} terkirim. Menunggu persetujuan Master.");
    }

    public function show(StockRequest $stockRequest): View
    {
        $this->ensureType($stockRequest);
        $stockRequest->loadMissing(['product', 'area:id,name', 'submitter:id,name,username', 'decider:id,name', 'movement']);

        return view('logistik.stock-requests.show', [
            ...$this->viewMeta(),
            'stockRequest' => $stockRequest,
            'currentStock' => StockRequestService::currentStock($stockRequest->product_id, $stockRequest->area_id),
            'canManage' => $this->canManage($stockRequest),
        ]);
    }

    public function edit(Request $request, StockRequest $stockRequest): View|RedirectResponse
    {
        $this->ensureType($stockRequest);
        if (! $this->canManage($stockRequest)) {
            return $this->notManageable($stockRequest);
        }

        return $this->form($stockRequest, 'edit');
    }

    public function update(StockRequestFormRequest $request, StockRequest $stockRequest): RedirectResponse
    {
        $this->ensureType($stockRequest);
        if (! $this->canManage($stockRequest)) {
            return $this->notManageable($stockRequest);
        }
        [$product, $area] = $this->subjects($request);
        $data = $request->validated();

        $this->service->revise(
            $stockRequest, $product, $area, (int) $data['quantity'], $data['reason'], $request->user(),
            $request->file('attachment'), $request->boolean('remove_attachment'),
        );

        return redirect()
            ->route($this->routeName().'.show', $stockRequest)
            ->with('success', 'Pengajuan diperbarui. Tetap menunggu persetujuan Master.');
    }

    public function destroy(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        $this->ensureType($stockRequest);

        try {
            $this->service->cancel($stockRequest, $request->user());
        } catch (ValidationException $e) {
            return redirect()->route($this->routeName().'.show', $stockRequest)->with('error', collect($e->errors())->flatten()->first());
        }

        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()->route($this->routeName().'.index')->with('success', 'Pengajuan dibatalkan.');
    }

    // ------------------------------------------------------------------

    private function form(StockRequest $stockRequest, string $mode, ?StockRequest $from = null): View
    {
        $products = Product::query()->approved()->active()
            ->with('stocks:id,product_id,area_id,quantity')
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit', 'unit_content', 'min_stock']);

        return view('logistik.stock-requests.form', [
            ...$this->viewMeta(),
            'stockRequest' => $stockRequest,
            'mode' => $mode,
            'from' => $from,
            'products' => $products,
            'areas' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            // { "productId:areaId": stok } untuk menampilkan stok saat ini di form.
            'stockMap' => $products->flatMap(fn (Product $p) => $p->stocks->mapWithKeys(
                fn ($s) => ["{$p->id}:{$s->area_id}" => (int) $s->quantity],
            ))->all(),
        ]);
    }

    /** @return array{0: Product, 1: Area} */
    private function subjects(StockRequestFormRequest $request): array
    {
        return [
            Product::findOrFail($request->integer('product_id')),
            Area::findOrFail($request->integer('area_id')),
        ];
    }

    private function canManage(StockRequest $stockRequest): bool
    {
        /** @var User $user */
        $user = request()->user();

        return $stockRequest->isPending() && (int) $stockRequest->submitted_by === (int) $user->id;
    }

    private function notManageable(StockRequest $stockRequest): RedirectResponse
    {
        return redirect()
            ->route($this->routeName().'.show', $stockRequest)
            ->with('error', 'Hanya pengajuan milik Anda yang masih menunggu yang bisa diubah.');
    }

    /** Pengajuan jenis lain (mis. edit dibuka lewat URL input) -> 404. */
    private function ensureType(StockRequest $stockRequest): void
    {
        abort_unless($stockRequest->type === $this->type(), 404);
    }

    private function lowerLabel(): string
    {
        return mb_strtolower($this->type()->label());
    }

    /** @return array{type: StockRequestType, route: string, isInput: bool} */
    private function viewMeta(): array
    {
        return [
            'type' => $this->type(),
            'route' => $this->routeName(),
            'isInput' => $this->type() === StockRequestType::Input,
        ];
    }
}
