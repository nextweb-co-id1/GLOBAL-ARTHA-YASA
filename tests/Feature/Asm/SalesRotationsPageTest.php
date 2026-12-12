<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\SalesAreaRotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesRotationsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;
    private Area $area;
    private User $sales;
    private SalesAreaRotation $rotation;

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
            'is_active' => true,
            'approval_status' => User::APPROVAL_APPROVED,
        ]);

        $this->rotation = SalesAreaRotation::factory()->create([
            'sales_id' => $this->sales->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => null,
        ]);
    }

    /** @test */
    public function halaman_sales_rotations_menampilkan_daftar_rotasi(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index'))
            ->assertOk()
            ->assertSee('Rotasi Area Sales')
            ->assertSee($this->sales->name);
    }

    /** @test */
    public function filter_pencarian_bekerja(): void
    {
        $other = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'username' => 'unique_xyzabc',
            'name' => 'Unique Sales Name XYZABC',
            'is_active' => true,
            'approval_status' => User::APPROVAL_APPROVED,
        ]);

        SalesAreaRotation::factory()->create([
            'sales_id' => $other->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(3)->toDateString(),
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['q' => 'unique_xyzabc']))
            ->assertOk()
            ->assertSee('unique_xyzabc')
            ->assertDontSee($this->sales->username);
    }

    /** @test */
    public function filter_sales_bekerja(): void
    {
        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'username' => 'other_unique_xyz',
            'is_active' => true,
            'approval_status' => User::APPROVAL_APPROVED,
        ]);

        SalesAreaRotation::factory()->create([
            'sales_id' => $otherSales->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(3)->toDateString(),
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['sales' => $this->sales->id]))
            ->assertOk()
            ->assertSee($this->sales->username)
            ->assertDontSee('other_unique_xyz');
    }

    /** @test */
    public function filter_area_bekerja(): void
    {
        $otherArea = Area::factory()->create(['name' => 'Completely Different Testing Zone ABC']);
        
        AsmAreaRotation::create([
            'asm_id' => $this->asm->id,
            'area_id' => $otherArea->id,
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
        ]);

        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $this->asm->id,
            'username' => 'unique_zone_abc',
            'is_active' => true,
            'approval_status' => User::APPROVAL_APPROVED,
        ]);

        SalesAreaRotation::factory()->create([
            'sales_id' => $otherSales->id,
            'area_id' => $otherArea->id,
            'start_date' => now()->subDays(5)->toDateString(),
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['area' => $this->area->id]))
            ->assertOk()
            ->assertSee('Test Area');

        // Test bahwa sales dari other area tidak muncul di tabel/kartu
        $response->assertDontSee('unique_zone_abc');
    }

    /** @test */
    public function filter_status_berjalan_bekerja(): void
    {
        $scheduled = SalesAreaRotation::factory()->create([
            'sales_id' => $this->sales->id,
            'area_id' => $this->area->id,
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(30)->toDateString(),
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['status' => 'berjalan']))
            ->assertOk()
            ->assertSee('Berjalan');
    }

    /** @test */
    public function filter_status_terjadwal_bekerja(): void
    {
        $scheduled = SalesAreaRotation::factory()->create([
            'sales_id' => $this->sales->id,
            'area_id' => $this->area->id,
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(30)->toDateString(),
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['status' => 'terjadwal']))
            ->assertOk()
            ->assertSee('Terjadwal');
    }

    /** @test */
    public function filter_status_selesai_bekerja(): void
    {
        $finished = SalesAreaRotation::factory()->create([
            'sales_id' => $this->sales->id,
            'area_id' => $this->area->id,
            'start_date' => now()->subDays(30)->toDateString(),
            'end_date' => now()->subDays(5)->toDateString(),
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['status' => 'selesai']))
            ->assertOk()
            ->assertSee('Selesai');
    }

    /** @test */
    public function pagination_menggunakan_paginator(): void
    {
        // Buat 20 rotasi untuk memicu pagination (PER_PAGE = 15)
        SalesAreaRotation::factory()->count(20)->create([
            'sales_id' => $this->sales->id,
            'area_id' => $this->area->id,
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index'))
            ->assertOk();

        // Cek ada pagination links
        $response->assertSee('Halaman');
        $response->assertSee('dari');
    }

    /** @test */
    public function hanya_rotasi_sales_milik_asm_yang_tampil(): void
    {
        $otherAsm = User::factory()->create(['role' => User::ROLE_ASM]);
        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $otherAsm->id,
        ]);

        $otherRotation = SalesAreaRotation::factory()->create([
            'sales_id' => $otherSales->id,
            'area_id' => $this->area->id,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index'))
            ->assertOk()
            ->assertSee($this->sales->name)
            ->assertDontSee($otherSales->name);
    }

    /** @test */
    public function rotasi_sales_asm_lain_404(): void
    {
        $otherAsm = User::factory()->create(['role' => User::ROLE_ASM]);
        $otherSales = User::factory()->create([
            'role' => User::ROLE_SALES,
            'asm_id' => $otherAsm->id,
        ]);

        $otherRotation = SalesAreaRotation::factory()->create([
            'sales_id' => $otherSales->id,
            'area_id' => $this->area->id,
        ]);

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.edit', $otherRotation))
            ->assertNotFound();
    }

    /** @test */
    public function filter_tidak_valid_diabaikan(): void
    {
        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['area' => '99999', 'sales' => '99999', 'status' => 'invalid']))
            ->assertOk();
    }
}
