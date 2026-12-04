<?php

namespace Tests\Feature\Master;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Area;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create(['name' => 'Master', 'username' => 'master']);
        $this->area = Area::factory()->create(['name' => 'Kota Mojokerto']);
    }

    /**
     * Field kepegawaian wajib (dipakai di payload tambah & ubah).
     *
     * @return array<string, mixed>
     */
    private function employeeFields(): array
    {
        return [
            'phone' => '081234567890',
            'area_id' => $this->area->id,
            'joined_at' => '2026-01-15',
        ];
    }

    /**
     * Payload form tambah (default: akun ASM).
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Rudi Hartono',
            'username' => 'asm.rudi',
            'phone' => '081234567890',
            'role' => 'asm',
            'is_active' => '1',
            'nik' => '3516012345670001',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ] + $this->employeeFields();
    }

    /**
     * Payload form ubah untuk akun yang sudah ada.
     *
     * @return array<string, mixed>
     */
    private function updatePayload(User $user, array $overrides = []): array
    {
        return $overrides + [
            'name' => $user->name,
            'username' => $user->username,
            'is_active' => '1',
        ] + $this->employeeFields();
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    public function test_list_shows_only_asm_and_logistik(): void
    {
        $asm = User::factory()->asm()->create(['name' => 'Rudi Hartono', 'username' => 'asm.selatan']);
        User::factory()->create(['name' => 'Dewi Lestari', 'username' => 'sales.dewi', 'asm_id' => $asm->id]);
        User::factory()->logistik()->create(['name' => 'Lukman Gudang', 'username' => 'logistik.lukman']);
        User::factory()->master()->create(['username' => 'master.kedua']);

        $response = $this->actingAs($this->master)->get('/master/users');

        $response->assertOk();
        $response->assertSee('Kelola akun Area Sales Manager dan Logistik.');
        $response->assertSee('Rudi Hartono');
        $response->assertSee('Lukman Gudang');
        $response->assertSee('2 dari 2 pengguna');
        $response->assertSee('Tambah Pengguna');
        $response->assertDontSee('Dewi Lestari');
        $response->assertDontSee('sales.dewi');
        $response->assertDontSee('master.kedua');
        // Tanpa tab dan tanpa filter ASM atasan.
        $response->assertDontSee('aria-label="Filter role"', false);
        $response->assertDontSee('id="filter-asm"', false);
    }

    public function test_sales_accounts_cannot_be_accessed_through_user_pages(): void
    {
        $asm = User::factory()->asm()->create();
        $sales = User::factory()->create(['asm_id' => $asm->id, 'name' => 'Dewi Lestari']);

        $this->actingAs($this->master)->get("/master/users/{$sales->id}")->assertNotFound();
        $this->actingAs($this->master)->get("/master/users/{$sales->id}/edit")->assertNotFound();
        $this->actingAs($this->master)->put("/master/users/{$sales->id}", $this->updatePayload($sales, ['name' => 'Diubah']))->assertNotFound();
        $this->actingAs($this->master)->patch("/master/users/{$sales->id}/status")->assertNotFound();
        $this->actingAs($this->master)->delete("/master/users/{$sales->id}")->assertNotFound();
        $this->actingAs($this->master)->put("/master/users/{$sales->id}/password", [
            'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertNotFound();

        $sales->refresh();
        $this->assertSame('Dewi Lestari', $sales->name);
        $this->assertTrue($sales->is_active);
        $this->assertNotSoftDeleted($sales);
        $this->assertTrue(Hash::check('password', $sales->password));
    }

    #[DataProvider('nonMasterRoles')]
    public function test_non_master_roles_get_forbidden(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $other = User::factory()->asm()->create();

        $this->actingAs($user)->get('/master/users')->assertForbidden();
        $this->actingAs($user)->get('/master/users/create')->assertForbidden();
        $this->actingAs($user)->post('/master/users', $this->payload())->assertForbidden();
        $this->actingAs($user)->get("/master/users/{$other->id}")->assertForbidden();
        $this->actingAs($user)->patch("/master/users/{$other->id}/status")->assertForbidden();
        $this->actingAs($user)->delete("/master/users/{$other->id}")->assertForbidden();
        $this->actingAs($user)->get('/master/dashboard')->assertForbidden();
        $this->actingAs($user)->get('/master/areas')->assertForbidden();

        $this->assertNotSoftDeleted($other);
        $this->assertTrue($other->fresh()->is_active);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonMasterRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/master/users')->assertRedirect(route('login'));
    }

    public function test_master_account_cannot_be_accessed_through_user_pages(): void
    {
        $otherMaster = User::factory()->master()->create();

        foreach ([$this->master, $otherMaster] as $target) {
            $this->actingAs($this->master)->get("/master/users/{$target->id}")->assertNotFound();
            $this->actingAs($this->master)->get("/master/users/{$target->id}/edit")->assertNotFound();
            $this->actingAs($this->master)->put("/master/users/{$target->id}", $this->payload())->assertNotFound();
            $this->actingAs($this->master)->patch("/master/users/{$target->id}/status")->assertNotFound();
            $this->actingAs($this->master)->delete("/master/users/{$target->id}")->assertNotFound();
            $this->actingAs($this->master)->put("/master/users/{$target->id}/password", [
                'password' => 'baru12345', 'password_confirmation' => 'baru12345',
            ])->assertNotFound();

            $this->assertTrue($target->fresh()->is_active);
            $this->assertSame('master', $target->fresh()->role);
            $this->assertNotSoftDeleted($target);
        }
    }

    // ---------------------------------------------------------------------
    // Tambah
    // ---------------------------------------------------------------------

    public function test_master_can_create_asm(): void
    {
        $this->travelTo(now()->startOfMinute());

        $response = $this->actingAs($this->master)->post('/master/users', $this->payload([
            'username' => '  ASM.Selatan ',
            'phone' => '0812-3456-7890',
            'asm_id' => '999', // diabaikan: tidak ada field ASM atasan
        ]));

        $response->assertRedirect(route('master.users.index'));
        $response->assertSessionHas('success', 'Pengguna asm.selatan berhasil ditambahkan.');

        $asm = User::where('username', 'asm.selatan')->firstOrFail();
        $this->assertSame('asm', $asm->role);
        $this->assertNull($asm->asm_id);
        $this->assertSame('081234567890', $asm->phone);
        $this->assertSame('Area Sales Manager', $asm->position);
        $this->assertTrue($asm->is_active);
        $this->assertTrue(Hash::check('rahasia123', $asm->password));

        // Akun buatan master langsung disetujui.
        $this->assertSame('approved', $asm->approval_status);
        $this->assertSame($this->master->id, $asm->approved_by);
        $this->assertTrue($asm->approved_at->equalTo(now()));
        $this->assertSame($this->master->id, $asm->created_by);
    }

    public function test_master_can_create_logistik_with_or_without_area(): void
    {
        $this->actingAs($this->master)
            ->post('/master/users', $this->payload([
                'name' => 'Lukman Gudang', 'username' => 'logistik.lukman', 'role' => 'logistik', 'area_id' => '',
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Pengguna logistik.lukman berhasil ditambahkan.');

        $logistik = User::where('username', 'logistik.lukman')->firstOrFail();
        $this->assertSame('logistik', $logistik->role);
        $this->assertTrue($logistik->isLogistik());
        $this->assertNull($logistik->area_id);
        $this->assertNull($logistik->asm_id);
        $this->assertSame('Staff Logistik', $logistik->position);
        $this->assertSame('approved', $logistik->approval_status);
        $this->assertSame($this->master->id, $logistik->approved_by);
        $this->assertNotNull($logistik->approved_at);
        $this->assertSame($this->master->id, $logistik->created_by);

        // Dengan area juga boleh.
        $this->actingAs($this->master)
            ->post('/master/users', $this->payload([
                'username' => 'logistik.dua', 'role' => 'logistik', 'nik' => '3516012345670002', 'position' => 'Kepala Gudang',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->area->id, User::where('username', 'logistik.dua')->first()->area_id);
        $this->assertSame('Kepala Gudang', User::where('username', 'logistik.dua')->first()->position);
    }

    public function test_area_is_optional_for_asm(): void
    {
        // Area kerja ASM per periode diatur lewat menu Rotasi Area ASM.
        $this->actingAs($this->master)->from('/master/users/create')
            ->post('/master/users', $this->payload(['area_id' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull(User::where('username', 'asm.rudi')->firstOrFail()->area_id);

        $this->actingAs($this->master)->get('/master/users/create')
            ->assertSee('Area kerja ASM diatur lewat menu Rotasi Area ASM.');
    }

    public function test_role_validation_rejects_sales(): void
    {
        $asm = User::factory()->asm()->create();

        $this->actingAs($this->master)->from('/master/users/create')
            ->post('/master/users', $this->payload([
                'username' => 'sales.andi', 'role' => 'sales', 'asm_id' => $asm->id,
            ]))
            ->assertRedirect('/master/users/create')
            ->assertSessionHasErrors(['role' => 'Role harus ASM atau Logistik.']);

        $this->assertDatabaseMissing('users', ['username' => 'sales.andi']);
    }

    public function test_new_user_can_be_created_as_inactive(): void
    {
        $this->actingAs($this->master)
            ->post('/master/users', $this->payload(['is_active' => '0']))
            ->assertSessionHasNoErrors();

        $this->assertFalse(User::where('username', 'asm.rudi')->first()->is_active);
    }

    public function test_create_page_offers_only_asm_and_logistik(): void
    {
        $response = $this->actingAs($this->master)->get('/master/users/create');

        $response->assertOk();
        $response->assertSee('Area Sales Manager');
        $response->assertSee('value="asm"', false);
        $response->assertSee('value="logistik"', false);
        $response->assertDontSee('value="sales"', false);
        $response->assertSee('(opsional)');
        // Tidak ada field ASM atasan.
        $response->assertDontSee('name="asm_id"', false);
        $response->assertDontSee('ASM atasan');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidUsernames(): array
    {
        return [
            'terlalu pendek' => ['abc', 'Username minimal 4 karakter.'],
            'terlalu panjang' => [str_repeat('a', 31), 'Username maksimal 30 karakter.'],
            'karakter terlarang' => ['sales-andi', 'Username hanya boleh berisi huruf kecil, angka, titik, dan underscore.'],
            'spasi' => ['sales andi', 'Username hanya boleh berisi huruf kecil, angka, titik, dan underscore.'],
            'kosong' => ['', 'Username wajib diisi.'],
        ];
    }

    #[DataProvider('invalidUsernames')]
    public function test_username_format_is_validated(string $username, string $message): void
    {
        $this->actingAs($this->master)->from('/master/users/create')
            ->post('/master/users', $this->payload(['username' => $username]))
            ->assertSessionHasErrors(['username' => $message]);
    }

    public function test_username_must_be_unique_case_insensitive(): void
    {
        User::factory()->asm()->create(['username' => 'asm.selatan']);

        $this->actingAs($this->master)->from('/master/users/create')
            ->post('/master/users', $this->payload(['username' => 'ASM.Selatan']))
            ->assertSessionHasErrors(['username' => 'Username ini sudah dipakai.']);

        // Username milik akun master & akun sales juga tidak boleh dipakai.
        User::factory()->create(['username' => 'sales.dewi']);
        foreach (['master', 'sales.dewi'] as $taken) {
            $this->actingAs($this->master)->from('/master/users/create')
                ->post('/master/users', $this->payload(['username' => $taken]))
                ->assertSessionHasErrors(['username' => 'Username ini sudah dipakai.']);
        }
    }

    public function test_other_fields_are_validated_in_indonesian(): void
    {
        $this->actingAs($this->master)->from('/master/users/create')
            ->post('/master/users', $this->payload([
                'name' => str_repeat('a', 101),
                'phone' => '021555',
                'role' => 'master',
                'password' => 'pendek',
                'password_confirmation' => 'beda',
            ]))
            ->assertSessionHasErrors([
                'name' => 'Nama lengkap maksimal 100 karakter.',
                'phone' => 'Nomor handphone harus diawali 08 atau +62 dan terdiri dari 10–15 digit.',
                'role' => 'Role harus ASM atau Logistik.',
                'password' => 'Password minimal 8 karakter.',
            ]);

        $this->actingAs($this->master)->from('/master/users/create')
            ->post('/master/users', $this->payload(['password_confirmation' => 'beda12345']))
            ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak cocok.']);
    }

    // ---------------------------------------------------------------------
    // Ubah
    // ---------------------------------------------------------------------

    public function test_master_can_update_user_without_changing_password(): void
    {
        $logistik = User::factory()->logistik()->create(['username' => 'logistik.lama']);
        $oldHash = $logistik->password;

        $this->actingAs($this->master)->get("/master/users/{$logistik->id}/edit")
            ->assertOk()
            ->assertSee('Reset password')
            ->assertSee('Berikan password baru ini langsung kepada pengguna.');

        $this->actingAs($this->master)
            ->put("/master/users/{$logistik->id}", $this->updatePayload($logistik, [
                'name' => 'Nama Baru', 'username' => 'logistik.baru', 'phone' => '0812 3456 7890',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.users.index'))
            ->assertSessionHas('success', 'Pengguna logistik.baru berhasil diperbarui.');

        $logistik->refresh();
        $this->assertSame('Nama Baru', $logistik->name);
        $this->assertSame('logistik.baru', $logistik->username);
        $this->assertSame('081234567890', $logistik->phone);
        $this->assertSame($oldHash, $logistik->password);
    }

    public function test_user_can_keep_own_username_when_updating(): void
    {
        $asm = User::factory()->asm()->create(['username' => 'asm.tetap']);

        $this->actingAs($this->master)
            ->put("/master/users/{$asm->id}", $this->updatePayload($asm))
            ->assertSessionHasNoErrors();
    }

    #[DataProvider('roleChanges')]
    public function test_role_cannot_be_changed_through_edit_form(string $from, string $to): void
    {
        $user = User::factory()->create(['role' => $from]);

        $this->actingAs($this->master)
            ->put("/master/users/{$user->id}", $this->updatePayload($user, ['role' => $to]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.users.index'));

        $this->assertSame($from, $user->fresh()->role);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function roleChanges(): array
    {
        return [
            'asm -> logistik' => ['asm', 'logistik'],
            'asm -> sales' => ['asm', 'sales'],
            'logistik -> asm' => ['logistik', 'asm'],
            'logistik -> master' => ['logistik', 'master'],
        ];
    }

    public function test_asm_with_sales_can_still_be_updated(): void
    {
        // Aturan lama "ASM dengan bawahan tidak bisa diubah jadi sales" tidak berlaku lagi:
        // role dikunci, jadi ASM yang punya sales tetap bisa diubah datanya.
        $asm = User::factory()->asm()->create();
        User::factory()->count(2)->create(['asm_id' => $asm->id]);

        $this->actingAs($this->master)
            ->put("/master/users/{$asm->id}", $this->updatePayload($asm, ['name' => 'ASM Baru', 'role' => 'sales']))
            ->assertSessionHasNoErrors();

        $this->assertSame('ASM Baru', $asm->fresh()->name);
        $this->assertSame('asm', $asm->fresh()->role);
        $this->assertSame(2, $asm->sales()->count());
    }

    public function test_edit_form_shows_role_as_read_only_badge(): void
    {
        $logistik = User::factory()->logistik()->create();

        $response = $this->actingAs($this->master)->get("/master/users/{$logistik->id}/edit");

        $response->assertOk();
        $response->assertSee('Role tidak bisa diubah supaya data ASM dan Logistik tidak tercampur.');
        $response->assertSee('bg-amber-50 text-amber-800', false);
        $response->assertDontSee('name="role"', false);
        $response->assertDontSee('name="asm_id"', false);
        $response->assertSee('(opsional)');
    }

    // ---------------------------------------------------------------------
    // Status & password
    // ---------------------------------------------------------------------

    public function test_master_can_deactivate_and_activate_user(): void
    {
        $asm = User::factory()->asm()->create(['username' => 'asm.andi']);

        $this->actingAs($this->master)->from('/master/users?status=aktif&page=1')
            ->patch("/master/users/{$asm->id}/status")
            ->assertRedirect('/master/users?status=aktif&page=1') // kembali ke daftar dengan filter yang sama
            ->assertSessionHas('success', 'Pengguna asm.andi berhasil dinonaktifkan.');
        $this->assertFalse($asm->fresh()->is_active);

        $this->actingAs($this->master)
            ->patch("/master/users/{$asm->id}/status")
            ->assertSessionHas('success', 'Pengguna asm.andi berhasil diaktifkan.');
        $this->assertTrue($asm->fresh()->is_active);
    }

    public function test_list_shows_sales_count_for_asm(): void
    {
        $asm = User::factory()->asm()->create(['username' => 'asm.selatan']);
        User::factory()->count(2)->create(['asm_id' => $asm->id]);
        User::factory()->inactive()->create(['asm_id' => $asm->id]);
        User::factory()->create(['asm_id' => $asm->id])->delete(); // terhapus: tidak dihitung

        $response = $this->actingAs($this->master)->get('/master/users')
            ->assertOk()
            ->assertSee('3 sales')
            ->assertSee('ASM ini membawahi');

        // Data dialog konfirmasi untuk ASM ini membawa jumlah sales AKTIF (2, bukan 3).
        // (Js::from menulis tanda kutip sebagai ".)
        $this->assertMatchesRegularExpression('/asm\.selatan.{0,400}?activeSales\\\\u0022:2\b/s', $response->getContent());
    }

    public function test_master_can_reset_password(): void
    {
        $asm = User::factory()->asm()->create(['username' => 'asm.andi']);

        $this->actingAs($this->master)->from("/master/users/{$asm->id}/edit")
            ->put("/master/users/{$asm->id}/password", ['password' => 'pendek', 'password_confirmation' => 'pendek'])
            ->assertSessionHasErrorsIn('resetPassword', ['password' => 'Password baru minimal 8 karakter.']);

        $this->actingAs($this->master)
            ->put("/master/users/{$asm->id}/password", ['password' => 'passwordbaru', 'password_confirmation' => 'passwordbaru'])
            ->assertRedirect(route('master.users.edit', $asm))
            ->assertSessionHas('success', 'Password pengguna asm.andi berhasil direset.');

        $this->assertTrue(Hash::check('passwordbaru', $asm->fresh()->password));
    }

    // ---------------------------------------------------------------------
    // Login
    // ---------------------------------------------------------------------

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->inactive()->create(['username' => 'sales.andi']);

        $this->post('/login', ['username' => 'sales.andi', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => EnsureUserIsActive::MESSAGE]);

        $this->assertGuest();

        // Password salah tetap memakai pesan umum.
        $this->post('/login', ['username' => 'sales.andi', 'password' => 'salah'])
            ->assertSessionHasErrors(['username' => 'Username atau password salah.']);
    }

    public function test_pending_user_cannot_login(): void
    {
        User::factory()->pending()->create(['username' => 'sales.baru']);

        $this->post('/login', ['username' => 'sales.baru', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => 'Akun Anda masih menunggu persetujuan Master.']);

        $this->assertGuest();
    }

    public function test_rejected_user_cannot_login(): void
    {
        User::factory()->rejected()->create(['username' => 'sales.tolak']);

        $this->post('/login', ['username' => 'sales.tolak', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => 'Pengajuan akun Anda ditolak. Hubungi ASM Anda.']);

        $this->assertGuest();
    }

    public function test_logistik_is_redirected_to_logistik_dashboard_after_login(): void
    {
        $logistik = User::factory()->logistik()->create(['username' => 'logistik.lukman']);

        $this->post('/login', ['username' => 'logistik.lukman', 'password' => 'password'])
            ->assertRedirect(route('logistik.dashboard', absolute: false));

        $this->assertAuthenticatedAs($logistik);
        $this->get('/logistik/dashboard')->assertOk();
    }

    public function test_logged_in_user_is_logged_out_when_deactivated(): void
    {
        $sales = User::factory()->create();

        $this->actingAs($sales)->get('/sales/dashboard')->assertOk();

        $sales->update(['is_active' => false]);

        $this->actingAs($sales->fresh())->get('/sales/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => EnsureUserIsActive::MESSAGE]);

        $this->assertGuest();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function blockedApprovalStatuses(): array
    {
        return [
            'pending' => ['pending', 'Akun Anda masih menunggu persetujuan Master.'],
            'rejected' => ['rejected', 'Pengajuan akun Anda ditolak. Hubungi ASM Anda.'],
        ];
    }

    #[DataProvider('blockedApprovalStatuses')]
    public function test_logged_in_user_is_logged_out_when_not_approved(string $status, string $message): void
    {
        $sales = User::factory()->create();
        $this->actingAs($sales)->get('/sales/dashboard')->assertOk();

        $sales->update(['approval_status' => $status]);

        $this->actingAs($sales->fresh())->get('/sales/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => $message]);

        $this->assertGuest();
    }

    // ---------------------------------------------------------------------
    // Hapus (soft delete)
    // ---------------------------------------------------------------------

    public function test_master_can_soft_delete_user_and_it_disappears_from_list(): void
    {
        $logistik = User::factory()->logistik()->create(['name' => 'Lukman Gudang', 'username' => 'logistik.lukman']);

        $this->actingAs($this->master)->get("/master/users/{$logistik->id}")
            ->assertOk()
            ->assertSee('Hapus')
            ->assertSee('Akun tidak akan muncul lagi di daftar dan tidak bisa login. Riwayat datanya tetap tersimpan.');

        // Dari halaman detail -> kembali ke daftar.
        $this->actingAs($this->master)->from("/master/users/{$logistik->id}")
            ->delete("/master/users/{$logistik->id}")
            ->assertRedirect(route('master.users.index'))
            ->assertSessionHas('success', 'Pengguna logistik.lukman berhasil dihapus.');

        $this->assertSoftDeleted($logistik);
        $this->assertDatabaseHas('users', ['id' => $logistik->id, 'username' => 'logistik.lukman']);

        $this->actingAs($this->master)->get('/master/users')
            ->assertOk()
            ->assertDontSee('Lukman Gudang');
        $this->actingAs($this->master)->get("/master/users/{$logistik->id}")->assertNotFound();
        $this->actingAs($this->master)->get("/master/users/{$logistik->id}/edit")->assertNotFound();
        $this->actingAs($this->master)->delete("/master/users/{$logistik->id}")->assertNotFound();
    }

    public function test_delete_from_list_keeps_filters(): void
    {
        $logistik = User::factory()->logistik()->create();

        $this->actingAs($this->master)->from('/master/users?role=logistik&status=aktif')
            ->delete("/master/users/{$logistik->id}")
            ->assertRedirect('/master/users?role=logistik&status=aktif');

        $this->assertSoftDeleted($logistik);
    }

    public function test_deleted_user_cannot_login(): void
    {
        $asm = User::factory()->asm()->create(['username' => 'asm.hapus']);

        $this->actingAs($this->master)->delete("/master/users/{$asm->id}");
        $this->assertSoftDeleted($asm);
        $this->post('/logout');

        // Pesan sama dengan username/password salah.
        $this->post('/login', ['username' => 'asm.hapus', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_logged_in_user_loses_access_after_being_deleted(): void
    {
        $logistik = User::factory()->logistik()->create();
        $this->actingAs($logistik)->get('/logistik/dashboard')->assertOk();

        $logistik->delete();

        // Model yang masih menempel di guard (mis. sesi lama) langsung dikeluarkan.
        $this->actingAs($logistik)->get('/logistik/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_asm_with_sales_cannot_be_deleted(): void
    {
        $asm = User::factory()->asm()->create();
        User::factory()->count(2)->create(['asm_id' => $asm->id]);
        User::factory()->inactive()->create(['asm_id' => $asm->id]);
        // Sales yang sudah dihapus tidak dihitung.
        User::factory()->create(['asm_id' => $asm->id])->delete();

        $this->actingAs($this->master)->from("/master/users/{$asm->id}")
            ->delete("/master/users/{$asm->id}")
            ->assertRedirect("/master/users/{$asm->id}")
            ->assertSessionHas('error', 'ASM ini masih membawahi 3 sales. Pindahkan sales-nya dulu.');

        $this->assertNotSoftDeleted($asm);

        // Pesan gagal tampil di halaman berikutnya.
        $this->actingAs($this->master)->get("/master/users/{$asm->id}")
            ->assertOk()
            ->assertSee('ASM ini masih membawahi 3 sales. Pindahkan sales-nya dulu.');
    }

    public function test_asm_whose_sales_are_all_deleted_can_be_deleted(): void
    {
        $asm = User::factory()->asm()->create();
        User::factory()->create(['asm_id' => $asm->id])->delete();

        $this->actingAs($this->master)->delete("/master/users/{$asm->id}")
            ->assertSessionHas('success');

        $this->assertSoftDeleted($asm);
    }

    public function test_username_of_deleted_user_is_still_taken(): void
    {
        $old = User::factory()->asm()->create(['username' => 'asm.lama']);
        $old->delete();

        $this->actingAs($this->master)->from('/master/users/create')
            ->post('/master/users', $this->payload(['username' => 'asm.lama']))
            ->assertSessionHasErrors(['username' => 'Username ini sudah dipakai.']);

        // Juga saat mengubah username akun lain.
        $other = User::factory()->logistik()->create();
        $this->actingAs($this->master)->from("/master/users/{$other->id}/edit")
            ->put("/master/users/{$other->id}", $this->updatePayload($other, ['username' => 'asm.lama']))
            ->assertSessionHasErrors(['username' => 'Username ini sudah dipakai.']);

        $this->assertSame(1, User::withTrashed()->where('username', 'asm.lama')->count());
    }

    public function test_nik_of_deleted_user_is_still_taken(): void
    {
        $old = User::factory()->asm()->create(['nik' => '3516012345670001']);
        $old->delete();

        $this->actingAs($this->master)->from('/master/users/create')
            ->post('/master/users', $this->payload(['nik' => '3516012345670001']))
            ->assertSessionHasErrors(['nik' => 'NIK sudah terdaftar pada pengguna lain.']);
    }

    // ---------------------------------------------------------------------
    // Daftar: filter & paginasi
    // ---------------------------------------------------------------------

    public function test_list_can_be_filtered_and_paginated(): void
    {
        User::factory()->asm()->create(['name' => 'Rudi Hartono', 'phone' => '0811222333444']);
        User::factory()->asm()->inactive()->create(['name' => 'Agus Prasetyo']);
        User::factory()->logistik()->create(['name' => 'Lukman Gudang']);

        $get = fn (string $query) => $this->actingAs($this->master)->get('/master/users?'.$query)->assertOk();

        $get('q=rudi')->assertSee('Rudi Hartono')->assertDontSee('Agus Prasetyo')->assertSee('pengguna');
        $get('q=0811222')->assertSee('Rudi Hartono')->assertDontSee('Agus Prasetyo');
        $get('status=nonaktif')->assertSee('Agus Prasetyo')->assertDontSee('Rudi Hartono');
        $get('q=tidakada')->assertSee('Tidak ada pengguna yang cocok dengan filter.');
        // Nilai role yang tidak dikelola di sini diabaikan.
        $get('role=sales')->assertSee('Rudi Hartono')->assertSee('Lukman Gudang')->assertSee('pengguna');

        // Filter tetap terbawa di tautan paginasi.
        User::factory()->count(15)->asm()->create();
        $this->actingAs($this->master)->get('/master/users?role=asm')
            ->assertOk()
            ->assertSee('Berikutnya')
            ->assertSee('role=asm&amp;page=2', false);
    }

    public function test_role_filter_logistik_works(): void
    {
        $asm = User::factory()->asm()->create(['name' => 'Rudi Hartono']);
        User::factory()->create(['name' => 'Dewi Lestari', 'asm_id' => $asm->id, 'role' => 'sales']);
        User::factory()->logistik()->create(['name' => 'Lukman Gudang']);

        $response = $this->actingAs($this->master)->get('/master/users?role=logistik');

        $response->assertOk()
            ->assertSee('Lukman Gudang')
            ->assertSee('font-bold text-amber-700 dark:text-amber-400', false)
            ->assertDontSee('Rudi Hartono')
            ->assertDontSee('Dewi Lestari')
            ->assertSee('pengguna') // Summary harus ada kata "pengguna"
            ->assertSee('<option value="logistik" selected>Logistik</option>', false);

        $this->actingAs($this->master)->get('/master/users?role=asm')
            ->assertSee('Rudi Hartono')
            ->assertSee('font-bold text-blue-700 dark:text-blue-400', false)
            ->assertDontSee('Lukman Gudang');
    }

    public function test_list_shows_delete_action(): void
    {
        User::factory()->logistik()->create(['username' => 'logistik.lukman']);

        $this->actingAs($this->master)->get('/master/users')
            ->assertOk()
            ->assertSee('aria-label="Hapus logistik.lukman"', false)
            ->assertSee('Akun tidak akan muncul lagi di daftar dan tidak bisa login. Riwayat datanya tetap tersimpan.')
            ->assertSee('deleteUrl', false);
    }

    public function test_empty_state_when_there_are_no_users(): void
    {
        // Akun sales saja tidak dihitung di halaman ini.
        User::factory()->create();

        $this->actingAs($this->master)->get('/master/users')
            ->assertOk()
            ->assertSee('Belum ada akun.')
            ->assertViewHas('stats', ['asm' => 0, 'logistik' => 0, 'active' => 0]);
    }

    public function test_stat_cards_count_only_approved_and_not_deleted_accounts(): void
    {
        User::factory()->count(2)->asm()->create();
        User::factory()->asm()->inactive()->create();
        User::factory()->asm()->pending()->create();      // belum disetujui: tidak dihitung
        User::factory()->logistik()->create();
        User::factory()->logistik()->create()->delete();   // terhapus: tidak dihitung
        User::factory()->count(3)->create();               // sales: tidak dihitung

        $this->actingAs($this->master)->get('/master/users')
            ->assertOk()
            ->assertViewHas('stats', ['asm' => 3, 'logistik' => 1, 'active' => 3])
            ->assertSeeInOrder(['Total ASM', '3', 'Semua area', 'Total Logistik', '1', 'Semua area', 'Akun aktif', '3', 'ASM dan Logistik']);
    }

    public function test_row_numbers_follow_pagination(): void
    {
        User::factory()->count(16)->asm()->create();

        $page2 = $this->actingAs($this->master)->get('/master/users?page=2')->assertOk();
        $this->assertMatchesRegularExpression('/<td[^>]*>\s*16\s*<\/td>/', $page2->getContent());
        $this->assertDoesNotMatchRegularExpression('/<td[^>]*>\s*1\s*<\/td>/', $page2->getContent());
    }

    public function test_flash_message_is_shown_once_below_header_band(): void
    {
        $logistik = User::factory()->logistik()->create(['username' => 'logistik.lukman']);

        $this->actingAs($this->master)->patch("/master/users/{$logistik->id}/status");

        $response = $this->actingAs($this->master)->get('/master/users');
        $response->assertSeeInOrder(['MANAJEMEN', 'Pengguna', 'Pengguna logistik.lukman berhasil dinonaktifkan.', 'Total ASM']);
        $this->assertSame(1, substr_count($response->getContent(), 'Pengguna logistik.lukman berhasil dinonaktifkan.'));
    }

    public function test_detail_create_and_edit_pages_use_header_band(): void
    {
        $asm = User::factory()->asm()->create(['name' => 'Rudi Hartono']);

        // Header band + area overlap (kartu pertama naik menimpa band) di semua halaman.
        $this->actingAs($this->master)->get('/master/users/create')
            ->assertOk()
            ->assertSeeInOrder(['MANAJEMEN', 'Tambah Pengguna', 'Kembali ke daftar', 'relative z-10 -mt-16 sm:-mt-20', 'Akun login'], false);
        $this->actingAs($this->master)->get("/master/users/{$asm->id}/edit")
            ->assertOk()
            ->assertSeeInOrder(['MANAJEMEN', 'Ubah Pengguna', 'Kembali ke daftar', 'Lihat detail', 'relative z-10 -mt-16 sm:-mt-20', 'Akun login'], false)
            ->assertSee('href="'.route('master.users.show', $asm).'"', false);
        $this->actingAs($this->master)->get("/master/users/{$asm->id}")
            ->assertOk()
            ->assertSeeInOrder(['MANAJEMEN', 'Detail Pengguna', 'Ubah', 'Kembali ke daftar', 'relative z-10 -mt-16 sm:-mt-20', 'Rudi Hartono', 'Status akun', 'Tindakan', 'Nonaktifkan'], false)
            ->assertSee('href="'.route('master.users.edit', $asm).'"', false);
        $this->actingAs($this->master)->get('/master/users')
            ->assertOk()
            ->assertSeeInOrder(['MANAJEMEN', 'Pengguna', 'Tambah Pengguna', 'relative z-10 -mt-16 sm:-mt-20', 'Total ASM'], false);
    }

    // ---------------------------------------------------------------------
    // Detail
    // ---------------------------------------------------------------------

    public function test_detail_shows_account_status_card(): void
    {
        $logistik = User::factory()->logistik()->create([
            'is_active' => false,
            'created_by' => $this->master->id,
            'created_at' => '2026-11-10 03:15:00', // UTC -> 10.15 WIB
        ]);

        $this->actingAs($this->master)->get("/master/users/{$logistik->id}")
            ->assertOk()
            ->assertSeeInOrder([
                'Status akun',
                'Status aktif', 'Nonaktif',
                'Status approval', 'Disetujui',
                'Dibuat oleh', 'Master', '@master',
                'Tanggal dibuat', '10 Nov 2026, 10.15',
            ]);
    }

    public function test_detail_page_layout_uses_colored_text_instead_of_badges(): void
    {
        $area = Area::factory()->create(['name' => 'Sooko']);
        $logistik = User::factory()->logistik()->create([
            'name' => 'Lukman Hakim',
            'nickname' => 'Lukman',
            'username' => 'logistik.lukman',
            'position' => 'Kepala Gudang',
            'area_id' => $area->id,
            'joined_at' => '2026-02-01',
            'phone' => '082198765430',
            'email' => 'lukman@example.com',
            'approved_by' => $this->master->id,
            'approved_at' => '2026-02-01 02:00:00', // 09.00 WIB
        ]);

        $response = $this->actingAs($this->master)->get("/master/users/{$logistik->id}")->assertOk();

        // Kartu ringkasan menimpa header: inisial, nama, @username · panggilan, role · status, 4 info singkat.
        $response->assertSeeInOrder([
            'relative z-10 -mt-16 sm:-mt-20',
            'LH', 'Lukman Hakim', '@logistik.lukman · Lukman',
            'text-amber-700 dark:text-amber-400', 'Logistik', 'text-emerald-700 dark:text-emerald-400', 'Aktif',
            'Jabatan', 'Kepala Gudang', 'Area tugas', 'Sooko', 'Tanggal gabung', '1 Feb 2026', 'No. HP', '082198765430',
        ], false);

        // Urutan kartu detail: Data pribadi | Data kepegawaian, Rekening | Status akun, lalu Tindakan.
        $response->assertSeeInOrder(['Data pribadi', 'Data kepegawaian', 'Rekening', 'Bank / e-wallet', 'Nama pemilik', 'Status akun', 'Disetujui oleh', 'Master', '1 Feb 2026, 09.00', 'Tindakan'], false);
        $response->assertSee('grid grid-cols-1 items-stretch gap-6 lg:grid-cols-2', false);

        // Tanpa badge berlatar warna di isi halaman (kotak peringatan amber di dialog konfirmasi bukan badge;
        // penanda menu aktif di sidebar/bottom nav/sheet berada di luar <main>).
        preg_match('~<main.*?</main>~s', $response->getContent(), $main);
        foreach (['rounded px-2 py-0.5', 'bg-green-50', 'bg-blue-50 text-blue-800', 'bg-amber-50 text-amber-800'] as $badgeClass) {
            $this->assertStringNotContainsString($badgeClass, $main[0] ?? '');
        }

        // Aksi berbahaya di kartu Tindakan.
        $response->assertSeeInOrder(['Tindakan', 'Nonaktifkan', 'Reset password', 'Hapus']);
        // Reset password sekarang adalah button (bukan link ke edit page)
        $response->assertSee('Reset password');

        // Logistik tidak punya kartu Sales bawahan.
        $response->assertDontSee('Sales bawahan');
    }

    public function test_detail_shows_rejection_note_and_pending_text(): void
    {
        $rejected = User::factory()->asm()->rejected('Foto KTP buram.')->create();
        $pending = User::factory()->logistik()->pending()->create();

        $this->actingAs($this->master)->get("/master/users/{$rejected->id}")
            ->assertOk()
            ->assertSeeInOrder(['Status approval', 'text-red-700 dark:text-red-400', 'Ditolak', 'Catatan penolakan', 'Foto KTP buram.'], false)
            ->assertDontSee('Disetujui oleh');

        $this->actingAs($this->master)->get("/master/users/{$pending->id}")
            ->assertOk()
            ->assertSeeInOrder(['Status approval', 'text-amber-700 dark:text-amber-400', 'Menunggu'], false);
    }

    public function test_detail_of_asm_shows_sales_table_with_area_and_empty_state(): void
    {
        $area = Area::factory()->create(['name' => 'Trowulan']);
        $asm = User::factory()->asm()->create();
        User::factory()->create(['name' => 'Dewi Lestari', 'username' => 'sales.dewi', 'asm_id' => $asm->id, 'area_id' => $area->id]);
        User::factory()->inactive()->create(['name' => 'Citra Ayu', 'username' => 'sales.citra', 'asm_id' => $asm->id]);

        $this->actingAs($this->master)->get("/master/users/{$asm->id}")
            ->assertOk()
            ->assertSeeInOrder(['Sales bawahan', '2 sales, 1 aktif', 'Nama', 'Username', 'Area', 'Status', 'Citra Ayu', 'sales.citra', '-', 'Nonaktif', 'Dewi Lestari', 'sales.dewi', 'Trowulan', 'Aktif'])
            ->assertSeeInOrder(['Sales bawahan', 'Tindakan']);

        $emptyAsm = User::factory()->asm()->create();
        $this->actingAs($this->master)->get("/master/users/{$emptyAsm->id}")
            ->assertOk()
            ->assertSee('Belum ada sales di bawah ASM ini.');
    }

    public function test_detail_of_asm_lists_sales_read_only(): void
    {
        $asm = User::factory()->asm()->create();
        $sales = User::factory()->create(['name' => 'Dewi Lestari', 'username' => 'sales.dewi', 'asm_id' => $asm->id]);
        User::factory()->create(['name' => 'Sales Terhapus', 'asm_id' => $asm->id])->delete();

        $this->actingAs($this->master)->get("/master/users/{$asm->id}")
            ->assertOk()
            ->assertSee('Sales bawahan')
            ->assertSee('Dewi Lestari')
            ->assertSee('@sales.dewi')
            ->assertDontSee('Sales Terhapus')
            ->assertDontSee('href="'.route('master.users.show', $sales).'"', false);
    }

    // ---------------------------------------------------------------------
    // Dashboard
    // ---------------------------------------------------------------------

    public function test_dashboard_links_to_user_pages(): void
    {
        $response = $this->actingAs($this->master)->get('/master/dashboard');

        // Kartu "Total Sales Aktif" mengarah ke halaman Pengguna; tombol "Tambah Pengguna" sudah dihapus.
        $response->assertSee('href="'.route('master.users.index').'"', false);
        $response->assertDontSee('href="'.route('master.users.create').'"', false);
    }
}
