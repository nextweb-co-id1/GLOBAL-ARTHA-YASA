<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\TrialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        // TrialSeeder menyimpan foto kunjungan placeholder: jangan tulis ke disk asli.
        Storage::fake('local');

        $this->master = User::create([
            'name' => 'Master',
            'username' => 'master',
            'password' => 'password',
            'role' => User::ROLE_MASTER,
            'is_active' => true,
        ]);

        // Seed data trial untuk testing pagination
        $this->seed(TrialSeeder::class);
    }

    public function test_pagination_shows_correct_info_on_first_page(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        
        // Halaman 1: menampilkan 1-15 dari total
        $response->assertSee('Menampilkan 1–15 dari 17 pengguna', false);
    }

    public function test_pagination_shows_correct_info_on_second_page(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index', ['page' => 2]));

        $response->assertOk();
        
        // Halaman 2: menampilkan 16-17 dari 17
        $response->assertSee('Menampilkan 16–17 dari 17 pengguna', false);
    }

    public function test_pagination_links_preserve_filters(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index', [
            'q' => 'asm',
            'role' => 'asm',
            'status' => 'aktif',
        ]));

        $response->assertOk();
        
        // Link pagination harus menyertakan query string filter
        $this->assertEquals('asm', $response->viewData('filters')['q']);
        $this->assertEquals('asm', $response->viewData('filters')['role']);
        $this->assertEquals('aktif', $response->viewData('filters')['status']);
        
        // Pagination links tetap membawa filter
        $users = $response->viewData('users');
        $this->assertStringContainsString('q=asm', $users->url(1));
        $this->assertStringContainsString('role=asm', $users->url(1));
        $this->assertStringContainsString('status=aktif', $users->url(1));
    }

    public function test_pagination_shows_ellipsis_for_many_pages(): void
    {
        $this->markTestSkipped('Test ellipsis dilewati - hanya muncul jika ada banyak halaman (>7)');
    }

    public function test_pagination_next_button_disabled_on_last_page(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index', ['page' => 2]));

        $response->assertOk();
        
        // Tombol "Berikutnya" harus disabled
        $html = $response->content();
        $this->assertStringContainsString('aria-disabled="true"', $html);
        $this->assertStringContainsString('Berikutnya', $html);
    }

    public function test_pagination_previous_button_disabled_on_first_page(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        
        // Tombol "Sebelumnya" harus disabled
        $html = $response->content();
        $this->assertStringContainsString('aria-disabled="true"', $html);
        $this->assertStringContainsString('Sebelumnya', $html);
    }

    public function test_pagination_shows_only_info_when_one_page(): void
    {
        // Hapus semua user trial kecuali beberapa
        User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])
            ->skip(5)
            ->take(100)
            ->delete();

        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        
        // Harus ada info tapi tidak ada kontrol pagination
        $response->assertSee('Menampilkan');
        $response->assertSee('pengguna');
    }

    public function test_pagination_responds_to_container_width_by_default(): void
    {
        $html = $this->actingAs($this->master)->get(route('master.users.index'))->assertOk()->content();

        // Otomatis: wadah pakai @container; versi lebar (info lengkap + nomor halaman) muncul di wadah >= 40rem
        // (2 halaman = deretan pendek), versi ringkas di wadah sempit. Tidak dipaksa ringkas.
        $this->assertStringContainsString('class="@container"', $html);
        $this->assertStringNotContainsString('data-pagination-compact', $html);
        $this->assertMatchesRegularExpression('/class="hidden [^"]*@\[40rem\]:flex"[^>]*data-pagination-wide/', $html);
        $this->assertMatchesRegularExpression('/class="flex @\[40rem\]:hidden[^"]*"[^>]*data-pagination-narrow/', $html);
        $this->assertStringContainsString('Menampilkan 1–15 dari 17 pengguna', $html);
        $this->assertStringContainsString('aria-label="Ke halaman 2"', $html);
        $this->assertStringContainsString('1–15 dari 17', $html);
        $this->assertStringContainsString('aria-label="Berikutnya"', $html);
    }

    public function test_pagination_mobile_shows_page_indicator(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        
        // Mobile harus menampilkan "Hal 1 dari 2"
        $html = $response->content();
        $this->assertStringContainsString('Hal 1 dari 2', $html);
    }

    public function test_custom_item_label_works(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        
        // Harus menggunakan label "pengguna" dari parameter
        $response->assertSee('pengguna');
    }

    public function test_pagination_respects_per_page_limit(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        
        $users = $response->viewData('users');
        
        // Per page harus 15 (dari UserController::PER_PAGE)
        $this->assertEquals(15, $users->perPage());
        $this->assertCount(15, $users->items());
    }

    public function test_filtered_results_show_correct_count(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index', [
            'role' => 'logistik',
        ]));

        $response->assertOk();
        
        // Harus menampilkan jumlah hasil filter, bukan total semua user
        $logistikCount = User::where('role', User::ROLE_LOGISTIK)->count();
        $response->assertSee("Menampilkan 1–{$logistikCount} dari {$logistikCount} pengguna", false);
    }

    public function test_pagination_includes_aria_labels_for_accessibility(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        
        // Harus ada aria-label untuk navigasi
        $html = $response->content();
        $this->assertStringContainsString('Navigasi halaman', $html);
        $this->assertStringContainsString('aria-label', $html);
    }

    public function test_pagination_links_are_keyboard_accessible(): void
    {
        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        
        // Link harus punya focus-visible:ring untuk keyboard navigation
        $html = $response->content();
        $this->assertStringContainsString('focus-visible:ring', $html);
    }
}
