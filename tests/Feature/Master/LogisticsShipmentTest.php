<?php

namespace Tests\Feature\Master;

use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Services\ConsignmentService;
use App\Services\OrderService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Laporan Logistik Master: bagian "Pengiriman ke outlet" (order terverifikasi & titip konsinyasi). */
class LogisticsShipmentTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_shipments_list_orders_and_titip_per_document(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $area->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $outlet = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $area->id]);
        $teh = Product::factory()->create();
        $kopi = Product::factory()->create();
        app(StockService::class)->apply($teh, $area, 50, StockMovementType::StokMasuk);
        app(StockService::class)->apply($kopi, $area, 50, StockMovementType::StokMasuk);

        // ASM: order & titip langsung terverifikasi -> stok keluar.
        $order = app(OrderService::class)->create($asm, $outlet, [$teh->id => 5, $kopi->id => 3]);
        $titip = app(ConsignmentService::class)->createTitip($asm, $outlet, [$teh->id => 4]);

        $this->actingAs(User::factory()->master()->create())
            ->get(route('master.logistics-report.index', ['periode' => 'bulan_ini']))
            ->assertOk()
            ->assertSee('Pengiriman ke outlet')
            ->assertSee($order->number)
            ->assertSee($titip->number)
            ->assertSee('Toko Makmur Jaya')
            ->assertSee('Order')
            ->assertSee('Titip konsinyasi');
    }
}
