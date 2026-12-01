<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use App\Services\MasterDashboardService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Grafik Omzet di dashboard Master (MasterDashboardService::omzetTrend): per hari, per bulan
 * untuk periode panjang, hanya order terverifikasi, ikut filter area, dan tidak tampil di ASM.
 */
class MasterDashboardOmzetTrendTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-14 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-14 10:00:00', self::TZ));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function order(Area $area, int $amount, string $date, string $status = 'terverifikasi'): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $area->id]);
        $sales = User::factory()->create(['area_id' => $area->id]);

        DB::table('orders')->insert([
            'number' => 'SO-TREND-'.(++$this->seq), 'area_id' => $area->id, 'outlet_id' => $outlet->id, 'created_by' => $sales->id,
            'source' => 'manual', 'status' => $status, 'order_date' => $date, 'subtotal' => $amount, 'total' => $amount,
        ]);
    }

    private function trend(string $from, string $to, ?int $areaId = null): array
    {
        return app(MasterDashboardService::class)
            ->omzetTrend(Carbon::parse($from, self::TZ), Carbon::parse($to, self::TZ), $areaId);
    }

    public function test_daily_trend_fills_empty_days_and_counts_only_verified_orders(): void
    {
        $area = Area::factory()->create();
        $this->order($area, 100_000, '2026-11-10');
        $this->order($area, 50_000, '2026-11-10');
        $this->order($area, 200_000, '2026-11-12');
        $this->order($area, 999_000, '2026-11-11', 'dibatalkan');
        $this->order($area, 888_000, '2026-11-11', 'menunggu_verifikasi');
        $this->order($area, 777_000, '2026-11-09'); // di luar periode

        $trend = $this->trend('2026-11-10', '2026-11-14');

        $this->assertSame('hari', $trend['bucket']);
        $this->assertSame(['2026-11-10', '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14'], array_column($trend['rows'], 'key'));
        $this->assertSame([150_000, 0, 200_000, 0, 0], array_column($trend['rows'], 'omzet'));
        $this->assertSame(200_000, $trend['max']);
        $this->assertSame(350_000, $trend['total']);
        $this->assertSame(75.0, $trend['rows'][0]['percent']);
        $this->assertSame(100.0, $trend['rows'][2]['percent']);
    }

    public function test_total_matches_dashboard_total_omzet(): void
    {
        $area = Area::factory()->create();
        $this->order($area, 120_000, '2026-11-02');
        $this->order($area, 80_000, '2026-11-13');

        $from = Carbon::parse('2026-11-01', self::TZ);
        $to = Carbon::parse('2026-11-14', self::TZ);
        $service = app(MasterDashboardService::class);

        $this->assertSame($service->summary($from, $to)['total_omzet'], $service->omzetTrend($from, $to)['total']);
    }

    public function test_long_period_is_grouped_per_month(): void
    {
        $area = Area::factory()->create();
        $this->order($area, 100_000, '2026-09-03');
        $this->order($area, 40_000, '2026-09-28');
        $this->order($area, 300_000, '2026-11-05');

        $trend = $this->trend('2026-08-20', '2026-11-14');

        $this->assertSame('bulan', $trend['bucket']);
        $this->assertSame(['2026-08', '2026-09', '2026-10', '2026-11'], array_column($trend['rows'], 'key'));
        $this->assertSame([0, 140_000, 0, 300_000], array_column($trend['rows'], 'omzet'));
    }

    public function test_area_filter_is_applied(): void
    {
        $north = Area::factory()->create();
        $south = Area::factory()->create();
        $this->order($north, 100_000, '2026-11-10');
        $this->order($south, 900_000, '2026-11-10');

        $this->assertSame(100_000, $this->trend('2026-11-10', '2026-11-10', $north->id)['total']);
        $this->assertSame(1_000_000, $this->trend('2026-11-10', '2026-11-10')['total']);
    }

    public function test_master_dashboard_shows_chart_with_values(): void
    {
        $area = Area::factory()->create();
        $this->order($area, 1_250_000, '2026-11-13');
        $master = User::factory()->master()->create(['created_at' => now()->subYear()]);

        $this->actingAs($master)->get(route('master.dashboard', ['periode' => '7_hari']))
            ->assertOk()
            ->assertSee('data-testid="omzet-trend"', false)
            ->assertSee('Grafik Omzet')
            ->assertSee('Rp1.250.000')
            ->assertSee('Lihat sebagai tabel');
    }

    public function test_master_dashboard_shows_empty_state_without_orders(): void
    {
        $master = User::factory()->master()->create(['created_at' => now()->subYear()]);

        $this->actingAs($master)->get(route('master.dashboard'))
            ->assertOk()
            ->assertSee('Grafik Omzet')
            ->assertSee('Belum ada omzet pada periode ini.');
    }

    public function test_asm_dashboard_does_not_show_chart(): void
    {
        $asm = User::factory()->asm()->create();

        $this->actingAs($asm)->get(route('asm.dashboard'))
            ->assertOk()
            ->assertDontSee('data-testid="omzet-trend"', false);
    }
}
