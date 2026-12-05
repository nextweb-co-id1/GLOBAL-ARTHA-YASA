<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\Attendance;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LiveLocationTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        // Sabtu 28 Nov 2026, 14.00 WIB.
        Carbon::setTestNow(CarbonImmutable::parse('2026-11-28 14:00', self::TZ));

        $this->master = User::factory()->master()->create();
        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function wib(string $time, string $date = '2026-11-28'): CarbonImmutable
    {
        return CarbonImmutable::parse("{$date} {$time}", self::TZ)->utc();
    }

    private function attendance(User $user, array $attrs = [], string $date = '2026-11-28'): Attendance
    {
        return Attendance::factory()->create(array_merge([
            'user_id' => $user->id,
            'area_id' => $this->area->id,
            'date' => $date,
            'check_in_at' => $this->wib('07:45', $date),
            'check_in_latitude' => -7.40,
            'check_in_longitude' => 112.40,
            'check_out_at' => null,
        ], $attrs));
    }

    private function visit(User $user, Outlet $outlet, array $attrs = []): Visit
    {
        return Visit::factory()->create(array_merge([
            'user_id' => $user->id,
            'outlet_id' => $outlet->id,
            'check_in_at' => $this->wib('10:00'),
            'check_in_latitude' => -7.45,
            'check_in_longitude' => 112.45,
        ], $attrs));
    }

    private function rows(array $query = []): array
    {
        return $this->actingAs($this->master)
            ->getJson(route('master.tagging-map.live-data', $query))
            ->assertOk()
            ->json('data');
    }

    private function rowFor(array $rows, User $user): ?array
    {
        return collect($rows)->firstWhere('id', $user->id);
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    public function test_master_can_open_live_page(): void
    {
        $this->actingAs($this->master)->get(route('master.tagging-map.live'))
            ->assertOk()
            ->assertSee('Sharelive Pengguna')
            ->assertSee('x-data="liveLocationMap(', false)
            ->assertSee(str_replace('/', '\\\\\\/', route('master.tagging-map.live-data')), false) // @js meng-escape "/"
            ->assertSee(route('master.tagging-map.index'), false);
    }

    public function test_outlet_tagging_map_links_to_live_view(): void
    {
        $this->actingAs($this->master)->get(route('master.tagging-map.index'))
            ->assertOk()
            ->assertSee(route('master.tagging-map.live'), false)
            ->assertSee('Sharelive Pengguna');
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

        $this->actingAs($user)->get(route('master.tagging-map.live'))->assertForbidden();
        $this->actingAs($user)->getJson(route('master.tagging-map.live-data'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('master.tagging-map.live'))->assertRedirect(route('login'));
        $this->getJson(route('master.tagging-map.live-data'))->assertUnauthorized();
    }

    // ---------------------------------------------------------------------
    // Data
    // ---------------------------------------------------------------------

    public function test_json_shape(): void
    {
        $sales = User::factory()->create(['name' => 'Budi Sales']);
        $this->attendance($sales);

        $this->actingAs($this->master)->getJson(route('master.tagging-map.live-data'))
            ->assertOk()
            ->assertJsonStructure([
                'data' => [[
                    'id', 'name', 'role', 'role_label', 'area_id', 'area', 'has_location', 'latitude', 'longitude',
                    'source', 'source_label', 'recorded_at', 'time', 'date', 'is_today', 'in_visit', 'visit',
                ]],
                'meta' => ['generated_at', 'periode', 'total', 'located', 'in_visit'],
            ])
            ->assertJsonPath('data.0.name', 'Budi Sales')
            ->assertJsonPath('data.0.role', 'sales')
            ->assertJsonPath('data.0.role_label', 'Sales')
            ->assertJsonPath('data.0.area', 'Kota Mojokerto')
            ->assertJsonPath('data.0.has_location', true)
            ->assertJsonPath('data.0.latitude', -7.4)
            ->assertJsonPath('data.0.longitude', 112.4)
            ->assertJsonPath('data.0.source', 'absen_masuk')
            ->assertJsonPath('data.0.source_label', 'Absen pagi')
            ->assertJsonPath('data.0.time', '07.45')
            ->assertJsonPath('data.0.is_today', true)
            ->assertJsonPath('data.0.in_visit', false)
            ->assertJsonPath('data.0.visit', null)
            ->assertJsonPath('meta.periode', 'today')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.located', 1);
    }

    public function test_latest_point_is_the_newest_of_attendance_and_visit(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id, 'name' => 'Toko Makmur']);

        // Sales: absen pagi 07.45, check-in kunjungan 10.00 (selesai 10.20 tanpa titik check-out).
        $sales = User::factory()->create();
        $this->attendance($sales);
        $this->visit($sales, $outlet, ['status' => 'selesai', 'check_out_at' => $this->wib('10:20'), 'result' => 'ada_order']);

        // ASM: check-in kunjungan 09.00, lalu absen pulang 13.30 (paling akhir).
        $asm = User::factory()->asm()->create();
        $this->visit($asm, $outlet, ['check_in_at' => $this->wib('09:00'), 'status' => 'selesai', 'check_out_at' => $this->wib('09:30')]);
        $this->attendance($asm, [
            'check_out_at' => $this->wib('13:30'),
            'check_out_latitude' => -7.50,
            'check_out_longitude' => 112.50,
        ]);

        $rows = $this->rows();

        $s = $this->rowFor($rows, $sales);
        $this->assertSame('kunjungan_masuk', $s['source']);
        $this->assertSame('Check-in outlet Toko Makmur', $s['source_label']);
        $this->assertSame('10.00', $s['time']);
        $this->assertEqualsWithDelta(-7.45, $s['latitude'], 1e-7);

        $a = $this->rowFor($rows, $asm);
        $this->assertSame('absen_pulang', $a['source']);
        $this->assertSame('Absen pulang', $a['source_label']);
        $this->assertSame('13.30', $a['time']);
        $this->assertEqualsWithDelta(112.5, $a['longitude'], 1e-7);

        // Terbaru di urutan pertama.
        $this->assertSame($asm->id, $rows[0]['id']);
    }

    public function test_visit_check_out_point_and_sales_evening_label(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id, 'name' => 'Toko Jaya']);
        $sales = User::factory()->create();
        $this->visit($sales, $outlet, [
            'status' => 'selesai',
            'check_out_at' => $this->wib('11:00'),
            'check_out_latitude' => -7.46,
            'check_out_longitude' => 112.46,
            'result' => 'tidak_order',
        ]);

        $row = $this->rowFor($this->rows(), $sales);
        $this->assertSame('kunjungan_keluar', $row['source']);
        $this->assertSame('Check-out outlet Toko Jaya', $row['source_label']);

        $this->attendance($sales, [
            'check_out_at' => $this->wib('12:00'),
            'check_out_latitude' => -7.47,
            'check_out_longitude' => 112.47,
        ]);
        $this->assertSame('Absen sore', $this->rowFor($this->rows(), $sales)['source_label']);
    }

    public function test_running_visit_is_flagged(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->area->id, 'name' => 'Toko Sentosa']);
        $sales = User::factory()->create();
        $visit = $this->visit($sales, $outlet, ['check_in_at' => $this->wib('13:15')]);

        $row = $this->rowFor($this->rows(), $sales);
        $this->assertTrue($row['in_visit']);
        $this->assertSame('Toko Sentosa', $row['visit']['outlet']);
        $this->assertSame('13.15', $row['visit']['since']);
        $this->assertSame(route('master.visits.show', $visit), $row['visit']['url']);
    }

    public function test_inactive_unapproved_and_non_field_users_are_excluded(): void
    {
        $active = User::factory()->create();
        $inactive = User::factory()->inactive()->create();
        $pending = User::factory()->pending()->create();
        $logistik = User::factory()->logistik()->create();

        foreach ([$active, $inactive, $pending, $logistik] as $u) {
            $this->attendance($u);
        }
        $this->attendance($this->master);

        $ids = collect($this->rows())->pluck('id')->all();

        $this->assertSame([$active->id], $ids);
    }

    public function test_user_without_point_today_is_listed_without_location(): void
    {
        $sales = User::factory()->withArea($this->area)->create();
        // Titik kemarin: tidak dihitung untuk periode "hari ini".
        $this->attendance($sales, ['check_in_at' => $this->wib('07:45', '2026-11-27')], '2026-11-27');

        $row = $this->rowFor($this->rows(), $sales);
        $this->assertFalse($row['has_location']);
        $this->assertNull($row['latitude']);
        $this->assertNull($row['source']);
        $this->assertSame('Kota Mojokerto', $row['area']);

        // Periode 7 hari: titik kemarin dipakai, ditandai bukan hari ini.
        $row = $this->rowFor($this->rows(['periode' => '7d']), $sales);
        $this->assertTrue($row['has_location']);
        $this->assertFalse($row['is_today']);
        $this->assertSame('2026-11-27', $row['date']);
    }

    public function test_filters_by_role_and_area(): void
    {
        $other = Area::factory()->create(['name' => 'Kab. Jombang']);
        $sales = User::factory()->create();
        $asm = User::factory()->asm()->create();
        $this->attendance($sales);
        $this->attendance($asm, ['area_id' => $other->id]);

        $this->assertSame([$asm->id], collect($this->rows(['role' => 'asm']))->pluck('id')->all());
        $this->assertSame([$sales->id], collect($this->rows(['area' => $this->area->id]))->pluck('id')->all());
        $this->assertSame([], $this->rows(['role' => 'sales', 'area' => $other->id]));

        // Nilai tidak valid diabaikan.
        $this->assertCount(2, $this->rows(['role' => 'master', 'periode' => 'x', 'area' => 'abc']));
    }

    // ---------------------------------------------------------------------
    // Status Aktif / Tidak aktif & data sensitif
    // ---------------------------------------------------------------------

    public function test_status_is_active_within_five_minutes_and_inactive_after(): void
    {
        // Sekarang 14.00 WIB (setUp).
        $fresh = User::factory()->create(['name' => 'A Fresh']);
        $edge = User::factory()->create(['name' => 'B Edge']);
        $stale = User::factory()->asm()->create(['name' => 'C Stale']);
        $none = User::factory()->create(['name' => 'D None']);
        $this->attendance($fresh, ['check_in_at' => $this->wib('13:58')]);
        $this->attendance($edge, ['check_in_at' => $this->wib('13:55')]);
        $this->attendance($stale, ['check_in_at' => $this->wib('13:20')]);

        $rows = $this->rows();
        $this->assertSame(['aktif', 2], [$this->rowFor($rows, $fresh)['status'], $this->rowFor($rows, $fresh)['minutes_ago']]);
        $this->assertSame(['aktif', 5], [$this->rowFor($rows, $edge)['status'], $this->rowFor($rows, $edge)['minutes_ago']]);
        $this->assertSame(['tidak_aktif', 40], [$this->rowFor($rows, $stale)['status'], $this->rowFor($rows, $stale)['minutes_ago']]);
        $this->assertNull($this->rowFor($rows, $none)['status']);
        $this->assertFalse($this->rowFor($rows, $none)['has_location']);

        // Waktu berjalan: 1 detik melewati batas 5 menit -> tidak aktif.
        Carbon::setTestNow(CarbonImmutable::parse('2026-11-28 14:00:01', self::TZ));
        $rows = $this->rows();
        $this->assertSame('tidak_aktif', $this->rowFor($rows, $edge)['status']);
        $this->assertSame('aktif', $this->rowFor($rows, $fresh)['status']);

        $this->actingAs($this->master)->getJson(route('master.tagging-map.live-data'))
            ->assertJsonPath('meta.active', 1)
            ->assertJsonPath('meta.active_minutes', 5);
    }

    public function test_points_before_period_start_are_not_shown(): void
    {
        // Batas tampil = awal periode: "Hari ini" mulai 00.00 WIB.
        $user = User::factory()->create();
        $this->attendance($user, ['check_in_at' => $this->wib('23:50', '2026-11-27')], '2026-11-27');

        $row = $this->rowFor($this->rows(), $user);
        $this->assertFalse($row['has_location']);
        $this->assertNull($row['latitude']);
        $this->assertTrue($this->rowFor($this->rows(['periode' => '7d']), $user)['has_location']);
    }

    public function test_live_json_has_no_sensitive_fields(): void
    {
        $user = User::factory()->asm()->create([
            'name' => 'Asm Rahasia',
            'nik' => '3516012345678901',
            'phone' => '081299998888',
            'email' => 'rahasia@example.com',
            'bni_account_number' => '9876543210',
            'account_holder_name' => 'Pemilik Rekening',
        ]);
        $this->attendance($user, ['check_in_at' => $this->wib('13:59')]);

        $response = $this->actingAs($this->master)->getJson(route('master.tagging-map.live-data', ['area' => $this->area->id]))
            ->assertOk();

        $this->assertSame([
            'id', 'name', 'role', 'role_label', 'area_id', 'area', 'has_location', 'latitude', 'longitude',
            'source', 'source_label', 'recorded_at', 'time', 'date', 'is_today', 'minutes_ago', 'status',
            'in_visit', 'visit',
        ], array_keys($response->json('data.0')));

        foreach (['3516012345678901', '081299998888', 'rahasia@example.com', '9876543210', 'Pemilik Rekening', 'username', 'password', 'nik'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
    }

    public function test_live_page_uses_searchable_area_filter(): void
    {
        $html = $this->actingAs($this->master)
            ->get(route('master.tagging-map.live', ['area' => $this->area->id]))
            ->assertOk()
            ->assertSee('data-filter-client', false)
            ->assertSee('x-on:filter-bar:change="applyFilters($event.detail)"', false)
            ->assertSee('aria-controls="live-filters"', false)
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<input type="hidden"[^>]*name="area"[^>]*value="'.$this->area->id.'"[^>]*data-searchable-select/s', $html);
    }
}
