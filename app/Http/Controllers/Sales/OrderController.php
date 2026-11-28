<?php

namespace App\Http\Controllers\Sales;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\OutletOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\StoreOrderRequest;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use App\Services\OrderService;
use App\Services\VisitService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Order (role Sales): Riwayat Order, Order manual (pilih outlet), Take Order (dari kunjungan
 * berjalan), detail & batal. Cermin Asm\OrderController; logika inti di OrderService.
 *
 * - Order Sales selalu "menunggu_verifikasi" (diverifikasi ASM di Rekap Order); stok baru
 *   dipotong saat verifikasi. Sales hanya bisa membatalkan order sendiri yang masih menunggu.
 * - Outlet di luar area kerja hari ini (User::currentArea()) / nonaktif -> 404 (VisitService::canVisit).
 * - Order milik user lain -> 404. Kunjungan milik orang lain -> 404.
 */
class OrderController extends Controller
{
    public const PERIODS = [
        'hari_ini' => 'Hari ini',
        '7_hari' => '7 hari terakhir',
        'bulan_ini' => 'Bulan ini',
        'bulan_lalu' => 'Bulan lalu',
    ];

    public const DEFAULT_PERIOD = 'bulan_ini';

    public const NO_AREA_MESSAGE = 'Anda belum memiliki area kerja hari ini. Hubungi ASM atau admin.';

    public function __construct(
        private readonly OrderService $service,
        private readonly VisitService $visits,
    ) {}

