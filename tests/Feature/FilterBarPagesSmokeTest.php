<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Smoke test: setiap halaman yang memakai <x-filter-bar> (grep "<x-filter-bar" di resources/views)
 * terbuka (200) untuk role yang berhak dan merender form filter. Bila menambah halaman baru
 * dengan <x-filter-bar>, tambahkan route-nya di pages().
 */
class FilterBarPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string, 2?: string}> [role, route, parameter khusus] */
    public static function pages(): array
    {
        return [
            // Master
            'master approvals' => ['master', 'master.approvals.index'],
            'master areas' => ['master', 'master.areas.index'],
            'master asm-rotations' => ['master', 'master.asm-rotations.index'],
            'master attendances' => ['master', 'master.attendances.index'],
            'master daily-tasks' => ['master', 'master.daily-tasks.index'],
            'master logistics-report' => ['master', 'master.logistics-report.index'],
            'master messages' => ['master', 'master.messages.index'],
            'master outlets' => ['master', 'master.outlets.index'],
            'master products' => ['master', 'master.products.index'],
            'master products.show' => ['master', 'master.products.show', 'product'],
            'master reports' => ['master', 'master.reports.index'],
            'master tagging-map' => ['master', 'master.tagging-map.index'],
            'master tagging-map.live' => ['master', 'master.tagging-map.live'],
            // ASM
            'asm consignments.documents' => ['asm', 'asm.consignments.documents'],
            'asm consignments.payments' => ['asm', 'asm.consignments.payments.index'],
            'asm consignments.stock' => ['asm', 'asm.consignments.stock'],
            'asm mapping-tasks' => ['asm', 'asm.mapping-tasks.index'],
            'asm orders' => ['asm', 'asm.orders.index'],
            'asm sales-accounts' => ['asm', 'asm.sales-accounts.index'],
            'asm sales-rotations' => ['asm', 'asm.sales-rotations.index'],
            'asm task-history' => ['asm', 'asm.task-history.index'],
            // Sales
            'sales consignments.documents' => ['sales', 'sales.consignments.documents'],
            'sales consignments.payments' => ['sales', 'sales.consignments.payments.index'],
            'sales consignments.stock' => ['sales', 'sales.consignments.stock'],
            'sales orders' => ['sales', 'sales.orders.index'],
            'sales outlets' => ['sales', 'sales.outlets.index'],
            'sales task-history' => ['sales', 'sales.task-history.index'],
            // Logistik
            'logistik approval-history' => ['logistik', 'logistik.approval-history.index'],
            'logistik products' => ['logistik', 'logistik.products.index'],
            'logistik stock-inputs' => ['logistik', 'logistik.stock-inputs.index'],
            'logistik stock-edits' => ['logistik', 'logistik.stock-edits.index'],
            'logistik stocks' => ['logistik', 'logistik.stocks.index'],
        ];
    }

    /** @dataProvider pages */
    public function test_page_with_filter_bar_opens(string $role, string $route, ?string $param = null): void
    {
        $area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $area->id, 'start_date' => now()->subMonth()->toDateString(), 'end_date' => null]);

        $user = match ($role) {
            'master' => User::factory()->master()->create(),
            'asm' => $asm,
            'sales' => User::factory()->withArea($area)->create(['asm_id' => $asm->id]),
            'logistik' => User::factory()->logistik()->create(),
        };

        $params = $param === 'product' ? [Product::factory()->create()] : [];

        $html = $this->actingAs($user)->get(route($route, $params))->assertOk()->getContent();

        // Form filter-bar dirender dengan id & action terisi.
        $this->assertMatchesRegularExpression('/<form method="GET" action="[^"]+" role="search" aria-label="[^"]+" id="[^"]+"/', $html);
    }

    public function test_every_filter_bar_usage_is_covered(): void
    {
        // Menjaga daftar pages() tetap lengkap: jumlah file view yang memakai <x-filter-bar> (di luar komponen).
        $files = collect(\Illuminate\Support\Facades\File::allFiles(resource_path('views')))
            ->filter(fn ($f) => ! str_contains($f->getPathname(), DIRECTORY_SEPARATOR.'components'.DIRECTORY_SEPARATOR))
            ->filter(fn ($f) => preg_match('/^\s*<x-filter-bar[\s>]/m', file_get_contents($f->getPathname())));

        // logistik/stock-requests/index dipakai 2 route (stock-inputs & stock-edits) -> 31 file, 32 halaman.
        $this->assertCount(31, $files, $files->map->getRelativePathname()->implode(', '));
        $this->assertCount(32, self::pages());
    }
}
