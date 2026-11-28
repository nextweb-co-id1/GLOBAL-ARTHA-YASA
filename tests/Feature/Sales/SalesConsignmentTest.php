<?php

namespace Tests\Feature\Sales;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Visit;
use App\Services\ConsignmentService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Konsinyasi panel Sales: Titip, Stok titipan, Lapor terjual (+ pembayaran & nota lunas),
 * Retur, Pembayaran. Semua buatan Sales MENUNGGU validasi ASM dan baru berefek (stok, tagihan)
 * setelah divalidasi. "Hari ini" = 20 Nov 2026 10:00 WIB.
 *
 * Data awal: Teh Botol 48.000, stok area Kota 10. Sales & ASM memegang area Kota.
 */
class SalesConsignmentTest extends TestCase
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

    // ------------------------------------------------------------------

    private function service(): ConsignmentService
    {
        return app(ConsignmentService::class);
    }

    private function areaStock(): int
    {
        return (int) ProductStock::where('product_id', $this->teh->id)->where('area_id', $this->kota->id)->value('quantity');
    }

    private function consigned(?Outlet $outlet = null): int
    {
        return (int) ConsignmentStock::where('outlet_id', ($outlet ?? $this->outlet)->id)->where('product_id', $this->teh->id)->value('quantity');
    }

    /** ASM menitipkan (langsung tervalidasi) agar outlet punya stok konsinyasi. */
    private function asmTitip(int $qty = 8): void
    {
        $this->service()->createTitip($this->asm, $this->outlet, [$this->teh->id => $qty]);
    }

    private function titip(array $items, ?Outlet $outlet = null, array $extra = [], ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->sales)
            ->from(route('sales.consignments.titip.create.form', $outlet))
            ->post(route('sales.consignments.titip.store', $outlet), ['items' => $items] + $extra);
    }

    private function lapor(array $items, int $paymentAmount = 0, array $extra = [], ?Outlet $outlet = null, ?User $as = null)
    {
        $outlet ??= $this->outlet;
        $payment = ['payment_amount' => $paymentAmount];
        if ($paymentAmount > 0) {
            $payment += ['paid_at' => '2026-11-20', 'payment_proof' => UploadedFile::fake()->image('nota-lunas.jpg')];
        }

        return $this->actingAs($as ?? $this->sales)
            ->from(route('sales.consignments.report.create.form', $outlet))
            ->post(route('sales.consignments.report.store', $outlet), array_merge(['items' => $items], $payment, $extra));
    }

    private function retur(array $items, string $reason = 'Tidak laku', ?Outlet $outlet = null, ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->sales)
            ->from(route('sales.consignments.return.create.form', $outlet))
            ->post(route('sales.consignments.return.store', $outlet), ['items' => $items, 'reason' => $reason]);
    }

    private function pay(array $data = [], ?Outlet $outlet = null, ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->sales)
            ->from(route('sales.consignments.payments.create.form', $outlet))
            ->post(route('sales.consignments.payments.store', $outlet), $data + [
                'amount' => '50.000',
                'paid_at' => '2026-11-20',
                'method' => 'tunai',
                'proof' => UploadedFile::fake()->image('nota.jpg'),
            ]);
    }

    // ------------------------------------------------------------------

    public function test_titip_by_sales_is_pending_without_stock_effect_until_asm_validates(): void
    {
        $this->actingAs($this->sales)->get(route('sales.consignments.index'))
            ->assertOk()->assertSee('Konsinyasi')->assertSee('Stok konsinyasi')->assertSee('Lapor terjual');
        $this->actingAs($this->sales)->get(route('sales.consignments.titip.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false);
        $this->actingAs($this->sales)->get(route('sales.consignments.titip.create.form', $this->outlet))
            ->assertOk()->assertSee('Teh Botol', false)->assertSee('Simpan Titip')->assertSee('Menunggu validasi ASM');

        $this->titip([$this->teh->id => 8], extra: ['notes' => 'Titip baru'])->assertSessionHasNoErrors();

        $document = ConsignmentDocument::sole();
        $this->assertSame(ConsignmentDocumentType::Titip, $document->type);
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->status);
        $this->assertSame($this->sales->id, $document->created_by);
        $this->assertSame(10, $this->areaStock());
        $this->assertSame(0, $this->consigned());

        $this->actingAs($this->sales)->get(route('sales.consignments.documents.show', $document))
            ->assertOk()->assertSee($document->number)->assertSee('Menunggu validasi')
            ->assertSee(route('sales.consignments.documents.cancel', $document), false);
        $this->actingAs($this->sales)->get(route('sales.consignments.documents', ['jenis' => 'titip']))
            ->assertOk()->assertSee($document->number);
        $this->actingAs($this->sales)->get(route('sales.consignments.titip'))
            ->assertRedirect(route('sales.consignments.documents', ['jenis' => 'titip']));

        // ASM memvalidasi -> stok area berkurang, stok konsinyasi outlet bertambah.
        $this->service()->validate($document, $this->asm);
        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->fresh()->status);
        $this->assertSame(2, $this->areaStock());
        $this->assertSame(8, $this->consigned());

        $this->actingAs($this->sales)->get(route('sales.consignments.stock'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false);
        $this->actingAs($this->sales)->get(route('sales.consignments.stock.show', $this->outlet))
            ->assertOk()->assertSee('Teh Botol', false)->assertSee($document->number)->assertSee('Lapor Terjual');
    }

    public function test_sales_can_cancel_own_pending_titip(): void
    {
        $this->titip([$this->teh->id => 2])->assertSessionHasNoErrors();
        $document = ConsignmentDocument::sole();

        $this->actingAs($this->sales)->post(route('sales.consignments.documents.cancel', $document), ['reason' => 'Salah input'])
            ->assertRedirect(route('sales.consignments.documents.show', $document));
        $this->assertSame(ConsignmentStatus::Dibatalkan, $document->fresh()->status);
    }

    public function test_lapor_with_payment_and_proof_is_pending_and_approved_in_asm_report(): void
    {
        $this->asmTitip(8);

        $this->actingAs($this->sales)->get(route('sales.consignments.report.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false)->assertSee('Sisa titipan 8 unit', false);
        $this->actingAs($this->sales)->get(route('sales.consignments.report.create.form', $this->outlet))
            ->assertOk()->assertSee('Lapor Terjual')->assertSee('Simpan Laporan')->assertSee('Menunggu validasi ASM');

        // Nominal > 0 wajib tanggal & nota lunas.
        $this->lapor([$this->teh->id => 3], extra: ['payment_amount' => 48000])
            ->assertSessionHasErrors(['paid_at', 'payment_proof']);
        $this->assertSame(0, ConsignmentDocument::type(ConsignmentDocumentType::Lapor)->count());

        $this->lapor([$this->teh->id => 3], 48000)->assertSessionHasNoErrors();

        $document = ConsignmentDocument::type(ConsignmentDocumentType::Lapor)->sole();
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->status);
        $this->assertSame(3 * 48000, $document->total);
        $this->assertSame(48000, (int) $document->payment_amount);
        $this->assertSame('2026-11-20', $document->paid_at?->toDateString());
        $this->assertNotNull($document->payment_proof_path);
        Storage::disk(ConsignmentService::disk())->assertExists($document->payment_proof_path);
        $this->assertSame(8, $this->consigned());
        $this->assertSame(0, ConsignmentPayment::count());

        // Tampil di Report Konsinyasi ASM, lalu disetujui ASM.
        $this->actingAs($this->asm)->get(route('asm.report-konsinyasi.index'))
            ->assertOk()->assertSee($document->number);
        $this->actingAs($this->asm)->post(route('asm.report-konsinyasi.approve', $document))
            ->assertRedirect(route('asm.report-konsinyasi.show', $document));

        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->fresh()->status);
        $this->assertSame(5, $this->consigned());
        $payment = ConsignmentPayment::sole();
        $this->assertSame([ConsignmentStatus::Tervalidasi, 48000], [$payment->status, (int) $payment->amount]);
        $this->assertSame(96000, $this->service()->outstanding($this->outlet));

        $this->actingAs($this->sales)->get(route('sales.consignments.documents.show', $document))
            ->assertOk()->assertSee($document->number)->assertSee('Tervalidasi')
            ->assertDontSee(route('sales.consignments.documents.cancel', $document), false);
    }

    public function test_retur_is_pending_until_validated(): void
    {
        $this->asmTitip(8);

        $this->actingAs($this->sales)->get(route('sales.consignments.return.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false);
        $this->actingAs($this->sales)->get(route('sales.consignments.return.create.form', $this->outlet))
            ->assertOk()->assertSee('Retur Barang')->assertSee('Simpan Retur');

        $this->retur([$this->teh->id => ['qty' => 2, 'condition' => 'baik']], '')->assertSessionHasErrors('reason');
        $this->retur([$this->teh->id => ['qty' => 2, 'condition' => 'baik']])->assertSessionHasNoErrors();

        $document = ConsignmentDocument::type(ConsignmentDocumentType::Retur)->sole();
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->status);
        $this->assertSame([8, 2], [$this->consigned(), $this->areaStock()]);

        $this->service()->validate($document, $this->asm);
        $this->assertSame([6, 4], [$this->consigned(), $this->areaStock()]);
    }

    public function test_payment_is_pending_and_visible_only_to_owner(): void
    {
        $this->asmTitip(8);
        $this->service()->createLapor($this->asm, $this->outlet, [$this->teh->id => 2]); // tagihan 96.000

        $this->actingAs($this->sales)->get(route('sales.consignments.payments.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false)->assertSee('Sisa tagihan Rp 96.000', false);
        $this->actingAs($this->sales)->get(route('sales.consignments.payments.create.form', $this->outlet))
            ->assertOk()->assertSee('Bukti pembayaran');

        $this->pay()->assertSessionHasNoErrors();
        $payment = ConsignmentPayment::sole();
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $payment->status);
        $this->assertSame($this->sales->id, $payment->created_by);
        $this->assertSame(96000, $this->service()->receivable($this->outlet));

        $this->actingAs($this->sales)->get(route('sales.consignments.payments.show', $payment))
            ->assertOk()->assertSee($payment->number)->assertSee(route('consignments.payments.proof', $payment), false);
        $this->actingAs($this->sales)->get(route('consignments.payments.proof', $payment))->assertOk();
        $this->actingAs($this->sales)->get(route('sales.consignments.payments.index'))
            ->assertOk()->assertSee($payment->number);

        $other = User::factory()->withArea($this->kota)->create();
        $this->actingAs($other)->get(route('sales.consignments.payments.show', $payment))->assertNotFound();
        $this->actingAs($other)->post(route('sales.consignments.payments.cancel', $payment), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($other)->get(route('sales.consignments.payments.index'))->assertOk()->assertDontSee($payment->number);

        $this->service()->validatePayment($payment, $this->asm);
        $this->assertSame(46000, $this->service()->receivable($this->outlet));
    }

    public function test_outlet_outside_area_is_rejected(): void
    {
        $otherArea = Area::factory()->create();
        $outside = Outlet::factory()->create(['name' => 'Toko Seberang', 'area_id' => $otherArea->id]);
        ConsignmentStock::create(['outlet_id' => $outside->id, 'product_id' => $this->teh->id, 'quantity' => 5, 'unit_price' => 48000]);

        $this->actingAs($this->sales)->get(route('sales.consignments.titip.create'))->assertOk()->assertDontSee('Toko Seberang', false);
        foreach (['report', 'return'] as $kind) {
            $this->actingAs($this->sales)->get(route("sales.consignments.{$kind}.create"))->assertOk()->assertDontSee('Toko Seberang', false);
        }
        foreach (['titip', 'report', 'return', 'payments'] as $kind) {
            $this->actingAs($this->sales)->get(route("sales.consignments.{$kind}.create.form", $outside))->assertNotFound();
        }
        $this->actingAs($this->sales)->get(route('sales.consignments.stock.show', $outside))->assertNotFound();
        $this->actingAs($this->sales)->get(route('sales.consignments.stock', ['area' => $otherArea->id]))->assertNotFound();
        $this->actingAs($this->sales)->get(route('sales.consignments.stock'))->assertOk()->assertDontSee('Toko Seberang', false);

        $this->titip([$this->teh->id => 1], $outside)->assertNotFound();
        $this->lapor([$this->teh->id => 1], outlet: $outside)->assertNotFound();
        $this->retur([$this->teh->id => ['qty' => 1, 'condition' => 'baik']], 'x', $outside)->assertNotFound();
        $this->pay([], $outside)->assertNotFound();
        $this->assertSame(0, ConsignmentDocument::count());

        // Sales tanpa area kerja: pilih outlet diarahkan kembali dengan pesan.
        $noArea = User::factory()->create(['area_id' => null]);
        $this->actingAs($noArea)->get(route('sales.consignments.titip.create'))
            ->assertRedirect(route('sales.consignments.index'))->assertSessionHas('error');
    }

    public function test_other_sales_cannot_see_my_document(): void
    {
        $this->titip([$this->teh->id => 2])->assertSessionHasNoErrors();
        $document = ConsignmentDocument::sole();

        $other = User::factory()->withArea($this->kota)->create();
        $this->actingAs($other)->get(route('sales.consignments.documents.show', $document))->assertNotFound();
        $this->actingAs($other)->post(route('sales.consignments.documents.cancel', $document), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($other)->get(route('sales.consignments.documents'))->assertOk()->assertDontSee($document->number);
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $document->fresh()->status);

        // Dokumen ASM di outlet yang sama juga tidak tampil di riwayat Sales.
        $this->asmTitip(1);
        $asmDoc = ConsignmentDocument::where('created_by', $this->asm->id)->sole();
        $this->actingAs($this->sales)->get(route('sales.consignments.documents.show', $asmDoc))->assertNotFound();
        $this->actingAs($this->sales)->get(route('sales.consignments.stock.show', $this->outlet))
            ->assertOk()->assertSee($document->number)->assertDontSee($asmDoc->number);
    }

    public function test_visit_consignment_menu_and_titip_from_visit(): void
    {
        $this->asmTitip(8);
        $visit = Visit::factory()->create(['user_id' => $this->sales->id, 'outlet_id' => $this->outlet->id]);

        $this->actingAs($this->sales)->get(route('sales.visits.consignment', $visit))
            ->assertOk()->assertSee('Titip Barang')->assertSee('Lapor Terjual')->assertSee('Retur')->assertSee('8 unit')
            ->assertSee(route('sales.consignments.report.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]), false);
        $this->actingAs($this->sales)->get(route('sales.visits.titip', $visit))
            ->assertRedirect(route('sales.consignments.titip.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]));

        $this->titip([$this->teh->id => 1], extra: ['visit_id' => $visit->id])->assertSessionHasNoErrors();
        $this->assertSame($visit->id, ConsignmentDocument::where('created_by', $this->sales->id)->sole()->visit_id);

        $other = User::factory()->withArea($this->kota)->create();
        $this->actingAs($other)->get(route('sales.visits.consignment', $visit))->assertNotFound();
        $this->actingAs($other)->get(route('sales.visits.titip', $visit))->assertNotFound();

        $visit->update(['status' => 'selesai', 'check_out_at' => now()]);
        $this->actingAs($this->sales)->get(route('sales.visits.consignment', $visit))->assertRedirect();
        $this->titip([$this->teh->id => 1], extra: ['visit_id' => $visit->id])->assertSessionHasErrors('visit');
    }

    public function test_other_roles_are_forbidden(): void
    {
        $this->asmTitip(8);

        $routes = [
            route('sales.consignments.index'),
            route('sales.consignments.stock'),
            route('sales.consignments.documents'),
            route('sales.consignments.titip.create'),
            route('sales.consignments.report.create'),
            route('sales.consignments.return.create'),
            route('sales.consignments.payments.index'),
            route('sales.consignments.payments.create'),
        ];

        foreach ([$this->asm, User::factory()->master()->create(), User::factory()->logistik()->create()] as $user) {
            foreach ($routes as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
            $this->titip([$this->teh->id => 1], as: $user)->assertForbidden();
            $this->lapor([$this->teh->id => 1], as: $user)->assertForbidden();
            $this->retur([$this->teh->id => ['qty' => 1, 'condition' => 'baik']], as: $user)->assertForbidden();
            $this->pay([], as: $user)->assertForbidden();
        }

        $this->assertSame(1, ConsignmentDocument::count());
    }
}
