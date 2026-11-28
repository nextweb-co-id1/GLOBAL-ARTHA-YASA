<?php

namespace App\Http\Controllers\Sales;

use App\Enums\OutletOrderStatus;
use App\Enums\OutletType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\OutletRequest;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use App\Models\Visit;
use App\Services\ApprovalInboxService;
use App\Services\OutletChangeRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Outlet (Sales): daftar outlet di area kerja hari ini, daftarkan outlet baru (prospek NOO,
 * langsung aktif, status Belum order), detail, dan ajukan perubahan data (approval Master).
 *
 * Akses detail: outlet di area kerja hari ini, atau outlet yang pernah ditugaskan / dikunjungi
 * user ini. Lainnya -> 404.
 */
class OutletController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $area = $user->currentArea();
        $get = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        $filters = [
            'q' => mb_substr($get('q'), 0, 100),
            'status' => in_array($get('status'), OutletOrderStatus::values(), true) ? $get('status') : '',
        ];

        $base = fn () => Outlet::query()->active()
            ->when($area, fn (Builder $q) => $q->inArea($area->id), fn (Builder $q) => $q->whereRaw('1 = 0'));

        $outlets = $base()
            ->search($filters['q'])
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('order_status', $filters['status']))
            ->select('outlets.*')
            ->selectRaw("EXISTS (SELECT 1 FROM outlet_change_requests ocr WHERE ocr.outlet_id = outlets.id AND ocr.status = 'pending') AS has_pending_change")
            ->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        $counts = $base()->toBase()->selectRaw('order_status, COUNT(*) AS total')->groupBy('order_status')->pluck('total', 'order_status');

        return view('sales.outlets.index', [
            'outlets' => $outlets,
            'filters' => $filters,
            'areaName' => $area?->name,
            'statuses' => collect(OutletOrderStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
            'stats' => [
                'total' => (int) $counts->sum(),
                'belum' => (int) ($counts[OutletOrderStatus::BelumOrder->value] ?? 0),
                'noo' => (int) ($counts[OutletOrderStatus::Noo->value] ?? 0),
                'roo' => (int) ($counts[OutletOrderStatus::Roo->value] ?? 0),
            ],
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $area = $request->user()->currentArea();
        if (! $area) {
            return redirect()->route('sales.outlets.index')->with('error', 'Anda belum punya area kerja. Hubungi ASM.');
        }

        return view('sales.outlets.form', [
            'outlet' => new Outlet(['type' => OutletType::Toko->value]),
            'mode' => 'create',
            'areaName' => $area->name,
            'types' => OutletType::options(),
        ]);
    }

    public function store(OutletRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $area = $user->currentArea();
        if (! $area) {
            return redirect()->route('sales.outlets.index')->with('error', 'Anda belum punya area kerja. Hubungi ASM.');
        }

        $data = collect($request->validated())->except('photo')->all();
        $path = $request->file('photo')?->store(Outlet::PHOTO_DIR, 'public');

        try {
            $outlet = DB::transaction(fn () => Outlet::create($data + [
                'area_id' => $area->id,
                'order_status' => OutletOrderStatus::BelumOrder,
                'is_active' => true,
                'photo_path' => $path,
                'created_by' => $user->id,
                'location_updated_by' => $user->id,
                'location_updated_at' => now(),
            ]));
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        return redirect()->route('sales.outlets.show', $outlet)
            ->with('success', "Outlet {$outlet->name} ({$outlet->code}) terdaftar. Catat order pertamanya agar menjadi NOO.");
    }

    public function show(Request $request, Outlet $outlet): View
    {
        $this->ensureAccessible($request->user(), $outlet);
        $outlet->loadMissing(['area:id,name', 'creator:id,name']);

        return view('sales.outlets.show', [
            'outlet' => $outlet,
            'visits' => Visit::query()->where('outlet_id', $outlet->id)->where('user_id', $request->user()->id)
                ->latest('check_in_at')->limit(10)->get(),
            'changeRequests' => OutletChangeRequest::query()->where('outlet_id', $outlet->id)
                ->with(['submitter:id,name', 'decider:id,name'])->latest()->limit(5)->get(),
            'hasPendingChange' => OutletChangeRequest::query()->pending()->where('outlet_id', $outlet->id)->exists(),
            'inArea' => (int) $outlet->area_id === (int) $request->user()->currentArea()?->id,
        ]);
    }

    public function editChangeRequest(Request $request, Outlet $outlet): View|RedirectResponse
    {
        $this->ensureAccessible($request->user(), $outlet);
        if (OutletChangeRequest::query()->pending()->where('outlet_id', $outlet->id)->exists()) {
            return redirect()->route('sales.outlets.show', $outlet)->with('error', 'Masih ada pengajuan perubahan untuk outlet ini yang menunggu approval.');
        }

        return view('sales.outlets.form', [
            'outlet' => $outlet->loadMissing('area:id,name'),
            'mode' => 'change',
            'areaName' => $outlet->area?->name,
            'types' => OutletType::options(),
        ]);
    }

    public function storeChangeRequest(OutletRequest $request, Outlet $outlet, OutletChangeRequestService $service): RedirectResponse
    {
        $this->ensureAccessible($request->user(), $outlet);
        $data = $request->validated();

        $service->submit($outlet, collect($data)->only(OutletChangeRequestService::allowedFields())->all(), $data['reason'], $request->user());
        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()->route('sales.outlets.show', $outlet)
            ->with('success', 'Pengajuan perubahan data terkirim. Data outlet berubah setelah disetujui Master.');
    }

    private function ensureAccessible(User $user, Outlet $outlet): void
    {
        $ok = (int) $outlet->area_id === (int) $user->currentArea()?->id
            || DailyTask::query()->forSales($user->id)->where('outlet_id', $outlet->id)->exists()
            || Visit::query()->where('user_id', $user->id)->where('outlet_id', $outlet->id)->exists();

        abort_unless($ok, 404);
    }
}
