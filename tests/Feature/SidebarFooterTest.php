<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarFooterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Footer sidebar menampilkan nama dan jabatan pengguna Master.
     */
    public function test_master_footer_shows_name_and_title(): void
    {
        $master = User::factory()->create([
            'role' => 'master',
            'name' => 'John Doe',
            'position' => 'Manajer Operasional',
        ]);

        $response = $this->actingAs($master)->get(route('master.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('John Doe', false);
        $response->assertSee('Manajer Operasional', false);
    }

    /**
     * Footer sidebar menampilkan nama dan jabatan pengguna ASM.
     */
    public function test_asm_footer_shows_name_and_title(): void
    {
        $asm = User::factory()->create([
            'role' => 'asm',
            'name' => 'Jane Smith',
            'position' => 'Supervisor Area',
        ]);

        $response = $this->actingAs($asm)->get(route('asm.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Jane Smith', false);
        $response->assertSee('Supervisor Area', false);
    }

    /**
     * Footer sidebar menampilkan nama dan jabatan pengguna Sales.
     */
    public function test_sales_footer_shows_name_and_title(): void
    {
        $sales = User::factory()->create([
            'role' => 'sales',
            'name' => 'Bob Johnson',
            'position' => 'Sales Executive',
        ]);

        $response = $this->actingAs($sales)->get(route('sales.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Bob Johnson', false);
        $response->assertSee('Sales Executive', false);
    }

    /**
     * Footer sidebar menampilkan nama dan jabatan pengguna Logistik.
     */
    public function test_logistik_footer_shows_name_and_title(): void
    {
        $logistik = User::factory()->create([
            'role' => 'logistik',
            'name' => 'Alice Brown',
            'position' => 'Koordinator Gudang',
        ]);

        $response = $this->actingAs($logistik)->get(route('logistik.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Alice Brown', false);
        $response->assertSee('Koordinator Gudang', false);
    }

    /**
     * Footer sidebar memakai label role saat position kosong (Master).
     */
    public function test_master_footer_uses_role_label_when_position_empty(): void
    {
        $master = User::factory()->create([
            'role' => 'master',
            'name' => 'Admin User',
            'position' => null,
        ]);

        $response = $this->actingAs($master)->get(route('master.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Admin User', false);
        $response->assertSee('Master', false);
    }

    /**
     * Footer sidebar memakai label role saat position kosong (ASM).
     */
    public function test_asm_footer_uses_role_label_when_position_empty(): void
    {
        $asm = User::factory()->create([
            'role' => 'asm',
            'name' => 'ASM User',
            'position' => '',
        ]);

        $response = $this->actingAs($asm)->get(route('asm.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('ASM User', false);
        $response->assertSee('Area Sales Manager', false);
    }

    /**
     * Footer sidebar memakai label role saat position kosong (Sales).
     */
    public function test_sales_footer_uses_role_label_when_position_empty(): void
    {
        $sales = User::factory()->create([
            'role' => 'sales',
            'name' => 'Sales User',
            'position' => null,
        ]);

        $response = $this->actingAs($sales)->get(route('sales.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Sales User', false);
        $response->assertSee('Sales', false);
    }

    /**
     * Footer sidebar memakai label role saat position kosong (Logistik).
     */
    public function test_logistik_footer_uses_role_label_when_position_empty(): void
    {
        $logistik = User::factory()->create([
            'role' => 'logistik',
            'name' => 'Logistik User',
            'position' => '',
        ]);

        $response = $this->actingAs($logistik)->get(route('logistik.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Logistik User', false);
        $response->assertSee('Logistik', false);
    }

    /**
     * Avatar inisial ditampilkan di footer sidebar.
     */
    public function test_footer_shows_avatar_initials(): void
    {
        $user = User::factory()->create([
            'role' => 'master',
            'name' => 'John Doe',
        ]);

        $response = $this->actingAs($user)->get(route('master.dashboard'));

        $response->assertStatus(200);
        // Avatar inisial: JD dari John Doe (cek dengan whitespace)
        $response->assertSee('JD', false);
        // Pastikan avatar ada di footer
        $response->assertSee('bg-blue-700', false);
    }

    /**
     * Tombol Keluar tetap ada di footer sidebar.
     */
    public function test_footer_shows_logout_button(): void
    {
        $user = User::factory()->create(['role' => 'master']);

        $response = $this->actingAs($user)->get(route('master.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('aria-label="Keluar"', false);
        $response->assertSee('Keluar', false);
    }

    /**
     * Footer sidebar collapsed hanya menampilkan avatar dan ikon (tanpa teks).
     */
    public function test_footer_in_collapsed_mode_hides_text(): void
    {
        $user = User::factory()->create([
            'role' => 'master',
            'name' => 'Test User',
            'position' => 'Test Position',
        ]);

        $response = $this->actingAs($user)->get(route('master.dashboard'));

        $response->assertStatus(200);
        
        // Footer harus punya class untuk mode collapsed (cek salah satu indicator)
        $response->assertSee('sidebar-collapsed', false);
        
        // Avatar tetap ada
        $response->assertSee('bg-blue-700', false);
        
        // Teks punya class fade (opacity transition)
        $response->assertSee('transition-opacity', false);
    }

    /**
     * Footer sidebar expanded menampilkan border pada tombol Keluar.
     */
    public function test_footer_in_expanded_mode_shows_border(): void
    {
        $user = User::factory()->create(['role' => 'master']);

        $response = $this->actingAs($user)->get(route('master.dashboard'));

        $response->assertStatus(200);
        
        // Tombol Keluar punya border di mode expanded
        $response->assertSee('border border-slate-200', false);
        
        // Dan border hilang di mode collapsed
        $response->assertSee('lg:[.sidebar-collapsed_&]:border-0', false);
    }

    /**
     * Footer profil link memiliki class untuk menyempit saat collapsed.
     */
    public function test_footer_profile_width_changes_on_collapse(): void
    {
        $user = User::factory()->create(['role' => 'master']);

        $response = $this->actingAs($user)->get(route('master.dashboard'));

        $response->assertStatus(200);
        
        // Profil area punya class untuk resize saat collapsed: w-10 (40px seperti menu items)
        $response->assertSee('lg:[.sidebar-collapsed_&]:w-10', false);
        
        // Dan justify-center untuk posisi avatar di tengah
        $response->assertSee('lg:[.sidebar-collapsed_&]:justify-center', false);
    }

    /**
     * Footer padding menyesuaikan saat collapsed (sama seperti menu).
     */
    public function test_footer_padding_adjusts_on_collapse(): void
    {
        $user = User::factory()->create(['role' => 'master']);

        $response = $this->actingAs($user)->get(route('master.dashboard'));

        $response->assertStatus(200);
        
        // Footer container punya padding yang menyesuaikan
        // pr-[9px] untuk scrollbar gutter, py-3 saat collapsed (lebih kecil dari py-4)
        $response->assertSee('py-4', false);
        $response->assertSee('lg:[.sidebar-collapsed_&]:py-3', false);
    }
}
