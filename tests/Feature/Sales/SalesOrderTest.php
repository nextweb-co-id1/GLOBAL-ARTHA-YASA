<?php

namespace Tests\Feature\Sales;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\OutletOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\VisitResult;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Visit;
use App\Services\OrderService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Order (Sales): order manual, Take Order, menunggu verifikasi ASM, batal, akses.
 * "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class SalesOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private User $asm;

    private Area $kota;

    private Outlet $outlet;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->sales = User::factory()->withArea($this->kota)->create(['name' => 'Budi Sales', 'asm_id' => $this->asm->id]);
        $this->outlet = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id]);
        $this->teh = Product::factory()->create(['name' => 'Teh Botol', 'selling_price' => 48000]);
        app(StockService::class)->apply($this->teh, $this->kota, 10, StockMovementType::StokMasuk);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function store(array $items, ?Outlet $outlet = null, array $extra = [], ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->sales)
            ->from(route('sales.orders.create.form', $outlet))
            ->post(route('sales.orders.store', $outlet), ['items' => $items] + $extra);
    }

    private function stockQty(): int
    {
        return (int) ProductStock::where('product_id', $this->teh->id)->where('area_id', $this->kota->id)->value('quantity');
    }

    public function test_sales_order_waits_for_asm_verification_and_stock_is_cut_on_verify(): void
    {
        $this->actingAs($this->sales)->get(route('sales.orders.create'))->assertOk()->assertSee('Toko Makmur Jaya', false);
        $this->actingAs($this->sales)->get(route('sales.orders.create.form', $this->outlet))
            ->assertOk()->assertSee('Teh Botol', false)->assertSee('Simpan Order')
            ->assertSee('menunggu verifikasi ASM')->assertDontSee('Order dari kunjungan');

        $response = $this->store([$this->teh->id => 3], extra: ['notes' => 'Kirim pagi']);

        $order = Order::sole();
        $response->assertRedirect(route('sales.orders.show', $order))
            ->assertSessionHas('success', 'Order SO-20261120-0001 berhasil dibuat dan menunggu verifikasi ASM.');

        $this->assertSame(OrderStatus::MenungguVerifikasi, $order->status);
        $this->assertSame(OrderSource::Manual, $order->source);
        $this->assertSame($this->sales->id, $order->created_by);
        $this->assertNull($order->verified_by);
        $this->assertSame(144000, $order->total);
        $this->assertSame(10, $this->stockQty(), 'Stok belum dipotong sebelum verifikasi.');
        $this->assertNotSame(OutletOrderStatus::Noo, $this->outlet->refresh()->order_status);

        // Stok tersedia di form berkurang karena order menunggu.
        $this->assertSame(7, app(OrderService::class)->availableStock($this->kota->id)[$this->teh->id]);

        $this->actingAs($this->sales)->get(route('sales.orders.show', $order))
            ->assertOk()->assertSee('SO-20261120-0001')->assertSee('Menunggu verifikasi ASM')
            ->assertSee('Rp 144.000')->assertSee('Batalkan order');
        $this->actingAs($this->sales)->get(route('sales.orders.index'))
            ->assertOk()->assertSee('SO-20261120-0001')->assertSee('Rp 144.000');

        // ASM memverifikasi (Rekap Order) -> stok dipotong, outlet jadi NOO.
        app(OrderService::class)->verify($order, $this->asm);

        $this->assertSame(7, $this->stockQty());
        $this->assertSame(OutletOrderStatus::Noo, $this->outlet->refresh()->order_status);
        $this->actingAs($this->sales)->get(route('sales.orders.show', $order))
            ->assertOk()->assertSee('Terverifikasi')->assertDontSee('Menunggu verifikasi ASM')
            ->assertDontSee('Batalkan order');
        $this->actingAs($this->sales)->get(route('sales.orders.index', ['status' => 'terverifikasi']))
            ->assertOk()->assertSee('SO-20261120-0001');
    }

    public function test_take_order_links_running_visit_and_sets_result(): void
    {
        $visit = Visit::factory()->create(['user_id' => $this->sales->id, 'outlet_id' => $this->outlet->id]);

        $this->actingAs($this->sales)->get(route('sales.visits.take-order', $visit))
            ->assertRedirect(route('sales.orders.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]));
        $this->actingAs($this->sales)->get(route('sales.orders.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]))
            ->assertOk()->assertSee('Order dari kunjungan 10.00');

        $this->store([$this->teh->id => 2], extra: ['visit_id' => $visit->id])->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertSame([OrderSource::Kunjungan, $visit->id], [$order->source, $order->visit_id]);
        $this->assertSame(OrderStatus::MenungguVerifikasi, $order->status);
        $this->assertSame(VisitResult::AdaOrder, $visit->refresh()->result);
        $this->actingAs($this->sales)->get(route('sales.orders.show', $order))->assertOk()->assertSee('Kunjungan 10.00');

        // Kunjungan selesai / milik orang lain.
        $visit->update(['status' => 'selesai', 'check_out_at' => now()]);
        $this->actingAs($this->sales)->get(route('sales.visits.take-order', $visit))
            ->assertRedirect()->assertSessionHas('error', 'Kunjungan ini sudah tidak berjalan.');
        $this->store([$this->teh->id => 1], extra: ['visit_id' => $visit->id])->assertSessionHasErrors('visit');

        $other = Visit::factory()->create(['outlet_id' => $this->outlet->id]);
        $this->actingAs($this->sales)->get(route('sales.visits.take-order', $other))->assertNotFound();
        $this->store([$this->teh->id => 1], extra: ['visit_id' => $other->id])->assertNotFound();
        $this->assertSame(1, Order::count());
    }

    public function test_quantity_above_available_stock_is_rejected(): void
    {
        $this->store([$this->teh->id => 11])->assertSessionHasErrors("items.{$this->teh->id}");
        $this->store([$this->teh->id => 0])->assertSessionHasErrors("items.{$this->teh->id}");
        $this->store([])->assertSessionHasErrors('items');

        // Order lain yang masih menunggu mengurangi stok tersedia.
        $this->store([$this->teh->id => 8])->assertSessionHasNoErrors();
        $this->store([$this->teh->id => 3])->assertSessionHasErrors("items.{$this->teh->id}");

        $this->assertSame(1, Order::count());
        $this->assertSame(10, $this->stockQty());
    }

    public function test_cancel_only_own_pending_order(): void
    {
        $this->store([$this->teh->id => 1]);
        $pending = Order::sole();

        $this->actingAs($this->sales)->post(route('sales.orders.cancel', $pending), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->sales)->post(route('sales.orders.cancel', $pending), ['reason' => 'Outlet batal'])
            ->assertRedirect(route('sales.orders.show', $pending))
            ->assertSessionHas('success', "Order {$pending->number} dibatalkan.");
        $this->assertSame([OrderStatus::Dibatalkan, 'Outlet batal'], [$pending->refresh()->status, $pending->cancel_reason]);
        $this->assertSame(10, $this->stockQty());

        // Order yang sudah diverifikasi ASM tidak bisa dibatalkan.
        $this->store([$this->teh->id => 2]);
        $verified = Order::latest('id')->first();
        app(OrderService::class)->verify($verified, $this->asm);

        $this->actingAs($this->sales)->post(route('sales.orders.cancel', $verified), ['reason' => 'Batal'])->assertSessionHasErrors('order');
        $this->assertSame(OrderStatus::Terverifikasi, $verified->refresh()->status);
        $this->assertSame(8, $this->stockQty());
    }

    public function test_outlet_outside_area_is_404(): void
    {
        $outside = Outlet::factory()->create(['area_id' => Area::factory()->create()->id]);
        $inactive = Outlet::factory()->create(['area_id' => $this->kota->id, 'is_active' => false]);

        $this->actingAs($this->sales)->get(route('sales.orders.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false)->assertDontSee($outside->name, false);

        foreach ([$outside, $inactive] as $outlet) {
            $this->actingAs($this->sales)->get(route('sales.orders.create.form', $outlet))->assertNotFound();
            $this->store([$this->teh->id => 1], $outlet)->assertNotFound();
        }
        $this->assertSame(0, Order::count());
    }

    public function test_sales_without_area_cannot_pick_outlet(): void
    {
        $noArea = User::factory()->create(['area_id' => null]);

        $this->actingAs($noArea)->get(route('sales.orders.create'))
            ->assertRedirect(route('sales.orders.index'))->assertSessionHas('error');
        $this->actingAs($noArea)->get(route('sales.orders.create.form', $this->outlet))->assertNotFound();
        $this->store([$this->teh->id => 1], as: $noArea)->assertNotFound();
    }

    public function test_other_sales_cannot_see_my_order(): void
    {
        $this->store([$this->teh->id => 1]);
        $order = Order::sole();

        $other = User::factory()->withArea($this->kota)->create();
        $this->actingAs($other)->get(route('sales.orders.show', $order))->assertNotFound();
        $this->actingAs($other)->post(route('sales.orders.cancel', $order), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($other)->get(route('sales.orders.index'))->assertOk()->assertDontSee($order->number);
        $this->assertSame(OrderStatus::MenungguVerifikasi, $order->refresh()->status);
    }

    public function test_other_roles_forbidden(): void
    {
        foreach ([User::factory()->master()->create(), $this->asm, User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('sales.orders.index'))->assertForbidden();
            $this->actingAs($user)->get(route('sales.orders.create'))->assertForbidden();
            $this->store([$this->teh->id => 1], as: $user)->assertForbidden();
        }
        $this->assertSame(0, Order::count());
    }
}
