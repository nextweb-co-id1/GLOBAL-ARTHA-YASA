<?php

namespace Tests\Feature\Master;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\ProductApprovalStatus;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentDocumentItem;
use App\Models\ConsignmentStock;
use App\Models\DailyTask;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Halaman Export Laporan master (/master/reports): filter terpadu (tanggal, area, ASM, Sales) memakai
 * <x-filter-bar>, dan setiap tombol unduh membawa filter itu. File Excel yang diunduh dibaca ulang dan
 * dicocokkan dengan data sumber (yang masuk filter ada, yang di luar filter tidak ada).
 *
 * "Hari ini" = 20 Nov 2026 WIB. Area Kota (ASM Asep, sales Budi & Dedi) dan Jombang (sales Citra).
 */
class ReportsPageTest extends TestCase
{
    use RefreshDatabase;

    private const DARI = '2026-11-01';

    private const SAMPAI = '2026-11-20';

    private Area $kota;

    private Area $jombang;

    private User $master;

    private User $asep;

    private User $budi;

    private User $dedi;

    private User $citra;

    private Outlet $a1;

    private Outlet $a2;

    private Outlet $b1;

    private Product $kopi;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->jombang = Area::factory()->create(['name' => 'Jombang']);
        $this->master = User::factory()->master()->create();
        $this->asep = User::factory()->asm()->create(['name' => 'Asep', 'area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asep->id, 'area_id' => $this->kota->id, 'start_date' => '2026-10-01', 'end_date' => null]);
        $this->budi = User::factory()->withArea($this->kota)->create(['name' => 'Budi', 'asm_id' => $this->asep->id]);
        $this->dedi = User::factory()->withArea($this->kota)->create(['name' => 'Dedi', 'asm_id' => $this->asep->id]);
        $this->citra = User::factory()->withArea($this->jombang)->create(['name' => 'Citra']);

        $this->a1 = Outlet::factory()->create(['name' => 'Toko A1', 'area_id' => $this->kota->id]);
        $this->a2 = Outlet::factory()->create(['name' => 'Toko A2', 'area_id' => $this->kota->id]);
        $this->b1 = Outlet::factory()->create(['name' => 'Toko B1', 'area_id' => $this->jombang->id]);
        $this->kopi = Product::factory()->create([
            'name' => 'Kopi Bubuk', 'selling_price' => 10_000,
            'approval_status' => ProductApprovalStatus::Approved, 'is_active' => true,
        ]);

        // Order (terverifikasi kecuali disebut lain).
        $this->order('SO-IN-BUDI', $this->a1, $this->budi, '2026-11-05');
        $this->order('SO-DEDI-KOTA', $this->a2, $this->dedi, '2026-11-06');
        $this->order('SO-CITRA-JBG', $this->b1, $this->citra, '2026-11-07');
        $this->order('SO-OLD-BUDI', $this->a1, $this->budi, '2026-10-01');

        // Tugas & visit.
        DailyTask::factory()->onDate('2026-11-05')->create(['outlet_id' => $this->a1->id, 'sales_id' => $this->budi->id]);
        DailyTask::factory()->onDate('2026-11-06')->create(['outlet_id' => $this->b1->id, 'sales_id' => $this->citra->id]);
        Visit::factory()->create(['user_id' => $this->budi->id, 'outlet_id' => $this->a1->id, 'check_in_at' => Carbon::parse('2026-11-05 09:00', 'Asia/Jakarta')]);
        Visit::factory()->create(['user_id' => $this->citra->id, 'outlet_id' => $this->b1->id, 'check_in_at' => Carbon::parse('2026-11-06 09:00', 'Asia/Jakarta')]);

        // Konsinyasi: titip (Lap. Konsinyasi) & lapor terjual sebagian dibayar (Lap. Piutang).
        $this->document('KST-IN-KOTA', ConsignmentDocumentType::Titip, $this->a1, '2026-11-05', 5);
        $this->document('KST-OUT-JBG', ConsignmentDocumentType::Titip, $this->b1, '2026-11-05', 5);
        $this->document('KST-OLD-KOTA', ConsignmentDocumentType::Titip, $this->a1, '2026-10-01', 5);
        $this->document('KSL-IN-KOTA', ConsignmentDocumentType::Lapor, $this->a1, '2026-11-06', 5, 20_000);
        $this->document('KSL-OUT-JBG', ConsignmentDocumentType::Lapor, $this->b1, '2026-11-06', 5, 20_000);

        // Stok gudang & titipan.
        ProductStock::create(['product_id' => $this->kopi->id, 'area_id' => $this->kota->id, 'quantity' => 50]);
        ProductStock::create(['product_id' => $this->kopi->id, 'area_id' => $this->jombang->id, 'quantity' => 70]);
        ConsignmentStock::create(['outlet_id' => $this->a1->id, 'product_id' => $this->kopi->id, 'quantity' => 4, 'unit_price' => 10_000]);
        ConsignmentStock::create(['outlet_id' => $this->b1->id, 'product_id' => $this->kopi->id, 'quantity' => 6, 'unit_price' => 10_000]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function order(string $number, Outlet $outlet, User $by, string $date): void
    {
        $order = Order::create([
            'number' => $number, 'outlet_id' => $outlet->id, 'area_id' => $outlet->area_id, 'created_by' => $by->id,
            'source' => 'manual', 'order_date' => $date, 'status' => 'terverifikasi',
            'subtotal' => 10_000, 'total' => 10_000,
            'verified_by' => $this->asep->id, 'verified_at' => Carbon::parse($date.' 11:00', 'Asia/Jakarta'),
        ]);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $this->kopi->id, 'quantity' => 1, 'unit' => 'Dus',
            'unit_price' => 10_000, 'line_total' => 10_000,
        ]);
    }

    private function document(string $number, ConsignmentDocumentType $type, Outlet $outlet, string $date, int $qty, int $paid = 0): void
    {
        $doc = ConsignmentDocument::create([
            'number' => $number, 'type' => $type, 'outlet_id' => $outlet->id, 'area_id' => $outlet->area_id,
            'created_by' => $this->budi->id, 'document_date' => $date, 'status' => ConsignmentStatus::Tervalidasi,
            'total' => $qty * 10_000,
            'payment_amount' => $type === ConsignmentDocumentType::Lapor ? $paid : null,
            'paid_at' => $type === ConsignmentDocumentType::Lapor ? $date : null,
        ]);
        ConsignmentDocumentItem::create([
            'document_id' => $doc->id, 'product_id' => $this->kopi->id, 'quantity' => $qty,
            'unit_price' => 10_000, 'line_total' => $qty * 10_000,
        ]);
        ++$this->seq;
    }

    /** Semua teks sel di sheet ke-$index dari file .xlsx yang diunduh; file uji langsung dihapus. */
    private function sheetText(TestResponse $response, int $index = 0): string
    {
        $response->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $text = collect(IOFactory::load($path)->getSheet($index)->toArray(null, false, false))
            ->flatten()->filter(fn ($v) => $v !== null)->implode(' | ');
        @unlink($path);

        return $text;
    }

    /** @return array<string, string> data-download-url tombol di kartu laporan, per teks tombol. */
    private function downloadUrls(string $html, string $report): array
    {
        $this->assertMatchesRegularExpression('/data-report="'.$report.'"/', $html);
        $section = explode('data-report="'.$report.'"', $html)[1];
        $section = explode('</section>', $section)[0];
        preg_match_all('/data-download-url="([^"]+)"[^>]*>\s*(?:<svg.*?<\/svg>)?\s*([^<]+?)\s*<\/button>/s', $section, $m);

        return array_combine($m[2], array_map(fn ($u) => html_entity_decode($u), $m[1]));
    }

    private function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        return $q;
    }

