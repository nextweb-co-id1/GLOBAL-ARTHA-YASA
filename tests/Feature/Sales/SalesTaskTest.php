<?php

namespace Tests\Feature\Sales;

use App\Models\Area;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jadwal & Task (Sales): task milik sendiri per tanggal (urut sequence), instruksi ASM, status efektif,
 * kunjungan tertaut, tombol Check-in / Lanjutkan. "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class SalesTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private Area $kota;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sales = User::factory()->withArea($this->kota)->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function task(string $outletName, array $attrs = []): DailyTask
    {
        $outlet = Outlet::factory()->create(['name' => $outletName, 'area_id' => $attrs['area_id'] ?? $this->kota->id]);

        return DailyTask::factory()->create($attrs + [
            'outlet_id' => $outlet->id, 'area_id' => $this->kota->id, 'sales_id' => $this->sales->id, 'task_date' => '2026-11-20',
        ]);
    }

    public function test_lists_own_tasks_for_today_ordered_by_sequence(): void
    {
        $second = $this->task('Toko Kedua', ['sequence' => 2]);
        $first = $this->task('Toko Pertama', ['sequence' => 1, 'notes' => 'Tagih nota lama']);
        $this->task('Toko Besok', ['task_date' => '2026-11-21']);
        DailyTask::factory()->create(['sales_id' => User::factory()->withArea($this->kota)->create()->id, 'task_date' => '2026-11-20',
            'outlet_id' => Outlet::factory()->create(['name' => 'Toko Orang Lain', 'area_id' => $this->kota->id])->id]);

        $response = $this->actingAs($this->sales)->get(route('sales.tasks.index'))->assertOk();

        $this->assertSame([$first->id, $second->id], $response->viewData('rows')->pluck('task.id')->all());
        $response->assertSeeInOrder(['Toko Pertama', 'Toko Kedua'])
            ->assertSee('Tagih nota lama')
            ->assertSee('Dijadwalkan')
            ->assertSee('0/2 selesai')
            ->assertSee(route('sales.visits.check-in', $first->outlet_id), false)
            ->assertDontSee('Toko Besok')
            ->assertDontSee('Toko Orang Lain');

        // Tanggal lain: hanya task tanggal itu, tanpa tombol check-in.
        $this->actingAs($this->sales)->get(route('sales.tasks.index', ['tanggal' => '2026-11-21']))->assertOk()
            ->assertSee('Toko Besok')->assertDontSee('Toko Pertama')
            ->assertDontSee(route('sales.visits.check-in', $first->outlet_id), false);
    }

    public function test_past_scheduled_task_is_missed_without_check_in(): void
    {
        $task = $this->task('Toko Kemarin', ['task_date' => '2026-11-19']);

        $this->actingAs($this->sales)->get(route('sales.tasks.index', ['tanggal' => '2026-11-19']))->assertOk()
            ->assertSee('Terlewat')
            ->assertDontSee(route('sales.visits.check-in', $task->outlet_id), false);
    }

    public function test_running_task_shows_continue_and_linked_visit(): void
    {
        $task = $this->task('Toko Berjalan', ['status' => 'berjalan', 'checked_in_at' => now()]);
        $other = $this->task('Toko Lain', ['sequence' => 2]);
        $visit = Visit::factory()->create(['user_id' => $this->sales->id, 'outlet_id' => $task->outlet_id, 'area_id' => $this->kota->id, 'daily_task_id' => $task->id]);

        $this->actingAs($this->sales)->get(route('sales.tasks.index'))->assertOk()
            ->assertSee('Berjalan')
            ->assertSee('Lanjutkan')
            ->assertSee(route('sales.visits.report', $visit), false)
            ->assertSee(route('sales.visits.show', $visit), false)
            ->assertSee('Selesaikan kunjungan berjalan dulu.')
            ->assertDontSee(route('sales.visits.check-in', $other->outlet_id), false);
    }

    public function test_task_outlet_outside_current_area_has_no_check_in(): void
    {
        $foreign = Area::factory()->create();
        $task = $this->task('Toko Luar', ['area_id' => $foreign->id]);

        $this->actingAs($this->sales)->get(route('sales.tasks.index'))->assertOk()
            ->assertSee('Toko Luar')
            ->assertSee('di luar area kerja Anda hari ini')
            ->assertDontSee(route('sales.visits.check-in', $task->outlet_id), false);
    }

    public function test_other_roles_forbidden(): void
    {
        foreach ([User::factory()->master()->create(), User::factory()->asm()->create(), User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('sales.tasks.index'))->assertForbidden();
        }
    }
}
