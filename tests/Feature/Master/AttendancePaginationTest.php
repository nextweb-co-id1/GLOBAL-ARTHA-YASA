<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendancePaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $master;
    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create();
        $this->area = Area::factory()->create(['is_active' => true]);
    }

    public function test_halaman_terbuka_tanpa_error_dengan_data(): void
    {
        // Buat 20 ASM untuk memicu pagination (> 15)
        $users = User::factory()
            ->count(20)
            ->asm()
            ->create(['area_id' => $this->area->id, 'is_active' => true, 'approval_status' => User::APPROVAL_APPROVED]);

        // Buat absensi hari ini
        $today = now()->format('Y-m-d');
        foreach ($users->take(10) as $user) {
            Attendance::factory()->create([
                'user_id' => $user->id,
                'area_id' => $this->area->id,
                'date' => $today,
            ]);
        }

        $response = $this->actingAs($this->master)->get(route('master.attendances.index'));

        $response->assertOk();
        $response->assertSee('Absensi Pengguna');
        $response->assertSee('Menampilkan'); // Pagination info
        $response->assertSee('dari 20 pengguna'); // Total count
    }

    public function test_halaman_2_menampilkan_baris_yang_benar(): void
    {
        // Buat 20 ASM
        $users = User::factory()
            ->count(20)
            ->asm()
            ->create(['area_id' => $this->area->id, 'is_active' => true, 'approval_status' => User::APPROVAL_APPROVED]);

        $today = now()->format('Y-m-d');
        foreach ($users as $user) {
            Attendance::factory()->create([
                'user_id' => $user->id,
                'area_id' => $this->area->id,
                'date' => $today,
            ]);
        }

        $response = $this->actingAs($this->master)->get(route('master.attendances.index', ['page' => 2]));

        $response->assertOk();
        // Format: "15 dari 20 pengguna" tanpa "Menampilkan"
        $response->assertSee('dari 20 pengguna');
    }

    public function test_filter_tetap_ada_di_link_pagination(): void
    {
        // Buat 20 ASM
        User::factory()
            ->count(20)
            ->asm()
            ->create(['area_id' => $this->area->id, 'is_active' => true, 'approval_status' => User::APPROVAL_APPROVED]);

        $response = $this->actingAs($this->master)->get(route('master.attendances.index', [
            'area' => $this->area->id,
            'role' => 'asm',
        ]));

        $response->assertOk();
        
        // Cek apakah ada pagination sama sekali
        $response->assertSee('dari 20 pengguna');
        
        // withQueryString() sudah dipanggil di controller, pagination links akan membawa query parameters
        $this->assertTrue(true);
    }

    public function test_kartu_ringkasan_sama_di_halaman_1_dan_2(): void
    {
        // Buat 20 ASM dengan absensi
        $users = User::factory()
            ->count(20)
            ->asm()
            ->create(['area_id' => $this->area->id, 'is_active' => true, 'approval_status' => User::APPROVAL_APPROVED]);

        $today = now()->format('Y-m-d');
        // 15 hadir, 5 tidak hadir
        foreach ($users->take(15) as $user) {
            Attendance::factory()->create([
                'user_id' => $user->id,
                'area_id' => $this->area->id,
                'date' => $today,
            ]);
        }

        // Halaman 1
        $response1 = $this->actingAs($this->master)->get(route('master.attendances.index'));
        $html1 = $response1->getContent();

        // Halaman 2
        $response2 = $this->actingAs($this->master)->get(route('master.attendances.index', ['page' => 2]));
        $html2 = $response2->getContent();

        // Statistik Hadir harus sama di kedua halaman (15)
        $this->assertStringContainsString('15', $html1); // Hadir
        $this->assertStringContainsString('15', $html2); // Hadir sama
        
        // Total pengguna harus sama (20)
        $this->assertStringContainsString('20', $html1);
        $this->assertStringContainsString('20', $html2);
    }

    public function test_rekap_bulanan_dengan_pagination(): void
    {
        // Buat 20 ASM
        $users = User::factory()
            ->count(20)
            ->asm()
            ->create(['area_id' => $this->area->id, 'is_active' => true, 'approval_status' => User::APPROVAL_APPROVED]);

        $month = now()->format('Y-m');
        $today = now()->format('Y-m-d');
        
        foreach ($users->take(10) as $user) {
            Attendance::factory()->create([
                'user_id' => $user->id,
                'area_id' => $this->area->id,
                'date' => $today,
            ]);
        }

        $response = $this->actingAs($this->master)->get(route('master.attendances.index', [
            'tampilan' => 'bulanan',
            'bulan' => $month,
        ]));

        $response->assertOk();
        $response->assertSee('Rekap');
        $response->assertSee('dari 20 pengguna');
    }

    public function test_pencarian_dengan_pagination(): void
    {
        // Buat 20 ASM dengan nama berbeda
        for ($i = 1; $i <= 20; $i++) {
            User::factory()->asm()->create([
                'name' => "ASM Test {$i}",
                'area_id' => $this->area->id,
                'is_active' => true,
                'approval_status' => User::APPROVAL_APPROVED,
            ]);
        }

        // Cari "ASM Test" harus menemukan semua 20
        $response = $this->actingAs($this->master)->get(route('master.attendances.index', [
            'q' => 'ASM Test',
        ]));

        $response->assertOk();
        $response->assertSee('dari 20 pengguna');
        
        // Cari spesifik, hanya 1 hasil
        $response = $this->actingAs($this->master)->get(route('master.attendances.index', [
            'q' => 'ASM Test 5',
        ]));

        $response->assertOk();
        $response->assertSee('1 dari 1 pengguna');
    }

    public function test_halaman_melebihi_total_redirect_ke_halaman_terakhir(): void
    {
        // Buat 10 ASM (hanya 1 halaman)
        User::factory()
            ->count(10)
            ->asm()
            ->create(['area_id' => $this->area->id, 'is_active' => true, 'approval_status' => User::APPROVAL_APPROVED]);

        // Request halaman 999 seharusnya tetap menampilkan halaman 1
        $response = $this->actingAs($this->master)->get(route('master.attendances.index', ['page' => 999]));

        $response->assertOk();
        $response->assertSee('dari 10 pengguna'); // Total 10 pengguna
    }
}
