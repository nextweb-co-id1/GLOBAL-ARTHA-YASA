<?php

namespace Tests\Feature\Sales;

use App\Models\Area;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\SettingService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Panel Sales: absen pagi / absen sore memakai AttendanceService bersama ASM. */
class SalesAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sales = User::factory()->withArea(Area::factory()->create())->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function freeze(int $hour, int $minute, int $second = 0): Carbon
    {
        $time = today('Asia/Jakarta')->setTime($hour, $minute, $second);
        Carbon::setTestNow($time);
        CarbonImmutable::setTestNow($time);

        return $time;
    }

    private function payload(string $name = 'selfie.jpg'): array
    {
        return [
            'photo' => UploadedFile::fake()->image($name),
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            // Diabaikan bila tepat waktu; wajib bila terlambat.
            'late_reason' => 'Macet di jalan raya.',
        ];
    }

    private function checkIn(string $name = 'in.jpg'): TestResponse
    {
        return $this->actingAs($this->sales)->post(route('sales.attendance.check-in'), $this->payload($name));
    }

    private function checkOut(string $name = 'out.jpg'): TestResponse
    {
        return $this->actingAs($this->sales)->post(route('sales.attendance.check-out'), $this->payload($name));
    }

    // Akses ----------------------------------------------------------------

    public function test_non_sales_roles_cannot_access_attendance_page(): void
    {
        foreach ([User::factory()->asm()->create(), User::factory()->logistik()->create(), User::factory()->master()->create()] as $user) {
            $this->actingAs($user)->get(route('sales.attendance.index'))->assertForbidden();
        }
    }

    public function test_non_sales_cannot_check_in(): void
    {
        Storage::fake('public');

        $this->actingAs(User::factory()->asm()->create())
            ->post(route('sales.attendance.check-in'), $this->payload())
            ->assertForbidden();

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('sales.attendance.index'))->assertRedirect(route('login'));
    }

    public function test_sales_can_access_attendance_page(): void
    {
        $this->actingAs($this->sales)
            ->get(route('sales.attendance.index'))
            ->assertOk()
            ->assertSee('Absen Datang')->assertSee('Absen Pulang')->assertSee('Sakit')->assertSee('Izin')
            ->assertSee("openPhotoDialog(\$el, 'in')")
            ->assertViewHas('area', fn ($area) => $area?->id === $this->sales->area_id);
    }

    public function test_sales_without_area_sees_warning(): void
    {
        $noArea = User::factory()->create(['role' => User::ROLE_SALES, 'area_id' => null]);

        $this->actingAs($noArea)
            ->get(route('sales.attendance.index'))
            ->assertOk()
            ->assertSee('Anda belum ditugaskan ke area mana pun');
    }

    // Absen pagi -----------------------------------------------------------

    public function test_sales_can_check_in_on_time(): void
    {
        Storage::fake('public');
        app(SettingService::class)->setMany(['attendance_start_time' => '08:00', 'attendance_late_tolerance' => '0']);
        $time = $this->freeze(7, 59, 45);

        $this->checkIn()
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Absen pagi berhasil') && str_contains($msg, 'tepat waktu'));

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->sales->id,
            'date' => $time->toDateString(),
            'area_id' => $this->sales->area_id,
            'check_in_status' => 'tepat_waktu',
            'late_minutes' => 0,
        ]);

        Storage::disk('public')->assertExists(Attendance::where('user_id', $this->sales->id)->first()->check_in_photo_path);
    }

    public function test_check_in_at_exact_start_time_is_on_time(): void
    {
        Storage::fake('public');
        app(SettingService::class)->setMany(['attendance_start_time' => '08:00', 'attendance_late_tolerance' => '0']);
        $this->freeze(8, 0, 59);

        $this->checkIn()->assertRedirect(route('sales.attendance.index'));

        $this->assertDatabaseHas('attendances', ['user_id' => $this->sales->id, 'check_in_status' => 'tepat_waktu', 'late_minutes' => 0]);
    }

    public function test_check_in_one_minute_late_is_late(): void
    {
        Storage::fake('public');
        app(SettingService::class)->setMany(['attendance_start_time' => '08:00', 'attendance_late_tolerance' => '0']);
        $this->freeze(8, 1, 0);

        $this->checkIn()
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'terlambat 1 menit'));

        $this->assertDatabaseHas('attendances', ['user_id' => $this->sales->id, 'check_in_status' => 'terlambat', 'late_minutes' => 1]);
    }

    public function test_check_in_respects_tolerance(): void
    {
        Storage::fake('public');
        app(SettingService::class)->setMany(['attendance_start_time' => '08:00', 'attendance_late_tolerance' => '10']);

        $this->freeze(8, 10, 0);
        $this->checkIn()->assertRedirect(route('sales.attendance.index'));
        $this->assertDatabaseHas('attendances', ['user_id' => $this->sales->id, 'check_in_status' => 'tepat_waktu', 'late_minutes' => 0]);

        Attendance::query()->delete();

        $this->freeze(8, 11, 0);
        $this->checkIn()->assertRedirect(route('sales.attendance.index'));
        $this->assertDatabaseHas('attendances', ['user_id' => $this->sales->id, 'check_in_status' => 'terlambat', 'late_minutes' => 1]);
    }

    public function test_cannot_check_in_twice_on_same_day(): void
    {
        Storage::fake('public');

        $this->checkIn()->assertRedirect();

        $this->checkIn('again.jpg')
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('error', 'Anda sudah absen pagi hari ini.')
            ->assertSessionHasErrors('attendance');

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_check_in_requires_photo_and_location(): void
    {
        $this->actingAs($this->sales)
            ->post(route('sales.attendance.check-in'), ['latitude' => -6.2, 'longitude' => 106.8])
            ->assertSessionHasErrors('photo');

        $this->actingAs($this->sales)
            ->post(route('sales.attendance.check-in'), ['photo' => UploadedFile::fake()->image('a.jpg')])
            ->assertSessionHasErrors(['latitude', 'longitude']);

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_cannot_check_in_on_approved_leave(): void
    {
        Storage::fake('public');
        $today = today('Asia/Jakarta')->toDateString();

        LeaveRequest::create([
            'user_id' => $this->sales->id, 'type' => 'sakit', 'start_date' => $today, 'end_date' => $today,
            'reason' => 'Demam', 'status' => 'approved', 'decided_at' => now(),
        ]);

        $this->actingAs($this->sales)->get(route('sales.attendance.index'))
            ->assertOk()
            ->assertSee('Tidak perlu absen')
            ->assertDontSee("openPhotoDialog(\$el, 'in')")
            ->assertDontSee("openLeaveDialog(\$el, 'sakit')");

        $this->checkIn()
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'Tidak perlu absen'));

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_pending_leave_does_not_block_check_in(): void
    {
        Storage::fake('public');
        $today = today('Asia/Jakarta')->toDateString();

        LeaveRequest::create([
            'user_id' => $this->sales->id, 'type' => 'izin', 'start_date' => $today, 'end_date' => $today,
            'reason' => 'Urusan keluarga', 'status' => 'pending',
        ]);

        $this->checkIn()->assertSessionHas('success');
        $this->assertDatabaseCount('attendances', 1);
    }

    // Absen sore -----------------------------------------------------------

    public function test_sales_can_check_out_after_check_in(): void
    {
        Storage::fake('public');

        $this->checkIn();

        $this->checkOut()
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Absen sore berhasil'));

        $attendance = Attendance::where('user_id', $this->sales->id)->first();
        $this->assertNotNull($attendance->check_out_at);
        Storage::disk('public')->assertExists($attendance->check_out_photo_path);

        $this->actingAs($this->sales)->get(route('sales.attendance.index'))->assertSee('Absen hari ini lengkap');
    }

    public function test_cannot_check_out_before_check_in(): void
    {
        Storage::fake('public');

        $this->checkOut()
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('error', 'Anda belum absen pagi hari ini.');
    }

    public function test_cannot_check_out_twice(): void
    {
        Storage::fake('public');

        $this->checkIn();
        $this->checkOut('out1.jpg')->assertRedirect();

        $this->checkOut('out2.jpg')
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('error', 'Anda sudah absen sore hari ini.');
    }

    public function test_page_shows_today_status_and_history(): void
    {
        Storage::fake('public');
        $this->freeze(7, 30);

        $this->checkIn();

        $this->actingAs($this->sales)
            ->get(route('sales.attendance.index'))
            ->assertOk()
            ->assertSee("openPhotoDialog(\$el, 'out')")
            ->assertSee('Riwayat 7 Hari Terakhir')
            ->assertViewHas('myAttendance', fn ($a) => $a?->user_id === $this->sales->id)
            ->assertViewHas('myHistory', fn ($h) => $h->count() === 1);
    }

    public function test_changing_settings_does_not_affect_existing_attendance(): void
    {
        Storage::fake('public');
        app(SettingService::class)->setMany(['attendance_start_time' => '08:00', 'attendance_late_tolerance' => '0']);
        $this->freeze(8, 10, 0);

        $this->checkIn();
        app(SettingService::class)->setMany(['attendance_late_tolerance' => '15']);

        $attendance = Attendance::where('user_id', $this->sales->id)->first();
        $this->assertSame('terlambat', $attendance->check_in_status);
        $this->assertEquals(10, $attendance->late_minutes);
    }

    // Terlambat: alasan wajib, bukti opsional --------------------------------

    public function test_late_check_in_without_reason_is_rejected(): void
    {
        Storage::fake('public');
        app(SettingService::class)->setMany(['attendance_start_time' => '08:00', 'attendance_late_tolerance' => '0']);
        $this->freeze(9, 20, 0);

        $payload = $this->payload();
        unset($payload['late_reason']);

        $this->actingAs($this->sales)->post(route('sales.attendance.check-in'), $payload)
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'terlambat 1 jam 20 menit') && str_contains($m, 'Alasan terlambat wajib'));

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_late_check_in_saves_reason_and_proof(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        app(SettingService::class)->setMany(['attendance_start_time' => '08:00', 'attendance_late_tolerance' => '0']);
        $this->freeze(9, 20, 0);

        $this->actingAs($this->sales)->post(route('sales.attendance.check-in'), $this->payload() + [
            'late_proof' => UploadedFile::fake()->image('ban-bocor.jpg'),
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'terlambat 1 jam 20 menit'));

        $attendance = Attendance::where('user_id', $this->sales->id)->firstOrFail();
        $this->assertSame('Macet di jalan raya.', $attendance->late_reason);
        $this->assertNotNull($attendance->late_proof_path);
        Storage::disk('private')->assertExists($attendance->late_proof_path);

        // Pemilik & ASM atasan bisa membuka bukti; Sales lain tidak.
        $this->actingAs($this->sales)->get($attendance->late_proof_url)->assertOk();
        $asm = User::factory()->asm()->create();
        $this->sales->update(['asm_id' => $asm->id]);
        $this->actingAs($asm)->get($attendance->late_proof_url)->assertOk();
        $this->actingAs(User::factory()->withArea(Area::factory()->create())->create())->get($attendance->late_proof_url)->assertNotFound();

        $this->actingAs($this->sales)->get(route('sales.attendance.show', $attendance))
            ->assertOk()->assertSee('Alasan Terlambat')->assertSee('Macet di jalan raya.');
    }

    public function test_on_time_check_in_ignores_late_reason(): void
    {
        Storage::fake('public');
        app(SettingService::class)->setMany(['attendance_start_time' => '08:00', 'attendance_late_tolerance' => '0']);
        $this->freeze(7, 45, 0);

        $this->checkIn()->assertSessionHas('success');

        $this->assertDatabaseHas('attendances', ['user_id' => $this->sales->id, 'check_in_status' => 'tepat_waktu', 'late_reason' => null, 'late_proof_path' => null]);
    }

    // Sakit / izin dari halaman Absensi ---------------------------------------

    public function test_sick_from_attendance_page_requires_proof_and_returns_to_attendance(): void
    {
        Storage::fake('private');
        $today = today('Asia/Jakarta')->toDateString();
        $base = ['from' => 'attendance', 'type' => 'sakit', 'start_date' => $today, 'end_date' => $today, 'reason' => 'Demam tinggi sejak semalam.'];

        $this->actingAs($this->sales)->from(route('sales.attendance.index'))->post(route('sales.leaves.store'), $base)
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHasErrors('attachment');
        $this->assertDatabaseCount('leave_requests', 0);

        $this->actingAs($this->sales)->post(route('sales.leaves.store'), $base + ['attachment' => UploadedFile::fake()->image('surat-dokter.jpg')])
            ->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Pengajuan sakit terkirim'));

        $this->assertDatabaseHas('leave_requests', ['user_id' => $this->sales->id, 'type' => 'sakit', 'status' => 'pending']);

        // Halaman Absensi: pengajuan menunggu tampil, tombol sakit/izin dinonaktifkan.
        $this->actingAs($this->sales)->get(route('sales.attendance.index'))
            ->assertSee('menunggu persetujuan ASM')
            ->assertDontSee("openLeaveDialog(\$el, 'sakit')");
    }

    public function test_permission_from_attendance_page_proof_is_optional(): void
    {
        $today = today('Asia/Jakarta')->toDateString();

        $this->actingAs($this->sales)->post(route('sales.leaves.store'), [
            'from' => 'attendance', 'type' => 'izin', 'start_date' => $today, 'end_date' => $today, 'reason' => 'Mengurus KTP di kecamatan.',
        ])->assertRedirect(route('sales.attendance.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leave_requests', ['user_id' => $this->sales->id, 'type' => 'izin', 'attachment_path' => null]);
    }

    // Detail ---------------------------------------------------------------

    public function test_sales_can_view_own_attendance_detail(): void
    {
        $attendance = Attendance::factory()->create([
            'user_id' => $this->sales->id,
            'date' => today()->toDateString(),
            'area_id' => $this->sales->area_id,
            'check_in_at' => today('Asia/Jakarta')->setTime(7, 50)->utc(),
        ]);

        $this->actingAs($this->sales)
            ->get(route('sales.attendance.show', $attendance))
            ->assertOk()
            ->assertSee('Absen Pagi')
            ->assertViewHas('attendance', fn ($a) => $a->id === $attendance->id);
    }

    public function test_sales_cannot_view_other_users_attendance(): void
    {
        $other = User::factory()->withArea(Area::factory()->create())->create();
        $attendance = Attendance::factory()->create([
            'user_id' => $other->id,
            'date' => today()->toDateString(),
            'area_id' => $other->area_id,
            'check_in_at' => now()->utc(),
        ]);

        $this->actingAs($this->sales)->get(route('sales.attendance.show', $attendance))->assertNotFound();
    }
}
