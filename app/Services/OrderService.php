<?php

namespace App\Services;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\StockMovementType;
use App\Enums\VisitResult;
use App\Exceptions\InsufficientStockException;
use App\Models\ConsignmentDocumentItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SATU-SATUNYA cara membuat & mengubah status order. Dipakai ASM (Take Order / Order manual),
 * nanti juga Sales, Rekap Order (verifikasi ASM), dan Kasir.
 *
 * - create(): validasi outlet/produk/stok tersedia, snapshot harga & satuan, nomor otomatis.
 *   Pembuat ASM -> langsung verify() di transaksi yang sama; Sales -> menunggu_verifikasi.
 * - verify(): potong stok tiap item lewat StockService (tipe 'order'), catat order outlet.
 * - reject() / cancel(): hanya dari menunggu_verifikasi (stok belum dipotong).
 *
 * Stok tersedia = saldo stok area - total qty order lain yang masih menunggu_verifikasi
 * untuk produk & area yang sama (stoknya "dipesan" tetapi belum dipotong).
 */
class OrderService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly VisitService $visits,
    ) {}

    /**
     * @param  array<int|string, int|string>  $items  [product_id => qty]
     *
     * @throws ValidationException
     */
    public function create(User $by, Outlet $outlet, array $items, ?Visit $visit = null, ?string $notes = null): Order
    {
        $items = $this->normalizeItems($items);

        return DB::transaction(function () use ($by, $outlet, $items, $visit, $notes) {
            // Kunci saldo stok area PALING AWAL: di MySQL (REPEATABLE READ) snapshot transaksi dibuat pada
            // baca biasa pertama, jadi kunci harus didapat sebelumnya agar hitungan "pending" di bawah
            // melihat order/titip yang baru di-commit transaksi lain.
            $this->lockAreaStock($outlet->area_id, array_keys($items));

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

            $products = Product::query()->approved()->active()
                ->whereIn('id', array_keys($items))
                ->get()
                ->keyBy('id');

            foreach (array_keys($items) as $productId) {
                if (! $products->has($productId)) {
                    throw ValidationException::withMessages(["items.{$productId}" => 'Produk tidak tersedia atau belum disetujui.']);
                }
            }

            // Kunci saldo stok area untuk produk ini supaya dua order bersamaan tidak lolos bersama.
            $this->lockAreaStock($outlet->area_id, array_keys($items));

            $available = $this->availableStock($outlet->area_id, array_keys($items));
            foreach ($items as $productId => $qty) {
                $left = $available[$productId] ?? 0;
                if ($qty > $left) {
                    $name = $products[$productId]->name;
                    throw ValidationException::withMessages([
                        "items.{$productId}" => "Stok {$name} tidak cukup (tersedia {$left}, diminta {$qty}).",
                    ]);
                }
            }

            $orderDate = CarbonImmutable::now(Order::TIMEZONE)->toDateString();

            $order = Order::create([
                'number' => Order::nextNumber($orderDate),
                'outlet_id' => $outlet->id,
                'area_id' => $outlet->area_id,
                'visit_id' => $visit?->id,
                'created_by' => $by->id,
                'source' => $visit ? OrderSource::Kunjungan : OrderSource::Manual,
                'order_date' => $orderDate,
                'status' => OrderStatus::MenungguVerifikasi,
                'notes' => $this->clean($notes),
            ]);

            $subtotal = 0;
            foreach ($items as $productId => $qty) {
                $product = $products[$productId];
                $price = (int) $product->selling_price;
                $line = $qty * $price;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $productId,
                    'quantity' => $qty,
                    'unit' => $product->unit_label,
                    'unit_price' => $price,
                    'line_total' => $line,
                ]);

                $subtotal += $line;
            }

            $order->update(['subtotal' => $subtotal, 'total' => $subtotal]);

            // Take Order: hasil kunjungan otomatis "Ada order" (masih bisa diubah saat laporan).
            if ($visit) {
                $visit->update(['result' => VisitResult::AdaOrder]);
            }

            if ($by->isAsm()) {
                $this->verify($order, $by);
            }

            return $order->fresh(['items.product', 'outlet', 'visit']);
        });
    }

    /**
     * Verifikasi order: potong stok tiap item (gagal seluruhnya bila ada yang kurang) dan catat
     * order di outlet (belum_order -> NOO -> ROO).
     *
     * @throws ValidationException
     */
    public function verify(Order $order, User $by): Order
    {
        return DB::transaction(function () use ($order, $by) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status !== OrderStatus::MenungguVerifikasi) {
                throw ValidationException::withMessages(['order' => 'Hanya order menunggu verifikasi yang bisa diverifikasi.']);
            }

            $order->load('items.product', 'area');

            foreach ($order->items as $item) {
                try {
                    $this->stock->apply(
                        $item->product,
                        $order->area,
                        -$item->quantity,
                        StockMovementType::Order,
                        "Order {$order->number}",
                        $order,
                        $by,
                    );
                } catch (InsufficientStockException $e) {
                    throw ValidationException::withMessages([
                        'stock' => "Stok {$item->product->name} tidak cukup (tersedia {$e->available}, diminta {$item->quantity}).",
                    ]);
                }
            }

            $order->update([
                'status' => OrderStatus::Terverifikasi,
                'verified_by' => $by->id,
                'verified_at' => now(),
            ]);

            Outlet::query()->lockForUpdate()->findOrFail($order->outlet_id)->recordOrder($order->order_date);

            return $order;
        });
    }

    /** @throws ValidationException */
    public function reject(Order $order, User $by, string $note): Order
    {
        $note = $this->clean($note) ?? throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);

        return $this->closePending($order, 'ditolak', [
            'status' => OrderStatus::Ditolak,
            'verified_by' => $by->id,
            'verified_at' => now(),
            'rejection_note' => $note,
        ]);
    }

    /** @throws ValidationException */
    public function cancel(Order $order, User $by, string $reason): Order
    {
        $reason = $this->clean($reason) ?? throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);

        if ($order->created_by !== $by->id) {
            throw ValidationException::withMessages(['order' => 'Hanya pembuat order yang bisa membatalkan.']);
        }

        return $this->closePending($order, 'dibatalkan', [
            'status' => OrderStatus::Dibatalkan,
            'cancelled_by' => $by->id,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ]);
    }

    /**
     * Stok tersedia per produk di satu area: saldo - qty order menunggu_verifikasi (min 0).
     *
     * @param  list<int>|null  $productIds  null = semua produk yang punya saldo / pesanan
     * @return array<int, int> [product_id => tersedia]
     */
    public function availableStock(int $areaId, ?array $productIds = null, ?int $exceptOrderId = null): array
    {
        $stocks = ProductStock::query()->where('area_id', $areaId)
            ->when($productIds !== null, fn ($q) => $q->whereIn('product_id', $productIds))
            ->pluck('quantity', 'product_id');

        $pending = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.area_id', $areaId)
            ->where('orders.status', OrderStatus::MenungguVerifikasi->value)
            ->when($exceptOrderId !== null, fn ($q) => $q->where('orders.id', '!=', $exceptOrderId))
            ->when($productIds !== null, fn ($q) => $q->whereIn('order_items.product_id', $productIds))
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id, SUM(order_items.quantity) as qty')
            ->pluck('qty', 'product_id');

        // Titip konsinyasi yang menunggu validasi juga memesan stok area (sama dengan
        // ConsignmentService::availableAreaStock), supaya dokumen yang lolos cek tetap bisa divalidasi.
        $titip = ConsignmentDocumentItem::query()
            ->join('consignment_documents', 'consignment_documents.id', '=', 'consignment_document_items.document_id')
            ->where('consignment_documents.area_id', $areaId)
            ->where('consignment_documents.type', ConsignmentDocumentType::Titip->value)
            ->where('consignment_documents.status', ConsignmentStatus::MenungguValidasi->value)
            ->when($productIds !== null, fn ($q) => $q->whereIn('consignment_document_items.product_id', $productIds))
            ->groupBy('consignment_document_items.product_id')
            ->selectRaw('consignment_document_items.product_id, SUM(consignment_document_items.quantity) as qty')
            ->pluck('qty', 'product_id');

        $result = [];
        foreach ($stocks->keys()->merge($pending->keys())->merge($titip->keys())->unique() as $productId) {
            $result[(int) $productId] = max(
                0,
                (int) ($stocks[$productId] ?? 0) - (int) ($pending[$productId] ?? 0) - (int) ($titip[$productId] ?? 0),
            );
        }

        return $result;
    }

    /** @param  list<int>  $productIds */
    private function lockAreaStock(?int $areaId, array $productIds): void
    {
        if ($areaId === null || $productIds === []) {
            return;
        }

        ProductStock::query()->where('area_id', $areaId)
            ->whereIn('product_id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    // ------------------------------------------------------------------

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
            if (! ctype_digit((string) $productId) || filter_var($qty, FILTER_VALIDATE_INT) === false || (int) $qty < 1) {
                throw ValidationException::withMessages(["items.{$productId}" => 'Jumlah minimal 1.']);
            }
            $clean[(int) $productId] = (int) $qty;
        }

        return $clean;
    }

    /** @param  array<string, mixed>  $changes */
    private function closePending(Order $order, string $verb, array $changes): Order
    {
        return DB::transaction(function () use ($order, $verb, $changes) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status !== OrderStatus::MenungguVerifikasi) {
                throw ValidationException::withMessages(['order' => "Hanya order menunggu verifikasi yang bisa {$verb}."]);
            }

            $order->update($changes);

            return $order;
        });
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