    public function test_page_opens_without_filters_and_uses_filter_bar(): void
    {
        $this->actingAs($this->master)->get(route('master.reports.index'))
            ->assertOk()
            ->assertSee('Export Laporan')
            ->assertSee('id="report-filter"', false)
            ->assertSee('action="'.route('master.reports.index').'"', false)
            ->assertSee('aria-controls="report-filter"', false)
            ->assertSee('aria-label="Filter periode dan wilayah"', false)
            ->assertSee('Lap. Order')->assertSee('Lap. Piutang')->assertSee('Lap. Konsinyasi')
            ->assertSee('Lap. Tugas')->assertSee('Lap. Visit')->assertSee('Map Visit')->assertSee('Lap. Stok');
    }

    public function test_download_buttons_carry_filter_parameters(): void
    {
        $html = $this->actingAs($this->master)->get(route('master.reports.index', [
            'dari' => self::DARI, 'sampai' => self::SAMPAI, 'area' => $this->kota->id, 'sales' => $this->budi->id,
        ]))->assertOk()->getContent();

        $base = ['periode' => 'custom', 'dari' => self::DARI, 'sampai' => self::SAMPAI, 'area' => (string) $this->kota->id];

        foreach (['orders', 'receivables', 'consignments', 'tasks', 'visits'] as $report) {
            $urls = $this->downloadUrls($html, $report);
            $this->assertNotEmpty($urls, $report);
            foreach ($urls as $text => $url) {
                $q = $this->query($url);
                $this->assertSame($base, array_intersect_key($q, $base), "$report / $text");
            }
        }

        // Sales -> dibuat_oleh (Order) / petugas (Tugas, Visit).
        foreach ($this->downloadUrls($html, 'orders') as $url) {
            $this->assertSame((string) $this->budi->id, $this->query($url)['dibuat_oleh']);
        }
        foreach (['tasks', 'visits'] as $report) {
            foreach ($this->downloadUrls($html, $report) as $url) {
                $this->assertSame((string) $this->budi->id, $this->query($url)['petugas']);
            }
        }

        // Stok: posisi saat ini, hanya area.
        foreach ($this->downloadUrls($html, 'stocks') as $url) {
            $q = $this->query($url);
            $this->assertSame((string) $this->kota->id, $q['area']);
            $this->assertArrayNotHasKey('dari', $q);
        }

        // Hidden input di form kartu sama dengan parameter tombol (dipakai saat form dikirim).
        $this->assertMatchesRegularExpression('/<input type="hidden" name="periode" value="custom">/', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="dibuat_oleh" value="'.$this->budi->id.'">/', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="petugas" value="'.$this->budi->id.'">/', $html);
    }

