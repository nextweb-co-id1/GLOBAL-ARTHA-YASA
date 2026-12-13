<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;
    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->area = Area::factory()->create(['name' => 'Test Area', 'is_active' => true]);
        $this->asm = User::factory()->create(['role' => User::ROLE_ASM]);
        
        // ASM rotasi ke area
        AsmAreaRotation::create([
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
        ]);
    }

    public function test_dashboard_menampilkan_kpi_operasional(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Total Toko')
            ->assertSee('Total Sales Aktif')
            ->assertSee('Total Task')
            ->assertSee('Total Visit Sales');
    }

    public function test_dashboard_menampilkan_kpi_penjualan(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.dashboard'))
            ->assertOk()
            ->assertSee('Total Omzet')
            ->assertSee('Total Konsinyasi')
            ->assertSee('Pembayaran Konsinyasi');
    }

    public function test_dashboard_menampilkan_chart_trend_omzet(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.dashboard'))
            ->assertOk()
            ->assertSee('Trend Omzet')
            ->assertSee('data-testid="omzet-trend-chart"', false);
    }

    public function test_dashboard_dengan_filter_periode(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.dashboard', ['periode' => '7_hari']))
            ->assertOk()
            ->assertSee('7 hari terakhir');
    }

    public function test_dashboard_dengan_filter_area(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.dashboard', ['area' => $this->area->id]))
            ->assertOk()
            ->assertSee($this->area->name);
    }

    public function test_dashboard_menampilkan_ranking_sales(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.dashboard'))
            ->assertOk()
            ->assertSee('Ranking Sales');
    }

    public function test_dashboard_menampilkan_ranking_outlet(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.dashboard'))
            ->assertOk()
            ->assertSee('Ranking Toko');
    }

    public function test_dashboard_dengan_custom_range(): void
    {
        $dari = now()->subDays(14)->toDateString();
        $sampai = now()->toDateString();

        $this->actingAs($this->asm)
            ->get(route('asm.dashboard', [
                'periode' => 'custom',
                'dari' => $dari,
                'sampai' => $sampai,
            ]))
            ->assertOk();
    }

    public function test_dashboard_asm_tanpa_area_menampilkan_peringatan(): void
    {
        $asmNoArea = User::factory()->create(['role' => User::ROLE_ASM]);

        $this->actingAs($asmNoArea)
            ->get(route('asm.dashboard'))
            ->assertOk()
            ->assertSee('Belum ada area')
            ->assertSee('data-testid="dashboard-notice"', false);
    }
}
