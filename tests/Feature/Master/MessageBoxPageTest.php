<?php

namespace Tests\Feature\Master;

use App\Http\Controllers\Master\MessageController;
use App\Models\Area;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageThread;
use App\Models\User;
use App\Services\MessageService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\TrialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Halaman Message Box Master (dua kolom, filter <x-filter-bar>, pagination global) dengan data.
 * "Sekarang" = 20 Nov 2026 10:00 WIB.
 */
class MessageBoxPageTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private User $asm;

    private User $asm2;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));

        $area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->master = User::factory()->master()->create(['name' => 'Master Utama']);
        $this->asm = User::factory()->asm()->create(['name' => 'Asmara Putri', 'area_id' => $area->id]);
        $this->asm2 = User::factory()->asm()->create(['name' => 'Bagus Wicaksono', 'area_id' => $area->id]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function service(): MessageService
    {
        return app(MessageService::class);
    }

    private function thread(string $subject = 'Koreksi alamat toko', ?User $asm = null, string $category = 'perubahan_data'): MessageThread
    {
        return $this->service()->startThread($this->master, $asm ?? $this->asm, $subject, $category, 'Mohon dicek alamatnya.');
    }

    private function sidebarCount(string $html): int
    {
        preg_match('/data-testid="menu-count-master\.messages\.index">(\d+)</', $html, $m);

        return (int) ($m[1] ?? 0);
    }

    // ---------------------------------------------------------------------
    // Daftar, filter, pagination
    // ---------------------------------------------------------------------

    public function test_page_opens_with_trial_data_and_pagination(): void
    {
        $this->seed(TrialSeeder::class);
        $this->seed(TrialSeeder::class); // dua kali: tanpa data ganda
        $master = User::where('role', User::ROLE_MASTER)->orderBy('id')->first();

        $this->assertSame(25, MessageThread::count());
        $this->assertGreaterThan(0, MessageAttachment::count());
        foreach (MessageAttachment::all() as $file) {
            Storage::disk('local')->assertExists($file->path);
            Storage::disk('public')->assertMissing($file->path);
        }
        // Pesan per percakapan 2–10, ada pesan panjang & percakapan dengan ASM nonaktif.
        MessageThread::withCount('messages')->get()->each(fn ($t) => $this->assertTrue($t->messages_count >= 2 && $t->messages_count <= 10, $t->subject));
        $this->assertTrue(Message::query()->whereRaw('LENGTH(body) > 800')->exists());
        $this->assertTrue(MessageThread::query()->whereHas('asm', fn ($q) => $q->where('is_active', false))->exists());

        $response = $this->actingAs($master)->get(route('master.messages.index'))->assertOk()
            ->assertSee('Menampilkan 1–10 dari 25 percakapan')
            ->assertSee('Pilih percakapan');
        $threads = $response->viewData('threads');
        $this->assertInstanceOf(\Illuminate\Pagination\LengthAwarePaginator::class, $threads);
        $this->assertSame(3, $threads->lastPage());

        // Urut pesan terakhir terbaru.
        $times = collect($threads->items())->pluck('last_message_at')->map->getTimestamp()->all();
        $sorted = $times;
        rsort($sorted);
        $this->assertSame($sorted, $times);

        // Angka belum dibaca daftar = sidebar.
        $html = $response->getContent();
        $this->assertSame($response->viewData('unreadTotal'), $this->sidebarCount($html));
        $this->assertGreaterThan(0, $response->viewData('unreadTotal'));

        // Percakapan dengan ASM nonaktif tetap bisa dibuka, tanpa form balas.
        $inactive = MessageThread::query()->whereHas('asm', fn ($q) => $q->where('is_active', false))->first();
        $this->actingAs($master)->get(route('master.messages.show', $inactive))->assertOk()
            ->assertSee(MessageThread::INACTIVE_TEXT)
            ->assertDontSee('id="reply-body"', false);
    }

    public function test_filters_work_and_are_kept_in_pagination_and_thread_links(): void
    {
        foreach (range(1, 12) as $n) {
            $this->thread("Topik terbuka {$n}");
            $this->travel(1)->minutes();
        }
        $closed = $this->thread('Topik selesai', $this->asm2, 'revisi_laporan');
        $this->service()->close($closed, $this->master);
        $this->travel(1)->minutes();
        $unread = $this->thread('Perlu jawaban', $this->asm2, 'approval_tertahan');
        $this->travel(1)->minutes();
        $this->service()->reply($unread, $this->asm2, 'Ini jawaban ASM');

        $get = fn (array $q) => $this->actingAs($this->master)->get(route('master.messages.index', $q))->assertOk();

        $page = $get(['status' => 'terbuka', 'kategori' => 'perubahan_data']);
        $threads = $page->viewData('threads');
        $this->assertSame(12, $threads->total());
        $this->assertStringContainsString('status=terbuka', $threads->url(2));
        $this->assertStringContainsString('kategori=perubahan_data', $threads->url(2));
        $page->assertSee('page=2', false)->assertSee('Hapus filter');
        // Link percakapan membawa filter (dipakai tombol kembali & daftar di halaman percakapan).
        $first = $threads->items()[0];
        $page->assertSee(e(route('master.messages.show', [$first, 'status' => 'terbuka', 'kategori' => 'perubahan_data'])), false);

        $subjects = fn (array $q) => collect($get($q)->viewData('threads')->items())->pluck('subject')->all();
        $this->assertSame(['Topik selesai'], $subjects(['status' => 'selesai']));
        $this->assertSame(['Perlu jawaban'], $subjects(['belum_dibaca' => '1']));
        $this->assertSame(['Perlu jawaban', 'Topik selesai'], $subjects(['asm' => $this->asm2->id]));
        $this->assertSame(['Perlu jawaban', 'Topik selesai'], $subjects(['q' => 'Bagus']));       // nama ASM
        $this->assertSame(['Perlu jawaban'], $subjects(['q' => 'jawaban ASM']));                  // isi pesan
        $this->assertSame(['Perlu jawaban'], $subjects(['kategori' => 'approval_tertahan']));
        $this->assertSame(['Topik terbuka 12'], array_slice($subjects(['q' => 'Topik terbuka 12']), 0, 1));

        // Nilai filter tidak valid diabaikan (tanpa 500).
        $get(['status' => 'x', 'kategori' => '<b>', 'asm' => 'abc', 'page' => 'zz'])->assertOk();

        // Filter di halaman percakapan: daftar ikut terfilter, percakapan tetap terbuka.
        $this->actingAs($this->master)->get(route('master.messages.show', [$unread, 'status' => 'selesai']))->assertOk()
            ->assertSee('Topik selesai')
            ->assertSee('Ini jawaban ASM')
            ->assertSee(e(route('master.messages.index', ['status' => 'selesai'])), false); // tombol kembali
    }

    public function test_compact_pagination_in_thread_list_keeps_filters(): void
    {
        foreach (range(1, 25) as $n) {
            $this->thread("Topik {$n}", null, 'revisi_laporan');
            $this->travel(1)->minutes();
        }
        $this->thread('Kategori lain', null, 'lainnya');

        $section = function (string $html): string {
            $part = explode('data-testid="thread-pagination"', $html)[1] ?? '';

            return explode('</section>', $part)[0];
        };
        $q = ['kategori' => 'revisi_laporan', 'status' => 'terbuka'];

        // Halaman 1: ringkas, "Hal 1 dari 3", sebelumnya nonaktif, berikutnya -> halaman 2 dengan filter.
        $html = $section($this->actingAs($this->master)->get(route('master.messages.index', $q))->assertOk()->getContent());
        $this->assertStringContainsString('data-pagination-compact', $html);
        $this->assertStringContainsString('Hal 1 dari 3', $html);
        $this->assertStringContainsString('1–10 dari 25', $html);
        $this->assertStringNotContainsString('data-pagination-wide', $html); // tanpa deretan nomor halaman
        $this->assertStringNotContainsString('Ke halaman', $html);
        $this->assertMatchesRegularExpression('/<span[^>]*aria-disabled="true"[^>]*aria-label="Sebelumnya"/', $html);
        $next = e(route('master.messages.index', $q + ['page' => 2]));
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote($next, '/').'" rel="next"[^>]*aria-label="Berikutnya"/', $html);

        // Halaman 2: sebelumnya -> halaman 1, berikutnya -> halaman 3, filter terbawa.
        $html = $section($this->actingAs($this->master)->get(route('master.messages.index', $q + ['page' => 2]))->getContent());
        $this->assertStringContainsString('Hal 2 dari 3', $html);
        $this->assertStringContainsString('11–20 dari 25', $html);
        $this->assertStringContainsString('href="'.e(route('master.messages.index', $q + ['page' => 1])).'" rel="prev"', $html);
        $this->assertStringContainsString('href="'.e(route('master.messages.index', $q + ['page' => 3])).'" rel="next"', $html);

        // Di halaman percakapan, link halaman tetap di percakapan yang terbuka (filter terbawa).
        $thread = MessageThread::where('subject', 'Topik 1')->firstOrFail();
        $html = $section($this->actingAs($this->master)->get(route('master.messages.show', [$thread] + $q))->getContent());
        $this->assertStringContainsString('href="'.e(route('master.messages.show', [$thread] + $q + ['page' => 2])).'" rel="next"', $html);

        // Halaman terakhir: berikutnya nonaktif.
        $html = $section($this->actingAs($this->master)->get(route('master.messages.index', $q + ['page' => 3]))->getContent());
        $this->assertStringContainsString('Hal 3 dari 3', $html);
        $this->assertMatchesRegularExpression('/<span[^>]*aria-disabled="true"[^>]*aria-label="Berikutnya"/', $html);
    }

    public function test_list_row_content_and_relative_time(): void
    {
        $thread = $this->thread('Koreksi alamat');
        $this->travel(5)->minutes();
        $this->service()->reply($thread, $this->asm, 'Sudah saya cek');

        $this->actingAs($this->master)->get(route('master.messages.index'))->assertOk()
            ->assertSee('Asmara Putri')
            ->assertSee('Koreksi alamat')
            ->assertSee('Sudah saya cek')
            ->assertSee('Baru saja')
            ->assertSee('Perubahan data')
            ->assertSee('Terbuka')
            ->assertSee('1 belum dibaca')
            ->assertSee('data-unread="1"', false);

        $now = CarbonImmutable::now();
        $this->assertSame('Baru saja', MessageController::relativeTime($now));
        $this->assertSame('5 menit lalu', MessageController::relativeTime($now->subMinutes(5)));
        $this->assertSame('3 jam lalu', MessageController::relativeTime($now->subHours(3)));
        $this->assertSame('18 Nov 2026', MessageController::relativeTime($now->subDays(2)));
    }

    // ---------------------------------------------------------------------
    // Balas
    // ---------------------------------------------------------------------

    public function test_reply_with_and_without_attachment_and_validation(): void
    {
        $thread = $this->thread();
        $url = route('master.messages.reply', [$thread, 'status' => 'terbuka']);

        // Tanpa lampiran -> kembali ke percakapan dengan filter daftar.
        $this->actingAs($this->master)->post($url, ['body' => "Baris satu\nBaris dua"])
            ->assertRedirect(route('master.messages.show', [$thread, 'status' => 'terbuka']).'#pesan-terbaru');
        $this->assertSame(2, $thread->messages()->count());

        // Hanya lampiran (teks kosong) boleh.
        $this->actingAs($this->master)->post($url, ['body' => '', 'attachments' => [UploadedFile::fake()->image('foto.png')]])->assertSessionHasNoErrors();
        $this->actingAs($this->master)->post($url, ['body' => 'Dokumen', 'attachments' => [UploadedFile::fake()->create('surat.pdf', 300, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(4, $thread->messages()->count());
        $this->assertSame(2, MessageAttachment::count());
        foreach (MessageAttachment::all() as $file) {
            Storage::disk('local')->assertExists($file->path);
            Storage::disk('public')->assertMissing($file->path);
        }

        // Ditolak: kosong tanpa lampiran, > 2.000 karakter, > 2 MB, format lain (webp, exe).
        $this->actingAs($this->master)->post($url, ['body' => '   '])->assertSessionHasErrors(['body' => 'Pesan wajib diisi jika tanpa lampiran.']);
        $this->actingAs($this->master)->post($url, ['body' => str_repeat('a', 2001)])->assertSessionHasErrors(['body' => 'Pesan maksimal 2.000 karakter.']);
        $this->actingAs($this->master)->post($url, ['body' => 'x', 'attachments' => [UploadedFile::fake()->create('besar.pdf', 2049, 'application/pdf')]])
            ->assertSessionHasErrors(['attachments.0' => 'Ukuran lampiran maksimal 2 MB per file.']);
        $this->actingAs($this->master)->post($url, ['body' => 'x', 'attachments' => [UploadedFile::fake()->image('a.webp')]])
            ->assertSessionHasErrors(['attachments.0' => 'Lampiran harus berupa JPG, PNG, atau PDF.']);
        $this->actingAs($this->master)->post($url, ['body' => 'x', 'attachments' => [UploadedFile::fake()->create('virus.exe', 10)]])
            ->assertSessionHasErrors('attachments.0');
        $this->assertSame(4, $thread->messages()->count());

        // Pesan kosong (hanya lampiran) tampil tanpa error.
        $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertOk()->assertSee('foto.png');
    }

    public function test_message_body_is_escaped_and_keeps_line_breaks(): void
    {
        $thread = $this->thread();
        $this->service()->reply($thread, $this->asm, "<script>alert(1)</script>\n<b>tebal</b>");

        $show = $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertOk();
        $show->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;b&gt;tebal&lt;/b&gt;', false)
            ->assertSee('whitespace-pre-line', false);
        $this->assertStringContainsString("&lt;/script&gt;\n&lt;b&gt;", $show->getContent());

        $this->actingAs($this->master)->get(route('master.messages.index'))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    // ---------------------------------------------------------------------
    // Dibaca, sidebar
    // ---------------------------------------------------------------------

    public function test_opening_thread_marks_read_and_lowers_sidebar_count(): void
    {
        $a = $this->thread('A');
        $b = $this->thread('B', $this->asm2);
        $this->travel(1)->minutes();
        $this->service()->reply($a, $this->asm, 'Balasan A1');
        $this->service()->reply($a, $this->asm, 'Balasan A2');
        $this->service()->reply($b, $this->asm2, 'Balasan B');

        $index = $this->actingAs($this->master)->get(route('master.messages.index'));
        $this->assertSame(2, $this->sidebarCount($index->getContent()));
        $this->assertSame(2, $index->viewData('unreadTotal'));
        $index->assertSee('2 belum dibaca'); // per baris A (2 pesan) & total

        // Membuka A: daftar & sidebar di halaman itu sudah berkurang.
        $show = $this->actingAs($this->master)->get(route('master.messages.show', $a))->assertOk();
        $this->assertSame(1, $this->sidebarCount($show->getContent()));
        $this->assertSame(1, $show->viewData('unreadTotal'));
        $this->assertFalse($a->isUnreadFor($this->master));
        $this->actingAs($this->master)->getJson(route('master.messages.unread-count'))->assertJson(['count' => 1]);

        // Polling URL sidebar & thread ada; polling thread hanya di halaman percakapan.
        $this->assertStringContainsString(str_replace('/', '\/', route('master.messages.poll', $a)), $show->getContent());
        $this->assertStringNotContainsString('/poll', $index->getContent());
    }

    // ---------------------------------------------------------------------
    // Selesai / buka kembali, ASM nonaktif
    // ---------------------------------------------------------------------

    public function test_close_and_reopen(): void
    {
        $thread = $this->thread();
        $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertSee('Tandai Selesai');

        $this->actingAs($this->master)->patch(route('master.messages.close', [$thread, 'status' => 'terbuka']))
            ->assertRedirect(route('master.messages.show', [$thread, 'status' => 'terbuka']));
        $this->assertFalse($thread->fresh()->isOpen());
        $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertSee('Buka Kembali')->assertSee('Percakapan ini sudah selesai.');

        $this->actingAs($this->master)->patch(route('master.messages.reopen', $thread));
        $this->assertTrue($thread->fresh()->isOpen());
    }

    public function test_inactive_or_deleted_asm_thread_opens_but_cannot_be_replied(): void
    {
        $inactive = $this->thread('Dengan ASM nonaktif');
        $deleted = $this->thread('Dengan ASM dihapus', $this->asm2);
        $this->asm->update(['is_active' => false]);
        $this->asm2->delete();

        foreach ([$inactive, $deleted] as $thread) {
            $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertOk()
                ->assertSee(MessageThread::INACTIVE_TEXT)
                ->assertDontSee('id="reply-body"', false);
            $this->actingAs($this->master)->post(route('master.messages.reply', $thread), ['body' => 'Halo?'])
                ->assertSessionHas('error', MessageThread::INACTIVE_TEXT);
            $this->assertSame(1, $thread->messages()->count());
        }
        $this->actingAs($this->master)->get(route('master.messages.index'))->assertOk()->assertSee('(nonaktif)');
    }

    // ---------------------------------------------------------------------
    // Hak akses
    // ---------------------------------------------------------------------

    public function test_access_rules_and_not_found(): void
    {
        $mine = $this->thread('Punya Asmara');
        $other = $this->thread('Punya Bagus', $this->asm2);
        $this->service()->reply($other, $this->asm2, 'Lampiran', [UploadedFile::fake()->image('rahasia.jpg')]);
        $file = MessageAttachment::firstOrFail();

        // ASM: percakapan & lampiran orang lain -> 404; miliknya -> 200.
        $this->actingAs($this->asm)->get(route('asm.messages.show', $mine))->assertOk();
        $this->actingAs($this->asm)->get(route('asm.messages.show', $other))->assertNotFound();
        $this->actingAs($this->asm)->post(route('asm.messages.reply', $other), ['body' => 'x'])->assertNotFound();
        $this->actingAs($this->asm)->get(route('asm.messages.attachments', $file))->assertNotFound();
        $this->actingAs($this->asm2)->get(route('asm.messages.attachments', $file))->assertOk();

        // Role lain ke route master -> 403 (termasuk lampiran).
        foreach ([$this->asm, User::factory()->logistik()->create(), User::factory()->create()] as $user) {
            $this->actingAs($user)->get(route('master.messages.index'))->assertForbidden();
            $this->actingAs($user)->get(route('master.messages.attachments', $file))->assertForbidden();
        }
        auth()->logout();
        $this->get(route('master.messages.attachments', $file))->assertRedirect(route('login'));

        // ID tidak ada / bukan angka -> 404, bukan 500.
        $this->actingAs($this->master)->get(route('master.messages.show', 999999))->assertNotFound();
        $this->actingAs($this->master)->get('/master/messages/abc')->assertNotFound();
        $this->actingAs($this->master)->post(route('master.messages.reply', 999999), ['body' => 'x'])->assertNotFound();
        $this->actingAs($this->master)->get(route('master.messages.attachments', 999999))->assertNotFound();
        $this->actingAs($this->master)->getJson(route('master.messages.poll', [$mine, 'after' => 'abc']))->assertOk();

        // Input kosong di form Pesan Baru -> error validasi, bukan 500.
        $this->actingAs($this->master)->post(route('master.messages.store'), [])
            ->assertSessionHasErrors(['asm_id', 'category', 'subject', 'body']);
    }

    public function test_new_message_form_lists_only_active_recipients(): void
    {
        $this->asm2->update(['is_active' => false]);

        $this->actingAs($this->master)->get(route('master.messages.create'))->assertOk()
            ->assertSee('Asmara Putri')
            ->assertDontSee('Bagus Wicaksono')
            ->assertSee('data-searchable-select', false);

        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->asm2->id, 'category' => 'lainnya', 'subject' => 'Halo', 'body' => 'Isi',
        ])->assertSessionHasErrors('asm_id');

        // Hanya lampiran (tanpa teks) boleh untuk pesan baru.
        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->asm->id, 'category' => 'lainnya', 'subject' => 'Foto', 'body' => '',
            'attachments' => [UploadedFile::fake()->image('toko.jpg')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, MessageThread::count());
    }
}
