<?php

namespace Tests\Feature\Asm;

use App\Enums\ConsignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductApprovalStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentDocumentItem;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KasirTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;
    private User $sales;
    private Area $area;
    private Area $otherArea;
    private Outlet $outlet;
    private Product $product;
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup ASM dengan area
        $this->area = Area::factory()->create(['name' => 'Area ASM']);
        $this->otherArea = Area::factory()->create(['name' => 'Area Lain']);

        $this->asm = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create([
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
        ]);

        // Setup Sales di area ASM
        $this->sales = User::factory()->create(['asm_id' => $this->asm->id]);

        // Setup outlet
        $this->outlet = Outlet::factory()->create(['area_id' => $this->area->id]);

        // Setup produk dengan stok
        $this->product = Product::factory()->create([
            'approval_status' => ProductApprovalStatus::Approved,
            'is_active' => true,
            'selling_price' => 10000,
        ]);

        ProductStock::create([
            'product_id' => $this->product->id,
            'area_id' => $this->area->id,
            'quantity' => 100,
        ]);

        // Setup order terverifikasi
        $this->order = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::Terverifikasi,
            'total' => 100000,
            'paid_amount' => 0,
            'payment_status' => PaymentStatus::BelumBayar,
            'order_date' => now()->toDateString(),
        ]);

        OrderItem::factory()->create([
            'order_id' => $this->order->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 10000,
            'line_total' => 100000,
        ]);
    }

    public function test_asm_can_see_bills_in_their_area(): void
    {
        // Order di area ASM
        $response = $this->actingAs($this->asm)->get(route('asm.kasir.index'));

        $response->assertOk();
        $response->assertSeeText($this->order->number);
    }

    public function test_asm_cannot_access_bill_outside_their_area(): void
    {
        $otherOrder = Order::factory()->create([
            'area_id' => $this->otherArea->id,
            'status' => OrderStatus::Terverifikasi,
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.kasir.show', ['type' => 'order', 'id' => $otherOrder->id]));

        $response->assertNotFound();
    }

    public function test_asm_can_record_order_payment_cash(): void
    {
        Storage::fake('local');

        $response = $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 50000,
            'notes' => 'Pembayaran pertama',
        ]);

        $response->assertRedirect(route('asm.kasir.show', ['type' => 'order', 'id' => $this->order->id]));
        $response->assertSessionHas('success');

        $this->order->refresh();
        $this->assertEquals(50000, $this->order->paid_amount);
        $this->assertEquals(PaymentStatus::Sebagian, $this->order->payment_status);

        $this->assertDatabaseHas('order_payments', [
            'order_id' => $this->order->id,
            'amount' => 50000,
            'method' => 'tunai',
            'created_by' => $this->asm->id,
        ]);
    }

    public function test_asm_can_record_order_payment_transfer_with_proof(): void
    {
        Storage::fake('local');

        $proof = UploadedFile::fake()->image('bukti.jpg');

        $response = $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'transfer',
            'amount' => 100000,
            'proof' => $proof,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->order->refresh();
        $this->assertEquals(100000, $this->order->paid_amount);
        $this->assertEquals(PaymentStatus::Lunas, $this->order->payment_status);

        $payment = OrderPayment::where('order_id', $this->order->id)->first();
        $this->assertNotNull($payment->proof_path);
        Storage::disk('local')->assertExists($payment->proof_path);
    }

    public function test_payment_amount_cannot_exceed_remaining(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 150000, // Melebihi total 100000
        ]);

        $response->assertSessionHasErrors(['amount']);

        $this->order->refresh();
        $this->assertEquals(0, $this->order->paid_amount);
    }

    public function test_transfer_requires_proof(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'transfer',
            'amount' => 50000,
            // Tidak ada proof
        ]);

        $response->assertSessionHasErrors(['proof']);
    }

    public function test_partial_payment_then_full_payment_updates_status_correctly(): void
    {
        Storage::fake('local');

        // Pembayaran pertama: 40000
        $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 40000,
        ]);

        $this->order->refresh();
        $this->assertEquals(40000, $this->order->paid_amount);
        $this->assertEquals(PaymentStatus::Sebagian, $this->order->payment_status);

        // Pembayaran kedua: 60000 (total jadi 100000)
        $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 60000,
        ]);

        $this->order->refresh();
        $this->assertEquals(100000, $this->order->paid_amount);
        $this->assertEquals(PaymentStatus::Lunas, $this->order->payment_status);

        // Pembayaran ketiga harus ditolak (sudah lunas)
        $response = $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 1000,
        ]);

        $response->assertSessionHasErrors(['amount']);
    }

    public function test_payment_proof_cannot_be_accessed_by_asm_from_other_area(): void
    {
        Storage::fake('local');

        $proof = UploadedFile::fake()->image('bukti.jpg');

        $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'transfer',
            'amount' => 50000,
            'proof' => $proof,
        ]);

        $payment = OrderPayment::where('order_id', $this->order->id)->first();

        // ASM dari area lain tidak bisa akses
        $otherAsm = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create([
            'asm_id' => $otherAsm->id,
            'area_id' => $this->otherArea->id,
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
        ]);

        $response = $this->actingAs($otherAsm)->get(route('asm.kasir.payment-proof', $payment->id));

        $response->assertNotFound();
    }

    public function test_non_asm_cannot_access_kasir(): void
    {
        // Sales tidak bisa akses
        $response = $this->actingAs($this->sales)->get(route('asm.kasir.index'));
        $response->assertForbidden();

        $response = $this->actingAs($this->sales)->get(route('asm.kasir.show', ['type' => 'order', 'id' => $this->order->id]));
        $response->assertForbidden();

        // Master tidak bisa akses
        $master = User::factory()->master()->create();
        $response = $this->actingAs($master)->get(route('asm.kasir.index'));
        $response->assertForbidden();
    }

    public function test_payment_date_cannot_be_in_future(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->addDay()->toDateString(),
            'method' => 'tunai',
            'amount' => 50000,
        ]);

        $response->assertSessionHasErrors(['paid_at']);
    }

    public function test_consignment_payment_integration(): void
    {
        Storage::fake('local');

        // Setup konsinyasi
        ConsignmentStock::create([
            'outlet_id' => $this->outlet->id,
            'product_id' => $this->product->id,
            'quantity' => 10,
            'unit_price' => 10000,
        ]);

        $lapor = ConsignmentDocument::create([
            'number' => 'KSL-20261127-0001',
            'type' => 'lapor',
            'outlet_id' => $this->outlet->id,
            'area_id' => $this->area->id,
            'created_by' => $this->asm->id,
            'document_date' => now()->toDateString(),
            'status' => ConsignmentStatus::Tervalidasi,
            'total' => 50000,
        ]);

        ConsignmentDocumentItem::create([
            'document_id' => $lapor->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'unit_price' => 10000,
            'line_total' => 50000,
        ]);

        // Catat pembayaran konsinyasi
        // Tanpa Nota Lunas -> ditolak (dokumen alur: konsinyasi lunas wajib bukti pembayaran).
        $this->actingAs($this->asm)->post(route('asm.kasir.pay-consignment', $this->outlet->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 30000,
        ])->assertSessionHasErrors('proof');

        $response = $this->actingAs($this->asm)->post(route('asm.kasir.pay-consignment', $this->outlet->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 30000,
            'proof' => UploadedFile::fake()->image('nota-lunas.jpg'),
        ]);

        $response->assertRedirect(route('asm.kasir.show', ['type' => 'konsinyasi', 'id' => $this->outlet->id]));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('consignment_payments', [
            'outlet_id' => $this->outlet->id,
            'amount' => 30000,
            'status' => ConsignmentStatus::Tervalidasi,
        ]);
    }

    public function test_only_verified_orders_appear_in_kasir(): void
    {
        // Order yang belum terverifikasi tidak muncul
        $pendingOrder = Order::factory()->create([
            'created_by' => $this->sales->id,
            'area_id' => $this->area->id,
            'outlet_id' => $this->outlet->id,
            'status' => OrderStatus::MenungguVerifikasi,
            'order_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.kasir.index'));

        $response->assertOk();
        $response->assertSeeText($this->order->number); // Terverifikasi
        $response->assertDontSeeText($pendingOrder->number); // Pending
    }

    public function test_payment_generates_unique_number(): void
    {
        Storage::fake('local');

        // Pembayaran pertama
        $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 50000,
        ]);

        // Pembayaran kedua
        $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->order->id), [
            'paid_at' => now()->toDateString(),
            'method' => 'tunai',
            'amount' => 50000,
        ]);

        $payments = OrderPayment::where('order_id', $this->order->id)->get();
        $this->assertCount(2, $payments);

        // Nomor harus berbeda dan berurutan
        $this->assertNotEquals($payments[0]->number, $payments[1]->number);
        $this->assertStringStartsWith('ORP-', $payments[0]->number);
        $this->assertStringStartsWith('ORP-', $payments[1]->number);
    }
}
