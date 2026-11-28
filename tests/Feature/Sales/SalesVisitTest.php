<?php

namespace Tests\Feature\Sales;

use App\Enums\DailyTaskStatus;
use App\Enums\VisitStatus;
use App\Models\Area;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPhoto;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Check-In & Visit Outlet (Sales): check-in di area kerja, radius/akurasi, satu kunjungan aktif,
 * sinkron task (berjalan -> selesai, batal -> dijadwalkan), kepemilikan, akses role, Riwayat Tugas.
 * "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class SalesVisitTest extends TestCase
{
    use RefreshDatabase;

    private const LAT = -7.4722;

    private const LNG = 112.4338;

    private User $sales;

    private Area $kota;

    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        config(['visits.max_distance_meters' => 100, 'visits.max_gps_accuracy_meters' => 100, 'visits.allow_without_outlet_location' => true]);

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sales = User::factory()->withArea($this->kota)->create(['name' => 'Andi Sales']);
        $this->outlet = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function checkInPayload(array $override = []): array
    {
        return $override + [
            'latitude' => self::LAT + 0.0003, // ±33 m
            'longitude' => self::LNG,
            'accuracy' => 12,
            'photo' => UploadedFile::fake()->image('toko.jpg', 640, 480),
        ];
    }

    private function checkIn(?Outlet $outlet = null, array $override = [], ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->sales)
            ->from(route('sales.visits.check-in', $outlet))
            ->post(route('sales.visits.check-in.store', $outlet), $this->checkInPayload($override));
    }

    public function test_check_in_without_task_succeeds(): void
    {
        $this->actingAs($this->sales)->get(route('sales.visits.start'))->assertOk()->assertSee('Toko Makmur Jaya', false);
        $this->actingAs($this->sales)->get(route('sales.visits.check-in', $this->outlet))->assertOk()
            ->assertSee('Ambil Foto Toko')->assertSee('Kunjungan tanpa task.');

        $this->checkIn()->assertRedirect(route('sales.visits.index'))->assertSessionHas('success');

        $visit = Visit::sole();
        $this->assertSame($this->sales->id, $visit->user_id);
        $this->assertSame($this->kota->id, $visit->area_id);
        $this->assertSame(VisitStatus::Berjalan, $visit->status);
        $this->assertNull($visit->daily_task_id);
        Storage::disk('local')->assertExists($visit->check_in_photo_path);

        $this->actingAs($this->sales)->get(route('sales.visits.index'))
            ->assertOk()
            ->assertSee('Kunjungan berjalan')
            ->assertSee('Isi Laporan &amp; Selesai', false)
            ->assertSee('Batalkan kunjungan')
            ->assertSee(route('sales.visits.report', $visit), false)
            ->assertDontSee('asm/visits', false);
    }

    public function test_rejected_outside_radius_and_with_poor_accuracy(): void
    {
        $this->checkIn(null, ['latitude' => self::LAT + 0.002])->assertSessionHasErrors('location');
        $this->checkIn(null, ['accuracy' => 150])->assertSessionHasErrors('accuracy');
        $this->checkIn(null, ['latitude' => 'abc', 'photo' => null])->assertSessionHasErrors(['latitude', 'photo']);

        $this->assertSame(0, Visit::count());
    }

    public function test_cannot_have_two_running_visits(): void
    {
        $other = Outlet::factory()->create(['area_id' => $this->kota->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);

        $this->checkIn()->assertSessionHasNoErrors();
        $this->checkIn($other)->assertSessionHasErrors('visit');
        $this->assertSame(1, Visit::count());

        $this->actingAs($this->sales)->get(route('sales.visits.start'))->assertRedirect(route('sales.visits.index'));
        $this->actingAs($this->sales)->get(route('sales.visits.check-in', $other))->assertRedirect(route('sales.visits.index'));
    }

    public function test_outlet_outside_sales_area_is_404(): void
    {
        $foreign = Outlet::factory()->create(['name' => 'Toko Luar Area', 'area_id' => Area::factory()->create()->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);
        $inactive = Outlet::factory()->inactive()->create(['area_id' => $this->kota->id, 'latitude' => self::LAT, 'longitude' => self::LNG]);

        foreach ([$foreign, $inactive] as $outlet) {
            $this->actingAs($this->sales)->get(route('sales.visits.check-in', $outlet))->assertNotFound();
            $this->checkIn($outlet)->assertNotFound();
        }
        $this->actingAs($this->sales)->get(route('sales.visits.start'))->assertDontSee('Toko Luar Area');
        $this->assertSame(0, Visit::count());
    }

    public function test_check_in_from_task_runs_then_finishes_task(): void
    {
        $task = DailyTask::factory()->create([
            'outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->sales->id,
            'task_date' => '2026-11-20', 'sequence' => 2, 'notes' => 'Tawarkan produk baru',
        ]);

        $this->actingAs($this->sales)->get(route('sales.visits.check-in', $this->outlet))->assertSee('Task hari ini, urutan 2');
        $this->checkIn()->assertSessionHasNoErrors();

        $visit = Visit::sole();
        $this->assertSame($task->id, $visit->daily_task_id);
        $this->assertSame(DailyTaskStatus::Berjalan, $task->refresh()->status);

        $this->actingAs($this->sales)->get(route('sales.visits.report', $visit))->assertOk()
            ->assertSee('Hasil kunjungan')->assertSee('Tawarkan produk baru');

        $this->actingAs($this->sales)->post(route('sales.visits.finish', $visit), ['result' => 'lainnya', 'notes' => ''])->assertSessionHasErrors('notes');

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:30:00', 'Asia/Jakarta'));
        $this->actingAs($this->sales)->post(route('sales.visits.finish', $visit), [
            'result' => 'tidak_order', 'notes' => 'Stok masih banyak', 'latitude' => self::LAT, 'longitude' => self::LNG,
            'photos' => [UploadedFile::fake()->image('rak.jpg')],
        ])->assertRedirect(route('sales.visits.index'))->assertSessionHas('success');

        $visit->refresh();
        $this->assertSame(VisitStatus::Selesai, $visit->status);
        $this->assertSame('30 menit', $visit->duration_label);
        $this->assertCount(1, $visit->photos);
        $this->assertSame(DailyTaskStatus::Selesai, $task->refresh()->status);
        $this->assertNotNull($task->completed_at);

        $this->actingAs($this->sales)->get(route('sales.visits.show', $visit))
            ->assertOk()->assertSee('Stok masih banyak')->assertSee('Urutan 2')->assertSee(route('visits.check-in-photo', $visit), false);
        $this->actingAs($this->sales)->get(route('visits.check-in-photo', $visit))->assertOk();
        $this->actingAs($this->sales)->get(route('sales.visits.index'))->assertSee('30 menit');
    }

    public function test_cancel_returns_task_to_scheduled(): void
    {
        $task = DailyTask::factory()->create(['outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->sales->id, 'task_date' => '2026-11-20']);
        $this->checkIn()->assertSessionHasNoErrors();
        $visit = Visit::sole();

        $this->actingAs($this->sales)->post(route('sales.visits.cancel', $visit), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->sales)->post(route('sales.visits.cancel', $visit), ['reason' => 'Salah outlet'])
            ->assertRedirect(route('sales.visits.index'))->assertSessionHas('success');

        $this->assertSame(VisitStatus::Dibatalkan, $visit->refresh()->status);
        $this->assertSame(DailyTaskStatus::Dijadwalkan, $task->refresh()->status);
        $this->actingAs($this->sales)->get(route('sales.visits.report', $visit))->assertRedirect(route('sales.visits.show', $visit));
    }

    public function test_other_sales_cannot_see_or_change_my_visit(): void
    {
        $visit = Visit::factory()->create(['user_id' => $this->sales->id, 'outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'check_in_photo_path' => 'visits/x/check-in.jpg']);
        $photo = VisitPhoto::create(['visit_id' => $visit->id, 'path' => 'visits/x/extra.jpg']);
        Storage::disk('local')->put('visits/x/check-in.jpg', 'img');
        Storage::disk('local')->put('visits/x/extra.jpg', 'img');

        $this->actingAs($this->sales)->get(route('sales.visits.show', $visit))->assertOk();
        $this->actingAs($this->sales)->get(route('visits.photos.show', $photo))->assertOk();

        $other = User::factory()->withArea($this->kota)->create();
        $this->actingAs($other)->get(route('sales.visits.show', $visit))->assertNotFound();
        $this->actingAs($other)->get(route('sales.visits.report', $visit))->assertNotFound();
        $this->actingAs($other)->post(route('sales.visits.finish', $visit), ['result' => 'tidak_order'])->assertNotFound();
        $this->actingAs($other)->post(route('sales.visits.cancel', $visit), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($other)->get(route('visits.check-in-photo', $visit))->assertForbidden();
        $this->actingAs($other)->get(route('visits.photos.show', $photo))->assertForbidden();
        $this->assertSame(VisitStatus::Berjalan, $visit->refresh()->status);
    }

    public function test_other_roles_forbidden(): void
    {
        foreach ([User::factory()->master()->create(), User::factory()->asm()->create(), User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('sales.visits.index'))->assertForbidden();
            $this->actingAs($user)->get(route('sales.visits.start'))->assertForbidden();
            $this->actingAs($user)->get(route('sales.task-history.index'))->assertForbidden();
            $this->checkIn(null, [], $user)->assertForbidden();
        }
        $this->assertSame(0, Visit::count());
    }

    public function test_sales_without_area_cannot_start(): void
    {
        $sales = User::factory()->create(['area_id' => null]);

        $this->actingAs($sales)->get(route('sales.visits.index'))->assertOk()->assertSee('Anda belum punya area kerja hari ini');
        $this->actingAs($sales)->get(route('sales.visits.start'))->assertRedirect(route('sales.visits.index'));
        $this->actingAs($sales)->get(route('sales.visits.check-in', $this->outlet))->assertNotFound();
    }

    public function test_task_history_shows_only_own_tasks_and_visits(): void
    {
        $other = User::factory()->withArea($this->kota)->create();
        $done = DailyTask::factory()->done()->create(['outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->sales->id, 'task_date' => '2026-11-19']);
        $linked = Visit::factory()->finished('ada_order')->create([
            'user_id' => $this->sales->id, 'outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'daily_task_id' => $done->id,
            'check_in_at' => Carbon::parse('2026-11-19 09:00', 'Asia/Jakarta')->utc(),
            'check_out_at' => Carbon::parse('2026-11-19 09:20', 'Asia/Jakarta')->utc(),
        ]);
        DailyTask::factory()->create(['outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->sales->id, 'task_date' => '2026-11-18']); // terlewat
        DailyTask::factory()->create(['outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $other->id, 'task_date' => '2026-11-19']);
        $foreignVisit = Visit::factory()->finished('tidak_order')->create([
            'user_id' => $other->id, 'outlet_id' => $this->outlet->id, 'area_id' => $this->kota->id,
            'check_in_at' => Carbon::parse('2026-11-20 08:00', 'Asia/Jakarta')->utc(),
            'check_out_at' => Carbon::parse('2026-11-20 08:10', 'Asia/Jakarta')->utc(),
        ]);

        $response = $this->actingAs($this->sales)->get(route('sales.task-history.index'))->assertOk();

        $this->assertSame(2, $response->viewData('total'));
        $items = $response->viewData('groups')->flatMap(fn ($g) => $g['items']);
        $this->assertSame([$linked->id, null], $items->pluck('visit_id')->all());
        $this->assertSame(['Selesai', 'Terlewat'], $items->pluck('status_label')->all());

        $response->assertSee('Riwayat Tugas')
            ->assertSee(route('sales.visits.show', $linked), false)
            ->assertDontSee(route('sales.visits.show', $foreignVisit), false)
            ->assertSee('Menampilkan 2 dari 2 item');
    }
}
