<?php

namespace Tests\Feature\Master;

use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Konfirmasi keluar di layout master: semua tombol Keluar membuka <x-logout-modal>,
 * satu-satunya form POST logout ada di modal, dan proses logout tetap sama.
 */
class LogoutModalTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create();
    }

    private function html(): string
    {
        return $this->actingAs($this->master)->get(route('master.dashboard'))->assertOk()->getContent();
    }

    public function test_modal_rendered_once_with_single_logout_form(): void
    {
        $html = $this->html();

        $this->assertSame(1, substr_count($html, 'data-testid="logout-modal"'));
        // Satu-satunya form logout di layout master ada di dalam modal.
        $this->assertSame(1, substr_count($html, 'action="'.route('logout').'"'));
        preg_match('~data-testid="logout-modal".*?</form>~s', $html, $modal);
        $this->assertNotEmpty($modal);
        $modal = $modal[0];

        $this->assertStringContainsString('action="'.route('logout').'"', $modal);
        $this->assertStringContainsString('name="_token"', $modal);
        $this->assertStringContainsString('role="dialog"', $modal);
        $this->assertStringContainsString('aria-modal="true"', $modal);
        $this->assertStringContainsString('aria-labelledby="logout-modal-title"', $modal);
        $this->assertStringContainsString('aria-describedby="logout-modal-desc"', $modal);
        $this->assertStringContainsString('Keluar dari aplikasi?', $modal);
        // Atribut pendengar event ada di elemen root (sebelum data-testid).
        $this->assertMatchesRegularExpression('~x-on:open-logout-modal\.window="show\(\$event\.detail\)"\s+x-on:keydown\.escape\.window="close\(\)"\s+data-testid="logout-modal"~', $html);
        $this->assertStringContainsString('sm:max-w-[420px]', $modal);
        // Batal lebih dulu (fokus awal), lalu "Ya, keluar" merah dengan teks proses.
        $this->assertMatchesRegularExpression('~x-ref="cancel"[^>]*>Batal</button>.*?bg-red-600[^"]*hover:bg-red-700[^"]*dark:bg-red-500.*?Ya, keluar~s', $modal);
        $this->assertStringContainsString("submitting ? 'Keluar...' : 'Ya, keluar'", $modal);
        $this->assertStringContainsString('this.$focusSafely(() => this.$refs.cancel', $html); // di x-data root
    }

    public function test_modal_text_uses_app_name_setting(): void
    {
        app(SettingService::class)->set('app_name', 'ERP Uji Coba');

        $this->assertStringContainsString('Anda perlu login kembali untuk mengakses ERP Uji Coba.', $this->html());
    }

    public function test_every_logout_button_opens_modal(): void
    {
        $html = $this->html();

        // Sidebar desktop (terbuka & diciutkan memakai tombol yang sama).
        $this->assertMatchesRegularExpression('~<button type="button" aria-label="Keluar"[^>]*\$dispatch\(\'open-logout-modal\', \{ trigger: \$el \}\)~s', $html);
        // Sheet "Lainnya": tutup sheet dulu, lalu buka modal; fokus kembali ke tombol Lainnya.
        $this->assertStringContainsString("closeSheet(false); \$dispatch('open-logout-modal', { trigger: \$el, fallback: \$refs.moreButton })", $html);
        // Dropdown profil di top bar: tutup menu dulu, lalu buka modal; fokus kembali ke tombol profil.
        $this->assertStringContainsString("close(false); \$dispatch('open-logout-modal', { trigger: \$refs.button })", $html);
        // Tidak ada tombol submit logout langsung di luar modal: tepat tiga pembuka (sidebar, sheet, dropdown profil).
        $this->assertSame(3, substr_count($html, "\$dispatch('open-logout-modal'"));
        $this->assertSame(1, substr_count($html, 'action="'.route('logout').'"'));
    }

    public function test_logout_post_still_logs_out_and_redirects_to_login(): void
    {
        $this->actingAs($this->master)->get(route('master.dashboard'))->assertOk();

        $response = $this->post(route('logout'));

        $this->assertGuest();
        $response->assertRedirect('/');
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('master.dashboard'))->assertRedirect(route('login'));
    }
}
