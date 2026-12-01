<?php

namespace Tests\Feature;

use App\Approvals\Handlers\AsmLeaveApprovalHandler;
use App\Models\Area;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Enums\StockMovementType;
use App\Models\AsmAreaRotation;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\SalesAreaRotation;
use App\Services\ConsignmentService;
use App\Services\OrderService;
use App\Services\StockService;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Perbaikan temuan setelah penggabungan:
 *  - B1 absensi Sales menyimpan area tugas hari ini (rotasi), bukan area profil;
 *  - B2 pesan absensi Sales memakai "absen pagi/sore";
 *  - B3 file private hanya untuk pemilik / Master / ASM atasan;
 *  - B4 lampiran cuti ASM (disk private) tampil di detail approval Master.
 */
class BugFixesAfterMergeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $time = today('Asia/Jakarta')->setTime(7, 30);
        Carbon::setTestNow($time);
        CarbonImmutable::setTestNow($time);
        Storage::fake('public');
        Storage::fake('private');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function payload(): array
    {
        return ['photo' => UploadedFile::fake()->image('a.jpg'), 'latitude' => -7.47, 'longitude' => 112.43];
    }

    public function test_sales_attendance_uses_current_rotation_area_and_sales_wording(): void
    {
        $home = Area::factory()->create();
        $rotated = Area::factory()->create();
        $sales = User::factory()->withArea($home)->create();
        SalesAreaRotation::factory()->running()->create(['sales_id' => $sales->id, 'area_id' => $rotated->id]);

        $this->actingAs($sales)->post(route('sales.attendance.check-in'), $this->payload());
        $this->assertSame($rotated->id, Attendance::where('user_id', $sales->id)->value('area_id'));

        $this->actingAs($sales)->post(route('sales.attendance.check-in'), $this->payload())
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'absen pagi'));
    }

    public function test_private_file_only_for_owner_master_and_supervising_asm(): void
    {
        $asm = User::factory()->asm()->create();
        $path = Storage::disk('private')->putFileAs('leave_attachments', UploadedFile::fake()->create('s.pdf', 10, 'application/pdf'), 's.pdf');
        LeaveRequest::factory()->create(['user_id' => $asm->id, 'attachment_path' => $path]);
        $url = route('private.files.show', ['path' => $path]);

        $this->actingAs($asm)->get($url)->assertOk();
        $this->actingAs(User::factory()->master()->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->asm()->create())->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();

        // File private tanpa pengajuan pemilik & path traversal -> 404.
        Storage::disk('private')->put('other/secret.txt', 'x');
        $this->actingAs($asm)->get(route('private.files.show', ['path' => 'other/secret.txt']))->assertNotFound();
        $this->actingAs($asm)->get(route('private.files.show', ['path' => '../.env']))->assertNotFound();
    }

    public function test_master_approval_detail_links_private_asm_leave_attachment(): void
    {
        $asm = User::factory()->asm()->create();
        $path = Storage::disk('private')->putFileAs('leave_attachments', UploadedFile::fake()->create('s.pdf', 10, 'application/pdf'), 's.pdf');
        $leave = LeaveRequest::factory()->create(['user_id' => $asm->id, 'attachment_path' => $path]);

        $detail = app(AsmLeaveApprovalHandler::class)->detailData($leave);

        $this->assertSame(route('private.files.show', ['path' => $path]), $detail['attachmentUrl']);
    }

    public function test_order_counts_pending_titip_as_reserved_stock(): void
    {
        $area = Area::factory()->create();
        $asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $area->id, 'start_date' => today()->subDays(5)->toDateString(), 'end_date' => null]);
        $sales = User::factory()->withArea($area)->create(['asm_id' => $asm->id]);
        $outlet = Outlet::factory()->create(['area_id' => $area->id]);
        $teh = Product::factory()->create();
        app(StockService::class)->apply($teh, $area, 10, StockMovementType::StokMasuk);

        // Titip Sales 8 menunggu validasi ASM -> order hanya boleh 2.
        app(ConsignmentService::class)->createTitip($sales, $outlet, [$teh->id => 8]);
        $this->assertSame(2, app(OrderService::class)->availableStock($area->id, [$teh->id])[$teh->id]);

        $this->expectException(ValidationException::class);
        app(OrderService::class)->create($sales, $outlet, [$teh->id => 3]);
    }

    public function test_sales_leave_attachment_is_private_and_visible_to_supervising_asm(): void
    {
        $area = Area::factory()->create();
        $asm = User::factory()->asm()->create();
        $sales = User::factory()->withArea($area)->create(['asm_id' => $asm->id]);
        $this->actingAs($sales)->post(route('sales.leaves.store'), [
            'type' => 'sakit', 'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(),
            'reason' => 'Demam tinggi', 'attachment' => UploadedFile::fake()->create('surat.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $leave = LeaveRequest::latest('id')->first();

        Storage::disk('private')->assertExists($leave->attachment_path);
        Storage::disk('public')->assertMissing($leave->attachment_path);
        $url = route('private.files.show', ['path' => $leave->attachment_path]);
        $this->actingAs($sales)->get(route('sales.leaves.show', $leave))->assertSee($url, false);
        $this->actingAs($asm)->get($url)->assertOk();
        $this->actingAs(User::factory()->withArea($area)->create())->get($url)->assertNotFound();
    }

    public function test_schedule_with_invalid_date_falls_back_to_today(): void
    {
        $sales = User::factory()->withArea(Area::factory()->create())->create();

        $this->actingAs($sales)->get(route('sales.schedules.index', ['tanggal' => '2026-13-45']))->assertOk();
        $this->actingAs($sales)->get(route('sales.schedules.index', ['tanggal' => 'abc']))->assertOk();
    }

    public function test_attendance_time_is_stored_utc_and_shown_in_wib(): void
    {
        // setUp: hari ini 07.30 WIB. Dulu tersimpan jam dinding WIB -> tampil 14.30 (+7 jam).
        $sales = User::factory()->withArea(Area::factory()->create())->create();
        $this->actingAs($sales)->post(route('sales.attendance.check-in'), $this->payload())->assertSessionHasNoErrors();

        $attendance = Attendance::where('user_id', $sales->id)->sole();
        $this->assertSame('00:30', substr($attendance->getRawOriginal('check_in_at'), 11, 5));
        $this->assertSame('07.30', Attendance::time($attendance->check_in_at));
        $this->assertFalse($attendance->is_late);
        $this->actingAs($sales)->get(route('sales.attendance.index'))->assertSee('07.30 WIB');
    }

    public function test_pushed_page_scripts_are_rendered_by_layout(): void
    {
        // Dulu layout tidak punya @stack('scripts'): form cuti ASM (leaveForm) & peta detail absensi mati.
        $asm = User::factory()->asm()->create();
        $this->actingAs($asm)->get(route('asm.pengajuan.create'))->assertOk()->assertSee('function leaveForm()', false);

        $sales = User::factory()->withArea(Area::factory()->create())->create();
        $this->actingAs($sales)->post(route('sales.attendance.check-in'), $this->payload());
        $attendance = Attendance::where('user_id', $sales->id)->sole();
        $this->actingAs($sales)->get(route('sales.attendance.show', $attendance))->assertOk()->assertSee('leaflet.js', false);
    }
}
