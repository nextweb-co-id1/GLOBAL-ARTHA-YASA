<?php

namespace Tests\Feature\Master;

use App\Enums\StockMovementType;
use App\Exports\ConsignmentItemsExport;
use App\Exports\InfoSheet;
use App\Exports\ReceivableDetailSheet;
use App\Exports\ReceivablesExport;
use App\Exports\ReceivableSummarySheet;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Services\ConsignmentService;
use App\Services\MasterDashboardService;
use App\Services\StockService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Konsinyasi langkah 3: data konsinyasi di dashboard master & ASM, Ranking Toko (piutang), detail outlet
 * master, detail dokumen/pembayaran master + bukti, riwayat mutasi Laporan Logistik, dan export
 * Lap. Piutang (ringkasan/detail) & Lap. Konsinyasi. Hanya data TERVALIDASI yang dihitung.
 *
 * Data (Teh Botol 48.000; "hari ini" = 20 Nov 2026):
 * - 15 Okt  Toko Makmur (Kota): titip 1, lapor 1 (48.000), bayar 20.000.
 * - 20 Nov  Toko Makmur: titip 5 (240.000), lapor 3 (144.000), bayar 20.000.
 *           Sales: titip 1 menunggu, titip 1 ditolak, bayar 10.000 menunggu (tidak dihitung).
 * - 20 Nov  Toko Lunas (Kota): titip 1 (48.000), lapor 1 (48.000), bayar 48.000 (lunas).
 * - 20 Nov  Toko Seberang (Lain): titip 2 (96.000) oleh ASM area Lain.
 * Toko Makmur: tagihan 192.000, dibayar 40.000, piutang 152.000, sisa titipan 2 (96.000),
 * umur piutang 36 hari (lapor 15 Okt belum tertutup).
 */
class ConsignmentDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const NOV = ['periode' => 'custom', 'dari' => '2026-11-01', 'sampai' => '2026-11-30'];

    private ConsignmentService $service;

    private Area $kota;

    private Area $lain;

    private User $asm;

    private User $asmLain;

    private User $sales;

    private Outlet $makmur;

    private Outlet $lunas;

    private Outlet $seberang;

    private Product $teh;

    private ConsignmentDocument $novTitip;

    private ConsignmentDocument $novLapor;

    private ConsignmentPayment $novPayment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ConsignmentService::disk());
        $this->service = app(ConsignmentService::class);

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->lain = Area::factory()->create(['name' => 'Area Lain']);
        $this->asm = $this->asmFor($this->kota, 'Asmara');
        $this->asmLain = $this->asmFor($this->lain, 'Lainnya');
        $this->sales = User::factory()->withArea($this->kota)->create(['asm_id' => $this->asm->id]);

        $this->makmur = Outlet::factory()->create(['name' => 'Toko Makmur', 'area_id' => $this->kota->id, 'order_count' => 5]);
        $this->lunas = Outlet::factory()->create(['name' => 'Toko Lunas', 'area_id' => $this->kota->id, 'order_count' => 3]);
        $this->seberang = Outlet::factory()->create(['name' => 'Toko Seberang', 'area_id' => $this->lain->id, 'order_count' => 1]);

        $this->teh = Product::factory()->create(['name' => 'Teh Botol', 'sku' => 'PRD-TEH', 'selling_price' => 48000]);
        app(StockService::class)->apply($this->teh, $this->kota, 50, StockMovementType::StokMasuk);
        app(StockService::class)->apply($this->teh, $this->lain, 50, StockMovementType::StokMasuk);

        // Oktober.
        $this->at('2026-10-15 10:00');
        $this->service->createTitip($this->asm, $this->makmur, [$this->teh->id => 1]);
        $this->service->createLapor($this->asm, $this->makmur, [$this->teh->id => 1]);
        $this->service->createPayment($this->asm, $this->makmur, 20000, '2026-10-15', 'tunai', $this->proof());

        // November.
        $this->at('2026-11-20 10:00');
        $this->novTitip = $this->service->createTitip($this->asm, $this->makmur, [$this->teh->id => 5]);
        $this->novLapor = $this->service->createLapor($this->asm, $this->makmur, [$this->teh->id => 3]);
        $this->novPayment = $this->service->createPayment($this->asm, $this->makmur, 20000, '2026-11-20', 'transfer', $this->proof());

        $this->service->createTitip($this->sales, $this->makmur, [$this->teh->id => 1]); // menunggu
        $rejected = $this->service->createTitip($this->sales, $this->makmur, [$this->teh->id => 1]);
        $this->service->reject($rejected, $this->asm, 'Tidak jadi');
        $this->service->createPayment($this->sales, $this->makmur, 10000, '2026-11-20', 'tunai', $this->proof()); // menunggu

        $this->service->createTitip($this->asm, $this->lunas, [$this->teh->id => 1]);
        $this->service->createLapor($this->asm, $this->lunas, [$this->teh->id => 1]);
        $this->service->createPayment($this->asm, $this->lunas, 48000, '2026-11-20', 'tunai', $this->proof());

        $this->service->createTitip($this->asmLain, $this->seberang, [$this->teh->id => 2]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($time, 'Asia/Jakarta'));
    }

    private function asmFor(Area $area, string $name): User
    {
        $asm = User::factory()->asm()->create(['name' => $name, 'area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $area->id, 'start_date' => '2026-01-01', 'end_date' => null]);

        return $asm;
    }

    private function proof(): UploadedFile
    {
        return UploadedFile::fake()->image('nota.jpg');
    }

    private function master(): User
    {
        return User::factory()->master()->create();
    }

    /** @param  int|list<int>|null  $areas */
    private function summary(int|array|null $areas, string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return app(MasterDashboardService::class)->summary(Carbon::parse($from), Carbon::parse($to), $areas);
    }

    // ------------------------------------------------------------------
    // Dashboard
    // ------------------------------------------------------------------

    public function test_dashboard_cards_count_only_validated_in_period_and_area(): void
    {
        $kota = $this->summary($this->kota->id);
        $this->assertSame(240000 + 48000, $kota['total_consignments'], 'titip Nov Kota; menunggu/ditolak/Oktober tidak ikut');
        $this->assertSame(20000 + 48000, $kota['consignments_paid'], 'bayar Nov Kota; menunggu/Oktober tidak ikut');
        $this->assertSame(2 * 48000, $kota['consignment_stock_value'], 'sisa titipan saat ini');
        $this->assertSame(152000, $kota['consignment_receivable'], 'piutang Toko Makmur (Toko Lunas 0)');

        $all = $this->summary(null);
        $this->assertSame(240000 + 48000 + 96000, $all['total_consignments']);
        $this->assertSame(4 * 48000, $all['consignment_stock_value']);
        $this->assertSame(152000, $all['consignment_receivable']);

        $october = $this->summary($this->kota->id, '2026-10-01', '2026-10-31');
        $this->assertSame([48000, 20000], [$october['total_consignments'], $october['consignments_paid']]);

        $this->assertSame([0, 0, 0, 0], array_values(array_intersect_key($this->summary([]),
            array_flip(['total_consignments', 'consignment_stock_value', 'consignments_paid', 'consignment_receivable']))));

        $this->actingAs($this->master())->get(route('master.dashboard', self::NOV + ['area' => $this->kota->id]))->assertOk()
            ->assertSee('Total Konsinyasi')->assertSee('title="Rp288.000"', false)->assertSee('Sisa di outlet Rp96.000')
            ->assertSee('Pembayaran Konsinyasi')->assertSee('title="Rp68.000"', false)->assertSee('Piutang tersisa Rp152.000')
            ->assertDontSee('Tersedia setelah modul konsinyasi berjalan')
            ->assertDontSee('href="'.route('asm.consignments.index').'"', false);
    }

    public function test_asm_dashboard_consignment_cards_link_to_asm_page_and_ranking_shows_receivable(): void
    {
        $response = $this->actingAs($this->asm)->get(route('asm.dashboard', self::NOV))->assertOk()
            ->assertSee('title="Rp288.000"', false)->assertSee('Piutang tersisa Rp152.000');
        // Kedua kartu KPI konsinyasi berupa link ke halaman Konsinyasi ASM.
        $link = preg_quote('href="'.route('asm.consignments.index').'"', '~');
        foreach (['Total Konsinyasi', 'Pembayaran Konsinyasi'] as $label) {
            $this->assertMatchesRegularExpression('~<a\s+'.$link.'[^>]*>\s*<p[^>]*>'.$label.'</p>~', $response->getContent(), $label);
        }

        // Ranking Toko (berdasarkan jumlah order): kolom Piutang, "—" bila 0.
        $rows = $this->summary(null)['outlet_ranking']['rows'];
        $this->assertSame(['Toko Makmur', 'Toko Lunas', 'Toko Seberang'], array_column($rows, 'name'), 'tetap urut order');
        $this->assertSame([152000, 0, 0], array_column($rows, 'receivable'));

        $html = $this->actingAs($this->master())->get(route('master.dashboard', self::NOV))->assertOk()->getContent();
        preg_match_all('~data-testid="outlet-receivable">\s*(.*?)\s*</td>~s', $html, $cells);
        $this->assertSame(['Rp152.000', '—', '—'], array_map(fn ($c) => trim(strip_tags($c)), $cells[1]));
    }

    // ------------------------------------------------------------------
    // Detail outlet, dokumen, pembayaran (master)
    // ------------------------------------------------------------------

    public function test_master_outlet_detail_shows_consignment_summary(): void
    {
        $this->actingAs($this->master())->get(route('master.outlets.show', $this->makmur))->assertOk()
            ->assertSeeInOrder(['Riwayat order', 'Konsinyasi', 'Sisa titipan', '2 unit', 'Rp 96.000',
                'Total tagihan', 'Rp 192.000', 'Sudah dibayar', 'Rp 40.000', 'Sisa piutang', 'Rp 152.000'], false)
            ->assertSee('text-amber-700 dark:text-amber-400" data-testid="outlet-consignment-receivable"', false)
            ->assertSee('PRD-TEH')->assertSee('Teh Botol')
            ->assertSee($this->novTitip->number)->assertSee($this->novLapor->number)->assertSee($this->novPayment->number)
            ->assertSee(route('master.consignments.documents.show', $this->novLapor), false)
            ->assertSee(route('master.consignments.payments.show', $this->novPayment), false)
            ->assertSee('Menunggu validasi')->assertSee('Ditolak');

        // Lunas: sisa piutang 0 tidak berwarna amber.
        $this->actingAs($this->master())->get(route('master.outlets.show', $this->lunas))->assertOk()
            ->assertSee('text-slate-900 dark:text-slate-100" data-testid="outlet-consignment-receivable">Rp 0<', false);

        $fresh = Outlet::factory()->create(['area_id' => $this->kota->id]);
        $this->actingAs($this->master())->get(route('master.outlets.show', $fresh))->assertOk()
            ->assertSee('Belum ada konsinyasi.');
    }

    public function test_master_can_open_document_payment_and_proof_but_others_cannot(): void
    {
        $master = $this->master();

        $this->actingAs($master)->get(route('master.consignments.documents.show', $this->novLapor))->assertOk()
            ->assertSee($this->novLapor->number)->assertSee('Lapor terjual')->assertSee('Rp 144.000')
            ->assertSee(route('master.outlets.show', $this->makmur), false)
            ->assertDontSee('Batalkan')->assertDontSee(route('asm.consignments.documents.cancel', $this->novLapor), false);

        $this->actingAs($master)->get(route('master.consignments.payments.show', $this->novPayment))->assertOk()
            ->assertSee($this->novPayment->number)->assertSee('Rp 20.000')->assertSee('Transfer')
            ->assertSee(route('consignments.payments.proof', $this->novPayment), false)
            ->assertDontSee('Batalkan pembayaran');
        $this->actingAs($master)->get(route('consignments.payments.proof', $this->novPayment))->assertOk();

        // ASM area lain: bukti 403; route master 403.
        $this->actingAs($this->asmLain)->get(route('consignments.payments.proof', $this->novPayment))->assertForbidden();
        $this->actingAs($this->asmLain)->get(route('master.consignments.documents.show', $this->novLapor))->assertForbidden();
        $this->actingAs($this->asm)->get(route('master.consignments.payments.show', $this->novPayment))->assertForbidden();

        // Tampilan ASM tetap memakai partial yang sama (dengan tombol aksi ASM).
        $this->actingAs($this->asm)->get(route('asm.consignments.documents.show', $this->novLapor))->assertOk()
            ->assertSee('Riwayat Dokumen')->assertSee(route('asm.consignments.stock.show', $this->makmur), false);
    }

    public function test_logistics_history_links_consignment_documents(): void
    {
        $response = $this->actingAs($this->master())->get(route('master.logistics-report.index', self::NOV + ['area' => $this->kota->id]))->assertOk();

        $response->assertSee('Titip konsinyasi')
            ->assertSee(route('master.consignments.documents.show', $this->novTitip), false)
            ->assertSee($this->novTitip->number);

        // Retur baik -> konsinyasi_kembali dengan referensi dokumen retur.
        $retur = $this->service->createRetur($this->asm, $this->makmur, [$this->teh->id => ['qty' => 1, 'condition' => 'baik']], 'Tidak laku');
        $this->actingAs($this->master())->get(route('master.logistics-report.index', self::NOV + ['area' => $this->kota->id, 'jenis' => 'konsinyasi_kembali']))->assertOk()
            ->assertSee('Kembali konsinyasi')
            ->assertSee(route('master.consignments.documents.show', $retur), false);
    }

    // ------------------------------------------------------------------
    // Export
    // ------------------------------------------------------------------

    public function test_export_receivable_summary(): void
    {
        Excel::fake();
        $master = $this->master();

        $this->actingAs($master)->get(route('master.reports.receivables', ['jenis' => 'ringkasan', 'area' => $this->kota->id]))->assertOk();
        Excel::assertDownloaded('lap-piutang-ringkasan-2026-11-20.xlsx', function (ReceivablesExport $export) {
            [$sheet, $info] = $export->sheets();
            $this->assertInstanceOf(ReceivableSummarySheet::class, $sheet);
            $this->assertInstanceOf(InfoSheet::class, $info);

            $rows = $sheet->collection();
            $this->assertCount(1, $rows, 'hanya outlet dengan sisa > 0');
            $row = $sheet->map($rows[0]);
            $this->assertSame(['Kota Mojokerto', $this->makmur->code, 'Toko Makmur', 192000, 40000, 152000], array_slice($row, 0, 6));
            $this->assertIsFloat($row[6]);
            $this->assertSame(36, $row[7], 'umur piutang dari lapor 15 Okt');
            $this->assertCount(8, $sheet->headings());

            $notes = array_column($info->array(), 1, 0);
            $this->assertStringContainsString('konsinyasi yang belum dibayar menjadi piutang', $notes['Catatan']);
            $this->assertSame('Kota Mojokerto', $notes['Area']);

            return true;
        });

        // Tampilkan semua: Toko Lunas (sisa 0) ikut. Filter outlet.
        $this->actingAs($master)->get(route('master.reports.receivables', ['jenis' => 'ringkasan', 'semua' => '1']))->assertOk();
        Excel::assertDownloaded('lap-piutang-ringkasan-2026-11-20.xlsx', function (ReceivablesExport $export) {
            $rows = $export->sheets()[0]->collection();
            $this->assertSame(['Toko Lunas', 'Toko Makmur'], $rows->pluck('name')->all());
            $this->assertSame([0, 152000], $rows->pluck('receivable')->all());
            $this->assertNull($rows[0]->age_days);

            return true;
        });
    }

    public function test_export_receivable_detail(): void
    {
        Excel::fake();

        $this->actingAs($this->master())->get(route('master.reports.receivables', self::NOV + ['jenis' => 'detail', 'area' => $this->kota->id]))->assertOk();
        Excel::assertDownloaded('lap-piutang-detail-2026-11-01_2026-11-30.xlsx', function (ReceivablesExport $export) {
            $sheet = $export->sheets()[0];
            $this->assertInstanceOf(ReceivableDetailSheet::class, $sheet);
            $rows = $sheet->collection();

            $this->assertCount(4, $rows, 'lapor & bayar Nov tervalidasi (Okt & menunggu tidak ikut)');
            $this->assertSame(144000 + 48000, $rows->where('type', 'Lapor terjual')->sum('amount'));
            $this->assertSame(20000 + 48000, $rows->where('type', 'Pembayaran')->sum('amount'));
            $this->assertSame(['Tervalidasi'], $rows->pluck('status')->unique()->values()->all());

            $mapped = $sheet->map($rows->firstWhere('number', $this->novLapor->number));
            $this->assertSame([$this->novLapor->number, 'Lapor terjual', 'Kota Mojokerto', $this->makmur->code, 'Toko Makmur', 144000, 'Asmara', 'Tervalidasi'], array_slice($mapped, 1));

            $this->assertSame('1–30 Nov 2026', array_column($export->sheets()[1]->array(), 1, 0)['Periode']);

            return true;
        });

        $this->actingAs($this->master())->get(route('master.reports.receivables', self::NOV + ['jenis' => 'detail', 'outlet' => $this->lunas->id]))->assertOk();
        Excel::assertDownloaded('lap-piutang-detail-2026-11-01_2026-11-30.xlsx', function (ReceivablesExport $export) {
            $this->assertSame(['Toko Lunas'], $export->sheets()[0]->collection()->pluck('outlet_name')->unique()->values()->all());

            return true;
        });
    }

    public function test_export_consignment_items_with_filters(): void
    {
        Excel::fake();
        $master = $this->master();

        $this->actingAs($master)->get(route('master.reports.consignments', self::NOV + ['area' => $this->kota->id, 'jenis_dokumen' => 'titip']))->assertOk();
        Excel::assertDownloaded('lap-konsinyasi-titip-2026-11-01_2026-11-30.xlsx', function (ConsignmentItemsExport $export) {
            $rows = $export->query()->get();
            $this->assertCount(2, $rows, 'titip Makmur & Lunas; menunggu/ditolak/Oktober/area lain tidak ikut');
            $this->assertCount(13, $export->headings());

            $row = $export->map($rows->first(fn ($i) => $i->document->is($this->novTitip)));
            $this->assertSame([$this->novTitip->number, 'Titip', 'Kota Mojokerto', 'Toko Makmur', 'PRD-TEH', 'Teh Botol', 5, 48000, 240000, null, 'Tervalidasi', 'Asmara'], array_slice($row, 1));

            return true;
        });

        $retur = $this->service->createRetur($this->asm, $this->makmur, [$this->teh->id => ['qty' => 1, 'condition' => 'rusak']], 'Penyok');
        $this->actingAs($master)->get(route('master.reports.consignments', self::NOV + ['outlet' => $this->makmur->id]))->assertOk();
        Excel::assertDownloaded('lap-konsinyasi-2026-11-01_2026-11-30.xlsx', function (ConsignmentItemsExport $export) use ($retur) {
            $rows = $export->query()->get();
            $this->assertSame(['Titip', 'Lapor terjual', 'Retur'], $rows->map(fn ($i) => $i->document->type_label)->all());
            $this->assertSame('Rusak', $export->map($rows->first(fn ($i) => $i->document->is($retur)))[10]);

            return true;
        });

        $this->actingAs($this->asm)->get(route('master.reports.consignments'))->assertForbidden();
        $this->actingAs($this->asm)->get(route('master.reports.receivables'))->assertForbidden();
    }
}
