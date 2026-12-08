<?php

namespace Tests\Feature\Master;

use App\Enums\StockMovementType;
use App\Exports\OrderItemsExport;
use App\Exports\OrdersExport;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Services\MasterDashboardService;
use App\Services\OrderService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Data order di halaman yang sudah ada (LANGKAH 2): dashboard master & ASM, detail order master,
 * detail outlet & produk, Laporan Logistik, Export Lap. Order. Hanya order TERVERIFIKASI yang
 * dihitung sebagai omzet. "Hari ini" = 14 Nov 2026 WIB.
 *
 * Skenario (area Kota, periode 1–14 Nov):
 *   o1 Toko A1, Budi (sales): kopi 10 x 10.000 = 100.000, terverifikasi 5 Nov
 *   o2 Toko A2, Asep (ASM):   teh 5 x 20.000 + kopi 2 x 10.000 = 120.000, terverifikasi 6 Nov
 *   o3/o4/o5 Toko A1, Budi: menunggu / ditolak / dibatalkan (tidak dihitung)
 *   prev (Kota) 20 Okt: kopi 8 = 80.000 terverifikasi (periode sebelumnya)
 *   later 20 Nov (di luar periode). Area Lain: 20.000 (8 Nov) & 40.000 (25 Okt).
 */
class OrderReportingTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = ['periode' => 'custom', 'dari' => '2026-11-01', 'sampai' => '2026-11-14'];

    private int $seq = 0;

    private Area $kota;

    private Area $lain;

    private User $budi;

    private User $asep;

    private User $citra;

    private Outlet $a1;

    private Outlet $a2;

    private Outlet $b1;

    private Product $kopi;

    private Product $teh;

    /** @var array<string, Order> */
    private array $o = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-14 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-14 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->lain = Area::factory()->create(['name' => 'Jombang']);
        $this->budi = User::factory()->withArea($this->kota)->create(['name' => 'Budi']);
        $this->citra = User::factory()->withArea($this->lain)->create(['name' => 'Citra']);
        $this->asep = User::factory()->asm()->create(['name' => 'Asep', 'area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asep->id, 'area_id' => $this->kota->id, 'start_date' => '2026-10-01', 'end_date' => null]);

        $this->a1 = Outlet::factory()->create(['name' => 'Toko A1', 'area_id' => $this->kota->id]);
        $this->a2 = Outlet::factory()->create(['name' => 'Toko A2', 'area_id' => $this->kota->id]);
        $this->b1 = Outlet::factory()->create(['name' => 'Toko B1', 'area_id' => $this->lain->id]);
        $this->kopi = Product::factory()->create(['name' => 'Kopi Bubuk', 'selling_price' => 10_000]);
        $this->teh = Product::factory()->create(['name' => 'Teh Celup', 'selling_price' => 20_000]);

        $this->o['o1'] = $this->order($this->a1, $this->budi, [[$this->kopi, 10]], '2026-11-05');
        $this->o['o2'] = $this->order($this->a2, $this->asep, [[$this->teh, 5], [$this->kopi, 2]], '2026-11-06');
        $this->o['o3'] = $this->order($this->a1, $this->budi, [[$this->kopi, 100]], '2026-11-07', 'menunggu_verifikasi');
        $this->o['o4'] = $this->order($this->a1, $this->budi, [[$this->kopi, 200]], '2026-11-07', 'ditolak');
        $this->o['o5'] = $this->order($this->a1, $this->budi, [[$this->teh, 150]], '2026-11-08', 'dibatalkan');
        $this->o['prev'] = $this->order($this->a1, $this->budi, [[$this->kopi, 8]], '2026-10-20');
        $this->o['later'] = $this->order($this->a1, $this->budi, [[$this->kopi, 1]], '2026-11-20');
        $this->o['b'] = $this->order($this->b1, $this->citra, [[$this->teh, 1]], '2026-11-08');
        $this->o['bPrev'] = $this->order($this->b1, $this->citra, [[$this->teh, 2]], '2026-10-25');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** @param  list<array{0: Product, 1: int}>  $items */
    private function order(Outlet $outlet, User $by, array $items, string $date, string $status = 'terverifikasi'): Order
    {
        $total = array_sum(array_map(fn ($i) => $i[1] * $i[0]->selling_price, $items));
        $order = Order::create([
            'number' => 'SO-'.str_replace('-', '', $date).'-'.str_pad((string) ++$this->seq, 4, '0', STR_PAD_LEFT),
            'outlet_id' => $outlet->id, 'area_id' => $outlet->area_id, 'created_by' => $by->id,
            'source' => 'manual', 'order_date' => $date, 'status' => $status,
            'subtotal' => $total, 'total' => $total,
            'verified_by' => $status === 'terverifikasi' ? $this->asep->id : null,
            'verified_at' => $status === 'terverifikasi' ? Carbon::parse($date.' 11:00', 'Asia/Jakarta') : null,
        ]);
        foreach ($items as [$product, $qty]) {
            OrderItem::create([
                'order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $qty, 'unit' => 'Dus',
                'unit_price' => $product->selling_price, 'line_total' => $qty * $product->selling_price,
            ]);
        }

        return $order;
    }

    /** @param  int|list<int>|null  $areas */
    private function summary(int|array|null $areas): array
    {
        return app(MasterDashboardService::class)->summary(
            Carbon::parse('2026-11-01', 'Asia/Jakarta'), Carbon::parse('2026-11-14', 'Asia/Jakarta'), $areas,
        );
    }

    private function master(): User
    {
        return User::factory()->master()->create();
    }

    // ---------------------------------------------------------------------
    // Dashboard
    // ---------------------------------------------------------------------

    public function test_dashboard_counts_only_verified_orders_in_period_and_area(): void
    {
        $data = $this->summary($this->kota->id);

        $this->assertSame(220_000, $data['total_omzet']);
        $this->assertSame(['percent' => 175, 'text' => '+175% dari periode sebelumnya', 'class' => 'text-emerald-700 dark:text-emerald-400'], $data['omzet_change']);

        $this->assertSame(['Kopi Bubuk', 'Teh Celup'], array_column($data['omzet_per_sku'], 'name'));
        $this->assertSame([120_000, 100_000], array_column($data['omzet_per_sku'], 'omzet'));

        $this->assertSame(['Kopi Bubuk', 'Teh Celup'], array_column($data['top_products'], 'name'));
        $this->assertSame([12, 5], array_column($data['top_products'], 'quantity'));
        $this->assertSame(['Naik', '+50%'], [$data['top_products'][0]['trend']['label'], $data['top_products'][0]['trend']['text']]); // 8 -> 12

        $this->assertSame('omzet', $data['sales_ranking']['basis']);
        $this->assertSame(['Asep', 'Budi'], array_column($data['sales_ranking']['rows'], 'name'));
        $this->assertSame([120_000, 100_000], array_column($data['sales_ranking']['rows'], 'omzet'));
        $this->assertSame(['ASM', null], array_column($data['sales_ranking']['rows'], 'role'));

        $this->assertSame('omzet', $data['outlet_ranking']['basis']);
        $this->assertSame(['Toko A2', 'Toko A1'], array_column($data['outlet_ranking']['rows'], 'name'));
        $this->assertSame([1, 1], array_column($data['outlet_ranking']['rows'], 'order_count'), 'hanya order terverifikasi di periode');

        // Tanpa data konsinyasi: nol.
        $this->assertSame(0, $data['total_consignments']);
        $this->assertSame(0, $data['consignments_paid']);

        // Semua area: + area Lain 20.000; periode sebelumnya 80.000 + 40.000.
        $all = $this->summary(null);
        $this->assertSame(240_000, $all['total_omzet']);
        $this->assertSame(100, $all['omzet_change']['percent']);
        $this->assertSame(['Toko A2', 'Toko A1', 'Toko B1'], array_column($all['outlet_ranking']['rows'], 'name'));
    }

    public function test_omzet_change_down_and_without_comparison(): void
    {
        // Area Lain: 20.000 vs 40.000 -> -50%.
        $this->assertSame(['percent' => -50, 'text' => '-50% dari periode sebelumnya', 'class' => 'text-red-700 dark:text-red-400'],
            $this->summary($this->lain->id)['omzet_change']);

        $this->assertNull(MasterDashboardService::change(50_000, 0)['percent']);
        $this->assertSame('text-slate-500 dark:text-slate-400', MasterDashboardService::change(50_000, 0)['class']);
        $this->assertSame('0% dari periode sebelumnya', MasterDashboardService::change(100, 100)['text']);
        $this->assertSame('+33% dari periode sebelumnya', MasterDashboardService::change(400, 300)['text']);
    }

    public function test_master_dashboard_links_products_and_outlets_but_asm_does_not(): void
    {
        $query = self::RANGE + ['area' => $this->kota->id];

        $this->actingAs($this->master())->get(route('master.dashboard', $query))->assertOk()
            ->assertSee('+175% dari periode sebelumnya')
            ->assertSee('Berdasarkan omzet')
            ->assertSee('href="'.route('master.products.show', $this->kopi).'"', false)
            ->assertSee('href="'.route('master.outlets.show', $this->a2).'"', false)
            ->assertDontSee('Tersedia setelah modul order berjalan')
            ->assertDontSee('Tersedia setelah modul konsinyasi berjalan');

        $this->actingAs($this->asep)->get(route('asm.dashboard', $query))->assertOk()
            ->assertSee('+175% dari periode sebelumnya')
            ->assertSee('Kopi Bubuk')
            ->assertDontSee(route('master.products.show', $this->kopi))
            ->assertDontSee(route('master.outlets.show', $this->a2));
    }

    // ---------------------------------------------------------------------
    // Detail order master, outlet, produk
    // ---------------------------------------------------------------------

    public function test_master_can_open_order_detail_and_asm_outside_area_cannot(): void
    {
        $this->actingAs($this->master())->get(route('master.orders.show', $this->o['o2']))->assertOk()
            ->assertSee($this->o['o2']->number)
            ->assertSee('Teh Celup')
            ->assertSee('Rp 120.000')
            ->assertSee('Asep (ASM)')
            ->assertSee('href="'.route('master.outlets.show', $this->a2).'"', false)
            ->assertDontSee('Batalkan order');
        $this->actingAs($this->master())->get(route('master.orders.show', $this->o['o3']))->assertOk()->assertSee('Menunggu verifikasi')->assertDontSee('Batalkan order');

        $asmLain = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $asmLain->id, 'area_id' => $this->lain->id, 'start_date' => '2026-10-01', 'end_date' => null]);
        $this->actingAs($asmLain)->get(route('asm.orders.show', $this->o['o1']))->assertNotFound();
        $this->actingAs($asmLain)->get(route('master.orders.show', $this->o['o1']))->assertForbidden();
    }

    public function test_outlet_detail_lists_recent_orders_and_30_day_omzet(): void
    {
        $response = $this->actingAs($this->master())->get(route('master.outlets.show', $this->a1))->assertOk();

        foreach (['o1', 'o3', 'o4', 'o5', 'prev', 'later'] as $key) {
            $response->assertSee($this->o[$key]->number);
            $response->assertSee('href="'.route('master.orders.show', $this->o[$key]).'"', false);
        }
        $response->assertDontSee($this->o['o2']->number) // outlet lain
            ->assertSee('Menunggu verifikasi')->assertSee('Ditolak')->assertSee('Dibatalkan')
            // 30 hari (15 Okt–14 Nov), terverifikasi: o1 100.000 + prev 80.000.
            ->assertSee('Rp 180.000')
            ->assertSeeInOrder([$this->o['later']->number, $this->o['o5']->number, $this->o['o1']->number, $this->o['prev']->number]);
    }

    public function test_product_pages_show_trend_and_recent_verified_orders(): void
    {
        $master = $this->master();

        $response = $this->actingAs($master)->get(route('master.products.show', $this->kopi))->assertOk()
            ->assertSee('Order terbaru')
            ->assertDontSee('Data tren muncul setelah ada order terverifikasi.');
        foreach (['o1', 'o2', 'prev'] as $key) {
            $response->assertSee($this->o[$key]->number);
        }
        $response->assertDontSee($this->o['o3']->number)->assertDontSee($this->o['o4']->number);
        // 30 hari (16 Okt–14 Nov), terverifikasi: 10 + 2 + 8 (order 20 Nov di luar jendela).
        $this->assertSame(20, $response->viewData('trend')['current']);

        $index = $this->actingAs($master)->get(route('master.products.index', ['sort' => 'best']))->assertOk();
        $this->assertSame('best', $index->viewData('filters')['sort']);
        $this->assertSame(['Kopi Bubuk', 'Teh Celup'], collect($index->viewData('products')->items())->pluck('name')->all());
    }

    public function test_logistics_history_links_order_movements(): void
    {
        // o3 (menunggu, 100) memesan stok: tersedia 150 - 100 = 50.
        app(StockService::class)->apply($this->kopi, $this->kota, 150, StockMovementType::StokMasuk);
        $order = app(OrderService::class)->create($this->asep, $this->a1, [$this->kopi->id => 3]);

        $this->actingAs($this->master())->get(route('master.logistics-report.index'))->assertOk()
            ->assertSee('href="'.route('master.orders.show', $order).'"', false)
            ->assertSee($order->number);
    }

    // ---------------------------------------------------------------------
    // Export Lap. Order
    // ---------------------------------------------------------------------

    public function test_report_page_lists_order_receivable_and_consignment_reports(): void
    {
        $this->actingAs($this->master())->get(route('master.reports.index'))->assertOk()
            ->assertSee('Lap. Order')->assertSee('Per order')->assertSee('Per item')
            ->assertSee('Lap. Piutang')->assertSee('Ringkasan per outlet')->assertSee('Detail transaksi')
            ->assertSee('Lap. Konsinyasi')->assertDontSee('Belum tersedia')
            ->assertSee(route('master.reports.receivables'), false)->assertSee(route('master.reports.consignments'), false)
            ->assertSee('<option value="terverifikasi" selected', false);

        $this->actingAs($this->asep)->get(route('master.reports.index'))->assertForbidden();
        $this->actingAs($this->asep)->get(route('master.reports.orders'))->assertForbidden();
    }

    public function test_export_per_order_with_filters(): void
    {
        Excel::fake();
        $master = $this->master();

        // Default: status terverifikasi, area Kota.
        $this->actingAs($master)->get(route('master.reports.orders', self::RANGE + ['jenis' => 'per_order', 'area' => $this->kota->id]))->assertOk();
        Excel::assertDownloaded('lap-order-per-order-2026-11-01_2026-11-14.xlsx', function (OrdersExport $export) {
            $rows = $export->query()->get();
            $this->assertSame([$this->o['o1']->number, $this->o['o2']->number], $rows->pluck('number')->all());

            $this->assertCount(15, $export->headings());
            $row = $export->map($rows[1]);
            $this->assertSame([$this->o['o2']->number, 'Kota Mojokerto', $this->a2->code, 'Toko A2', 'Belum order', 'Asep', 'ASM', 'Manual', 2, 120_000, 'Terverifikasi', 'Asep'],
                array_slice($row, 1, 12));
            $this->assertSame('Belum bayar', $row[14]);
            $this->assertSame('"Rp "#,##0', $export->columnFormats()['K']);

            return true;
        });

        // Semua status + dibuat oleh Budi.
        $this->actingAs($master)->get(route('master.reports.orders', self::RANGE + ['jenis' => 'per_order', 'status' => 'semua', 'dibuat_oleh' => $this->budi->id]))->assertOk();
        Excel::assertDownloaded('lap-order-per-order-2026-11-01_2026-11-14.xlsx', function (OrdersExport $export) {
            $this->assertSame(
                [$this->o['o1']->number, $this->o['o3']->number, $this->o['o4']->number, $this->o['o5']->number],
                $export->query()->get()->pluck('number')->all(),
            );

            return true;
        });
    }

    public function test_export_per_item_with_filters(): void
    {
        Excel::fake();

        $this->actingAs($this->master())->get(route('master.reports.orders', self::RANGE + ['jenis' => 'per_item', 'outlet' => $this->a2->id]))->assertOk();
        Excel::assertDownloaded('lap-order-per-item-2026-11-01_2026-11-14.xlsx', function (OrderItemsExport $export) {
            $rows = $export->query()->get();
            $this->assertCount(2, $rows);
            $mapped = $rows->map(fn ($item) => array_slice($export->map($item), 1))->all();
            $this->assertContains([$this->o['o2']->number, 'Kota Mojokerto', 'Toko A2', $this->teh->sku, 'Teh Celup', 'Dus', 5, 20_000, 100_000, 'Terverifikasi', 'Asep'], $mapped);
            $this->assertContains([$this->o['o2']->number, 'Kota Mojokerto', 'Toko A2', $this->kopi->sku, 'Kopi Bubuk', 'Dus', 2, 10_000, 20_000, 'Terverifikasi', 'Asep'], $mapped);
            $this->assertSame(['I' => '"Rp "#,##0', 'J' => '"Rp "#,##0'], array_intersect_key($export->columnFormats(), ['I' => 1, 'J' => 1]));

            return true;
        });

        // Status ditolak saja.
        $this->actingAs($this->master())->get(route('master.reports.orders', self::RANGE + ['jenis' => 'per_item', 'status' => 'ditolak']))->assertOk();
        Excel::assertDownloaded('lap-order-per-item-2026-11-01_2026-11-14.xlsx', function (OrderItemsExport $export) {
            $this->assertSame([$this->o['o4']->id], $export->query()->get()->pluck('order_id')->all());

            return true;
        });
    }
}
