<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use App\Support\AsmScope;
use Database\Factories\AsmAreaRotationFactory as F;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * Halaman daftar Rotasi Area ASM dengan DATA: pagination global, filter (cari, ASM, area,
 * status, rentang tanggal) yang terbawa di pagination, input salah tanpa error 500, dan
 * AsmScope yang ikut berubah setelah rotasi dibuat / diubah / dihapus.
 */
class AsmRotationPageTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    /** @var list<User> */
    private array $asms = [];

    private Area $mojosari;

    private Area $sooko;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create();
        $this->mojosari = Area::factory()->create(['name' => 'Mojosari']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);

        // 6 ASM x 4 rotasi berurutan (tanpa beririsan) = 24 rotasi > 15 per halaman.
        foreach (['Andi', 'Bayu', 'Citra', 'Dodi', 'Eka', 'Fajar'] as $i => $name) {
            $asm = User::factory()->asm()->create(['name' => "{$name} ASM", 'username' => strtolower($name).'.asm']);
            $this->asms[] = $asm;
            $area = $i % 2 === 0 ? $this->mojosari : $this->sooko;
            foreach ([[-120, -91], [-90, -61], [-60, -1], [0, 30]] as [$start, $end]) {
                AsmAreaRotation::factory()->create([
                    'asm_id' => $asm->id, 'area_id' => $area->id,
                    'start_date' => F::day($start), 'end_date' => F::day($end),
                ]);
            }
        }
    }

    private function page(array $query = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->master)->get(route('master.asm-rotations.index', $query))->assertOk();
    }

    public function test_page_paginates_with_global_pagination(): void
    {
        $response = $this->page()
            ->assertSee('24 rotasi ditemukan')
            ->assertSee('Menampilkan 1–15 dari 24 rotasi')
            ->assertSee('aria-label="Navigasi halaman"', false)
            ->assertSee('aria-label="Halaman berikutnya"', false);

        $response->assertViewHas('rotations', fn ($p) => $p instanceof LengthAwarePaginator && $p->total() === 24 && $p->lastPage() === 2);

        $this->page(['page' => 2])->assertSee('Menampilkan 16–24 dari 24 rotasi');
    }

    public function test_filters_work_and_are_kept_in_pagination_links(): void
    {
        $ids = fn ($response) => collect($response->viewData('rotations')->items())->pluck('id');

        // Cari nama / username ASM.
        $r = $this->page(['q' => 'andi']);
        $this->assertCount(4, $ids($r));
        $this->assertSame(1, $this->page(['q' => 'bayu.asm'])->viewData('rotations')->lastPage());
        $this->assertSame(4, $this->page(['q' => 'bayu.asm'])->viewData('rotations')->total());

        // ASM & area.
        $this->assertSame(4, $this->page(['asm' => $this->asms[2]->id])->viewData('rotations')->total());
        $this->assertSame(12, $this->page(['area' => $this->sooko->id])->viewData('rotations')->total());

        // Status (dihitung dari tanggal, WIB).
        $this->assertSame(6, $this->page(['status' => 'berjalan'])->viewData('rotations')->total());
        $this->assertSame(18, $this->page(['status' => 'selesai'])->viewData('rotations')->total());
        $this->assertSame(0, $this->page(['status' => 'terjadwal'])->viewData('rotations')->total());

        // Rentang tanggal: rotasi yang beririsan dengan rentang.
        $this->assertSame(6, $this->page(['dari' => F::day(-100), 'sampai' => F::day(-95)])->viewData('rotations')->total());
        $this->assertSame(12, $this->page(['dari' => F::day(-61), 'sampai' => F::day(-60)])->viewData('rotations')->total());
        $this->assertSame(0, $this->page(['dari' => F::day(31)])->viewData('rotations')->total());
        // Rentang terbalik ditukar otomatis.
        $this->assertSame(6, $this->page(['dari' => F::day(-95), 'sampai' => F::day(-100)])->viewData('rotations')->total());

        // Filter terbawa di link pagination (filter yang menghasilkan > 1 halaman).
        $response = $this->page(['status' => 'selesai', 'area' => '', 'dari' => F::day(-200)]);
        $paginator = $response->viewData('rotations');
        $this->assertSame(2, $paginator->lastPage());
        $next = $paginator->url(2);
        $this->assertStringContainsString('status=selesai', $next);
        $this->assertStringContainsString('dari='.F::day(-200), $next);
        $response->assertSee(e($next), false);

        // "Atur ulang" hanya saat ada filter aktif.
        $response->assertSee('Atur ulang');
        $this->page()->assertDontSee('>Atur ulang</a>', false);
    }

    public function test_page_uses_filter_bar_and_searchable_selects(): void
    {
        $html = $this->page(['asm' => $this->asms[0]->id, 'area' => $this->mojosari->id])->getContent();

        $this->assertMatchesRegularExpression('/<input type="hidden"[^>]*name="asm"[^>]*value="'.$this->asms[0]->id.'"[^>]*data-searchable-select/s', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden"[^>]*name="area"[^>]*value="'.$this->mojosari->id.'"[^>]*data-searchable-select/s', $html);
        $this->assertMatchesRegularExpression('/x-text="selectedLabel[^"]*">Andi ASM \(@andi\.asm\)<\/span>/', $html);
        $this->assertStringContainsString('aria-label="Filter rotasi"', $html);
        $this->assertStringContainsString('name="dari"', $html);
        $this->assertStringContainsString('name="sampai"', $html);
        // Tombol "Filter" mobile.
        $this->assertMatchesRegularExpression('/<span>Filter<\/span>\s*<span[^>]*>\(2\)<\/span>/', $html);
    }

    public function test_bad_inputs_never_cause_500(): void
    {
        foreach ([
            ['dari' => 'kemarin', 'sampai' => '2026-02-31'],
            ['status' => 'aneh', 'asm' => 'abc', 'area' => '-1', 'page' => 'x'],
            ['q' => str_repeat('a', 500)],
            ['asm' => '999999', 'area' => '999999'],
        ] as $query) {
            $this->page($query);
        }

        $this->actingAs($this->master)->get('/master/asm-rotations/999999/edit')->assertNotFound();
        $this->actingAs($this->master)->put('/master/asm-rotations/999999', [])->assertNotFound();
        $this->actingAs($this->master)->delete('/master/asm-rotations/999999')->assertNotFound();
        $this->actingAs($this->master)->get('/master/asm-rotations/create?area_id=abc')->assertOk();

        // Input kosong / format salah / ID tidak ada -> pesan validasi.
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', [])
            ->assertSessionHasErrors(['asm_id', 'area_id', 'start_date']);
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', [
                'asm_id' => 999999, 'area_id' => 999999, 'start_date' => '31/12/2026', 'end_date' => '2026-13-01',
            ])
            ->assertSessionHasErrors([
                'asm_id' => 'ASM harus akun ASM yang aktif dan sudah disetujui.',
                'area_id' => 'Area harus area yang aktif.',
                'start_date' => 'Format tanggal mulai tidak valid.',
                'end_date' => 'Format tanggal selesai tidak valid.',
            ]);
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', ['asm_id' => ['x'], 'area_id' => 'abc', 'start_date' => ['2026-01-01']])
            ->assertSessionHasErrors(['asm_id', 'area_id', 'start_date']);

        $rotation = AsmAreaRotation::first();
        $this->actingAs($this->master)->from('/')->patch("/master/asm-rotations/{$rotation->id}/end", ['end_date' => 'bukan'])
            ->assertSessionHasErrors(['end_date' => 'Format tanggal selesai tidak valid.']);
    }

    public function test_inactive_asm_and_area_are_rejected_and_not_offered(): void
    {
        $inactiveAsm = User::factory()->asm()->inactive()->create(['name' => 'Zaki Nonaktif']);
        $inactiveArea = Area::factory()->create(['name' => 'Area Tutup', 'is_active' => false]);
        $asm = User::factory()->asm()->create();

        $this->actingAs($this->master)->get('/master/asm-rotations/create')
            ->assertOk()
            ->assertViewHas('asmOptions', fn ($o) => ! array_key_exists((string) $inactiveAsm->id, $o) && array_key_exists((string) $asm->id, $o))
            ->assertViewHas('areaOptions', fn ($o) => ! array_key_exists((string) $inactiveArea->id, $o))
            ->assertDontSee('Zaki Nonaktif')
            ->assertDontSee('Area Tutup');

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', ['asm_id' => $inactiveAsm->id, 'area_id' => $this->mojosari->id, 'start_date' => F::day(0)])
            ->assertSessionHasErrors(['asm_id' => 'ASM harus akun ASM yang aktif dan sudah disetujui.']);
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', ['asm_id' => $asm->id, 'area_id' => $inactiveArea->id, 'start_date' => F::day(0)])
            ->assertSessionHasErrors(['area_id' => 'Area harus area yang aktif.']);

        // Rotasi akan datang: mengganti ke ASM / area nonaktif lewat request langsung juga ditolak.
        $scheduled = AsmAreaRotation::factory()->create([
            'asm_id' => $asm->id, 'area_id' => $this->mojosari->id, 'start_date' => F::day(40), 'end_date' => null,
        ]);
        $this->actingAs($this->master)->from('/')
            ->put("/master/asm-rotations/{$scheduled->id}", ['asm_id' => $inactiveAsm->id, 'area_id' => $inactiveArea->id, 'start_date' => F::day(40)])
            ->assertSessionHasErrors(['asm_id', 'area_id']);
        $this->assertSame([$asm->id, $this->mojosari->id], [$scheduled->fresh()->asm_id, $scheduled->fresh()->area_id]);
    }

    public function test_asm_scope_follows_create_update_and_delete(): void
    {
        $asm = User::factory()->asm()->create(['name' => 'Gilang']);
        $scope = fn () => AsmScope::for($asm->fresh())->areaIds();
        $this->assertSame([], $scope());

        // Dibuat (berjalan hari ini) -> ASM melihat area itu.
        $this->actingAs($this->master)->post('/master/asm-rotations', [
            'asm_id' => $asm->id, 'area_id' => $this->mojosari->id, 'start_date' => F::day(-3), 'end_date' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame([$this->mojosari->id], $scope());
        $rotation = AsmAreaRotation::where('asm_id', $asm->id)->firstOrFail();

        // Diakhiri kemarin lewat ubah (rotasi berjalan: tanggal selesai) -> selesai, tidak terlihat.
        $this->actingAs($this->master)->put("/master/asm-rotations/{$rotation->id}", ['end_date' => F::day(-1)])
            ->assertSessionHasNoErrors();
        $this->assertSame([], $scope());

        // Rotasi selesai diubah lagi (tanggal selesai jadi besok) -> berjalan lagi.
        $this->actingAs($this->master)->put("/master/asm-rotations/{$rotation->id}", [
            'asm_id' => $asm->id, 'area_id' => $this->sooko->id, 'start_date' => F::day(-3), 'end_date' => F::day(1),
        ])->assertSessionHasNoErrors();
        $this->assertSame([$this->sooko->id], $scope());

        // Dihapus (soft delete) -> tidak dipakai AsmScope, tetap ada di database.
        $this->actingAs($this->master)->delete("/master/asm-rotations/{$rotation->id}")->assertSessionHas('success');
        $this->assertSame([], $scope());
        $this->assertSoftDeleted($rotation);

        // Panel ASM ikut: tanpa area, dashboard ASM tidak menampilkan data area itu.
        $this->assertFalse(AsmScope::for($asm->fresh())->owns($this->sooko->id));
    }

    public function test_non_master_roles_are_forbidden(): void
    {
        foreach (['asm', 'sales', 'logistik'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $rotation = AsmAreaRotation::first();

            $this->actingAs($user)->get('/master/asm-rotations')->assertForbidden();
            $this->actingAs($user)->get('/master/asm-rotations/create')->assertForbidden();
            $this->actingAs($user)->post('/master/asm-rotations', [])->assertForbidden();
            $this->actingAs($user)->put("/master/asm-rotations/{$rotation->id}", [])->assertForbidden();
            $this->actingAs($user)->delete("/master/asm-rotations/{$rotation->id}")->assertForbidden();
        }
        $this->assertSame(24, AsmAreaRotation::count());
    }
}
