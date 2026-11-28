<?php

namespace Tests\Feature\Asm;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\StockMovementType;
use App\Models\ApprovalLog;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\AsmApprovalInboxService;
use App\Services\ConsignmentService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Validasi ASM atas Titip, Retur, dan Pembayaran konsinyasi buatan Sales (jenis "titip", "retur",
 * "bayar" di kotak masuk Approval ASM; halaman asm.sales-consignments.* & asm.sales-consignment-payments.*).
 * Efek stok/tagihan lewat ConsignmentService. "Hari ini" = 20 Nov 2026 10:00 WIB.
 */
class AsmConsignmentValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private User $sales;

    private Area $kota;

    private Outlet $outlet;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        Storage::fake(ConsignmentService::disk());

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['name' => 'Asmara', 'area_id' => null]);
        AsmAreaRotation::factory()->create([
            'asm_id' => $this->asm->id, 'area_id' => $this->kota->id,
            'start_date' => '2026-11-01', 'end_date' => null,
        ]);
        $this->sales = User::factory()->withArea($this->kota)->create(['name' => 'Salsa', 'asm_id' => $this->asm->id]);

        $this->outlet = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id]);
        $this->teh = Product::factory()->create(['name' => 'Teh Botol', 'selling_price' => 48000]);
        app(StockService::class)->apply($this->teh, $this->kota, 10, StockMovementType::StokMasuk);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function service(): ConsignmentService
    {
        return app(ConsignmentService::class);
    }

    private function inbox(): AsmApprovalInboxService
    {
        return app(AsmApprovalInboxService::class);
    }

    private function areaStock(): int
    {
        return (int) ProductStock::where('product_id', $this->teh->id)->where('area_id', $this->kota->id)->value('quantity');
    }

    private function consigned(): int
    {
        return (int) ConsignmentStock::where('outlet_id', $this->outlet->id)->where('product_id', $this->teh->id)->value('quantity');
    }

    private function salesPayment(int $amount = 50000): ConsignmentPayment
    {
        return $this->service()->createPayment($this->sales, $this->outlet, $amount, '2026-11-20', 'tunai',
            UploadedFile::fake()->image('bukti.jpg'));
    }

    // ------------------------------------------------------------------

    public function test_titip_by_sales_shows_in_inbox_and_validation_applies_stock(): void
    {
        $document = $this->service()->createTitip($this->sales, $this->outlet, [$this->teh->id => 8]);
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->status);

        $this->assertSame(1, $this->inbox()->countsByType([$this->kota->id], $this->asm)['titip']);
        $this->assertSame(1, $this->inbox()->totalPending($this->asm));
        $this->actingAs($this->asm)->get(route('asm.approval.index'))
            ->assertOk()->assertSee('Titip Konsinyasi')->assertSee('Retur Konsinyasi')->assertSee('Pembayaran Konsinyasi')
            ->assertSee('Absen Sales')->assertSee($document->number)
            ->assertSee(route('asm.sales-consignments.show', $document->id), false);
        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'titip']))->assertSee($document->number);
        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'retur']))->assertDontSee($document->number);

        $this->actingAs($this->asm)->get(route('asm.sales-consignments.show', ['document' => $document->id, 'from' => 'approval']))
            ->assertOk()->assertSee($document->number)->assertSee('Keputusan ASM')->assertSee('Teh Botol', false)
            ->assertSee(route('asm.sales-consignments.validate', ['document' => $document->id, 'from' => 'approval']), false);

        $this->actingAs($this->asm)->post(route('asm.sales-consignments.validate', ['document' => $document->id, 'from' => 'approval']))
            ->assertRedirect(route('asm.approval.index'));

        $document->refresh();
        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->status);
        $this->assertSame($this->asm->id, $document->validated_by);
        $this->assertSame([2, 8], [$this->areaStock(), $this->consigned()]);
        $this->assertSame(1, ApprovalLog::where('type', 'sales_consignment')->where('action', ApprovalLog::APPROVED)->count());
        $this->assertSame(0, $this->inbox()->totalPending($this->asm));

        // Sudah diputuskan: panel keputusan hilang, riwayat tampil, validasi ulang ditolak.
        $this->actingAs($this->asm)->get(route('asm.sales-consignments.show', $document))
            ->assertOk()->assertDontSee('Keputusan ASM')->assertSee('Riwayat Keputusan');
        $this->actingAs($this->asm)->post(route('asm.sales-consignments.validate', $document))
            ->assertRedirect(route('asm.sales-consignments.show', $document))->assertSessionHasErrors('document');
        $this->assertSame([2, 8], [$this->areaStock(), $this->consigned()]);
    }

    public function test_retur_rejected_with_note_keeps_stock(): void
    {
        $this->service()->createTitip($this->asm, $this->outlet, [$this->teh->id => 8]);
        $document = $this->service()->createRetur($this->sales, $this->outlet, [$this->teh->id => ['qty' => 2, 'condition' => 'baik']], 'Tidak laku');

        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'retur']))
            ->assertOk()->assertSee($document->number)->assertSee('Retur Konsinyasi');

        $this->actingAs($this->asm)->post(route('asm.sales-consignments.reject', $document), ['note' => ''])
            ->assertSessionHasErrors('note');
        $this->actingAs($this->asm)->post(route('asm.sales-consignments.reject', $document), ['note' => 'Barang masih di outlet'])
            ->assertRedirect(route('asm.sales-consignments.show', $document));

        $document->refresh();
        $this->assertSame(ConsignmentStatus::Ditolak, $document->status);
        $this->assertSame('Barang masih di outlet', $document->rejection_note);
        $this->assertSame([2, 8], [$this->areaStock(), $this->consigned()]);
        $log = ApprovalLog::where('type', 'sales_consignment')->sole();
        $this->assertSame([ApprovalLog::REJECTED, 'Barang masih di outlet'], [$log->action, $log->note]);
    }

    public function test_retur_validation_applies_stock_via_service(): void
    {
        $this->service()->createTitip($this->asm, $this->outlet, [$this->teh->id => 8]);
        $document = $this->service()->createRetur($this->sales, $this->outlet, [$this->teh->id => ['qty' => 2, 'condition' => 'baik']], 'Tidak laku');

        $this->actingAs($this->asm)->post(route('asm.sales-consignments.validate', $document))
            ->assertRedirect(route('asm.sales-consignments.show', $document));

        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->fresh()->status);
        $this->assertSame([4, 6], [$this->areaStock(), $this->consigned()]);
    }

    public function test_titip_validation_fails_when_area_stock_is_short(): void
    {
        $document = $this->service()->createTitip($this->sales, $this->outlet, [$this->teh->id => 8]);
        // Stok area berkurang di luar konsinyasi sebelum divalidasi.
        ProductStock::where('product_id', $this->teh->id)->where('area_id', $this->kota->id)->update(['quantity' => 3]);

        $this->actingAs($this->asm)->post(route('asm.sales-consignments.validate', $document))
            ->assertRedirect(route('asm.sales-consignments.show', $document))->assertSessionHasErrors();

        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->fresh()->status);
        $this->assertSame(0, ApprovalLog::count());
    }

    public function test_payment_validate_and_reject(): void
    {
        $this->service()->createTitip($this->asm, $this->outlet, [$this->teh->id => 8]);
        $this->service()->createLapor($this->asm, $this->outlet, [$this->teh->id => 2]); // tagihan 96.000

        $payment = $this->salesPayment();
        $this->assertSame(1, $this->inbox()->countsByType([$this->kota->id], $this->asm)['bayar']);
        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'bayar']))
            ->assertOk()->assertSee($payment->number)->assertSee('Rp 50.000')
            ->assertSee(route('asm.sales-consignment-payments.show', $payment->id), false);

        $this->actingAs($this->asm)->get(route('asm.sales-consignment-payments.show', $payment))
            ->assertOk()->assertSee($payment->number)->assertSee('Keputusan ASM')
            ->assertSee(route('consignments.payments.proof', $payment), false);
        $this->actingAs($this->asm)->get(route('consignments.payments.proof', $payment))->assertOk();

        $this->actingAs($this->asm)->post(route('asm.sales-consignment-payments.validate', $payment))
            ->assertRedirect(route('asm.sales-consignment-payments.show', $payment));
        $this->assertSame(ConsignmentStatus::Tervalidasi, $payment->fresh()->status);
        $this->assertSame(46000, $this->service()->receivable($this->outlet));
        $this->assertSame(1, ApprovalLog::where('type', 'sales_consignment_payment')->count());

        $second = $this->salesPayment(10000);
        $this->actingAs($this->asm)->post(route('asm.sales-consignment-payments.reject', ['payment' => $second->id, 'from' => 'approval']), ['note' => 'Bukti buram'])
            ->assertRedirect(route('asm.approval.index'));
        $this->assertSame([ConsignmentStatus::Ditolak, 'Bukti buram'], [$second->fresh()->status, $second->fresh()->rejection_note]);
        $this->assertSame(46000, $this->service()->receivable($this->outlet));
        $this->assertSame(0, $this->inbox()->totalPending($this->asm));
    }

    public function test_scope_other_asm_lapor_and_asm_documents(): void
    {
        $document = $this->service()->createTitip($this->sales, $this->outlet, [$this->teh->id => 2]);

        // ASM lain (area lain) -> 404.
        $otherArea = Area::factory()->create();
        $other = User::factory()->asm()->create();
        AsmAreaRotation::factory()->create(['asm_id' => $other->id, 'area_id' => $otherArea->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        $this->actingAs($other)->get(route('asm.sales-consignments.show', $document))->assertNotFound();
        $this->actingAs($other)->post(route('asm.sales-consignments.validate', $document))->assertNotFound();
        $this->actingAs($other)->get(route('asm.approval.index'))->assertOk()->assertDontSee($document->number);
        $this->assertSame(0, $this->inbox()->totalPending($other));

        // Bukan ASM -> 403.
        $this->actingAs($this->sales)->get(route('asm.sales-consignments.show', $document))->assertForbidden();

        // Dokumen buatan ASM (bukan Sales) -> 404.
        $own = $this->service()->createTitip($this->asm, $this->outlet, [$this->teh->id => 1]);
        $this->actingAs($this->asm)->get(route('asm.sales-consignments.show', $own))->assertNotFound();

        // Lapor diarahkan ke Report Konsinyasi; keputusan lewat route ini -> 404.
        $this->service()->createTitip($this->asm, $this->outlet, [$this->teh->id => 3]);
        $lapor = $this->service()->createLapor($this->sales, $this->outlet, [$this->teh->id => 1]);
        $this->assertSame(ConsignmentDocumentType::Lapor, $lapor->type);
        $this->actingAs($this->asm)->get(route('asm.sales-consignments.show', ['document' => $lapor->id, 'from' => 'approval']))
            ->assertRedirect(route('asm.report-konsinyasi.show', ['document' => $lapor->id, 'from' => 'approval']));
        $this->actingAs($this->asm)->post(route('asm.sales-consignments.validate', $lapor))->assertNotFound();
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $lapor->fresh()->status);

        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->fresh()->status);
    }
}
