<?php

namespace Tests\Feature\EndToEnd;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\DailyTaskStatus;
use App\Enums\LeaveStatus;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\OutletOrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductApprovalStatus;
use App\Enums\VisitResult;
use App\Enums\VisitStatus;
use App\Exports\OrdersExport;
use App\Exports\ReceivablesExport;
use App\Exports\TasksExport;
use App\Exports\VisitMapExport;
use App\Exports\VisitsExport;
use App\Exports\WarehouseStocksExport;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Attendance;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\DailyTask;
use App\Models\LeaveRequest;
use App\Models\MessageThread;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Models\Visit;
use App\Services\ConsignmentService;
use App\Services\StockRequestService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * UJI ALUR BISNIS END-TO-END — CV. Global Artha Yasa
 *
 * Test ini menjalankan "Alur Proses Bisnis End-to-End Sistem ERP" dari dokumen klien,
 * dari awal sampai akhir, persis seperti pengguna sungguhan memakai aplikasi:
 * setiap langkah dilakukan lewat halaman/form (HTTP), lalu dicek dua hal:
 *   (1) tampilan/respon yang dilihat pengguna (pesan sukses, isi halaman berikutnya), dan
 *   (2) efek di database (status, stok, tagihan, dsb).
 *
 * Pemeran:
 *   - Pak Hendra  : Master (pemilik / kantor pusat)
 *   - Bu Sari     : ASM (Area Sales Manager) area Kota Mojokerto & Sooko
 *   - Lukman      : Logistik (gudang)
 *   - Rina        : Sales (diajukan ASM, disetujui Master)
 *
 * Linimasa (jam WIB / Asia/Jakarta, dibekukan dengan Carbon::setTestNow):
 *   Senin 23 Nov 2026   : persiapan — data dasar, SKU & stok, penugasan, mapping task, pesan
 *   Selasa 24 Nov 2026  : hari kerja lapangan — absen, kunjungan, order, konsinyasi, akhir hari ASM
 *   Rabu 25 Nov 2026    : repeat order (RO), pelunasan sebagian konsinyasi, pemantauan & laporan
 *
 * Tabel approval dokumen klien yang dibuktikan di sini:
 *   Cuti/sakit/izin Sales -> ASM            | Cuti/sakit/izin ASM -> Master
 *   Konsinyasi lunas (Sales/ASM) -> ASM     | Input stok Logistik -> Master
 *   Input SKU Logistik -> Master            | Edit stok Logistik -> Master
 *   Perubahan data outlet ASM/Sales -> Master | Penambahan Sales baru ASM -> Master
 */
class AlurBisnisEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    /** Titik lokasi Toko Sumber Rejeki (outlet A) dan Warung Bu Sri (outlet B). */
    private const LAT_A = -7.4722;

    private const LNG_A = 112.4338;

    private const LAT_B = -7.4801;

    private const LNG_B = 112.4402;

    /** Harga jual per dus. */
    private const HARGA_TEH = 48000;

    private const HARGA_KOPI = 60000;

    // ----- Data yang dipakai bersama antar langkah -----

    private User $master;

    private User $asm;

    private User $logistik;

    private User $sales;

    private Area $kota;

    private Area $sooko;

    private Outlet $tokoA;

    private Outlet $tokoB;

    private Product $teh;

    private Product $kopi;

    private DailyTask $tugasA;

    private DailyTask $tugasB;

    private Visit $kunjunganA;

    private Visit $kunjunganB;

    private Order $orderPertama;

    private ConsignmentDocument $titip;

    private ConsignmentDocument $lapor;

    private ConsignmentDocument $retur;

    private Attendance $absenSales;

    private LeaveRequest $cutiSales;

    private LeaveRequest $cutiAsm;

    protected function setUp(): void
    {
        parent::setUp();

        // Semua file (foto absen, foto kunjungan, nota, lampiran) disimpan di disk palsu.
        foreach (array_unique(['public', 'private', 'local', ConsignmentService::disk()]) as $disk) {
            Storage::fake($disk);
        }

        // Check-in kunjungan wajib di dalam radius outlet (config/visits.php).
        config(['visits.max_distance_meters' => 100, 'visits.max_gps_accuracy_meters' => 100]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    // =========================================================================
    //  TEST UTAMA
    // =========================================================================

    public function test_alur_bisnis_lengkap_sesuai_dokumen_klien(): void
    {
        // --- Senin 23 Nov 2026: persiapan ---
        $this->langkah01MasterMenyiapkanDataDasar();
        $this->langkah02LogistikInputSkuDanStokDenganApprovalMaster();
        $this->langkah03PenugasanRotasiAreaDanMappingTask();
        $this->langkahKomunikasiMasterKirimPesanKeAsmDanSales();

        // --- Selasa 24 Nov 2026: hari kerja lapangan ---
        $this->langkah04aSalesAbsenPagiDanMelihatJadwal();
        $this->langkah04bSalesKunjunganOutletA();
        $this->langkah05SalesTakeOrderSaatKunjungan();
        $this->langkah06aSalesTitipKonsinyasiSaatKunjunganOutletB();
        $this->langkah06bAsmValidasiTitipDanSalesCekStokTitipan();
        $this->langkah06cSalesLaporTerjualDanReturKonsinyasi();
        $this->langkahPengajuanCutiSalesDanAsmSertaPerubahanOutlet();
        $this->langkah04cSalesAbsenSore();
        $this->langkah07AsmAkhirHari();

        // --- Rabu 25 Nov 2026: RO, pelunasan, pemantauan ---
        $this->langkah07bRepeatOrderMengubahStatusOutletMenjadiRo();
        $this->langkah07cPelunasanSebagianKonsinyasiDanSisaPiutang();
        $this->langkah08PemantauanDashboardDanExportLaporan();
    }

    /**
     * Jalur penolakan: pengajuan yang ditolak tidak boleh berefek apa pun
     * (stok tetap, status outlet tetap, pengaju melihat alasan penolakan).
     */
    public function test_jalur_penolakan_tidak_mengubah_stok_maupun_status(): void
    {
        $this->langkah01MasterMenyiapkanDataDasar();
        $this->langkah02LogistikInputSkuDanStokDenganApprovalMaster();
        $this->langkah03PenugasanRotasiAreaDanMappingTask();

        $this->jam('2026-11-24 09:00');

        // ===== PENOLAKAN 1 — Master menolak SKU baru dari Logistik =====
        $this->actingAs($this->logistik)->post(route('logistik.products.store'), [
            'name' => 'Sirup Jeruk', 'category' => 'Minuman', 'unit' => 'dus', 'unit_content' => 12,
            'selling_price' => '75.000', 'min_stock' => 5, 'description' => 'Sirup jeruk 1 liter.',
        ])->assertRedirect();
        $sirup = Product::where('name', 'Sirup Jeruk')->sole();

        $this->actingAs($this->master)->from(route('master.approvals.show', ['product_sku', $sirup->id]))
            ->post(route('master.approvals.reject', ['product_sku', $sirup->id]), ['note' => 'Harga belum sesuai pricelist'])
            ->assertSessionHas('success');

        $this->assertSame(ProductApprovalStatus::Rejected, $sirup->fresh()->approval_status);
        $this->actingAs($this->logistik)->get(route('logistik.products.show', $sirup))
            ->assertOk()->assertSee('Harga belum sesuai pricelist');
        // SKU yang ditolak tidak bisa diberi stok.
        $this->actingAs($this->logistik)->from(route('logistik.stock-inputs.create'))
            ->post(route('logistik.stock-inputs.store'), ['product_id' => $sirup->id, 'area_id' => $this->kota->id, 'quantity' => 10, 'reason' => 'Stok perdana'])
            ->assertSessionHasErrors('product_id');

        // ===== PENOLAKAN 2 — Check-in di luar radius outlet ditolak =====
        $this->actingAs($this->sales)->from(route('sales.visits.check-in', $this->tokoA))
            ->post(route('sales.visits.check-in.store', $this->tokoA), [
                'latitude' => self::LAT_A + 0.002, 'longitude' => self::LNG_A, 'accuracy' => 10, // ±220 m
                'photo' => UploadedFile::fake()->image('toko.jpg', 640, 480),
            ])->assertSessionHasErrors('location');
        $this->assertSame(0, Visit::count());

        // ===== PENOLAKAN 3 — ASM menolak order Sales: stok & status outlet tetap =====
        $this->actingAs($this->sales)->post(route('sales.orders.store', $this->tokoA), ['items' => [$this->teh->id => 4]])
            ->assertSessionHasNoErrors();
        $order = Order::sole();
        $stokSebelum = $this->stokGudang($this->teh, $this->kota);

        $this->actingAs($this->asm)->post(route('asm.order-recap.reject', $order), ['note' => 'Outlet minta tunda minggu depan.'])
            ->assertRedirect(route('asm.order-recap.show', $order))
            ->assertSessionHas('success', "Order {$order->number} ditolak.");

        $this->assertSame(OrderStatus::Ditolak, $order->fresh()->status);
        $this->assertSame($stokSebelum, $this->stokGudang($this->teh, $this->kota));
        $this->assertSame(OutletOrderStatus::BelumOrder, $this->tokoA->fresh()->order_status);
        $this->actingAs($this->sales)->get(route('sales.orders.show', $order))
            ->assertOk()->assertSee('Outlet minta tunda minggu depan.');

        // ===== PENOLAKAN 4 — ASM menolak titip konsinyasi Sales: stok tidak pindah =====
        $this->actingAs($this->sales)->post(route('sales.consignments.titip.store', $this->tokoB), ['items' => [$this->teh->id => 5]])
            ->assertSessionHasNoErrors();
        $titip = ConsignmentDocument::sole();

        $this->actingAs($this->asm)->post(route('asm.sales-consignments.reject', $titip), ['note' => 'Outlet belum tanda tangan surat titip'])
            ->assertRedirect(route('asm.sales-consignments.show', $titip));

        $this->assertSame(ConsignmentStatus::Ditolak, $titip->fresh()->status);
        $this->assertSame($stokSebelum, $this->stokGudang($this->teh, $this->kota));
        $this->assertSame(0, (int) ConsignmentStock::where('outlet_id', $this->tokoB->id)->sum('quantity'));

        // ===== PENOLAKAN 5 — ASM menolak cuti Sales dengan catatan =====
        $this->actingAs($this->sales)->post(route('sales.leaves.store'), [
            'type' => 'izin', 'start_date' => '2026-11-27', 'end_date' => '2026-11-27', 'reason' => 'Mengurus surat kendaraan',
        ])->assertSessionHasNoErrors();
        $izin = LeaveRequest::where('user_id', $this->sales->id)->sole();

        $this->actingAs($this->asm)->post(route('asm.sales-leaves.reject', $izin), ['note' => 'Bentrok jadwal kunjungan'])->assertRedirect();

        $this->assertSame(LeaveStatus::Rejected, $izin->fresh()->status);
        $this->actingAs($this->sales)->get(route('sales.leaves.show', $izin))->assertOk()->assertSee('Bentrok jadwal kunjungan');

        // ===== PENOLAKAN 6 — Kasir: pembayaran konsinyasi tanpa Nota Lunas ditolak =====
        $this->actingAs($this->asm)->from(route('asm.kasir.show', ['type' => 'konsinyasi', 'id' => $this->tokoB->id]))
            ->post(route('asm.kasir.pay-consignment', $this->tokoB->id), [
                'paid_at' => '2026-11-24', 'method' => 'tunai', 'amount' => 10000,
            ])->assertSessionHasErrors('proof');
        $this->assertSame(0, ConsignmentPayment::count());
    }

    // =========================================================================
    //  LANGKAH-LANGKAH ALUR BISNIS
    // =========================================================================

    // ===== LANGKAH 1 — Master: menyiapkan data dasar (area, akun ASM & Logistik, outlet) =====
    private function langkah01MasterMenyiapkanDataDasar(): void
    {
        $this->jam('2026-11-23 08:00'); // Senin pagi

        // Akun Master pertama dibuat saat instalasi (tidak ada form untuk ini).
        $this->master = User::factory()->master()->create(['name' => 'Pak Hendra', 'username' => 'master']);

        // 1a. Master membuat dua area kerja.
        foreach (['Kota Mojokerto', 'Sooko'] as $nama) {
            $this->actingAs($this->master)->post(route('master.areas.store'), ['name' => $nama, 'is_active' => '1'])
                ->assertRedirect(route('master.areas.index'))
                ->assertSessionHas('success', "Area {$nama} berhasil ditambahkan.");
        }
        $this->kota = Area::where('name', 'Kota Mojokerto')->sole();
        $this->sooko = Area::where('name', 'Sooko')->sole();
        $this->actingAs($this->master)->get(route('master.areas.index'))->assertOk()->assertSee('Kota Mojokerto')->assertSee('Sooko');

        // 1b. Master membuat akun ASM dan akun Logistik (langsung disetujui, karena dibuat Master).
        $this->actingAs($this->master)->post(route('master.users.store'), $this->dataPengguna([
            'name' => 'Sari Wulandari', 'username' => 'asm.sari', 'role' => 'asm', 'nik' => '3516014403900001', 'area_id' => '',
        ]))->assertRedirect(route('master.users.index'))->assertSessionHas('success', 'Pengguna asm.sari berhasil ditambahkan.');

        $this->actingAs($this->master)->post(route('master.users.store'), $this->dataPengguna([
            'name' => 'Lukman Gudang', 'username' => 'logistik.lukman', 'role' => 'logistik', 'nik' => '3516014403900002', 'area_id' => '',
        ]))->assertRedirect(route('master.users.index'))->assertSessionHas('success', 'Pengguna logistik.lukman berhasil ditambahkan.');

        $this->asm = User::where('username', 'asm.sari')->sole();
        $this->logistik = User::where('username', 'logistik.lukman')->sole();
        $this->assertSame([User::ROLE_ASM, 'approved'], [$this->asm->role, $this->asm->approval_status]);
        $this->assertSame(['logistik', 'approved'], [$this->logistik->role, $this->logistik->approval_status]);
        $this->actingAs($this->master)->get(route('master.users.index'))->assertOk()->assertSee('Sari Wulandari')->assertSee('Lukman Gudang');

        // Akun baru bisa login dengan username & password yang dibuat Master.
        auth()->logout();
        $this->post('/login', ['username' => 'asm.sari', 'password' => 'rahasia123'])->assertRedirect(route('asm.dashboard', absolute: false));
        $this->post(route('logout'));

        // 1c. Master mendaftarkan dua outlet (dengan titik lokasi untuk check-in GPS).
        $this->actingAs($this->master)->post(route('master.outlets.store'), $this->dataOutlet([
            'name' => 'Toko Sumber Rejeki', 'owner_name' => 'Hartono', 'latitude' => (string) self::LAT_A, 'longitude' => (string) self::LNG_A,
        ]))->assertRedirect(route('master.outlets.index'))
            ->assertSessionHas('success', 'Outlet Toko Sumber Rejeki (OUT-0001) berhasil ditambahkan.');

        $this->actingAs($this->master)->post(route('master.outlets.store'), $this->dataOutlet([
            'name' => 'Warung Bu Sri', 'owner_name' => 'Sri Wahyuni', 'type' => 'warung', 'latitude' => (string) self::LAT_B, 'longitude' => (string) self::LNG_B,
        ]))->assertRedirect(route('master.outlets.index'))
            ->assertSessionHas('success', 'Outlet Warung Bu Sri (OUT-0002) berhasil ditambahkan.');

        $this->tokoA = Outlet::where('name', 'Toko Sumber Rejeki')->sole();
        $this->tokoB = Outlet::where('name', 'Warung Bu Sri')->sole();
        $this->assertSame($this->kota->id, $this->tokoA->area_id);
        $this->assertSame(OutletOrderStatus::BelumOrder, $this->tokoA->order_status);
        $this->actingAs($this->master)->get(route('master.outlets.index'))->assertOk()
            ->assertSee('Toko Sumber Rejeki')->assertSee('Warung Bu Sri');
    }

    // ===== LANGKAH 2 — Logistik: input SKU & stok per area, semuanya lewat approval Master =====
    private function langkah02LogistikInputSkuDanStokDenganApprovalMaster(): void
    {
        $this->jam('2026-11-23 09:00');

        // 2a. Logistik mengajukan dua SKU baru -> status "menunggu" sampai Master menyetujui.
        $this->actingAs($this->logistik)->get(route('logistik.products.create'))->assertOk()->assertSee('Ajukan SKU Baru');
        foreach ([['Teh Melati Botol', self::HARGA_TEH], ['Kopi Susu Botol', self::HARGA_KOPI]] as [$nama, $harga]) {
            $this->actingAs($this->logistik)->post(route('logistik.products.store'), [
                'name' => $nama, 'category' => 'Minuman', 'unit' => 'dus', 'unit_content' => 12,
                'selling_price' => number_format($harga, 0, ',', '.'), 'min_stock' => 5, 'description' => "{$nama} isi 12.",
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->teh = Product::where('name', 'Teh Melati Botol')->sole();
        $this->kopi = Product::where('name', 'Kopi Susu Botol')->sole();
        $this->assertSame(ProductApprovalStatus::Pending, $this->teh->approval_status);
        $this->assertSame(self::HARGA_TEH, $this->teh->selling_price);

        // 2b. Master melihat SKU di kotak masuk Approval lalu menyetujui keduanya.
        $this->actingAs($this->master)->get(route('master.approvals.index'))->assertOk()
            ->assertSee('Teh Melati Botol')->assertSee('Kopi Susu Botol');
        $this->setujuiOlehMaster('product_sku', $this->teh->id);
        $this->setujuiOlehMaster('product_sku', $this->kopi->id);
        $this->assertSame(ProductApprovalStatus::Approved, $this->teh->fresh()->approval_status);
        $this->assertSame(ProductApprovalStatus::Approved, $this->kopi->fresh()->approval_status);

        // 2c. Logistik mengajukan input stok per area (stok belum bertambah sebelum disetujui).
        $inputStok = [
            [$this->teh, $this->kota, 100, 'Kiriman pabrik SJ-001'],
            [$this->kopi, $this->kota, 50, 'Kiriman pabrik SJ-002'],
            [$this->teh, $this->sooko, 30, 'Kiriman pabrik SJ-003'],
        ];
        foreach ($inputStok as [$produk, $area, $jumlah, $alasan]) {
            $this->actingAs($this->logistik)->post(route('logistik.stock-inputs.store'), [
                'product_id' => $produk->id, 'area_id' => $area->id, 'quantity' => $jumlah, 'reason' => $alasan,
                'attachment' => UploadedFile::fake()->create('surat-jalan.pdf', 100, 'application/pdf'),
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(3, StockRequest::count());
        $this->assertSame(0, $this->stokGudang($this->teh, $this->kota), 'Stok belum bertambah sebelum approval Master.');

        // 2d. Master menyetujui input stok -> stok gudang per area bertambah.
        foreach (StockRequest::orderBy('id')->get() as $pengajuan) {
            $this->setujuiOlehMaster('stock_input', $pengajuan->id);
        }
        $this->assertSame(100, $this->stokGudang($this->teh, $this->kota));
        $this->assertSame(50, $this->stokGudang($this->kopi, $this->kota));
        $this->assertSame(30, $this->stokGudang($this->teh, $this->sooko));

        // 2e. Stock opname: Logistik mengajukan EDIT stok Kopi Kota 50 -> 48 (2 dus rusak), Master menyetujui.
        $this->actingAs($this->logistik)->post(route('logistik.stock-edits.store'), [
            'product_id' => $this->kopi->id, 'area_id' => $this->kota->id, 'quantity' => 48, 'reason' => 'Stock opname: 2 dus rusak',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $edit = StockRequest::latest('id')->first();
        $this->assertSame(50, $this->stokGudang($this->kopi, $this->kota), 'Edit stok menunggu approval.');
        $this->setujuiOlehMaster('stock_edit', $edit->id);
        $this->assertSame(48, $this->stokGudang($this->kopi, $this->kota));

        // 2f. Logistik melihat stok per area dan riwayat approval-nya.
        $this->actingAs($this->logistik)->get(route('logistik.stocks.index', ['area' => $this->kota->id]))->assertOk()
            ->assertSee('Teh Melati Botol')->assertSee('Kopi Susu Botol');
        $this->actingAs($this->logistik)->get(route('logistik.approval-history.index'))->assertOk()
            ->assertSee('Disetujui')->assertSee('Teh Melati Botol');
    }

    // ===== LANGKAH 3 — Penugasan: Master rotasi area ASM; ASM tambah Sales (approval Master), rotasi Sales, Mapping Task =====
    private function langkah03PenugasanRotasiAreaDanMappingTask(): void
    {
        $this->jam('2026-11-23 10:00');

        // 3a. Master merotasi ASM ke area Kota Mojokerto & Sooko mulai hari ini.
        foreach ([$this->kota, $this->sooko] as $area) {
            $this->actingAs($this->master)->post(route('master.asm-rotations.store'), [
                'asm_id' => $this->asm->id, 'area_id' => $area->id, 'start_date' => '2026-11-23', 'end_date' => '', 'notes' => 'Penugasan awal',
            ])->assertRedirect(route('master.asm-rotations.index'))
                ->assertSessionHas('success', "Rotasi Sari Wulandari di area {$area->name} berhasil disimpan.");
        }
        $this->assertSame(2, AsmAreaRotation::where('asm_id', $this->asm->id)->whereNull('end_date')->count());

        // 3b. ASM mengajukan akun Sales baru (home area Sooko) -> menunggu approval Master, belum bisa login.
        $this->actingAs($this->asm)->get(route('asm.sales-accounts.create'))->assertOk()->assertSee('Data kepegawaian');
        $this->actingAs($this->asm)->post(route('asm.sales-accounts.store'), [
            'name' => 'Rina Kartika', 'username' => 'sales.rina', 'password' => 'password123', 'password_confirmation' => 'password123',
            'nickname' => 'Rina', 'nik' => '3516014403950001', 'email' => 'rina@contoh.test', 'phone' => '081234567890',
            'position' => '', 'area_id' => $this->sooko->id, 'joined_at' => '2026-11-23', 'bni_account_number' => '0291847561',
        ])->assertSessionHas('success', 'Akun sales.rina diajukan. Menunggu persetujuan Master.');

        $this->sales = User::where('username', 'sales.rina')->sole();
        $this->assertSame([User::ROLE_SALES, User::APPROVAL_PENDING, $this->asm->id], [$this->sales->role, $this->sales->approval_status, $this->sales->asm_id]);
        auth()->logout();
        $this->post('/login', ['username' => 'sales.rina', 'password' => 'password123'])->assertSessionHasErrors('username');

        // 3c. Master menyetujui Sales baru -> Sales bisa login.
        $this->actingAs($this->master)->get(route('master.approvals.show', ['sales_account', $this->sales->id]))->assertOk()->assertSee('Rina Kartika');
        $this->setujuiOlehMaster('sales_account', $this->sales->id);
        $this->sales->refresh();
        $this->assertSame(User::APPROVAL_APPROVED, $this->sales->approval_status);
        auth()->logout();
        $this->post('/login', ['username' => 'sales.rina', 'password' => 'password123'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('logout'));

        // 3d. ASM merotasi Sales ke area Kota Mojokerto (tempat kedua outlet berada).
        $this->actingAs($this->asm)->post(route('asm.sales-rotations.store'), [
            'sales_id' => $this->sales->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-23', 'end_date' => '', 'notes' => 'Fokus area kota',
        ])->assertRedirect(route('asm.sales-rotations.index'))
            ->assertSessionHas('success', 'Rotasi Rina Kartika di area Kota Mojokerto berhasil disimpan.');
        $this->assertDatabaseHas('sales_area_rotations', ['sales_id' => $this->sales->id, 'area_id' => $this->kota->id, 'end_date' => null]);

        // 3e. ASM membuat Mapping Task: tugas kunjungan Rina untuk Selasa 24 Nov (urutan A lalu B).
        $this->actingAs($this->asm)->post(route('asm.mapping-tasks.store'), [
            'task_date' => '2026-11-24', 'sales_id' => $this->sales->id,
            'outlet_ids' => [$this->tokoA->id, $this->tokoB->id], 'notes' => 'Tawarkan teh & kopi, titip ke warung',
        ])->assertRedirect(route('asm.mapping-tasks.index', ['date' => '2026-11-24']))
            ->assertSessionHas('success', '2 task dibuat, 0 dilewati (sudah ada).');

        $this->tugasA = DailyTask::where('outlet_id', $this->tokoA->id)->sole();
        $this->tugasB = DailyTask::where('outlet_id', $this->tokoB->id)->sole();
        $this->assertSame([1, 2], [$this->tugasA->sequence, $this->tugasB->sequence]);
        $this->assertSame(DailyTaskStatus::Dijadwalkan, $this->tugasA->status);
        $this->actingAs($this->asm)->get(route('asm.mapping-tasks.index', ['date' => '2026-11-24']))->assertOk()
            ->assertSee('Toko Sumber Rejeki')->assertSee('Warung Bu Sri');
    }

    // ===== KOMUNIKASI — Master mengirim pesan ke ASM dan ke Sales; keduanya membaca & membalas =====
    private function langkahKomunikasiMasterKirimPesanKeAsmDanSales(): void
    {
        $this->jam('2026-11-23 15:00');

        // Ke ASM.
        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->asm->id, 'category' => 'lainnya', 'subject' => 'Target minggu ini',
            'body' => 'Mohon kawal kunjungan Rina besok.',
        ])->assertRedirect()->assertSessionHas('success', 'Pesan terkirim.');
        $keAsm = MessageThread::where('subject', 'Target minggu ini')->sole();

        $this->actingAs($this->asm)->getJson(route('asm.messages.unread-count'))->assertJson(['count' => 1]);
        $this->actingAs($this->asm)->get(route('asm.messages.show', $keAsm))->assertOk()->assertSee('Mohon kawal kunjungan Rina besok.');
        $this->actingAs($this->asm)->getJson(route('asm.messages.unread-count'))->assertJson(['count' => 0]);
        $this->actingAs($this->asm)->post(route('asm.messages.reply', $keAsm), ['body' => 'Siap Pak, sudah saya jadwalkan.'])
            ->assertRedirect(route('asm.messages.show', $keAsm).'#pesan-terbaru');

        // Ke Sales.
        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->sales->id, 'category' => 'lainnya', 'subject' => 'Semangat hari pertama',
            'body' => 'Fokus dapatkan NOO di Toko Sumber Rejeki ya.',
        ])->assertRedirect()->assertSessionHas('success', 'Pesan terkirim.');
        $keSales = MessageThread::where('subject', 'Semangat hari pertama')->sole();

        $this->actingAs($this->sales)->getJson(route('sales.messages.unread-count'))->assertJson(['count' => 1]);
        $this->actingAs($this->sales)->get(route('sales.messages.show', $keSales))->assertOk()->assertSee('Fokus dapatkan NOO di Toko Sumber Rejeki ya.');
        $this->actingAs($this->sales)->post(route('sales.messages.reply', $keSales), ['body' => 'Siap, Pak!'])->assertRedirect();

        // Master melihat kedua balasan.
        $this->actingAs($this->master)->get(route('master.messages.show', $keAsm))->assertOk()->assertSee('Siap Pak, sudah saya jadwalkan.');
        $this->actingAs($this->master)->get(route('master.messages.show', $keSales))->assertOk()->assertSee('Siap, Pak!');
        $this->assertSame(2, $keAsm->messages()->count());
        $this->assertSame(2, $keSales->messages()->count());
    }

    // ===== LANGKAH 4a — Sales: absen pagi (foto + lokasi), lihat Jadwal Area & daftar tugas =====
    private function langkah04aSalesAbsenPagiDanMelihatJadwal(): void
    {
        $this->jam('2026-11-24 07:45'); // Selasa, sebelum jam masuk 08:00 -> tepat waktu

        $this->actingAs($this->sales)->get(route('sales.attendance.index'))->assertOk()->assertSee('Absen Datang')->assertSee("openPhotoDialog(\$el, 'in')");
        $this->actingAs($this->sales)->post(route('sales.attendance.check-in'), [
            'photo' => UploadedFile::fake()->image('selfie-pagi.jpg'), 'latitude' => -7.4700, 'longitude' => 112.4300,
        ])->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('success', fn ($pesan) => str_contains($pesan, 'Absen pagi berhasil') && str_contains($pesan, 'tepat waktu'));

        $this->absenSales = Attendance::where('user_id', $this->sales->id)->sole();
        $this->assertSame('2026-11-24', $this->absenSales->date->toDateString());
        $this->assertSame($this->kota->id, $this->absenSales->area_id, 'Absen tercatat di area rotasi hari ini (Kota), bukan home area.');
        $this->assertSame(['tepat_waktu', 0], [$this->absenSales->check_in_status, (int) $this->absenSales->late_minutes]);
        Storage::disk('public')->assertExists($this->absenSales->check_in_photo_path);

        // Jadwal Area dan daftar tugas hari ini (urutan sesuai Mapping Task ASM).
        $this->jam('2026-11-24 08:00');
        $this->actingAs($this->sales)->get(route('sales.schedules.index'))->assertOk()
            ->assertSee('Jadwal Area')->assertSeeInOrder(['Toko Sumber Rejeki', 'Warung Bu Sri']);
        $this->actingAs($this->sales)->get(route('sales.tasks.index'))->assertOk()
            ->assertSeeInOrder(['Toko Sumber Rejeki', 'Warung Bu Sri'])
            ->assertSee('0/2 selesai')
            ->assertSee(route('sales.visits.check-in', $this->tokoA->id), false);
    }

    // ===== LANGKAH 4b — Sales: check-in di outlet A dengan GPS + foto (di dalam radius) =====
    private function langkah04bSalesKunjunganOutletA(): void
    {
        $this->jam('2026-11-24 09:00');

        $this->actingAs($this->sales)->get(route('sales.visits.check-in', $this->tokoA))->assertOk()
            ->assertSee('Ambil Foto Toko')->assertSee('Task hari ini, urutan 1');

        $this->actingAs($this->sales)->from(route('sales.visits.check-in', $this->tokoA))
            ->post(route('sales.visits.check-in.store', $this->tokoA), [
                'latitude' => self::LAT_A + 0.0003, 'longitude' => self::LNG_A, 'accuracy' => 12, // ±33 m dari titik outlet
                'photo' => UploadedFile::fake()->image('toko-a.jpg', 640, 480),
            ])->assertRedirect(route('sales.visits.index'))->assertSessionHas('success');

        $this->kunjunganA = Visit::where('outlet_id', $this->tokoA->id)->sole();
        $this->assertSame(VisitStatus::Berjalan, $this->kunjunganA->status);
        $this->assertSame($this->tugasA->id, $this->kunjunganA->daily_task_id);
        $this->assertSame(DailyTaskStatus::Berjalan, $this->tugasA->fresh()->status);
        Storage::disk('local')->assertExists($this->kunjunganA->check_in_photo_path);

        $this->actingAs($this->sales)->get(route('sales.visits.index'))->assertOk()->assertSee('Kunjungan berjalan');
    }

    // ===== LANGKAH 5 — Sales: take order saat kunjungan (checklist SKU), lalu laporan hasil kunjungan =====
    private function langkah05SalesTakeOrderSaatKunjungan(): void
    {
        $this->jam('2026-11-24 09:15');

        // Tombol "Take Order" di kunjungan membuka form order outlet ini.
        $this->actingAs($this->sales)->get(route('sales.visits.take-order', $this->kunjunganA))
            ->assertRedirect(route('sales.orders.create.form', ['outlet' => $this->tokoA->id, 'visit' => $this->kunjunganA->id]));
        $this->actingAs($this->sales)->get(route('sales.orders.create.form', ['outlet' => $this->tokoA->id, 'visit' => $this->kunjunganA->id]))
            ->assertOk()->assertSee('Teh Melati Botol', false)->assertSee('Kopi Susu Botol', false)->assertSee('menunggu verifikasi ASM');

        // Checklist SKU: 5 dus teh + 2 dus kopi.
        $this->actingAs($this->sales)->post(route('sales.orders.store', $this->tokoA), [
            'items' => [$this->teh->id => 5, $this->kopi->id => 2], 'visit_id' => $this->kunjunganA->id, 'notes' => 'Kirim sore',
        ])->assertSessionHas('success', 'Order SO-20261124-0001 berhasil dibuat dan menunggu verifikasi ASM.');

        $this->orderPertama = Order::sole();
        $this->assertSame(OrderStatus::MenungguVerifikasi, $this->orderPertama->status);
        $this->assertSame([OrderSource::Kunjungan, $this->kunjunganA->id], [$this->orderPertama->source, $this->orderPertama->visit_id]);
        $this->assertSame(5 * self::HARGA_TEH + 2 * self::HARGA_KOPI, $this->orderPertama->total); // Rp 360.000
        $this->assertSame(VisitResult::AdaOrder, $this->kunjunganA->fresh()->result);
        $this->assertSame(100, $this->stokGudang($this->teh, $this->kota), 'Stok belum terpotong sebelum verifikasi ASM.');
        $this->assertSame(OutletOrderStatus::BelumOrder, $this->tokoA->fresh()->order_status);

        // Laporan hasil kunjungan + foto rak -> kunjungan & task selesai.
        $this->jam('2026-11-24 09:30');
        $this->actingAs($this->sales)->get(route('sales.visits.report', $this->kunjunganA))->assertOk()->assertSee('Hasil kunjungan');
        $this->actingAs($this->sales)->post(route('sales.visits.finish', $this->kunjunganA), [
            'result' => 'ada_order', 'notes' => 'Pemilik tertarik produk kopi.', 'latitude' => self::LAT_A, 'longitude' => self::LNG_A,
            'photos' => [UploadedFile::fake()->image('rak-a.jpg')],
        ])->assertRedirect(route('sales.visits.index'))->assertSessionHas('success');

        $this->assertSame(VisitStatus::Selesai, $this->kunjunganA->fresh()->status);
        $this->assertSame('30 menit', $this->kunjunganA->fresh()->duration_label);
        $this->assertSame(DailyTaskStatus::Selesai, $this->tugasA->fresh()->status);
        $this->actingAs($this->sales)->get(route('sales.visits.show', $this->kunjunganA))->assertOk()->assertSee('Pemilik tertarik produk kopi.');
        $this->actingAs($this->sales)->get(route('sales.orders.index'))->assertOk()->assertSee('SO-20261124-0001')->assertSee('Rp 360.000');
    }

    // ===== LANGKAH 6a — Sales: kunjungan outlet B dan titip barang konsinyasi (menunggu validasi ASM) =====
    private function langkah06aSalesTitipKonsinyasiSaatKunjunganOutletB(): void
    {
        $this->jam('2026-11-24 10:00');

        $this->actingAs($this->sales)->from(route('sales.visits.check-in', $this->tokoB))
            ->post(route('sales.visits.check-in.store', $this->tokoB), [
                'latitude' => self::LAT_B, 'longitude' => self::LNG_B + 0.0002, 'accuracy' => 8,
                'photo' => UploadedFile::fake()->image('toko-b.jpg', 640, 480),
            ])->assertRedirect(route('sales.visits.index'))->assertSessionHas('success');
        $this->kunjunganB = Visit::where('outlet_id', $this->tokoB->id)->sole();

        // Menu konsinyasi di kunjungan -> Titip Barang.
        $this->actingAs($this->sales)->get(route('sales.visits.consignment', $this->kunjunganB))->assertOk()
            ->assertSee('Titip Barang')->assertSee('Lapor Terjual')->assertSee('Retur');
        $this->actingAs($this->sales)->get(route('sales.visits.titip', $this->kunjunganB))
            ->assertRedirect(route('sales.consignments.titip.create.form', ['outlet' => $this->tokoB->id, 'visit' => $this->kunjunganB->id]));

        $this->actingAs($this->sales)->from(route('sales.consignments.titip.create.form', $this->tokoB))
            ->post(route('sales.consignments.titip.store', $this->tokoB), [
                'items' => [$this->teh->id => 10], 'visit_id' => $this->kunjunganB->id, 'notes' => 'Titip perdana',
            ])->assertSessionHasNoErrors();

        $this->titip = ConsignmentDocument::sole();
        $this->assertSame(ConsignmentDocumentType::Titip, $this->titip->type);
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $this->titip->status);
        $this->assertSame($this->kunjunganB->id, $this->titip->visit_id);
        $this->assertSame(100, $this->stokGudang($this->teh, $this->kota), 'Stok belum pindah sebelum ASM memvalidasi.');

        $this->jam('2026-11-24 10:20');
        $this->actingAs($this->sales)->post(route('sales.visits.finish', $this->kunjunganB), [
            'result' => 'tidak_order', 'notes' => 'Titip 10 dus teh, belum order putus.',
        ])->assertRedirect(route('sales.visits.index'));
        $this->assertSame(DailyTaskStatus::Selesai, $this->tugasB->fresh()->status);

        // Riwayat tugas Sales: dua task selesai.
        $this->actingAs($this->sales)->get(route('sales.tasks.index'))->assertOk()->assertSee('2/2 selesai');
        $riwayat = $this->actingAs($this->sales)->get(route('sales.task-history.index'))->assertOk();
        $this->assertSame(2, $riwayat->viewData('total'));
    }

    // ===== LANGKAH 6b — ASM: validasi titip Sales (approval ASM); Sales cek stok titipan di outlet =====
    private function langkah06bAsmValidasiTitipDanSalesCekStokTitipan(): void
    {
        $this->jam('2026-11-24 11:00');

        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'titip']))->assertOk()->assertSee($this->titip->number);
        $this->actingAs($this->asm)->post(route('asm.sales-consignments.validate', ['document' => $this->titip->id, 'from' => 'approval']))
            ->assertRedirect(route('asm.approval.index'));

        $this->assertSame(ConsignmentStatus::Tervalidasi, $this->titip->fresh()->status);
        $this->assertSame(90, $this->stokGudang($this->teh, $this->kota), 'Stok gudang Kota berkurang 10 setelah titip divalidasi.');
        $this->assertSame(10, $this->stokTitipan($this->tokoB, $this->teh));

        $this->actingAs($this->sales)->get(route('sales.consignments.stock'))->assertOk()->assertSee('Warung Bu Sri', false);
        $this->actingAs($this->sales)->get(route('sales.consignments.stock.show', $this->tokoB))->assertOk()
            ->assertSee('Teh Melati Botol', false)->assertSee($this->titip->number);
    }

    // ===== LANGKAH 6c — Sales: lapor terjual (dengan Nota Lunas untuk yang dibayar) dan retur =====
    private function langkah06cSalesLaporTerjualDanReturKonsinyasi(): void
    {
        $this->jam('2026-11-24 13:00');

        // Warung melaporkan 4 dus terjual (Rp 192.000) dan membayar 2 dus (Rp 96.000) dengan nota lunas.
        $this->actingAs($this->sales)->get(route('sales.consignments.report.create.form', $this->tokoB))->assertOk()->assertSee('Lapor Terjual');
        $this->actingAs($this->sales)->from(route('sales.consignments.report.create.form', $this->tokoB))
            ->post(route('sales.consignments.report.store', $this->tokoB), [
                'items' => [$this->teh->id => 4],
                'payment_amount' => 2 * self::HARGA_TEH, 'paid_at' => '2026-11-24',
                'payment_proof' => UploadedFile::fake()->image('nota-lunas.jpg'),
            ])->assertSessionHasNoErrors();

        $this->lapor = ConsignmentDocument::where('type', ConsignmentDocumentType::Lapor->value)->sole();
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $this->lapor->status);
        $this->assertSame(4 * self::HARGA_TEH, $this->lapor->total);
        $this->assertSame(2 * self::HARGA_TEH, (int) $this->lapor->payment_amount);
        Storage::disk(ConsignmentService::disk())->assertExists($this->lapor->payment_proof_path);

        // Retur 1 dus (kondisi baik) karena kemasan penyok.
        $this->actingAs($this->sales)->from(route('sales.consignments.return.create.form', $this->tokoB))
            ->post(route('sales.consignments.return.store', $this->tokoB), [
                'items' => [$this->teh->id => ['qty' => 1, 'condition' => 'baik']], 'reason' => 'Kemasan penyok',
            ])->assertSessionHasNoErrors();
        $this->retur = ConsignmentDocument::where('type', ConsignmentDocumentType::Retur->value)->sole();
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $this->retur->status);

        // Belum ada efek sebelum ASM memutuskan.
        $this->assertSame(10, $this->stokTitipan($this->tokoB, $this->teh));
        $this->assertSame(0, ConsignmentPayment::count());
    }

    // ===== PENGAJUAN — Cuti Sales (-> ASM), Cuti ASM (-> Master), perubahan data outlet oleh Sales (-> Master) =====
    private function langkahPengajuanCutiSalesDanAsmSertaPerubahanOutlet(): void
    {
        $this->jam('2026-11-24 14:00');

        // Sales mengajukan cuti 30 Nov – 1 Des.
        $this->actingAs($this->sales)->post(route('sales.leaves.store'), [
            'type' => 'cuti', 'start_date' => '2026-11-30', 'end_date' => '2026-12-01', 'reason' => 'Acara pernikahan saudara',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->cutiSales = LeaveRequest::where('user_id', $this->sales->id)->sole();
        $this->assertSame(LeaveStatus::Pending, $this->cutiSales->status);
        $this->actingAs($this->sales)->get(route('sales.leaves.show', $this->cutiSales))->assertOk()->assertSee('Menunggu');

        // ASM mengajukan cuti 7–8 Des -> approval Master.
        $this->actingAs($this->asm)->post(route('asm.pengajuan.store'), [
            'type' => 'cuti', 'start_date' => '2026-12-07', 'end_date' => '2026-12-08', 'reason' => 'Liburan keluarga',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->cutiAsm = LeaveRequest::where('user_id', $this->asm->id)->sole();

        $this->actingAs($this->master)->get(route('master.approvals.index'))->assertOk()->assertSee('Sari Wulandari');
        $this->setujuiOlehMaster('asm_leave', $this->cutiAsm->id);
        $this->assertSame(LeaveStatus::Approved, $this->cutiAsm->fresh()->status);
        $this->assertSame($this->master->id, $this->cutiAsm->fresh()->approver_id);

        // Sales mengajukan perubahan nomor telepon outlet A -> approval Master, data belum berubah dulu.
        $data = [
            'name' => $this->tokoA->name, 'type' => $this->tokoA->type->value, 'owner_name' => $this->tokoA->owner_name,
            'phone' => '082233445566', 'address' => $this->tokoA->address,
            'latitude' => $this->tokoA->latitude, 'longitude' => $this->tokoA->longitude, 'reason' => 'Nomor pemilik ganti',
        ];
        $this->actingAs($this->sales)->post(route('sales.outlets.change-request.store', $this->tokoA), $data)
            ->assertRedirect(route('sales.outlets.show', $this->tokoA));
        $perubahan = OutletChangeRequest::sole();
        $this->assertSame(['phone'], array_keys($perubahan->changes));
        $this->assertNotSame('082233445566', $this->tokoA->fresh()->phone);
        $this->actingAs($this->sales)->get(route('sales.outlets.show', $this->tokoA))->assertSee('Perubahan data sedang menunggu approval Master.');

        $this->setujuiOlehMaster('outlet_change', $perubahan->id);
        $this->assertSame('082233445566', $this->tokoA->fresh()->phone);
    }

    // ===== LANGKAH 4c — Sales: absen sore =====
    private function langkah04cSalesAbsenSore(): void
    {
        $this->jam('2026-11-24 17:00');

        $this->actingAs($this->sales)->post(route('sales.attendance.check-out'), [
            'photo' => UploadedFile::fake()->image('selfie-sore.jpg'), 'latitude' => -7.4700, 'longitude' => 112.4300,
        ])->assertRedirect(route('sales.attendance.index'))
            ->assertSessionHas('success', fn ($pesan) => str_contains($pesan, 'Absen sore berhasil'));

        $this->absenSales->refresh();
        $this->assertNotNull($this->absenSales->check_out_at);
        Storage::disk('public')->assertExists($this->absenSales->check_out_photo_path);
    }

    // ===== LANGKAH 7 — ASM akhir hari: Rekap Order, verifikasi (stok terpotong), Kasir, validasi konsinyasi, approval ijin & absen =====
    private function langkah07AsmAkhirHari(): void
    {
        $this->jam('2026-11-24 17:15');

        // Kotak masuk Approval ASM berisi semua yang menunggu dari Sales.
        $this->actingAs($this->asm)->get(route('asm.approval.index'))->assertOk()
            ->assertSee('SO-20261124-0001')
            ->assertSee($this->lapor->number)
            ->assertSee($this->retur->number)
            ->assertSee('Cuti / Sakit / Izin')
            ->assertSee('Rina Kartika');

        // 7a. Rekap Order -> verifikasi order Sales: stok gudang terpotong, outlet menjadi NOO.
        $this->actingAs($this->asm)->get(route('asm.order-recap.index'))->assertOk()->assertSee('SO-20261124-0001');
        $this->actingAs($this->asm)->post(route('asm.order-recap.verify', $this->orderPertama))
            ->assertRedirect(route('asm.order-recap.show', $this->orderPertama))
            ->assertSessionHas('success', 'Order SO-20261124-0001 berhasil divalidasi. Stok sudah dikurangi.');

        $this->orderPertama->refresh();
        $this->assertSame(OrderStatus::Terverifikasi, $this->orderPertama->status);
        $this->assertSame($this->asm->id, $this->orderPertama->verified_by);
        $this->assertSame(85, $this->stokGudang($this->teh, $this->kota));  // 90 - 5
        $this->assertSame(46, $this->stokGudang($this->kopi, $this->kota)); // 48 - 2
        $this->assertSame(OutletOrderStatus::Noo, $this->tokoA->fresh()->order_status, 'Order pertama outlet = NOO.');

        // 7b. Kasir: outlet A membayar lunas via transfer dengan bukti.
        $this->actingAs($this->asm)->get(route('asm.kasir.index'))->assertOk()->assertSeeText('SO-20261124-0001');
        $this->actingAs($this->asm)->post(route('asm.kasir.pay-order', $this->orderPertama->id), [
            'paid_at' => '2026-11-24', 'method' => 'transfer', 'amount' => 360000, 'notes' => 'Transfer BNI',
            'proof' => UploadedFile::fake()->image('bukti-transfer.jpg'),
        ])->assertRedirect(route('asm.kasir.show', ['type' => 'order', 'id' => $this->orderPertama->id]))->assertSessionHas('success');

        $this->orderPertama->refresh();
        $this->assertSame(PaymentStatus::Lunas, $this->orderPertama->payment_status);
        $this->assertSame(360000, (int) $this->orderPertama->paid_amount);
        Storage::disk('local')->assertExists(OrderPayment::sole()->proof_path);

        // 7c. Validasi retur Sales: 1 dus kembali ke gudang.
        $this->actingAs($this->asm)->post(route('asm.sales-consignments.validate', $this->retur))
            ->assertRedirect(route('asm.sales-consignments.show', $this->retur));
        $this->assertSame(ConsignmentStatus::Tervalidasi, $this->retur->fresh()->status);
        $this->assertSame(86, $this->stokGudang($this->teh, $this->kota)); // 85 + 1
        $this->assertSame(9, $this->stokTitipan($this->tokoB, $this->teh));

        // 7d. Approval konsinyasi lunas: laporan terjual + nominal, outlet, tanggal bayar, bukti Nota Lunas.
        $this->actingAs($this->asm)->get(route('asm.report-konsinyasi.show', $this->lapor))->assertOk()
            ->assertSee($this->lapor->number)->assertSee('Warung Bu Sri')->assertSee('96.000');
        $this->actingAs($this->asm)->get(route('asm.report-konsinyasi.payment-proof', $this->lapor))->assertOk();
        $this->actingAs($this->asm)->post(route('asm.report-konsinyasi.approve', $this->lapor))
            ->assertRedirect(route('asm.report-konsinyasi.show', $this->lapor));

        $this->assertSame(ConsignmentStatus::Tervalidasi, $this->lapor->fresh()->status);
        $this->assertSame(5, $this->stokTitipan($this->tokoB, $this->teh)); // 9 - 4 terjual
        $bayar = ConsignmentPayment::sole();
        $this->assertSame([ConsignmentStatus::Tervalidasi, 96000], [$bayar->status, (int) $bayar->amount]);

        // Konsinyasi terjual yang belum dibayar menjadi PIUTANG: 192.000 - 96.000 = 96.000.
        $this->assertSame(96000, app(ConsignmentService::class)->receivable($this->tokoB));

        // 7e. Approval ijin Sales.
        $this->actingAs($this->asm)->get(route('asm.sales-leaves.show', $this->cutiSales))->assertOk()->assertSee('Acara pernikahan saudara');
        $this->actingAs($this->asm)->post(route('asm.sales-leaves.approve', $this->cutiSales))->assertRedirect(route('asm.approval.index'));
        $this->assertSame(LeaveStatus::Approved, $this->cutiSales->fresh()->status);
        $this->actingAs($this->sales)->get(route('sales.leaves.show', $this->cutiSales))->assertSee('Disetujui')->assertSee('Sari Wulandari');

        // 7f. Verifikasi absen Sales hari ini (sudah absen pagi & sore).
        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'absen']))->assertOk()->assertSee('Absen 24 Nov 2026');
        $this->actingAs($this->asm)->post(route('asm.sales-attendances.verify', ['attendance' => $this->absenSales->id, 'from' => 'approval']), ['note' => 'Foto jelas'])
            ->assertRedirect(route('asm.approval.index'));
        $this->assertSame($this->asm->id, $this->absenSales->fresh()->verified_by);
        $this->actingAs($this->sales)->get(route('sales.attendance.show', $this->absenSales))->assertOk()->assertSee('Terverifikasi');

        // Semua pengajuan hari ini sudah diputuskan.
        $this->actingAs($this->asm)->get(route('asm.approval.index'))->assertOk()
            ->assertDontSee('SO-20261124-0001')->assertDontSee($this->lapor->number);
    }

    // ===== LANGKAH 7b — Hari kedua: Repeat Order (RO) — order kedua yang terverifikasi mengubah outlet NOO -> RO =====
    private function langkah07bRepeatOrderMengubahStatusOutletMenjadiRo(): void
    {
        $this->jam('2026-11-25 10:00'); // Rabu

        $this->actingAs($this->sales)->post(route('sales.orders.store', $this->tokoA), ['items' => [$this->teh->id => 3]])
            ->assertSessionHas('success', 'Order SO-20261125-0001 berhasil dibuat dan menunggu verifikasi ASM.');
        $orderKedua = Order::where('number', 'SO-20261125-0001')->sole();
        $this->assertSame(OutletOrderStatus::Noo, $this->tokoA->fresh()->order_status, 'Belum RO sebelum order kedua diverifikasi.');

        $this->actingAs($this->asm)->post(route('asm.order-recap.verify', $orderKedua))->assertSessionHas('success');

        $this->assertSame(OrderStatus::Terverifikasi, $orderKedua->fresh()->status);
        $this->assertSame(83, $this->stokGudang($this->teh, $this->kota)); // 86 - 3
        $tokoA = $this->tokoA->fresh();
        $this->assertSame(OutletOrderStatus::Roo, $tokoA->order_status, 'Order kedua outlet = RO (repeat order).');
        $this->assertSame(2, (int) $tokoA->order_count);
    }

    // ===== LANGKAH 7c — Pelunasan sebagian konsinyasi oleh Sales (Nota Lunas, approval ASM); sisanya tetap piutang =====
    private function langkah07cPelunasanSebagianKonsinyasiDanSisaPiutang(): void
    {
        $this->jam('2026-11-25 11:00');

        $this->actingAs($this->sales)->get(route('sales.consignments.payments.create'))->assertOk()->assertSee('Sisa tagihan Rp 96.000', false);
        $this->actingAs($this->sales)->from(route('sales.consignments.payments.create.form', $this->tokoB))
            ->post(route('sales.consignments.payments.store', $this->tokoB), [
                'amount' => '48.000', 'paid_at' => '2026-11-25', 'method' => 'tunai',
                'proof' => UploadedFile::fake()->image('nota-lunas-2.jpg'),
            ])->assertSessionHasNoErrors();

        $bayar = ConsignmentPayment::latest('id')->first();
        $this->assertSame(ConsignmentStatus::MenungguValidasi, $bayar->status);
        $this->assertSame(96000, app(ConsignmentService::class)->receivable($this->tokoB), 'Piutang belum berkurang sebelum ASM memvalidasi.');

        $this->actingAs($this->asm)->get(route('asm.approval.index', ['jenis' => 'bayar']))->assertOk()->assertSee($bayar->number);
        $this->actingAs($this->asm)->post(route('asm.sales-consignment-payments.validate', $bayar))
            ->assertRedirect(route('asm.sales-consignment-payments.show', $bayar));

        $this->assertSame(ConsignmentStatus::Tervalidasi, $bayar->fresh()->status);
        $this->assertSame(48000, app(ConsignmentService::class)->receivable($this->tokoB), 'Sisa 1 dus (Rp 48.000) tetap menjadi piutang.');
    }

    // ===== LANGKAH 8 — Pemantauan: dashboard Master & ASM, Laporan Logistik, export laporan =====
    private function langkah08PemantauanDashboardDanExportLaporan(): void
    {
        $this->jam('2026-11-25 17:00');

        // 8a. Dashboard Master (periode bulan ini, semua area).
        $dashboard = $this->actingAs($this->master)->get(route('master.dashboard'))->assertOk()
            ->assertSee('Total Toko')->assertSee('Total Omzet')->assertSee('Ranking Sales');
        $data = $dashboard->viewData('data');
        $this->assertSame(2, $data['total_outlets']);
        $this->assertSame(1, $data['ec_outlets'], 'Hanya Toko Sumber Rejeki yang sudah order (EC = NOO/RO).');
        $this->assertSame(1, $data['active_sales']);
        $this->assertSame(2, $data['total_tasks']);
        $this->assertSame(2, $data['completed_tasks']);
        $this->assertSame(2, $data['total_visits']);
        $this->assertSame(360000 + 3 * self::HARGA_TEH, $data['total_omzet']); // Rp 504.000
        $this->assertSame(48000, $data['consignment_receivable']);

        // Order juga terlihat di halaman detail order Master.
        $this->actingAs($this->master)->get(route('master.orders.show', $this->orderPertama))->assertOk()
            ->assertSee('SO-20261124-0001')->assertSee('Toko Sumber Rejeki');

        // 8b. Dashboard ASM (area miliknya).
        $dataAsm = $this->actingAs($this->asm)->get(route('asm.dashboard'))->assertOk()->viewData('data');
        $this->assertSame(2, $dataAsm['total_outlets']);
        $this->assertSame(360000 + 3 * self::HARGA_TEH, $dataAsm['total_omzet']);

        // 8c. Laporan Logistik (Master): bagian "Pengiriman ke outlet" berisi order & titip yang keluar gudang.
        $this->actingAs($this->master)->get(route('master.logistics-report.index', ['periode' => 'bulan_ini']))->assertOk()
            ->assertSee('Pengiriman ke outlet')
            ->assertSee('SO-20261124-0001')
            ->assertSee('SO-20261125-0001')
            ->assertSee($this->titip->number)
            ->assertSee('Warung Bu Sri');

        // 8d. Export laporan Master ke Excel: Order, Piutang, Tugas, Visit, Map Visit, Stok.
        Excel::fake();
        $rentang = ['periode' => 'custom', 'dari' => '2026-11-23', 'sampai' => '2026-11-25'];
        $master = $this->actingAs($this->master);

        $master->get(route('master.reports.index'))->assertOk()->assertSee('Lap. Order')->assertSee('Lap. Piutang');

        $master->get(route('master.reports.orders', $rentang))->assertOk();
        Excel::assertDownloaded('lap-order-per-order-2026-11-23_2026-11-25.xlsx', function (OrdersExport $e) {
            $this->assertEqualsCanonicalizing(['SO-20261124-0001', 'SO-20261125-0001'], $e->query()->get()->pluck('number')->all());

            return true;
        });

        $master->get(route('master.reports.receivables', ['jenis' => 'ringkasan']))->assertOk();
        Excel::assertDownloaded('lap-piutang-ringkasan-2026-11-25.xlsx', function (ReceivablesExport $e) {
            // Hanya outlet yang masih punya sisa piutang: Warung Bu Sri, ditagih 192.000, dibayar 144.000, sisa 48.000.
            $sheet = $e->sheets()[0];
            $baris = $sheet->collection();
            $this->assertCount(1, $baris);
            $this->assertSame(['Kota Mojokerto', $this->tokoB->code, 'Warung Bu Sri', 192000, 144000, 48000], array_slice($sheet->map($baris[0]), 0, 6));

            return true;
        });

        $master->get(route('master.reports.tasks', $rentang))->assertOk();
        Excel::assertDownloaded('lap-tugas-2026-11-23_2026-11-25.xlsx', function (TasksExport $e) {
            $this->assertEqualsCanonicalizing([$this->tugasA->id, $this->tugasB->id], $e->query()->get()->pluck('id')->all());

            return true;
        });

        $master->get(route('master.reports.visits', $rentang))->assertOk();
        Excel::assertDownloaded('lap-visit-2026-11-23_2026-11-25.xlsx', function (VisitsExport $e) {
            $this->assertEqualsCanonicalizing([$this->kunjunganA->id, $this->kunjunganB->id], $e->query()->get()->pluck('id')->all());

            return true;
        });

        $master->get(route('master.reports.visit-map', $rentang))->assertOk();
        Excel::assertDownloaded('lap-map-visit-2026-11-23_2026-11-25.xlsx', fn (VisitMapExport $e) => $e->query()->count() === 2);

        $master->get(route('master.reports.stocks', ['area' => $this->kota->id]))->assertOk();
        Excel::assertDownloaded('lap-stok-gudang-2026-11-25.xlsx', function (WarehouseStocksExport $e) {
            $stok = $e->query()->get()->mapWithKeys(fn ($r) => [$r->product_name ?? $r->name => (int) $r->stock_qty])->all();
            $this->assertSame(83, $stok['Teh Melati Botol']);
            $this->assertSame(46, $stok['Kopi Susu Botol']);

            return true;
        });

        // 8e. ASM juga bisa export laporan areanya.
        $this->actingAs($this->asm)->get(route('asm.reports.orders', $rentang))->assertOk();
        Excel::assertDownloaded('lap-order-per-order-2026-11-23_2026-11-25.xlsx', fn (OrdersExport $e) => $e->query()->count() === 2);
    }

    // =========================================================================
    //  PEMBANTU
    // =========================================================================

    /**
     * Ganti pengguna yang sedang "memegang" aplikasi.
     *
     * Di dunia nyata setiap orang memakai browser (sesi) sendiri. Di dalam satu test, semua
     * request berbagi satu sesi, sedangkan middleware AuthenticateSession menyimpan hash password
     * pengguna di sesi itu. Karena akun di test ini dibuat lewat form (hash password berbeda-beda),
     * hash pengguna sebelumnya dihapus dulu supaya pergantian pengguna tidak dianggap sesi curian.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        if ($this->app->bound('session.store')) {
            $this->app['session.store']->forget('password_hash_'.($guard ?? config('auth.defaults.guard')));
        }

        return parent::actingAs($user, $guard);
    }

    /** Bekukan jam di WIB. */
    private function jam(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse($waktu, self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($waktu, self::TZ));
    }

    /** Master menekan "Setujui" di halaman detail Approval. */
    private function setujuiOlehMaster(string $jenis, int $id): TestResponse
    {
        $this->actingAs($this->master)->get(route('master.approvals.show', [$jenis, $id]))->assertOk();

        return $this->actingAs($this->master)->post(route('master.approvals.approve', [$jenis, $id]))
            ->assertRedirect()
            ->assertSessionHas('success', fn ($pesan) => str_starts_with($pesan, 'Pengajuan disetujui.'));
    }

    private function stokGudang(Product $produk, Area $area): int
    {
        return StockRequestService::currentStock($produk->id, $area->id);
    }

    private function stokTitipan(Outlet $outlet, Product $produk): int
    {
        return (int) ConsignmentStock::where('outlet_id', $outlet->id)->where('product_id', $produk->id)->value('quantity');
    }

    /** @return array<string, mixed> */
    private function dataPengguna(array $isi): array
    {
        return $isi + [
            'phone' => '081234567890', 'is_active' => '1', 'joined_at' => '2026-11-01',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ];
    }

    /** @return array<string, mixed> */
    private function dataOutlet(array $isi): array
    {
        return $isi + [
            'phone' => '0812 3456 7890', 'type' => 'toko', 'area_id' => $this->kota->id,
            'address' => 'Jl. Majapahit No. 112, Mojokerto', 'order_status' => 'belum_order', 'is_active' => '1', 'notes' => '',
        ];
    }
}
