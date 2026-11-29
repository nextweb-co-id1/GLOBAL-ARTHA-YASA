<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Support\AsmScope;
use App\Support\PanelMenu;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fondasi panel ASM: akses & redirect, menu per role, batasan area (AsmScope), dashboard, profil.
 * "Hari ini" = Jumat 20 Nov 2026 10:00 WIB.
 */
class AsmPanelTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $asm;

    private Area $kota;

    private Area $sooko;

    private Area $lain;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->lain = Area::factory()->create(['name' => 'Area Lain']);
        $this->asm = User::factory()->asm()->create([
            'name' => 'Asmara Putri', 'username' => 'asm.asmara', 'nickname' => 'Asma', 'position' => 'Area Sales Manager',
            'area_id' => null, 'joined_at' => '2026-02-01',
        ]);
        $this->rotate($this->asm, $this->kota);
        $this->rotate($this->asm, $this->sooko);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function rotate(User $asm, Area $area, string $start = '2026-11-01', ?string $end = null): AsmAreaRotation
    {
        return AsmAreaRotation::factory()->create(['asm_id' => $asm->id, 'area_id' => $area->id, 'start_date' => $start, 'end_date' => $end]);
    }

    private function page(string $url)
    {
        return $this->actingAs($this->asm)->get($url)->assertOk();
    }

    // ---------------------------------------------------------------------
    // Akses & redirect
    // ---------------------------------------------------------------------

    public function test_asm_login_goes_to_asm_dashboard(): void
    {
        $this->post('/login', ['username' => $this->asm->username, 'password' => 'password'])
            ->assertRedirect(route('asm.dashboard', absolute: false));
    }

    public function test_default_dashboard_and_profile_redirect_asm(): void
    {
        $this->actingAs($this->asm)->get('/dashboard')->assertRedirect(route('asm.dashboard'));
        $this->actingAs($this->asm)->get('/profile')->assertRedirect(route('asm.profile.edit'));
        // Ubah profil / hapus akun lewat route bawaan ditolak.
        $this->actingAs($this->asm)->patch('/profile', ['name' => 'Nama Baru'])->assertForbidden();
        $this->actingAs($this->asm)->delete('/profile', ['password' => 'password'])->assertForbidden();
        $this->assertSame('Asmara Putri', $this->asm->fresh()->name);
        $this->assertNotSoftDeleted($this->asm);
    }

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return ['master' => ['master'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_get_403_on_asm_routes(string $role): void
    {
        $user = User::factory()->state(['role' => $role, 'asm_id' => null])->create();

        foreach (['get' => [route('asm.dashboard'), route('asm.profile.edit')]] as $method => $urls) {
            foreach ($urls as $url) {
                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }
        $this->actingAs($user)->patch(route('asm.profile.update'), ['nickname' => 'X'])->assertForbidden();
        $this->actingAs($user)->put(route('asm.profile.password'), [])->assertForbidden();
    }

    public function test_guest_and_inactive_asm_are_blocked(): void
    {
        $this->get(route('asm.dashboard'))->assertRedirect(route('login'));

        $inactive = User::factory()->asm()->create(['is_active' => false]);
        $this->actingAs($inactive)->get(route('asm.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // ---------------------------------------------------------------------
    // Menu
    // ---------------------------------------------------------------------

    public function test_menu_shows_only_existing_routes(): void
    {
        $menu = PanelMenu::for('asm');
        // Halaman yang sudah ada: Dashboard, Akun Sales, Rotasi Area Sales, Mapping Task, Jadwal Area,
        // Kunjungan, Riwayat Tugas, Tagging Map, Order, Rekap Order, Kasir, Konsinyasi, Report Konsinyasi,
        // Approval, Absensi, Export Laporan Area, Komunikasi (Profil Saya hanya di sheet).
        $this->assertSame([
            ['Dashboard'],
            ['Akun Sales', 'Rotasi Area Sales', 'Mapping Task', 'Jadwal Area'],
            ['Kunjungan', 'Riwayat Tugas', 'Tagging Map'],
            ['Order', 'Rekap Order', 'Kasir', 'Konsinyasi', 'Report Konsinyasi'],
            ['Approval', 'Pengajuan'],
            ['Absensi', 'Export Laporan Area', 'Komunikasi'],
        ], array_map(fn ($g) => array_column($g['items'], 'label'), $menu->groups()));
        $this->assertSame([null, 'Penugasan', 'Kunjungan', 'Transaksi', 'Persetujuan', 'Lainnya'], array_column($menu->groups(), 'label'));
        $this->assertSame('asm.profile.edit', $menu->profileItem()['route']);
        // Bottom nav tetap: Beranda, Kunjungan, Task, Jadwal (+ Lainnya); tidak diulang di sheet.
        $this->assertSame(['Beranda', 'Kunjungan', 'Task', 'Jadwal'], array_column($menu->bottomItems(), 'label'));
        $this->assertSame(['home', 'map-pin', 'clipboard-document-list', 'calendar-days'], array_column($menu->bottomItems(), 'icon'));
        $this->assertSame([
            'Penugasan' => ['Akun Sales', 'Rotasi Area Sales'],
            'Kunjungan' => ['Riwayat Tugas', 'Tagging Map'],
            'Transaksi' => ['Order', 'Rekap Order', 'Kasir', 'Konsinyasi', 'Report Konsinyasi'],
            'Persetujuan' => ['Approval', 'Pengajuan'],
            'Lainnya' => ['Absensi', 'Export Laporan Area', 'Komunikasi'],
        ], collect($menu->sheetGroups())->mapWithKeys(fn ($g) => [$g['label'] => array_column($g['items'], 'label')])->all());

        $html = $this->page(route('asm.dashboard'))->getContent();
        preg_match('~<nav[^>]*aria-label="Navigasi master"[^>]*>(.*?)</nav>~s', $html, $sidebar);
        $this->assertStringContainsString('aria-label="Dashboard"', $sidebar[1]);
        $this->assertStringNotContainsString('Profil Saya', $sidebar[1]);
        $this->assertStringContainsString('aria-label="Kunjungan"', $sidebar[1]);
        $this->assertStringNotContainsString('menu-dot-visits', $sidebar[1]); // tanpa kunjungan berjalan
        $this->assertStringContainsString('aria-label="Order"', $sidebar[1]);
        $this->assertStringContainsString('aria-label="Konsinyasi"', $sidebar[1]);
        $this->assertStringContainsString('aria-label="Approval"', $sidebar[1]);
        $this->assertStringNotContainsString('href="#"', $sidebar[1]);
        $this->assertStringContainsString('Panel ASM', $html);
        $this->assertStringNotContainsString('Panel Master', $html);
        $this->assertStringNotContainsString(route('master.dashboard'), $html);

        // Bottom nav: 4 item + Lainnya (5 kolom); sheet tetap punya Profil & Keluar.
        preg_match('~<nav aria-label="Navigasi utama".*?</nav>~s', $html, $bottom);
        $this->assertStringContainsString('grid h-16 grid-cols-5', $bottom[0]);
        foreach (['asm.dashboard', 'asm.visits.index', 'asm.mapping-tasks.index', 'asm.schedules.index'] as $name) {
            $this->assertStringContainsString('href="'.route($name).'"', $bottom[0]);
        }
        $this->assertStringContainsString('Lainnya', $bottom[0]);
        preg_match('~<div id="master-more-sheet".*?data-testid="sheet-logout"~s', $html, $sheet);
        $this->assertStringContainsString('Profil Saya', $sheet[0]);
        $this->assertStringContainsString('href="'.route('asm.profile.edit').'"', $sheet[0]);
        $this->assertStringContainsString('href="'.route('asm.consignments.index').'"', $sheet[0]);
        $this->assertStringContainsString("\$dispatch('open-logout-modal'", $html);
        $this->assertSame(1, substr_count($html, 'data-testid="logout-modal"'));
    }

    public function test_badge_polling_only_where_needed(): void
    {
        // ASM punya badge approvals (count menunggu, tanpa polling). Tidak ada pollUrl untuk ASM.
        $asmHtml = $this->page(route('asm.dashboard'))->getContent();
        // menuCounts ada karena ada count approvals
        $this->assertStringContainsString('menuCounts(', $asmHtml);
        // Tapi tidak ada polling (pollUrl = null)
        $this->assertStringNotContainsString('pollCounts', $asmHtml);
        $this->assertStringNotContainsString('/master/', $asmHtml);

        // Master: komponen angka dengan URL polling sebagai parameter (bukan variabel global).
        $masterHtml = $this->actingAs(User::factory()->master()->create())->get(route('master.dashboard'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($masterHtml, 'x-data="menuCounts('));
        $this->assertStringContainsString(str_replace('/', '\/', route('master.messages.unread-count')), $masterHtml);
        $this->assertStringNotContainsString('pollCounts', $masterHtml);
        $this->assertStringContainsString('x-text="short(counts.messages)"', $masterHtml);
    }

    public function test_menu_item_appears_when_route_exists_and_bottom_nav_stays_five(): void
    {
        // Approval sudah ada (asm.approval.index). Komunikasi belum ada tapi masuk ke menu bila ditambahkan.
        // Daftarkan route Komunikasi untuk simulasi halaman yang belum ada.
        Route::middleware(['web', 'auth', 'role:asm'])->prefix('asm')->name('asm.')->group(function () {
            Route::get('/messages', fn () => 'ok')->name('messages.index');
        });
        app('router')->getRoutes()->refreshNameLookups();

        $menu = PanelMenu::for('asm');
        $this->assertSame(['Beranda', 'Kunjungan', 'Task', 'Jadwal'], array_column($menu->bottomItems(), 'label'));
        $this->assertSame([
            'Penugasan' => ['Akun Sales', 'Rotasi Area Sales'],
            'Kunjungan' => ['Riwayat Tugas', 'Tagging Map'],
            'Transaksi' => ['Order', 'Rekap Order', 'Kasir', 'Konsinyasi', 'Report Konsinyasi'],
            'Persetujuan' => ['Approval', 'Pengajuan'],
            'Lainnya' => ['Absensi', 'Export Laporan Area', 'Komunikasi'],
        ], collect($menu->sheetGroups())->mapWithKeys(fn ($g) => [$g['label'] => array_column($g['items'], 'label')])->all());

        $html = $this->page(route('asm.dashboard'))->getContent();
        preg_match('~<nav aria-label="Navigasi utama".*?</nav>~s', $html, $bottom);
        $this->assertStringContainsString('grid h-16 grid-cols-5', $bottom[0]);
    }

    public function test_bottom_nav_marks_child_pages_active(): void
    {
        $outlet = Outlet::factory()->create(['area_id' => $this->kota->id]);
        User::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id]); // Mapping Task butuh sales
        $active = fn (string $url) => (function () use ($url) {
            preg_match('~<nav aria-label="Navigasi utama".*?</nav>~s', $this->page($url)->getContent(), $bottom);
            preg_match('~<a href="([^"]+)"[^>]*aria-current="page"~s', $bottom[0], $m);

            return $m[1] ?? null;
        })();

        $this->assertSame(route('asm.visits.index'), $active(route('asm.visits.start')));
        $this->assertSame(route('asm.visits.index'), $active(route('asm.visits.check-in', $outlet)));
        $this->assertSame(route('asm.mapping-tasks.index'), $active(route('asm.mapping-tasks.create')));
        $this->assertSame(route('asm.schedules.index'), $active(route('asm.schedules.index')));
        $this->assertNull($active(route('asm.task-history.index'))); // ada di sheet -> "Lainnya" yang aktif
    }

    public function test_every_menu_icon_exists(): void
    {
        foreach (['master', 'asm'] as $panel) {
            foreach (PanelMenu::for($panel)->iconNames() as $icon) {
                $this->assertStringContainsString('<svg', Blade::render('<x-icon :name="$n" />', ['n' => $icon]), "{$panel}: {$icon}");
            }
        }
    }

    // ---------------------------------------------------------------------
    // AsmScope
    // ---------------------------------------------------------------------

    public function test_scope_uses_only_rotations_running_today(): void
    {
        $other = User::factory()->asm()->create();
        $this->rotate($this->asm, $this->lain, '2026-12-01');                 // terjadwal
        $this->rotate($this->asm, Area::factory()->create(), '2026-10-01', '2026-11-19'); // selesai kemarin
        $this->rotate($other, Area::factory()->create());                     // milik ASM lain

        $scope = AsmScope::for($this->asm);
        $this->assertSame([$this->kota->id, $this->sooko->id], $scope->areaIds());
        $this->assertSame('Kota Mojokerto, Sooko', $scope->label());
        $this->assertTrue($scope->owns($this->kota->id));
        $this->assertFalse($scope->owns($this->lain->id));
        $this->assertFalse($scope->owns('abc'));

        // Rotasi yang berakhir hari ini masih dihitung.
        $today = Area::factory()->create(['name' => 'Berakhir Hari Ini']);
        $this->rotate($this->asm, $today, '2026-11-01', '2026-11-20');
        $this->assertContains($today->id, AsmScope::for($this->asm)->areaIds());
    }

    public function test_scope_sales_and_query_helper(): void
    {
        $mine = User::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        User::factory()->create(['asm_id' => $this->asm->id, 'is_active' => false]);
        User::factory()->pending()->create(['asm_id' => $this->asm->id]);
        User::factory()->create(['asm_id' => User::factory()->asm()->create()->id]);

        $scope = AsmScope::for($this->asm);
        $this->assertSame([$mine->id], $scope->salesIds());

        Outlet::factory()->create(['area_id' => $this->kota->id]);
        Outlet::factory()->create(['area_id' => $this->lain->id]);
        $this->assertSame(1, $scope->applyAreaScope(Outlet::query())->count());
        $this->assertSame(1, $scope->applyAreaScope(DB::table('outlets as o'), 'o.area_id')->count());

        // ASM tanpa rotasi: daftar kosong, query tanpa hasil.
        $empty = AsmScope::for(User::factory()->asm()->create());
        $this->assertSame([], $empty->areaIds());
        $this->assertFalse($empty->hasAreas());
        $this->assertSame(0, $empty->applyAreaScope(Outlet::query())->count());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $empty->ensureArea($this->kota->id);
    }

    // ---------------------------------------------------------------------
    // Dashboard
    // ---------------------------------------------------------------------

    private function seedTwoAreas(): void
    {
        foreach ([[$this->kota, 3, 'Sales Kota'], [$this->lain, 5, 'Sales Lain']] as [$area, $n, $salesName]) {
            $sales = User::factory()->create(['name' => $salesName, 'area_id' => $area->id]);
            for ($i = 0; $i < $n; $i++) {
                $outlet = Outlet::factory()->roo()->create(['area_id' => $area->id, 'name' => "{$area->name} Toko {$i}"]);
                DailyTask::factory()->onDate('2026-11-10')->done()->create(['outlet_id' => $outlet->id, 'area_id' => $area->id, 'sales_id' => $sales->id]);
                Visit::factory()->finished()->create([
                    'user_id' => $sales->id, 'outlet_id' => $outlet->id, 'area_id' => $area->id,
                    'check_in_at' => Carbon::parse('2026-11-10 09:00', self::TZ)->utc(),
                ]);
            }
        }
    }

    public function test_dashboard_counts_only_asm_areas(): void
    {
        $this->seedTwoAreas();

        $response = $this->page(route('asm.dashboard'));
        $data = $response->viewData('data');

        $this->assertSame(3, $data['total_outlets']);
        $this->assertSame(1, $data['active_sales']);
        $this->assertSame(3, $data['total_tasks']);
        $this->assertSame(3, $data['completed_tasks']);
        $this->assertSame(['Sales Kota'], array_column($data['sales_ranking']['rows'], 'name'));
        $this->assertSame(3, $data['total_visits']);
        $this->assertSame(['Kota Mojokerto'], array_values(array_unique(array_column($data['outlet_ranking']['rows'], 'area'))));

        $response->assertSee('Pantau kinerja area Anda.')
            ->assertSee('Periode: 1–20 Nov 2026 · Area: Kota Mojokerto, Sooko')
            ->assertSee('Semua area saya')
            ->assertSee('Operasional')
            ->assertSee('Penjualan &amp; Konsinyasi', false)
            ->assertSee('Ranking Sales')
            ->assertSee('Ranking Toko')
            ->assertDontSee('Area Lain Toko')
            ->assertDontSee('Anda belum ditugaskan');

        // Kartu & nama outlet tidak mengarah ke halaman master.
        $html = $response->getContent();
        foreach (['master.outlets.index', 'master.users.index', 'master.daily-tasks.index'] as $name) {
            $this->assertStringNotContainsString(route($name), $html);
        }
        $this->assertStringNotContainsString('/master/outlets/', $html);

        // Filter area milik sendiri: hanya area itu.
        $one = $this->page(route('asm.dashboard', ['area' => $this->sooko->id]));
        $this->assertSame(0, $one->viewData('data')['total_outlets']);
        $one->assertSee('Area: Sooko');
    }

    public function test_dashboard_rejects_other_area_in_url(): void
    {
        $this->actingAs($this->asm)->get(route('asm.dashboard', ['area' => $this->lain->id]))->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.dashboard', ['area' => 'abc']))->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.dashboard', ['area' => 99999]))->assertNotFound();
    }

    public function test_dashboard_without_areas_shows_alert_and_zero(): void
    {
        $this->seedTwoAreas();
        $lonely = User::factory()->asm()->create();

        $response = $this->actingAs($lonely)->get(route('asm.dashboard'))->assertOk()
            ->assertSee('Belum ada area')
            ->assertSee('Anda belum ditugaskan ke area mana pun. Hubungi Master untuk diatur lewat Rotasi Area ASM.')
            ->assertSee('Area: Belum ada area');

        // Alert di BAWAH grup Operasional (label & kartu tetap di/menimpa header band),
        // sebelum label Penjualan & Konsinyasi; warna label mengikuti latarnya.
        $html = $response->getContent();
        $operasional = strpos($html, 'id="kpi-operasional"');
        $alert = strpos($html, 'data-testid="dashboard-notice"');
        $penjualan = strpos($html, 'id="kpi-penjualan"');
        $this->assertTrue($operasional < $alert && $alert < $penjualan, 'Urutan: Operasional, alert, Penjualan');
        $this->assertMatchesRegularExpression('~id="kpi-operasional" class="[^"]*text-blue-100~', $html);
        $this->assertMatchesRegularExpression('~id="kpi-penjualan" class="[^"]*text-slate-500 dark:text-slate-400~', $html);
        $this->assertMatchesRegularExpression('~data-testid="dashboard-notice"~', $html);
        $this->assertStringContainsString('border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200', $html);
        $data = $response->viewData('data');
        $this->assertSame([0, 0, 0], [$data['total_outlets'], $data['active_sales'], $data['total_tasks']]);
        $this->assertSame([], $data['sales_ranking']['rows']);
        $this->assertSame([], $data['outlet_ranking']['rows']);
    }

    // ---------------------------------------------------------------------
    // Profil
    // ---------------------------------------------------------------------

    public function test_profile_page(): void
    {
        $this->page(route('asm.profile.edit'))
            ->assertSee('Profil Saya')
            ->assertSee('Informasi profil')
            ->assertSee('Ganti password')
            ->assertSee('Keamanan')
            ->assertSee('Keluar dari perangkat lain')
            ->assertSee('Data kepegawaian')
            ->assertSee('Diatur oleh Master.')
            ->assertSee('Kota Mojokerto, Sooko')
            ->assertSee('1 Feb 2026')
            ->assertDontSee('Identitas aplikasi')
            ->assertDontSee('id="name"', false)
            ->assertDontSee('Hapus akun');
    }

    public function test_profile_updates_only_allowed_fields(): void
    {
        $this->actingAs($this->asm)->patch(route('asm.profile.update'), [
            'nickname' => '  Putri ',
            'email' => 'asmara@contoh.test',
            'phone' => '0812-3456-7890',
            // Read-only: diabaikan walau dikirim.
            'name' => 'Nama Diubah',
            'username' => 'diubah',
            'position' => 'Direktur',
            'joined_at' => '2020-01-01',
            'area_id' => $this->lain->id,
            'role' => 'master',
            'is_active' => false,
        ])->assertRedirect(route('asm.profile.edit'))->assertSessionHas('success', 'Profil berhasil diperbarui.');

        $fresh = $this->asm->fresh();
        $this->assertSame(['Putri', 'asmara@contoh.test', '081234567890'], [$fresh->nickname, $fresh->email, $fresh->phone]);
        $this->assertSame('Asmara Putri', $fresh->name);
        $this->assertSame('asm.asmara', $fresh->username);
        $this->assertSame('Area Sales Manager', $fresh->position);
        $this->assertSame('2026-02-01', $fresh->joined_at->toDateString());
        $this->assertNull($fresh->area_id);
        $this->assertSame('asm', $fresh->role);
        $this->assertTrue($fresh->is_active);
    }

    public function test_profile_validation_and_password(): void
    {
        $this->actingAs($this->asm)->patch(route('asm.profile.update'), ['email' => 'bukan-email', 'phone' => '123'])
            ->assertSessionHasErrorsIn('updateProfile', ['email', 'phone']);

        $this->actingAs($this->asm)->put(route('asm.profile.password'), [
            'current_password' => 'password', 'password' => 'RahasiaBaru123', 'password_confirmation' => 'RahasiaBaru123',
        ])->assertRedirect(route('asm.profile.edit'))->assertSessionHas('success', 'Password berhasil diganti.');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('RahasiaBaru123', $this->asm->fresh()->password));

        $this->actingAs($this->asm)->post(route('asm.profile.logout-others'), ['password' => 'salah'])
            ->assertSessionHasErrorsIn('logoutOtherDevices', ['password']);
        $this->actingAs($this->asm)->post(route('asm.profile.logout-others'), ['password' => 'RahasiaBaru123'])
            ->assertRedirect(route('asm.profile.edit'))->assertSessionHas('success', 'Sesi di perangkat lain sudah dikeluarkan.');
    }

    public function test_topbar_profile_is_dropdown_button_not_link(): void
    {
        $html = $this->page(route('asm.dashboard'))->getContent();
        preg_match('~<header\b.*?</header>~s', $html, $header);
        $this->assertNotEmpty($header);
        $header = $header[0];

        // Tombol (bukan link) dengan atribut menu-button; tema varian ghost (tanpa border/bayangan).
        $this->assertMatchesRegularExpression('~<button type="button" x-ref="button"\s+aria-label="Menu profil"[^>]*aria-haspopup="menu" aria-controls="profile-menu-list" aria-expanded="false"~s', $header);
        $this->assertStringNotContainsString('<a href="'.route('asm.profile.edit').'" aria-label', $header);
        preg_match('~<button[^>]*x-data="themeToggle"[^>]*>~s', $header, $theme);
        $this->assertDoesNotMatchRegularExpression('~\b(border|shadow-sm)\b~', $theme[0]);

        // Isi dropdown: inisial, nama, jabatan; Profil Saya (route ASM); Keluar membuka logout modal.
        $this->assertStringContainsString('role="menu"', $header);
        $this->assertSeeInOrder(['>A</span>', 'Asmara Putri', 'Area Sales Manager', 'Profil Saya', 'Keluar'], $header);
        $this->assertStringContainsString('href="'.route('asm.profile.edit').'" role="menuitem"', $header);
        $this->assertStringContainsString("\$dispatch('open-logout-modal', { trigger: \$refs.button })", $header);
        // Tertutup lewat klik di luar, Esc, dan saat pindah halaman (pageshow).
        foreach (['x-on:click.outside="close(false)"', 'x-on:keydown.escape.stop="close()"', 'x-on:pageshow.window="open = false"'] as $attr) {
            $this->assertStringContainsString($attr, $header);
        }
    }

    private function assertSeeInOrder(array $needles, string $haystack): void
    {
        $pos = 0;
        foreach ($needles as $needle) {
            $found = strpos($haystack, $needle, $pos);
            $this->assertNotFalse($found, "Tidak ditemukan (berurutan): {$needle}");
            $pos = $found + strlen($needle);
        }
    }

    public function test_sidebar_footer_profile_and_logout_align_with_menu(): void
    {
        $html = $this->page(route('asm.dashboard'))->getContent();
        preg_match('~<aside id="master-sidebar".*?</aside>~s', $html, $aside);
        preg_match('~<div[^>]*data-testid="sidebar-footer"[^>]*>.*?</button>\s*</div>~s', $aside[0], $footer);
        $this->assertNotEmpty($footer, 'Footer sidebar tidak ditemukan.');
        $footer = $footer[0];

        // Footer di luar <nav> (tidak ikut scroll), setelah menu; pemisah sama dengan garis grup menu.
        $this->assertGreaterThan(strpos($aside[0], '</nav>'), strpos($aside[0], 'data-testid="sidebar-footer"'));
        $this->assertStringContainsString('shrink-0 space-y-1 border-t border-slate-200', $footer);
        $this->assertStringContainsString('dark:border-slate-800', $footer);

        // Profil: link ke Profil, avatar inisial, nama + jabatan; tooltip nama saat diciutkan.
        $this->assertStringContainsString('href="'.route('asm.profile.edit').'"', $footer);
        $this->assertStringContainsString('aria-label="Profil: Asmara Putri (Area Sales Manager)"', $footer);
        $this->assertStringContainsString('data-tip="Asmara Putri"', $footer);
        $this->assertMatchesRegularExpression('~rounded-full[^"]*"[^>]*>A</span>~', $footer);
        $this->assertStringContainsString('Area Sales Manager', $footer);

        // Keluar: membuka modal; tanpa kotak/border; lebar 40px saat diciutkan seperti item menu.
        $this->assertMatchesRegularExpression('~<button type="button" aria-label="Keluar"[^>]*\$dispatch\(\'open-logout-modal\', \{ trigger: \$el \}\)~s', $footer);
        $this->assertSame(2, substr_count($footer, 'lg:[.sidebar-collapsed_&]:w-10'));
        $this->assertStringNotContainsString(' border border-', $footer);
        $this->assertSame(2, substr_count($footer, 'x-on:mouseenter="showTip($el)"'));
        // Tooltip memakai data-tip bila ada.
        $this->assertStringContainsString('el.dataset.tip || el.getAttribute(\'aria-label\')', $html);
        // Menu punya jarak bawah supaya item terakhir tidak menempel/terpotong oleh footer.
        $this->assertMatchesRegularExpression('~<nav class="[^"]*\bpb-6\b[^"]*"[^>]*aria-label="Navigasi master"~', $html);
    }
}
