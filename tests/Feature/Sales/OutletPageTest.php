<?php

namespace Tests\Feature\Sales;

use App\Enums\OutletOrderStatus;
use App\Models\Area;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use App\Services\ApprovalInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Panel Sales: outlet di area kerja, daftar outlet baru, ajukan perubahan data. */
class OutletPageTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sales = User::factory()->withArea($this->area)->create();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Warung Bu Sri', 'type' => 'warung', 'owner_name' => 'Sri Wahyuni', 'phone' => '0812-3456-7890',
            'address' => 'Jl. Majapahit 10, Mojokerto', 'latitude' => '-7,4720', 'longitude' => '112.4330',
        ], $override);
    }

    public function test_list_shows_only_outlets_in_current_area(): void
    {
        Outlet::factory()->create(['name' => 'Toko Dalam Area', 'area_id' => $this->area->id]);
        $outside = Outlet::factory()->create(['name' => 'Toko Luar Area']);

        $this->actingAs($this->sales)->get(route('sales.outlets.index'))
            ->assertOk()->assertSee('Toko Dalam Area')->assertDontSee('Toko Luar Area');

        $this->actingAs($this->sales)->get(route('sales.outlets.show', $outside))->assertNotFound();
    }

    public function test_sales_registers_new_outlet_in_current_area(): void
    {
        $this->actingAs($this->sales)->get(route('sales.outlets.create'))->assertOk()->assertSee('Daftarkan Outlet Baru');

        // Lokasi wajib.
        $this->actingAs($this->sales)->from(route('sales.outlets.create'))
            ->post(route('sales.outlets.store'), $this->payload(['latitude' => '', 'longitude' => '']))
            ->assertSessionHasErrors(['latitude', 'longitude']);

        $this->actingAs($this->sales)->post(route('sales.outlets.store'), $this->payload())->assertRedirect();

        $outlet = Outlet::sole();
        $this->assertSame($this->area->id, $outlet->area_id);
        $this->assertSame(OutletOrderStatus::BelumOrder, $outlet->order_status);
        $this->assertSame('08123456789'.'0', $outlet->phone);
        $this->assertSame($this->sales->id, $outlet->created_by);
        $this->assertEqualsWithDelta(-7.472, (float) $outlet->latitude, 0.0001);
        $this->assertStringStartsWith('OUT-', $outlet->code);

        $this->actingAs($this->sales)->get(route('sales.outlets.show', $outlet))
            ->assertOk()->assertSee('Warung Bu Sri')->assertSee('Belum order')->assertSee('Kunjungi (check-in)');
    }

    public function test_change_request_goes_to_master_approval(): void
    {
        $master = User::factory()->master()->create();
        $outlet = Outlet::factory()->create(['name' => 'Toko Lama', 'area_id' => $this->area->id, 'phone' => '081111111111']);

        $this->actingAs($this->sales)->get(route('sales.outlets.change-request.edit', $outlet))->assertOk()->assertSee('Ajukan Perubahan Data');

        // Tanpa perubahan -> ditolak.
        $same = ['name' => $outlet->name, 'type' => $outlet->type->value, 'owner_name' => $outlet->owner_name, 'phone' => $outlet->phone,
            'address' => $outlet->address, 'latitude' => $outlet->latitude, 'longitude' => $outlet->longitude, 'reason' => 'Cek ulang data'];
        $this->actingAs($this->sales)->from(route('sales.outlets.change-request.edit', $outlet))
            ->post(route('sales.outlets.change-request.store', $outlet), $same)
            ->assertSessionHasErrors('changes');

        $this->actingAs($this->sales)->post(route('sales.outlets.change-request.store', $outlet), array_merge($same, [
            'phone' => '082222222222', 'reason' => 'Nomor pemilik ganti',
        ]))->assertRedirect(route('sales.outlets.show', $outlet));

        $request = OutletChangeRequest::sole();
        $this->assertSame(['phone'], array_keys($request->changes));
        $this->assertSame('081111111111', $outlet->fresh()->phone); // belum berubah

        $this->actingAs($this->sales)->get(route('sales.outlets.show', $outlet))
            ->assertSee('Perubahan data sedang menunggu approval Master.')->assertDontSee('Ajukan perubahan data');
        $this->actingAs($this->sales)->get(route('sales.outlets.change-request.edit', $outlet))->assertRedirect(route('sales.outlets.show', $outlet));

        app(ApprovalInboxService::class)->decide('outlet_change', $request->id, $master, 'approved');
        $this->assertSame('082222222222', $outlet->fresh()->phone);
    }
}
