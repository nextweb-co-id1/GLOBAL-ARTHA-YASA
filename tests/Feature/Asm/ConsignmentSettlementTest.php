<?php

namespace Tests\Feature\Asm;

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
use App\Models\StockMovement;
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
 * Konsinyasi langkah 2 (ASM): Lapor terjual, Pembayaran (cicil & lunas), Retur (baik & rusak),
 * riwayat dokumen/pembayaran, bukti pembayaran terproteksi, pilih outlet, integrasi kunjungan,
 * batas area & role. "Hari ini" = 20 Nov 2026 10:00 WIB.
 *
 * Data awal: Teh Botol 48.000 & Kopi Sachet 12.500, stok area 10 & 5; ASM menitipkan
 * 8 teh + 4 kopi ke Toko Makmur Jaya (Toko Kosong tidak punya titipan).
 */
class ConsignmentSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private Area $kota;

    private Outlet $outlet;

    private Outlet $empty;

    private Product $teh;

    private Product $kopi;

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
        $this->outlet = Outlet::factory()->create(['name' => 'Toko Makmur Jaya', 'area_id' => $this->kota->id]);
        $this->empty = Outlet::factory()->create(['name' => 'Toko Kosong', 'area_id' => $this->kota->id]);

        $this->teh = Product::factory()->create(['name' => 'Teh Botol', 'selling_price' => 48000]);
        $this->kopi = Product::factory()->create(['name' => 'Kopi Sachet', 'selling_price' => 12500]);
        app(StockService::class)->apply($this->teh, $this->kota, 10, StockMovementType::StokMasuk);
        app(StockService::class)->apply($this->kopi, $this->kota, 5, StockMovementType::StokMasuk);

        app(ConsignmentService::class)->createTitip($this->asm, $this->outlet, [$this->teh->id => 8, $this->kopi->id => 4]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function consigned(Product $product, ?Outlet $outlet = null): int
    {
        return (int) ConsignmentStock::where('outlet_id', ($outlet ?? $this->outlet)->id)->where('product_id', $product->id)->value('quantity');
    }

    private function areaStock(Product $product): int
    {
        return (int) ProductStock::where('product_id', $product->id)->where('area_id', $this->kota->id)->value('quantity');
    }

    /**
     * Lapor terjual. Default payment_amount = 0: terjual tapi belum dibayar, seluruh nilai menjadi
     * piutang (dilunasi lewat Kasir/pembayaran). Bila > 0, tanggal & bukti diisi otomatis kecuali
     * di-override lewat $extra.
     */
    private function lapor(array $items, ?Outlet $outlet = null, array $extra = [], ?User $as = null, int $paymentAmount = 0)
    {
        $outlet ??= $this->outlet;

        $payment = ['payment_amount' => $paymentAmount];
        if ($paymentAmount > 0) {
            $payment += [
                'paid_at' => '2026-11-20',
                'payment_proof' => UploadedFile::fake()->image('nota-lunas.jpg'),
            ];
        }

        return $this->actingAs($as ?? $this->asm)
            ->from(route('asm.consignments.report.create.form', $outlet))
            ->post(route('asm.consignments.report.store', $outlet), array_merge(['items' => $items], $payment, $extra));
    }

    private function retur(array $items, ?string $reason = 'Tidak laku', ?Outlet $outlet = null, array $extra = [], ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->asm)
            ->from(route('asm.consignments.return.create.form', $outlet))
            ->post(route('asm.consignments.return.store', $outlet), ['items' => $items, 'reason' => $reason] + $extra);
    }

    private function pay(array $data = [], ?Outlet $outlet = null, ?User $as = null)
    {
        $outlet ??= $this->outlet;

        return $this->actingAs($as ?? $this->asm)
            ->from(route('asm.consignments.payments.create.form', $outlet))
            ->post(route('asm.consignments.payments.store', $outlet), $data + [
                'amount' => '100.000',
                'paid_at' => '2026-11-20',
                'method' => 'tunai',
                'proof' => UploadedFile::fake()->image('nota.jpg'),
            ]);
    }

    public function test_lapor_terjual_is_validated_and_becomes_receivable(): void
    {
        // Pilih outlet: hanya outlet dengan stok konsinyasi.
        $this->actingAs($this->asm)->get(route('asm.consignments.report.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false)->assertDontSee('Toko Kosong', false)
            ->assertSee('Sisa titipan 12 unit', false);

        $this->actingAs($this->asm)->get(route('asm.consignments.report.create.form', $this->outlet))
            ->assertOk()->assertSee('Lapor Terjual')->assertSee('Teh Botol', false)
            ->assertSee('Total tagihan Rp 0')->assertSee('Simpan Laporan');

        $this->lapor([$this->teh->id => 5, $this->kopi->id => 2], extra: ['notes' => 'Laku keras'])
            ->assertSessionHasNoErrors();
        $document = ConsignmentDocument::type(ConsignmentDocumentType::Lapor)->sole();

        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->status);
        $this->assertSame(5 * 48000 + 2 * 12500, $document->total);
        $this->assertSame([3, 2], [$this->consigned($this->teh), $this->consigned($this->kopi)]);
        $this->assertSame(265000, app(ConsignmentService::class)->receivable($this->outlet));

        $this->actingAs($this->asm)->get(route('asm.consignments.documents.show', $document))
            ->assertOk()->assertSee('KSL-20261120-0001')->assertSee('Lapor terjual')->assertSee('Item terjual')
            ->assertSee('Total tagihan')->assertSee('Rp 265.000');

        $this->actingAs($this->asm)->get(route('asm.consignments.stock.show', $this->outlet))
            ->assertOk()->assertSee('Tagihan')->assertSee('Dibayar')->assertSee('Rp 265.000')
            ->assertSee('Lapor Terjual')->assertSee('Titip lagi')->assertSee('Retur');

        $this->actingAs($this->asm)->get(route('asm.consignments.index'))
            ->assertOk()->assertSee('Piutang konsinyasi')->assertSee('Rp 265.000')->assertSee('Pembayaran bulan ini');
    }

    private function kasirUrl(): string
    {
        return route('asm.kasir.show', ['type' => 'konsinyasi', 'id' => $this->outlet->id]);
    }

    public function test_lapor_with_zero_payment_records_no_payment_and_all_becomes_receivable(): void
    {
        // Nominal 0: tanggal & bukti yang ikut terkirim diabaikan (tidak disimpan).
        $this->lapor([$this->teh->id => 5], extra: [
            'paid_at' => '2026-11-20',
            'payment_proof' => UploadedFile::fake()->image('nota-lunas.jpg'),
        ])->assertSessionHasNoErrors();

        $document = ConsignmentDocument::type(ConsignmentDocumentType::Lapor)->sole();
        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->status);
        $this->assertSame(240000, $document->total);
        $this->assertSame(0, $document->payment_amount);
        $this->assertNull($document->paid_at);
        $this->assertNull($document->payment_proof_path);

        $this->assertSame(0, ConsignmentPayment::count(), 'nominal 0 tidak mencatat pembayaran');
        $this->assertSame([], Storage::disk(ConsignmentService::disk())->allFiles());
        $this->assertSame(240000, app(ConsignmentService::class)->receivable($this->outlet), 'sisa piutang = total terjual');

        $this->actingAs($this->asm)->get($this->kasirUrl())
            ->assertOk()->assertSee('Sisa Tagihan')->assertSee('Rp 240.000')->assertDontSee('(Lunas)');
        $this->actingAs($this->asm)->get(route('asm.report-konsinyasi.show', $document))
            ->assertOk()->assertSee('Belum ada pembayaran')->assertSee('Rp 240.000');
    }

    public function test_lapor_with_partial_payment_records_payment_and_rest_is_settled_in_kasir(): void
    {
        $this->lapor([$this->teh->id => 5], paymentAmount: 100000)->assertSessionHasNoErrors();

        $document = ConsignmentDocument::type(ConsignmentDocumentType::Lapor)->sole();
        $this->assertSame(100000, $document->payment_amount);

        $payment = ConsignmentPayment::sole();
        $this->assertSame([ConsignmentStatus::Tervalidasi, 100000, '2026-11-20'], [$payment->status, $payment->amount, $payment->paid_at->toDateString()]);
        $this->assertSame($document->payment_proof_path, $payment->proof_path);
        Storage::disk(ConsignmentService::disk())->assertExists($payment->proof_path);

        $this->assertSame(140000, app(ConsignmentService::class)->receivable($this->outlet));
        $this->actingAs($this->asm)->get($this->kasirUrl())
            ->assertOk()->assertSee('Rp 100.000')->assertSee('Rp 140.000')->assertDontSee('(Lunas)');

        // Sisa dilunasi lewat Kasir.
        $this->actingAs($this->asm)->post(route('asm.kasir.pay-consignment', $this->outlet->id), [
            'paid_at' => '2026-11-20', 'method' => 'tunai', 'amount' => 140000,
            'proof' => UploadedFile::fake()->image('nota-lunas.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect($this->kasirUrl());

        $this->assertSame(2, ConsignmentPayment::count());
        $this->assertSame(0, app(ConsignmentService::class)->receivable($this->outlet));
        $this->actingAs($this->asm)->get($this->kasirUrl())->assertOk()->assertSee('(Lunas)');
    }

    public function test_lapor_with_full_payment_is_paid_off(): void
    {
        $this->lapor([$this->teh->id => 5], paymentAmount: 240000)->assertSessionHasNoErrors();

        $payment = ConsignmentPayment::sole();
        $this->assertSame([ConsignmentStatus::Tervalidasi, 240000], [$payment->status, $payment->amount]);
        $this->assertSame(0, app(ConsignmentService::class)->receivable($this->outlet));
        $this->assertSame(0, app(ConsignmentService::class)->outstanding($this->outlet));

        $this->actingAs($this->asm)->get($this->kasirUrl())->assertOk()->assertSee('(Lunas)');
        $this->actingAs($this->asm)->get(route('asm.consignments.payments.create'))
            ->assertOk()->assertDontSee('Toko Makmur Jaya', false);
    }

    public function test_lapor_payment_requires_proof_and_date_only_when_amount_positive(): void
    {
        // Nominal > 0 tanpa bukti -> ditolak.
        $this->lapor([$this->teh->id => 5], paymentAmount: 100000, extra: ['payment_proof' => null])
            ->assertSessionHasErrors('payment_proof');
        // Nominal > 0 tanpa tanggal -> ditolak.
        $this->lapor([$this->teh->id => 5], paymentAmount: 100000, extra: ['paid_at' => null])
            ->assertSessionHasErrors('paid_at');
        // Nominal melebihi total terjual / negatif / kosong -> ditolak.
        $this->lapor([$this->teh->id => 5], paymentAmount: 240001)->assertSessionHasErrors('payment_amount');
        $this->lapor([$this->teh->id => 5], extra: ['payment_amount' => -1])->assertSessionHasErrors('payment_amount');
        $this->lapor([$this->teh->id => 5], extra: ['payment_amount' => ''])->assertSessionHasErrors('payment_amount');

        $this->assertSame(1, ConsignmentDocument::count(), 'hanya titip awal');
        $this->assertSame(0, ConsignmentPayment::count());
        $this->assertSame([], Storage::disk(ConsignmentService::disk())->allFiles());
        $this->assertSame([8, 4], [$this->consigned($this->teh), $this->consigned($this->kopi)]);
    }

    public function test_payment_partial_then_paid_off(): void
    {
        $this->lapor([$this->teh->id => 5]); // tagihan 240.000

        $this->actingAs($this->asm)->get(route('asm.consignments.payments.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false)->assertDontSee('Toko Kosong', false)
            ->assertSee('Sisa tagihan Rp 240.000', false);

        $this->actingAs($this->asm)->get(route('asm.consignments.payments.create.form', $this->outlet))
            ->assertOk()->assertSee('Total tagihan')->assertSee('Rp 240.000')->assertSee('sudah dibayar')
            ->assertSee('Bayar lunas')->assertSee('Bukti pembayaran')->assertSee('value="2026-11-20"', false);

        // Cicilan pertama (nominal dengan pemisah ribuan).
        $this->pay(['amount' => '100.000', 'notes' => 'Cicilan 1'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pembayaran KSP-20261120-0001 Rp 100.000 tercatat. Sisa tagihan Rp 140.000.');
        $first = ConsignmentPayment::sole();
        $this->assertSame([ConsignmentStatus::Tervalidasi, 100000], [$first->status, $first->amount]);
        Storage::disk(ConsignmentService::disk())->assertExists($first->proof_path);

        $this->actingAs($this->asm)->get(route('asm.consignments.payments.show', $first))
            ->assertOk()->assertSee('KSP-20261120-0001')->assertSee('Rp 100.000')->assertSee('Tunai')
            ->assertSee(route('consignments.payments.proof', $first), false)->assertDontSee('Batalkan pembayaran');

        // Pelunasan.
        $this->pay(['amount' => '140000', 'method' => 'transfer'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pembayaran KSP-20261120-0002 Rp 140.000 tercatat. Tagihan outlet ini sudah lunas.');
        $this->assertSame(0, app(ConsignmentService::class)->outstanding($this->outlet));

        // Lunas: tidak muncul lagi di pilih outlet pembayaran.
        $this->actingAs($this->asm)->get(route('asm.consignments.payments.create'))
            ->assertOk()->assertDontSee('Toko Makmur Jaya', false)->assertSee('Tidak ada outlet dengan sisa tagihan');

        $this->actingAs($this->asm)->get(route('asm.consignments.payments.index'))
            ->assertOk()->assertSee('KSP-20261120-0001')->assertSee('KSP-20261120-0002')->assertSee('Transfer');
        $this->actingAs($this->asm)->get(route('asm.consignments.index'))
            ->assertOk()->assertSee('Rp 240.000');
    }

    public function test_payment_rules_amount_date_and_proof(): void
    {
        $this->lapor([$this->teh->id => 5]); // tagihan 240.000

        $this->pay(['amount' => '240.001'])->assertSessionHasErrors('amount');
        $this->pay(['amount' => '0'])->assertSessionHasErrors('amount');
        $this->pay(['paid_at' => '2026-11-21'])->assertSessionHasErrors('paid_at');
        $this->pay(['method' => 'cek'])->assertSessionHasErrors('method');
        $this->pay(['proof' => null])->assertSessionHasErrors('proof');
        $this->pay(['proof' => UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')])->assertSessionHasErrors('proof');

        $this->assertSame(0, ConsignmentPayment::count());
        $this->assertSame([], Storage::disk(ConsignmentService::disk())->allFiles());

        // Outlet tanpa tagihan: form menampilkan info, simpan ditolak.
        $this->actingAs($this->asm)->get(route('asm.consignments.payments.create.form', $this->empty))
            ->assertOk()->assertSee('Tidak ada sisa tagihan di outlet ini.');
        $this->pay([], $this->empty)->assertSessionHasErrors('amount');
    }

    public function test_payment_proof_is_protected(): void
    {
        $this->lapor([$this->teh->id => 5]);
        $this->pay();
        $payment = ConsignmentPayment::sole();
        $url = route('consignments.payments.proof', $payment);

        // Pencatat, ASM lain yang memegang area yang sama, dan master boleh.
        $areaAsm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $areaAsm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        foreach ([$this->asm, $areaAsm, User::factory()->master()->create()] as $user) {
            $this->actingAs($user)->get($url)->assertOk();
        }

        // ASM area lain, sales, logistik: 403. Tamu: ke login.
        $otherAsm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $otherAsm->id, 'area_id' => Area::factory()->create()->id, 'start_date' => '2026-11-01', 'end_date' => null]);
        foreach ([$otherAsm, User::factory()->withArea($this->kota)->create(), User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));

        // Detail pembayaran milik ASM lain -> 404.
        $this->actingAs($areaAsm)->get(route('asm.consignments.payments.show', $payment))->assertNotFound();
        $this->actingAs($areaAsm)->post(route('asm.consignments.payments.cancel', $payment), ['reason' => 'x'])->assertNotFound();
    }

    public function test_retur_good_and_damaged(): void
    {
        $this->actingAs($this->asm)->get(route('asm.consignments.return.create'))
            ->assertOk()->assertSee('Toko Makmur Jaya', false)->assertDontSee('Toko Kosong', false);
        $this->actingAs($this->asm)->get(route('asm.consignments.return.create.form', $this->outlet))
            ->assertOk()->assertSee('Retur Barang')->assertSee('Alasan retur')->assertSee('Baik')->assertSee('Rusak')
            ->assertSee('0 unit kembali ke stok');

        $this->assertSame([2, 1], [$this->areaStock($this->teh), $this->areaStock($this->kopi)]);

        $this->retur([
            $this->teh->id => ['qty' => 3, 'condition' => 'baik'],
            $this->kopi->id => ['qty' => 2, 'condition' => 'rusak'],
        ], 'Kemasan penyok')->assertSessionHasNoErrors();
        $document = ConsignmentDocument::type(ConsignmentDocumentType::Retur)->sole();

        $this->assertSame(ConsignmentStatus::Tervalidasi, $document->status);
        $this->assertSame([5, 2], [$this->consigned($this->teh), $this->consigned($this->kopi)]);
        $this->assertSame([5, 1], [$this->areaStock($this->teh), $this->areaStock($this->kopi)], 'baik kembali, rusak tidak');
        $this->assertSame(1, StockMovement::where('type', StockMovementType::KonsinyasiKembali->value)->count());
        $this->assertSame(25000, $document->loss_total);
        $this->assertSame(0, app(ConsignmentService::class)->receivable($this->outlet), 'retur tidak menambah tagihan');

        $this->actingAs($this->asm)->get(route('asm.consignments.documents.show', $document))
            ->assertOk()->assertSee('KSR-20261120-0001')->assertSee('Kemasan penyok')->assertSee('Kondisi')
            ->assertSee('Baik')->assertSee('Rusak')->assertSee('Rp 25.000')->assertSee('Item diretur');

        // Alasan & kondisi wajib.
        $this->retur([$this->teh->id => ['qty' => 1, 'condition' => 'baik']], '')->assertSessionHasErrors('reason');
        $this->retur([$this->teh->id => ['qty' => 1]])->assertSessionHasErrors("items.{$this->teh->id}.condition");
    }

    public function test_quantity_limits_are_rejected(): void
    {
        $this->lapor([$this->teh->id => 9])->assertSessionHasErrors("items.{$this->teh->id}");
        $this->lapor([$this->teh->id => 3, $this->kopi->id => 5])->assertSessionHasErrors("items.{$this->kopi->id}");
        $this->retur([$this->kopi->id => ['qty' => 5, 'condition' => 'baik']])->assertSessionHasErrors("items.{$this->kopi->id}");
        $this->lapor([])->assertSessionHasErrors('items');

        $this->assertSame([8, 4], [$this->consigned($this->teh), $this->consigned($this->kopi)]);
        $this->assertSame(1, ConsignmentDocument::count(), 'hanya titip awal');
    }

    public function test_documents_history_filters_by_type(): void
    {
        $this->lapor([$this->teh->id => 1]);
        $this->retur([$this->teh->id => ['qty' => 1, 'condition' => 'baik']]);

        $this->actingAs($this->asm)->get(route('asm.consignments.documents'))
            ->assertOk()->assertSee('KSG-20261120-0001')->assertSee('KSL-20261120-0001')->assertSee('KSR-20261120-0001')
            ->assertSee('Asmara');
        $this->actingAs($this->asm)->get(route('asm.consignments.documents', ['jenis' => 'lapor']))
            ->assertOk()->assertSee('KSL-20261120-0001')->assertDontSee('KSG-20261120-0001')->assertDontSee('KSR-20261120-0001');
        $this->actingAs($this->asm)->get(route('asm.consignments.documents', ['jenis' => 'retur', 'status' => 'tervalidasi']))
            ->assertOk()->assertSee('KSR-20261120-0001')->assertDontSee('KSL-20261120-0001');
    }

    public function test_visit_consignment_menu_and_linking(): void
    {
        $visit = Visit::factory()->create(['user_id' => $this->asm->id, 'outlet_id' => $this->outlet->id]);

        // Kartu kunjungan berjalan: satu tombol Konsinyasi + bottom sheet pilihan.
        $this->actingAs($this->asm)->get(route('asm.visits.index'))
            ->assertOk()->assertSee('Konsinyasi')->assertSee(route('asm.visits.consignment', $visit), false)
            ->assertSee(route('asm.consignments.report.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]), false)
            ->assertSee('Sisa titipan')->assertSee('Tidak ada sisa tagihan');

        $this->actingAs($this->asm)->get(route('asm.visits.consignment', $visit))
            ->assertOk()->assertSee('Titip Barang')->assertSee('Lapor Terjual')->assertSee('Pembayaran')->assertSee('Retur')
            ->assertSee('12 unit');

        // Lapor & bayar dari kunjungan menautkan visit_id dan tampil di laporan & detail kunjungan.
        $this->actingAs($this->asm)->get(route('asm.consignments.report.create.form', ['outlet' => $this->outlet->id, 'visit' => $visit->id]))
            ->assertOk()->assertSee('Lapor terjual dari kunjungan 10.00');
        $this->lapor([$this->teh->id => 2], extra: ['visit_id' => $visit->id])->assertSessionHasNoErrors();
        $this->pay(['amount' => '50000', 'visit_id' => $visit->id])->assertSessionHasNoErrors();

        $lapor = ConsignmentDocument::type(ConsignmentDocumentType::Lapor)->sole();
        $payment = ConsignmentPayment::sole();
        $this->assertSame([$visit->id, $visit->id], [$lapor->visit_id, $payment->visit_id]);

        $this->actingAs($this->asm)->get(route('asm.visits.report', $visit))
            ->assertOk()->assertSee('KSL-20261120-0001')->assertSee('KSP-20261120-0001');
        $this->actingAs($this->asm)->get(route('asm.visits.show', $visit))
            ->assertOk()->assertDontSee('KSG-20261120-0001')->assertSee('KSL-20261120-0001')->assertSee('KSP-20261120-0001');
        $this->actingAs(User::factory()->master()->create())->get(route('master.visits.show', $visit))
            ->assertOk()->assertSee('KSL-20261120-0001')->assertSee('KSP-20261120-0001');

        // Kunjungan outlet tanpa titipan: Lapor/Retur/Pembayaran nonaktif (tidak ada link).
        $visit->update(['status' => 'selesai', 'check_out_at' => now()]);
        $emptyVisit = Visit::factory()->create(['user_id' => $this->asm->id, 'outlet_id' => $this->empty->id]);
        $this->actingAs($this->asm)->get(route('asm.visits.consignment', $emptyVisit))
            ->assertOk()->assertSee('Tidak ada stok konsinyasi')->assertSee('Tidak ada sisa tagihan')
            ->assertDontSee(route('asm.consignments.report.create.form', ['outlet' => $this->empty->id, 'visit' => $emptyVisit->id]), false)
            ->assertSee(route('asm.consignments.titip.create.form', ['outlet' => $this->empty->id, 'visit' => $emptyVisit->id]), false);

        // Kunjungan selesai / milik orang lain.
        $this->actingAs($this->asm)->get(route('asm.visits.consignment', $visit))->assertRedirect(route('asm.visits.show', $visit));
        $this->lapor([$this->teh->id => 1], extra: ['visit_id' => $visit->id])->assertSessionHasErrors('visit');
        $other = User::factory()->asm()->create();
        $this->actingAs($other)->get(route('asm.visits.consignment', $emptyVisit))->assertNotFound();
    }

    public function test_outside_area_is_404_and_other_roles_403(): void
    {
        $otherArea = Area::factory()->create();
        $outside = Outlet::factory()->create(['area_id' => $otherArea->id]);
        ConsignmentStock::create(['outlet_id' => $outside->id, 'product_id' => $this->teh->id, 'quantity' => 5, 'unit_price' => 48000]);

        foreach (['report', 'return', 'payments'] as $kind) {
            $this->actingAs($this->asm)->get(route("asm.consignments.{$kind}.create"))->assertOk()->assertDontSee($outside->name, false);
            $this->actingAs($this->asm)->get(route("asm.consignments.{$kind}.create.form", $outside))->assertNotFound();
        }
        $this->lapor([$this->teh->id => 1], $outside)->assertNotFound();
        $this->retur([$this->teh->id => ['qty' => 1, 'condition' => 'baik']], 'x', $outside)->assertNotFound();
        $this->pay([], $outside)->assertNotFound();

        // Pembayaran di area lain (dibuat langsung) -> 404 di detail.
        $foreign = ConsignmentPayment::create([
            'number' => 'KSP-20261120-0099', 'outlet_id' => $outside->id, 'area_id' => $otherArea->id,
            'created_by' => $this->asm->id, 'amount' => 1000, 'paid_at' => '2026-11-20', 'method' => 'tunai',
            'status' => ConsignmentStatus::Tervalidasi,
        ]);
        $this->actingAs($this->asm)->get(route('asm.consignments.payments.show', $foreign))->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.consignments.payments.index'))->assertOk()->assertDontSee('KSP-20261120-0099');

        $routes = [
            route('asm.consignments.documents'),
            route('asm.consignments.report.create'),
            route('asm.consignments.report.create.form', $this->outlet),
            route('asm.consignments.return.create'),
            route('asm.consignments.payments.index'),
            route('asm.consignments.payments.create'),
            route('asm.consignments.payments.create.form', $this->outlet),
        ];
        foreach ([User::factory()->master()->create(), User::factory()->withArea($this->kota)->create(), User::factory()->logistik()->create()] as $user) {
            foreach ($routes as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
            $this->lapor([$this->teh->id => 1], as: $user)->assertForbidden();
            $this->retur([$this->teh->id => ['qty' => 1, 'condition' => 'baik']], as: $user)->assertForbidden();
            $this->pay([], as: $user)->assertForbidden();
        }

        $this->assertSame(1, ConsignmentDocument::count());
        $this->assertSame([8, 4], [$this->consigned($this->teh), $this->consigned($this->kopi)]);
    }
}
