<?php

namespace Tests\Feature\Sales;

use App\Models\Area;
use App\Models\DailyTask;
use App\Models\MessageThread;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use App\Services\MessageService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Panel Sales: Jadwal Area (semua sales di area), Tagging Map, dan Pesan dari Master. */
class ScheduleMapMessageTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private User $rekan;

    private User $master;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-24 09:00:00', 'Asia/Jakarta'));

        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sales = User::factory()->withArea($this->area)->create(['name' => 'Deden']);
        $this->rekan = User::factory()->withArea($this->area)->create(['name' => 'Rina']);
        $this->master = User::factory()->master()->create(['name' => 'Admin Pusat']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_schedule_shows_all_sales_in_my_area(): void
    {
        $o1 = Outlet::factory()->create(['name' => 'Toko Deden', 'area_id' => $this->area->id]);
        $o2 = Outlet::factory()->create(['name' => 'Toko Rina', 'area_id' => $this->area->id]);
        $far = Outlet::factory()->create(['name' => 'Toko Area Lain']);
        DailyTask::factory()->create(['outlet_id' => $o1->id, 'sales_id' => $this->sales->id, 'task_date' => '2026-11-24']);
        DailyTask::factory()->done()->create(['outlet_id' => $o2->id, 'sales_id' => $this->rekan->id, 'task_date' => '2026-11-24']);
        DailyTask::factory()->create(['outlet_id' => $far->id, 'task_date' => '2026-11-24']);

        $this->actingAs($this->sales)->get(route('sales.schedules.index'))
            ->assertOk()
            ->assertSeeInOrder(['Deden', 'Saya', 'Toko Deden', 'Rina', '1/1', 'Toko Rina'])
            ->assertDontSee('Toko Area Lain')
            ->assertSee('Jadwal Area');
    }

    public function test_tagging_map_tags_new_point_and_requests_move(): void
    {
        $unmapped = Outlet::factory()->create(['name' => 'Toko Baru', 'area_id' => $this->area->id, 'latitude' => null, 'longitude' => null]);
        $mapped = Outlet::factory()->create(['name' => 'Toko Lama', 'area_id' => $this->area->id, 'latitude' => -7.47, 'longitude' => 112.43]);
        $far = Outlet::factory()->create(['name' => 'Toko Jauh']);

        $this->actingAs($this->sales)->get(route('sales.tagging-map.index'))->assertOk()->assertSee('Tagging Map');
        $json = $this->actingAs($this->sales)->getJson(route('sales.tagging-map.outlets'))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['Toko Baru', 'Toko Lama'], array_column($json, 'name'));

        // Titik pertama: langsung tersimpan.
        $this->actingAs($this->sales)->patchJson(route('sales.tagging-map.location', $unmapped), ['latitude' => -7.4801, 'longitude' => 112.4402])
            ->assertOk()->assertJsonPath('message', 'Lokasi Toko Baru tersimpan.');
        $this->assertEqualsWithDelta(-7.4801, (float) $unmapped->fresh()->latitude, 0.00001);

        // Pindah titik yang sudah ada: jadi pengajuan ke Master, titik belum berubah.
        $this->actingAs($this->sales)->patchJson(route('sales.tagging-map.location', $mapped), ['latitude' => -7.4900, 'longitude' => 112.4500])
            ->assertOk()->assertJsonPath('data.latitude', -7.47);
        $request = OutletChangeRequest::sole();
        $this->assertSame(['latitude', 'longitude'], array_keys($request->changes));
        $this->assertEqualsWithDelta(-7.47, (float) $mapped->fresh()->latitude, 0.00001);

        // Pengajuan kedua selama menunggu ditolak; outlet area lain 404.
        $this->actingAs($this->sales)->patchJson(route('sales.tagging-map.location', $mapped), ['latitude' => -7.5, 'longitude' => 112.5])->assertStatus(422);
        $this->actingAs($this->sales)->patchJson(route('sales.tagging-map.location', $far), ['latitude' => -7.5, 'longitude' => 112.5])->assertNotFound();
    }

    public function test_master_messages_sales_and_sales_replies(): void
    {
        Storage::fake('local');

        // Master memulai percakapan ke Sales lewat form Pesan Baru master.
        $this->actingAs($this->master)->get(route('master.messages.create'))->assertOk()->assertSee('Deden'); // penerima Sales dikelompokkan di <x-searchable-select>
        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->sales->id, 'category' => 'lainnya', 'subject' => 'Target minggu ini',
            'body' => 'Fokus NOO di area pasar ya.',
        ])->assertRedirect();
        $thread = MessageThread::sole();

        // Sales: badge belum dibaca, daftar, buka (tandai dibaca), balas dengan lampiran.
        $this->actingAs($this->sales)->get(route('sales.dashboard'))->assertSee('Pesan (1 belum dibaca)');
        $this->actingAs($this->sales)->getJson(route('sales.messages.unread-count'))->assertJson(['count' => 1]);
        $this->actingAs($this->sales)->get(route('sales.messages.index'))->assertOk()->assertSee('Target minggu ini');
        $this->actingAs($this->sales)->get(route('sales.messages.show', $thread))->assertOk()->assertSee('Fokus NOO di area pasar ya.');
        $this->actingAs($this->sales)->getJson(route('sales.messages.unread-count'))->assertJson(['count' => 0]);

        $this->actingAs($this->sales)->post(route('sales.messages.reply', $thread), [
            'body' => 'Siap, sudah 2 NOO pagi ini.',
            'attachments' => [UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf')],
        ])->assertRedirect();
        $this->assertSame(2, $thread->messages()->count());
        $attachment = $thread->messages()->reorder()->latest('id')->first()->attachments()->first();
        $this->actingAs($this->sales)->get(route('sales.messages.attachments', $attachment))->assertOk();

        // Master melihat balasan & status "Menunggu balasan Anda"; label penerima Sales.
        $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertSee('Siap, sudah 2 NOO pagi ini.');
        $this->assertSame('Menunggu balasan Anda', $thread->fresh()->waitingLabelFor($this->master));

        // Sales lain tidak bisa membuka; Sales tidak bisa ke halaman pesan master.
        $this->actingAs($this->rekan)->get(route('sales.messages.show', $thread))->assertNotFound(); // percakapan orang lain: 404 (sama dengan sisi ASM)
        $this->actingAs($this->rekan)->get(route('sales.messages.attachments', $attachment))->assertNotFound();
        $this->actingAs($this->sales)->get(route('master.messages.index'))->assertForbidden();

        // Percakapan diselesaikan Master -> Sales tidak bisa membalas.
        app(MessageService::class)->close($thread, $this->master);
        $this->actingAs($this->sales)->get(route('sales.messages.show', $thread))->assertSee('Tidak bisa dibalas lagi');
        $this->actingAs($this->sales)->post(route('sales.messages.reply', $thread), ['body' => 'Halo?'])->assertSessionHas('error');
        $this->assertSame(2, $thread->messages()->count());
    }
}
