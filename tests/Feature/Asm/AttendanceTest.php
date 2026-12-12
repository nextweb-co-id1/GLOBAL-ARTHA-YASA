<?php

namespace Tests\Feature\Asm;

use App\Models\Attendance;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        // ASM tidak punya area_id tetap, mereka punya rotasi area
        $this->asm = User::factory()->asm()->create();
        
        // Sales harus punya area_id DAN asm_id untuk bisa dilihat ASM
        $this->sales = User::factory()->create([
            'role' => 'sales',
            'asm_id' => $this->asm->id,
            'area_id' => \App\Models\Area::factory()->create()->id,
        ]);
    }

    /** Senin (hari kerja, config attendance.work_days) jam 00:00 WIB. */
    private function workDay(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse('2026-12-14 00:00:00', 'Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        \Carbon\Carbon::setTestNow();
        \Carbon\CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Akses & Authorization
    // =========================================================================

    public function test_non_asm_cannot_access_attendance_page(): void
    {
        $sales = User::factory()->create(['role' => 'sales']);

        $this->actingAs($sales)->get(route('asm.absensi.index'))->assertForbidden();
    }

    public function test_asm_can_access_attendance_page(): void
    {
        $this->actingAs($this->asm)->get(route('asm.absensi.index'))->assertOk();
    }

    public function test_asm_without_area_sees_warning(): void
    {
        $asmNoArea = User::factory()->asm()->create(['area_id' => null]);

        $this->actingAs($asmNoArea)
            ->get(route('asm.absensi.index'))
            ->assertOk()
            ->assertSee('Anda belum ditugaskan ke area mana pun');
    }

    // =========================================================================
    // Absen Masuk
    // =========================================================================

    public function test_asm_can_check_in_on_time(): void
    {
        Storage::fake('public');

        // Set jam masuk 08:00, toleransi 0
        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '0',
        ]);

        // Simulasi absen pukul 07:59:45 (masih tepat waktu karena dibulatkan ke 07:59)
        $testTime = today('Asia/Jakarta')->setTime(7, 59, 45);
        \Carbon\Carbon::setTestNow($testTime);
        \Carbon\CarbonImmutable::setTestNow($testTime);

        $photo = UploadedFile::fake()->image('selfie.jpg');

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => $photo,
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'date' => $testTime->toDateString(),
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);

        Storage::disk('public')->assertExists(
            Attendance::where('user_id', $this->asm->id)->first()->check_in_photo_path
        );
    }

    public function test_check_in_at_exact_start_time_is_on_time(): void
    {
        Storage::fake('public');

        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '0',
        ]);

        // Tepat 08:00:59 masih dianggap 08:00 (detik diabaikan)
        $testTime = today('Asia/Jakarta')->setTime(8, 0, 59);
        \Carbon\Carbon::setTestNow($testTime);
        \Carbon\CarbonImmutable::setTestNow($testTime);

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);
    }

    public function test_check_in_one_minute_late_is_late(): void
    {
        Storage::fake('public');

        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '0',
        ]);

        // 08:01:00 sudah terlambat 1 menit
        $testTime = today('Asia/Jakarta')->setTime(8, 1, 0);
        \Carbon\Carbon::setTestNow($testTime);
        \Carbon\CarbonImmutable::setTestNow($testTime);

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'terlambat 1 menit'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'check_in_status' => 'terlambat',
            'late_minutes' => 1,
        ]);
    }

    public function test_check_in_with_tolerance_at_deadline_is_on_time(): void
    {
        Storage::fake('public');

        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '10',
        ]);

        // Toleransi 10 menit: 08:10 masih tepat waktu
        $testTime = today('Asia/Jakarta')->setTime(8, 10, 0);
        \Carbon\Carbon::setTestNow($testTime);
        \Carbon\CarbonImmutable::setTestNow($testTime);

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);
    }

    public function test_check_in_with_tolerance_one_minute_after_deadline_is_late(): void
    {
        Storage::fake('public');

        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '10',
        ]);

        // Toleransi 10 menit: 08:11 terlambat 1 menit (dari deadline 08:10)
        $testTime = today('Asia/Jakarta')->setTime(8, 11, 0);
        \Carbon\Carbon::setTestNow($testTime);
        \Carbon\CarbonImmutable::setTestNow($testTime);

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->asm->id,
            'check_in_status' => 'terlambat',
            'late_minutes' => 1,
        ]);
    }

    public function test_cannot_check_in_twice_on_same_day(): void
    {
        Storage::fake('public');

        // Absen pertama
        $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ])->assertRedirect();

        // Absen kedua ditolak
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie2.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('error', 'Anda sudah absen masuk hari ini.');
    }

    public function test_check_in_requires_photo(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertSessionHasErrors('photo');
    }

    public function test_check_in_requires_location(): void
    {
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
        ]);

        $response->assertSessionHasErrors(['latitude', 'longitude']);
    }

    // =========================================================================
    // Absen Pulang
    // =========================================================================

    public function test_asm_can_check_out_after_check_in(): void
    {
        Storage::fake('public');

        // Absen masuk dulu
        $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('in.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        // Kemudian absen pulang
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.pulang'), [
            'photo' => UploadedFile::fake()->image('out.jpg'),
            'latitude' => -6.200100,
            'longitude' => 106.816766,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('success');

        $attendance = Attendance::where('user_id', $this->asm->id)->first();

        $this->assertNotNull($attendance->check_out_at);
        $this->assertNotNull($attendance->check_out_photo_path);
        Storage::disk('public')->assertExists($attendance->check_out_photo_path);
    }

    public function test_cannot_check_out_before_check_in(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->asm)->post(route('asm.absensi.pulang'), [
            'photo' => UploadedFile::fake()->image('out.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('error', 'Anda belum absen masuk hari ini.');
    }

    public function test_cannot_check_out_twice(): void
    {
        Storage::fake('public');

        // Absen masuk
        $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('in.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        // Absen pulang pertama
        $this->actingAs($this->asm)->post(route('asm.absensi.pulang'), [
            'photo' => UploadedFile::fake()->image('out1.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ])->assertRedirect();

        // Absen pulang kedua ditolak
        $response = $this->actingAs($this->asm)->post(route('asm.absensi.pulang'), [
            'photo' => UploadedFile::fake()->image('out2.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $response->assertRedirect(route('asm.absensi.index'))
            ->assertSessionHas('error', 'Anda sudah absen pulang hari ini.');
    }

    // =========================================================================
    // Status tidak berubah saat pengaturan diubah
    // =========================================================================

    public function test_changing_settings_does_not_affect_existing_attendance(): void
    {
        Storage::fake('public');

        // Set jam masuk 08:00, toleransi 0
        app(SettingService::class)->setMany([
            'attendance_start_time' => '08:00',
            'attendance_late_tolerance' => '0',
        ]);

        // Absen terlambat 10 menit
        $testTime = today('Asia/Jakarta')->setTime(8, 10, 0);
        \Carbon\Carbon::setTestNow($testTime);
        \Carbon\CarbonImmutable::setTestNow($testTime);

        $this->actingAs($this->asm)->post(route('asm.absensi.masuk'), [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
        ]);

        $attendance = Attendance::where('user_id', $this->asm->id)->first();
        $this->assertEquals('terlambat', $attendance->check_in_status);
        $this->assertEquals(10, $attendance->late_minutes);

        // Ubah pengaturan: toleransi jadi 15 menit (08:10 seharusnya tepat waktu)
        app(SettingService::class)->setMany([
            'attendance_late_tolerance' => '15',
        ]);

        // Refresh dari database
        $attendance->refresh();

        // Status TIDAK berubah (tetap terlambat 10 menit)
        $this->assertEquals('terlambat', $attendance->check_in_status);
        $this->assertEquals(10, $attendance->late_minutes);
    }

    // =========================================================================
    // Rekap Sales di area ASM
    // =========================================================================

    public function test_asm_can_see_sales_in_their_area(): void
    {
        Storage::fake('public');

        // Sales absen masuk tepat 08:00 WIB (start_time default = 08:00, tolerance = 0)
        // Seharusnya tepat waktu karena 08:00 tidak lebih besar dari 08:00.
        // Hari kerja tetap (Senin), supaya tidak jadi "libur" bila test dijalankan hari Minggu.
        $testTime = $this->workDay()->setTime(8, 0, 0);
        \Carbon\Carbon::setTestNow($testTime);
        \Carbon\CarbonImmutable::setTestNow($testTime);

        Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => $testTime->toDateString(),
            'area_id' => $this->sales->area_id,
            'check_in_at' => $testTime->utc(), // Explicitly convert to UTC
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index'));

        $response->assertOk();
        
        $salesData = $response->viewData('sales');
        $this->assertCount(1, $salesData);
        $this->assertEquals($this->sales->id, $salesData[0]['user']->id);
        // Karena service menghitung status berdasarkan check_in_at vs config
        $this->assertEquals('hadir', $salesData[0]['status']->value);
    }

    public function test_sales_without_check_in_still_shown_as_belum_absen(): void
    {
        // Hari kerja tetap (Senin) jam 07:00 WIB: belum absen, bukan libur.
        $testTime = $this->workDay()->setTime(7, 0, 0);
        \Carbon\Carbon::setTestNow($testTime);
        \Carbon\CarbonImmutable::setTestNow($testTime);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index'));

        $response->assertOk();
        
        $salesData = $response->viewData('sales');
        $this->assertCount(1, $salesData);
        $this->assertEquals($this->sales->id, $salesData[0]['user']->id);
        $this->assertEquals('belum_absen', $salesData[0]['status']->value);
    }

    public function test_asm_cannot_see_sales_from_other_area(): void
    {
        $otherSales = User::factory()->create(['role' => 'sales']); // Area berbeda, asm_id berbeda

        Attendance::factory()->create([
            'user_id' => $otherSales->id,
            'date' => today()->toDateString(),
            'area_id' => $otherSales->area_id,
            'check_in_at' => now()->utc(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index'));

        $response->assertOk();
        
        // Sales lain tidak muncul di view data
        $salesData = $response->viewData('sales');
        $this->assertCount(1, $salesData); // Hanya $this->sales yang muncul
        $this->assertEquals($this->sales->id, $salesData[0]['user']->id);
    }

    public function test_asm_can_view_own_attendance_detail(): void
    {
        Storage::fake('public');

        $attendance = Attendance::factory()->create([
            'user_id' => $this->asm->id,
            'date' => today()->toDateString(),
            'area_id' => null, // ASM tidak punya area tetap
            'check_in_at' => today('Asia/Jakarta')->setTime(7, 50, 0)->utc(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.show', $attendance));

        $response->assertOk();
        $this->assertEquals($this->asm->id, $response->viewData('attendance')->user_id);
    }

    public function test_asm_can_view_sales_attendance_in_their_area(): void
    {
        $attendance = Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => today()->toDateString(),
            'area_id' => $this->sales->area_id,
            'check_in_at' => today('Asia/Jakarta')->setTime(9, 5, 0)->utc(), // Terlambat
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.show', $attendance));

        $response->assertOk();
        $this->assertEquals($this->sales->id, $response->viewData('attendance')->user_id);
    }

    public function test_asm_cannot_view_sales_attendance_from_other_area(): void
    {
        $otherSales = User::factory()->create(['role' => 'sales']); // asm_id berbeda

        $attendance = Attendance::factory()->create([
            'user_id' => $otherSales->id,
            'date' => today()->toDateString(),
            'area_id' => $otherSales->area_id,
            'check_in_at' => now()->utc(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.show', $attendance));

        $response->assertNotFound();
    }

    // =========================================================================
    // Filter
    // =========================================================================

    public function test_can_filter_by_date(): void
    {
        $yesterday = today()->subDay();

        Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => $yesterday->toDateString(),
            'area_id' => $this->sales->area_id,
            'check_in_at' => $yesterday->setTime(8, 0)->utc(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index', [
            'tanggal' => $yesterday->toDateString(),
        ]));

        $response->assertOk();
        
        $salesData = $response->viewData('sales');
        $this->assertCount(1, $salesData);
        $this->assertEquals($this->sales->id, $salesData[0]['user']->id);
    }

    public function test_can_filter_by_sales(): void
    {
        $sales2 = User::factory()->create([
            'role' => 'sales',
            'asm_id' => $this->asm->id,
            'area_id' => \App\Models\Area::factory()->create()->id,
        ]);

        Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => today()->toDateString(),
            'area_id' => $this->sales->area_id,
            'check_in_at' => now()->utc(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index', [
            'sales' => $this->sales->id,
        ]));

        $response->assertOk();
        
        $salesData = $response->viewData('sales');
        $this->assertCount(1, $salesData);
        $this->assertEquals($this->sales->id, $salesData[0]['user']->id);
    }

    public function test_can_filter_by_status_terlambat(): void
    {
        // Hari kerja tetap (Senin), supaya tidak jadi "libur" bila test dijalankan hari Minggu.
        $testDate = $this->workDay();
        \Carbon\Carbon::setTestNow($testDate->copy()->setTime(12, 0, 0));
        \Carbon\CarbonImmutable::setTestNow($testDate->copy()->setTime(12, 0, 0));
        
        // Sales 1: terlambat (absen jam 09:00, lebih dari start_time 08:00)
        $lateTime = $testDate->copy()->setTime(9, 0, 0);
        Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => $lateTime->toDateString(),
            'area_id' => $this->sales->area_id,
            'check_in_at' => $lateTime->utc(),
        ]);

        $sales2 = User::factory()->create([
            'role' => 'sales',
            'asm_id' => $this->asm->id,
            'area_id' => \App\Models\Area::factory()->create()->id,
        ]);

        // Sales 2: tepat waktu (absen jam 07:30, sebelum start_time 08:00)
        $onTimeTime = $testDate->copy()->setTime(7, 30, 0);
        Attendance::factory()->create([
            'user_id' => $sales2->id,
            'date' => $onTimeTime->toDateString(),
            'area_id' => $sales2->area_id,
            'check_in_at' => $onTimeTime->utc(),
        ]);

        $response = $this->actingAs($this->asm)->get(route('asm.absensi.index', [
            'status' => 'terlambat',
        ]));

        $response->assertOk();
        
        $salesData = $response->viewData('sales');
        $this->assertCount(1, $salesData);
        $this->assertEquals($this->sales->id, $salesData[0]['user']->id);
        $this->assertEquals('terlambat', $salesData[0]['status']->value);
    }

    // =========================================================================
    // Master tidak bisa ubah pengaturan dari role lain
    // =========================================================================

    public function test_only_master_can_change_attendance_settings(): void
    {
        $master = User::factory()->master()->create();

        $response = $this->actingAs($master)->patch(route('master.profile.attendance-settings'), [
            'attendance_start_time' => '09:00',
            'attendance_late_tolerance' => 15,
            'work_days' => [1, 2, 3, 4, 5], // Senin-Jumat
        ]);

        $response->assertRedirect(route('master.profile.edit'))
            ->assertSessionHas('success');

        $this->assertEquals('09:00', app(SettingService::class)->get('attendance_start_time'));
        $this->assertEquals('15', app(SettingService::class)->get('attendance_late_tolerance'));
    }
}
