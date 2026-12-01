<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class EmployeeDataTest extends TestCase
{
    use RefreshDatabase;

    private User $master;
    private Area $activeArea;
    private Area $inactiveArea;
    private User $asm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create(['username' => 'master']);
        $this->activeArea = Area::factory()->create(['name' => 'Kota Mojokerto', 'is_active' => true]);
        $this->inactiveArea = Area::factory()->create(['name' => 'Area Nonaktif', 'is_active' => false]);
        $this->asm = User::factory()->asm()->create(['name' => 'Rudi Hartono', 'username' => 'asm.rudi']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Budi Santoso',
            'nickname' => 'Budi',
            'username' => 'sales.budi',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
            // Master hanya membuat ASM & Logistik.
            'role' => 'asm',
            'position' => 'Sales Senior',
            'area_id' => $this->activeArea->id,
            'joined_at' => '2024-01-15',
            'nik' => '3516012345670001',
            'bni_account_number' => '1234567890',
            'is_active' => '1',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ];
    }

    // =========================================================================
    // Area Management
    // =========================================================================

    public function test_master_can_view_area_list(): void
    {
        $area = Area::factory()->create(['name' => 'Mojosari', 'description' => 'Area Mojosari', 'is_active' => true]);
        User::factory()->count(3)->create(['area_id' => $area->id]);

        $response = $this->actingAs($this->master)->get('/master/areas');

        $response->assertOk();
        $response->assertSee('Kelola wilayah kerja yang dipakai untuk rotasi ASM, pengguna, dan outlet.');
        $response->assertSee('Mojosari');
        $response->assertSee('Area Mojosari');
        // Kolom "Jumlah pengguna" berisi angka.
        $response->assertSeeInOrder(['Jumlah pengguna', 'Mojosari', 'Area Mojosari', '3']);
    }

    public function test_master_can_create_area(): void
    {
        $response = $this->actingAs($this->master)->post('/master/areas', [
            'name' => 'Sooko',
            'description' => 'Wilayah Sooko',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('master.areas.index'));
        $this->assertDatabaseHas('areas', [
            'name' => 'Sooko',
            'description' => 'Wilayah Sooko',
            'is_active' => true,
        ]);
    }

    public function test_master_can_update_area(): void
    {
        $area = Area::factory()->create(['name' => 'Old Name', 'is_active' => true]);

        $response = $this->actingAs($this->master)->put("/master/areas/{$area->id}", [
            'name' => 'New Name',
            'description' => 'Updated desc',
            'is_active' => '0',
        ]);

        $response->assertRedirect(route('master.areas.index'));
        $this->assertDatabaseHas('areas', [
            'id' => $area->id,
            'name' => 'New Name',
            'description' => 'Updated desc',
            'is_active' => false,
        ]);
    }

    public function test_master_can_toggle_area_status(): void
    {
        $area = Area::factory()->create(['is_active' => true]);

        $response = $this->actingAs($this->master)->patch("/master/areas/{$area->id}/status");

        $response->assertRedirect();
        $this->assertFalse($area->fresh()->is_active);

        $response = $this->actingAs($this->master)->patch("/master/areas/{$area->id}/status");

        $this->assertTrue($area->fresh()->is_active);
    }

    public function test_area_name_must_be_unique(): void
    {
        Area::factory()->create(['name' => 'Existing Area']);

        $response = $this->actingAs($this->master)->post('/master/areas', [
            'name' => 'Existing Area',
            'is_active' => '1',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_non_master_cannot_access_area_pages(): void
    {
        $asm = User::factory()->asm()->create();
        $sales = User::factory()->create(); // Default is sales
        $area = Area::factory()->create();

        foreach ([$asm, $sales] as $user) {
            $this->actingAs($user)->get('/master/areas')->assertForbidden();
            $this->actingAs($user)->get('/master/areas/create')->assertForbidden();
            $this->actingAs($user)->post('/master/areas', ['name' => 'Test'])->assertForbidden();
            $this->actingAs($user)->get("/master/areas/{$area->id}/edit")->assertForbidden();
            $this->actingAs($user)->put("/master/areas/{$area->id}", ['name' => 'Test'])->assertForbidden();
            $this->actingAs($user)->patch("/master/areas/{$area->id}/status")->assertForbidden();
        }
    }

    // =========================================================================
    // Employee Data Validation
    // =========================================================================

    public function test_can_create_user_with_all_employee_fields(): void
    {
        $payload = $this->validPayload();

        $response = $this->actingAs($this->master)->post('/master/users', $payload);

        $response->assertRedirect(route('master.users.index'));
        $response->assertSessionHas('success');

        $user = User::where('username', 'sales.budi')->first();
        $this->assertNotNull($user);
        $this->assertEquals('Budi Santoso', $user->name);
        $this->assertEquals('asm', $user->role);
        $this->assertEquals('Budi', $user->nickname);
        $this->assertEquals('budi@example.com', $user->email);
        $this->assertEquals('081234567890', $user->phone);
        $this->assertEquals('Sales Senior', $user->position);
        $this->assertEquals($this->activeArea->id, $user->area_id);
        $this->assertEquals('2024-01-15', $user->joined_at->format('Y-m-d'));
        $this->assertEquals('3516012345670001', $user->nik); // Decrypted
        $this->assertEquals('1234567890', $user->bni_account_number); // Decrypted
    }

    public function test_nik_must_be_exactly_16_digits(): void
    {
        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'nik' => '123456', // Too short
        ]));
        $response->assertSessionHasErrors('nik');

        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'nik' => '12345678901234567', // Too long
        ]));
        $response->assertSessionHasErrors('nik');

        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'nik' => '351601234567000A', // Contains letter
        ]));
        $response->assertSessionHasErrors('nik');
    }

    public function test_nik_must_be_unique(): void
    {
        $existing = User::factory()->create(['nik' => '3516012345670001']);

        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'nik' => '3516012345670001', // Same NIK
        ]));

        $response->assertSessionHasErrors(['nik' => 'NIK sudah terdaftar pada pengguna lain.']);
        $this->assertDatabaseMissing('users', ['username' => 'sales.budi']);
    }

    public function test_nik_and_bni_account_are_encrypted_in_database(): void
    {
        $payload = $this->validPayload();
        $this->actingAs($this->master)->post('/master/users', $payload);

        $user = User::where('username', 'sales.budi')->first();

        // Raw database values should be encrypted (not equal to plain text)
        $rawNik = \DB::table('users')->where('id', $user->id)->value('nik');
        $rawBni = \DB::table('users')->where('id', $user->id)->value('bni_account_number');

        $this->assertNotEquals('3516012345670001', $rawNik);
        $this->assertNotEquals('1234567890', $rawBni);

        // But decrypted values should match
        $this->assertEquals('3516012345670001', Crypt::decryptString($rawNik));
        $this->assertEquals('1234567890', Crypt::decryptString($rawBni));

        // Accessor should work
        $this->assertEquals('3516012345670001', $user->nik);
        $this->assertEquals('1234567890', $user->bni_account_number);
    }

    public function test_nik_and_bni_not_changed_when_empty_in_update(): void
    {
        $user = User::factory()->logistik()->create([
            'nik' => '3516012345670001',
            'bni_account_number' => '1234567890',
        ]);

        // Update with empty NIK and BNI
        $this->actingAs($this->master)->put("/master/users/{$user->id}", [
            'name' => 'Updated Name',
            'username' => $user->username,
            'phone' => '081234567890',
            'role' => 'asm',
            'area_id' => $this->activeArea->id,
            'joined_at' => '2024-01-01',
            'nik' => '', // Empty
            'bni_account_number' => '', // Empty
            'is_active' => '1',
        ]);

        $user->refresh();
        $this->assertEquals('3516012345670001', $user->nik);
        $this->assertEquals('1234567890', $user->bni_account_number);
    }

    public function test_phone_is_required(): void
    {
        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'phone' => '',
        ]));

        $response->assertSessionHasErrors('phone');
    }

    public function test_area_id_is_optional_but_must_be_active(): void
    {
        $this->actingAs($this->master)->post('/master/users', $this->validPayload(['area_id' => '']))
            ->assertSessionHasNoErrors();

        $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'username' => 'asm.lain', 'email' => 'lain@example.com', 'nik' => '3516012345670002', 'area_id' => '999',
        ]))->assertSessionHasErrors('area_id');
    }

    public function test_joined_at_is_required_and_cannot_be_future(): void
    {
        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'joined_at' => '',
        ]));
        $response->assertSessionHasErrors('joined_at');

        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'joined_at' => now()->addDay()->format('Y-m-d'),
        ]));
        $response->assertSessionHasErrors('joined_at');
    }

    public function test_inactive_area_cannot_be_selected(): void
    {
        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'area_id' => $this->inactiveArea->id,
        ]));

        $response->assertSessionHasErrors('area_id');
    }

    public function test_bni_account_must_be_10_digits(): void
    {
        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'bni_account_number' => '12345', // Too short
        ]));
        $response->assertSessionHasErrors('bni_account_number');

        $response = $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'bni_account_number' => '12345678901', // Too long
        ]));
        $response->assertSessionHasErrors('bni_account_number');
    }

    // =========================================================================
    // Rekening: semua bank & e-wallet
    // =========================================================================

    public function test_old_form_without_provider_is_saved_as_bni(): void
    {
        $this->actingAs($this->master)->post('/master/users', $this->validPayload())->assertSessionHasNoErrors();

        $user = User::where('username', 'sales.budi')->firstOrFail();
        $this->assertSame('bni', $user->payment_provider);
        $this->assertSame('BNI', $user->payment_provider_label);
    }

    public function test_account_number_rules_follow_selected_bank_or_ewallet(): void
    {
        $post = fn (array $o) => $this->actingAs($this->master)->post('/master/users', $this->validPayload($o));

        // BCA 10 digit, BRI 15 digit, Mandiri 13 digit.
        $post(['payment_provider' => 'bca', 'bni_account_number' => '123456789'])->assertSessionHasErrors('bni_account_number');
        $post(['payment_provider' => 'bri', 'bni_account_number' => '1234567890'])->assertSessionHasErrors('bni_account_number');
        $post(['payment_provider' => 'mandiri', 'bni_account_number' => '1234567890123'])->assertSessionHasNoErrors();
        $this->assertSame('Bank Mandiri', User::where('username', 'sales.budi')->first()->payment_provider_label);

        // E-wallet = nomor HP.
        $post(['username' => 'asm.dana', 'email' => 'dana@example.com', 'nik' => '3516012345670009', 'payment_provider' => 'dana', 'bni_account_number' => '12345'])
            ->assertSessionHasErrors('bni_account_number');
        $post(['username' => 'asm.dana', 'email' => 'dana@example.com', 'nik' => '3516012345670009', 'payment_provider' => 'gopay', 'bni_account_number' => '0812-3456-7890', 'account_holder_name' => 'Budi S'])
            ->assertSessionHasNoErrors();
        $gopay = User::where('username', 'asm.dana')->firstOrFail();
        $this->assertSame('GoPay', $gopay->payment_provider_label);
        $this->assertSame('081234567890', $gopay->bni_account_number);
        $this->assertSame('Budi S', $gopay->account_holder_name);

        // Kode tidak dikenal / nomor tanpa jenis.
        $post(['payment_provider' => 'bank_palsu'])->assertSessionHasErrors('payment_provider');
        $post(['payment_provider' => '', 'bni_account_number' => '1234567890'])->assertSessionHasErrors('payment_provider');
    }

    public function test_other_provider_requires_its_name(): void
    {
        $post = fn (array $o) => $this->actingAs($this->master)->post('/master/users', $this->validPayload($o));

        $post(['payment_provider' => 'lainnya', 'bni_account_number' => 'FLIP12345'])->assertSessionHasErrors('payment_provider_other');
        $post(['payment_provider' => 'lainnya', 'payment_provider_other' => 'BPR Sejahtera', 'bni_account_number' => 'FLIP12345'])->assertSessionHasNoErrors();

        $user = User::where('username', 'sales.budi')->firstOrFail();
        $this->assertSame('BPR Sejahtera', $user->payment_provider_label);

        $this->actingAs($this->master)->get("/master/users/{$user->id}")->assertOk()->assertSee('BPR Sejahtera');
    }

    public function test_changing_provider_requires_new_number(): void
    {
        $user = User::factory()->logistik()->create(['bni_account_number' => '1234567890', 'payment_provider' => 'bni']);
        $base = [
            'name' => 'Updated Name', 'username' => $user->username, 'phone' => '081234567890',
            'area_id' => $this->activeArea->id, 'joined_at' => '2024-01-01', 'nik' => '', 'is_active' => '1',
        ];

        $this->actingAs($this->master)->put("/master/users/{$user->id}", $base + ['payment_provider' => 'dana', 'bni_account_number' => ''])
            ->assertSessionHasErrors('bni_account_number');

        $this->actingAs($this->master)->put("/master/users/{$user->id}", $base + ['payment_provider' => 'dana', 'bni_account_number' => '089876543210'])
            ->assertSessionHasNoErrors();
        $this->assertSame('dana', $user->fresh()->payment_provider);
        $this->assertSame('089876543210', $user->fresh()->bni_account_number);
    }

    public function test_user_form_lists_banks_and_ewallets(): void
    {
        $this->actingAs($this->master)->get('/master/users/create')->assertOk()
            ->assertSee('BCA')->assertSee('BNI')->assertSee('BRI')->assertSee('Bank Mandiri')
            ->assertSee('DANA')->assertSee('GoPay')->assertSee('OVO')->assertSee('ShopeePay')
            ->assertSee('Lainnya (tulis sendiri)');
    }

    public function test_position_auto_filled_based_on_role(): void
    {
        // ASM tanpa jabatan
        $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'username' => 'asm.budi',
            'role' => 'asm',
            'position' => '',
        ]))->assertSessionHasNoErrors();

        $this->assertEquals('Area Sales Manager', User::where('username', 'asm.budi')->first()->position);

        // Logistik tanpa jabatan
        $this->actingAs($this->master)->post('/master/users', $this->validPayload([
            'username' => 'logistik.andi',
            'email' => 'andi@example.com',
            'nik' => '3516012345670002',
            'role' => 'logistik',
            'position' => '',
        ]))->assertSessionHasNoErrors();

        $this->assertEquals('Staff Logistik', User::where('username', 'logistik.andi')->first()->position);
    }

    // =========================================================================
    // User List and Detail
    // =========================================================================

    public function test_user_list_does_not_show_nik_and_bni(): void
    {
        $user = User::factory()->logistik()->create([
            'name' => 'Test User',
            'nik' => '3516012345670001',
            'bni_account_number' => '1234567890',
        ]);

        $response = $this->actingAs($this->master)->get('/master/users');

        $response->assertOk();
        $response->assertSee('Test User');
        $response->assertDontSee('3516012345670001');
        $response->assertDontSee('1234567890');
        // Versi tersamar pun tidak ditampilkan di daftar.
        $response->assertDontSee('3516••••••••0001');
        $response->assertDontSee('••••••7890');
        $response->assertDontSee('NIK');
    }

    public function test_user_list_shows_columns(): void
    {
        $area = Area::factory()->create(['name' => 'Test Area']);
        User::factory()->logistik()->create([
            'name' => 'John Doe',
            'nickname' => 'Johnny',
            'username' => 'john',
            'area_id' => $area->id,
            'phone' => '081234567890',
        ]);

        $response = $this->actingAs($this->master)->get('/master/users');

        $response->assertOk();
        $response->assertSeeInOrder(['No', 'Nama', 'Username', 'No. HP', 'Area', 'Role', 'Status', 'Aksi']);
        $response->assertSee('John Doe');
        $response->assertSee('Johnny'); // nama panggilan di bawah nama
        $response->assertSee('JD');     // lingkaran huruf awal
        $response->assertSee('Test Area');
        $response->assertSee('081234567890');
        $response->assertSee('Logistik');
    }

    public function test_user_list_can_filter_by_area(): void
    {
        $area1 = Area::factory()->create(['name' => 'Area 1']);
        $area2 = Area::factory()->create(['name' => 'Area 2']);

        $user1 = User::factory()->logistik()->create(['name' => 'User 1', 'area_id' => $area1->id]);
        $user2 = User::factory()->logistik()->create(['name' => 'User 2', 'area_id' => $area2->id]);

        $response = $this->actingAs($this->master)->get('/master/users?area=' . $area1->id);

        $response->assertOk();
        $response->assertSee('User 1');
        $response->assertDontSee('User 2');
    }

    public function test_user_list_search_includes_email_and_nickname(): void
    {
        $user1 = User::factory()->logistik()->create([
            'name' => 'John Doe',
            'nickname' => 'Johnny',
            'email' => 'johnny@example.com',
        ]);

        $user2 = User::factory()->logistik()->create([
            'name' => 'Jane Smith',
            'nickname' => 'Janey',
            'email' => 'jane@example.com',
        ]);

        // Search by nickname
        $response = $this->actingAs($this->master)->get('/master/users?q=Johnny');
        $response->assertSee('John Doe');
        $response->assertDontSee('Jane Smith');

        // Search by email
        $response = $this->actingAs($this->master)->get('/master/users?q=jane@example.com');
        $response->assertSee('Jane Smith');
        $response->assertDontSee('John Doe');
    }

    public function test_master_can_view_user_detail(): void
    {
        $area = Area::factory()->create(['name' => 'Test Area']);
        $user = User::factory()->logistik()->create([
            'name' => 'Test User',
            'nickname' => 'Tester',
            'username' => 'test.user',
            'email' => 'test@example.com',
            'phone' => '081234567890',
            'position' => 'Kepala Gudang',
            'area_id' => $area->id,
            'joined_at' => '2026-01-15',
            'nik' => '3516012345670001',
            'bni_account_number' => '1234567890',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->master)->get("/master/users/{$user->id}");

        $response->assertOk();
        $response->assertSee('Test User');
        $response->assertSee('Tester'); // nickname
        $response->assertSee('test@example.com');
        $response->assertSee('081234567890');
        $response->assertSee('Kepala Gudang');
        $response->assertSee('Test Area');
        $response->assertSee('Logistik');
        $response->assertSee('15 Jan 2026');

        // NIK and BNI should be masked
        $response->assertSee('3516••••••••0001');
        $response->assertSee('••••••7890');

        // Full values should be in page for Alpine to toggle
        $response->assertSee('3516012345670001');
        $response->assertSee('1234567890');
    }

    public function test_non_master_cannot_view_user_detail(): void
    {
        $user = User::factory()->logistik()->create();
        $asm = User::factory()->asm()->create();
        $sales = User::factory()->create(); // Default is sales

        $this->actingAs($asm)->get("/master/users/{$user->id}")->assertForbidden();
        $this->actingAs($sales)->get("/master/users/{$user->id}")->assertForbidden();
        $this->actingAs($user)->get("/master/users/{$asm->id}")->assertForbidden();
    }

    // =========================================================================
    // NIK Hash
    // =========================================================================

    public function test_nik_hash_is_generated_automatically(): void
    {
        $payload = $this->validPayload();
        $this->actingAs($this->master)->post('/master/users', $payload);

        $user = User::where('username', 'sales.budi')->first();
        $expectedHash = hash('sha256', '3516012345670001');

        $this->assertEquals($expectedHash, $user->nik_hash);
    }

    public function test_nik_and_nik_hash_not_in_json(): void
    {
        $user = User::factory()->create([
            'nik' => '3516012345670001',
        ]);

        $json = $user->toJson();

        $this->assertStringNotContainsString('nik', $json);
        $this->assertStringNotContainsString('nik_hash', $json);
        $this->assertStringNotContainsString('bni_account_number', $json);
    }

    public function test_masked_accessors_work_correctly(): void
    {
        $user = User::factory()->create([
            'nik' => '3516012345670001',
            'bni_account_number' => '1234567890',
        ]);

        $this->assertEquals('3516••••••••0001', $user->nik_masked);
        $this->assertEquals('••••••7890', $user->bni_account_masked);
    }

    // =========================================================================
    // Tambahan
    // =========================================================================

    public function test_nik_is_required_when_creating(): void
    {
        $this->actingAs($this->master)
            ->post('/master/users', $this->validPayload(['nik' => '']))
            ->assertSessionHasErrors(['nik' => 'NIK (KTP) wajib diisi.']);
    }

    public function test_nik_and_bni_separators_are_stripped(): void
    {
        $this->actingAs($this->master)
            ->post('/master/users', $this->validPayload([
                'nik' => '3516 0123 4567 0001',
                'bni_account_number' => '123-456-7890',
            ]))
            ->assertSessionHasNoErrors();

        $user = User::where('username', 'sales.budi')->firstOrFail();
        $this->assertSame('3516012345670001', $user->nik);
        $this->assertSame('1234567890', $user->bni_account_number);
    }

    public function test_user_can_keep_own_nik_and_change_to_new_one(): void
    {
        $user = User::factory()->logistik()->create(['nik' => '3516012345670001']);
        $other = User::factory()->logistik()->create(['nik' => '3516012345670009']);

        $payload = fn (string $nik) => [
            'name' => $user->name,
            'username' => $user->username,
            'phone' => '081234567890',
            'area_id' => $this->activeArea->id,
            'joined_at' => '2024-01-01',
            'nik' => $nik,
            'is_active' => '1',
        ];

        // NIK sendiri tidak dianggap duplikat.
        $this->actingAs($this->master)->put("/master/users/{$user->id}", $payload('3516012345670001'))
            ->assertSessionHasNoErrors();

        // NIK milik pengguna lain ditolak.
        $this->actingAs($this->master)->put("/master/users/{$user->id}", $payload('3516012345670009'))
            ->assertSessionHasErrors(['nik' => 'NIK sudah terdaftar pada pengguna lain.']);

        // NIK baru tersimpan dan hash ikut diperbarui.
        $this->actingAs($this->master)->put("/master/users/{$user->id}", $payload('3516012345670005'))
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('3516012345670005', $user->nik);
        $this->assertSame(hash('sha256', '3516012345670005'), $user->nik_hash);
        $this->assertSame('3516012345670009', $other->fresh()->nik);
    }

    public function test_edit_form_shows_masked_placeholder_without_full_values(): void
    {
        $user = User::factory()->logistik()->create([
            'nik' => '3516012345670012',
            'bni_account_number' => '9876543210',
        ]);

        $response = $this->actingAs($this->master)->get("/master/users/{$user->id}/edit");

        $response->assertOk();
        $response->assertSee('placeholder="3516••••••••0012"', false);
        $response->assertSee('placeholder="••••••3210"', false);
        $response->assertSee('Kosongkan jika tidak diubah.');
        $response->assertDontSee('3516012345670012');
        $response->assertDontSee('9876543210');
    }

    public function test_create_form_lists_only_active_areas(): void
    {
        $response = $this->actingAs($this->master)->get('/master/users/create');

        $response->assertOk();
        $response->assertSeeInOrder(['Akun login', 'Data pribadi', 'Data kepegawaian', 'Rekening']);
        $response->assertSee('16 digit sesuai KTP.');
        $response->assertSee('Rekening bank atau e-wallet untuk pembayaran. Opsional.');
        $response->assertSee('Kota Mojokerto');
        $response->assertDontSee('Area Nonaktif');
    }

    public function test_detail_of_asm_lists_subordinate_sales(): void
    {
        User::factory()->create(['name' => 'Dewi Lestari', 'asm_id' => $this->asm->id]);
        User::factory()->inactive()->create(['name' => 'Citra Ayu', 'asm_id' => $this->asm->id]);

        $response = $this->actingAs($this->master)->get("/master/users/{$this->asm->id}");

        $response->assertOk();
        $response->assertSee('Sales bawahan');
        $response->assertSee('2 sales, 1 aktif');
        $response->assertSeeInOrder(['Citra Ayu', 'Dewi Lestari']);
        $sales = User::where('name', 'Dewi Lestari')->first();
        $response->assertSee('@'.$sales->username);
        $response->assertDontSee(route('master.users.show', $sales));
        // Nilai kosong ditampilkan "-" dan tidak ada tombol Tampilkan tanpa data.
        $response->assertDontSee('Tampilkan');
    }

    public function test_master_account_detail_is_not_found(): void
    {
        $this->actingAs($this->master)->get("/master/users/{$this->master->id}")->assertNotFound();
    }

    public function test_inactive_area_is_hidden_after_toggle(): void
    {
        $area = Area::factory()->create(['name' => 'Sooko']);

        $this->actingAs($this->master)->patch("/master/areas/{$area->id}/status")
            ->assertSessionHas('success', 'Area Sooko berhasil dinonaktifkan.');

        $this->actingAs($this->master)->get('/master/users/create')
            ->assertViewHas('areaOptions', fn ($areas) => ! $areas->contains('id', $area->id))
            ->assertDontSee('<option value="'.$area->id.'"', false);
        $this->actingAs($this->master)->get('/master/areas')->assertSee('Sooko');
    }
}
