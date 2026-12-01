<?php

namespace Tests\Feature\Sales;

use App\Enums\LeaveStatus;
use App\Models\ApprovalLog;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Panel Sales: Beranda + cuti/sakit/izin, dan keputusannya oleh ASM atasan lewat kotak masuk
 * Approval ASM (jenis "cuti", AsmApprovalInboxService) & halaman asm.sales-leaves.*.
 */
class SalesLeaveTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $sales;

    private User $asm;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        // Selasa 24 Nov 2026, 07.50 WIB.
        Carbon::setTestNow(Carbon::parse('2026-11-24 07:50:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-24 07:50:00', self::TZ));
        Storage::fake('public');
        Storage::fake('private');

        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['name' => 'Suwanto']);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->area->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->sales = User::factory()->withArea($this->area)->create(['name' => 'Rina Sales', 'nickname' => 'Rina', 'asm_id' => $this->asm->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function submit(array $data = []): LeaveRequest
    {
        $this->actingAs($this->sales)->post(route('sales.leaves.store'), $data + [
            'type' => 'izin', 'start_date' => '2026-11-26', 'end_date' => '2026-11-27', 'reason' => 'Acara keluarga',
        ])->assertSessionHasNoErrors();

        return LeaveRequest::latest('id')->first();
    }

    public function test_dashboard_and_menu(): void
    {
        $this->actingAs($this->sales)->get(route('sales.dashboard'))
            ->assertOk()
            ->assertSee('Halo, Rina')
            ->assertSee('Area Kota Mojokerto')
            ->assertSee('Cuti / Sakit / Izin');

        $this->actingAs(User::factory()->logistik()->create())->get(route('sales.leaves.index'))->assertForbidden();
    }

    public function test_submit_and_cancel_leave_keeps_history(): void
    {
        $this->actingAs($this->sales)->get(route('sales.leaves.create'))->assertOk();
        $leave = $this->submit(['attachment' => UploadedFile::fake()->create('undangan.pdf', 50, 'application/pdf')]);

        $this->assertSame(LeaveStatus::Pending, $leave->status);
        Storage::disk('private')->assertExists($leave->attachment_path);
        $this->actingAs($this->sales)->get(route('sales.leaves.index'))->assertSee('Izin')->assertSee('2 hari');
        $this->actingAs($this->sales)->get(route('sales.leaves.show', $leave))->assertSee('Menunggu')->assertSee('Batalkan pengajuan');

        // Milik orang lain -> 404.
        $this->actingAs(User::factory()->create())->get(route('sales.leaves.show', $leave))->assertNotFound();

        // Batal: status "Dibatalkan" (riwayat tetap ada), sama dengan pengajuan ASM.
        $this->actingAs($this->sales)->delete(route('sales.leaves.destroy', $leave))->assertRedirect(route('sales.leaves.index'));
        $leave->refresh();
        $this->assertSame(LeaveStatus::Cancelled, $leave->status);
        $this->assertNotNull($leave->cancelled_at);
        $this->actingAs($this->sales)->get(route('sales.leaves.show', $leave))->assertSee('Dibatalkan')->assertDontSee('Batalkan pengajuan');

        // Tanggal yang sama boleh diajukan lagi setelah dibatalkan.
        $this->submit();
        $this->assertSame(2, LeaveRequest::count());
    }

    public function test_leave_date_rules_and_overlap(): void
    {
        $post = fn (array $data) => $this->actingAs($this->sales)->from(route('sales.leaves.create'))
            ->post(route('sales.leaves.store'), $data + ['reason' => 'Keperluan pribadi']);

        $post(['type' => 'izin', 'start_date' => '2026-11-23', 'end_date' => '2026-11-23'])->assertSessionHasErrors('start_date');
        $post(['type' => 'sakit', 'start_date' => '2026-11-10', 'end_date' => '2026-11-10', 'attachment' => \Illuminate\Http\UploadedFile::fake()->image('surat.jpg')])->assertSessionHasErrors('start_date');
        // Sakit wajib bukti (surat dokter / foto).
        $post(['type' => 'sakit', 'start_date' => '2026-11-20', 'end_date' => '2026-11-21'])->assertSessionHasErrors('attachment');
        $post(['type' => 'sakit', 'start_date' => '2026-11-20', 'end_date' => '2026-11-21', 'attachment' => \Illuminate\Http\UploadedFile::fake()->image('surat.jpg')])->assertSessionHasNoErrors();
        $post(['type' => 'cuti', 'start_date' => '2026-11-30', 'end_date' => '2026-11-28'])->assertSessionHasErrors('end_date');
        $post(['type' => 'cuti', 'start_date' => '2026-12-01', 'end_date' => '2027-01-15'])->assertSessionHasErrors('end_date');
        $post(['type' => 'cuti', 'start_date' => '2026-12-01', 'end_date' => '2026-12-03'])->assertSessionHasNoErrors();
        $post(['type' => 'izin', 'start_date' => '2026-12-03', 'end_date' => '2026-12-03'])->assertSessionHasErrors('start_date');
        $this->assertSame(2, LeaveRequest::count());
    }

    public function test_asm_sees_sales_leave_in_inbox_and_approves(): void
    {
        $leave = $this->submit();

        $this->actingAs($this->asm)->get(route('asm.approval.index'))
            ->assertOk()->assertSee('Cuti / Sakit / Izin')->assertSee('Rina Sales')
            ->assertSee(route('asm.sales-leaves.show', $leave->id), false);
        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'cuti']))->assertSee('Rina Sales');
        $this->assertSame(1, app(\App\Services\AsmApprovalInboxService::class)->totalPending($this->asm));

        $this->actingAs($this->asm)->get(route('asm.sales-leaves.show', $leave))->assertOk()->assertSee('Acara keluarga');
        $this->actingAs($this->asm)->post(route('asm.sales-leaves.approve', $leave))->assertRedirect(route('asm.approval.index'));

        $leave->refresh();
        $this->assertSame(LeaveStatus::Approved, $leave->status);
        $this->assertSame($this->asm->id, $leave->approver_id);
        $this->assertSame(1, ApprovalLog::where('type', 'sales_leave')->count());
        $this->assertSame(0, app(\App\Services\AsmApprovalInboxService::class)->totalPending($this->asm));
        $this->actingAs($this->sales)->get(route('sales.leaves.show', $leave))->assertSee('Disetujui')->assertSee('Suwanto');

        // Sudah diputuskan -> tidak bisa lagi.
        $this->actingAs($this->asm)->post(route('asm.sales-leaves.reject', $leave), ['note' => 'Coba tolak'])->assertSessionHas('error');
    }

    public function test_asm_rejects_with_note_and_other_asm_gets_404(): void
    {
        $leave = $this->submit();
        $other = User::factory()->asm()->create();

        $this->actingAs($other)->get(route('asm.sales-leaves.show', $leave))->assertNotFound();
        $this->actingAs($other)->post(route('asm.sales-leaves.approve', $leave))->assertNotFound();
        $this->actingAs($this->sales)->get(route('asm.sales-leaves.show', $leave))->assertForbidden();

        $this->actingAs($this->asm)->post(route('asm.sales-leaves.reject', $leave), ['note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($this->asm)->post(route('asm.sales-leaves.reject', $leave), ['note' => 'Bentrok jadwal kunjungan'])->assertRedirect();

        $this->assertSame(LeaveStatus::Rejected, $leave->fresh()->status);
        $this->actingAs($this->sales)->get(route('sales.leaves.show', $leave))->assertSee('Bentrok jadwal kunjungan');
    }
}
