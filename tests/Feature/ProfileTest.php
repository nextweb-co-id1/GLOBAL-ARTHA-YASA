<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Profil bawaan Breeze (/profile). Semua role punya halaman Profil Saya di panelnya, jadi /profile
 * hanya mengarahkan ke sana. Sales & Logistik tidak bisa mengubah nama lengkap atau menghapus
 * akunnya sendiri lewat /profile (akun dikelola atasan/Master).
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_redirects_every_role_to_its_panel_profile(): void
    {
        foreach (['sales' => 'sales.profile.edit', 'logistik' => 'logistik.profile.edit', 'asm' => 'asm.profile.edit', 'master' => 'master.profile.edit'] as $role => $route) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->get('/profile')->assertRedirect(route($route));
        }
    }

    public function test_sales_and_logistik_cannot_update_or_delete_via_breeze_profile(): void
    {
        foreach (['sales', 'logistik'] as $role) {
            $user = User::factory()->create(['role' => $role, 'name' => 'Nama Asli', 'username' => 'username.'.$role]);

            $this->actingAs($user)->patch('/profile', ['name' => 'Nama Baru', 'username' => 'ganti.'.$role])->assertForbidden();
            $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertForbidden();

            $user->refresh();
            $this->assertSame('Nama Asli', $user->name);
            $this->assertSame('username.'.$role, $user->username);
            $this->assertNotSoftDeleted($user);
        }
    }
}
