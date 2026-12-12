<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesAccountsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;
    private Area $area;
    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->area = Area::factory()->create(['name' => 'Test Area']);
        $this->asm = User::factory()->create(['role' => User::ROLE_ASM]);
        
        // ASM rotasi ke area
        AsmAreaRotation::create([
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
        ]);

        $this->sales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'approval_status' => User::APPROVAL_APPROVED,
        ]);
    }

    /** @test */
    public function halaman_sales_accounts_menampilkan_daftar_sales(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index'))
            ->assertOk()
            ->assertSee('Akun Sales')
            ->assertSee($this->sales->name);
    }

    /** @test */
    public function filter_pencarian_bekerja(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'name' => 'Unique Name Test',
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index', ['q' => 'Unique Name']))
            ->assertOk()
            ->assertSee($other->name)
            ->assertDontSee($this->sales->name);
    }

    /** @test */
    public function filter_area_bekerja(): void
    {
        $otherArea = Area::factory()->create(['name' => 'Other Area']);
        AsmAreaRotation::create([
            'asm_id' => $this->asm->id,
            'area_id' => $otherArea->id,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
        ]);

        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'area_id' => $otherArea->id,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index', ['area' => $this->area->id]))
            ->assertOk()
            ->assertSee($this->sales->name)
            ->assertDontSee($otherSales->name);
    }

    /** @test */
    public function filter_status_aktif_bekerja(): void
    {
        $inactive = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'is_active' => false,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index', ['status' => 'aktif']))
            ->assertOk()
            ->assertSee($this->sales->name)
            ->assertDontSee($inactive->name);
    }

    /** @test */
    public function filter_status_nonaktif_bekerja(): void
    {
        $inactive = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'is_active' => false,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index', ['status' => 'nonaktif']))
            ->assertOk()
            ->assertSee($inactive->name)
            ->assertDontSee($this->sales->name);
    }

    /** @test */
    public function filter_approval_bekerja(): void
    {
        $pending = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'approval_status' => User::APPROVAL_PENDING,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index', ['approval' => User::APPROVAL_PENDING]))
            ->assertOk()
            ->assertSee($pending->name)
            ->assertDontSee($this->sales->name);
    }

    /** @test */
    public function pagination_menggunakan_paginator(): void
    {
        // Buat 20 sales untuk memicu pagination (PER_PAGE = 15)
        User::factory()->count(20)->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index'))
            ->assertOk();

        // Cek ada pagination links
        $response->assertSee('Halaman');
        $response->assertSee('dari');
    }

    /** @test */
    public function hanya_sales_milik_asm_yang_tampil(): void
    {
        $otherAsm = User::factory()->create(['role' => User::ROLE_ASM]);
        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $otherAsm->id,
            'area_id' => $this->area->id,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index'))
            ->assertOk()
            ->assertSee($this->sales->name)
            ->assertDontSee($otherSales->name);
    }

    /** @test */
    public function detail_sales_area_lain_404(): void
    {
        $otherAsm = User::factory()->create(['role' => User::ROLE_ASM]);
        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $otherAsm->id,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.show', $otherSales))
            ->assertNotFound();
    }

    /** @test */
    public function filter_tidak_valid_diabaikan(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.sales-accounts.index', ['area' => '99999', 'status' => 'invalid']))
            ->assertOk();
    }
}
