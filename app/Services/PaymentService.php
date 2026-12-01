<?php

namespace App\Services;

use App\Enums\ConsignmentPaymentMethod;
use App\Enums\ConsignmentStatus;
use App\Enums\PaymentStatus;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Service untuk menangani pembayaran Order dan Konsinyasi.
 * Pembayaran yang dicatat ASM langsung sah (tidak perlu approval).
 */
class PaymentService
{
    public const TIMEZONE = 'Asia/Jakarta';

    /** Disk untuk bukti pembayaran (sama dengan foto kunjungan). */
    public static function disk(): string
    {
        return VisitService::disk();
    }

    // ------------------------------------------------------------------
    // Order Payment
    // ------------------------------------------------------------------

    /**
     * Catat pembayaran order.
     *
     * @throws ValidationException
     */
    public function recordOrderPayment(
        Order $order,
        User $by,
        int $amount,
        string $paidAt,
        string $method,
        ?UploadedFile $proof = null,
        ?string $notes = null
    ): OrderPayment {
        $this->validatePaymentDate($paidAt);
        $method = $this->validateMethod($method);
        $this->validateProof($method, $proof);

        return DB::transaction(function () use ($order, $by, $amount, $paidAt, $method, $proof, $notes) {
            $order = Order::query()
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Order harus sudah terverifikasi
            if ($order->status->value !== 'terverifikasi') {
                throw ValidationException::withMessages([
                    'order' => 'Hanya order yang sudah terverifikasi yang bisa dibayar.',
                ]);
            }

            $remaining = $order->total - $order->paid_amount;

            if ($remaining <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Order ini sudah lunas.',
                ]);
            }

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran harus lebih dari 0.',
                ]);
            }

            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal melebihi sisa tagihan. Sisa: '.Order::rupiah($remaining).'.',
                ]);
            }

            $payment = new OrderPayment([
                'number' => OrderPayment::nextNumber($paidAt),
                'order_id' => $order->id,
                'outlet_id' => $order->outlet_id,
                'area_id' => $order->area_id,
                'created_by' => $by->id,
                'amount' => $amount,
                'paid_at' => $paidAt,
                'method' => $method->value,
                'notes' => $this->clean($notes),
            ]);

            if ($proof) {
                $payment->proof_path = $this->storeProof($proof, 'order-payments');
            }

            $payment->save();

            // Update order paid_amount dan payment_status
            $newPaidAmount = $order->paid_amount + $amount;
            $newStatus = $this->determinePaymentStatus($order->total, $newPaidAmount);

            $order->update([
                'paid_amount' => $newPaidAmount,
                'payment_status' => $newStatus,
            ]);

            return $payment->fresh(OrderPayment::DETAIL_RELATIONS);
        });
    }

    /**
     * Hitung sisa piutang order di outlet tertentu.
     */
    public function orderReceivable(int $outletId): int
    {
        return (int) Order::query()
            ->where('outlet_id', $outletId)
            ->where('status', 'terverifikasi')
            ->sum(DB::raw('total - paid_amount'));
    }

    // ------------------------------------------------------------------
    // Consignment Payment
    // ------------------------------------------------------------------

    /**
     * Catat pembayaran konsinyasi (wrapper untuk ConsignmentService).
     */
    public function recordConsignmentPayment(
        User $by,
        int $outletId,
        int $amount,
        string $paidAt,
        string $method,
        ?UploadedFile $proof = null,
        ?string $notes = null
    ): ConsignmentPayment {
        $this->validatePaymentDate($paidAt);
        $method = $this->validateMethod($method);
        $this->validateProof($method, $proof);

        // Gunakan ConsignmentService yang sudah ada
        $service = app(ConsignmentService::class);
        $outlet = \App\Models\Outlet::findOrFail($outletId);

        // Bukti (Nota Lunas) wajib; diperiksa ConsignmentService::createPayment.
        return $service->createPayment($by, $outlet, $amount, $paidAt, $method->value, $proof, $notes);
    }

    /**
     * Hitung sisa piutang konsinyasi di outlet tertentu.
     */
    public function consignmentReceivable(int $outletId): int
    {
        $billed = (int) ConsignmentDocument::query()
            ->where('outlet_id', $outletId)
            ->where('type', 'lapor')
            ->where('status', ConsignmentStatus::Tervalidasi->value)
            ->sum('total');

        $paid = (int) ConsignmentPayment::query()
            ->where('outlet_id', $outletId)
            ->where('status', ConsignmentStatus::Tervalidasi->value)
            ->sum('amount');

        return max(0, $billed - $paid);
    }

    /**
     * Total piutang outlet (order + konsinyasi).
     */
    public function totalReceivable(int $outletId): int
    {
        return $this->orderReceivable($outletId) + $this->consignmentReceivable($outletId);
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    /**
     * Validasi tanggal pembayaran (tidak boleh di masa depan).
     */
    private function validatePaymentDate(string $date): void
    {
        // Tanggal bayar adalah tanggal WIB; parse di zona yang sama dengan "hari ini".
        $paidAt = CarbonImmutable::parse($date, self::TIMEZONE)->startOfDay();
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();

        if ($paidAt->isAfter($today)) {
            throw ValidationException::withMessages([
                'paid_at' => 'Tanggal pembayaran tidak boleh di masa depan.',
            ]);
        }
    }

    /**
     * Validasi dan normalisasi metode pembayaran.
     */
    private function validateMethod(string $method): ConsignmentPaymentMethod
    {
        $method = strtolower(trim($method));

        return match ($method) {
            'tunai' => ConsignmentPaymentMethod::Tunai,
            'transfer' => ConsignmentPaymentMethod::Transfer,
            default => throw ValidationException::withMessages([
                'method' => 'Metode pembayaran tidak valid.',
            ]),
        };
    }

    /**
     * Validasi bukti pembayaran (wajib untuk transfer).
     */
    private function validateProof(ConsignmentPaymentMethod $method, ?UploadedFile $proof): void
    {
        if ($method === ConsignmentPaymentMethod::Transfer && ! $proof) {
            throw ValidationException::withMessages([
                'proof' => 'Bukti pembayaran wajib diupload untuk metode Transfer.',
            ]);
        }

        if ($proof) {
            if (! $proof->isValid()) {
                throw ValidationException::withMessages([
                    'proof' => 'File bukti pembayaran tidak valid.',
                ]);
            }

            $extension = strtolower($proof->getClientOriginalExtension());
            if (! in_array($extension, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
                throw ValidationException::withMessages([
                    'proof' => 'Bukti pembayaran harus berformat JPG, PNG, atau PDF.',
                ]);
            }

            if ($proof->getSize() > 2 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'proof' => 'Ukuran file bukti pembayaran maksimal 2 MB.',
                ]);
            }
        }
    }

    /**
     * Simpan file bukti pembayaran ke disk private.
     */
    private function storeProof(UploadedFile $file, string $folder): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $filename = uniqid('proof_', true).'.'.$extension;

        return $file->storeAs($folder, $filename, ['disk' => self::disk()]);
    }

    /**
     * Tentukan status pembayaran berdasarkan total dan paid amount.
     */
    private function determinePaymentStatus(int $total, int $paidAmount): PaymentStatus
    {
        if ($paidAmount <= 0) {
            return PaymentStatus::BelumBayar;
        }

        if ($paidAmount >= $total) {
            return PaymentStatus::Lunas;
        }

        return PaymentStatus::Sebagian;
    }

    /**
     * Clean dan trim text input.
     */
    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
