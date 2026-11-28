<?php

namespace App\Http\Controllers\Logistik;

use App\Enums\ProductApprovalStatus;
use App\Enums\ProductUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Logistik\ProductFormRequest;
use App\Models\Area;
use App\Models\Product;
use App\Models\ProductChangeRequest;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\ProductChangeRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Input SKU (Logistik): ajukan produk baru (approval Master) dan pantau semua SKU.
 *
 * - SKU baru: approval_status pending, created_by = Logistik yang login.
 * - Ubah: hanya SKU milik sendiri yang Menunggu atau Ditolak. Revisi SKU ditolak = diajukan
 *   ulang (kembali Menunggu, catatan penolakan dikosongkan, muncul lagi di Approval master).
 * - Hapus: hanya SKU milik sendiri yang belum pernah disetujui (soft delete).
 * - SKU yang sudah disetujui read-only di sini (perubahan data produk aktif belum tersedia).
 */
class ProductController extends Controller
{
    public const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $get = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        $approval = $get('approval');
        $filters = [
            'q' => mb_substr($get('q'), 0, 100),
            'category' => mb_substr($get('category'), 0, 50),
            'approval' => in_array($approval, ProductApprovalStatus::values(), true) ? $approval : '',
            'mine' => $get('mine') === '1' ? '1' : '',
        ];

        $products = Product::query()
            ->withStockQuantity()
            ->search($filters['q'])
            ->when($filters['category'] !== '', fn (Builder $q) => $q->category($filters['category']))
            ->when($filters['approval'] !== '', fn (Builder $q) => $q->where('products.approval_status', $filters['approval']))
            ->when($filters['mine'] === '1', fn (Builder $q) => $q->where('products.created_by', $request->user()->id))
            ->with('creator:id,name')
            // Menunggu & ditolak di atas supaya mudah ditindaklanjuti.
            ->orderByRaw("CASE products.approval_status WHEN 'pending' THEN 0 WHEN 'rejected' THEN 1 ELSE 2 END")
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $counts = Product::query()->toBase()
            ->selectRaw('approval_status, COUNT(*) AS total')->whereNull('deleted_at')
            ->groupBy('approval_status')->pluck('total', 'approval_status');

        return view('logistik.products.index', [
            'products' => $products,
            'filters' => $filters,
            'categories' => $this->categories(),
            'statuses' => collect(ProductApprovalStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
            'stats' => [
                'total' => (int) $counts->sum(),
                'approved' => (int) ($counts[ProductApprovalStatus::Approved->value] ?? 0),
                'pending' => (int) ($counts[ProductApprovalStatus::Pending->value] ?? 0),
                'rejected' => (int) ($counts[ProductApprovalStatus::Rejected->value] ?? 0),
            ],
        ]);
    }

    public function create(): View
    {
        return $this->form(new Product(['unit' => ProductUnit::Pcs->value, 'min_stock' => 0]), 'create');
    }

    public function store(ProductFormRequest $request): RedirectResponse
    {
        $data = $this->payload($request);
        $path = $request->file('photo')?->store(Product::PHOTO_DIR, 'public');

        try {
            // Satu transaksi: kunci SKU otomatis (Product::nextSku) bertahan sampai insert selesai,
            // jadi dua pengajuan bersamaan tidak mendapat SKU yang sama.
            $product = DB::transaction(fn () => Product::create($data + [
                'photo_path' => $path,
                'is_active' => true,
                'approval_status' => ProductApprovalStatus::Pending,
                'created_by' => $request->user()->id,
            ]));
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()
            ->route('logistik.products.show', $product)
            ->with('success', "SKU {$product->sku} diajukan. Menunggu persetujuan Master.");
    }

    public function show(Product $product): View
    {
        $product->loadMissing(['creator:id,name,username', 'approver:id,name', 'stocks:id,product_id,area_id,quantity,updated_at']);
        $stockByArea = $product->stocks->keyBy('area_id');

        $changeRequests = ProductChangeRequest::query()->where('product_id', $product->id)
            ->with(['submitter:id,name', 'decider:id,name'])->latest()->orderByDesc('id')->limit(5)->get();

        return view('logistik.products.show', [
            'product' => $product,
            'canEdit' => $this->canEdit($product),
            'changeRequests' => $changeRequests,
            'pendingChange' => $changeRequests->first(fn (ProductChangeRequest $r) => $r->isPending()),
            'stockRows' => Area::query()->where('is_active', true)->orWhereIn('id', $stockByArea->keys())
                ->orderBy('name')->get(['id', 'name', 'is_active'])
                ->map(fn (Area $area) => [
                    'area' => $area,
                    'quantity' => (int) ($stockByArea->get($area->id)?->quantity ?? 0),
                    'updated_at' => $stockByArea->get($area->id)?->updated_at,
                ]),
        ]);
    }

    public function edit(Product $product): View|RedirectResponse
    {
        if (! $this->canEdit($product)) {
            return $this->notEditable($product);
        }

        return $this->form($product, 'edit');
    }

    public function update(ProductFormRequest $request, Product $product): RedirectResponse
    {
        $data = $this->payload($request);
        $newPath = $request->file('photo')?->store(Product::PHOTO_DIR, 'public');
        $removePhoto = $request->boolean('remove_photo');

        try {
            $result = DB::transaction(function () use ($product, $data, $newPath, $removePhoto) {
                /** @var Product $locked */
                $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
                if (! $this->canEdit($locked)) {
                    return null;
                }

                $oldPath = $locked->photo_path;
                $replace = $newPath !== null || $removePhoto;
                $wasRejected = $locked->approval_status === ProductApprovalStatus::Rejected;

                // Revisi = diajukan ulang: kembali menunggu approval Master.
                $locked->fill($data + ['photo_path' => $replace ? $newPath : $oldPath])->forceFill([
                    'approval_status' => ProductApprovalStatus::Pending,
                    'approved_by' => null,
                    'approved_at' => null,
                    'rejection_note' => null,
                ])->save();

                return ['old' => $replace ? $oldPath : null, 'resubmitted' => $wasRejected];
            });
        } catch (\Throwable $e) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            throw $e;
        }

        if ($result === null) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }

