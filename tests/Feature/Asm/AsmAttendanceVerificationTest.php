<?php

namespace Tests\Feature\Asm;

use App\Models\ApprovalLog;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Attendance;
use App\Models\User;
use App\Services\AsmApprovalInboxService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifikasi absensi Sales oleh ASM atasannya: jenis "absen" di kotak masuk Approval ASM,
 * panel verifikasi di asm.absensi.show, POST asm.sales-attendances.verify (verified_by/verified_at),
 * status terlihat di detail absensi Sales. "Hari ini" = Selasa 24 Nov 2026 10:00 WIB.
 */
class AsmAttendanceVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $asm;

    private User $sales;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-24 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-24 10:00:00', self::TZ));

        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['name' => 'Suwanto']);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->area->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->sales = User::factory()->withArea($this->area)->create(['name' => 'Rina Sales', 'asm_id' => $this->asm->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function attendance(string $date, ?string $in = '07:45', ?string $out = '17:00', ?User $user = null): Attendance
    {
        return Attendance::factory()->on($date, $in, $out)->create([
            'user_id' => ($user ?? $this->sales)->id,
            'area_id' => $this->area->id,
        ]);
    }

    private function inbox(): AsmApprovalInboxService
    {
        return app(AsmApprovalInboxService::class);
    }

    public function test_inbox_lists_only_sane_unverified_sales_attendances(): void
    {
        $yesterday = $this->attendance('2026-11-23');
        $forgotOut = $this->attendance('2026-11-20', '08:30', null);
        $this->attendance('2026-11-24', '07:40', null);            // hari ini belum pulang -> belum tampil
        $this->attendance('2026-10-31');                           // sebelum rotasi ASM -> tidak tampil
        $this->attendance('2026-11-19', null, null);               // tanpa absen masuk -> tidak tampil
        $this->attendance('2026-11-18')->forceFill(['verified_by' => $this->asm->id, 'verified_at' => now()])->save();
        $this->attendance('2026-11-23', user: User::factory()->withArea($this->area)->create()); // bukan bawahan
        $this->attendance('2026-11-23', user: $this->asm);         // absensi ASM sendiri

        $this->assertSame(2, $this->inbox()->countsByType([$this->area->id], $this->asm)['absen']);
        $this->assertSame(2, $this->inbox()->totalPending($this->asm));

        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'absen']))
            ->assertOk()->assertSee('Absen Sales')->assertSee('Rina Sales')
            ->assertSee('Absen 23 Nov 2026')->assertSee('Belum pulang')
            ->assertSee(route('asm.absensi.show', $yesterday->id), false)
            ->assertSee(route('asm.absensi.show', $forgotOut->id), false)
            ->assertDontSee('Absen 31 Okt 2026')->assertDontSee('Absen 24 Nov 2026');

        // Setelah absen pulang, absensi hari ini ikut tampil.
        Attendance::where('date', '2026-11-24')->where('user_id', $this->sales->id)->update(['check_out_at' => now()]);
        $this->assertSame(3, $this->inbox()->countsByType([$this->area->id], $this->asm)['absen']);

        // Rotasi lama: jendela maksimal 31 hari ke belakang.
        AsmAreaRotation::query()->update(['start_date' => '2026-01-01']);
        $this->attendance('2026-10-20');
        $this->assertSame(4, $this->inbox()->countsByType([$this->area->id], $this->asm)['absen']); // + 31 Okt, bukan 20 Okt
    }

    public function test_asm_verifies_from_detail_and_sales_sees_status(): void
    {
        $attendance = $this->attendance('2026-11-23', '08:20', '17:00');

        $this->actingAs($this->sales)->get(route('sales.attendance.show', $attendance))
            ->assertOk()->assertSee('Verifikasi ASM')->assertSee('Belum diverifikasi');

        $this->actingAs($this->asm)->get(route('asm.absensi.show', ['attendance' => $attendance->id, 'from' => 'approval']))
            ->assertOk()->assertSee('Verifikasi ASM')->assertSee('Verifikasi absensi')
            ->assertSee(route('asm.sales-attendances.verify', ['attendance' => $attendance->id, 'from' => 'approval']), false);

        $this->actingAs($this->asm)->post(route('asm.sales-attendances.verify', ['attendance' => $attendance->id, 'from' => 'approval']), ['note' => 'Foto jelas'])
            ->assertRedirect(route('asm.approval.index'));

        $attendance->refresh();
        $this->assertSame($this->asm->id, $attendance->verified_by);
        $this->assertNotNull($attendance->verified_at);
        $log = ApprovalLog::where('type', 'sales_attendance')->sole();
        $this->assertSame([ApprovalLog::APPROVED, 'Foto jelas', $this->asm->id], [$log->action, $log->note, $log->actor_id]);
        $this->assertSame(0, $this->inbox()->totalPending($this->asm));

        $this->actingAs($this->asm)->get(route('asm.absensi.show', $attendance))
            ->assertOk()->assertSee('Terverifikasi')->assertSee('Foto jelas')->assertDontSee('Verifikasi absensi');
        $this->actingAs($this->asm)->get(route('asm.absensi.rekap.show', ['sales' => $this->sales->id, 'bulan' => '2026-11']))
            ->assertOk();
        $this->actingAs($this->sales)->get(route('sales.attendance.show', $attendance))
            ->assertOk()->assertSee('Terverifikasi')->assertSee('Suwanto');

        // Verifikasi ulang -> pesan error, data tetap.
        $this->actingAs($this->asm)->post(route('asm.sales-attendances.verify', $attendance))
            ->assertRedirect(route('asm.absensi.show', $attendance))->assertSessionHas('error');
        $this->assertSame(1, ApprovalLog::where('type', 'sales_attendance')->count());
    }

    public function test_verify_scope(): void
    {
        $attendance = $this->attendance('2026-11-23');

        $other = User::factory()->asm()->create();
        $this->actingAs($other)->post(route('asm.sales-attendances.verify', $attendance))->assertNotFound();
        $this->actingAs($this->sales)->post(route('asm.sales-attendances.verify', $attendance))->assertForbidden();

        $own = $this->attendance('2026-11-23', user: $this->asm);
        $this->actingAs($this->asm)->post(route('asm.sales-attendances.verify', $own))->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.absensi.show', $own))->assertOk()->assertDontSee('Verifikasi ASM');

        $noCheckIn = $this->attendance('2026-11-22', null, null);
        $this->actingAs($this->asm)->post(route('asm.sales-attendances.verify', $noCheckIn))->assertSessionHas('error');
        $this->assertNull($noCheckIn->fresh()->verified_at);
        $this->assertNull($attendance->fresh()->verified_at);
    }

    public function test_verify_endpoint_follows_inbox_rules_and_ignores_deleted_sales(): void
    {
        $todayOpen = $this->attendance('2026-11-24', '07:40', null);   // belum absen sore
        $beforeRotation = $this->attendance('2026-10-31');              // sebelum rotasi ASM

        foreach ([$todayOpen, $beforeRotation] as $a) {
            $this->actingAs($this->asm)->post(route('asm.sales-attendances.verify', $a))->assertSessionHas('error');
            $this->assertNull($a->fresh()->verified_at);
        }

        // Akun Sales dihapus: absensinya tidak lagi ditagih di kotak masuk.
        $gone = User::factory()->withArea($this->area)->create(['asm_id' => $this->asm->id]);
        $this->attendance('2026-11-23', user: $gone);
        $this->assertSame(1, $this->inbox()->countsByType([$this->area->id], $this->asm)['absen'] ?? null);
        $gone->delete();
        $this->assertSame(0, $this->inbox()->countsByType([$this->area->id], $this->asm)['absen']);
    }
}
