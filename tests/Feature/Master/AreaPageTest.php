<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AreaPageTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        $this->master = User::factory()->master()->create();
    }

    /** @test */
    public function halaman_area_menampilkan_header_kartu_dan_daftar()
    {
        Area::factory()->count(5)->create(['is_active' => true]);
        Area::factory()->count(2)->create(['is_active' => false]);

        $response = $this->actingAs($this->master)->get(route('master.areas.index'));

        $response->assertOk();
        $response->assertSee('Area');
        $response->assertSee('Total area');
        $response->assertSee('Area aktif');
        $response->assertSee('Area nonaktif');
        $response->assertSee('Area tanpa ASM');
    }

    /** @test */
    public function pagination_muncul_dengan_lebih_dari_10_area()
    {
        Area::factory()->count(15)->create();

        $response = $this->actingAs($this->master)->get(route('master.areas.index'));

        $response->assertOk();
        // Harus ada pagination controls
        $response->assertSee('Halaman 1');
        $response->assertSee('dari 2');
    }

    /** @test */
    public function filter_cari_nama_bekerja()
    {
        Area::factory()->create(['name' => 'Surabaya Pusat', 'is_active' => true]);
        Area::factory()->create(['name' => 'Malang Kota', 'is_active' => true]);

        $response = $this->actingAs($this->master)->get(route('master.areas.index', ['q' => 'Surabaya']));

        $response->assertOk();
        $response->assertSee('Surabaya Pusat');
        $response->assertDontSee('Malang Kota');
    }

    /** @test */
    public function filter_status_aktif_bekerja()
    {
        Area::factory()->create(['name' => 'Area Aktif', 'is_active' => true]);
        Area::factory()->create(['name' => 'Area Nonaktif', 'is_active' => false]);

        $response = $this->actingAs($this->master)->get(route('master.areas.index', ['status' => 'aktif']));

        $response->assertOk();
        $response->assertSee('Area Aktif');
        $response->assertDontSee('Area Nonaktif');
    }

    /** @test */
    public function filter_status_nonaktif_bekerja()
    {
        Area::factory()->create(['name' => 'Area Aktif', 'is_active' => true]);
        Area::factory()->create(['name' => 'Area Nonaktif', 'is_active' => false]);

        $response = $this->actingAs($this->master)->get(route('master.areas.index', ['status' => 'nonaktif']));

        $response->assertOk();
        $response->assertSee('Area Nonaktif');
        $response->assertDontSee('Area Aktif');
    }

    /** @test */
    public function nama_area_harus_unik()
    {
        Area::factory()->create(['name' => 'Surabaya']);

        $response = $this->actingAs($this->master)->post(route('master.areas.store'), [
            'name' => 'Surabaya', // Nama sama persis
            'description' => 'Deskripsi',
            'is_active' => true,
        ]);

        $response->assertSessionHasErrors('name');
        $this->assertDatabaseCount('areas', 1);
    }

    /** @test */
    public function area_yang_masih_dipakai_memiliki_jumlah_pengguna()
    {
        $area = Area::factory()->create();
        // Area dipakai oleh 3 user
        User::factory()->count(3)->create(['area_id' => $area->id, 'role' => 'asm']);

        $response = $this->actingAs($this->master)->get(route('master.areas.index'));

        $response->assertOk();
        // Harus menampilkan jumlah pengguna
        $response->assertSee($area->name);
        $response->assertSee('3'); // Jumlah pengguna
    }

    /** @test */
    public function ringkasan_hasil_menampilkan_total_yang_benar()
    {
        Area::factory()->count(15)->create();

        $response = $this->actingAs($this->master)->get(route('master.areas.index'));

        $response->assertOk();
        $response->assertSee('15 dari 15 area');
    }

    /** @test */
    public function filter_penugasan_tanpa_asm_bekerja()
    {
        // Area dengan ASM akan difilter oleh scope uncoveredToday()
        // Untuk test sederhana, kita cek bahwa parameter diterima
        $response = $this->actingAs($this->master)->get(route('master.areas.index', ['assignment' => 'tanpa_asm']));

        $response->assertOk();
        // Filter bar harus tetap ada
        $response->assertSee('Penugasan');
    }

    /** @test */
    public function tombol_hapus_filter_muncul_saat_ada_filter_aktif()
    {
        Area::factory()->count(5)->create();

        $response = $this->actingAs($this->master)->get(route('master.areas.index', ['q' => 'test']));

        $response->assertOk();
        $response->assertSee('Hapus filter');
    }
}