            return $this->notEditable($product->refresh());
        }
        if ($result['old']) {
            Storage::disk('public')->delete($result['old']);
        }

        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()
            ->route('logistik.products.show', $product)
            ->with('success', $result['resubmitted']
                ? 'SKU diajukan ulang. Menunggu persetujuan Master.'
                : 'Pengajuan SKU diperbarui. Tetap menunggu persetujuan Master.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($product) {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->first();
            if (! $locked || ! $this->canEdit($locked)) {
                return false;
            }
            $locked->delete();

            return true;
        });

        if (! $deleted) {
            return redirect()->route('logistik.products.show', $product)
                ->with('error', 'Hanya SKU milik Anda yang belum disetujui yang bisa dihapus.');
        }

        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()->route('logistik.products.index')->with('success', "Pengajuan SKU {$product->sku} dihapus.");
    }

    /** Form pengajuan perubahan data SKU yang sudah disetujui. */
    public function editChangeRequest(Product $product): View|RedirectResponse
    {
        if ($product->approval_status !== ProductApprovalStatus::Approved) {
            return redirect()->route('logistik.products.show', $product)->with('error', 'SKU yang belum disetujui diubah lewat tombol Ubah / Revisi.');
        }
        if (ProductChangeRequest::query()->pending()->where('product_id', $product->id)->exists()) {
            return redirect()->route('logistik.products.show', $product)->with('error', 'Masih ada pengajuan perubahan SKU ini yang menunggu approval.');
        }

        return $this->form($product, 'change');
    }

    public function storeChangeRequest(ProductFormRequest $request, Product $product, ProductChangeRequestService $service): RedirectResponse
    {
        $data = $request->validated();
        $service->submit($product, collect($data)->only(ProductChangeRequestService::FIELDS)->all(), $data['reason'], $request->user());
        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()->route('logistik.products.show', $product)
            ->with('success', 'Pengajuan perubahan SKU terkirim. Data berubah setelah disetujui Master.');
    }

    public function destroyChangeRequest(Request $request, ProductChangeRequest $changeRequest, ProductChangeRequestService $service): RedirectResponse
    {
        try {
            $service->cancel($changeRequest, $request->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('logistik.products.show', $changeRequest->product_id)->with('error', collect($e->errors())->flatten()->first());
        }
        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()->route('logistik.products.show', $changeRequest->product_id)->with('success', 'Pengajuan perubahan dibatalkan.');
    }

    // ------------------------------------------------------------------

    private function form(Product $product, string $mode): View
    {
        return view('logistik.products.form', [
            'product' => $product,
            'mode' => $mode,
            'units' => collect(ProductUnit::cases())->mapWithKeys(fn (ProductUnit $u) => [$u->value => $u->label()])->all(),
            'categories' => $this->categories(),
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(ProductFormRequest $request): array
    {
        $data = collect($request->validated())->except(['photo', 'remove_photo'])->all();
        // SKU kosong saat revisi = tetap SKU lama (kosong saat mengajukan = otomatis).
        if (blank($data['sku'] ?? null)) {
            unset($data['sku']);
        }
        if (($data['unit'] ?? null) === ProductUnit::Pcs->value) {
            $data['unit_content'] = null;
        }

        return $data;
    }

    /** Milik sendiri & belum disetujui (menunggu / ditolak). */
    private function canEdit(Product $product): bool
    {
        /** @var User $user */
        $user = request()->user();

        return (int) $product->created_by === (int) $user->id
            && in_array($product->approval_status, [ProductApprovalStatus::Pending, ProductApprovalStatus::Rejected], true);
    }

    private function notEditable(Product $product): RedirectResponse
    {
        return redirect()
            ->route('logistik.products.show', $product)
            ->with('error', 'Hanya SKU milik Anda yang menunggu atau ditolak yang bisa diubah.');
    }

    private function categories()
    {
        return Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
    }
}
