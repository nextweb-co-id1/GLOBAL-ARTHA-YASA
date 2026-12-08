<?php

namespace Tests\Feature\Master;

use App\Enums\DailyTaskStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPhoto;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Daily Task per Area (master, read-only): daftar dipaginasi, filter, ringkasan, rekap per Sales,
 * detail task, status Terlewat (WIB), dan hak akses.
 */
class DailyTaskTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private User $asm;

    private Area $kota;

    private Area $sooko;

    private string $today = '2026-11-12';

    private string $yesterday = '2026-11-11';

    protected function setUp(): void
    {
        parent::setUp();

        $this->freeze('2026-11-12 09:00:00');

        $this->master = User::factory()->master()->create();
        $this->asm = User::factory()->asm()->create(['name' => 'Asm Kota']);
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Bekukan waktu (jam WIB). */
    private function freeze(string $wib): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($wib, self::TZ));
        Carbon::setTestNow(Carbon::parse($wib, self::TZ));
    }

    private function task(Area $area, array $attrs = [], ?User $sales = null, array $outlet = []): DailyTask
    {
        $outlet = Outlet::factory()->create($outlet + ['area_id' => $area->id]);

        return DailyTask::factory()->create($attrs + [
            'outlet_id' => $outlet->id,
            'area_id' => $area->id,
            'sales_id' => ($sales ?? User::factory()->create(['area_id' => $area->id]))->id,
            'asm_id' => $this->asm->id,
            'created_by' => $this->asm->id,
        ]);
    }

    private function page(array $query = [])
    {
        return $this->actingAs($this->master)->get(route('master.daily-tasks.index', $query))->assertOk();
    }

    /** @return list<int> id task di halaman (urut id). */
    private function ids(array $query = []): array
    {
        return collect($this->page($query)->viewData('tasks')->items())->pluck('id')->sort()->values()->all();
    }

    // ---------------------------------------------------------------------
    // Akses & read-only
    // ---------------------------------------------------------------------

    public function test_master_can_open_page_with_summary_and_list(): void
    {
        $this->task($this->kota, ['notes' => 'Tawarkan promo'], User::factory()->create(['name' => 'Andi']), ['name' => 'Toko Makmur']);

        $this->page()
            ->assertSee('Daily Task per Area')
            ->assertSee('Total Task')
            ->assertSee('Belum Dikerjakan')
            ->assertSee('1 task ditemukan')
            ->assertSee('Toko Makmur')
            ->assertSee('Kota Mojokerto')
            ->assertSee('Andi')
            ->assertSee('Asm Kota')
            ->assertSee('Tawarkan promo')
            ->assertSee('Belum dikerjakan')
            ->assertSee('Rekap per Sales')
            ->assertSee('Kamis, 12 November 2026 (hari ini)')
            ->assertDontSee('Atur ulang')
            ->assertDontSee('Tambah');
    }

    public function test_empty_state(): void
    {
        $this->page()
            ->assertSee('Belum ada task kunjungan.')
            ->assertSee('Task dibuat oleh ASM lewat menu Mapping Task.')
            ->assertSee('0%')
            ->assertDontSee('Rekap per Sales');

        // Ada task di hari lain: tanpa filter -> "Belum ada task pada ..." ; dengan filter -> Atur ulang.
        $this->task($this->kota, ['task_date' => $this->yesterday]);
        $this->page()->assertSee('Belum ada task pada Kamis, 12 November 2026 (hari ini).');
        $this->page(['status' => 'selesai'])->assertSee('Tidak ada task yang cocok dengan filter.')->assertSee('Atur ulang');
    }

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $task = $this->task($this->kota);
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('master.daily-tasks.index'))->assertForbidden();
        $this->actingAs($user)->get(route('master.daily-tasks.show', $task))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('master.daily-tasks.index'))->assertRedirect(route('login'));
    }

    public function test_master_has_no_write_routes(): void
    {
        $task = $this->task($this->kota);
        $this->actingAs($this->master);

        $this->get('/master/daily-tasks/create')->assertNotFound();
        $this->get("/master/daily-tasks/{$task->id}/edit")->assertNotFound();
        $this->post('/master/daily-tasks', [])->assertStatus(405);
        $this->put("/master/daily-tasks/{$task->id}", [])->assertStatus(405);
        $this->patch("/master/daily-tasks/{$task->id}", [])->assertStatus(405);
        $this->delete("/master/daily-tasks/{$task->id}")->assertStatus(405);

        $this->assertSame(1, DailyTask::count());
        $this->assertSame(DailyTaskStatus::Dijadwalkan, $task->fresh()->status);

        foreach (['store', 'update', 'destroy', 'edit', 'create'] as $action) {
            $this->assertFalse(\Illuminate\Support\Facades\Route::has("master.daily-tasks.{$action}"));
        }
    }

    // ---------------------------------------------------------------------
    // Paginasi
    // ---------------------------------------------------------------------

    public function test_pagination_is_paginator_and_keeps_filters(): void
    {
        $andi = User::factory()->create(['name' => 'Andi']);
        foreach (range(1, 18) as $i) {
            $this->task($this->kota, ['sequence' => $i], $andi);
        }
        $this->task($this->sooko); // tidak lolos filter area

        $tasks = $this->page(['area' => $this->kota->id])->viewData('tasks');
        $this->assertInstanceOf(\Illuminate\Pagination\LengthAwarePaginator::class, $tasks);
        $this->assertSame(18, $tasks->total());
        $this->assertCount(15, $tasks->items());

        $this->page(['area' => $this->kota->id])
            ->assertSee('18 task ditemukan')
            ->assertSee('area='.$this->kota->id.'&amp;page=2', false);

        $second = $this->page(['area' => $this->kota->id, 'page' => 2])->viewData('tasks');
        $this->assertCount(3, $second->items());
        $this->assertSame([16, 17, 18], collect($second->items())->pluck('sequence')->all());
    }

    // ---------------------------------------------------------------------
    // Filter
    // ---------------------------------------------------------------------

    public function test_filters_date_area_asm_sales_status_and_search(): void
    {
        $andi = User::factory()->create(['name' => 'Andi Saputra', 'area_id' => $this->kota->id]);
        $budi = User::factory()->create(['name' => 'Budi Hartono', 'area_id' => $this->sooko->id]);
        $otherAsm = User::factory()->asm()->create();

        $a = $this->task($this->kota, [], $andi, ['name' => 'Toko Mawar']);
        $b = $this->task($this->kota, ['status' => 'selesai'], $andi, ['name' => 'Toko Melati']);
        $c = $this->task($this->sooko, ['status' => 'berjalan', 'asm_id' => $otherAsm->id], $budi, ['name' => 'Warung Kenanga']);
        $old = $this->task($this->kota, ['task_date' => $this->yesterday], $andi, ['name' => 'Toko Lama']);
        $older = $this->task($this->kota, ['task_date' => '2026-11-09', 'status' => 'selesai'], $andi);

        // Default: hari ini.
        $this->assertSame([$a->id, $b->id, $c->id], $this->ids());
        $this->assertSame([$old->id], $this->ids(['date' => $this->yesterday]));
        // Rentang (tanggal terbalik ditukar).
        $this->assertSame([$old->id, $older->id], $this->ids(['date' => $this->yesterday, 'sampai' => '2026-11-09']));
        $this->assertSame([$a->id, $b->id, $c->id, $old->id, $older->id], $this->ids(['date' => '2026-11-09', 'sampai' => $this->today]));

        $this->assertSame([$a->id, $b->id], $this->ids(['area' => $this->kota->id]));
        $this->assertSame([$c->id], $this->ids(['asm' => $otherAsm->id]));
        $this->assertSame([$c->id], $this->ids(['sales' => $budi->id]));
        $this->assertSame([$b->id], $this->ids(['status' => 'selesai']));
        $this->assertSame([$a->id, $c->id], $this->ids(['status' => 'belum']));
        $this->assertSame([$old->id], $this->ids(['date' => '2026-11-09', 'sampai' => $this->today, 'status' => 'terlewat']));

        // Cari nama outlet atau nama Sales.
        $this->assertSame([$c->id], $this->ids(['q' => 'kenanga']));
        $this->assertSame([$c->id], $this->ids(['q' => 'Budi']));
        $this->assertSame([$a->id, $b->id], $this->ids(['q' => 'andi']));
        $this->assertSame([], $this->ids(['q' => '%']));

        // Kombinasi + filter aktif -> tombol Atur ulang, ringkasan ikut filter.
        $response = $this->page(['area' => $this->kota->id, 'status' => 'selesai']);
        $this->assertSame([$b->id], collect($response->viewData('tasks')->items())->pluck('id')->all());
        $this->assertSame(1, $response->viewData('stats')['total']);
        $response->assertSee('Atur ulang');

        // Pilihan Sales mengikuti area terpilih; Sales di luar area diabaikan.
        $options = $this->page(['area' => $this->sooko->id])->viewData('options');
        $this->assertSame(['', $budi->id], array_keys($options['sales']));
        $this->assertSame([$a->id, $b->id], $this->ids(['area' => $this->kota->id, 'sales' => $budi->id]));
        $this->assertSame('', $this->page(['area' => $this->kota->id, 'sales' => $budi->id])->viewData('filters')['sales']);
    }

    public function test_filter_values_are_in_url_and_kept_by_date_navigation(): void
    {
        $this->task($this->kota);

        $this->page(['area' => $this->kota->id, 'status' => 'belum', 'q' => 'toko'])
            ->assertSee(e(route('master.daily-tasks.index', ['q' => 'toko', 'area' => $this->kota->id, 'status' => 'belum', 'date' => $this->yesterday])), false)
            ->assertSee(e(route('master.daily-tasks.index', ['q' => 'toko', 'area' => $this->kota->id, 'status' => 'belum', 'date' => '2026-11-13'])), false);

        // Rentang: panah menggeser sepanjang rentang.
        $nav = $this->page(['date' => '2026-11-10', 'sampai' => '2026-11-12'])->viewData('dateNav');
        $this->assertSame(['date' => '2026-11-07', 'sampai' => '2026-11-09'], $nav['prev']);
        $this->assertSame(['date' => '2026-11-13', 'sampai' => '2026-11-15'], $nav['next']);
        $this->assertSame('10 Nov – 12 Nov 2026 (3 hari)', $nav['label']);
    }

    public function test_area_filter_uses_task_area_not_current_asm_or_sales_area(): void
    {
        // Andi dulu di Kota (task kemarin), sekarang dipindah ke Sooko; ASM Kota juga berganti.
        $andi = User::factory()->create(['area_id' => $this->kota->id]);
        $past = $this->task($this->kota, ['task_date' => $this->yesterday], $andi);
        $andi->update(['area_id' => $this->sooko->id]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-10-01', 'end_date' => $this->yesterday]);
        AsmAreaRotation::factory()->create(['asm_id' => User::factory()->asm()->create()->id, 'area_id' => $this->kota->id, 'start_date' => $this->today]);

        $this->assertSame([$past->id], $this->ids(['date' => $this->yesterday, 'area' => $this->kota->id]));
        $this->assertSame([], $this->ids(['date' => $this->yesterday, 'area' => $this->sooko->id]));
        // ASM pembuat tetap ASM lama (asm_id task), bukan ASM area saat ini.
        $this->page(['date' => $this->yesterday])->assertSee('Asm Kota');
        $this->assertSame([$past->id], $this->ids(['date' => $this->yesterday, 'asm' => $this->asm->id]));
    }

    public function test_invalid_input_never_errors(): void
    {
        $this->task($this->kota);

        foreach ([
            ['date' => '2026-02-31'], ['date' => 'kemarin'], ['date' => '12-11-2026'], ['sampai' => 'x'],
            ['date' => ['a']], ['status' => ['x']], ['area' => ['1']], ['q' => ['x']], ['sales' => 'abc'],
            ['asm' => '99999999'], ['area' => '99999999999999999999999'], ['status' => 'hapus'], ['page' => 'abc'], ['page' => '999'],
        ] as $query) {
            $response = $this->page($query);
            $this->assertSame($this->today, $response->viewData('filters')['date'], json_encode($query));
        }

        $this->actingAs($this->master)->get('/master/daily-tasks/999999')->assertNotFound();
        $this->actingAs($this->master)->get('/master/daily-tasks/abc')->assertNotFound();
    }

    // ---------------------------------------------------------------------
    // Terlewat vs Belum dikerjakan (batas hari WIB)
    // ---------------------------------------------------------------------

    public function test_missed_vs_pending_at_day_boundary_in_jakarta_time(): void
    {
        $task = $this->task($this->kota); // dijadwalkan, tanggal 12 Nov

        // 12 Nov 23:59:59 WIB (= 16:59:59 UTC): masih hari yang sama -> Belum dikerjakan.
        $this->freeze('2026-11-12 23:59:59');
        $this->assertSame(DailyTask::PROGRESS_PENDING, $task->fresh()->progress);
        $stats = $this->page(['date' => $this->today])->viewData('stats');
        $this->assertSame([1, 0], [$stats['pending'], $stats['missed']]);

        // 13 Nov 00:00 WIB (= 12 Nov 17:00 UTC, di UTC masih tanggal 12) -> Terlewat.
        $this->freeze('2026-11-13 00:00:00');
        $this->assertSame('2026-11-12', now('UTC')->toDateString());
        $this->assertSame(DailyTask::PROGRESS_MISSED, $task->fresh()->progress);
        $this->assertSame('dijadwalkan', $task->fresh()->getRawOriginal('status'), 'terlewat tidak disimpan');
        $stats = $this->page(['date' => $this->today])->viewData('stats');
        $this->assertSame([0, 1], [$stats['pending'], $stats['missed']]);
        $this->assertSame([$task->id], $this->ids(['date' => $this->today, 'status' => 'terlewat']));
        $this->page(['date' => $this->today])->assertSee('Terlewat');

        // 12 Nov 06:59 WIB kemarin pagi (UTC masih 11 Nov): task 12 Nov tetap Belum, bukan "akan datang".
        $this->freeze('2026-11-12 06:59:00');
        $this->assertSame([$task->id], $this->ids(['status' => 'belum']));
    }

    public function test_status_text_colors(): void
    {
        $this->task($this->kota, ['status' => 'selesai']);
        $this->task($this->kota);
        $this->task($this->kota, ['task_date' => $this->yesterday]);

        $this->page()->assertSee('font-bold text-emerald-700 dark:text-emerald-400">Selesai', false)
            ->assertSee('font-bold text-amber-700 dark:text-amber-400">Belum dikerjakan', false);
        $this->page(['date' => $this->yesterday])->assertSee('font-bold text-red-700 dark:text-red-400">Terlewat', false);
    }

    // ---------------------------------------------------------------------
    // Ringkasan & rekap per Sales
    // ---------------------------------------------------------------------

    public function test_summary_numbers_and_percentage(): void
    {
        $andi = User::factory()->create(['name' => 'Andi']);
        $budi = User::factory()->create(['name' => 'Budi']);

        $this->task($this->kota, ['status' => 'selesai'], $andi);
        $this->task($this->kota, ['status' => 'selesai'], $andi);
        $this->task($this->kota, ['status' => 'berjalan'], $andi);
        $this->task($this->sooko, [], $budi);
        $this->task($this->sooko, ['status' => 'dibatalkan'], $budi);
        $this->task($this->sooko, ['task_date' => $this->yesterday], $budi);

        $this->assertSame(
            ['total' => 5, 'done' => 2, 'pending' => 2, 'missed' => 0, 'cancelled' => 1, 'percent' => 40, 'sales' => 2],
            $this->page()->viewData('stats'),
        );
        $this->page()->assertSee('40%')->assertSee('2 Sales bertugas · 1 dibatalkan');

        $range = $this->page(['date' => $this->yesterday, 'sampai' => $this->today])->viewData('stats');
        $this->assertSame([6, 2, 1, 33], [$range['total'], $range['done'], $range['missed'], $range['percent']]);

        // Filter tanpa hasil -> 0%, tanpa pembagian nol.
        $none = $this->page(['date' => '2026-01-01'])->viewData('stats');
        $this->assertSame(['total' => 0, 'done' => 0, 'pending' => 0, 'missed' => 0, 'cancelled' => 0, 'percent' => 0, 'sales' => 0], $none);
        $this->assertSame(0, \App\Services\DailyTaskSummaryService::percent(0, 0));
    }

    public function test_per_sales_recap_matches_list(): void
    {
        $andi = User::factory()->create(['name' => 'Andi']);
        $budi = User::factory()->create(['name' => 'Budi']);
        $this->task($this->kota, ['status' => 'selesai', 'task_date' => $this->yesterday], $andi);
        $this->task($this->kota, ['task_date' => $this->yesterday], $andi);
        $this->task($this->kota, ['task_date' => $this->yesterday], $andi);
        $this->task($this->kota, ['status' => 'selesai'], $andi);
        $this->task($this->sooko, [], $budi);

        $query = ['date' => $this->yesterday, 'sampai' => $this->today];
        $response = $this->page($query);
        $rows = $response->viewData('perSales');
        $list = collect($response->viewData('tasks')->items());

        $this->assertSame(['Andi', 'Budi'], $rows->pluck('sales.name')->all());
        $andiRow = $rows->first();
        $this->assertSame([4, 2, 2, 50], [$andiRow['total'], $andiRow['done'], $andiRow['missed'], $andiRow['percent']]);
        $this->assertSame([1, 0, 0, 0], [$rows[1]['total'], $rows[1]['done'], $rows[1]['missed'], $rows[1]['percent']]);

        // Jumlah per Sales sama dengan isi daftar.
        foreach ($rows as $row) {
            $mine = $list->where('sales_id', $row['sales']->id);
            $this->assertSame($row['total'], $mine->count());
            $this->assertSame($row['done'], $mine->where('progress', 'selesai')->count());
            $this->assertSame($row['missed'], $mine->where('progress', 'terlewat')->count());
        }

        // Rekap ikut filter.
        $this->assertSame(['Budi'], $this->page($query + ['area' => $this->sooko->id])->viewData('perSales')->pluck('sales.name')->all());
    }

    // ---------------------------------------------------------------------
    // Data terhapus / nonaktif
    // ---------------------------------------------------------------------

    public function test_deleted_or_inactive_sales_outlet_asm_do_not_break_page(): void
    {
        $sales = User::factory()->create(['name' => 'Sales Keluar', 'is_active' => false]);
        $task = $this->task($this->kota, ['status' => 'selesai'], $sales, ['name' => 'Toko Tutup Permanen']);
        $visit = Visit::factory()->finished()->create(['user_id' => $sales->id, 'outlet_id' => $task->outlet_id, 'daily_task_id' => $task->id]);

        $task->outlet->delete();
        $sales->delete();
        $this->asm->delete();

        $this->page()
            ->assertSee('Toko Tutup Permanen')
            ->assertSee('(dihapus)')
            ->assertSee('Sales Keluar')
            ->assertSee('Asm Kota');
        $this->page(['q' => 'Tutup Permanen'])->assertSee('1 task ditemukan');
        $this->page(['sales' => $sales->id])->assertSee('1 task ditemukan');

        $this->actingAs($this->master)->get(route('master.daily-tasks.show', $task))
            ->assertOk()
            ->assertSee('Toko Tutup Permanen')
            ->assertSee('Sales Keluar (dihapus)')
            ->assertSee(route('master.visits.show', $visit), false);

        // Relasi benar-benar hilang (mis. data lama tanpa ASM) tetap aman.
        $task->update(['asm_id' => null, 'created_by' => null]);
        $this->page()->assertSee('Toko Tutup Permanen');
        $this->actingAs($this->master)->get(route('master.daily-tasks.show', $task))->assertOk();
    }

    public function test_page_avoids_n_plus_one(): void
    {
        $make = function (int $n) {
            foreach (range(1, $n) as $i) {
                $task = $this->task($this->kota, ['status' => 'selesai']);
                Visit::factory()->finished()->create(['user_id' => $task->sales_id, 'outlet_id' => $task->outlet_id, 'daily_task_id' => $task->id]);
            }
        };

        $make(2);
        $this->page();
        DB::enableQueryLog();
        $this->page();
        $few = count(DB::getQueryLog());

        $make(10);
        DB::flushQueryLog();
        $this->page();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many, 'Jumlah query tidak boleh bertambah seiring jumlah task.');
    }

    // ---------------------------------------------------------------------
    // Detail task & foto
    // ---------------------------------------------------------------------

    public function test_detail_shows_task_outlet_map_distance_photos_and_result(): void
    {
        Storage::fake('local');
        $sales = User::factory()->create(['name' => 'Andi', 'asm_id' => $this->asm->id]);
        $task = $this->task($this->kota, ['status' => 'selesai', 'notes' => 'Cek rak depan'], $sales,
            ['name' => 'Toko Makmur', 'latitude' => -7.4722, 'longitude' => 112.4338, 'address' => 'Jl. Gajah Mada 1']);
        $visit = Visit::factory()->finished('toko_tutup')->create([
            'user_id' => $sales->id, 'outlet_id' => $task->outlet_id, 'daily_task_id' => $task->id,
            'check_in_latitude' => -7.4740, 'check_in_longitude' => 112.4338, 'check_in_distance' => 200, 'outside_radius' => true,
            'check_in_photo_path' => 'visits/t/ci.jpg', 'notes' => 'Pemilik ke pasar',
        ]);
        $photo = VisitPhoto::create(['visit_id' => $visit->id, 'path' => 'visits/t/extra.jpg']);
        Storage::disk('local')->put('visits/t/ci.jpg', 'x');
        Storage::disk('local')->put('visits/t/extra.jpg', 'x');

        $response = $this->actingAs($this->master)->get(route('master.daily-tasks.show', $task))
            ->assertOk()
            ->assertSee('Info Task')
            ->assertSee('Toko Makmur')
            ->assertSee('Jl. Gajah Mada 1')
            ->assertSee('Kamis, 12 November 2026')
            ->assertSee('Cek rak depan')
            ->assertSee('Asm Kota')
            ->assertSee('200 m')
            ->assertSee('Di luar radius')
            ->assertSee('Toko tutup')
            ->assertSee('Pemilik ke pasar')
            ->assertSee('x-data="visitMap(', false)
            ->assertSee(route('visits.check-in-photo', $visit), false)
            ->assertSee(route('visits.photos.show', $photo), false)
            ->assertSee('role="dialog"', false)
            // Read-only: tanpa tombol/form tulis.
            ->assertDontSee('Ubah')
            ->assertDontSee('Hapus')
            ->assertDontSee('Tambah')
            ->assertDontSee('action="'.route('master.daily-tasks.show', $task), false);

        $map = $response->viewData('map');
        $this->assertSame(['lat' => -7.4722, 'lng' => 112.4338], $map['outlet']);
        $this->assertSame(['lat' => -7.474, 'lng' => 112.4338], $map['checkIn']);

        // Foto: master & pemilik boleh; tamu ke login; Sales/ASM lain 403.
        $this->actingAs($this->master)->get(route('visits.check-in-photo', $visit))->assertOk();
        $this->actingAs($this->master)->get(route('visits.photos.show', $photo))->assertOk();
        $this->actingAs($sales)->get(route('visits.photos.show', $photo))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('visits.check-in-photo', $visit))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('visits.photos.show', $photo))->assertForbidden();
        $this->actingAs(User::factory()->asm()->create())->get(route('visits.photos.show', $photo))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'logistik']))->get(route('visits.check-in-photo', $visit))->assertForbidden();
    }

    public function test_guest_cannot_access_photos(): void
    {
        Storage::fake('local');
        $task = $this->task($this->kota, ['status' => 'selesai']);
        $visit = Visit::factory()->finished()->create(['user_id' => $task->sales_id, 'outlet_id' => $task->outlet_id, 'daily_task_id' => $task->id, 'check_in_photo_path' => 'visits/t/ci.jpg']);
        $photo = VisitPhoto::create(['visit_id' => $visit->id, 'path' => 'visits/t/extra.jpg']);
        Storage::disk('local')->put('visits/t/ci.jpg', 'x');

        $this->get(route('visits.check-in-photo', $visit))->assertRedirect(route('login'));
        $this->get(route('visits.photos.show', $photo))->assertRedirect(route('login'));
        // Foto tidak ada di disk publik.
        $this->assertContains($this->get('/storage/visits/t/ci.jpg')->status(), [403, 404]);
    }

    public function test_detail_without_visit_and_without_outlet_point(): void
    {
        $task = $this->task($this->kota, ['task_date' => $this->yesterday], null, ['latitude' => null, 'longitude' => null]);

        $response = $this->actingAs($this->master)->get(route('master.daily-tasks.show', $task))
            ->assertOk()
            ->assertSee('Terlewat')
            ->assertSee('Outlet tidak dikunjungi pada tanggal task.')
            ->assertSee('Belum ada titik outlet maupun titik check-in.')
            ->assertDontSee('Foto Kunjungan');
        $this->assertNull($response->viewData('map')['outlet']);
        $this->assertNull($response->viewData('map')['checkIn']);
    }

    // ---------------------------------------------------------------------
    // Database & menu
    // ---------------------------------------------------------------------

    public function test_unique_task_per_sales_outlet_date_is_enforced_by_database(): void
    {
        $task = $this->task($this->kota);

        $this->expectException(QueryException::class);

        DailyTask::create([
            'task_date' => $task->task_date,
            'area_id' => $task->area_id,
            'outlet_id' => $task->outlet_id,
            'sales_id' => $task->sales_id,
        ]);
    }

    public function test_sidebar_has_daily_task_menu(): void
    {
        $this->actingAs($this->master)->get(route('master.dashboard'))
            ->assertSeeInOrder(['Rotasi Area ASM', 'Daily Task per Area'])
            ->assertSee('href="'.route('master.daily-tasks.index').'"', false);
    }
}
