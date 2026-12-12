<?php

namespace Tests\Feature\Asm;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use App\Services\ApprovalInboxService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Akun Sales (ASM): ajukan, batasan area & kepemilikan, revisi akun ditolak.
 */
class SalesAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private Area $kota;

    private Area $lain;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->lain = Area::factory()->create(['name' => 'Area Lain']);
        $this->asm = User::factory()->asm()->create(['area_id' => null]);
        AsmAreaRotation::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'start_date' => '2026-11-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return $override + [
            'name' => 'Rina Kartika',
            'username' => 'sales.rina',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'nickname' => 'Rina',
            'nik' => '3516014403950001',
            'email' => 'rina@contoh.test',
            'phone' => '081234567890',
            'position' => '',
            'area_id' => $this->kota->id,
            'joined_at' => '2026-11-01',
            'bni_account_number' => '0291847561',
        ];
    }

    private function rejectedSales(?User $asm = null): User
    {
        $asm ??= $this->asm;

        return User::factory()->rejected('Foto KTP buram, mohon unggah ulang.')->create([
            'asm_id' => $asm->id, 'created_by' => $asm->id, 'area_id' => $this->kota->id, 'name' => 'Ditolak Satu',
        ]);
    }

    public function test_asm_submits_sales_as_pending(): void
    {
        $this->actingAs($this->asm)->get(route('asm.sales-accounts.create'))->assertOk()
            ->assertSee('Data kepegawaian')
            ->assertDontSee('name="role"', false)
            ->assertDontSee('name="asm_id"', false)
            ->assertDontSee('name="is_active"', false)
            ->assertDontSee('Area Lain');

        $response = $this->actingAs($this->asm)->post(route('asm.sales-accounts.store'), $this->payload([
            // Upaya mengatur field terlarang diabaikan.
            'role' => 'master', 'asm_id' => 999, 'approval_status' => 'approved', 'is_active' => 0,
        ]));

        $sales = User::where('username', 'sales.rina')->firstOrFail();
        $response->assertRedirect(route('asm.sales-accounts.show', $sales))
            ->assertSessionHas('success', 'Akun sales.rina diajukan. Menunggu persetujuan Master.');

        $this->assertSame(User::ROLE_SALES, $sales->role);
        $this->assertSame($this->asm->id, $sales->asm_id);
        $this->assertSame($this->asm->id, $sales->created_by);
        $this->assertSame(User::APPROVAL_PENDING, $sales->approval_status);
        $this->assertTrue($sales->is_active);
        $this->assertSame('Sales', $sales->position);
        $this->assertSame($this->kota->id, $sales->area_id);

        // Muncul di Approval master; belum bisa login.
        $this->assertSame(1, app(ApprovalInboxService::class)->pendingCounts()['sales_account']);
        auth()->logout();
        $this->post('/login', ['username' => 'sales.rina', 'password' => 'password123'])->assertSessionHasErrors('username');
    }

    public function test_area_outside_asm_areas_is_rejected(): void
    {
        $this->actingAs($this->asm)->post(route('asm.sales-accounts.store'), $this->payload(['area_id' => $this->lain->id]))
            ->assertSessionHasErrors(['area_id' => 'Area tugas harus salah satu area Anda.']);
        $this->actingAs($this->asm)->post(route('asm.sales-accounts.store'), $this->payload(['area_id' => '']))
            ->assertSessionHasErrors(['area_id' => 'Pilih area tugas.']);
        $this->assertSame(0, User::where('role', 'sales')->count());
    }

    public function test_master_validation_rules_apply(): void
    {
        User::factory()->create(['username' => 'sales.rina']);

        $this->actingAs($this->asm)->post(route('asm.sales-accounts.store'), $this->payload(['nik' => '123', 'password_confirmation' => 'beda']))
            ->assertSessionHasErrors(['username' => 'Username ini sudah dipakai.', 'nik' => 'NIK harus terdiri dari 16 digit angka.', 'password']);
    }

    public function test_asm_without_area_cannot_add(): void
    {
        $lonely = User::factory()->asm()->create();

        $this->actingAs($lonely)->get(route('asm.sales-accounts.index'))->assertOk()
            ->assertSee('Anda belum ditugaskan ke area mana pun. Hubungi Master.')
            ->assertSee('aria-disabled="true"', false);
        $this->actingAs($lonely)->get(route('asm.sales-accounts.create'))
            ->assertRedirect(route('asm.sales-accounts.index'))
            ->assertSessionHas('error', 'Anda belum ditugaskan ke area mana pun. Hubungi Master.');
        $this->actingAs($lonely)->post(route('asm.sales-accounts.store'), $this->payload())->assertSessionHasErrors('area_id');
    }

    public function test_index_lists_only_own_sales_with_stats(): void
    {
        $mine = User::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'name' => 'Sales Saya']);
        User::factory()->pending()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id, 'name' => 'Sales Tunggu']);
        $this->rejectedSales();
        User::factory()->create(['asm_id' => User::factory()->asm()->create()->id, 'name' => 'Sales Orang Lain']);

        $response = $this->actingAs($this->asm)->get(route('asm.sales-accounts.index'))->assertOk()
            ->assertSee('Akun Sales')
            ->assertSee('Ajukan dan pantau akun sales di area Anda.')
            ->assertSee('Sales Saya')
            ->assertDontSee('Sales Orang Lain')
            ->assertSee(route('asm.sales-accounts.edit', User::where('name', 'Ditolak Satu')->first()))
            ->assertDontSee(route('asm.sales-accounts.edit', $mine));
        $this->assertSame(['total' => 3, 'approved' => 1, 'pending' => 1, 'rejected' => 1], $response->viewData('stats'));

        $names = fn (array $q) => collect($this->actingAs($this->asm)->get(route('asm.sales-accounts.index', $q))->viewData('sales')->items())->pluck('name')->all();
        // Filter approval memakai parameter "approval"; "status" = aktif/nonaktif.
        $this->assertSame(['Sales Tunggu'], $names(['approval' => 'pending']));
        $this->assertSame(['Ditolak Satu', 'Sales Tunggu', 'Sales Saya'], $names(['status' => 'aktif']));
        $this->assertSame([], $names(['status' => 'nonaktif']));
        $this->assertSame(['Sales Saya'], $names(['q' => 'saya']));
    }

    public function test_index_pagination_numbering_filters_and_empty_state(): void
    {
        // Kosong.
        $this->actingAs($this->asm)->get(route('asm.sales-accounts.index'))->assertOk()
            ->assertSee('Belum ada akun sales.')
            ->assertDontSee('data-pagination', false)
            ->assertViewHas('sales', fn ($p) => $p->total() === 0);

        // 17 akun: halaman 1 = 15 (No 1–15), halaman 2 = 2 (No 16–17).
        foreach (range(1, 17) as $i) {
            User::factory()->pending()->create([
                'asm_id' => $this->asm->id, 'area_id' => $this->kota->id,
                'name' => sprintf('Sales %02d', $i), 'created_at' => now()->subMinutes(100 - $i),
            ]);
        }

        $page1 = $this->actingAs($this->asm)->get(route('asm.sales-accounts.index'))->assertOk();
        $this->assertInstanceOf(\Illuminate\Pagination\LengthAwarePaginator::class, $page1->viewData('sales'));
        $this->assertSame(15, $page1->viewData('sales')->count());
        $page1->assertSee('Menampilkan 1–15 dari 17 akun')
            ->assertSee(route('asm.sales-accounts.index', ['page' => 2]), false);

        $page2 = $this->actingAs($this->asm)->get(route('asm.sales-accounts.index', ['page' => 2]))->assertOk();
        $this->assertSame(16, $page2->viewData('sales')->firstItem());
        preg_match_all('~<td class="py-3 pl-6 pr-3 tabular-nums[^"]*">(\d+)</td>~', $page2->getContent(), $no);
        $this->assertSame(['16', '17'], $no[1]);

        // Dengan filter: query string ikut ke link halaman berikutnya.
        $filtered = $this->actingAs($this->asm)->get(route('asm.sales-accounts.index', ['approval' => 'pending', 'area' => $this->kota->id]))->assertOk();
        $filtered->assertSee('Menampilkan 1–15 dari 17 akun')->assertSee('Hapus filter');
        $this->assertStringContainsString('approval=pending', $filtered->viewData('sales')->url(2));
        $this->assertStringContainsString('area='.$this->kota->id, $filtered->viewData('sales')->url(2));

        // Filter tanpa hasil.
        $this->actingAs($this->asm)->get(route('asm.sales-accounts.index', ['approval' => 'rejected']))->assertOk()
            ->assertSee('Tidak ada akun yang cocok dengan filter.');
    }

    public function test_other_asm_sales_are_404(): void
    {
        $foreign = $this->rejectedSales(User::factory()->asm()->create());
        $master = User::factory()->master()->create(); // bukan sales

        $this->actingAs($this->asm)->get(route('asm.sales-accounts.show', $foreign))->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.sales-accounts.edit', $foreign))->assertNotFound();
        $this->actingAs($this->asm)->put(route('asm.sales-accounts.update', $foreign), $this->payload())->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.sales-accounts.show', $master))->assertNotFound();
        $this->assertSame(User::APPROVAL_REJECTED, $foreign->fresh()->approval_status);
    }

    public function test_revision_only_for_rejected_and_resets_to_pending(): void
    {
        $approved = User::factory()->create(['asm_id' => $this->asm->id, 'area_id' => $this->kota->id]);
        $this->actingAs($this->asm)->get(route('asm.sales-accounts.edit', $approved))
            ->assertRedirect(route('asm.sales-accounts.show', $approved))
            ->assertSessionHas('error', 'Hanya akun yang ditolak yang bisa direvisi.');
        $this->actingAs($this->asm)->put(route('asm.sales-accounts.update', $approved), $this->payload(['username' => $approved->username, 'nik' => '']))
            ->assertSessionHas('error');
        $this->assertSame(User::APPROVAL_APPROVED, $approved->fresh()->approval_status);

        $rejected = $this->rejectedSales();
        $nikHash = $rejected->nik_hash;
        $this->actingAs($this->asm)->get(route('asm.sales-accounts.edit', $rejected))->assertOk()
            ->assertSee('Foto KTP buram, mohon unggah ulang.')
            ->assertSee('Ajukan ulang');

        $this->actingAs($this->asm)->put(route('asm.sales-accounts.update', $rejected), $this->payload([
            'username' => $rejected->username, 'name' => 'Ditolak Diperbaiki', 'nik' => '', 'password' => '', 'password_confirmation' => '',
        ]))->assertRedirect(route('asm.sales-accounts.show', $rejected))
            ->assertSessionHas('success', "Akun {$rejected->username} diajukan. Menunggu persetujuan Master.");

        $fresh = $rejected->fresh();
        $this->assertSame(User::APPROVAL_PENDING, $fresh->approval_status);
        $this->assertNull($fresh->rejection_note);
        $this->assertNull($fresh->approved_by);
        $this->assertSame('Ditolak Diperbaiki', $fresh->name);
        $this->assertSame($nikHash, $fresh->nik_hash); // NIK kosong = tidak diubah
        $this->assertSame(1, app(ApprovalInboxService::class)->pendingCounts()['sales_account']);
    }

    public function test_detail_page_shows_status_card(): void
    {
        $rejected = $this->rejectedSales();

        $this->actingAs($this->asm)->get(route('asm.sales-accounts.show', $rejected))->assertOk()
            ->assertSee('Status pengajuan')
            ->assertSee('Ditolak')
            ->assertSee('Foto KTP buram, mohon unggah ulang.')
            ->assertSee('Revisi');
    }

    public function test_menu_shows_sales_accounts(): void
    {
        $html = $this->actingAs($this->asm)->get(route('asm.dashboard'))->getContent();

        preg_match('~<nav[^>]*aria-label="Navigasi master"[^>]*>(.*?)</nav>~s', $html, $sidebar);
        $this->assertStringContainsString('aria-label="Akun Sales"', $sidebar[1]);
        $this->assertStringContainsString('Penugasan', $sidebar[1]);
        preg_match('~<div id="master-more-sheet".*?data-testid="sheet-logout"~s', $html, $sheet);
        $this->assertStringContainsString('Akun Sales', $sheet[0]);
        $this->assertStringContainsString(route('asm.sales-accounts.index'), $sheet[0]);
    }

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return ['master' => ['master'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_get_403(string $role): void
    {
        $user = User::factory()->state(['role' => $role, 'asm_id' => null])->create();

        $this->actingAs($user)->get(route('asm.sales-accounts.index'))->assertForbidden();
        $this->actingAs($user)->get(route('asm.sales-accounts.create'))->assertForbidden();
        $this->actingAs($user)->post(route('asm.sales-accounts.store'), $this->payload())->assertForbidden();
    }
}
