<?php

namespace App\Services;

use App\Enums\ConsignmentCondition;
use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentPaymentMethod;
use App\Enums\ConsignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentDocumentItem;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * SATU-SATUNYA cara membuat & mengubah status dokumen/pembayaran konsinyasi. Dipakai ASM
 * sekarang, nanti juga Sales dan Report Konsinyasi.
 *
 * Efek stok/tagihan HANYA saat tervalidasi (buatan ASM langsung tervalidasi, Sales menunggu):
 * - Titip : stok area berkurang (konsinyasi_titip), stok konsinyasi outlet bertambah.
 *           Harga titip = snapshot selling_price produk.
 * - Lapor : stok konsinyasi outlet berkurang; total dokumen menjadi tagihan outlet.
 *           Harga = unit_price consignment_stocks (harga titip terakhir).
 * - Retur : stok konsinyasi outlet berkurang; item baik kembali ke stok area
 *           (konsinyasi_kembali), item rusak tidak kembali & dicatat di loss_total.
 * - Bayar : mengurangi tagihan (receivable).
 */
class ConsignmentService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly VisitService $visits,
    ) {}

    /** Disk bukti pembayaran (privat, sama dengan foto kunjungan). */
    public static function disk(): string
    {
        return VisitService::disk();
    }

    // ------------------------------------------------------------------
    // Titip
    // ------------------------------------------------------------------

    /**
     * Buat dokumen titip. ASM langsung divalidasi di transaksi yang sama; Sales menunggu.
     *
     * @param  array<int|string, int|string>  $items  [product_id => qty]
     *
     * @throws ValidationException
     */
    public function createTitip(User $by, Outlet $outlet, array $items, ?Visit $visit = null, ?string $notes = null): ConsignmentDocument
    {
        $items = $this->normalizeItems($items);

        return DB::transaction(function () use ($by, $outlet, $items, $visit, $notes) {
            // Kunci saldo stok area sebelum baca biasa pertama (snapshot MySQL REPEATABLE READ),
            // supaya hitungan order/titip pending di bawah sudah melihat transaksi lain yang baru selesai.
            if ($outlet->area_id !== null && $items !== []) {
                ProductStock::query()->where('area_id', $outlet->area_id)
                    ->whereIn('product_id', array_keys($items))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            [$outlet, $visit] = $this->lockContext($by, $outlet, $visit);

            $products = Product::query()->approved()->active()
                ->whereIn('id', array_keys($items))
                ->get()
                ->keyBy('id');

            foreach (array_keys($items) as $productId) {
                if (! $products->has($productId)) {
                    throw ValidationException::withMessages(["items.{$productId}" => 'Produk tidak tersedia atau belum disetujui.']);
                }
            }

            ProductStock::query()->where('area_id', $outlet->area_id)
                ->whereIn('product_id', array_keys($items))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $available = $this->availableAreaStock($outlet->area_id, array_keys($items));
            foreach ($items as $productId => $qty) {
                $left = $available[$productId] ?? 0;
                if ($qty > $left) {
                    $name = $products[$productId]->name;
                    throw ValidationException::withMessages([
                        "items.{$productId}" => "Stok {$name} tidak cukup (tersedia {$left}, diminta {$qty}).",
                    ]);
                }
            }

            $document = $this->newDocument(ConsignmentDocumentType::Titip, $by, $outlet, $visit, ['notes' => $this->clean($notes)]);

            $total = 0;
            foreach ($items as $productId => $qty) {
                $total += $this->addItem($document, $productId, $qty, (int) $products[$productId]->selling_price);
            }

            $document->update(['total' => $total]);

            if ($by->isAsm()) {
                $this->validate($document, $by);
            }

            return $document->fresh(ConsignmentDocument::DETAIL_RELATIONS);
        });
    }

    // ------------------------------------------------------------------
    // Lapor terjual & Retur
    // ------------------------------------------------------------------

    /**
     * Buat dokumen lapor terjual. Qty per produk <= availableStock; harga = harga titip terakhir.
     *
     * Pembayaran: 0 <= nominal <= total terjual (dan <= sisa tagihan saat divalidasi).
     * Nominal 0 = terjual tapi belum dibayar: tanggal & bukti diabaikan, seluruh nilai menjadi
     * piutang (dilunasi lewat Kasir). Nominal > 0: tanggal & bukti wajib; saat dokumen
     * divalidasi, pembayaran dicatat ke consignment_payments.
     *
     * @param  array<int|string, int|string>  $items  [product_id => qty]
     *
     * @throws ValidationException
     */
    public function createLapor(
        User $by,
        Outlet $outlet,
        array $items,
        ?Visit $visit = null,
        ?string $notes = null,
        int $paymentAmount = 0,
        ?string $paidAt = null,
        ?UploadedFile $paymentProof = null,
        ?string $paymentNotes = null
    ): ConsignmentDocument {
        $items = $this->normalizeItems($items);

        if ($paymentAmount < 0) {
            throw ValidationException::withMessages(['payment_amount' => 'Nominal pembayaran tidak boleh negatif.']);
        }

        if ($paymentAmount === 0) {
            $paidAt = null;
            $proofPath = null;
        } else {
            if ($paidAt === null) {
                throw ValidationException::withMessages(['paid_at' => 'Tanggal pembayaran wajib diisi bila ada pembayaran.']);
            }
            if ($paymentProof === null) {
                throw ValidationException::withMessages(['payment_proof' => 'Bukti pembayaran (nota lunas) wajib diunggah bila ada pembayaran.']);
            }

            $today = CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->toDateString();
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $paidAt, ConsignmentDocument::TIMEZONE);
            if ($date === false || $date->toDateString() !== $paidAt) {
                throw ValidationException::withMessages(['paid_at' => 'Tanggal pembayaran tidak valid.']);
            }
            if ($paidAt > $today) {
                throw ValidationException::withMessages(['paid_at' => 'Tanggal pembayaran tidak boleh di masa depan.']);
            }

            $proofPath = $this->storeProof($paymentProof, $by);
        }

        try {
            return DB::transaction(function () use ($by, $outlet, $items, $visit, $notes, $paymentAmount, $paidAt, $proofPath, $paymentNotes) {
                [$outlet, $visit] = $this->lockContext($by, $outlet, $visit);
                $stocks = $this->lockOutletStocks($outlet, $items);

                $document = $this->newDocument(ConsignmentDocumentType::Lapor, $by, $outlet, $visit, [
                    'notes' => $this->clean($notes),
                    'payment_amount' => $paymentAmount,
                    'paid_at' => $paidAt,
                    'payment_proof_path' => $proofPath,
                    'payment_notes' => $this->clean($paymentNotes),
                ]);

                $total = 0;
                foreach ($items as $productId => $qty) {
                    $total += $this->addItem($document, $productId, $qty, (int) $stocks[$productId]->unit_price);
                }

                if ($paymentAmount > $total) {
                    throw ValidationException::withMessages([
                        'payment_amount' => 'Nominal pembayaran melebihi total terjual ('.ConsignmentDocument::rupiah($total).').',
                    ]);
                }

                $document->update(['total' => $total]);

                if ($by->isAsm()) {
                    $this->validate($document, $by);
                }

                return $document->fresh(ConsignmentDocument::DETAIL_RELATIONS);
            });
        } catch (Throwable $e) {
            if ($proofPath !== null) {
                Storage::disk(self::disk())->delete($proofPath);
            }
            throw $e;
        }
    }

    /**
     * Buat dokumen retur. Qty per produk <= availableStock, kondisi wajib, alasan wajib.
     * total = nilai semua item retur; loss_total = nilai item rusak.
     *
     * @param  array<int|string, array{qty?: mixed, condition?: mixed}>  $items
     *
     * @throws ValidationException
     */
    public function createRetur(User $by, Outlet $outlet, array $items, ?string $reason, ?Visit $visit = null): ConsignmentDocument
    {
        $reason = $this->clean($reason) ?? throw ValidationException::withMessages(['reason' => 'Alasan retur wajib diisi.']);
        $lines = $this->normalizeReturItems($items);
        $quantities = array_map(fn ($l) => $l['qty'], $lines);

        return DB::transaction(function () use ($by, $outlet, $lines, $quantities, $reason, $visit) {
            [$outlet, $visit] = $this->lockContext($by, $outlet, $visit);
            $stocks = $this->lockOutletStocks($outlet, $quantities);

            $document = $this->newDocument(ConsignmentDocumentType::Retur, $by, $outlet, $visit, ['reason' => $reason]);

            $total = 0;
            $loss = 0;
            foreach ($lines as $productId => $line) {
                $value = $this->addItem($document, $productId, $line['qty'], (int) $stocks[$productId]->unit_price, $line['condition']);
                $total += $value;
                if ($line['condition'] === ConsignmentCondition::Rusak) {
                    $loss += $value;
                }
            }

            $document->update(['total' => $total, 'loss_total' => $loss]);

            if ($by->isAsm()) {
                $this->validate($document, $by);
            }

            return $document->fresh(ConsignmentDocument::DETAIL_RELATIONS);
        });
    }

    /**
     * Validasi dokumen (titip/lapor/retur) beserta efek stoknya. Gagal seluruhnya bila ada
     * stok (area untuk titip, konsinyasi outlet untuk lapor/retur) yang kurang.
     *
     * @throws ValidationException
     */
    public function validate(ConsignmentDocument $document, User $by): ConsignmentDocument
    {
        return DB::transaction(function () use ($document, $by) {
            $document = ConsignmentDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($document->status !== ConsignmentStatus::MenungguValidasi) {
                throw ValidationException::withMessages(['document' => 'Hanya dokumen menunggu validasi yang bisa divalidasi.']);
            }

            Outlet::query()->lockForUpdate()->findOrFail($document->outlet_id);
            $document->load('items.product', 'area');

            match ($document->type) {
                ConsignmentDocumentType::Titip => $this->applyTitip($document, $by),
                ConsignmentDocumentType::Lapor => $this->applyOutletOut($document, $by, false),
                ConsignmentDocumentType::Retur => $this->applyOutletOut($document, $by, true),
            };

            $document->update([
                'status' => ConsignmentStatus::Tervalidasi,
                'validated_by' => $by->id,
                'validated_at' => now(),
            ]);

            return $document;
        });
    }

    /** @throws ValidationException */
    public function reject(ConsignmentDocument $document, User $by, string $note): ConsignmentDocument
    {
        $note = $this->clean($note) ?? throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);

        return $this->closePending($document, 'document', 'Hanya dokumen menunggu validasi yang bisa ditolak.', [
            'status' => ConsignmentStatus::Ditolak,
            'validated_by' => $by->id,
            'validated_at' => now(),
            'rejection_note' => $note,
        ]);
    }

    /** @throws ValidationException */
    public function cancel(ConsignmentDocument $document, User $by, string $reason): ConsignmentDocument
    {
        $reason = $this->clean($reason) ?? throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);

        if ($document->created_by !== $by->id) {
            throw ValidationException::withMessages(['document' => 'Hanya pembuat dokumen yang bisa membatalkan.']);
        }

        return $this->closePending($document, 'document', 'Hanya dokumen menunggu validasi yang bisa dibatalkan.', [
            'status' => ConsignmentStatus::Dibatalkan,
            'cancelled_by' => $by->id,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ]);
    }

    // ------------------------------------------------------------------
    // Pembayaran
    // ------------------------------------------------------------------

    /**
     * Catat pembayaran tagihan. 0 < amount <= outstanding (boleh cicil). Tanggal bayar tidak
     * di masa depan. Bukti wajib, disimpan di disk privat. ASM langsung tervalidasi.
     *
     * @throws ValidationException
     */
    public function createPayment(
        User $by,
        Outlet $outlet,
        int $amount,
        string $paidAt,
        ConsignmentPaymentMethod|string $method,
        ?UploadedFile $proof,
        ?string $notes = null,
        ?Visit $visit = null,
    ): ConsignmentPayment {
        if ($amount < 1) {
            throw ValidationException::withMessages(['amount' => 'Nominal harus lebih dari 0.']);
        }

        $method = $method instanceof ConsignmentPaymentMethod ? $method : ConsignmentPaymentMethod::tryFrom($method);
        if ($method === null) {
            throw ValidationException::withMessages(['method' => 'Metode pembayaran tidak valid.']);
        }

        $today = CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->toDateString();
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $paidAt, ConsignmentDocument::TIMEZONE);
        if ($date === false || $date->toDateString() !== $paidAt) {
            throw ValidationException::withMessages(['paid_at' => 'Tanggal bayar tidak valid.']);
        }
        if ($paidAt > $today) {
            throw ValidationException::withMessages(['paid_at' => 'Tanggal bayar tidak boleh di masa depan.']);
        }

        // Bukti wajib kecuali tunai (pembayaran tunai lewat Kasir boleh tanpa foto nota).
        if ($proof === null && $method !== ConsignmentPaymentMethod::Tunai) {
            throw ValidationException::withMessages(['proof' => 'Bukti pembayaran wajib diunggah.']);
        }

        $path = $proof ? $this->storeProof($proof, $by) : null;

        try {
            return DB::transaction(function () use ($by, $outlet, $amount, $paidAt, $method, $path, $notes, $visit, $today) {
                [$outlet, $visit] = $this->lockContext($by, $outlet, $visit);

                $outstanding = $this->outstanding($outlet);
                if ($outstanding < 1) {
                    throw ValidationException::withMessages(['amount' => 'Outlet ini tidak punya sisa tagihan.']);
                }
                if ($amount > $outstanding) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal melebihi sisa tagihan ('.ConsignmentDocument::rupiah($outstanding).').',
                    ]);
                }

                $payment = ConsignmentPayment::create([
                    'number' => ConsignmentPayment::nextNumber($today),
                    'outlet_id' => $outlet->id,
                    'area_id' => $outlet->area_id,
                    'visit_id' => $visit?->id,
                    'created_by' => $by->id,
                    'amount' => $amount,
                    'paid_at' => $paidAt,
                    'method' => $method,
                    'proof_path' => $path,
                    'notes' => $this->clean($notes),
                    'status' => ConsignmentStatus::MenungguValidasi,
                ]);

                if ($by->isAsm()) {
                    $this->validatePayment($payment, $by);
                }

                return $payment->fresh(ConsignmentPayment::DETAIL_RELATIONS);
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk(self::disk())->delete($path);
            }

            throw $e;
        }
    }

    /**
     * Validasi pembayaran: tidak boleh melebihi piutang (lapor tervalidasi − bayar tervalidasi).
     *
     * @throws ValidationException
     */
    public function validatePayment(ConsignmentPayment $payment, User $by): ConsignmentPayment
    {
        return DB::transaction(function () use ($payment, $by) {
            $payment = ConsignmentPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== ConsignmentStatus::MenungguValidasi) {
                throw ValidationException::withMessages(['payment' => 'Hanya pembayaran menunggu validasi yang bisa divalidasi.']);
            }

            $outlet = Outlet::query()->lockForUpdate()->findOrFail($payment->outlet_id);
            $receivable = $this->receivable($outlet);
            if ($payment->amount > $receivable) {
                throw ValidationException::withMessages([
                    'payment' => 'Nominal melebihi tagihan outlet ('.ConsignmentDocument::rupiah($receivable).').',
                ]);
            }

            $payment->update([
                'status' => ConsignmentStatus::Tervalidasi,
                'validated_by' => $by->id,
                'validated_at' => now(),
            ]);

            return $payment;
        });
    }

    /** @throws ValidationException */
    public function rejectPayment(ConsignmentPayment $payment, User $by, string $note): ConsignmentPayment
    {
        $note = $this->clean($note) ?? throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);

        return $this->closePending($payment, 'payment', 'Hanya pembayaran menunggu validasi yang bisa ditolak.', [
            'status' => ConsignmentStatus::Ditolak,
            'validated_by' => $by->id,
            'validated_at' => now(),
            'rejection_note' => $note,
        ]);
    }

    /** @throws ValidationException */
    public function cancelPayment(ConsignmentPayment $payment, User $by, string $reason): ConsignmentPayment
    {
        $reason = $this->clean($reason) ?? throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);

        if ($payment->created_by !== $by->id) {
            throw ValidationException::withMessages(['payment' => 'Hanya pencatat pembayaran yang bisa membatalkan.']);
        }

        return $this->closePending($payment, 'payment', 'Hanya pembayaran menunggu validasi yang bisa dibatalkan.', [
            'status' => ConsignmentStatus::Dibatalkan,
            'cancelled_by' => $by->id,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ]);
    }

    // ------------------------------------------------------------------
    // Saldo & stok
    // ------------------------------------------------------------------

    /** Piutang outlet: total lapor tervalidasi − pembayaran tervalidasi. */
    public function receivable(Outlet $outlet): int
    {
        return $this->balances([$outlet->id])->get($outlet->id)['receivable'] ?? 0;
    }

    /** Sisa tagihan yang masih boleh dibayar: piutang − pembayaran yang menunggu validasi (min 0). */
    public function outstanding(Outlet $outlet): int
    {
        return $this->balances([$outlet->id])->get($outlet->id)['outstanding'] ?? 0;
    }

    /**
     * Saldo piutang per outlet dari data TERVALIDASI saja (dashboard, ranking, detail outlet, export).
     * Satu query agregat: lapor terjual (tagihan) UNION ALL pembayaran, dikelompokkan per outlet.
     * Kolom: outlet_id, billed, paid, receivable (billed − paid), last_paid_at (tanggal bayar terakhir).
     * Area mengikuti area outlet saat ini (outlets.area_id).
     *
     * Catatan: hasil berisi kolom alias; pakai ->get() (bukan ->pluck()/->value() langsung).
     *
     * @param  list<int>|null  $areaIds  null = semua area, [] = tidak ada hasil
     */
    public static function receivablesQuery(?array $areaIds = null): QueryBuilder
    {
        $billed = DB::table('consignment_documents')
            ->where('type', ConsignmentDocumentType::Lapor->value)
            ->where('status', ConsignmentStatus::Tervalidasi->value)
            ->select('outlet_id', DB::raw('total AS billed'), DB::raw('0 AS paid'), DB::raw('NULL AS paid_at'));

        $paid = DB::table('consignment_payments')
            ->where('status', ConsignmentStatus::Tervalidasi->value)
            ->select('outlet_id', DB::raw('0 AS billed'), DB::raw('amount AS paid'), 'paid_at');

        return DB::query()
            ->fromSub($billed->unionAll($paid), 'ledger')
            ->join('outlets as ledger_outlet', 'ledger_outlet.id', '=', 'ledger.outlet_id')
            ->tap(fn ($q) => MasterDashboardService::whereAreas($q, 'ledger_outlet.area_id', $areaIds))
            ->groupBy('ledger.outlet_id')
            ->select('ledger.outlet_id')
            ->selectRaw('SUM(ledger.billed) AS billed')
            ->selectRaw('SUM(ledger.paid) AS paid')
            ->selectRaw('SUM(ledger.billed) - SUM(ledger.paid) AS receivable')
            ->selectRaw('MAX(ledger.paid_at) AS last_paid_at');
    }

    /**
     * Total sisa piutang (Rupiah) semua outlet di area (hanya outlet dengan sisa > 0).
     *
     * @param  list<int>|null  $areaIds
     */
    public static function totalReceivable(?array $areaIds = null): int
    {
        return (int) DB::query()->fromSub(self::receivablesQuery($areaIds), 'r')
            ->where('r.receivable', '>', 0)
            ->sum('r.receivable');
    }

    /**
     * Ringkasan konsinyasi satu outlet: sisa titipan & tagihan.
     *
     * @return array{products: int, units: int, value: int, billed: int, paid: int, pending: int, receivable: int, outstanding: int}
     */
    public function outletSummary(Outlet $outlet): array
    {
        $stock = ConsignmentStock::query()->forOutlet($outlet->id)->positive()
            ->selectRaw('COUNT(*) as products')
            ->selectRaw('COALESCE(SUM(quantity), 0) as units')
            ->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as value')
            ->toBase()
            ->first();

        $balance = $this->balances([$outlet->id])->get($outlet->id)
            ?? ['billed' => 0, 'paid' => 0, 'pending' => 0, 'receivable' => 0, 'outstanding' => 0];

        return [
            'products' => (int) $stock->products,
            'units' => (int) $stock->units,
            'value' => (int) $stock->value,
        ] + $balance;
    }

    /**
     * Saldo tagihan per outlet (hanya outlet yang punya lapor/pembayaran).
     *
     * @param  list<int>|null  $outletIds  null = semua outlet
     * @return Collection<int, array{billed: int, paid: int, pending: int, receivable: int, outstanding: int}>
     */
    public function balances(?array $outletIds = null): Collection
    {
        $billed = ConsignmentDocument::query()
            ->where('type', ConsignmentDocumentType::Lapor->value)
            ->where('status', ConsignmentStatus::Tervalidasi->value)
            ->when($outletIds !== null, fn ($q) => $q->whereIn('outlet_id', $outletIds))
            ->groupBy('outlet_id')
            ->selectRaw('outlet_id, SUM(total) as amount')
            ->pluck('amount', 'outlet_id');

        $payments = fn (ConsignmentStatus $status) => ConsignmentPayment::query()
            ->where('status', $status->value)
            ->when($outletIds !== null, fn ($q) => $q->whereIn('outlet_id', $outletIds))
            ->groupBy('outlet_id')
            ->selectRaw('outlet_id, SUM(amount) as amount')
            ->pluck('amount', 'outlet_id');

        $paid = $payments(ConsignmentStatus::Tervalidasi);
        $pending = $payments(ConsignmentStatus::MenungguValidasi);

        return $billed->keys()->merge($paid->keys())->merge($pending->keys())->unique()
            ->mapWithKeys(function ($id) use ($billed, $paid, $pending) {
                $b = (int) ($billed[$id] ?? 0);
                $p = (int) ($paid[$id] ?? 0);
                $w = (int) ($pending[$id] ?? 0);

                return [(int) $id => [
                    'billed' => $b,
                    'paid' => $p,
                    'pending' => $w,
                    'receivable' => $b - $p,
                    'outstanding' => max(0, $b - $p - $w),
                ]];
            });
    }

    /**
     * Stok konsinyasi outlet yang boleh dilaporkan/diretur:
     * saldo − qty pada dokumen lapor/retur lain yang masih menunggu validasi (min 0).
     */
    public function availableStock(Outlet $outlet, Product $product): int
    {
        return $this->availableStocks($outlet)[$product->id] ?? 0;
    }

    /** @return array<int, int> [product_id => tersedia] untuk produk yang punya stok konsinyasi > 0 */
    public function availableStocks(Outlet $outlet): array
    {
        $stocks = ConsignmentStock::query()->forOutlet($outlet->id)->positive()->pluck('quantity', 'product_id');

        $pending = ConsignmentDocumentItem::query()
            ->join('consignment_documents', 'consignment_documents.id', '=', 'consignment_document_items.document_id')
            ->where('consignment_documents.outlet_id', $outlet->id)
            ->whereIn('consignment_documents.type', [
                ConsignmentDocumentType::Lapor->value,
                ConsignmentDocumentType::Retur->value,
            ])
            ->where('consignment_documents.status', ConsignmentStatus::MenungguValidasi->value)
            ->groupBy('consignment_document_items.product_id')
            ->selectRaw('consignment_document_items.product_id, SUM(consignment_document_items.quantity) as qty')
            ->pluck('qty', 'product_id');

        $result = [];
        foreach ($stocks as $productId => $qty) {
            $result[(int) $productId] = max(0, (int) $qty - (int) ($pending[$productId] ?? 0));
        }

        return $result;
    }

    /**
     * Baris stok konsinyasi outlet untuk form lapor/retur (urut nama produk).
     *
     * @return Collection<int, array{id: int, sku: string, name: string, unit: string, price: int, quantity: int, stock: int}>
     */
    public function outletStockLines(Outlet $outlet): Collection
    {
        $available = $this->availableStocks($outlet);

        return ConsignmentStock::query()->forOutlet($outlet->id)->positive()
            ->with('product:id,sku,name,unit,unit_content,deleted_at')
            ->get()
            ->map(fn (ConsignmentStock $s) => [
                'id' => (int) $s->product_id,
                'sku' => (string) $s->product?->sku,
                'name' => (string) ($s->product?->name ?? '-'),
                'unit' => (string) $s->product?->unit_label,
                'price' => (int) $s->unit_price,
                'quantity' => (int) $s->quantity,
                'stock' => $available[$s->product_id] ?? 0,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Stok area tersedia untuk titip: saldo − order menunggu verifikasi − titip menunggu validasi.
     *
     * @param  list<int>|null  $productIds
     * @return array<int, int> [product_id => tersedia]
     */
    public function availableAreaStock(int $areaId, ?array $productIds = null, ?int $exceptDocumentId = null): array
    {
        $stocks = ProductStock::query()->where('area_id', $areaId)
            ->when($productIds !== null, fn ($q) => $q->whereIn('product_id', $productIds))
            ->pluck('quantity', 'product_id');

        $orders = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.area_id', $areaId)
            ->where('orders.status', OrderStatus::MenungguVerifikasi->value)
            ->when($productIds !== null, fn ($q) => $q->whereIn('order_items.product_id', $productIds))
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id, SUM(order_items.quantity) as qty')
            ->pluck('qty', 'product_id');

        $titip = ConsignmentDocumentItem::query()
            ->join('consignment_documents', 'consignment_documents.id', '=', 'consignment_document_items.document_id')
            ->where('consignment_documents.area_id', $areaId)
            ->where('consignment_documents.type', ConsignmentDocumentType::Titip->value)
            ->where('consignment_documents.status', ConsignmentStatus::MenungguValidasi->value)
            ->when($exceptDocumentId !== null, fn ($q) => $q->where('consignment_documents.id', '!=', $exceptDocumentId))
            ->when($productIds !== null, fn ($q) => $q->whereIn('consignment_document_items.product_id', $productIds))
            ->groupBy('consignment_document_items.product_id')
            ->selectRaw('consignment_document_items.product_id, SUM(consignment_document_items.quantity) as qty')
            ->pluck('qty', 'product_id');

        $result = [];
        foreach ($stocks->keys()->merge($orders->keys())->merge($titip->keys())->unique() as $productId) {
            $result[(int) $productId] = max(
                0,
                (int) ($stocks[$productId] ?? 0) - (int) ($orders[$productId] ?? 0) - (int) ($titip[$productId] ?? 0),
            );
        }

        return $result;
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    /**
     * Kunci outlet (& kunjungan) dan pastikan user boleh bertransaksi di sana.
     *
     * @return array{0: Outlet, 1: Visit|null}
     *
     * @throws ValidationException
     */
    private function lockContext(User $by, Outlet $outlet, ?Visit $visit): array
    {
        $outlet = Outlet::query()->lockForUpdate()->findOrFail($outlet->id);

        if (! $outlet->is_active || ! $this->visits->canVisit($by, $outlet)) {
            throw ValidationException::withMessages(['outlet' => 'Outlet tidak aktif atau di luar area Anda.']);
        }

        if ($visit !== null) {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($visit->user_id !== $by->id || $visit->outlet_id !== $outlet->id) {
                throw ValidationException::withMessages(['visit' => 'Kunjungan tidak sesuai dengan outlet ini.']);
            }
            if (! $visit->isRunning()) {
                throw ValidationException::withMessages(['visit' => 'Kunjungan ini sudah tidak berjalan.']);
            }
        }

        return [$outlet, $visit];
    }

    /**
     * Kunci stok konsinyasi outlet untuk produk yang diminta dan cek qty <= tersedia.
     *
     * @param  array<int, int>  $items  [product_id => qty]
     * @return Collection<int, ConsignmentStock> keyBy product_id
     *
     * @throws ValidationException
     */
    private function lockOutletStocks(Outlet $outlet, array $items): Collection
    {
        $stocks = ConsignmentStock::query()->forOutlet($outlet->id)
            ->whereIn('product_id', array_keys($items))
            ->orderBy('id')
            ->lockForUpdate()
            ->with('product:id,name,deleted_at')
            ->get()
            ->keyBy('product_id');

        $available = $this->availableStocks($outlet);

        foreach ($items as $productId => $qty) {
            $left = $available[$productId] ?? 0;
            if (! $stocks->has($productId) || $left < 1) {
                throw ValidationException::withMessages(["items.{$productId}" => 'Produk ini tidak ada di stok konsinyasi outlet.']);
            }
            if ($qty > $left) {
                $name = $stocks[$productId]->product?->name ?? 'produk';
                throw ValidationException::withMessages([
                    "items.{$productId}" => "Sisa {$name} di outlet tidak cukup (tersedia {$left}, diminta {$qty}).",
                ]);
            }
        }

        return $stocks;
    }

    /** @param  array<string, mixed>  $extra */
    private function newDocument(ConsignmentDocumentType $type, User $by, Outlet $outlet, ?Visit $visit, array $extra = []): ConsignmentDocument
    {
        $date = CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->toDateString();

        return ConsignmentDocument::create([
            'number' => ConsignmentDocument::nextNumber($type, $date),
            'type' => $type,
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'visit_id' => $visit?->id,
            'created_by' => $by->id,
            'document_date' => $date,
            'status' => ConsignmentStatus::MenungguValidasi,
        ] + $extra);
    }

    /** Tambah satu item dokumen, kembalikan total barisnya. */
    private function addItem(ConsignmentDocument $document, int $productId, int $qty, int $price, ?ConsignmentCondition $condition = null): int
    {
        $line = $qty * $price;

        ConsignmentDocumentItem::create([
            'document_id' => $document->id,
            'product_id' => $productId,
            'quantity' => $qty,
            'unit_price' => $price,
            'line_total' => $line,
            'condition' => $condition,
        ]);

        return $line;
    }

    /** Titip tervalidasi: potong stok area per item, tambah stok konsinyasi outlet. */
    private function applyTitip(ConsignmentDocument $document, User $by): void
    {
        foreach ($document->items as $item) {
            try {
                $this->stock->apply(
                    $item->product,
                    $document->area,
                    -$item->quantity,
                    StockMovementType::KonsinyasiTitip,
                    "Titip konsinyasi {$document->number}",
                    $document,
                    $by,
                );
            } catch (InsufficientStockException $e) {
                throw ValidationException::withMessages([
                    'stock' => "Stok {$item->product->name} tidak cukup (tersedia {$e->available}, diminta {$item->quantity}).",
                ]);
            }
        }

        foreach ($document->items as $item) {
            $stock = ConsignmentStock::query()
                ->where('outlet_id', $document->outlet_id)
                ->where('product_id', $item->product_id)
                ->lockForUpdate()
                ->first();

            if ($stock) {
                $stock->quantity = (int) $stock->quantity + $item->quantity;
                $stock->unit_price = $item->unit_price;
                $stock->last_titip_at = now();
                $stock->save();
            } else {
                ConsignmentStock::create([
                    'outlet_id' => $document->outlet_id,
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'last_titip_at' => now(),
                ]);
            }
        }
    }

    /**
     * Lapor/retur tervalidasi: kurangi stok konsinyasi outlet. Retur kondisi baik kembali
     * ke stok area (konsinyasi_kembali, reference = dokumen); rusak tidak kembali.
     *
     * Lapor dengan nominal > 0: pembayaran dicatat ke consignment_payments (sinkron dengan Kasir).
     * Nominal 0: tidak ada pembayaran; seluruh total menjadi piutang yang dilunasi lewat Kasir.
     */
    private function applyOutletOut(ConsignmentDocument $document, User $by, bool $isRetur): void
    {
        foreach ($document->items as $item) {
            $stock = ConsignmentStock::query()
                ->where('outlet_id', $document->outlet_id)
                ->where('product_id', $item->product_id)
                ->lockForUpdate()
                ->first();

            $left = (int) ($stock?->quantity ?? 0);
            if ($stock === null || $left < $item->quantity) {
                throw ValidationException::withMessages([
                    'stock' => "Sisa {$item->product?->name} di outlet tidak cukup (tersedia {$left}, diminta {$item->quantity}).",
                ]);
            }

            $stock->quantity = $left - $item->quantity;
            $stock->save();

            if ($isRetur && $item->condition === ConsignmentCondition::Baik) {
                $this->stock->apply(
                    $item->product,
                    $document->area,
                    $item->quantity,
                    StockMovementType::KonsinyasiKembali,
                    "Retur konsinyasi {$document->number}",
                    $document,
                    $by,
                );
            }
        }

        $amount = (int) $document->payment_amount;
        if (! $isRetur && $amount > 0) {
            if ($document->paid_at === null || $document->payment_proof_path === null) {
                throw ValidationException::withMessages([
                    'payment' => 'Tanggal dan bukti pembayaran wajib ada bila nominal pembayaran lebih dari 0.',
                ]);
            }
            if ($amount > (int) $document->total) {
                throw ValidationException::withMessages([
                    'payment' => 'Nominal pembayaran melebihi total terjual ('.ConsignmentDocument::rupiah((int) $document->total).').',
                ]);
            }

            // Nominal <= sisa tagihan: tagihan yang masih boleh dibayar SEBELUM dokumen ini
            // (sudah dikurangi pembayaran menunggu validasi) + total dokumen ini (belum masuk ledger).
            $outstanding = $this->outstanding($document->outlet) + (int) $document->total;
            if ($amount > $outstanding) {
                throw ValidationException::withMessages([
                    'payment' => 'Nominal pembayaran melebihi sisa tagihan ('.ConsignmentDocument::rupiah($outstanding).').',
                ]);
            }

            // Create payment record using same method as Kasir to ensure consistency
            $paymentDate = $document->paid_at instanceof \DateTimeInterface 
                ? CarbonImmutable::instance($document->paid_at)->format('Y-m-d')
                : $document->paid_at;

            ConsignmentPayment::create([
                'number' => ConsignmentPayment::nextNumber($paymentDate),
                'outlet_id' => $document->outlet_id,
                'area_id' => $document->area_id,
                'visit_id' => $document->visit_id,
                'created_by' => $document->created_by,
                'amount' => $document->payment_amount,
                'paid_at' => $paymentDate,
                'method' => ConsignmentPaymentMethod::Tunai,
                'proof_path' => $document->payment_proof_path,
                'notes' => $document->payment_notes,
                'status' => ConsignmentStatus::Tervalidasi,
                'validated_by' => $by->id,
                'validated_at' => now(),
            ]);
        }
    }

    private function storeProof(UploadedFile $proof, User $by): string
    {
        $ext = strtolower($proof->guessExtension() ?: $proof->getClientOriginalExtension() ?: 'jpg');
        $dir = 'consignment-payments/'.now()->format('Y/m').'/'.$by->id;

        return Storage::disk(self::disk())->putFileAs($dir, $proof, 'proof-'.Str::uuid().'.'.$ext);
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return array<int, int>
     */
    private function normalizeItems(array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Pilih minimal satu produk.']);
        }

        $clean = [];
        foreach ($items as $productId => $qty) {
            if (! ctype_digit((string) $productId) || ! is_scalar($qty) || filter_var($qty, FILTER_VALIDATE_INT) === false || (int) $qty < 1) {
                throw ValidationException::withMessages(["items.{$productId}" => 'Jumlah minimal 1.']);
            }
            $clean[(int) $productId] = (int) $qty;
        }

        return $clean;
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return array<int, array{qty: int, condition: ConsignmentCondition}>
     */
    private function normalizeReturItems(array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Pilih minimal satu produk.']);
        }

        $clean = [];
        foreach ($items as $productId => $line) {
            $qty = is_array($line) ? ($line['qty'] ?? null) : null;
            $condition = is_array($line) && is_string($line['condition'] ?? null) ? ConsignmentCondition::tryFrom($line['condition']) : null;

            if (! ctype_digit((string) $productId) || ! is_scalar($qty) || filter_var($qty, FILTER_VALIDATE_INT) === false || (int) $qty < 1) {
                throw ValidationException::withMessages(["items.{$productId}" => 'Jumlah minimal 1.']);
            }
            if ($condition === null) {
                throw ValidationException::withMessages(["items.{$productId}" => 'Pilih kondisi barang (baik/rusak).']);
            }

            $clean[(int) $productId] = ['qty' => (int) $qty, 'condition' => $condition];
        }

        return $clean;
    }

    /**
     * Tutup dokumen/pembayaran yang masih menunggu validasi (tolak/batal).
     *
     * @template T of ConsignmentDocument|ConsignmentPayment
     *
     * @param  T  $model
     * @param  array<string, mixed>  $changes
     * @return T
     */
    private function closePending(Model $model, string $key, string $message, array $changes): Model
    {
        return DB::transaction(function () use ($model, $key, $message, $changes) {
            $model = $model::query()->lockForUpdate()->findOrFail($model->getKey());

            if ($model->status !== ConsignmentStatus::MenungguValidasi) {
                throw ValidationException::withMessages([$key => $message]);
            }

            $model->update($changes);

            return $model;
        });
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
