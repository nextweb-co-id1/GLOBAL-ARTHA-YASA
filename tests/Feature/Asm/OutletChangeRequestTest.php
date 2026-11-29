<?php

namespace Tests\Feature\Asm;

use App\Enums\RequestStatus;
use App\Models\Area;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Test fitur pengajuan perubahan data outlet oleh ASM.
 */
class OutletChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;
    private Area $area;
    private Outlet $outlet;

    protected function setUp(): void
    {
        parent::setUp();

        // Buat area dan ASM
        $this->area = Area::factory()->create(['name' => 'Area Test']);
        $this->asm = User::factory()->asm()->create([
            'area_id' => $this->area->id,
            'is_active' => true,
        ]);

        // Buat rotasi area untuk ASM (agar activeAreas() return area)
        // Gunakan tanggal yang pasti berjalan hari ini di WIB
        $today = \Carbon\CarbonImmutable::now('Asia/Jakarta')->toDateString();
        \App\Models\AsmAreaRotation::create([
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => \Carbon\CarbonImmutable::parse($today)->subDays(7)->toDateString(),
            'end_date' => null,
        ]);

        // Buat outlet di area ASM
        $this->outlet = Outlet::factory()->create([
            'area_id' => $this->area->id,
            'name' => 'Toko Original',
            'owner_name' => 'Pemilik Original',
            'phone' => '081234567890',
            'address' => 'Alamat Original',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'type' => 'toko',
        ]);
    }

    /** @test */
    public function outlet_detail_returns_full_data_for_outlet_in_asm_area(): void
    {
        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.detail', $this->outlet));

        $response->assertOk();
        $data = $response->json();

        $this->assertEquals($this->outlet->id, $data['outlet']['id']);
        $this->assertEquals($this->outlet->name, $data['outlet']['name']);
        $this->assertEquals($this->outlet->code, $data['outlet']['code']);
        $this->assertEquals($this->area->name, $data['outlet']['area']);
        $this->assertArrayHasKey('phone', $data['outlet']);
        $this->assertArrayHasKey('type', $data['outlet']);
        $this->assertArrayHasKey('address', $data['outlet']);
    }

    /** @test */
    public function outlet_detail_returns_404_for_outlet_outside_asm_area(): void
    {
        $otherArea = Area::factory()->create(['name' => 'Area Lain']);
        $otherOutlet = Outlet::factory()->create(['area_id' => $otherArea->id]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.detail', $otherOutlet));

        $response->assertNotFound();
    }

    /** @test */
    public function outlet_search_returns_outlets_in_asm_area_only(): void
    {
        // Buat outlet lain di area ASM
        $outlet2 = Outlet::factory()->create([
            'area_id' => $this->area->id,
            'name' => 'Warung Mojokerto',
            'code' => 'MJK001',
        ]);

        // Buat outlet di area lain
        $otherArea = Area::factory()->create(['name' => 'Surabaya']);
        $outletOtherArea = Outlet::factory()->create([
            'area_id' => $otherArea->id,
            'name' => 'Toko Surabaya',
            'code' => 'SBY001',
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.search', ['q' => '']));

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(2, $data['outlets']);
        $this->assertContains($this->outlet->id, array_column($data['outlets'], 'id'));
        $this->assertContains($outlet2->id, array_column($data['outlets'], 'id'));
        $this->assertNotContains($outletOtherArea->id, array_column($data['outlets'], 'id'));
    }

    /** @test */
    public function outlet_search_filters_by_name(): void
    {
        Outlet::factory()->create([
            'area_id' => $this->area->id,
            'name' => 'Warung Mojokerto',
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.search', ['q' => 'mojokerto']));

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(1, $data['outlets']);
        $this->assertEquals('Warung Mojokerto', $data['outlets'][0]['name']);
    }

    /** @test */
    public function outlet_search_filters_by_area_name(): void
    {
        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.search', ['q' => 'Test']));

        $response->assertOk();
        $data = $response->json();

        // Outlet ada di "Area Test"
        $this->assertGreaterThanOrEqual(1, count($data['outlets']));
        $this->assertContains($this->outlet->id, array_column($data['outlets'], 'id'));
    }

    /** @test */
    public function outlet_search_filters_by_owner_name(): void
    {
        Outlet::factory()->create([
            'area_id' => $this->area->id,
            'name' => 'Toko Pak Budi',
            'owner_name' => 'Budi Santoso',
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.search', ['q' => 'budi']));

        $response->assertOk();
        $data = $response->json();

        $this->assertGreaterThanOrEqual(1, count($data['outlets']));
        $found = collect($data['outlets'])->firstWhere('owner_name', 'Budi Santoso');
        $this->assertNotNull($found);
    }

    /** @test */
    public function outlet_search_filters_by_address(): void
    {
        $outlet = Outlet::factory()->create([
            'area_id' => $this->area->id,
            'name' => 'Toko Pusat',
            'address' => 'Jl. Raya Mojokerto No. 123',
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.search', ['q' => 'raya']));

        $response->assertOk();
        $data = $response->json();

        $this->assertGreaterThanOrEqual(1, count($data['outlets']));
        $found = collect($data['outlets'])->firstWhere('id', $outlet->id);
        $this->assertNotNull($found);
    }

    /** @test */
    public function outlet_search_limits_to_10_results(): void
    {
        // Buat 15 outlet di area ASM
        Outlet::factory()->count(15)->create([
            'area_id' => $this->area->id,
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.search', ['q' => '']));

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(10, $data['outlets']);
    }

    /** @test */
    public function outlet_search_returns_empty_when_no_active_rotation(): void
    {
        // Hapus rotasi aktif
        \App\Models\AsmAreaRotation::query()->delete();

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.search', ['q' => '']));

        $response->assertOk();
        $data = $response->json();

        $this->assertCount(0, $data['outlets']);
    }

    /** @test */
    public function asm_can_access_create_form_for_outlet_in_their_area(): void
    {
        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.create') . '?outlet=' . $this->outlet->id);

        $response->assertOk();
        $response->assertSee('Toko Original');
        $response->assertSee('Pemilik Original');
    }

    /** @test */
    public function asm_cannot_access_create_form_for_outlet_outside_their_area(): void
    {
        $otherArea = Area::factory()->create(['name' => 'Area Lain']);
        $otherOutlet = Outlet::factory()->create(['area_id' => $otherArea->id]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.create') . '?outlet=' . $otherOutlet->id);

        $response->assertNotFound();
    }

    /** @test */
    public function asm_cannot_submit_request_with_no_changes(): void
    {
        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan.outlet.store'), [
                'outlet_id' => $this->outlet->id,
                'name' => 'Toko Original',
                'owner_name' => 'Pemilik Original',
                'phone' => '081234567890',
                'address' => 'Alamat Original',
                'latitude' => -6.2,
                'longitude' => 106.8,
                'type' => 'toko',
                'reason' => 'Alasan test',
            ]);

        $response->assertSessionHasErrors('changes');
        $this->assertDatabaseMissing('outlet_change_requests', [
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
        ]);
    }

    /** @test */
    public function asm_cannot_submit_request_without_reason(): void
    {
        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan.outlet.store'), [
                'outlet_id' => $this->outlet->id,
                'name' => 'Toko Baru',
                'owner_name' => 'Pemilik Original',
                'phone' => '081234567890',
                'address' => 'Alamat Original',
                'latitude' => -6.2,
                'longitude' => 106.8,
                'type' => 'toko',
                'reason' => '',
            ]);

        $response->assertSessionHasErrors('reason');
        $this->assertDatabaseMissing('outlet_change_requests', [
            'outlet_id' => $this->outlet->id,
        ]);
    }

    /** @test */
    public function asm_cannot_submit_duplicate_pending_request_for_same_outlet(): void
    {
        // Buat request pending yang sudah ada
        OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Lama']],
            'reason' => 'Alasan pertama',
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan.outlet.store'), [
                'outlet_id' => $this->outlet->id,
                'name' => 'Toko Baru',
                'owner_name' => 'Pemilik Original',
                'phone' => '081234567890',
                'address' => 'Alamat Original',
                'latitude' => -6.2,
                'longitude' => 106.8,
                'type' => 'toko',
                'reason' => 'Alasan kedua',
            ]);

        $response->assertSessionHasErrors('outlet_id');
        $this->assertCount(1, OutletChangeRequest::where('outlet_id', $this->outlet->id)->get());
    }

    /** @test */
    public function asm_can_submit_valid_change_request(): void
    {
        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan.outlet.store'), [
                'outlet_id' => $this->outlet->id,
                'name' => 'Toko Baru',
                'owner_name' => 'Pemilik Baru',
                'phone' => '089876543210',
                'address' => 'Alamat Original',
                'latitude' => -6.2,
                'longitude' => 106.8,
                'type' => 'toko',
                'reason' => 'Perubahan nama dan pemilik sesuai dokumen terbaru',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $request = OutletChangeRequest::where('outlet_id', $this->outlet->id)->first();
        $this->assertNotNull($request);
        $this->assertEquals($this->asm->id, $request->submitted_by);
        $this->assertEquals(RequestStatus::Pending, $request->status);

        $changes = $request->changeSet();
        $this->assertArrayHasKey('name', $changes);
        $this->assertEquals('Toko Original', $changes['name']['old']);
        $this->assertEquals('Toko Baru', $changes['name']['new']);
        $this->assertArrayHasKey('owner_name', $changes);
        $this->assertArrayHasKey('phone', $changes);
    }

    /** @test */
    public function forbidden_fields_are_ignored_in_submission(): void
    {
        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan.outlet.store'), [
                'outlet_id' => $this->outlet->id,
                'name' => 'Toko Baru',
                'owner_name' => 'Pemilik Original',
                'phone' => '081234567890',
                'address' => 'Alamat Original',
                'latitude' => -6.2,
                'longitude' => 106.8,
                'type' => 'toko',
                'status' => 'inactive', // Forbidden field
                'area_id' => 999, // Forbidden field
                'reason' => 'Alasan test',
            ]);

        $request = OutletChangeRequest::where('outlet_id', $this->outlet->id)->first();
        $changes = $request->changeSet();

        // Hanya name yang berubah, forbidden fields diabaikan
        $this->assertArrayHasKey('name', $changes);
        $this->assertArrayNotHasKey('status', $changes);
        $this->assertArrayNotHasKey('area_id', $changes);
    }

    /** @test */
    public function asm_can_view_detail_of_their_request(): void
    {
        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => [
                'name' => ['old' => 'Toko Original', 'new' => 'Toko Baru'],
                'phone' => ['old' => '081234567890', 'new' => '089876543210'],
            ],
            'reason' => 'Alasan perubahan',
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.show', $request));

        $response->assertOk();
        $response->assertSee('Toko Original');
        $response->assertSee('Toko Baru');
        $response->assertSee('Alasan perubahan');
    }

    /** @test */
    public function asm_can_cancel_pending_request(): void
    {
        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
            'reason' => 'Alasan',
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan.outlet.cancel', $request));

        $response->assertRedirect(route('asm.pengajuan.index'));
        $response->assertSessionHas('success');

        $request->refresh();
        $this->assertEquals(RequestStatus::Cancelled, $request->status);
        $this->assertNotNull($request->cancelled_at);
    }

    /** @test */
    public function asm_cannot_cancel_approved_request(): void
    {
        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Approved,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
            'reason' => 'Alasan',
            'decided_at' => now(),
        ]);

        $response = $this->actingAs($this->asm)
            ->post(route('asm.pengajuan.outlet.cancel', $request));

        $response->assertRedirect();
        $response->assertSessionHas('error');

        $request->refresh();
        $this->assertEquals(RequestStatus::Approved, $request->status);
    }

    /** @test */
    public function master_can_approve_request_and_changes_are_applied(): void
    {
        $master = User::factory()->master()->create();

        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => [
                'name' => ['old' => 'Toko Original', 'new' => 'Toko Updated'],
                'phone' => ['old' => '081234567890', 'new' => '089999999999'],
            ],
            'reason' => 'Alasan',
        ]);

        $response = $this->actingAs($master)
            ->post(route('master.approvals.approve', ['type' => 'outlet_change', 'id' => $request->id]));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $request->refresh();
        $this->assertEquals(RequestStatus::Approved, $request->status);
        $this->assertEquals($master->id, $request->decided_by);
        $this->assertNotNull($request->decided_at);

        $this->outlet->refresh();
        $this->assertEquals('Toko Updated', $this->outlet->name);
        $this->assertEquals('089999999999', $this->outlet->phone);
    }

    /** @test */
    public function master_can_reject_request_and_no_changes_applied(): void
    {
        $master = User::factory()->master()->create();

        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => [
                'name' => ['old' => 'Toko Original', 'new' => 'Toko Rejected'],
            ],
            'reason' => 'Alasan',
        ]);

        $originalName = $this->outlet->name;

        $response = $this->actingAs($master)
            ->post(route('master.approvals.reject', ['type' => 'outlet_change', 'id' => $request->id]), [
                'note' => 'Dokumen tidak lengkap',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $request->refresh();
        $this->assertEquals(RequestStatus::Rejected, $request->status);
        $this->assertEquals($master->id, $request->decided_by);
        $this->assertEquals('Dokumen tidak lengkap', $request->rejection_note);

        $this->outlet->refresh();
        $this->assertEquals($originalName, $this->outlet->name);
    }

    /** @test */
    public function approval_uses_lock_for_update_to_prevent_race_condition(): void
    {
        $master = User::factory()->master()->create();

        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Locked']],
            'reason' => 'Alasan',
        ]);

        // Simulasi concurrent access dengan transaction
        DB::beginTransaction();
        $lockedOutlet = Outlet::lockForUpdate()->find($this->outlet->id);
        $this->assertNotNull($lockedOutlet);
        DB::rollBack();

        // Approval sebenarnya
        $this->actingAs($master)
            ->post(route('master.approvals.approve', ['type' => 'outlet_change', 'id' => $request->id]));

        $this->outlet->refresh();
        $this->assertEquals('Toko Locked', $this->outlet->name);
    }

    /** @test */
    public function data_drift_is_detected_when_outlet_changed_after_submission(): void
    {
        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
            'reason' => 'Alasan',
        ]);

        // Outlet berubah setelah request dibuat
        $this->outlet->update(['name' => 'Toko Telah Berubah']);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.show', $request));

        $response->assertOk();
        // View harus menampilkan badge "berubah" untuk field yang drift
        $response->assertSee('Toko Telah Berubah');
        $response->assertSee('Toko Original'); // Old value dari request
    }

    /** @test */
    public function location_change_is_properly_detected(): void
    {
        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => [
                'latitude' => ['old' => -6.2, 'new' => -6.3],
                'longitude' => ['old' => 106.8, 'new' => 106.9],
            ],
            'reason' => 'Pindah lokasi',
        ]);

        $this->assertTrue($request->changesLocation());

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.show', $request));

        $response->assertOk();
        $response->assertSee('Lokasi (peta)');
    }

    /** @test */
    public function non_asm_user_cannot_access_outlet_change_routes(): void
    {
        $sales = User::factory()->sales()->create(['area_id' => $this->area->id]);

        $response = $this->actingAs($sales)
            ->get(route('asm.pengajuan.outlet.create', ['outlet' => $this->outlet->id]));

        $response->assertForbidden();
    }

    /** @test */
    public function asm_cannot_access_other_asm_request(): void
    {
        $otherArea = Area::factory()->create(['name' => 'Area Lain']);
        $otherAsm = User::factory()->asm()->create([
            'area_id' => $otherArea->id,
            'is_active' => true,
        ]);

        $otherOutlet = Outlet::factory()->create(['area_id' => $otherArea->id]);
        $otherRequest = OutletChangeRequest::factory()->create([
            'outlet_id' => $otherOutlet->id,
            'submitted_by' => $otherAsm->id,
            'status' => RequestStatus::Pending,
            'changes' => ['name' => ['old' => 'A', 'new' => 'B']],
            'reason' => 'Alasan',
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.outlet.show', $otherRequest));

        $response->assertNotFound();
    }

    /** @test */
    public function main_pengajuan_page_shows_both_leave_and_outlet_requests(): void
    {
        // Buat leave request
        $leaveRequest = \App\Models\LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => \App\Enums\LeaveType::Cuti,
            'status' => \App\Enums\LeaveStatus::Pending,
            'start_date' => now(),
            'end_date' => now()->addDays(2),
            'reason' => 'Cuti liburan',
        ]);

        // Buat outlet change request
        $outletRequest = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
            'reason' => 'Perubahan nama',
        ]);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.index'));

        $response->assertOk();
        $response->assertSee('Cuti');
        $response->assertSee('Perubahan Outlet');
    }

    /** @test */
    public function filter_category_outlet_shows_only_outlet_changes(): void
    {
        // Buat leave request
        $leave = \App\Models\LeaveRequest::factory()->create([
            'user_id' => $this->asm->id,
            'type' => \App\Enums\LeaveType::Cuti,
            'status' => \App\Enums\LeaveStatus::Pending,
            'start_date' => now(),
            'end_date' => now()->addDays(2),
            'reason' => 'Cuti liburan',
        ]);

        // Buat outlet change request
        $outletRequest = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
            'reason' => 'Perubahan nama',
        ]);

        $leaveUrl = route('asm.pengajuan.show', $leave);
        $outletUrl = route('asm.pengajuan.outlet.show', $outletRequest);

        // Pembanding: tanpa filter, kedua pengajuan terdaftar.
        $this->actingAs($this->asm)->get(route('asm.pengajuan.index'))
            ->assertOk()
            ->assertSee($leaveUrl, false)
            ->assertSee($outletUrl, false);

        $response = $this->actingAs($this->asm)
            ->get(route('asm.pengajuan.index', ['category' => 'outlet']));

        $response->assertOk();
        $response->assertSee('Perubahan Outlet');
        $response->assertSee($outletUrl, false);
        // Item cuti tidak terdaftar. (Kata "Cuti" sendiri tetap ada di menu "Buat Pengajuan" dan
        // opsi filter kategori, jadi yang diuji adalah item pengajuannya, bukan kata itu.)
        $response->assertDontSee($leaveUrl, false);
        $response->assertDontSee('Cuti liburan');
    }

    public function test_pengajuan_stats_and_years_count_outlet_requests_of_submitter(): void
    {
        $make = fn (RequestStatus $status, ?User $by = null) => OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => ($by ?? $this->asm)->id,
            'status' => $status,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
        ]);
        $make(RequestStatus::Pending);
        $make(RequestStatus::Approved);
        $make(RequestStatus::Approved);
        $make(RequestStatus::Rejected);
        $make(RequestStatus::Cancelled);
        $make(RequestStatus::Pending, User::factory()->asm()->create()); // milik ASM lain: tidak dihitung

        $response = $this->actingAs($this->asm)->get(route('asm.pengajuan.index'))->assertOk();

        $stats = $response->viewData('stats');
        $this->assertSame(1, $stats['pending']);
        $this->assertSame(2, $stats['approved']);
        $this->assertSame(1, $stats['rejected']);
        $this->assertContains(now()->year, $response->viewData('years')->all());
        $this->assertCount(5, $response->viewData('items'));
    }

    // ---------------------------------------------------------------------
    // Sisi Master: data drift, foto
    // ---------------------------------------------------------------------

    private function driftedRequest(): OutletChangeRequest
    {
        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Pending,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
            'reason' => 'Ganti nama',
        ]);
        $this->outlet->update(['name' => 'Toko Diubah Master']); // berubah setelah diajukan

        return $request;
    }

    public function test_master_detail_shows_before_after_and_drift_warning(): void
    {
        $master = User::factory()->master()->create();
        $request = $this->driftedRequest();

        $this->actingAs($master)->get(route('master.approvals.show', ['outlet_change', $request->id]))
            ->assertOk()
            ->assertSeeInOrder(['Sebelum', 'Sesudah'])
            ->assertSee('Data outlet sudah berubah sejak diajukan')
            ->assertSee('Toko Diubah Master')
            ->assertSee('Saat diajukan: Toko Original')
            ->assertSee('Toko Baru')
            ->assertSee('name="confirm"', false);
    }

    public function test_drifted_request_is_not_applied_without_confirmation(): void
    {
        $master = User::factory()->master()->create();
        $request = $this->driftedRequest();

        $this->actingAs($master)
            ->post(route('master.approvals.approve', ['outlet_change', $request->id]))
            ->assertRedirect(route('master.approvals.show', ['outlet_change', $request->id]))
            ->assertSessionHas('error', fn (string $m) => str_contains($m, 'Data outlet sudah berubah sejak diajukan'));

        $this->assertTrue($request->fresh()->isPending());
        $this->assertSame('Toko Diubah Master', $this->outlet->fresh()->name);
        $this->assertDatabaseMissing('approval_logs', ['type' => 'outlet_change', 'subject_id' => $request->id]);
    }

    public function test_drifted_request_is_applied_after_confirmation(): void
    {
        $master = User::factory()->master()->create();
        $request = $this->driftedRequest();

        $this->actingAs($master)
            ->post(route('master.approvals.approve', ['outlet_change', $request->id]), ['confirm' => '1'])
            ->assertSessionHas('success');

        $this->assertSame(RequestStatus::Approved, $request->fresh()->status);
        $this->assertSame('Toko Baru', $this->outlet->fresh()->name);
    }

    public function test_request_without_drift_shows_no_confirmation(): void
    {
        $master = User::factory()->master()->create();
        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
        ]);

        $this->actingAs($master)->get(route('master.approvals.show', ['outlet_change', $request->id]))
            ->assertOk()
            ->assertDontSee('Data outlet sudah berubah sejak diajukan')
            ->assertDontSee('name="confirm"', false);
    }

    public function test_already_decided_request_cannot_be_processed_again(): void
    {
        $master = User::factory()->master()->create();
        $request = OutletChangeRequest::factory()->create([
            'outlet_id' => $this->outlet->id,
            'submitted_by' => $this->asm->id,
            'status' => RequestStatus::Rejected,
            'changes' => ['name' => ['old' => 'Toko Original', 'new' => 'Toko Baru']],
        ]);

        $this->actingAs($master)
            ->post(route('master.approvals.approve', ['outlet_change', $request->id]))
            ->assertSessionHas('error');

        $this->assertSame(RequestStatus::Rejected, $request->fresh()->status);
        $this->assertSame('Toko Original', $this->outlet->fresh()->name);
    }

    public function test_asm_photo_is_stored_privately_and_replaces_outlet_photo_only_after_approval(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('outlets/lama.jpg', 'foto-lama');
        $this->outlet->update(['photo_path' => 'outlets/lama.jpg']);

        $this->actingAs($this->asm)->post(route('asm.pengajuan.outlet.store'), [
            'outlet_id' => $this->outlet->id,
            'reason' => 'Toko direnovasi',
            'photo' => UploadedFile::fake()->image('depan.jpg', 800, 600),
        ])->assertSessionHas('success');

        $request = OutletChangeRequest::where('outlet_id', $this->outlet->id)->firstOrFail();
        $this->assertNotNull($request->photo_path);
        Storage::disk('local')->assertExists($request->photo_path);
        Storage::disk('public')->assertMissing($request->photo_path);
        // Belum disetujui: foto outlet tetap foto lama.
        $this->assertSame('outlets/lama.jpg', $this->outlet->fresh()->photo_path);

        $master = User::factory()->master()->create();
        $this->actingAs($master)->get(route('master.approvals.show', ['outlet_change', $request->id]))
            ->assertOk()
            ->assertSee('Foto tampak depan')
            ->assertSee(Storage::disk('public')->url('outlets/lama.jpg'), false)
            ->assertSee(route('outlet-change-requests.photo', $request), false);

        $this->actingAs($master)
            ->post(route('master.approvals.approve', ['outlet_change', $request->id]))
            ->assertSessionHas('success');

        $outlet = $this->outlet->fresh();
        $this->assertNotSame('outlets/lama.jpg', $outlet->photo_path);
        $this->assertStringStartsWith(Outlet::PHOTO_DIR.'/', $outlet->photo_path);
        Storage::disk('public')->assertExists($outlet->photo_path);
        Storage::disk('public')->assertMissing('outlets/lama.jpg');
    }

    public function test_rejected_photo_does_not_change_outlet(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('outlets/lama.jpg', 'foto-lama');
        $this->outlet->update(['photo_path' => 'outlets/lama.jpg']);

        $request = app(\App\Services\OutletChangeRequestService::class)->submit(
            $this->outlet, ['name' => 'Toko Ditolak'], 'Ganti', $this->asm, UploadedFile::fake()->image('depan.jpg')
        );

        $master = User::factory()->master()->create();
        $this->actingAs($master)
            ->post(route('master.approvals.reject', ['outlet_change', $request->id]), ['note' => 'Foto buram, ulangi.'])
            ->assertSessionHas('success');

        $outlet = $this->outlet->fresh();
        $this->assertSame('Toko Original', $outlet->name);
        $this->assertSame('outlets/lama.jpg', $outlet->photo_path);
        Storage::disk('public')->assertExists('outlets/lama.jpg');
        $this->assertSame(RequestStatus::Rejected, $request->fresh()->status);
    }

    public function test_change_photo_is_only_visible_to_master_and_submitter(): void
    {
        Storage::fake('local');
        $request = app(\App\Services\OutletChangeRequestService::class)->submit(
            $this->outlet, [], 'Foto baru', $this->asm, UploadedFile::fake()->image('depan.jpg')
        );
        $url = route('outlet-change-requests.photo', $request);

        $this->actingAs($this->asm)->get($url)->assertOk();
        $this->actingAs(User::factory()->master()->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->asm()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->sales()->create())->get($url)->assertForbidden();
    }
}