    public function test_each_excel_download_matches_source_data(): void
    {
        $this->actingAs($this->master);
        $html = $this->get(route('master.reports.index', [
            'dari' => self::DARI, 'sampai' => self::SAMPAI, 'area' => $this->kota->id, 'sales' => $this->budi->id,
        ]))->assertOk()->getContent();

        // Order: hanya Budi, Kota, dalam periode.
        foreach (['Excel · Per order', 'Excel · Per item'] as $btn) {
            $text = $this->sheetText($this->get($this->downloadUrls($html, 'orders')[$btn]));
            $this->assertStringContainsString('SO-IN-BUDI', $text, $btn);
            foreach (['SO-DEDI-KOTA', 'SO-CITRA-JBG', 'SO-OLD-BUDI'] as $out) {
                $this->assertStringNotContainsString($out, $text, "$btn: $out");
            }
        }

        // Piutang: ringkasan per outlet & detail transaksi, hanya Kota.
        $ar = $this->downloadUrls($html, 'receivables');
        $summary = $this->sheetText($this->get($ar['Excel · Ringkasan per outlet']));
        $this->assertStringContainsString('Toko A1', $summary);
        $this->assertStringNotContainsString('Toko B1', $summary);
        $detail = $this->sheetText($this->get($ar['Excel · Detail transaksi']));
        $this->assertStringContainsString('KSL-IN-KOTA', $detail);
        $this->assertStringNotContainsString('KSL-OUT-JBG', $detail);

        // Konsinyasi: titip Kota dalam periode.
        $cs = $this->sheetText($this->get($this->downloadUrls($html, 'consignments')['Excel']));
        $this->assertStringContainsString('KST-IN-KOTA', $cs);
        $this->assertStringNotContainsString('KST-OUT-JBG', $cs);
        $this->assertStringNotContainsString('KST-OLD-KOTA', $cs);

        // Tugas & Visit & Map Visit: hanya Budi.
        $tasks = $this->sheetText($this->get($this->downloadUrls($html, 'tasks')['Excel']));
        $this->assertStringContainsString('Budi', $tasks);
        $this->assertStringNotContainsString('Citra', $tasks);
        foreach (['Excel · Lap. Visit', 'Excel · Map Visit'] as $btn) {
            $visits = $this->sheetText($this->get($this->downloadUrls($html, 'visits')[$btn]));
            $this->assertStringContainsString('Toko A1', $visits, $btn);
            $this->assertStringNotContainsString('Toko B1', $visits, $btn);
        }

        // Stok gudang (Kota 50, bukan Jombang 70) & titipan (A1, bukan B1).
        $stocks = $this->downloadUrls($html, 'stocks');
        $gudang = $this->sheetText($this->get($stocks['Excel · Stok gudang per area']));
        $this->assertStringContainsString('Kota Mojokerto', $gudang);
        $this->assertStringNotContainsString('Jombang', $gudang);
        $titip = $this->sheetText($this->get($stocks['Excel · Sisa titipan di outlet']));
        $this->assertStringContainsString('Toko A1', $titip);
        $this->assertStringNotContainsString('Toko B1', $titip);
    }

