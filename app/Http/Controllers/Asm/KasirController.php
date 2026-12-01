<?php

namespace App\Http\Controllers\Asm;

use App\Enums\ConsignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\PaymentService;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Kasir (role ASM): mencatat pembayaran dari outlet atas order dan konsinyasi.
 * Hanya tagihan di area ASM yang bisa diakses.
 */
class KasirController extends Controller
{
    public function __construct(
        private readonly PaymentService $service
    ) {}

    /**
     * Daftar tagihan (order & konsinyasi) di area ASM.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $scope = AsmScope::for($user);
        $areaIds = $scope->areaIds();

        if ($areaIds === []) {
            return view('asm.kasir.index', [
                'bills' => collect(),
                'stats' => ['total' => 0, 'received_today' => 0, 'remaining' => 0, 'unpaid_count' => 0],
                'filters' => $this->filters($request),
                'hasAreas' => false,
            ]);
        }

        $filters = $this->filters($request);
        [$from, $to] = $this->dateRange($filters['dari'], $filters['sampai']);

        // Query order terverifikasi
        $orders = Order::query()
            ->select([
                'id',
                'number as doc_number',
                'order_date as doc_date',
                DB::raw("'order' as type"),
                'outlet_id',
                'created_by as sales_id',
                'total',
                'paid_amount',
                DB::raw('(total - paid_amount) as remaining'),
                'payment_status',
            ])
            ->where('status', OrderStatus::Terverifikasi->value)
            ->whereIn('area_id', $areaIds)
            ->whereBetween('order_date', [$from, $to]);

        // Query konsinyasi lapor tervalidasi
        $consignments = ConsignmentDocument::query()
            ->select([
                'id',
                'number as doc_number',
                DB::raw('DATE(created_at) as doc_date'),
                DB::raw("'konsinyasi' as type"),
                'outlet_id',
                'created_by as sales_id',
                'total',
                DB::raw('0 as paid_amount'), // akan dihitung di subquery
                DB::raw('0 as remaining'),
                DB::raw("'belum_bayar' as payment_status"),
            ])
            ->where('type', 'lapor')
            ->where('status', ConsignmentStatus::Tervalidasi->value)
            ->whereIn('area_id', $areaIds)
            ->whereBetween(DB::raw('DATE(created_at)'), [$from, $to]);

        // Union query
        $union = $orders->union($consignments);

        // Hitung paid amount untuk konsinyasi
        $billsQuery = DB::query()
            ->fromSub($union, 'bills')
            ->leftJoin('outlets', 'outlets.id', '=', 'bills.outlet_id')
            ->leftJoin('users as sales', 'sales.id', '=', 'bills.sales_id')
            ->select([
                'bills.*',
                'outlets.code as outlet_code',
                'outlets.name as outlet_name',
                'sales.name as sales_name',
            ]);

        // Filter
        if ($filters['jenis'] !== '') {
            $billsQuery->where('bills.type', $filters['jenis']);
        }

        if ($filters['status'] !== '') {
            $billsQuery->where('bills.payment_status', $filters['status']);
        }

        if ($filters['sales']) {
            $billsQuery->where('bills.sales_id', $filters['sales']);
        }

        if ($filters['q'] !== '') {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $billsQuery->where(function ($q) use ($like) {
                $q->where('bills.doc_number', 'like', $like)
                    ->orWhere('outlets.name', 'like', $like)
                    ->orWhere('outlets.code', 'like', $like);
            });
        }

        $bills = $billsQuery
            ->orderBy('bills.doc_date', 'desc')
            ->orderBy('bills.doc_number', 'desc')
            ->paginate(20)
            ->withQueryString();

        // Hitung paid amount konsinyasi untuk setiap bill
        $bills->getCollection()->transform(function ($bill) {
            if ($bill->type === 'konsinyasi') {
                $paid = ConsignmentPayment::query()
                    ->where('outlet_id', $bill->outlet_id)
                    ->where('status', ConsignmentStatus::Tervalidasi->value)
                    ->sum('amount');

                $billed = ConsignmentDocument::query()
                    ->where('outlet_id', $bill->outlet_id)
                    ->where('type', 'lapor')
                    ->where('status', ConsignmentStatus::Tervalidasi->value)
                    ->sum('total');

                $bill->paid_amount = $paid;
                $bill->remaining = max(0, $billed - $paid);

                // Update status
                if ($bill->remaining <= 0) {
                    $bill->payment_status = 'lunas';
                } elseif ($paid > 0) {
                    $bill->payment_status = 'sebagian';
                } else {
                    $bill->payment_status = 'belum_bayar';
                }
            }

            return $bill;
        });

        // Statistik
        $today = CarbonImmutable::now(PaymentService::TIMEZONE)->toDateString();

        $orderStats = Order::query()
            ->whereIn('area_id', $areaIds)
            ->where('status', OrderStatus::Terverifikasi->value)
            ->selectRaw('SUM(total) as total')
            ->selectRaw('SUM(paid_amount) as paid')
            ->selectRaw('SUM(total - paid_amount) as remaining')
            ->selectRaw('COUNT(CASE WHEN payment_status = ? THEN 1 END) as unpaid', [PaymentStatus::BelumBayar->value])
            ->first();

        $orderPaymentsToday = OrderPayment::query()
            ->whereIn('area_id', $areaIds)
            ->where('paid_at', $today)
            ->sum('amount');

        $consignmentStats = DB::table('consignment_documents as cd')
            ->whereIn('cd.area_id', $areaIds)
            ->where('cd.type', 'lapor')
            ->where('cd.status', ConsignmentStatus::Tervalidasi->value)
            ->selectRaw('SUM(cd.total) as total')
            ->selectRaw('(SELECT COALESCE(SUM(amount), 0) FROM consignment_payments WHERE outlet_id IN (SELECT id FROM outlets WHERE area_id IN ('.implode(',', $areaIds).')) AND status = ?) as paid', [ConsignmentStatus::Tervalidasi->value])
            ->first();

        $consignmentPaymentsToday = ConsignmentPayment::query()
            ->whereIn('area_id', $areaIds)
            ->where('paid_at', $today)
            ->where('status', ConsignmentStatus::Tervalidasi->value)
            ->sum('amount');

        $stats = [
            'total' => ((int) $orderStats->total) + ((int) $consignmentStats->total),
            'received_today' => ((int) $orderPaymentsToday) + ((int) $consignmentPaymentsToday),
            'remaining' => ((int) $orderStats->remaining) + (((int) $consignmentStats->total) - ((int) $consignmentStats->paid)),
            'unpaid_count' => (int) $orderStats->unpaid,
        ];

        // Sales options
        $salesOptions = User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $user->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('asm.kasir.index', [
            'bills' => $bills,
            'stats' => $stats,
            'filters' => $filters,
            'salesOptions' => $salesOptions,
            'hasAreas' => true,
        ]);
    }

    /**
     * Detail tagihan + riwayat pembayaran.
     */
    public function show(Request $request, string $type, int $id): View
    {
        $user = $request->user();
        $scope = AsmScope::for($user);

        if ($type === 'order') {
            $bill = Order::query()
                ->with([
                    'outlet:id,code,name,address,area_id,deleted_at',
                    'area:id,name',
                    'items.product:id,sku,name,deleted_at',
                    'creator:id,name,deleted_at',
                    'payments' => fn ($q) => $q->with('creator:id,name,deleted_at')->orderBy('paid_at')->orderBy('created_at'),
                ])
                ->findOrFail($id);

            abort_unless($scope->owns($bill->area_id), 404);
            abort_unless($bill->status === OrderStatus::Terverifikasi, 404);

            $remaining = $bill->total - $bill->paid_amount;
            $isFullyPaid = $remaining <= 0;

            return view('asm.kasir.show-order', [
                'bill' => $bill,
                'remaining' => $remaining,
                'isFullyPaid' => $isFullyPaid,
            ]);
        }

        if ($type === 'konsinyasi') {
            $outlet = \App\Models\Outlet::findOrFail($id);

            abort_unless($scope->owns($outlet->area_id), 404);

            $billed = ConsignmentDocument::query()
                ->where('outlet_id', $outlet->id)
                ->where('type', 'lapor')
                ->where('status', ConsignmentStatus::Tervalidasi->value)
                ->sum('total');

            $paid = ConsignmentPayment::query()
                ->where('outlet_id', $outlet->id)
                ->where('status', ConsignmentStatus::Tervalidasi->value)
                ->sum('amount');

            $remaining = max(0, $billed - $paid);

            $documents = ConsignmentDocument::query()
                ->where('outlet_id', $outlet->id)
                ->where('type', 'lapor')
                ->where('status', ConsignmentStatus::Tervalidasi->value)
                ->with('creator:id,name,deleted_at')
                ->orderBy('created_at')
                ->get();

            $payments = ConsignmentPayment::query()
                ->where('outlet_id', $outlet->id)
                ->where('status', ConsignmentStatus::Tervalidasi->value)
                ->with('creator:id,name,deleted_at')
                ->orderBy('paid_at')
                ->orderBy('created_at')
                ->get();

            return view('asm.kasir.show-consignment', [
                'outlet' => $outlet,
                'billed' => $billed,
                'paid' => $paid,
                'remaining' => $remaining,
                'documents' => $documents,
                'payments' => $payments,
                'isFullyPaid' => $remaining <= 0,
            ]);
        }

        abort(404);
    }

