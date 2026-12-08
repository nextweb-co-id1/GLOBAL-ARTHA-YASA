<?php

namespace Tests\Feature\Master;

use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\MasterDashboardService;
use App\Services\OrderService;
use App\Services\StockRequestService;
use App\Services\StockService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Halaman Produk Master (read-only): daftar dipaginasi + peringkat, filter, terjual/omzet dari order
 * terverifikasi, tren vs periode sebelumnya, stok per area, detail produk, dan hak akses.
 */
class ProductPageTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private Area $kota;

    private Area $sooko;

    private Outlet $outletKota;

    private Outlet $outletSooko;

    protected function setUp(): void
    {
        parent::setUp();

        // Jumat 20 Nov 2026 10.00 WIB. 30 hari = 22 Okt–20 Nov; sebelumnya = 22 Sep–21 Okt.
        $this->freeze('2026-11-20 10:00:00');

        $this->master = User::factory()->master()->create();
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->outletKota = Outlet::factory()->create(['name' => 'Toko Kota', 'area_id' => $this->kota->id]);
        $this->outletSooko = Outlet::factory()->create(['name' => 'Toko Sooko', 'area_id' => $this->sooko->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function freeze(string $wib): void
    {
        Carbon::setTestNow(Carbon::parse($wib, self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse($wib, self::TZ));
    }

    private function stock(Product $p, Area $area, int $qty): void
    {
        app(StockService::class)->apply($p, $area, $qty, StockMovementType::StokMasuk);
    }

    /** Order langsung (tanggal bebas) dengan satu/lebih item; tanggal = 20 Nov dikurangi $daysAgo. */
    private function sell(Outlet $outlet, array $items, int $daysAgo, string $status = 'terverifikasi'): Order
    {
        static $seq = 0;
        $order = Order::create([
            'number' => 'SO-T-'.(++$seq), 'outlet_id' => $outlet->id, 'area_id' => $outlet->area_id,
            'created_by' => $this->master->id, 'source' => 'manual', 'status' => $status,
            'order_date' => CarbonImmutable::parse('2026-11-20')->subDays($daysAgo)->toDateString(),
        ]);
        $total = 0;
        foreach ($items as $productId => $qty) {
            $price = (int) Product::find($productId)->selling_price;
            OrderItem::create(['order_id' => $order->id, 'product_id' => $productId, 'quantity' => $qty, 'unit' => 'Dus', 'unit_price' => $price, 'line_total' => $qty * $price]);
            $total += $qty * $price;
        }
        $order->update(['subtotal' => $total, 'total' => $total]);

        return $order;
    }

    private function index(array $query = [])
    {
        return $this->actingAs($this->master)->get(route('master.products.index', $query))->assertOk();
    }

    /** @return list<string> nama produk di halaman, berurutan */
    private function names(array $query = []): array
    {
        return collect($this->index($query)->viewData('products')->items())->pluck('name')->all();
    }

    // ---------------------------------------------------------------------
    // Akses & read-only
    // ---------------------------------------------------------------------

    public function test_master_can_open_index_and_detail(): void
    {
        $p = Product::factory()->create(['name' => 'Air Mineral 600 ml', 'selling_price' => 52000, 'description' => 'Isi 24 botol']);
        $this->stock($p, $this->kota, 40);
        $this->sell($this->outletKota, [$p->id => 3], 1);

        $this->index()
            ->assertSee('Total SKU Aktif')
            ->assertSee('Produk Terlaris')
            ->assertSee('Total Terjual')
            ->assertSee('SKU Tidak Terjual')
            ->assertSee('1 produk ditemukan')
            ->assertSee('Air Mineral 600 ml')
            ->assertSee('Rp 52.000')
            ->assertSee('Rp 156.000')
            ->assertSee('Baru')
            ->assertDontSee('Atur ulang')
            ->assertDontSee('Tambah');

        $detail = $this->actingAs($this->master)->get(route('master.products.show', $p))->assertOk();
        // Satu-satunya form POST di halaman = logout (layout); tidak ada form tulis produk.
        preg_match_all('/<form[^>]*method="POST"[^>]*action="([^"]+)"/i', $detail->getContent(), $posts);
        $this->assertSame([], array_values(array_diff(array_unique($posts[1]), [route('logout')])));
        $detail
            ->assertSee('Air Mineral 600 ml')
            ->assertSee('Isi 24 botol')
            ->assertSee('Penjualan harian')
            ->assertSee('Outlet pembeli terbanyak')
            ->assertSee('Toko Kota')
            ->assertSee('Riwayat mutasi stok')
            ->assertSee('Disetujui oleh')
            ->assertDontSee('name="_method"', false)
            ->assertDontSee('Ubah produk')
            ->assertDontSee('Hapus produk')
            ->assertDontSee('Tambah');
    }

    public function test_empty_state(): void
    {
        $this->index()->assertSee('Belum ada produk.')->assertSee('0 produk ditemukan');

        Product::factory()->create(['name' => 'Kopi']);
        $this->index(['q' => 'tidak-ada'])->assertSee('Tidak ada produk yang cocok dengan filter.')->assertSee('Atur ulang');
    }

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $p = Product::factory()->create();
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('master.products.index'))->assertForbidden();
        $this->actingAs($user)->get(route('master.products.show', $p))->assertForbidden();
    }

    public function test_master_has_no_write_routes(): void
    {
        $p = Product::factory()->create();
        $this->actingAs($this->master);

        $this->get('/master/products/create')->assertNotFound();
        $this->get("/master/products/{$p->id}/edit")->assertNotFound();
        $this->post('/master/products', ['name' => 'X'])->assertStatus(405);
        $this->put("/master/products/{$p->id}", ['name' => 'X'])->assertStatus(405);
        $this->patch("/master/products/{$p->id}", ['name' => 'X'])->assertStatus(405);
        $this->delete("/master/products/{$p->id}")->assertStatus(405);
        $this->get('/master/products/999999')->assertNotFound();

        $this->assertSame(1, Product::count());
        foreach (['create', 'store', 'edit', 'update', 'destroy'] as $action) {
            $this->assertFalse(Route::has("master.products.{$action}"));
        }
    }

    // ---------------------------------------------------------------------
    // Paginasi & peringkat
    // ---------------------------------------------------------------------

    public function test_pagination_and_rank_continue_on_page_two(): void
    {
        // 18 produk, terjual 18, 17, ..., 1 -> Terlaris berurutan.
        foreach (range(1, 18) as $i) {
            $p = Product::factory()->create(['name' => sprintf('Produk %02d', $i)]);
            $this->sell($this->outletKota, [$p->id => 19 - $i], 2);
        }

        $first = $this->index();
        $products = $first->viewData('products');
        $this->assertInstanceOf(\Illuminate\Pagination\LengthAwarePaginator::class, $products);
        $this->assertSame(18, $products->total());
        $this->assertCount(15, $products->items());
        $first->assertSee('18 produk ditemukan')->assertSee('page=2', false);

        $second = $this->index(['page' => 2]);
        $this->assertSame(['Produk 16', 'Produk 17', 'Produk 18'], collect($second->viewData('products')->items())->pluck('name')->all());
        // Peringkat lanjut 16, 17, 18 (bukan 1, 2, 3).
        $second->assertSeeInOrder(['16', 'Produk 16', '17', 'Produk 17', '18', 'Produk 18']);
        $this->assertSame(16, $second->viewData('products')->firstItem());
    }

    // ---------------------------------------------------------------------
    // Filter & urutan
    // ---------------------------------------------------------------------

    public function test_filters_period_area_search_category_unit_and_sort(): void
    {
        $kopi = Product::factory()->create(['name' => 'Kopi Bubuk', 'sku' => 'KP-001', 'category' => 'Minuman', 'unit' => 'dus', 'selling_price' => 10000]);
        $teh = Product::factory()->create(['name' => 'Teh Celup', 'sku' => 'TH-001', 'category' => 'Minuman', 'unit' => 'pak', 'selling_price' => 50000]);
        $gula = Product::factory()->create(['name' => 'Gula Pasir', 'sku' => 'GL-001', 'category' => 'Sembako', 'unit' => 'pak', 'selling_price' => 15000]);
        $this->stock($kopi, $this->kota, 50);
        $this->stock($teh, $this->kota, 5);
        $this->stock($gula, $this->sooko, 30);

        $this->sell($this->outletKota, [$kopi->id => 10, $teh->id => 2], 3);   // 7 & 30 hari
        $this->sell($this->outletSooko, [$gula->id => 4], 3);                   // 7 & 30 hari, Sooko
        $this->sell($this->outletKota, [$teh->id => 20], 20);                  // 30 hari saja

        // Default: 30 hari, Terlaris -> Teh (22), Kopi (10), Gula (4).
        $this->assertSame(['Teh Celup', 'Kopi Bubuk', 'Gula Pasir'], $this->names());
        // 7 hari: Kopi (10), Gula (4), Teh (2).
        $this->assertSame(['Kopi Bubuk', 'Gula Pasir', 'Teh Celup'], $this->names(['periode' => '7_hari']));
        // Area Sooko: hanya Gula yang terjual di sana.
        $sooko = collect($this->index(['area' => $this->sooko->id])->viewData('products')->items())->keyBy('name');
        $this->assertSame([4, 0, 0], [(int) $sooko['Gula Pasir']->sold_qty, (int) $sooko['Kopi Bubuk']->sold_qty, (int) $sooko['Teh Celup']->sold_qty]);
        $this->assertSame(['Gula Pasir', 'Kopi Bubuk', 'Teh Celup'], $sooko->keys()->all());
        // Stok ikut area.
        $this->assertSame([30, 0], [(int) $sooko['Gula Pasir']->stock_qty, (int) $sooko['Kopi Bubuk']->stock_qty]);

        // Pencarian nama / kode SKU; kategori; satuan.
        $this->assertSame(['Kopi Bubuk'], $this->names(['q' => 'kp-001']));
        $this->assertSame(['Teh Celup'], $this->names(['q' => 'celup']));
        $this->assertSame([], $this->names(['q' => '%']));
        $this->assertSame(['Teh Celup', 'Kopi Bubuk'], $this->names(['category' => 'Minuman']));
        $this->assertSame(['Teh Celup', 'Gula Pasir'], $this->names(['unit' => 'pak']));

        // Urutan.
        $this->assertSame(['Gula Pasir', 'Kopi Bubuk', 'Teh Celup'], $this->names(['sort' => 'worst']));
        $this->assertSame(['Teh Celup', 'Kopi Bubuk', 'Gula Pasir'], $this->names(['sort' => 'omzet'])); // 1.100.000, 100.000, 60.000
        $this->assertSame(['Teh Celup', 'Gula Pasir', 'Kopi Bubuk'], $this->names(['sort' => 'stock_asc'])); // 5, 30, 50
        $this->assertSame(['Gula Pasir', 'Kopi Bubuk', 'Teh Celup'], $this->names(['sort' => 'name']));

        // Filter aktif -> Atur ulang; nilai tidak valid diabaikan tanpa error.
        $this->index(['periode' => '7_hari'])->assertSee('Atur ulang');
        foreach ([['periode' => 'x'], ['periode' => ['7_hari']], ['q' => ['x']], ['area' => 'abc'], ['area' => ['1']], ['sort' => 'drop'], ['unit' => 'ton'], ['page' => 'x']] as $query) {
            $this->assertSame('30_hari', $this->index($query)->viewData('filters')['periode'], json_encode($query));
        }
    }

    public function test_filters_are_kept_in_pagination_links(): void
    {
        foreach (range(1, 17) as $i) {
            $p = Product::factory()->create(['name' => sprintf('Minuman %02d', $i), 'category' => 'Minuman']);
            $this->sell($this->outletKota, [$p->id => $i], 1);
        }

        $response = $this->index(['periode' => '7_hari', 'area' => $this->kota->id, 'category' => 'Minuman', 'sort' => 'omzet', 'q' => 'minuman']);
        $response->assertSee(e(route('master.products.index', [
            'periode' => '7_hari', 'area' => $this->kota->id, 'category' => 'Minuman', 'sort' => 'omzet', 'q' => 'minuman', 'page' => 2,
        ])), false);
        $this->assertSame(17, $response->viewData('products')->total());
    }

    // ---------------------------------------------------------------------
    // Tren & status order
    // ---------------------------------------------------------------------

    public function test_trend_up_down_new_and_zero_previous(): void
    {
        $naik = Product::factory()->create(['name' => 'Naik']);
        $turun = Product::factory()->create(['name' => 'Turun']);
        $baru = Product::factory()->create(['name' => 'Baru Laku']);
        $tetap = Product::factory()->create(['name' => 'Tetap']);
        $mati = Product::factory()->create(['name' => 'Tidak Laku']);

        $this->sell($this->outletKota, [$naik->id => 15, $turun->id => 4, $baru->id => 6, $tetap->id => 10], 5);   // periode ini
        $this->sell($this->outletKota, [$naik->id => 10, $turun->id => 8, $tetap->id => 10], 40);                // sebelumnya

        $rows = collect($this->index()->viewData('products')->items())->keyBy('name');
        $present = fn (string $name) => \App\Services\ProductTrendService::present(\App\Services\ProductTrendService::trend((int) $rows[$name]->sold_qty, (int) $rows[$name]->prev_qty));

        $this->assertSame(['Naik', '+50%'], [$present('Naik')['label'], $present('Naik')['text']]);
        $this->assertSame(['Turun', '-50%'], [$present('Turun')['label'], $present('Turun')['text']]);
        $this->assertSame(['Baru', ''], [$present('Baru Laku')['label'], $present('Baru Laku')['text']]);
        $this->assertSame(['Stabil', '0%'], [$present('Tetap')['label'], $present('Tetap')['text']]);
        $this->assertSame(['Stabil', ''], [$present('Tidak Laku')['label'], $present('Tidak Laku')['text']]);

        $this->index()
            ->assertSee('text-emerald-700 dark:text-emerald-400" title="Periode sebelumnya: 10">', false)
            ->assertSee('text-red-700 dark:text-red-400" title="Periode sebelumnya: 8">', false)
            ->assertSee('text-blue-700 dark:text-blue-400" title="Periode sebelumnya: 0">', false);

        // Detail: periode sebelumnya 0 tidak error.
        $this->actingAs($this->master)->get(route('master.products.show', $baru))->assertOk()->assertSee('Baru');
        $this->actingAs($this->master)->get(route('master.products.show', $mati))->assertOk()->assertSee('Belum ada penjualan pada periode ini.');
    }

    public function test_only_verified_orders_are_counted(): void
    {
        $kopi = Product::factory()->create(['name' => 'Kopi', 'selling_price' => 1000]);

        $this->sell($this->outletKota, [$kopi->id => 5], 1, 'terverifikasi');
        $this->sell($this->outletKota, [$kopi->id => 7], 1, 'menunggu_verifikasi');
        $this->sell($this->outletKota, [$kopi->id => 11], 1, 'ditolak');
        $this->sell($this->outletKota, [$kopi->id => 13], 1, 'dibatalkan');

        $response = $this->index();
        $row = collect($response->viewData('products')->items())->first();
        $this->assertSame([5, 5000], [(int) $row->sold_qty, (int) $row->sold_omzet]);
        $stats = $response->viewData('stats');
        $this->assertSame([5, 5000], [$stats['qty'], $stats['omzet']]);
        $this->assertSame('Kopi', $stats['best']['product']->name);

        $detail = $this->actingAs($this->master)->get(route('master.products.show', $kopi))->assertOk();
        $this->assertSame(5, $detail->viewData('trend')['current']);
        $this->assertSame(5000, $detail->viewData('omzet'));
        $this->assertSame(5, array_sum(array_column($detail->viewData('daily'), 'qty')));
        $this->assertSame([5], $detail->viewData('topOutlets')->pluck('qty')->all());
    }

    public function test_period_boundary_uses_jakarta_time(): void
    {
        $kopi = Product::factory()->create(['name' => 'Kopi']);
        $this->sell($this->outletKota, [$kopi->id => 3], 6);   // 14 Nov
        $this->sell($this->outletKota, [$kopi->id => 9], 7);   // 13 Nov

        // 20 Nov 06.30 WIB = 19 Nov 23.30 UTC: "hari ini" tetap 20 Nov -> 7 hari = 14–20 Nov.
        $this->freeze('2026-11-20 06:30:00');
        $this->assertSame('2026-11-19', now('UTC')->toDateString());
        $range = $this->index(['periode' => '7_hari'])->viewData('range');
        $this->assertSame(['2026-11-14', '2026-11-20'], [$range['from']->toDateString(), $range['to']->toDateString()]);
        $this->assertSame(3, (int) collect($this->index(['periode' => '7_hari'])->viewData('products')->items())->first()->sold_qty);

        // Bulan ini = 1–20 Nov; sebelumnya = 20 hari tepat sebelumnya (12–31 Okt).
        $month = $this->index(['periode' => 'bulan_ini'])->viewData('range');
        $this->assertSame(['2026-11-01', '2026-10-12', '2026-10-31'], [$month['from']->toDateString(), $month['prevFrom']->toDateString(), $month['prevTo']->toDateString()]);
    }

    // ---------------------------------------------------------------------
    // Ringkasan & konsistensi dengan dashboard
    // ---------------------------------------------------------------------

    public function test_summary_cards_follow_period_and_area(): void
    {
        $kopi = Product::factory()->create(['name' => 'Kopi', 'selling_price' => 1000]);
        $teh = Product::factory()->create(['name' => 'Teh', 'selling_price' => 2000]);
        Product::factory()->create(['name' => 'Gula']);                 // tidak terjual
        Product::factory()->inactive()->create(['name' => 'Lama']);     // nonaktif
        Product::factory()->pending()->create(['name' => 'Baru Diajukan']);

        $this->sell($this->outletKota, [$kopi->id => 10], 1);
        $this->sell($this->outletSooko, [$teh->id => 3], 1);

        $stats = $this->index()->viewData('stats');
        $this->assertSame([3, 1, 1, 13, 16000, 1], [$stats['active'], $stats['inactive'], $stats['pending'], $stats['qty'], $stats['omzet'], $stats['unsold']]);
        $this->assertSame(['Kopi', 10], [$stats['best']['product']->name, $stats['best']['qty']]);

        $sooko = $this->index(['area' => $this->sooko->id])->viewData('stats');
        $this->assertSame([3, 6000, 2], [$sooko['qty'], $sooko['omzet'], $sooko['unsold']]);
        $this->assertSame('Teh', $sooko['best']['product']->name);

        // Tidak ada penjualan -> kartu tetap aman (tanpa pembagian nol).
        $this->index(['periode' => '7_hari', 'area' => Area::factory()->create()->id])->assertSee('Belum ada penjualan');
    }

    public function test_sold_per_sku_matches_master_dashboard(): void
    {
        $products = Product::factory()->count(4)->create();
        foreach ([[0, 5, 1], [1, 3, 2], [2, 8, 10], [0, 2, 25], [3, 1, 40]] as [$i, $qty, $days]) {
            $this->sell($this->outletKota, [$products[$i]->id => $qty], $days);
        }
        $this->sell($this->outletSooko, [$products[1]->id => 4], 2);

        $dashboard = app(MasterDashboardService::class);
        foreach (['7_hari', 'bulan_ini'] as $periode) {
            foreach ([null, $this->kota->id] as $area) {
                $filters = $dashboard->filters(['periode' => $periode] + ($area ? ['area' => $area] : []), Area::all());
                $top = collect($dashboard->summary($filters['from'], $filters['to'], $filters['area'])['top_products'])->pluck('quantity', 'product_id');

                $page = collect($this->index(['periode' => $periode] + ($area ? ['area' => $area] : []))->viewData('products')->items())
                    ->filter(fn ($p) => (int) $p->sold_qty > 0)
                    ->mapWithKeys(fn ($p) => [$p->id => (int) $p->sold_qty]);

                $this->assertEquals($top->sortKeys()->all(), $page->sortKeys()->all(), "periode {$periode}, area ".($area ?? 'semua'));
            }
        }
    }

    // ---------------------------------------------------------------------
    // Stok & status SKU
    // ---------------------------------------------------------------------

    public function test_stock_matches_stock_service_and_low_stock_is_red(): void
    {
        $kopi = Product::factory()->create(['name' => 'Kopi', 'min_stock' => 10]);
        $this->stock($kopi, $this->kota, 50);
        $this->stock($kopi, $this->kota, -45);   // 5 (di bawah minimum)
        $this->stock($kopi, $this->sooko, 30);

        $row = collect($this->index()->viewData('products')->items())->first();
        $this->assertSame(35, $row->total_stock);
        $this->assertSame((int) DB::table('product_stocks')->where('product_id', $kopi->id)->sum('quantity'), $row->total_stock);

        $this->index()->assertSee('Menipis di 1 area')->assertDontSee('Habis di');
        // Area aktif lain yang tidak pernah diberi stok tidak dihitung "habis"; SKU tanpa stok = "Belum ada stok".
        Area::factory()->count(3)->create();
        $this->index()->assertSee('Menipis di 1 area')->assertDontSee('Habis di');
        $kosong = Product::factory()->create(['name' => 'Belum Distok']);
        $this->index()->assertSee('Belum ada stok');
        $this->actingAs($this->master)->get(route('master.products.show', $kosong))->assertOk()->assertSee('Habis · belum ada stok');
        $this->index(['area' => $this->kota->id])->assertSee('text-red-700 dark:text-red-400">5</p>', false);
        $this->index(['area' => $this->sooko->id])->assertDontSee('Menipis');

        // Saldo tidak bisa minus lewat StockService.
        $this->expectException(\App\Exceptions\InsufficientStockException::class);
        $this->stock($kopi, $this->kota, -6);
    }

    public function test_inactive_shown_with_note_pending_and_rejected_hidden_by_default(): void
    {
        Product::factory()->create(['name' => 'Aktif']);
        Product::factory()->inactive()->create(['name' => 'Nonaktif Lama']);
        $pending = Product::factory()->pending()->create(['name' => 'Menunggu']);
        Product::factory()->rejected()->create(['name' => 'Ditolak']);

        $this->assertSame(['Aktif', 'Nonaktif Lama'], $this->names(['sort' => 'name']));
        $this->index()->assertSee('Nonaktif')
            ->assertSee('1 SKU baru dari Logistik menunggu approval')
            ->assertSee(route('master.approvals.index', ['jenis' => 'product_sku']));

        $this->assertSame(['Menunggu'], $this->names(['approval' => 'pending']));
        $this->assertSame(['Ditolak'], $this->names(['approval' => 'rejected']));
        $this->index(['approval' => 'pending'])->assertSee(route('master.approvals.show', ['product_sku', $pending->id]));
    }

    public function test_index_has_no_n_plus_one(): void
    {
        $make = function (int $n) {
            foreach (range(1, $n) as $i) {
                $p = Product::factory()->create();
                $this->stock($p, $this->kota, 20);
                $this->sell($this->outletKota, [$p->id => 2], 3);
            }
        };

        $make(2);
        $this->index();
        DB::enableQueryLog();
        $this->index();
        $few = count(DB::getQueryLog());

        $make(10);
        DB::flushQueryLog();
        $this->index();
        $this->assertSame($few, count(DB::getQueryLog()), 'Jumlah query tidak boleh bertambah seiring jumlah produk.');
    }

    // ---------------------------------------------------------------------
    // Detail
    // ---------------------------------------------------------------------

    public function test_detail_chart_stock_movements_with_approver_and_top_outlets(): void
    {
        $logistik = User::factory()->create(['role' => 'logistik', 'name' => 'Budi Gudang']);
        $asm = User::factory()->asm()->create(['name' => 'Asm Kota']);
        $sales = User::factory()->create(['name' => 'Andi Sales', 'area_id' => $this->kota->id, 'asm_id' => $asm->id]);
        $kopi = Product::factory()->create(['name' => 'Kopi', 'selling_price' => 1000, 'unit' => 'dus']);

        // Stok masuk: diajukan Logistik, disetujui Master (lewat Approval -> StockService).
        $request = app(StockRequestService::class)->submitInput($kopi, $this->kota, 100, 'Kiriman pabrik', $logistik);
        app(ApprovalInboxService::class)->decide('stock_input', $request->id, $this->master, 'approved');
        $this->assertSame('approved', StockRequest::find($request->id)->status->value);

        // Order Sales diverifikasi ASM (stok terpotong lewat OrderService).
        $order = app(OrderService::class)->create($sales, $this->outletKota, [$kopi->id => 4]);
        app(OrderService::class)->verify($order, $asm);

        // Outlet lain membeli lebih banyak.
        $this->sell($this->outletSooko, [$kopi->id => 9], 3);

        $response = $this->actingAs($this->master)->get(route('master.products.show', $kopi))->assertOk();
        $movements = $response->viewData('movements');
        $this->assertSame(['Andi Sales', 'Asm Kota'], [$movements[0]['by'], $movements[0]['approvedBy']]);
        $this->assertSame(['Budi Gudang', $this->master->name], [$movements[1]['by'], $movements[1]['approvedBy']]);
        $response->assertSeeInOrder(['Riwayat mutasi stok', 'Order', 'Andi Sales', 'Asm Kota', 'Stok masuk', 'Budi Gudang']);

        $this->assertSame(['Toko Sooko', 'Toko Kota'], $response->viewData('topOutlets')->pluck('name')->all());
        $daily = collect($response->viewData('daily'));
        $this->assertCount(30, $daily);
        $this->assertSame(['2026-10-22', '2026-11-20'], [$daily->first()['date'], $daily->last()['date']]);
        $this->assertSame(13, $daily->sum('qty'));
        $response->assertSee('data-testid="product-daily-chart"', false)->assertSee('bg-blue-700', false)->assertDontSee('gradient');

        // Stok per area = saldo StockService (100 - 4).
        $this->assertSame(96, $response->viewData('stockRows')->firstWhere('area.id', $this->kota->id)['quantity']);

        // Filter area & periode di detail.
        $kota = $this->actingAs($this->master)->get(route('master.products.show', ['product' => $kopi, 'area' => $this->kota->id, 'periode' => '7_hari']))->assertOk();
        $this->assertSame(4, $kota->viewData('trend')['current']);
        $this->assertSame(['Toko Kota'], $kota->viewData('topOutlets')->pluck('name')->all());
        $this->assertCount(7, $kota->viewData('daily'));
    }

    public function test_detail_of_pending_sku_links_to_review(): void
    {
        $sku = Product::factory()->pending()->create();

        $this->actingAs($this->master)->get(route('master.products.show', $sku))
            ->assertOk()
            ->assertSee(route('master.approvals.show', ['product_sku', $sku->id]));
    }

    public function test_sidebar_links_to_products(): void
    {
        $this->actingAs($this->master)->get(route('master.dashboard'))
            ->assertSee('href="'.route('master.products.index').'"', false);
    }
}