    public function test_every_pdf_download_opens_and_matches_source_data(): void
    {
        // Tangkap view PDF yang dirender supaya isinya bisa dicocokkan (teks di file PDF terkompresi).
        $views = [];
        View::composer('master.reports.pdf.*', function ($view) use (&$views) {
            if ($view->name() !== 'master.reports.pdf.layout') {
                $views[] = $view;
            }
        });

        $this->actingAs($this->master);
        $html = $this->get(route('master.reports.index', ['dari' => self::DARI, 'sampai' => self::SAMPAI, 'area' => $this->kota->id]))->getContent();

        // [kartu, tombol, harus ada, tidak boleh ada]
        $expect = [
            ['orders', 'PDF · Per order', ['SO-IN-BUDI', 'SO-DEDI-KOTA', 'Toko A1', 'Budi', '10.000'], ['SO-CITRA-JBG', 'SO-OLD-BUDI']],
            ['orders', 'PDF · Per item', ['SO-IN-BUDI', 'Kopi Bubuk', '10.000'], ['SO-CITRA-JBG']],
            ['receivables', 'PDF · Ringkasan per outlet', ['Toko A1', 'Kota Mojokerto', '50.000'], ['Toko B1']],
            ['receivables', 'PDF · Detail transaksi', ['KSL-IN-KOTA', 'Toko A1'], ['KSL-OUT-JBG']],
            ['consignments', 'PDF', ['KST-IN-KOTA', 'Toko A1', 'Kopi Bubuk', '50.000'], ['KST-OUT-JBG', 'KST-OLD-KOTA']],
            ['tasks', 'PDF', ['Budi', 'Toko A1', '05/11/2026'], ['Citra', 'Toko B1']],
            ['visits', 'PDF · Lap. Visit', ['Budi', 'Toko A1', '05/11/2026'], ['Citra', 'Toko B1']],
            ['stocks', 'PDF · Stok gudang per area', ['Kota Mojokerto', 'Kopi Bubuk', '>50<'], ['Jombang', '>70<']],
            ['stocks', 'PDF · Sisa titipan di outlet', ['Toko A1', 'Kopi Bubuk', '>4<'], ['Toko B1']],
        ];

        foreach ($expect as [$report, $button, $present, $absent]) {
            $url = $this->downloadUrls($html, $report)[$button];
            $views = [];
            $response = $this->get($url);
            $response->assertOk();
            $this->assertStringStartsWith('%PDF', $response->getContent(), $button);
            $this->assertNotEmpty($views, $button);

            $rendered = preg_replace('/\s+/', ' ', $views[0]->render());
            foreach ($present as $text) {
                $this->assertStringContainsString($text, $rendered, "$report / $button: $text");
            }
            foreach ($absent as $text) {
                $this->assertStringNotContainsString($text, $rendered, "$report / $button: $text");
            }
        }
    }

    public function test_asm_filter_limits_counts_and_downloads_to_asm_areas(): void
    {
        $this->actingAs($this->master);
        $response = $this->get(route('master.reports.index', ['dari' => self::DARI, 'sampai' => self::SAMPAI, 'asm' => $this->asep->id]))
            ->assertOk()
            ->assertSee('2 order terverifikasi'); // Budi + Dedi di Kota; Citra (Jombang) tidak.

        $url = $this->downloadUrls($response->getContent(), 'orders')['Excel · Per order'];
        $this->assertSame((string) $this->asep->id, $this->query($url)['asm']);

        $text = $this->sheetText($this->get($url));
        $this->assertStringContainsString('SO-IN-BUDI', $text);
        $this->assertStringContainsString('SO-DEDI-KOTA', $text);
        $this->assertStringNotContainsString('SO-CITRA-JBG', $text);
    }

    public function test_inconsistent_filters_are_dropped(): void
    {
        // Citra bukan sales di area Kota -> filter sales diabaikan; ASM fiktif & tanggal rusak juga.
        $html = $this->actingAs($this->master)->get(route('master.reports.index', [
            'area' => $this->kota->id, 'sales' => $this->citra->id, 'asm' => 999999, 'dari' => 'rusak',
        ]))->assertOk()->getContent();

        $q = $this->query($this->downloadUrls($html, 'orders')['Excel · Per order']);
        $this->assertArrayNotHasKey('dibuat_oleh', $q);
        $this->assertArrayNotHasKey('asm', $q);
        $this->assertSame('2026-11-01', $q['dari']);
    }

    public function test_page_is_master_only(): void
    {
        $this->actingAs($this->asep)->get(route('master.reports.index'))->assertForbidden();
        $this->actingAs($this->budi)->get(route('master.reports.index'))->assertForbidden();
        $this->actingAs(User::factory()->logistik()->create())->get(route('master.reports.index'))->assertForbidden();
    }
}