    /** Riwayat Order: order yang dibuat Sales ini. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $this->filters($request);
        [$from, $to] = $this->periodRange($filters['periode']);

        $base = Order::query()->createdBy($user->id)->inPeriod($from, $to);

        $stats = (clone $base)
            ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(CASE WHEN status != ? THEN total ELSE 0 END), 0) as total_value', [OrderStatus::Dibatalkan->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as verified_count', [OrderStatus::Terverifikasi->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as pending_count', [OrderStatus::MenungguVerifikasi->value])
            ->toBase()
            ->first();

        $orders = $base
            ->search($filters['q'])
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['sumber'] !== '', fn ($q) => $q->where('source', $filters['sumber']))
            ->with('outlet:id,code,name,deleted_at')
            ->withCount('items')
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('sales.orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'periodLabel' => self::PERIODS[$filters['periode']],
            'stats' => [
                'count' => (int) $stats->total_count,
                'value' => (int) $stats->total_value,
                'verified' => (int) $stats->verified_count,
                'pending' => (int) $stats->pending_count,
            ],
        ]);
    }

    /** Order manual: pilih outlet area kerja hari ini (urut terdekat bila lokasi diizinkan). */
    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->currentArea() === null) {
            return redirect()->route('sales.orders.index')->with('error', self::NO_AREA_MESSAGE);
        }

        $outlets = $this->visits->visitableOutlets($user)
            ->with('area:id,name')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'address', 'latitude', 'longitude', 'order_status', 'area_id'])
            ->map(fn (Outlet $o) => [
                'id' => $o->id,
                'code' => $o->code,
                'name' => $o->name,
                'address' => Str::limit((string) $o->address, 70),
                'area' => $o->area?->name,
                'lat' => $o->latitude !== null ? (float) $o->latitude : null,
                'lng' => $o->longitude !== null ? (float) $o->longitude : null,
                'statusLabel' => $o->order_status_label,
                'statusClass' => $o->order_status?->textClass() ?? OutletOrderStatus::BelumOrder->textClass(),
                'planned' => false,
                'url' => route('sales.orders.create.form', $o),
            ])->values();

        return view('sales.orders.create', ['outlets' => $outlets]);
    }

    /** Form order satu outlet. ?visit={id} = Take Order dari kunjungan berjalan. */
    public function createForm(Request $request, Outlet $outlet): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->visits->canVisit($user, $outlet), 404);

        $visit = null;
        if ($request->filled('visit')) {
            $visit = $this->ownVisit($user, $request->query('visit'));
            abort_unless($visit->outlet_id === $outlet->id, 404);
            if (! $visit->isRunning()) {
                return $this->visitNotRunning($visit);
            }
        }

        $outlet->loadMissing('area:id,name');
        $available = $this->service->availableStock($outlet->area_id);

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
            ])->values();

        return view('sales.orders.form', [
            'outlet' => $outlet,
            'visit' => $visit,
            'products' => $products,
            'categories' => $products->pluck('category')->filter()->unique()->sort()->values(),
        ]);
    }

    public function store(StoreOrderRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->visits->canVisit($user, $outlet), 404);

        $visit = null;
        if ($request->filled('visit_id')) {
            $visit = $this->ownVisit($user, $request->validated('visit_id'));
            abort_unless($visit->outlet_id === $outlet->id, 404);
        }

        $order = $this->service->create($user, $outlet, $request->validated('items'), $visit, $request->validated('notes'));

        $message = "Order {$order->number} berhasil dibuat";
        $message .= $order->status === OrderStatus::Terverifikasi ? ' dan langsung terverifikasi.' : ' dan menunggu verifikasi ASM.';

        return redirect()->route('sales.orders.show', $order)->with('success', $message);
    }

    public function show(Request $request, Order $order): View
    {
        $this->ensureOwner($request->user(), $order);

        $order->load(Order::DETAIL_RELATIONS);

        return view('sales.orders.show', ['order' => $order]);
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwner($user, $order);

        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            ['reason.required' => 'Alasan pembatalan wajib diisi.', 'reason.max' => 'Alasan maksimal 255 karakter.'],
        );

        $this->service->cancel($order, $user, $data['reason']);

        return redirect()->route('sales.orders.show', $order)->with('success', "Order {$order->number} dibatalkan.");
    }

    /** Take Order: ke form order outlet kunjungan berjalan milik Sales. */
    public function takeOrder(Request $request, Visit $visit): RedirectResponse
    {
        abort_unless(Gate::forUser($request->user())->allows('update', $visit), 404);

        if (! $visit->isRunning()) {
            return $this->visitNotRunning($visit);
        }

        return redirect()->route('sales.orders.create.form', ['outlet' => $visit->outlet_id, 'visit' => $visit->id]);
    }

    // ------------------------------------------------------------------

    /** Kunjungan sudah selesai/batal: ke detail kunjungan (bila halaman Sales sudah ada), selain itu ke Riwayat Order. */
    private function visitNotRunning(Visit $visit): RedirectResponse
    {
        $target = Route::has('sales.visits.show')
            ? redirect()->route('sales.visits.show', $visit)
            : redirect()->route('sales.orders.index');

        return $target->with('error', 'Kunjungan ini sudah tidak berjalan.');
    }

    private function ensureOwner(User $user, Order $order): void
    {
        abort_unless($order->created_by === $user->id, 404);
    }

    private function ownVisit(User $user, mixed $id): Visit
    {
        abort_unless(ctype_digit((string) $id), 404);

        return Visit::query()->where('user_id', $user->id)->findOrFail((int) $id);
    }

    /** @return array{periode: string, q: string, status: string, sumber: string} */
    private function filters(Request $request): array
    {
        $get = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';

        return [
            'periode' => array_key_exists($get('periode'), self::PERIODS) ? $get('periode') : self::DEFAULT_PERIOD,
            'q' => Str::limit($get('q'), 100, ''),
            'status' => in_array($get('status'), OrderStatus::values(), true) ? $get('status') : '',
            'sumber' => in_array($get('sumber'), OrderSource::values(), true) ? $get('sumber') : '',
        ];
    }

    /** @return array{0: string, 1: string} */
    private function periodRange(string $period): array
    {
        $today = CarbonImmutable::now(Order::TIMEZONE)->startOfDay();

        [$from, $to] = match ($period) {
            'hari_ini' => [$today, $today],
            '7_hari' => [$today->subDays(6), $today],
            'bulan_lalu' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            default => [$today->startOfMonth(), $today->endOfMonth()],
        };

        return [$from->toDateString(), $to->toDateString()];
    }
}
