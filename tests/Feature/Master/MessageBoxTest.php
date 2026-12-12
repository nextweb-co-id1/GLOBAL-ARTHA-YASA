<?php

namespace Tests\Feature\Master;

use App\Enums\ThreadStatus;
use App\Models\Area;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageThread;
use App\Models\Outlet;
use App\Models\Product;
use App\Models\User;
use App\Policies\MessageThreadPolicy;
use App\Services\MessageService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Message Box internal (master). "Sekarang" = Jumat 20 Nov 2026 10:00 WIB.
 */
class MessageBoxTest extends TestCase
{
    use RefreshDatabase;

    private const TZ = 'Asia/Jakarta';

    private User $master;

    private User $master2;

    private User $asm;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00', self::TZ));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00:00', self::TZ));

        $this->master = User::factory()->master()->create(['name' => 'Master Utama']);
        $this->master2 = User::factory()->master()->create(['name' => 'Master Kedua']);
        $area = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->asm = User::factory()->asm()->create(['name' => 'Asmara Putri', 'area_id' => $area->id]);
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

    private function thread(string $subject = 'Koreksi alamat toko', ?User $asm = null): MessageThread
    {
        return $this->service()->startThread($this->master, $asm ?? $this->asm, $subject, 'perubahan_data', 'Mohon dicek alamatnya.');
    }

    private function later(int $minutes = 1): void
    {
        $this->travel($minutes)->minutes();
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_are_forbidden(string $role): void
    {
        $user = User::factory()->state(['role' => $role, 'asm_id' => null])->create();
        $thread = $this->thread();

        foreach ([
            ['get', route('master.messages.index')],
            ['get', route('master.messages.create')],
            ['get', route('master.messages.show', $thread)],
            ['get', route('master.messages.poll', $thread)],
            ['get', route('master.messages.unread-count')],
            ['post', route('master.messages.reply', $thread)],
        ] as [$method, $url]) {
            $this->actingAs($user)->{$method}($url)->assertForbidden();
        }
    }

    // ---------------------------------------------------------------------
    // Membuat percakapan
    // ---------------------------------------------------------------------

    public function test_master_creates_thread_to_active_asm(): void
    {
        $response = $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->asm->id,
            'category' => 'revisi_laporan',
            'subject' => '  Revisi laporan kunjungan  ',
            'body' => 'Mohon direvisi ya.',
        ]);

        $thread = MessageThread::firstOrFail();
        $response->assertRedirect(route('master.messages.show', $thread))->assertSessionHas('success', 'Pesan terkirim.');
        $this->assertSame('Revisi laporan kunjungan', $thread->subject);
        $this->assertSame(ThreadStatus::Open, $thread->status);
        $this->assertSame($this->master->id, $thread->created_by);
        $this->assertSame($this->asm->id, $thread->asm_id);
        $this->assertNotNull($thread->last_message_at);
        $this->assertSame(1, $thread->messages()->count());
        $this->assertSame('asm', $thread->fresh()->waiting_for);
    }

    public function test_inactive_or_non_asm_recipient_is_rejected(): void
    {
        $inactive = User::factory()->asm()->create(['is_active' => false]);
        $pending = User::factory()->asm()->pending()->create();
        // Sales boleh jadi penerima (menu Pesan panel Sales); role lain tidak.
        $logistik = User::factory()->logistik()->create();

        foreach ([$inactive, $pending, $logistik] as $user) {
            $this->actingAs($this->master)->post(route('master.messages.store'), [
                'asm_id' => $user->id, 'category' => 'lainnya', 'subject' => 'Halo', 'body' => 'Isi',
            ])->assertSessionHasErrors(['asm_id' => 'Penerima harus ASM atau Sales yang aktif.']);
        }

        $this->expectException(ValidationException::class);
        $this->service()->startThread($this->master, $inactive, 'Halo', 'lainnya', 'Isi');
    }

    public function test_store_validation_messages(): void
    {
        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->asm->id, 'category' => 'x', 'subject' => str_repeat('a', 151), 'body' => '',
        ])->assertSessionHasErrors([
            'category' => 'Kategori tidak valid.',
            'subject' => 'Subjek maksimal 150 karakter.',
            'body' => 'Pesan wajib diisi jika tanpa lampiran.',
        ]);
        $this->assertSame(0, MessageThread::count());
    }

    public function test_related_type_outside_allowed_list_is_rejected(): void
    {
        $base = ['asm_id' => $this->asm->id, 'category' => 'lainnya', 'subject' => 'Halo', 'body' => 'Isi'];

        $this->actingAs($this->master)->post(route('master.messages.store'), $base + ['related_type' => 'App\\Models\\User', 'related_id' => $this->master->id])
            ->assertSessionHasErrors(['related_type' => 'Item terkait tidak diizinkan.']);
        $this->actingAs($this->master)->post(route('master.messages.store'), $base + ['related_type' => 'outlet', 'related_id' => 999])
            ->assertSessionHasErrors(['related_id' => 'Item terkait tidak ditemukan.']);
        $this->assertSame(0, MessageThread::count());

        // Alias yang diizinkan: tersimpan sebagai morph class.
        $outlet = Outlet::factory()->create();
        $this->actingAs($this->master)->post(route('master.messages.store'), $base + ['related_type' => 'outlet', 'related_id' => $outlet->id]);
        $thread = MessageThread::firstOrFail();
        $this->assertSame($outlet->getMorphClass(), $thread->related_type);
        $this->assertTrue($thread->related->is($outlet));

        // Prefill dari query: alias tak dikenal diabaikan.
        $this->actingAs($this->master)->get(route('master.messages.create', ['related_type' => 'users', 'related_id' => 1]))
            ->assertOk()->assertDontSee('data-testid="related-info"', false);
    }

    // ---------------------------------------------------------------------
    // Balas, menunggu balasan, belum dibaca
    // ---------------------------------------------------------------------

    public function test_reply_updates_last_message_at_and_waiting_state(): void
    {
        $thread = $this->thread();
        $first = $thread->last_message_at;
        $this->later(30);

        $this->service()->reply($thread, $this->asm, 'Sudah saya cek.');
        $thread->refresh();
        $this->assertTrue($thread->last_message_at->gt($first));
        $this->assertSame('master', $thread->waiting_for);
        $this->assertSame('Menunggu balasan Anda', $thread->waitingLabelFor($this->master));
        $this->assertSame(1, MessageThread::query()->waitingFor('master')->count());

        $this->later();
        $this->actingAs($this->master2)->post(route('master.messages.reply', $thread), ['body' => 'Terima kasih.'])
            ->assertRedirect(route('master.messages.show', $thread).'#pesan-terbaru');
        $thread->refresh();
        $this->assertSame('asm', $thread->waiting_for);
        $this->assertSame('Menunggu balasan ASM', $thread->waitingLabelFor($this->master));
        $this->assertSame(3, $thread->messages()->count());
    }

    public function test_unread_and_mark_read(): void
    {
        $thread = $this->thread();
        // Pesan master sendiri tidak membuat belum dibaca.
        $this->assertFalse($thread->isUnreadFor($this->master));
        $this->assertFalse($thread->isUnreadFor($this->master2));

        $this->later();
        $this->service()->reply($thread, $this->asm, 'Balasan ASM.');
        $this->assertTrue($thread->isUnreadFor($this->master));
        $this->assertTrue($thread->isUnreadFor($this->master2));
        $this->assertSame(1, $this->service()->unreadCountFor($this->master));
        $this->actingAs($this->master)->getJson(route('master.messages.unread-count'))->assertExactJson(['count' => 1]);
        $this->assertFalse($thread->isUnreadFor($this->asm)); // ASM: pesan master sudah dibaca saat membalas

        // Dibuka master -> markRead (per pengguna).
        $this->later();
        $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertOk();
        $this->assertFalse($thread->isUnreadFor($this->master));
        $this->assertTrue($thread->isUnreadFor($this->master2));
        $this->actingAs($this->master)->getJson(route('master.messages.unread-count'))->assertExactJson(['count' => 0]);

        // Balasan master -> ASM belum membaca.
        $this->later();
        $this->service()->reply($thread, $this->master, 'Oke.');
        $this->assertTrue($thread->isUnreadFor($this->asm));
    }

    public function test_index_lists_latest_first_with_unread_counts_and_filters(): void
    {
        $old = $this->thread('Percakapan lama');
        $this->later();
        $this->service()->reply($old, $this->asm, 'Balasan lama dari ASM');
        $this->later(10);
        $new = $this->thread('Percakapan baru');
        $this->later();
        $closed = $this->thread('Sudah beres');
        $this->service()->close($closed, $this->master);

        $response = $this->actingAs($this->master)->get(route('master.messages.index'))->assertOk();
        // Urut pesan terakhir terbaru; default semua status.
        $this->assertSame(['Sudah beres', 'Percakapan baru', 'Percakapan lama'], collect($response->viewData('threads')->items())->pluck('subject')->all());
        $response->assertSee('Anda: Mohon dicek alamatnya.')
            ->assertSee('Balasan lama dari ASM')
            ->assertSee('Perubahan data')
            ->assertSee('1 belum dibaca')
            ->assertSee('data-unread="1"', false)
            ->assertSee('Pilih percakapan');
        $this->assertSame(1, $response->viewData('unreadTotal'));

        $subjects = fn (array $q) => collect($this->actingAs($this->master)->get(route('master.messages.index', $q))->viewData('threads')->items())->pluck('subject')->sort()->values()->all();
        $this->assertSame(['Sudah beres'], $subjects(['status' => 'selesai']));
        $this->assertSame(['Percakapan baru', 'Percakapan lama'], $subjects(['status' => 'terbuka']));
        $this->assertSame(['Percakapan lama'], $subjects(['belum_dibaca' => '1']));
        $this->assertSame(['Percakapan lama'], $subjects(['keadaan' => 'belum_dibaca']));
        $this->assertSame(['Percakapan lama'], $subjects(['keadaan' => 'menunggu_anda']));
        $this->assertSame(['Percakapan baru'], $subjects(['keadaan' => 'menunggu_asm']));
        $this->assertSame(['Percakapan lama'], $subjects(['q' => 'balasan lama']));   // isi pesan
        $this->assertSame(['Percakapan baru'], $subjects(['q' => 'baru']));          // subjek
        $this->assertSame(['Percakapan baru', 'Percakapan lama', 'Sudah beres'], $subjects(['q' => 'Asmara'])); // nama ASM
        $this->assertSame([], $subjects(['kategori' => 'lainnya']));
        $this->assertSame(['Percakapan baru', 'Percakapan lama', 'Sudah beres'], $subjects(['asm' => $this->asm->id]));
    }

    public function test_empty_index(): void
    {
        $this->actingAs($this->master)->get(route('master.messages.index'))
            ->assertSee('Belum ada percakapan.')
            ->assertSee('Mulai percakapan lewat tombol Pesan Baru.');
    }

    // ---------------------------------------------------------------------
    // Selesai / buka kembali
    // ---------------------------------------------------------------------

    public function test_closed_thread_cannot_be_replied_until_reopened(): void
    {
        $thread = $this->thread();
        $this->actingAs($this->master)->patch(route('master.messages.close', $thread))->assertSessionHas('success', 'Percakapan ditandai selesai.');
        $thread->refresh();
        $this->assertSame(ThreadStatus::Closed, $thread->status);
        $this->assertSame($this->master->id, $thread->closed_by);
        $this->assertNotNull($thread->closed_at);
        $this->assertNull($thread->waiting_for);

        $this->actingAs($this->master)->post(route('master.messages.reply', $thread), ['body' => 'Masih bisa?'])
            ->assertSessionHas('error', 'Percakapan ini sudah selesai. Buka kembali untuk membalas.');
        $this->assertSame(1, $thread->messages()->count());
        $this->assertFalse(app(MessageThreadPolicy::class)->reply($this->master, $thread));

        try {
            $this->service()->reply($thread, $this->asm, 'Dari ASM');
            $this->fail('Balasan ke percakapan selesai harus ditolak.');
        } catch (ValidationException) {
        }

        $this->actingAs($this->master)->get(route('master.messages.show', $thread))
            ->assertSee('Percakapan ini sudah selesai.')
            ->assertSee('Buka kembali');

        $this->actingAs($this->master)->patch(route('master.messages.reopen', $thread))->assertSessionHas('success', 'Percakapan dibuka kembali.');
        $thread->refresh();
        $this->assertSame(ThreadStatus::Open, $thread->status);
        $this->assertNull($thread->closed_by);
        $this->actingAs($this->master)->post(route('master.messages.reply', $thread), ['body' => 'Lanjut.']);
        $this->assertSame(2, $thread->messages()->count());
    }

    // ---------------------------------------------------------------------
    // Lampiran
    // ---------------------------------------------------------------------

    public function test_attachments_stored_privately_and_only_participants_can_download(): void
    {
        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->asm->id, 'category' => 'lainnya', 'subject' => 'Foto', 'body' => 'Lihat lampiran.',
            'attachments' => [UploadedFile::fake()->image('toko.jpg'), UploadedFile::fake()->create('surat.pdf', 120, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $files = MessageAttachment::orderBy('id')->get();
        $this->assertCount(2, $files);
        foreach ($files as $file) {
            Storage::disk('local')->assertExists($file->path);
            Storage::disk('public')->assertMissing($file->path);
            $this->assertStringStartsWith('messages/', $file->path);
        }
        $this->assertSame('toko.jpg', $files[0]->original_name);
        $this->assertTrue($files[0]->isImage());

        // Peserta (master) bisa membuka; role lain 403 (route master).
        $this->actingAs($this->master2)->get(route('master.messages.attachments', $files[1]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->master)->get(route('master.messages.attachments', [$files[1], 'unduh' => 1]))
            ->assertOk()->assertDownload('surat.pdf');
        $this->actingAs(User::factory()->logistik()->create())->get(route('master.messages.attachments', $files[0]))->assertForbidden();

        // Policy (siap untuk sisi ASM): ASM peserta boleh, ASM lain tidak.
        $policy = app(MessageThreadPolicy::class);
        $this->assertTrue($policy->viewAttachment($this->asm, $files[0]));
        $this->assertFalse($policy->viewAttachment(User::factory()->asm()->create(), $files[0]));
        $this->assertFalse($policy->viewAttachment(User::factory()->create(), $files[0]));

        $this->actingAs($this->master)->get(route('master.messages.show', MessageThread::first()))
            ->assertSee(route('master.messages.attachments', $files[0]))
            ->assertSee('surat.pdf');
    }

    public function test_attachment_rules(): void
    {
        $base = ['asm_id' => $this->asm->id, 'category' => 'lainnya', 'subject' => 'Foto', 'body' => 'Isi'];

        $this->actingAs($this->master)->post(route('master.messages.store'), $base + ['attachments' => [
            UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg'), UploadedFile::fake()->image('c.jpg'), UploadedFile::fake()->image('d.jpg'),
        ]])->assertSessionHasErrors(['attachments' => 'Lampiran maksimal 3 file.']);
        $this->actingAs($this->master)->post(route('master.messages.store'), $base + ['attachments' => [UploadedFile::fake()->create('x.exe', 10)]])
            ->assertSessionHasErrors('attachments.0');
        $this->actingAs($this->master)->post(route('master.messages.store'), $base + ['attachments' => [UploadedFile::fake()->create('besar.pdf', 2100, 'application/pdf')]])
            ->assertSessionHasErrors(['attachments.0' => 'Ukuran lampiran maksimal 2 MB per file.']);

        $this->assertSame(0, MessageThread::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // ---------------------------------------------------------------------
    // Polling & tampilan
    // ---------------------------------------------------------------------

    public function test_poll_returns_only_messages_after_id_and_marks_read(): void
    {
        $thread = $this->thread();
        $firstId = $thread->messages()->value('id');
        $this->later();
        $this->service()->reply($thread, $this->asm, 'Balasan https://contoh.test/a?b=1&c=2. <b>tebal</b>');
        $this->later();
        $this->service()->reply($thread, $this->asm, 'Balasan kedua');

        $json = $this->actingAs($this->master)->getJson(route('master.messages.poll', [$thread, 'after' => $firstId]))->assertOk()->json();
        $this->assertCount(2, $json['messages']);
        $this->assertSame('open', $json['status']);
        $this->assertSame('Hari ini', $json['messages'][0]['day_label']);
        $this->assertStringContainsString('href="https://contoh.test/a?b=1&amp;c=2"', $json['messages'][0]['html']);
        $this->assertStringContainsString('&lt;b&gt;tebal&lt;/b&gt;', $json['messages'][0]['html']);
        $this->assertFalse($thread->isUnreadFor($this->master));

        $lastId = Message::max('id');
        $this->assertSame([], $this->actingAs($this->master)->getJson(route('master.messages.poll', [$thread, 'after' => $lastId]))->json('messages'));
    }

    public function test_show_page_layout(): void
    {
        $thread = $this->thread('Koreksi alamat');
        $this->travel(1)->days();
        $this->service()->reply($thread, $this->asm, "Baris satu\nBaris dua");

        $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertOk()
            ->assertSee('Perubahan data')
            ->assertSee('Dengan Asmara Putri · dibuat 20 Nov 2026')
            ->assertSee('Kembali ke daftar')
            ->assertSee('Kemarin')
            ->assertSee('Hari ini')
            ->assertSee('Tandai Selesai')
            ->assertSee('Menunggu balasan Anda')
            ->assertSee(route('master.users.show', $this->asm))
            ->assertSee('id="pesan-terbaru"', false)
            // URL di dalam @js() ditulis dengan "\/" (JSON); dibaca normal oleh browser.
            ->assertSee(str_replace('/', '\/', route('master.messages.poll', $thread)), false);
    }

    // ---------------------------------------------------------------------
    // Integrasi Approval
    // ---------------------------------------------------------------------

    public function test_ask_asm_button_prefills_and_reuses_open_thread(): void
    {
        $sales = User::factory()->pending()->create(['name' => 'Rina Kartika', 'username' => 'sales.rina', 'created_by' => $this->asm->id, 'asm_id' => $this->asm->id]);
        $show = fn () => $this->actingAs($this->master)->get(route('master.approvals.show', ['sales_account', $sales->id]))->assertOk();

        $expected = route('master.messages.create', [
            'asm_id' => $this->asm->id,
            'category' => 'approval_tertahan',
            'subject' => 'Pertanyaan: Sales baru – Rina Kartika · @sales.rina',
            'related_type' => 'sales_account',
            'related_id' => $sales->id,
        ]);
        $show()->assertSee('Tanyakan ke ASM')->assertSee($expected)->assertDontSee('percakapan terkait');

        // Halaman Pesan Baru terisi.
        $this->actingAs($this->master)->get($expected)->assertOk()
            ->assertSee('Terkait: ')
            ->assertSee('Sales baru: Rina Kartika · @sales.rina')
            ->assertSee('value="sales_account"', false)
            ->assertSee('Pertanyaan: Sales baru – Rina Kartika · @sales.rina');

        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->asm->id, 'category' => 'approval_tertahan', 'subject' => 'Pertanyaan', 'body' => 'NIK belum lengkap?',
            'related_type' => 'sales_account', 'related_id' => $sales->id,
        ]);
        $thread = MessageThread::firstOrFail();
        $this->assertTrue($thread->related->is($sales));

        // Sudah ada percakapan terbuka -> tombol mengarah ke percakapan itu.
        $show()->assertSee('Lanjutkan percakapan dengan ASM')
            ->assertSee(route('master.messages.show', $thread))
            ->assertSee('Ada 1 percakapan terkait.');
    }

    public function test_ask_asm_not_shown_for_logistik_submissions(): void
    {
        $sku = Product::factory()->pending()->create(['created_by' => User::factory()->logistik()->create()->id]);

        $this->actingAs($this->master)->get(route('master.approvals.show', ['product_sku', $sku->id]))->assertOk()
            ->assertDontSee('Tanyakan ke ASM');
    }

    // ---------------------------------------------------------------------
    // Sidebar
    // ---------------------------------------------------------------------

    public function test_sidebar_shows_unread_count_with_polling(): void
    {
        $thread = $this->thread();
        $this->later();
        $this->service()->reply($thread, $this->asm, 'Balasan');

        $html = $this->actingAs($this->master)->get(route('master.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Message Box (1 belum dibaca)', $html);
        $this->assertMatchesRegularExpression('/data-testid="menu-count-master\.messages\.index">1</', $html);
        $this->assertStringContainsString(str_replace('/', '\/', route('master.messages.unread-count')), $html); // dalam @js()
        $this->assertStringContainsString('KOMUNIKASI', mb_strtoupper($html));
    }
}
