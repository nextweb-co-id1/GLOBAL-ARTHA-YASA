<?php

namespace App\Http\Controllers\Sales;

use App\Enums\ConsignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ConsignmentContext;
use App\Http\Requests\Asm\StoreConsignmentPaymentRequest;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\Outlet;
use App\Models\User;
use App\Services\ConsignmentService;
use App\Services\VisitService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pembayaran tagihan konsinyasi (Sales): riwayat milik sendiri, pilih outlet (hanya yang punya
 * sisa tagihan di area kerja), form bayar (boleh cicil, bukti wajib), detail & pembatalan
 * (hanya menunggu validasi). Buatan Sales MENUNGGU validasi ASM. Milik user lain -> 404.
 */
class ConsignmentPaymentController extends Controller
{
    use ConsignmentContext;

    public function __construct(
        private readonly ConsignmentService $service,
        private readonly VisitService $visits,
    ) {}

    /** Riwayat pembayaran yang dicatat Sales ini. Filter: periode (tanggal bayar), cari, status, outlet. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $this->filters($request);
        [$from, $to] = $this->periodRange($filters['periode']);

        $payments = ConsignmentPayment::query()->createdBy($user->id)->inPeriod($from, $to)
            ->search($filters['q'])
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['outlet'] !== '', fn ($q) => $q->where('outlet_id', (int) $filters['outlet']))
            ->with('outlet:id,code,name,deleted_at', 'creator:id,name,deleted_at')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('sales.consignments.payments.index', [
            'payments' => $payments,
            'filters' => $filters,
            'periodLabel' => ConsignmentController::PERIODS[$filters['periode']],
            'outlets' => $this->visits->visitableOutlets($user)->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /** Pilih outlet (hanya outlet dengan sisa tagihan > 0). */
    public function create(Request $request): View|RedirectResponse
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
        $balances = $outlets->isEmpty() ? collect() : $this->service->balances($outlets->pluck('id')->all());
        $outlets = $outlets->filter(fn (Outlet $o) => ($balances[$o->id]['outstanding'] ?? 0) > 0);

        return view('sales.consignments.create', [
            'title' => 'Pembayaran',
            'subtitle' => 'Pilih outlet yang membayar tagihan konsinyasi.',
            'empty' => 'Tidak ada outlet dengan sisa tagihan di area kerja Anda.',
            'outlets' => $this->pickerRows(
                $outlets,
                fn (Outlet $o) => route('sales.consignments.payments.create.form', ['outlet' => $o->id, 'visit' => $visit]),
                fn (Outlet $o) => 'Sisa tagihan '.ConsignmentDocument::rupiah($balances[$o->id]['outstanding']),
            ),
        ]);
    }

    /** Form pembayaran satu outlet. ?visit={id} = dari kunjungan berjalan. */
    public function form(Request $request, Outlet $outlet): View|RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $visit = $this->formVisit($request, $user, $outlet);
        if ($visit instanceof RedirectResponse) {
            return $visit;
        }

        $outlet->loadMissing('area:id,name');

        return view('sales.consignments.payments.form', [
            'outlet' => $outlet,
            'visit' => $visit,
            'summary' => $this->service->outletSummary($outlet),
            'today' => CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->toDateString(),
            'config' => [
                'photoMaxWidth' => (int) config('visits.photo_max_width', 1280),
                'photoQuality' => (float) config('visits.photo_quality', 0.8),
            ],
        ]);
    }

    public function store(StoreConsignmentPaymentRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOutlet($user, $outlet);

        $payment = $this->service->createPayment(
            $user,
            $outlet,
            (int) $request->validated('amount'),
            $request->validated('paid_at'),
            $request->validated('method'),
            $request->file('proof'),
            $request->validated('notes'),
            $this->storeVisit($request, $user, $outlet),
        );

        $message = "Pembayaran {$payment->number} ".ConsignmentDocument::rupiah($payment->amount).' tercatat';
        $message .= $payment->status === ConsignmentStatus::MenungguValidasi
            ? ' dan menunggu validasi ASM. Tagihan outlet berkurang setelah divalidasi.'
            : '.';

        return redirect()->route('sales.consignments.payments.show', $payment)->with('success', $message);
    }

    public function show(Request $request, ConsignmentPayment $payment): View
    {
        $this->ensureOwn($request->user(), $payment);
        $payment->load(ConsignmentPayment::DETAIL_RELATIONS);

        return view('sales.consignments.payments.show', [
            'payment' => $payment,
            'summary' => $payment->outlet ? $this->service->outletSummary($payment->outlet) : null,
            'cancelUrl' => $payment->status === ConsignmentStatus::MenungguValidasi
                ? route('sales.consignments.payments.cancel', $payment)
                : null,
        ]);
    }

    public function cancel(Request $request, ConsignmentPayment $payment): RedirectResponse
    {
        $user = $request->user();
        $this->ensureOwn($user, $payment);

        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            ['reason.required' => 'Alasan pembatalan wajib diisi.', 'reason.max' => 'Alasan maksimal 255 karakter.'],
        );

        $this->service->cancelPayment($payment, $user, $data['reason']);

        return redirect()->route('sales.consignments.payments.show', $payment)
            ->with('success', "Pembayaran {$payment->number} dibatalkan.");
    }

    /** Dicatat Sales ini, selain itu 404. */
    private function ensureOwn(User $user, ConsignmentPayment $payment): void
    {
        abort_unless($payment->created_by === $user->id, 404);
    }
}
