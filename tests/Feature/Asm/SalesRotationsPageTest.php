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

    /** @test */
    public function pagination_menampilkan_info_rentang_dan_membawa_filter(): void
    {
        foreach (range(1, 19) as $n) {
            SalesAreaRotation::factory()->create([
                'sales_id' => $this->sales->id,
                'area_id' => $this->area->id,
                'start_date' => now()->subYears(3)->addDays($n * 3)->toDateString(),
                'end_date' => now()->subYears(3)->addDays($n * 3 + 1)->toDateString(),
            ]);
        }

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['status' => 'semua']))
            ->assertOk()
            ->assertViewHas('rotations', fn ($p) => $p instanceof \Illuminate\Pagination\LengthAwarePaginator && $p->total() === 20)
            ->assertSee('Menampilkan 1–15 dari 20 rotasi')
            ->assertSee('status=semua&amp;page=2', false)
            ->assertSee('Atur ulang')
            ->assertDontSee('rotasi ditemukan');

        $this->actingAs($this->asm)
            ->get(route('asm.sales-rotations.index', ['status' => 'semua', 'page' => 2]))
            ->assertOk()
            ->assertSee('Menampilkan 16–20 dari 20 rotasi');
    }

    /** @test */
    public function default_status_berjalan_dan_akan_datang_semua_menampilkan_selesai(): void
    {
        $finishedSales = User::factory()->create([
            'role' => User::ROLE_SALES, 'asm_id' => $this->asm->id, 'name' => 'Sales Riwayat Lama',
            'is_active' => true, 'approval_status' => User::APPROVAL_APPROVED,
        ]);
        SalesAreaRotation::factory()->create([
            'sales_id' => $finishedSales->id, 'area_id' => $this->area->id,
            'start_date' => now()->subDays(60)->toDateString(), 'end_date' => now()->subDays(30)->toDateString(),
        ]);

        $this->actingAs($this->asm)->get(route('asm.sales-rotations.index'))
            ->assertOk()->assertDontSee('Atur ulang')
            ->assertViewHas('rotations', fn ($p) => $p->total() === 1 && $p->first()->is($this->rotation));
        $this->actingAs($this->asm)->get(route('asm.sales-rotations.index', ['status' => 'semua']))
            ->assertOk()->assertSee('Atur ulang')
            ->assertViewHas('rotations', fn ($p) => $p->total() === 2);
    }

    /** @test */
    public function rotasi_asm_lain_404_untuk_ubah_dan_akhiri_dan_id_tidak_valid(): void
    {
        $otherAsm = User::factory()->create(['role' => User::ROLE_ASM]);
        $otherSales = User::factory()->create(['role' => User::ROLE_SALES, 'asm_id' => $otherAsm->id]);
        $other = SalesAreaRotation::factory()->create([
            'sales_id' => $otherSales->id, 'area_id' => $this->area->id,
            'start_date' => now()->subDays(3)->toDateString(), 'end_date' => null,
        ]);

        $this->actingAs($this->asm)->put(route('asm.sales-rotations.update', $other), ['notes' => 'x'])->assertNotFound();
        $this->actingAs($this->asm)->patch(route('asm.sales-rotations.end', $other))->assertNotFound();
        $this->actingAs($this->asm)->get('/asm/sales-rotations/abc/edit')->assertNotFound();
        $this->actingAs($this->asm)->patch('/asm/sales-rotations/999999/end')->assertNotFound();
        $this->assertNull($other->fresh()->end_date);
    }

    /** @test */
    public function akhiri_mengisi_tanggal_hari_ini_dan_sales_langsung_tanpa_area(): void
    {
        $this->actingAs($this->asm)->get(route('asm.sales-rotations.index'))
            ->assertViewHas('stats', fn ($s) => $s['assigned'] === 1 && $s['unassigned'] === 0);

        $this->actingAs($this->asm)
            ->from(route('asm.sales-rotations.index'))
            ->patch(route('asm.sales-rotations.end', $this->rotation))
            ->assertRedirect(route('asm.sales-rotations.index'))
            ->assertSessionHas('success');

        $this->assertSame(SalesAreaRotation::today(), $this->rotation->fresh()->end_date->toDateString());

        $this->actingAs($this->asm)->get(route('asm.sales-rotations.index'))
            ->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['assigned'] === 0 && $s['unassigned'] === 1)
            ->assertSee('Berakhir hari ini')
            ->assertDontSee('Akhiri rotasi '.$this->sales->name)
            ->assertSee('Tugaskan sekarang')
            ->assertSee(route('asm.sales-rotations.create', ['sales_id' => $this->sales->id]), false);

        // Form "Tugaskan sekarang": tanggal mulai default besok supaya tidak bentrok.
        $this->actingAs($this->asm)->get(route('asm.sales-rotations.create', ['sales_id' => $this->sales->id]))
            ->assertOk()
            ->assertViewHas('rotation', fn ($r) => $r->start_date->toDateString()
                === \Carbon\CarbonImmutable::parse(SalesAreaRotation::today())->addDay()->toDateString());
    }

    /** @test */
    public function akhiri_hanya_untuk_rotasi_berjalan(): void
    {
        $scheduled = SalesAreaRotation::factory()->create([
            'sales_id' => $this->sales->id, 'area_id' => $this->area->id,
            'start_date' => now()->addDays(40)->toDateString(), 'end_date' => null,
        ]);

        $this->actingAs($this->asm)->from(route('asm.sales-rotations.index'))
            ->patch(route('asm.sales-rotations.end', $scheduled))
            ->assertRedirect()
            ->assertSessionHas('error', 'Hanya rotasi yang sedang berjalan yang bisa diakhiri.');
        $this->assertNull($scheduled->fresh()->end_date);
    }

    /** @test */
    public function rotasi_bentrok_ditolak_dengan_pesan_jelas_dan_input_tetap(): void
    {
        $this->actingAs($this->asm)
            ->from(route('asm.sales-rotations.create'))
            ->post(route('asm.sales-rotations.store'), [
                'sales_id' => $this->sales->id,
                'area_id' => $this->area->id,
                'start_date' => now()->addDays(2)->toDateString(),
                'notes' => 'Catatan uji',
            ])
            ->assertRedirect(route('asm.sales-rotations.create'))
            ->assertSessionHasErrors(['sales_id' => $this->sales->name.' masih bertugas di Test Area sampai sekarang.'])
            ->assertSessionHasInput('notes', 'Catatan uji');

        $this->assertSame(1, SalesAreaRotation::where('sales_id', $this->sales->id)->count());
    }

    /** @test */
    public function tanggal_dan_pilihan_tidak_valid_tidak_menyebabkan_error_500(): void
    {
        $this->actingAs($this->asm)->from(route('asm.sales-rotations.create'))
            ->post(route('asm.sales-rotations.store'), [
                'sales_id' => 'abc', 'area_id' => ['x'], 'start_date' => '2026-02-30', 'end_date' => 'bukan-tanggal',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['sales_id', 'area_id', 'start_date', 'end_date']);

        $this->actingAs($this->asm)->from(route('asm.sales-rotations.create'))
            ->post(route('asm.sales-rotations.store'), [
                'sales_id' => $this->sales->id, 'area_id' => $this->area->id,
                'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(5)->toDateString(),
            ])
            ->assertSessionHasErrors(['end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);

        $this->actingAs($this->asm)->patch(route('asm.sales-rotations.end', $this->rotation), ['end_date' => 'xx'])
            ->assertSessionHasErrors('end_date');

        $this->actingAs($this->asm)
            ->get('/asm/sales-rotations?status[]=x&area[]=1&sales=abc&q[]=y&page=abc')
            ->assertOk();
    }

    /** @test */
    public function kartu_statistik_hanya_menghitung_sales_aktif_milik_asm(): void
    {
        $inactive = User::factory()->create([
            'role' => User::ROLE_SALES, 'asm_id' => $this->asm->id,
            'is_active' => false, 'approval_status' => User::APPROVAL_APPROVED,
        ]);
        SalesAreaRotation::factory()->create([
            'sales_id' => $inactive->id, 'area_id' => $this->area->id,
            'start_date' => now()->addDays(5)->toDateString(), 'end_date' => null,
        ]);
        SalesAreaRotation::factory()->create([
            'sales_id' => $this->sales->id, 'area_id' => $this->area->id,
            'start_date' => now()->addDays(40)->toDateString(), 'end_date' => null,
        ]);

        $this->actingAs($this->asm)->get(route('asm.sales-rotations.index'))
            ->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['sales'] === 1 && $s['assigned'] === 1 && $s['scheduled'] === 1);
    }

    /** @test */
    public function form_tambah_dan_ubah_memakai_searchable_select(): void
    {
        $scheduled = SalesAreaRotation::factory()->create([
            'sales_id' => $this->sales->id, 'area_id' => $this->area->id,
            'start_date' => now()->addDays(40)->toDateString(), 'end_date' => null,
        ]);

        foreach ([route('asm.sales-rotations.create'), route('asm.sales-rotations.edit', $scheduled)] as $url) {
            $this->actingAs($this->asm)->get($url)
                ->assertOk()
                ->assertSee('name="sales_id"', false)
                ->assertSee('data-searchable-select', false)
                ->assertDontSee('<select id="sales_id"', false);
        }
    }
}
