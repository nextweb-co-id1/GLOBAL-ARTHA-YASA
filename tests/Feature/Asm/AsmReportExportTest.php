<?php

namespace Tests\Feature\Asm;

use App\Exports\ConsignmentItemsExport;
use App\Exports\ConsignmentStocksExport;
use App\Exports\OrdersExport;
use App\Exports\ReceivablesExport;
use App\Exports\TasksExport;
use App\Exports\VisitMapExport;
use App\Exports\VisitsExport;
use App\Exports\WarehouseStocksExport;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentStock;
use App\Models\DailyTask;
use App\Models\Order;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Export Laporan Area (ASM): enam laporan + konsinyasi, selalu dibatasi area rotasi ASM.
 * ASM Asep memegang area Kota; area Jombang milik ASM lain. "Hari ini" = 20 Nov 2026 WIB.
 */
class AsmReportExportTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = ['periode' => 'custom', 'dari' => '2026-11-01', 'sampai' => '2026-11-20'];

    private Area $kota;

    private Area $lain;

    private User $asep;

    private User $budi;

    private User $citra;

    private Outlet $a1;

    private Outlet $b1;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->lain = Area::factory()->create(['name' => 'Jombang']);
        $this->asep = User::factory()->asm()->create(['name' => 'Asep', 'area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asep->id, 'area_id' => $this->kota->id, 'start_date' => '2026-10-01', 'end_date' => null]);
        $this->budi = User::factory()->withArea($this->kota)->create(['name' => 'Budi', 'asm_id' => $this->asep->id]);
        $this->citra = User::factory()->withArea($this->lain)->create(['name' => 'Citra']);
        $this->a1 = Outlet::factory()->create(['name' => 'Toko A1', 'area_id' => $this->kota->id]);
        $this->b1 = Outlet::factory()->create(['name' => 'Toko B1', 'area_id' => $this->lain->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function order(Outlet $outlet, User $by, string $date): Order
    {
        return Order::create([
            'number' => 'SO-'.str_replace('-', '', $date).'-'.str_pad((string) ++$this->seq, 4, '0', STR_PAD_LEFT),
            'outlet_id' => $outlet->id, 'area_id' => $outlet->area_id, 'created_by' => $by->id,
            'source' => 'manual', 'order_date' => $date, 'status' => 'terverifikasi',
            'subtotal' => 10_000, 'total' => 10_000,
        ]);
    }

    public function test_page_shows_all_reports_limited_to_asm_areas(): void
    {
        $this->actingAs($this->asep)->get(route('asm.reports.index'))->assertOk()
            ->assertSee('Export Laporan Area')
            ->assertSee('Lap. Tugas')->assertSee('Lap. Visit')->assertSee('Map Visit')
            ->assertSee('Lap. Order')->assertSee('Lap. Piutang')->assertSee('Lap. Stok')
            ->assertSee(route('asm.reports.tasks'), false)->assertSee(route('asm.reports.visit-map'), false)
            ->assertSee(route('asm.reports.stocks'), false)->assertSee(route('asm.reports.orders'), false)
            ->assertSee('Semua area saya')
            ->assertSee('<option value="'.$this->kota->id.'"', false)
            ->assertDontSee('<option value="'.$this->lain->id.'"', false)
            ->assertDontSee('Toko B1');
    }

    public function test_page_without_areas_shows_notice(): void
    {
        $asm = User::factory()->asm()->create(['area_id' => null]);

        $this->actingAs($asm)->get(route('asm.reports.index'))->assertOk()
            ->assertSee('Anda belum ditugaskan ke area mana pun')
            ->assertDontSee('Unduh Excel');
    }

    public function test_reports_forbidden_for_non_asm(): void
    {
        $master = User::factory()->master()->create();

        foreach (['index', 'orders', 'receivables', 'consignments', 'tasks', 'visits', 'visit-map', 'stocks'] as $name) {
            $this->actingAs($master)->get(route('asm.reports.'.$name))->assertForbidden();
            $this->actingAs($this->budi)->get(route('asm.reports.'.$name))->assertForbidden();
        }
    }

    public function test_exports_only_contain_asm_area_even_if_other_area_requested(): void
    {
        $o1 = $this->order($this->a1, $this->budi, '2026-11-05');
        $this->order($this->b1, $this->citra, '2026-11-05');
        $t1 = DailyTask::factory()->onDate('2026-11-05')->create(['outlet_id' => $this->a1->id, 'sales_id' => $this->budi->id]);
        DailyTask::factory()->onDate('2026-11-05')->create(['outlet_id' => $this->b1->id, 'sales_id' => $this->citra->id]);
        $v1 = Visit::factory()->finished()->create(['user_id' => $this->budi->id, 'outlet_id' => $this->a1->id, 'check_in_at' => Carbon::parse('2026-11-05 08:00', 'Asia/Jakarta')]);
        Visit::factory()->finished()->create(['user_id' => $this->citra->id, 'outlet_id' => $this->b1->id, 'check_in_at' => Carbon::parse('2026-11-05 08:00', 'Asia/Jakarta')]);
        $kopi = Product::factory()->create(['name' => 'Kopi Bubuk']);
        ProductStock::create(['product_id' => $kopi->id, 'area_id' => $this->kota->id, 'quantity' => 50]);
        ProductStock::create(['product_id' => $kopi->id, 'area_id' => $this->lain->id, 'quantity' => 9]);
        ConsignmentStock::create(['outlet_id' => $this->a1->id, 'product_id' => $kopi->id, 'quantity' => 3, 'unit_price' => 10_000]);
        ConsignmentStock::create(['outlet_id' => $this->b1->id, 'product_id' => $kopi->id, 'quantity' => 2, 'unit_price' => 10_000]);

        Excel::fake();

        // Semua area saya, lalu area milik ASM lain lewat URL: tetap hanya area Kota.
        foreach ([[], ['area' => $this->lain->id]] as $extra) {
            $q = self::RANGE + $extra;
            $as = $this->actingAs($this->asep);

            $as->get(route('asm.reports.orders', $q))->assertOk();
            Excel::assertDownloaded('lap-order-per-order-2026-11-01_2026-11-20.xlsx', function (OrdersExport $e) use ($o1) {
                $this->assertSame([$o1->id], $e->query()->get()->pluck('id')->all());

                return true;
            });

            $as->get(route('asm.reports.tasks', $q))->assertOk();
            Excel::assertDownloaded('lap-tugas-2026-11-01_2026-11-20.xlsx', function (TasksExport $e) use ($t1) {
                $this->assertSame([$t1->id], $e->query()->get()->pluck('id')->all());

                return true;
            });

            $as->get(route('asm.reports.visits', $q))->assertOk();
            Excel::assertDownloaded('lap-visit-2026-11-01_2026-11-20.xlsx', function (VisitsExport $e) use ($v1) {
                $this->assertSame([$v1->id], $e->query()->get()->pluck('id')->all());

                return true;
            });

            $as->get(route('asm.reports.visit-map', $q))->assertOk();
            Excel::assertDownloaded('lap-map-visit-2026-11-01_2026-11-20.xlsx', function (VisitMapExport $e) use ($v1) {
                $this->assertSame([$v1->id], $e->query()->get()->pluck('id')->all());

                return true;
            });

            $as->get(route('asm.reports.stocks', $q))->assertOk();
            Excel::assertDownloaded('lap-stok-gudang-2026-11-20.xlsx', function (WarehouseStocksExport $e) {
                $this->assertSame([[$this->kota->name, 50]], $e->query()->get()->map(fn ($r) => [$r->area_name, (int) $r->stock_qty])->all());

                return true;
            });

            $as->get(route('asm.reports.stocks', $q + ['jenis' => 'konsinyasi']))->assertOk();
            Excel::assertDownloaded('lap-stok-konsinyasi-2026-11-20.xlsx', function (ConsignmentStocksExport $e) {
                $this->assertSame([$this->a1->id], $e->query()->get()->pluck('outlet_id')->all());

                return true;
            });

            $as->get(route('asm.reports.consignments', $q))->assertOk();
            Excel::assertDownloaded('lap-konsinyasi-2026-11-01_2026-11-20.xlsx', fn (ConsignmentItemsExport $e) => $e->query()->get()->isEmpty());

            $as->get(route('asm.reports.receivables', $q))->assertOk();
            Excel::assertDownloaded('lap-piutang-ringkasan-2026-11-20.xlsx', function (ReceivablesExport $e) {
                $info = collect($e->sheets()[1]->array())->pluck(1, 0);
                $this->assertSame('Kota Mojokerto', $info['Area']);

                return true;
            });
        }
    }

    public function test_real_downloads_produce_xlsx(): void
    {
        Visit::factory()->finished()->create(['user_id' => $this->budi->id, 'outlet_id' => $this->a1->id, 'check_in_at' => Carbon::parse('2026-11-05 08:00', 'Asia/Jakarta')]);
        DailyTask::factory()->onDate('2026-11-05')->create(['outlet_id' => $this->a1->id, 'sales_id' => $this->budi->id]);
        $product = Product::factory()->create();
        ProductStock::create(['product_id' => $product->id, 'area_id' => $this->kota->id, 'quantity' => 5]);
        ConsignmentStock::create(['outlet_id' => $this->a1->id, 'product_id' => $product->id, 'quantity' => 3, 'unit_price' => 10_000, 'last_titip_at' => now()]);

        foreach ([['tasks', []], ['visits', []], ['visit-map', []], ['stocks', []], ['stocks', ['jenis' => 'konsinyasi']]] as [$name, $extra]) {
            $response = $this->actingAs($this->asep)->get(route('asm.reports.'.$name, self::RANGE + $extra));
            $response->assertOk();
            $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
        }
    }
}
