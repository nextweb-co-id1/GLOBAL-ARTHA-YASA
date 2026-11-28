<?php

namespace Tests\Feature\Master;

use App\Exports\ConsignmentStocksExport;
use App\Exports\TasksExport;
use App\Exports\VisitMapExport;
use App\Exports\VisitsExport;
use App\Exports\WarehouseStocksExport;
use App\Models\Area;
use App\Models\ConsignmentStock;
use App\Models\DailyTask;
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
 * Export Laporan master: Lap. Tugas, Lap. Visit, Map Visit, Lap. Stok (FieldReportService).
 * "Hari ini" = 20 Nov 2026 WIB. Area Kota & Jombang.
 */
class ReportExtraExportTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = ['periode' => 'custom', 'dari' => '2026-11-01', 'sampai' => '2026-11-20'];

    private Area $kota;

    private Area $lain;

    private User $budi;

    private User $citra;

    private Outlet $a1;

    private Outlet $b1;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->lain = Area::factory()->create(['name' => 'Jombang']);
        $this->budi = User::factory()->withArea($this->kota)->create(['name' => 'Budi']);
        $this->citra = User::factory()->withArea($this->lain)->create(['name' => 'Citra']);
        $this->a1 = Outlet::factory()->create(['name' => 'Toko A1', 'area_id' => $this->kota->id, 'latitude' => -7.47, 'longitude' => 112.43]);
        $this->b1 = Outlet::factory()->create(['name' => 'Toko B1', 'area_id' => $this->lain->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function master(): User
    {
        return User::factory()->master()->create();
    }

    public function test_report_page_lists_all_reports(): void
    {
        $this->actingAs($this->master())->get(route('master.reports.index'))->assertOk()
            ->assertSee('Lap. Order')->assertSee('Lap. Piutang')->assertSee('Lap. Konsinyasi')
            ->assertSee('Lap. Tugas')->assertSee('Lap. Visit')->assertSee('Map Visit')->assertSee('Lap. Stok')
            ->assertSee(route('master.reports.tasks'), false)
            ->assertSee(route('master.reports.visits'), false)
            ->assertSee(route('master.reports.visit-map'), false)
            ->assertSee(route('master.reports.stocks'), false)
            ->assertSee('Stok gudang per area')->assertSee('Sisa titipan di outlet');
    }

    public function test_new_reports_forbidden_for_non_master(): void
    {
        $asm = User::factory()->asm()->create();

        foreach (['tasks', 'visits', 'visit-map', 'stocks'] as $name) {
            $this->actingAs($asm)->get(route('master.reports.'.$name))->assertForbidden();
        }
    }

    public function test_export_tasks_with_area_and_status(): void
    {
        $done = DailyTask::factory()->onDate('2026-11-05')->done()->create(['outlet_id' => $this->a1->id, 'sales_id' => $this->budi->id, 'notes' => 'Bawa brosur']);
        $missed = DailyTask::factory()->onDate('2026-11-06')->create(['outlet_id' => $this->a1->id, 'sales_id' => $this->budi->id, 'sequence' => 2]);
        DailyTask::factory()->onDate('2026-11-06')->create(['outlet_id' => $this->b1->id, 'sales_id' => $this->citra->id]);
        DailyTask::factory()->onDate('2026-10-20')->create(['outlet_id' => $this->a1->id, 'sales_id' => $this->budi->id]);

        Excel::fake();
        $master = $this->master();

        $this->actingAs($master)->get(route('master.reports.tasks', self::RANGE + ['area' => $this->kota->id]))->assertOk();
        Excel::assertDownloaded('lap-tugas-2026-11-01_2026-11-20.xlsx', function (TasksExport $export) use ($done, $missed) {
            $rows = $export->query()->get();
            $this->assertSame([$done->id, $missed->id], $rows->pluck('id')->all());
            $this->assertCount(15, $export->headings());

            $row = $export->map($rows[1]);
            $this->assertSame(['Kota Mojokerto', 'Budi', 2, $this->a1->code, 'Toko A1', 'Terlewat'], array_slice($row, 1, 6));
            $this->assertSame('Bawa brosur', $export->map($rows[0])[13]);

            return true;
        });

        // Filter status efektif "terlewat" (semua area).
        $this->actingAs($master)->get(route('master.reports.tasks', self::RANGE + ['status' => 'terlewat']))->assertOk();
        Excel::assertDownloaded('lap-tugas-2026-11-01_2026-11-20.xlsx', function (TasksExport $export) {
            $this->assertCount(2, $export->query()->get());

            return true;
        });
    }

    public function test_export_visits_and_visit_map(): void
    {
        $v1 = Visit::factory()->finished('ada_order')->create([
            'user_id' => $this->budi->id, 'outlet_id' => $this->a1->id,
            'check_in_at' => Carbon::parse('2026-11-05 08:15', 'Asia/Jakarta'),
            'check_out_at' => Carbon::parse('2026-11-05 08:45', 'Asia/Jakarta'),
            'check_in_distance' => 35.4,
        ]);
        $cancelled = Visit::factory()->cancelled()->create([
            'user_id' => $this->budi->id, 'outlet_id' => $this->a1->id,
            'check_in_at' => Carbon::parse('2026-11-06 09:00', 'Asia/Jakarta'),
        ]);
        Visit::factory()->create(['user_id' => $this->citra->id, 'outlet_id' => $this->b1->id, 'check_in_at' => Carbon::parse('2026-11-06 09:00', 'Asia/Jakarta')]);
        // Di luar periode (WIB 21 Nov 00.30 = UTC 20 Nov 17.30).
        Visit::factory()->create(['user_id' => $this->budi->id, 'outlet_id' => $this->a1->id, 'check_in_at' => Carbon::parse('2026-11-21 00:30', 'Asia/Jakarta')]);

        Excel::fake();
        $master = $this->master();

        $this->actingAs($master)->get(route('master.reports.visits', self::RANGE + ['petugas' => $this->budi->id]))->assertOk();
        Excel::assertDownloaded('lap-visit-2026-11-01_2026-11-20.xlsx', function (VisitsExport $export) use ($v1, $cancelled) {
            $rows = $export->query()->get();
            $this->assertSame([$v1->id, $cancelled->id], $rows->pluck('id')->all());
            $row = $export->map($rows[0]);
            $this->assertSame([30, 'Budi', 'Sales', 'Kota Mojokerto', $this->a1->code, 'Toko A1', 'Selesai', 'Ada order', 0, 35, 'Tidak'], array_slice($row, 3, 11));

            return true;
        });

        $this->actingAs($master)->get(route('master.reports.visit-map', self::RANGE + ['area' => $this->kota->id, 'status' => 'selesai']))->assertOk();
        Excel::assertDownloaded('lap-map-visit-2026-11-01_2026-11-20.xlsx', function (VisitMapExport $export) use ($v1) {
            $rows = $export->query()->get();
            $this->assertSame([$v1->id], $rows->pluck('id')->all());
            $row = $export->map($rows[0]);
            $this->assertSame('https://www.google.com/maps?q=-7.4722,112.4338', $row[9]);
            $this->assertSame('https://www.google.com/maps?q=-7.47,112.43', $row[12]);

            return true;
        });
    }

    public function test_export_stocks_warehouse_and_consignment(): void
    {
        $kopi = Product::factory()->create(['name' => 'Kopi Bubuk', 'min_stock' => 10]);
        $teh = Product::factory()->create(['name' => 'Teh Celup', 'min_stock' => 10]);
        Product::factory()->pending()->create(['name' => 'Belum Disetujui']);
        ProductStock::create(['product_id' => $kopi->id, 'area_id' => $this->kota->id, 'quantity' => 50]);
        ProductStock::create(['product_id' => $teh->id, 'area_id' => $this->kota->id, 'quantity' => 5]);
        ProductStock::create(['product_id' => $kopi->id, 'area_id' => $this->lain->id, 'quantity' => 7]);
        ConsignmentStock::create(['outlet_id' => $this->a1->id, 'product_id' => $kopi->id, 'quantity' => 4, 'unit_price' => 10_000]);
        ConsignmentStock::create(['outlet_id' => $this->b1->id, 'product_id' => $teh->id, 'quantity' => 2, 'unit_price' => 20_000]);
        ConsignmentStock::create(['outlet_id' => $this->a1->id, 'product_id' => $teh->id, 'quantity' => 0, 'unit_price' => 20_000]);

        Excel::fake();
        $master = $this->master();

        $this->actingAs($master)->get(route('master.reports.stocks'))->assertOk();
        Excel::assertDownloaded('lap-stok-gudang-2026-11-20.xlsx', function (WarehouseStocksExport $export) {
            $rows = $export->query()->get()->map(fn ($r) => array_slice($export->map($r), 0, 8))
                ->map(fn ($r) => [$r[0], $r[2], $r[5], $r[7]])->all();
            $this->assertSame([
                ['Jombang', 'Kopi Bubuk', 7, 'Menipis'],
                ['Jombang', 'Teh Celup', 0, 'Habis'],
                ['Kota Mojokerto', 'Kopi Bubuk', 50, 'Aman'],
                ['Kota Mojokerto', 'Teh Celup', 5, 'Menipis'],
            ], $rows);

            return true;
        });

        $this->actingAs($master)->get(route('master.reports.stocks', ['jenis' => 'konsinyasi', 'area' => $this->kota->id]))->assertOk();
        Excel::assertDownloaded('lap-stok-konsinyasi-2026-11-20.xlsx', function (ConsignmentStocksExport $export) {
            $rows = $export->query()->get();
            $this->assertCount(1, $rows);
            $this->assertSame(['Kota Mojokerto', $this->a1->code, 'Toko A1'], array_slice($export->map($rows[0]), 0, 3));
            $this->assertSame([4, 10_000, 40_000], array_slice($export->map($rows[0]), 6, 3));

            return true;
        });
    }
}
