<?php

namespace Tests\Feature\Master;

use App\Enums\OutletOrderStatus;
use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutletPageTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        $this->master = User::factory()->master()->create();
    }

    public function test_halaman_outlet_menampilkan_header_kartu_dan_daftar(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->count(5)->create(['area_id' => $area->id, 'order_status' => 'noo', 'order_count' => 1]);
        Outlet::factory()->count(3)->create(['area_id' => $area->id, 'order_status' => 'roo', 'order_count' => 2]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index'));

        $response->assertOk();
        $response->assertSee('Outlet');
        $response->assertSee('Total outlet');
        $response->assertSee('NOO');
        $response->assertSee('ROO');
        $response->assertSee('EC (Effective Call)');
    }

    public function test_pagination_muncul_dengan_lebih_dari_10_outlet(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->count(15)->create(['area_id' => $area->id]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index'));

        $response->assertOk();
        // Harus ada pagination controls
        $response->assertSee('Halaman 1');
        $response->assertSee('dari 2');
    }

    public function test_filter_cari_nama_bekerja(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->create(['name' => 'Toko Berkah', 'area_id' => $area->id]);
        Outlet::factory()->create(['name' => 'Warung Maju', 'area_id' => $area->id]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index', ['q' => 'Berkah']));

        $response->assertOk();
        $response->assertSee('Toko Berkah');
        $response->assertDontSee('Warung Maju');
    }

    public function test_filter_status_noo_bekerja(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->create(['name' => 'Outlet NOO', 'order_status' => 'noo', 'area_id' => $area->id]);
        Outlet::factory()->create(['name' => 'Outlet ROO', 'order_status' => 'roo', 'area_id' => $area->id]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index', ['status' => 'noo']));

        $response->assertOk();
        $response->assertSee('Outlet NOO');
        $response->assertDontSee('Outlet ROO');
    }

    public function test_filter_ec_menampilkan_noo_dan_roo(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->create(['name' => 'Outlet NOO', 'order_status' => 'noo', 'area_id' => $area->id]);
        Outlet::factory()->create(['name' => 'Outlet ROO', 'order_status' => 'roo', 'area_id' => $area->id]);
        Outlet::factory()->create(['name' => 'Outlet Belum', 'order_status' => 'belum_order', 'area_id' => $area->id]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index', ['status' => 'ec']));

        $response->assertOk();
        $response->assertSee('Outlet NOO');
        $response->assertSee('Outlet ROO');
        $response->assertDontSee('Outlet Belum');
    }

    public function test_kartu_statistik_ec_sama_dengan_noo_plus_roo(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->count(5)->create(['area_id' => $area->id, 'order_status' => 'noo', 'is_active' => true]);
        Outlet::factory()->count(3)->create(['area_id' => $area->id, 'order_status' => 'roo', 'is_active' => true]);
        Outlet::factory()->count(2)->create(['area_id' => $area->id, 'order_status' => 'belum_order', 'is_active' => true]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index'));

        $data = $response->viewData('stats');
        $this->assertEquals(5, $data['noo']);
        $this->assertEquals(3, $data['roo']);
        $this->assertEquals(8, $data['ec']); // NOO + ROO
    }

    public function test_kode_outlet_duplikat_ditolak(): void
    {
        $area = Area::factory()->create();
        $outlet = Outlet::factory()->create(['area_id' => $area->id]);

        // Coba buat outlet dengan kode yang sudah ada (lewat factory juga generate kode)
        // Test ini memverifikasi unique constraint di database
        $this->expectException(\Illuminate\Database\QueryException::class);
        
        Outlet::create([
            'code' => $outlet->code,
            'name' => 'Toko Baru',
            'area_id' => $area->id,
            'created_by' => $this->master->id,
        ]);
    }

    public function test_filter_tanpa_lokasi_bekerja(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->create(['name' => 'Dengan Lokasi', 'area_id' => $area->id, 'latitude' => -7.47, 'longitude' => 112.43]);
        Outlet::factory()->create(['name' => 'Tanpa Lokasi', 'area_id' => $area->id, 'latitude' => null, 'longitude' => null]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index', ['tanpa_lokasi' => '1']));

        $response->assertOk();
        $response->assertSee('Tanpa Lokasi');
        $response->assertDontSee('Dengan Lokasi');
    }

    public function test_ringkasan_hasil_menampilkan_total_yang_benar(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->count(15)->create(['area_id' => $area->id]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index'));

        $response->assertOk();
        $response->assertSee('dari 15 outlet');
    }

    public function test_tombol_hapus_filter_muncul_saat_ada_filter_aktif(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->count(5)->create(['area_id' => $area->id]);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index', ['q' => 'test']));

        $response->assertOk();
        $response->assertSee('Hapus filter');
    }

    public function test_role_selain_master_tidak_bisa_akses(): void
    {
        $asm = User::factory()->asm()->create();

        $response = $this->actingAs($asm)->get(route('master.outlets.index'));

        $response->assertForbidden();
    }
}
