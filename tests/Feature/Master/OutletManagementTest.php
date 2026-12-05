<?php

namespace Tests\Feature\Master;

use App\Enums\OutletOrderStatus;
use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OutletManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->master = User::factory()->master()->create(['name' => 'Master', 'username' => 'master']);
        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Toko Sumber Rejeki',
            'owner_name' => 'Hartono',
            'phone' => '0812 3456 7890',
            'type' => 'toko',
            'area_id' => $this->area->id,
            'address' => 'Jl. Majapahit No. 112, Mojokerto',
            'latitude' => '-7.4722',
            'longitude' => '112.4338',
            'order_status' => 'belum_order',
            'is_active' => '1',
            'notes' => 'Dekat alun-alun',
        ];
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonMasterRoles(): array
    {
        return [
            'asm' => ['asm'],
            'sales' => ['sales'],
            'logistik' => ['logistik'],
        ];
    }

    #[DataProvider('nonMasterRoles')]
    public function test_non_master_roles_are_forbidden(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id]);

        $this->actingAs($user)->get(route('master.outlets.index'))->assertForbidden();
        $this->actingAs($user)->get(route('master.outlets.create'))->assertForbidden();
        $this->actingAs($user)->post(route('master.outlets.store'), $this->payload())->assertForbidden();
        $this->actingAs($user)->get(route('master.outlets.show', $outlet))->assertForbidden();
        $this->actingAs($user)->get(route('master.outlets.edit', $outlet))->assertForbidden();
        $this->actingAs($user)->put(route('master.outlets.update', $outlet), $this->payload())->assertForbidden();
        $this->actingAs($user)->patch(route('master.outlets.status', $outlet))->assertForbidden();
        $this->actingAs($user)->delete(route('master.outlets.destroy', $outlet))->assertForbidden();

        $this->assertNotSoftDeleted($outlet);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('master.outlets.index'))->assertRedirect(route('login'));
    }

    // ---------------------------------------------------------------------
    // CRUD
    // ---------------------------------------------------------------------

    public function test_master_can_view_pages(): void
    {
        $outlet = Outlet::factory()->roo()->create(['area_id' => $this->area->id, 'name' => 'Toko Maju Jaya']);

        $this->actingAs($this->master)->get(route('master.outlets.index'))
            ->assertOk()->assertSee('Toko Maju Jaya')->assertSee($outlet->code);
        $this->actingAs($this->master)->get(route('master.outlets.create'))
            ->assertOk()->assertSee('Tambah Outlet');
        $this->actingAs($this->master)->get(route('master.outlets.show', $outlet))
            ->assertOk()->assertSee('Toko Maju Jaya')->assertSee('Buka di Google Maps');
        $this->actingAs($this->master)->get(route('master.outlets.edit', $outlet))
            ->assertOk()->assertSee($outlet->code);
    }

    public function test_master_can_create_outlet(): void
    {
        $response = $this->actingAs($this->master)->post(route('master.outlets.store'), $this->payload());

        $response->assertRedirect(route('master.outlets.index'))
            ->assertSessionHas('success', 'Outlet Toko Sumber Rejeki (OUT-0001) berhasil ditambahkan.');

        $outlet = Outlet::sole();
        $this->assertSame('OUT-0001', $outlet->code);
        $this->assertSame('081234567890', $outlet->phone);
        $this->assertSame(OutletOrderStatus::BelumOrder, $outlet->order_status);
        $this->assertSame($this->master->id, $outlet->created_by);
        $this->assertTrue($outlet->has_location);
        $this->assertEqualsWithDelta(-7.4722, (float) $outlet->latitude, 0.0000001);
    }

    public function test_master_can_create_outlet_without_location(): void
    {
        $this->actingAs($this->master)
            ->post(route('master.outlets.store'), $this->payload(['latitude' => '', 'longitude' => '']))
            ->assertSessionHasNoErrors();

        $this->assertFalse(Outlet::sole()->has_location);
    }

    public function test_master_can_update_outlet_and_code_is_unchanged(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id]);
        $code = $outlet->code;

        $this->actingAs($this->master)
            ->put(route('master.outlets.update', $outlet), $this->payload([
                'name' => 'Toko Baru',
                'order_status' => 'noo',
                'code' => 'OUT-9999',
            ]))
            ->assertRedirect(route('master.outlets.index'))
            ->assertSessionHas('success', "Outlet Toko Baru ({$code}) berhasil diperbarui.");

        $outlet->refresh();
        $this->assertSame('Toko Baru', $outlet->name);
        $this->assertSame(OutletOrderStatus::Noo, $outlet->order_status);
        $this->assertSame($code, $outlet->code);
    }

    public function test_master_can_toggle_status(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id]);

        $this->actingAs($this->master)->patch(route('master.outlets.status', $outlet))->assertSessionHas('success');
        $this->assertFalse($outlet->refresh()->is_active);

        $this->actingAs($this->master)->patch(route('master.outlets.status', $outlet));
        $this->assertTrue($outlet->refresh()->is_active);
    }

    public function test_master_can_soft_delete_outlet(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id]);

        $this->actingAs($this->master)->delete(route('master.outlets.destroy', $outlet))
            ->assertRedirect(route('master.outlets.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted($outlet);
        $this->actingAs($this->master)->get(route('master.outlets.show', $outlet))->assertNotFound();
    }

    // ---------------------------------------------------------------------
    // Kode otomatis
    // ---------------------------------------------------------------------

    public function test_code_is_sequential_and_unique_including_deleted(): void
    {
        $a = Outlet::factory()->create(['area_id' => $this->area->id]);
        $b = Outlet::factory()->create(['area_id' => $this->area->id]);
        $this->assertSame(['OUT-0001', 'OUT-0002'], [$a->code, $b->code]);

        // Outlet terakhir dihapus: kodenya tetap dianggap terpakai.
        $b->delete();

        $this->actingAs($this->master)->post(route('master.outlets.store'), $this->payload());

        $this->assertSame('OUT-0003', Outlet::latest('id')->first()->code);
        $this->assertSame(3, Outlet::withTrashed()->distinct()->count('code'));
    }

    // ---------------------------------------------------------------------
    // Validasi
    // ---------------------------------------------------------------------

    public function test_inactive_area_is_rejected(): void
    {
        $inactive = Area::factory()->inactive()->create();

        $this->actingAs($this->master)
            ->post(route('master.outlets.store'), $this->payload(['area_id' => $inactive->id]))
            ->assertSessionHasErrors(['area_id' => 'Area harus area yang aktif.']);

        $this->assertSame(0, Outlet::count());
    }

    public function test_latitude_without_longitude_is_rejected(): void
    {
        $this->actingAs($this->master)
            ->post(route('master.outlets.store'), $this->payload(['latitude' => '-7.4722', 'longitude' => '']))
            ->assertSessionHasErrors(['longitude' => 'Longitude wajib diisi jika latitude diisi.']);

        $this->actingAs($this->master)
            ->post(route('master.outlets.store'), $this->payload(['latitude' => '', 'longitude' => '112.4338']))
            ->assertSessionHasErrors(['latitude' => 'Latitude wajib diisi jika longitude diisi.']);

        $this->assertSame(0, Outlet::count());
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->actingAs($this->master)
            ->post(route('master.outlets.store'), $this->payload([
                'name' => '',
                'phone' => '12345',
                'type' => 'pabrik',
                'address' => '',
                'latitude' => '-95',
                'longitude' => '200',
                'order_status' => 'ec',
            ]))
            ->assertSessionHasErrors(['name', 'phone', 'type', 'address', 'latitude', 'longitude', 'order_status']);
    }

    // ---------------------------------------------------------------------
    // Foto
    // ---------------------------------------------------------------------

    public function test_photo_upload_and_replacement(): void
    {
        $this->actingAs($this->master)->post(route('master.outlets.store'), $this->payload([
            'photo' => UploadedFile::fake()->image('depan.jpg', 800, 600),
        ]))->assertSessionHasNoErrors();

        $outlet = Outlet::sole();
        $oldPath = $outlet->photo_path;
        $this->assertStringStartsWith('outlets/', $oldPath);
        Storage::disk('public')->assertExists($oldPath);
        $this->assertNotNull($outlet->photo_url);

        // Ubah tanpa foto: foto lama tetap.
        $this->actingAs($this->master)->put(route('master.outlets.update', $outlet), $this->payload());
        $this->assertSame($oldPath, $outlet->refresh()->photo_path);

        // Ganti foto: foto lama dihapus.
        $this->actingAs($this->master)->put(route('master.outlets.update', $outlet), $this->payload([
            'photo' => UploadedFile::fake()->image('baru.png', 800, 600),
        ]))->assertSessionHasNoErrors();

        $newPath = $outlet->refresh()->photo_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertExists($newPath);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_photo_must_be_image_max_2mb(): void
    {
        $this->actingAs($this->master)->post(route('master.outlets.store'), $this->payload([
            'photo' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ]))->assertSessionHasErrors('photo');

        $this->actingAs($this->master)->post(route('master.outlets.store'), $this->payload([
            'photo' => UploadedFile::fake()->image('besar.jpg')->size(3000),
        ]))->assertSessionHasErrors(['photo' => 'Ukuran foto maksimal 2 MB.']);
    }

    // ---------------------------------------------------------------------
    // Statistik & filter
    // ---------------------------------------------------------------------

    public function test_stats_ec_equals_noo_plus_roo_and_only_counts_active(): void
    {
        Outlet::factory()->count(2)->create(['area_id' => $this->area->id]);
        Outlet::factory()->count(3)->noo()->create(['area_id' => $this->area->id]);
        Outlet::factory()->count(4)->roo()->create(['area_id' => $this->area->id]);
        Outlet::factory()->withoutLocation()->create(['area_id' => $this->area->id]);
        // Tidak dihitung: nonaktif & terhapus.
        Outlet::factory()->noo()->inactive()->create(['area_id' => $this->area->id]);
        Outlet::factory()->roo()->create(['area_id' => $this->area->id])->delete();

        $response = $this->actingAs($this->master)->get(route('master.outlets.index'))->assertOk();
        $stats = $response->viewData('stats');

        $this->assertSame(10, $stats['total']);
        $this->assertSame(3, $stats['belum_order']);
        $this->assertSame(3, $stats['noo']);
        $this->assertSame(4, $stats['roo']);
        $this->assertSame($stats['noo'] + $stats['roo'], $stats['ec']);
        $this->assertSame(7, $stats['ec']);
        $this->assertSame(1, $stats['without_location']);

        $response->assertSee('1 outlet belum punya titik lokasi.');
    }

    public function test_ec_filter_shows_only_noo_and_roo(): void
    {
        $belum = Outlet::factory()->create(['area_id' => $this->area->id]);
        $noo = Outlet::factory()->noo()->create(['area_id' => $this->area->id]);
        $roo = Outlet::factory()->roo()->create(['area_id' => $this->area->id]);

        $outlets = $this->actingAs($this->master)
            ->get(route('master.outlets.index', ['status' => 'ec']))
            ->assertOk()
            ->viewData('outlets');

        $ids = collect($outlets->items())->pluck('id')->sort()->values()->all();
        $this->assertSame([$noo->id, $roo->id], $ids);
        $this->assertNotContains($belum->id, $ids);
    }

    public function test_empty_state_has_no_add_button(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.outlets.index'))->assertOk();

        $response->assertSee('Belum ada outlet.')
            ->assertSee('Tambahkan outlet lewat tombol Tambah Outlet di atas.')
            ->assertDontSee('Hapus filter')
            ->assertDontSee('Terapkan</button>', false);
        // Tombol "Tambah Outlet" hanya di header.
        $this->assertSame(1, substr_count($response->getContent(), 'href="'.route('master.outlets.create').'"'));
    }

    public function test_filter_row_is_automatic_and_shows_clear_link_only_when_filtered(): void
    {
        Outlet::factory()->create(['area_id' => $this->area->id, 'name' => 'Toko Alpha']);

        $this->actingAs($this->master)->get(route('master.outlets.index'))
            ->assertOk()
            ->assertSee('dari 1 outlet')
            ->assertDontSee('Hapus filter')
            ->assertDontSee('Hanya yang belum punya titik lokasi')
            ->assertDontSee('name="tanpa_lokasi"', false);

        $response = $this->actingAs($this->master)->get(route('master.outlets.index', ['q' => 'Zeta']));
        
        $response->assertOk()
            ->assertSee('Tidak ada outlet yang cocok dengan filter.')
            ->assertSee('Hapus filter');
        
        // When no results, pagination summary should not show "X dari Y outlet"
        $this->assertStringNotContainsString('dari 1 outlet', $response->getContent());

        // Filter tanpa lokasi (dari link alert) tetap terbawa sebagai input tersembunyi.
        $this->actingAs($this->master)->get(route('master.outlets.index', ['tanpa_lokasi' => 1]))
            ->assertOk()
            ->assertSee('<input type="hidden" name="tanpa_lokasi" value="1">', false)
            ->assertSee('Hapus filter');
    }

    public function test_other_filters(): void
    {
        $otherArea = Area::factory()->create();
        $a = Outlet::factory()->create(['area_id' => $this->area->id, 'name' => 'Toko Alpha', 'type' => 'warung']);
        $b = Outlet::factory()->withoutLocation()->inactive()->create(['area_id' => $otherArea->id, 'name' => 'Toko Beta']);

        $ids = fn (array $query) => collect($this->actingAs($this->master)
            ->get(route('master.outlets.index', $query))->viewData('outlets')->items())->pluck('id')->all();

        $this->assertSame([$a->id], $ids(['q' => 'Alpha']));
        $this->assertSame([$a->id], $ids(['q' => $a->code]));
        $this->assertSame([$b->id], $ids(['area' => $otherArea->id]));
        $this->assertSame([$a->id], $ids(['type' => 'warung']));
        $this->assertSame([$b->id], $ids(['aktif' => 'nonaktif']));
        $this->assertSame([$b->id], $ids(['tanpa_lokasi' => 1]));
    }

    public function test_area_filter_works_via_url_parameter(): void
    {
        $mojokerto = Area::factory()->create(['name' => 'Mojokerto']);
        $surabaya = Area::factory()->create(['name' => 'Surabaya']);
        
        $mojoOutlet = Outlet::factory()->create(['area_id' => $mojokerto->id, 'name' => 'Toko Mojo']);
        $sbyOutlet = Outlet::factory()->create(['area_id' => $surabaya->id, 'name' => 'Toko Sby']);

        // Test filter dengan area_id Mojokerto
        $response = $this->actingAs($this->master)
            ->get(route('master.outlets.index', ['area' => $mojokerto->id]))
            ->assertOk();

        $outlets = $response->viewData('outlets');
        $ids = collect($outlets->items())->pluck('id')->all();

        $this->assertSame([$mojoOutlet->id], $ids);
        $this->assertNotContains($sbyOutlet->id, $ids);
        
        // Cek filter terpilih di view data
        $this->assertSame((string) $mojokerto->id, $response->viewData('filters')['area']);
    }

    public function test_area_filter_persists_in_pagination_links(): void
    {
        $mojokerto = Area::factory()->create(['name' => 'Mojokerto']);
        
        // Buat 15 outlet di area Mojokerto (melebihi PER_PAGE = 10)
        Outlet::factory()->count(15)->create(['area_id' => $mojokerto->id]);
        
        // Buat 5 outlet di area lain (tidak boleh muncul)
        Outlet::factory()->count(5)->create(['area_id' => $this->area->id]);

        $response = $this->actingAs($this->master)
            ->get(route('master.outlets.index', ['area' => $mojokerto->id]))
            ->assertOk();

        $outlets = $response->viewData('outlets');
        
        // Halaman 1: 10 outlet dari Mojokerto
        $this->assertCount(10, $outlets->items());
        $this->assertSame(15, $outlets->total());
        
        // Cek URL pagination mengandung area parameter
        $paginationUrl = $outlets->url(2);
        $this->assertStringContainsString('area='.$mojokerto->id, $paginationUrl);
        $this->assertStringContainsString('page=2', $paginationUrl);
    }

    public function test_area_filter_page_shows_selected_area_and_only_its_outlets(): void
    {
        $mojokerto = Area::factory()->create(['name' => 'Mojokerto']);
        $surabaya = Area::factory()->create(['name' => 'Surabaya']);
        Outlet::factory()->create(['area_id' => $mojokerto->id, 'name' => 'Toko Mojo Jaya']);
        Outlet::factory()->create(['area_id' => $surabaya->id, 'name' => 'Toko Sby Makmur']);

        $html = $this->actingAs($this->master)
            ->get(route('master.outlets.index', ['area' => $mojokerto->id]))
            ->assertOk()
            ->assertSee('Toko Mojo Jaya')
            ->assertDontSee('Toko Sby Makmur')
            ->getContent();

        // Input hidden membawa nilai area & dikenali filter-bar; label area tampil terpilih.
        $this->assertMatchesRegularExpression(
            '/<input type="hidden"[^>]*name="area"[^>]*value="'.$mojokerto->id.'"[^>]*data-searchable-select/s',
            $html,
        );
        $this->assertMatchesRegularExpression('/x-text="selectedLabel[^"]*">Mojokerto<\/span>/', $html);
        // Filter-bar langsung memfilter saat input hidden searchable-select berubah.
        $this->assertStringContainsString('input[data-searchable-select]', $html);
    }

    public function test_area_filter_pagination_links_in_page_carry_area(): void
    {
        $mojokerto = Area::factory()->create(['name' => 'Mojokerto']);
        Outlet::factory()->count(15)->create(['area_id' => $mojokerto->id]);
        Outlet::factory()->count(5)->create(['area_id' => $this->area->id]);

        $html = $this->actingAs($this->master)
            ->get(route('master.outlets.index', ['area' => $mojokerto->id]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/href="[^"]*area='.$mojokerto->id.'[^"]*page=2"/', html_entity_decode($html));

        $page2 = $this->actingAs($this->master)
            ->get(route('master.outlets.index', ['area' => $mojokerto->id, 'page' => 2]))
            ->assertOk()
            ->viewData('outlets');
        $this->assertCount(5, $page2->items());
        $this->assertTrue(collect($page2->items())->every(fn ($o) => $o->area_id === $mojokerto->id));
    }

    public function test_unknown_area_value_shows_placeholder(): void
    {
        $this->actingAs($this->master)
            ->get(route('master.outlets.index', ['area' => 999999]))
            ->assertOk()
            ->assertSee('Pilih area');
    }
}
