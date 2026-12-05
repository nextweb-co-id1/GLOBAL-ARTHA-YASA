<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaggingMapTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create();
        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    public function test_master_can_open_tagging_map(): void
    {
        $this->actingAs($this->master)->get(route('master.tagging-map.index'))
            ->assertOk()
            ->assertSee('Tagging Map')
            ->assertSee('Pantau dan tandai lokasi semua outlet.')
            ->assertSee('x-data="taggingMap(', false)
            ->assertSee('aria-label="Lokasi saya"', false)
            ->assertSee('aria-label="Tampilkan semua outlet"', false);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonMasterRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('nonMasterRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id]);

        $this->actingAs($user)->get(route('master.tagging-map.index'))->assertForbidden();
        $this->actingAs($user)->getJson(route('master.tagging-map.outlets'))->assertForbidden();
        $this->actingAs($user)->patchJson(route('master.outlets.location', $outlet), ['latitude' => -7.4, 'longitude' => 112.4])
            ->assertForbidden();
    }

    // ---------------------------------------------------------------------
    // Data JSON
    // ---------------------------------------------------------------------

    public function test_outlets_json_only_contains_allowed_fields(): void
    {
        $outlet = Outlet::factory()->create([
            'area_id' => $this->area->id,
            'name' => 'Toko Peta',
            'notes' => 'rahasia internal',
            'latitude' => -7.4722,
            'longitude' => 112.4338,
        ]);

        $response = $this->actingAs($this->master)->getJson(route('master.tagging-map.outlets'))->assertOk();

        $item = $response->json('data.0');
        $this->assertSame([
            'id', 'code', 'name', 'area', 'order_status', 'owner_name', 'phone', 'address',
            'latitude', 'longitude', 'is_active', 'url',
        ], array_keys($item));
        $this->assertSame('Toko Peta', $item['name']);
        $this->assertSame('Kota Mojokerto', $item['area']);
        $this->assertEqualsWithDelta(-7.4722, $item['latitude'], 0.0000001);
        $this->assertSame(route('master.outlets.show', $outlet), $item['url']);
        $response->assertDontSee('rahasia internal');
    }

    public function test_outlets_json_respects_filters(): void
    {
        $otherArea = Area::factory()->create();
        $belum = Outlet::factory()->create(['area_id' => $this->area->id]);
        $noo = Outlet::factory()->noo()->withoutLocation()->create(['area_id' => $this->area->id]);
        $roo = Outlet::factory()->roo()->create(['area_id' => $otherArea->id]);
        $inactive = Outlet::factory()->roo()->inactive()->create(['area_id' => $this->area->id]);
        Outlet::factory()->create(['area_id' => $this->area->id])->delete();

        $ids = fn (array $query) => collect($this->actingAs($this->master)
            ->getJson(route('master.tagging-map.outlets', $query))->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();

        $this->assertSame([$belum->id, $noo->id, $roo->id, $inactive->id], $ids([]));
        $this->assertSame([$belum->id, $noo->id, $inactive->id], $ids(['area' => $this->area->id]));
        $this->assertSame([$noo->id], $ids(['status' => 'noo']));
        $this->assertSame([$noo->id, $roo->id, $inactive->id], $ids(['status' => 'ec']));
        $this->assertSame([$belum->id, $noo->id, $roo->id], $ids(['aktif' => 'aktif']));
        $this->assertSame([$inactive->id], $ids(['aktif' => 'nonaktif']));
        $this->assertSame([$roo->id], $ids(['status' => 'roo', 'aktif' => 'aktif']));
    }

    // ---------------------------------------------------------------------
    // Simpan lokasi
    // ---------------------------------------------------------------------

    public function test_patch_location_saves_coordinates_and_audit(): void
    {
        Carbon::setTestNow('2026-11-12 10:30:00');
        $outlet = Outlet::factory()->withoutLocation()->create(['area_id' => $this->area->id, 'name' => 'Toko Baru']);

        $this->actingAs($this->master)
            ->patchJson(route('master.outlets.location', $outlet), ['latitude' => -7.47221234, 'longitude' => 112.43381234])
            ->assertOk()
            ->assertJsonPath('message', 'Lokasi Toko Baru tersimpan.')
            ->assertJsonPath('data.id', $outlet->id);

        $outlet->refresh();
        $this->assertEqualsWithDelta(-7.4722123, (float) $outlet->latitude, 0.00000001);
        $this->assertEqualsWithDelta(112.4338123, (float) $outlet->longitude, 0.00000001);
        $this->assertSame($this->master->id, $outlet->location_updated_by);
        $this->assertTrue($outlet->location_updated_at->equalTo(Carbon::parse('2026-11-12 10:30:00')));
        $this->assertSame($this->master->id, $outlet->locationUpdater->id);

        Carbon::setTestNow();
    }

    public function test_patch_location_rejects_out_of_range_coordinates(): void
    {
        $outlet = Outlet::factory()->withoutLocation()->create(['area_id' => $this->area->id]);

        $this->actingAs($this->master)
            ->patchJson(route('master.outlets.location', $outlet), ['latitude' => -91, 'longitude' => 181])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'latitude' => 'Latitude harus di antara -90 dan 90.',
                'longitude' => 'Longitude harus di antara -180 dan 180.',
            ]);

        $this->actingAs($this->master)
            ->patchJson(route('master.outlets.location', $outlet), ['latitude' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);

        $outlet->refresh();
        $this->assertNull($outlet->latitude);
        $this->assertNull($outlet->location_updated_by);
    }

    public function test_patch_location_on_deleted_outlet_is_not_found(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id]);
        $outlet->delete();

        $this->actingAs($this->master)
            ->patchJson(route('master.outlets.location', $outlet), ['latitude' => -7.4, 'longitude' => 112.4])
            ->assertNotFound();
    }

    // ---------------------------------------------------------------------
    // Sidebar & form outlet
    // ---------------------------------------------------------------------

    public function test_sidebar_links_to_tagging_map(): void
    {
        $this->actingAs($this->master)->get(route('master.dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('master.tagging-map.index').'"', false);
    }

    public function test_outlet_form_has_location_picker(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id, 'latitude' => -7.4722, 'longitude' => 112.4338]);

        $this->actingAs($this->master)->get(route('master.outlets.create'))
            ->assertOk()
            ->assertSee('x-data="locationPicker(', false)
            ->assertSee('Hapus titik')
            ->assertSee('Gunakan lokasi saya')
            ->assertDontSee('Titik lokasi bisa dipilih lewat peta di tahap berikutnya');

        $this->actingAs($this->master)->get(route('master.outlets.edit', $outlet))
            ->assertOk()
            ->assertSee('name="latitude"', false)
            ->assertSee('value="-7.4722000"', false);
    }

    // ---------------------------------------------------------------------
    // Filter Area & jumlah outlet tanpa titik
    // ---------------------------------------------------------------------

    public function test_outlets_json_area_filter_counts_outlets_without_coordinates(): void
    {
        $jombang = Area::factory()->create(['name' => 'Jombang']);
        $withPoint = Outlet::factory()->count(3)->create(['area_id' => $this->area->id]);
        $noPoint = Outlet::factory()->count(2)->withoutLocation()->create(['area_id' => $this->area->id]);
        Outlet::factory()->count(4)->create(['area_id' => $jombang->id]);

        $response = $this->actingAs($this->master)
            ->getJson(route('master.tagging-map.outlets', ['area' => $this->area->id, 'aktif' => 'semua']))
            ->assertOk()
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.located', 3)
            ->assertJsonPath('meta.unlocated', 2);

        $data = collect($response->json('data'));
        // Marker = outlet berkoordinat sesuai filter; outlet tanpa titik ikut dikirim (latitude null).
        $this->assertEqualsCanonicalizing($withPoint->modelKeys(),
            $data->whereNotNull('latitude')->pluck('id')->all());
        $this->assertEqualsCanonicalizing($noPoint->modelKeys(),
            $data->whereNull('latitude')->pluck('id')->all());
        $this->assertTrue($data->every(fn ($o) => $o['area'] === 'Kota Mojokerto'));
    }

    public function test_outlets_json_for_area_without_outlets_is_empty(): void
    {
        $empty = Area::factory()->create(['name' => 'Area Kosong']);
        Outlet::factory()->create(['area_id' => $this->area->id]);

        $this->actingAs($this->master)
            ->getJson(route('master.tagging-map.outlets', ['area' => $empty->id]))
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.located', 0);
    }

    public function test_page_uses_searchable_area_filter_with_selected_area_from_url(): void
    {
        $jombang = Area::factory()->create(['name' => 'Jombang']);

        $html = $this->actingAs($this->master)
            ->get(route('master.tagging-map.index', ['area' => $jombang->id]))
            ->assertOk()
            ->assertSee('data-filter-client', false)
            ->assertSee('Semua area')
            ->assertSee('x-on:filter-bar:change="applyFilters($event.detail)"', false)
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<input type="hidden"[^>]*name="area"[^>]*value="'.$jombang->id.'"[^>]*data-searchable-select/s', $html);
        $this->assertMatchesRegularExpression('/x-text="selectedLabel[^"]*">Jombang<\/span>/', $html);
        // Tombol "Filter" untuk mobile.
        $this->assertStringContainsString('aria-controls="map-filters"', $html);
    }
}
