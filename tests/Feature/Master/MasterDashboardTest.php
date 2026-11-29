<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use App\Services\MasterDashboardService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasterDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    protected function setUp(): void
    {
        parent::setUp();

        // "Hari ini" = Sabtu 14 Nov 2026 (WIB).
        Carbon::setTestNow(Carbon::parse('2026-11-14 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-14 10:00:00', self::TZ));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function master(array $attributes = []): User
    {
        return User::factory()->master()->create($attributes + ['name' => 'Master', 'created_at' => now()->subYear()]);
    }

    private function service(): MasterDashboardService
    {
        return app(MasterDashboardService::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(string $from, string $to, ?int $areaId = null): array
    {
        return $this->service()->summary(Carbon::parse($from, self::TZ), Carbon::parse($to, self::TZ), $areaId);
    }

    /** Kunjungan (tabel visits) dengan check-in pada jam 09.00 WIB tanggal itu. */
    private function visit(Outlet $outlet, User $user, string $date, string $state = 'done', array $attrs = []): Visit
    {
        $factory = match ($state) {
            'running' => Visit::factory(),
            'cancelled' => Visit::factory()->cancelled(),
            default => Visit::factory()->finished(),
        };

        return $factory->create($attrs + [
            'user_id' => $user->id,
            'outlet_id' => $outlet->id,
            'area_id' => $outlet->area_id,
            'check_in_at' => Carbon::parse($date.' 09:00', self::TZ)->utc(),
        ]);
    }

    private function task(Outlet $outlet, User $sales, string $date, string $state = 'scheduled'): DailyTask
    {
        $factory = DailyTask::factory()->onDate($date);
        $factory = match ($state) {
            'running' => $factory->running(),
            'done' => $factory->done(),
            'cancelled' => $factory->cancelled(),
            default => $factory,
        };

        return $factory->create(['outlet_id' => $outlet->id, 'area_id' => $outlet->area_id, 'sales_id' => $sales->id]);
    }

    // ---------------------------------------------------------------------
    // Akses, redirect, tampilan
    // ---------------------------------------------------------------------

    public function test_master_can_open_master_dashboard(): void
    {
        $master = $this->master(['name' => 'Master Utama', 'username' => 'master']);

        $response = $this->actingAs($master)->get('/master/dashboard');

        $response->assertOk();
        $response->assertSeeInOrder([
            'ERP Global Artha Yasa', 'Panel Master',
            'Dashboard', 'Approval', 'Pengguna &amp; Wilayah', 'Pengguna', 'Absensi Pengguna', 'Area', 'Outlet', 'Tagging Map',
            'Penugasan', 'Rotasi Area ASM', 'Daily Task per Area', 'Produk', 'Laporan Logistik', 'Komunikasi', 'Message Box', 'Akun', 'Profil Saya',
            'aria-label="Keluar"', "\$dispatch('open-logout-modal'", 'Keluar',
            'Dashboard', 'x-data="themeToggle"', 'aria-label="Menu profil"', 'aria-haspopup="menu"',
            'role="menu"', 'href="'.route('master.profile.edit').'" role="menuitem"', 'Profil Saya', 'Keluar',
        ], false);

        foreach (['Dashboard', 'Approval', 'Pengguna', 'Absensi Pengguna', 'Area', 'Outlet', 'Tagging Map', 'Rotasi Area ASM', 'Daily Task per Area', 'Produk', 'Laporan Logistik', 'Message Box', 'Profil Saya', 'Keluar'] as $label) {
            $response->assertSee('aria-label="'.$label.'"', false);
        }
        // Satu tombol hamburger di top bar (label dinamis lewat Alpine), tombol bulat lama sudah tidak ada.
        $this->assertSame(1, substr_count($response->getContent(), 'x-on:click="toggleMenu()"'));
        $response->assertSee('aria-controls="master-sidebar"', false);
        $response->assertSee('x-bind:aria-label="menuLabel"', false);
        $response->assertDontSee('setCollapsed(! collapsed)', false);
        $response->assertDontSee('rounded-full border border-slate-200 bg-white text-slate-600', false);
        // Top bar tidak menampilkan username (username hanya di sheet "Lainnya" mobile).
        preg_match('~<header\b.*?</header>~s', $response->getContent(), $header);
        $this->assertStringNotContainsString('@master', $header[0] ?? '');

        // Profil di top bar: tombol (bukan link) yang membuka dropdown; tombol tema & profil tanpa border/bayangan.
        preg_match('~<button[^>]*aria-label="Menu profil"[^>]*>~s', $header[0], $profileButton);
        $this->assertNotEmpty($profileButton);
        $this->assertStringContainsString('aria-expanded="false"', $profileButton[0]);
        $this->assertStringContainsString('aria-controls="profile-menu-list"', $profileButton[0]);
        $this->assertStringNotContainsString('<a href="'.route('master.profile.edit').'" aria-label', $header[0]);
        preg_match('~<button[^>]*x-data="themeToggle"[^>]*>~s', $header[0], $themeButton);
        foreach ([$profileButton[0], $themeButton[0]] as $button) {
            $this->assertDoesNotMatchRegularExpression('~\b(border|shadow-sm|ring-offset-2)\b~', $button);
        }
        // Dropdown: identitas + "Profil Saya" (tidak aria-current di dashboard) + "Keluar" ke logout modal.
        preg_match('~<div[^>]*id="profile-menu-list".*?</button>\s*</div>\s*</div>~s', $header[0], $menu);
        $this->assertNotEmpty($menu);
        $this->assertStringContainsString('Master', $menu[0]);
        $this->assertMatchesRegularExpression('~<a href="'.preg_quote(route('master.profile.edit'), '~').'" role="menuitem" tabindex="-1"\s+class=~', $menu[0]);
        $this->assertStringContainsString("\$dispatch('open-logout-modal', { trigger: \$refs.button })", $menu[0]);
        $response->assertSee(CarbonImmutable::now(self::TZ)->locale('id')->isoFormat('dddd, D MMMM YYYY'));

        // Isi baru.
        $response->assertSeeInOrder([
            'RINGKASAN', 'Dashboard', 'Pantau kinerja seluruh area.', 'Periode: 1–14 Nov 2026 · Semua area',
            'Operasional', 'Total Toko', 'Total Sales Aktif', 'Total Task', 'Total Visit Sales',
            'Penjualan &amp; Konsinyasi', 'Total Omzet', 'Total Konsinyasi', 'Pembayaran Konsinyasi',
            'Omzet per SKU', 'Produk Terlaris', 'Ranking Sales', 'Ranking Toko',
        ], false);
        $response->assertSee('name="periode"', false);
        $response->assertSee('name="area"', false);

        // Isi lama sudah tidak ada.
        foreach (['Selamat datang', 'Daftarkan Toko', 'Tambah Pengguna', 'Kelengkapan data master', 'Sebaran toko per area', 'Akun terbaru'] as $old) {
            $response->assertDontSee($old);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonMasterRoles(): array
    {
        return [
            'asm' => ['asm'],
            'sales' => ['sales'],
            'logistik' => ['logistik'],
        ];
    }

    #[DataProvider('nonMasterRoles')]
    public function test_non_master_roles_get_forbidden(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get('/master/dashboard')->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/master/dashboard')->assertRedirect(route('login'));
    }

    public function test_master_is_redirected_to_master_dashboard_after_login(): void
    {
        $master = $this->master();

        $this->post('/login', ['username' => $master->username, 'password' => 'password'])
            ->assertRedirect(route('master.dashboard', absolute: false));
    }

    #[DataProvider('nonMasterRoles')]
    public function test_other_roles_are_redirected_to_default_dashboard_after_login(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        // ASM, Sales & Logistik masing-masing punya panel sendiri (/{role}/dashboard).
        $expected = route($role.'.dashboard', absolute: false);

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect($expected);
    }

    public function test_default_dashboard_redirects_master_to_master_dashboard(): void
    {
        $this->actingAs($this->master())->get('/dashboard')->assertRedirect(route('master.dashboard'));
    }

    public function test_default_dashboard_redirects_other_roles_to_their_panel(): void
    {
        foreach (['sales', 'logistik'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->get('/dashboard')->assertRedirect(route($role.'.dashboard'));
        }
    }

    // ---------------------------------------------------------------------
    // Filter
    // ---------------------------------------------------------------------

    public function test_default_filter_is_this_month_and_all_areas(): void
    {
        $this->actingAs($this->master())->get('/master/dashboard')
            ->assertViewHas('filters', fn ($f) => $f['period'] === 'bulan_ini'
                && $f['dari'] === '2026-11-01' && $f['sampai'] === '2026-11-14' && $f['area'] === null);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string, 2: string, 3: string}>
     */
    public static function periodCases(): array
    {
        return [
            'hari ini' => [['periode' => 'hari_ini'], '2026-11-14', '2026-11-14', 'Periode: 14 Nov 2026'],
            '7 hari' => [['periode' => '7_hari'], '2026-11-08', '2026-11-14', 'Periode: 8–14 Nov 2026'],
            'bulan lalu' => [['periode' => 'bulan_lalu'], '2026-10-01', '2026-10-31', 'Periode: 1–31 Okt 2026'],
            'pilih tanggal' => [['periode' => 'custom', 'dari' => '2026-10-28', 'sampai' => '2026-11-03'], '2026-10-28', '2026-11-03', 'Periode: 28 Okt – 3 Nov 2026'],
            'tanggal terbalik ditukar' => [['periode' => 'custom', 'dari' => '2026-11-03', 'sampai' => '2026-10-28'], '2026-10-28', '2026-11-03', 'Periode: 28 Okt – 3 Nov 2026'],
            'beda tahun' => [['periode' => 'custom', 'dari' => '2025-12-28', 'sampai' => '2026-01-03'], '2025-12-28', '2026-01-03', 'Periode: 28 Des 2025 – 3 Jan 2026'],
            'tidak valid -> bulan ini' => [['periode' => 'abc', 'dari' => 'x'], '2026-11-01', '2026-11-14', 'Periode: 1–14 Nov 2026'],
            'tanggal tidak valid -> bulan ini' => [['periode' => 'custom', 'dari' => '2026-02-31'], '2026-11-01', '2026-11-14', 'Periode: 1–14 Nov 2026'],
        ];
    }

    #[DataProvider('periodCases')]
    public function test_period_filter_is_parsed(array $query, string $from, string $to, string $label): void
    {
        $this->actingAs($this->master())
            ->get('/master/dashboard?'.http_build_query($query))
            ->assertOk()
            ->assertViewHas('filters', fn ($f) => $f['dari'] === $from && $f['sampai'] === $to)
            ->assertSee($label.' · Semua area');
    }

    public function test_period_and_area_filters_change_numbers(): void
    {
        $mojokerto = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $jombang = Area::factory()->create(['name' => 'Jombang']);
        $outletA = Outlet::factory()->create(['area_id' => $mojokerto->id]);
        $outletB = Outlet::factory()->create(['area_id' => $jombang->id]);
        $sales = User::factory()->create(['area_id' => $mojokerto->id]);

        $this->task($outletA, $sales, '2026-11-14', 'done');      // hari ini, Mojokerto
        $this->task($outletB, $sales, '2026-11-14', 'running');   // hari ini, Jombang
        $this->task($outletA, $sales, '2026-11-03', 'done');      // bulan ini
        $this->task($outletA, $sales, '2026-10-20', 'done');      // bulan lalu

        $master = $this->master();
        $get = fn (array $q) => $this->actingAs($master)->get('/master/dashboard?'.http_build_query($q))->viewData('data');

        $this->assertSame(3, $get([])['total_tasks']);
        $this->assertSame(2, $get(['periode' => 'hari_ini'])['total_tasks']);
        $this->assertSame(1, $get(['periode' => 'bulan_lalu'])['total_tasks']);
        $this->assertSame(2, $get(['area' => $mojokerto->id])['total_tasks']);
        $this->assertSame(1, $get(['periode' => 'hari_ini', 'area' => $jombang->id])['total_tasks']);
        $this->assertSame(1, $get(['area' => $mojokerto->id])['total_outlets']);
        $this->assertSame(2, $get([])['total_outlets']);

        $this->actingAs($master)->get('/master/dashboard?area='.$jombang->id)
            ->assertSee('Periode: 1–14 Nov 2026 · Jombang')
            ->assertSee(route('master.outlets.index', ['area' => $jombang->id]), false);
    }

    public function test_unknown_or_inactive_area_is_ignored(): void
    {
        $inactive = Area::factory()->create(['is_active' => false]);

        $this->actingAs($this->master())
            ->get('/master/dashboard?area='.$inactive->id)
            ->assertViewHas('filters', fn ($f) => $f['area'] === null)
            ->assertSee('· Semua area');
    }

    // ---------------------------------------------------------------------
    // Angka operasional
    // ---------------------------------------------------------------------

    public function test_outlet_counts_and_effective_call(): void
    {
        $area = Area::factory()->create();
        Outlet::factory()->create(['area_id' => $area->id]);
        Outlet::factory()->noo()->create(['area_id' => $area->id]);
        Outlet::factory()->roo()->create(['area_id' => $area->id]);
        Outlet::factory()->inactive()->roo()->create(['area_id' => $area->id]);
        Outlet::factory()->roo()->create(['area_id' => $area->id])->delete();

        $data = $this->summary('2026-11-01', '2026-11-14');

        $this->assertSame(3, $data['total_outlets']);
        $this->assertSame(2, $data['ec_outlets']);
    }

    public function test_active_sales_and_sales_with_tasks(): void
    {
        $area = Area::factory()->create();
        $other = Area::factory()->create();
        $s1 = User::factory()->create(['area_id' => $area->id]);
        User::factory()->create(['area_id' => $area->id]);
        User::factory()->create(['area_id' => $other->id]);
        User::factory()->inactive()->create(['area_id' => $area->id]);
        User::factory()->pending()->create(['area_id' => $area->id]);
        User::factory()->create(['area_id' => $area->id])->delete();
        User::factory()->asm()->create(['area_id' => $area->id]);

        $outlet = Outlet::factory()->create(['area_id' => $area->id]);
        $this->task($outlet, $s1, '2026-11-10');
        $this->task($outlet, $s1, '2026-11-11');

        $all = $this->summary('2026-11-01', '2026-11-14');
        $this->assertSame(3, $all['active_sales']);
        $this->assertSame(1, $all['sales_with_tasks']);

        $this->assertSame(2, $this->summary('2026-11-01', '2026-11-14', $area->id)['active_sales']);
    }

    public function test_task_counts(): void
    {
        $outlet = Outlet::factory()->create();
        $other = Outlet::factory()->create();
        $sales = User::factory()->create();

        $this->task($outlet, $sales, '2026-11-10', 'done');       // selesai
        $this->task($outlet, $sales, '2026-11-11', 'done');       // selesai
        $this->task($outlet, $sales, '2026-11-14', 'running');    // belum selesai
        $this->task($outlet, $sales, '2026-11-12');               // terlewat
        $this->task($other, $sales, '2026-11-14');                // dijadwalkan hari ini (bukan terlewat)
        $this->task($outlet, $sales, '2026-11-13', 'cancelled');  // tidak dihitung
        $this->task($outlet, $sales, '2026-10-30', 'done');       // di luar periode

        $data = $this->summary('2026-11-01', '2026-11-14');

        $this->assertSame(5, $data['total_tasks']);
        $this->assertSame(2, $data['completed_tasks']);
        $this->assertSame(40, $data['completion_rate']);
        $this->assertSame(1, $data['missed_tasks']);
        // Task selesai tanpa kunjungan di tabel visits tidak lagi dihitung sebagai visit.
        $this->assertSame(0, $data['total_visits']);

        $this->actingAs($this->master())->get('/master/dashboard')
            ->assertSee('2 selesai · 40%')
            ->assertSee('0 di luar radius · 1 task terlewat')
            ->assertSee('1 bertugas di periode ini');
    }

    public function test_visit_counts_come_from_finished_visits_in_period_and_area(): void
    {
        $kota = Area::factory()->create();
        $lain = Area::factory()->create();
        $outlet = Outlet::factory()->create(['area_id' => $kota->id]);
        $outletLain = Outlet::factory()->create(['area_id' => $lain->id]);
        $sales = User::factory()->create();
        $asm = User::factory()->asm()->create();

        $this->visit($outlet, $sales, '2026-11-01');                                   // selesai, hari pertama periode
        $this->visit($outlet, $sales, '2026-11-10', 'done', ['outside_radius' => true]); // selesai, di luar radius
        $this->visit($outlet, $asm, '2026-11-14');                                     // selesai (ASM juga dihitung)
        $this->visit($outletLain, $sales, '2026-11-12');                               // area lain
        $this->visit($outlet, $sales, '2026-11-14', 'running');                        // berjalan: tidak dihitung
        $this->visit($outlet, $sales, '2026-11-13', 'cancelled');                      // dibatalkan: tidak dihitung
        $this->visit($outlet, $sales, '2026-10-31');                                   // di luar periode
        // 23.30 WIB tanggal 14 = 16.30 UTC: tetap masuk periode (batas memakai WIB).
        $this->visit($outlet, $sales, '2026-11-14', 'done', ['check_in_at' => Carbon::parse('2026-11-14 23:30', self::TZ)->utc()]);

        $all = $this->summary('2026-11-01', '2026-11-14');
        $this->assertSame(5, $all['total_visits']);
        $this->assertSame(1, $all['outside_radius_visits']);

        $area = $this->summary('2026-11-01', '2026-11-14', $kota->id);
        $this->assertSame(4, $area['total_visits']);

        $this->actingAs($this->master())->get('/master/dashboard?periode=custom&dari=2026-11-01&sampai=2026-11-14')
            ->assertSee('1 di luar radius · 0 task terlewat');
    }

    public function test_visit_counts_are_zero_without_visits_table(): void
    {
        Schema::drop('visit_photos');
        Schema::drop('visits');

        $data = $this->summary('2026-11-01', '2026-11-14');
        $this->assertSame(0, $data['total_visits']);
        $this->assertSame(0, $data['outside_radius_visits']);
        $this->assertSame([], $data['sales_ranking']['rows']);
        $this->actingAs($this->master())->get('/master/dashboard')->assertOk();
    }

    public function test_empty_period_shows_zero_not_dash(): void
    {
        $data = $this->summary('2026-11-14', '2026-11-14');

        $this->assertSame(0, $data['total_tasks']);
        $this->assertSame(0, $data['completion_rate']);
        $this->assertSame(0, $data['total_visits']);
    }

    // ---------------------------------------------------------------------
    // Modul order & konsinyasi sudah ada: tanpa data -> nol, bukan "—"
    // ---------------------------------------------------------------------

    public function test_consignment_and_order_cards_show_zero_without_data(): void
    {
        $data = $this->summary('2026-11-01', '2026-11-14');
        $this->assertSame(0, $data['total_omzet']);
        $this->assertSame([], $data['omzet_per_sku']);
        $this->assertSame([], $data['top_products']);
        foreach (['total_consignments', 'consignment_stock_value', 'consignments_paid', 'consignment_receivable'] as $key) {
            $this->assertSame(0, $data[$key], $key);
        }

        $response = $this->actingAs($this->master())->get('/master/dashboard')->assertOk();
        $response->assertDontSee('Tersedia setelah modul order berjalan');
        $response->assertDontSee('Tersedia setelah modul konsinyasi berjalan');
        $response->assertDontSee('Data muncul setelah modul order berjalan.');
        $response->assertSee('Sisa di outlet Rp0')->assertSee('Piutang tersisa Rp0');
        $this->assertSame(0, substr_count($response->getContent(), '>—</p>'));
    }

    public function test_sales_ranking_uses_completed_visits_when_no_order_data(): void
    {
        $area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $outlet = Outlet::factory()->create(['area_id' => $area->id]);
        $budi = User::factory()->create(['name' => 'Budi', 'area_id' => $area->id]);
        $citra = User::factory()->create(['name' => 'Citra', 'area_id' => $area->id]);
        $dodi = User::factory()->create(['name' => 'Dodi']);

        foreach (['2026-11-02', '2026-11-03'] as $d) {
            $this->visit($outlet, $citra, $d);
        }
        $this->visit($outlet, $budi, '2026-11-02');
        $this->visit($outlet, $budi, '2026-11-04', 'running');     // belum selesai: tidak dihitung
        $this->visit($outlet, $dodi, '2026-11-05', 'cancelled');   // dibatalkan: tidak dihitung
        $this->task($outlet, $dodi, '2026-11-06', 'done');         // task selesai tanpa kunjungan: tidak dihitung
        $this->visit($outlet, User::factory()->asm()->create(['name' => 'Asep ASM']), '2026-11-02'); // bukan sales: tidak ikut ranking

        $ranking = $this->summary('2026-11-01', '2026-11-14')['sales_ranking'];

        $this->assertSame('kunjungan', $ranking['basis']);
        $this->assertSame(['Citra', 'Budi'], array_column($ranking['rows'], 'name'));
        $this->assertSame([2, 1], array_column($ranking['rows'], 'visits'));
        $this->assertSame([1, 2], array_column($ranking['rows'], 'rank'));
        $this->assertNull($ranking['rows'][0]['omzet']);
        $this->assertSame('Kota Mojokerto', $ranking['rows'][0]['area']);

        $this->actingAs($this->master())->get('/master/dashboard')
            ->assertSee('Berdasarkan kunjungan selesai (data omzet belum tersedia)');
    }

    public function test_outlet_ranking_uses_order_count_when_no_order_data(): void
    {
        $area = Area::factory()->create(['name' => 'Jombang']);
        Outlet::factory()->create(['name' => 'Toko Nol', 'area_id' => $area->id]);
        Outlet::factory()->noo()->create(['name' => 'Toko Satu', 'area_id' => $area->id]);
        Outlet::factory()->roo()->create(['name' => 'Toko Lima', 'order_count' => 5, 'area_id' => $area->id]);
        Outlet::factory()->roo()->create(['name' => 'Toko Tiga', 'order_count' => 3, 'area_id' => $area->id]);
        Outlet::factory()->inactive()->roo()->create(['name' => 'Toko Nonaktif', 'order_count' => 9]);
        Outlet::factory()->roo()->create(['name' => 'Toko Hapus', 'order_count' => 9])->delete();

        $ranking = $this->summary('2026-11-01', '2026-11-14')['outlet_ranking'];

        $this->assertSame('order_count', $ranking['basis']);
        $this->assertSame(['Toko Lima', 'Toko Tiga', 'Toko Satu'], array_column($ranking['rows'], 'name'));
        $this->assertSame([5, 3, 1], array_column($ranking['rows'], 'order_count'));
        $this->assertSame('Jombang', $ranking['rows'][0]['area']);
        $this->assertSame('ROO', $ranking['rows'][0]['status']->label());

        $this->actingAs($this->master())->get('/master/dashboard')
            ->assertSee('Berdasarkan jumlah order (data omzet belum tersedia)')
            ->assertSeeInOrder(['Toko Lima', 'Toko Tiga', 'Toko Satu']);
    }

    public function test_rankings_show_empty_message_without_data(): void
    {
        $response = $this->actingAs($this->master())->get('/master/dashboard')->assertOk();

        // 2 ranking + omzet per SKU + produk terlaris (modul order sudah berjalan).
        $this->assertSame(4, substr_count($response->getContent(), 'Belum ada data pada periode ini.'));
    }

    // ---------------------------------------------------------------------
    // Order (tabel asli) & konsinyasi (skema asumsi di service)
    // ---------------------------------------------------------------------

    public function test_order_data_is_used_when_orders_exist(): void
    {
        $area = Area::factory()->create();
        $outletA = Outlet::factory()->roo()->create(['name' => 'Toko A', 'area_id' => $area->id, 'order_count' => 2]);
        $outletB = Outlet::factory()->roo()->create(['name' => 'Toko B', 'area_id' => $area->id, 'order_count' => 9]);
        $budi = User::factory()->create(['name' => 'Budi', 'area_id' => $area->id]);
        $citra = User::factory()->create(['name' => 'Citra', 'area_id' => $area->id]);
        $kopi = Product::factory()->create(['name' => 'Kopi Bubuk', 'sku' => 'PRD-0001']);
        $teh = Product::factory()->create(['name' => 'Teh Celup', 'sku' => 'PRD-0002']);

        $seq = 0;
        // Hanya order terverifikasi yang dihitung (omzet, SKU, ranking).
        $order = function (Outlet $o, User $s, int $amount, string $date, string $status = 'terverifikasi') use ($area, &$seq) {
            return DB::table('orders')->insertGetId([
                'number' => 'SO-TEST-'.(++$seq), 'area_id' => $area->id, 'outlet_id' => $o->id, 'created_by' => $s->id,
                'source' => 'manual', 'status' => $status, 'order_date' => $date, 'subtotal' => $amount, 'total' => $amount,
            ]);
        };
        $item = fn (int $orderId, Product $p, int $qty, int $total) => [
            'order_id' => $orderId, 'product_id' => $p->id, 'quantity' => $qty, 'unit' => 'Dus', 'unit_price' => intdiv($total, $qty), 'line_total' => $total,
        ];
        $o1 = $order($outletA, $budi, 150_000_000, '2026-11-05');
        $o2 = $order($outletB, $citra, 34_500_000, '2026-11-06');
        $cancelled = $order($outletB, $citra, 99_000_000, '2026-11-07', 'dibatalkan');
        $pending = $order($outletB, $citra, 77_000_000, '2026-11-08', 'menunggu_verifikasi');
        $old = $order($outletB, $citra, 5_000_000, '2026-10-20');

        DB::table('order_items')->insert([
            $item($o1, $kopi, 10, 150_000_000),
            $item($o2, $teh, 40, 34_500_000),
            $item($cancelled, $teh, 99, 99_000_000),
            $item($pending, $kopi, 77, 77_000_000),
            $item($old, $teh, 10, 5_000_000),
        ]);

        $data = $this->summary('2026-11-01', '2026-11-14');

        $this->assertSame(184_500_000, $data['total_omzet']);
        // Konsinyasi dihitung terpisah (lihat ConsignmentDashboardTest).
        $this->assertSame(0, $data['total_consignments']);

        $this->assertSame(['Kopi Bubuk', 'Teh Celup'], array_column($data['omzet_per_sku'], 'name'));
        $this->assertSame([100.0, 23.0], array_column($data['omzet_per_sku'], 'percent'));

        $this->assertSame(['Teh Celup', 'Kopi Bubuk'], array_column($data['top_products'], 'name'));
        $this->assertSame([40, 10], array_column($data['top_products'], 'quantity'));
        $this->assertSame('Naik', $data['top_products'][0]['trend']['label']); // 10 (Okt) -> 40

        $this->assertSame('omzet', $data['sales_ranking']['basis']);
        $this->assertSame(['Budi', 'Citra'], array_column($data['sales_ranking']['rows'], 'name'));
        $this->assertSame([150_000_000, 34_500_000], array_column($data['sales_ranking']['rows'], 'omzet'));

        $this->assertSame('omzet', $data['outlet_ranking']['basis']);
        $this->assertSame(['Toko A', 'Toko B'], array_column($data['outlet_ranking']['rows'], 'name'));

        $this->actingAs($this->master())->get('/master/dashboard')
            ->assertSee('Rp184,5 jt')
            ->assertSee('title="Rp184.500.000"', false)
            ->assertSee('Rp150.000.000')
            ->assertSee('Berdasarkan omzet')
            ->assertDontSee('Tersedia setelah modul order berjalan');
    }

    public function test_empty_period_shows_empty_message(): void
    {
        $data = $this->summary('2026-11-01', '2026-11-14');

        $this->assertSame(0, $data['total_omzet']);
        $this->assertSame([], $data['omzet_per_sku']);
        $this->assertSame([], $data['top_products']);

        $response = $this->actingAs($this->master())->get('/master/dashboard')->assertOk();
        $response->assertDontSee('Data muncul setelah modul order berjalan.');
        $this->assertSame(4, substr_count($response->getContent(), 'Belum ada data pada periode ini.'));
    }

    // ---------------------------------------------------------------------
    // Query
    // ---------------------------------------------------------------------

    private function countDashboardQueries(User $master): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($master)->get('/master/dashboard')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_dashboard_has_no_n_plus_one_queries(): void
    {
        $master = $this->master();
        $area = Area::factory()->create();

        $seed = function (int $n) use ($area) {
            for ($i = 0; $i < $n; $i++) {
                $outlet = Outlet::factory()->roo()->create(['area_id' => $area->id, 'order_count' => $i + 2]);
                $sales = User::factory()->create(['area_id' => $area->id]);
                $this->task($outlet, $sales, '2026-11-1'.($i % 4), 'done');
            }
        };

        // Request pemanasan: pengaturan aplikasi (settings) dimuat sekali lalu diingat.
        $this->countDashboardQueries($master);

        $seed(2);
        $few = $this->countDashboardQueries($master);

        $seed(13);
        $many = $this->countDashboardQueries($master);

        $this->assertSame($few, $many, 'Jumlah query tidak boleh bertambah mengikuti jumlah data.');
        $this->assertLessThanOrEqual(20, $many);
    }
}
