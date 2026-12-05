<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchableSelectBankTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::create([
            'name' => 'Master',
            'username' => 'master',
            'password' => 'password',
            'role' => User::ROLE_MASTER,
            'is_active' => true,
        ]);
    }

    public function test_create_user_page_loads_with_searchable_select(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.create'));

        $response->assertOk();
        $response->assertViewIs('master.users.create');
        
        // Pastikan komponen searchable-select ada
        $response->assertSee('payment_provider', false);
        $response->assertSee('Bank / e-wallet');
    }

    public function test_edit_user_page_shows_selected_bank(): void
    {
        $asm = User::factory()->create([
            'role' => User::ROLE_ASM,
            'payment_provider' => 'bca',
            'bni_account_number' => '1234567890',
            'account_holder_name' => 'John Doe',
        ]);

        $response = $this->actingAs($this->master)->get(route('master.users.edit', $asm));

        $response->assertOk();
        
        // Nilai payment_provider harus ada di halaman
        $this->assertEquals('bca', $response->viewData('user')->payment_provider);
    }

    public function test_can_save_user_with_valid_bank_from_list(): void
    {
        $response = $this->actingAs($this->master)->post(route('master.users.store'), [
            'username' => 'testasm',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'name' => 'Test ASM',
            'phone' => '081234567890',
            'role' => 'asm',
            'nik' => '1234567890123456',
            'joined_at' => now()->toDateString(),
            'is_active' => '1',
            'payment_provider' => 'bca', // Bank dari daftar
            'bni_account_number' => '1234567890',
            'account_holder_name' => 'Test ASM',
        ]);

        $response->assertRedirect(route('master.users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'username' => 'testasm',
            'payment_provider' => 'bca',
        ]);
    }

    public function test_can_save_user_with_ewallet_from_list(): void
    {
        $response = $this->actingAs($this->master)->post(route('master.users.store'), [
            'username' => 'testasm2',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'name' => 'Test ASM 2',
            'phone' => '081234567891',
            'role' => 'asm',
            'nik' => '1234567890123457',
            'joined_at' => now()->toDateString(),
            'is_active' => '1',
            'payment_provider' => 'gopay', // E-wallet dari daftar
            'bni_account_number' => '081234567891',
        ]);

        $response->assertRedirect(route('master.users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'username' => 'testasm2',
            'payment_provider' => 'gopay',
        ]);
    }

    public function test_can_save_user_with_lainnya_provider(): void
    {
        $response = $this->actingAs($this->master)->post(route('master.users.store'), [
            'username' => 'testasm3',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'name' => 'Test ASM 3',
            'phone' => '081234567892',
            'role' => 'asm',
            'nik' => '1234567890123458',
            'joined_at' => now()->toDateString(),
            'is_active' => '1',
            'payment_provider' => 'lainnya',
            'payment_provider_other' => 'Bank Sejahtera',
            'bni_account_number' => '9876543210',
        ]);

        $response->assertRedirect(route('master.users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'username' => 'testasm3',
            'payment_provider' => 'lainnya',
            'payment_provider_other' => 'Bank Sejahtera',
        ]);
    }

    public function test_rejects_invalid_payment_provider_not_in_list(): void
    {
        $response = $this->actingAs($this->master)->post(route('master.users.store'), [
            'username' => 'testasm4',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'name' => 'Test ASM 4',
            'phone' => '081234567893',
            'role' => 'asm',
            'nik' => '1234567890123459',
            'joined_at' => now()->toDateString(),
            'is_active' => '1',
            'payment_provider' => 'invalid_bank', // Bank tidak ada di daftar
            'bni_account_number' => '1234567890',
        ]);

        $response->assertSessionHasErrors('payment_provider');
        
        $this->assertDatabaseMissing('users', [
            'username' => 'testasm4',
        ]);
    }

    public function test_edit_user_preserves_existing_bank_selection(): void
    {
        $asm = User::factory()->create([
            'role' => User::ROLE_ASM,
            'phone' => '081234567890',
            'payment_provider' => 'mandiri',
            'bni_account_number' => '1234567890123',
            'account_holder_name' => 'Test User',
        ]);

        $response = $this->actingAs($this->master)->put(route('master.users.update', $asm), [
            'username' => $asm->username,
            'name' => 'Updated Name',
            'phone' => $asm->phone,
            'nik' => '', // Tidak diubah
            'joined_at' => $asm->joined_at->toDateString(),
            'is_active' => '1',
            'payment_provider' => 'mandiri', // Tetap sama
            'bni_account_number' => '', // Tidak diubah
        ]);

        $response->assertRedirect(route('master.users.index'));
        $response->assertSessionHas('success');

        $asm->refresh();
        $this->assertEquals('mandiri', $asm->payment_provider);
        $this->assertEquals('Updated Name', $asm->name);
    }

    public function test_edit_user_can_change_bank_to_different_one(): void
    {
        $asm = User::factory()->create([
            'role' => User::ROLE_ASM,
            'phone' => '081234567891',
            'payment_provider' => 'bni',
            'bni_account_number' => '1234567890',
        ]);

        $response = $this->actingAs($this->master)->put(route('master.users.update', $asm), [
            'username' => $asm->username,
            'name' => $asm->name,
            'phone' => $asm->phone,
            'nik' => '',
            'joined_at' => $asm->joined_at->toDateString(),
            'is_active' => '1',
            'payment_provider' => 'bri', // Ganti ke BRI
            'bni_account_number' => '123456789012345', // 15 digit untuk BRI
        ]);

        $response->assertRedirect(route('master.users.index'));
        $response->assertSessionHas('success');

        $asm->refresh();
        $this->assertEquals('bri', $asm->payment_provider);
    }

    public function test_payment_provider_is_optional(): void
    {
        $response = $this->actingAs($this->master)->post(route('master.users.store'), [
            'username' => 'testasm5',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'name' => 'Test ASM 5',
            'phone' => '081234567894',
            'role' => 'asm',
            'nik' => '1234567890123450',
            'joined_at' => now()->toDateString(),
            'is_active' => '1',
            // Tidak ada payment_provider sama sekali
        ]);

        $response->assertRedirect(route('master.users.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'username' => 'testasm5',
            'payment_provider' => null,
        ]);
    }

    public function test_config_has_comprehensive_bank_list(): void
    {
        $providers = config('payment_providers');

        // Pastikan ada bank umum
        $this->assertArrayHasKey('bca', $providers);
        $this->assertArrayHasKey('bni', $providers);
        $this->assertArrayHasKey('bri', $providers);
        $this->assertArrayHasKey('mandiri', $providers);
        $this->assertArrayHasKey('bsi', $providers);

        // Pastikan ada bank digital
        $this->assertArrayHasKey('jago', $providers);
        $this->assertArrayHasKey('seabank', $providers);

        // Pastikan ada BPD
        $this->assertArrayHasKey('jatim', $providers);
        $this->assertArrayHasKey('bjb', $providers);

        // Pastikan ada e-wallet
        $this->assertArrayHasKey('dana', $providers);
        $this->assertArrayHasKey('gopay', $providers);
        $this->assertArrayHasKey('ovo', $providers);
        $this->assertArrayHasKey('shopeepay', $providers);

        // Pastikan ada "lainnya"
        $this->assertArrayHasKey('lainnya', $providers);
    }

    public function test_all_providers_have_correct_structure(): void
    {
        $providers = config('payment_providers');

        foreach ($providers as $code => $data) {
            $this->assertArrayHasKey('label', $data, "Provider {$code} harus punya label");
            $this->assertArrayHasKey('type', $data, "Provider {$code} harus punya type");
            $this->assertContains($data['type'], ['bank', 'ewallet', 'other'], "Provider {$code} type harus bank/ewallet/other");
        }
    }

    public function test_payment_provider_select_is_not_wired_to_auto_submit(): void
    {
        $html = $this->actingAs($this->master)
            ->get(route('master.users.create'))
            ->assertOk()
            ->getContent();

        // Form pengguna bukan <x-filter-bar>: tidak ada handler auto-submit.
        $this->assertStringNotContainsString('requestSubmit', $html);
        // Kartu rekening mendengarkan event kustom (punya detail), bukan 'change' native.
        $this->assertStringContainsString('x-on:searchable-select:change="provider = $event.detail.value"', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden"[^>]*name="payment_provider"[^>]*value=""/s', $html);
    }
}