    /**
     * Catat pembayaran order.
     */
    public function payOrder(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $order = Order::findOrFail($id);
        $scope = AsmScope::for($user);

        abort_unless($scope->owns($order->area_id), 404);
        abort_unless($order->status === OrderStatus::Terverifikasi, 404);

        $data = $request->validate([
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', 'in:tunai,transfer'],
            'amount' => ['required', 'integer', 'min:1'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'paid_at.required' => 'Tanggal pembayaran wajib diisi.',
            'paid_at.before_or_equal' => 'Tanggal pembayaran tidak boleh di masa depan.',
            'method.required' => 'Metode pembayaran wajib dipilih.',
            'amount.required' => 'Nominal pembayaran wajib diisi.',
            'amount.min' => 'Nominal pembayaran harus lebih dari 0.',
            'proof.mimes' => 'Bukti pembayaran harus berformat JPG, PNG, atau PDF.',
            'proof.max' => 'Ukuran file bukti pembayaran maksimal 2 MB.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
        ]);

        $this->service->recordOrderPayment(
            $order,
            $user,
            $data['amount'],
            $data['paid_at'],
            $data['method'],
            $request->file('proof'),
            $data['notes'] ?? null
        );

        return redirect()
            ->route('asm.kasir.show', ['type' => 'order', 'id' => $order->id])
            ->with('success', 'Pembayaran berhasil dicatat.');
    }

    /**
     * Catat pembayaran konsinyasi.
     */
    public function payConsignment(Request $request, int $outletId): RedirectResponse
    {
        $user = $request->user();
        $outlet = \App\Models\Outlet::findOrFail($outletId);
        $scope = AsmScope::for($user);

        abort_unless($scope->owns($outlet->area_id), 404);

        $data = $request->validate([
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', 'in:tunai,transfer'],
            'amount' => ['required', 'integer', 'min:1'],
            // Konsinyasi lunas wajib disertai bukti pembayaran / Nota Lunas (dokumen alur, tabel approval).
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'paid_at.required' => 'Tanggal pembayaran wajib diisi.',
            'paid_at.before_or_equal' => 'Tanggal pembayaran tidak boleh di masa depan.',
            'method.required' => 'Metode pembayaran wajib dipilih.',
            'amount.required' => 'Nominal pembayaran wajib diisi.',
            'amount.min' => 'Nominal pembayaran harus lebih dari 0.',
            'proof.required' => 'Bukti pembayaran (Nota Lunas) wajib diunggah.',
            'proof.mimes' => 'Bukti pembayaran harus berformat JPG, PNG, atau PDF.',
            'proof.max' => 'Ukuran file bukti pembayaran maksimal 2 MB.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
        ]);

        $this->service->recordConsignmentPayment(
            $user,
            $outlet->id,
            $data['amount'],
            $data['paid_at'],
            $data['method'],
            $request->file('proof'),
            $data['notes'] ?? null
        );

        return redirect()
            ->route('asm.kasir.show', ['type' => 'konsinyasi', 'id' => $outlet->id])
            ->with('success', 'Pembayaran berhasil dicatat.');
    }

    /**
     * Download bukti pembayaran order (terproteksi, hanya ASM di area yang sama).
     */
    public function paymentProof(Request $request, int $paymentId): Response
    {
        $user = $request->user();
        $payment = OrderPayment::findOrFail($paymentId);
        $scope = AsmScope::for($user);

        abort_unless($scope->owns($payment->area_id), 404);
        abort_unless($payment->proof_path, 404);

        $disk = Storage::disk(PaymentService::disk());

        abort_unless($payment->proof_path && $disk->exists($payment->proof_path), 404);

        $extension = pathinfo($payment->proof_path, PATHINFO_EXTENSION);
        $mimeType = match (strtolower($extension)) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };

        return response($disk->get($payment->proof_path), 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="bukti-'.$payment->number.'.'.  $extension.'"',
        ]);
    }

    // ------------------------------------------------------------------

    /**
     * @return array{dari: string, sampai: string, jenis: string, status: string, sales: int, q: string}
     */
    private function filters(Request $request): array
    {
        $get = fn (string $key) => is_string($v = $request->query($key)) ? trim($v) : '';

        $today = CarbonImmutable::now(PaymentService::TIMEZONE)->toDateString();

        return [
            'dari' => $this->validDate($get('dari')) ?: $today,
            'sampai' => $this->validDate($get('sampai')) ?: $today,
            'jenis' => in_array($get('jenis'), ['order', 'konsinyasi'], true) ? $get('jenis') : '',
            'status' => in_array($get('status'), ['belum_bayar', 'sebagian', 'lunas'], true) ? $get('status') : 'belum_bayar',
            'sales' => ctype_digit($get('sales')) ? (int) $get('sales') : 0,
            'q' => Str::limit($get('q'), 100, ''),
        ];
    }

    private function validDate(string $value): ?string
    {
        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function dateRange(string $from, string $to): array
    {
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
