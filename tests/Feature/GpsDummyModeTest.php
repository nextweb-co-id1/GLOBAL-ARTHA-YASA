<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mode testing GPS dummy (config visits.gps_dummy): hanya aktif bila dinyalakan dan APP_ENV=local. */
class GpsDummyModeTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sales = User::factory()->withArea(Area::factory()->create())->create();
    }

    public function test_off_by_default(): void
    {
        config(['visits.gps_dummy' => false]);

        $this->actingAs($this->sales)->get(route('sales.attendance.index'))
            ->assertOk()->assertDontSee('__GPS_DUMMY__', false);
    }

    public function test_on_in_local_replaces_geolocation_with_default_point(): void
    {
        config(['visits.gps_dummy' => true, 'visits.gps_dummy_lat' => -7.1, 'visits.gps_dummy_lng' => 112.2]);
        $this->app['env'] = 'local';

        $this->actingAs($this->sales)->get(route('sales.attendance.index'))
            ->assertOk()
            ->assertSee('__GPS_DUMMY__', false)
            ->assertSee('GPS DUMMY (mode testing)', false)
            ->assertSee('-7.1', false)->assertSee('112.2', false);
    }

    public function test_never_active_outside_local(): void
    {
        config(['visits.gps_dummy' => true]);
        $this->app['env'] = 'production';

        $this->actingAs($this->sales)->get(route('sales.attendance.index'))
            ->assertOk()->assertDontSee('__GPS_DUMMY__', false);
    }

    public function test_check_in_page_exposes_outlet_point_as_dummy_target(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->sales->area_id, 'latitude' => -7.475, 'longitude' => 112.4402]);

        $this->actingAs($this->sales)->get(route('sales.visits.check-in', $outlet))
            ->assertOk()
            ->assertSee('data-gps-dummy-lat="-7.475', false)
            ->assertSee('data-gps-dummy-lng="112.4402', false);
    }
}
