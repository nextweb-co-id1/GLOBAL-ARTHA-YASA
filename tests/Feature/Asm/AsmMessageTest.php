<?php

namespace Tests\Feature\Asm;

use App\Models\MessageThread;
use App\Models\User;
use App\Services\MessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Komunikasi (ASM): pesan dari Master, dibaca & dibalas ASM penerima. */
class AsmMessageTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private User $asm;

    private User $otherAsm;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->master = User::factory()->master()->create(['name' => 'Master Utama']);
        $this->asm = User::factory()->asm()->create(['name' => 'Asmara Putri']);
        $this->otherAsm = User::factory()->asm()->create(['name' => 'Budi Area Lain']);
    }

    private function sendFromMaster(string $subject = 'Evaluasi area minggu ini', string $body = 'Mohon kirim ringkasan kunjungan.'): MessageThread
    {
        $this->actingAs($this->master)->post(route('master.messages.store'), [
            'asm_id' => $this->asm->id, 'category' => 'lainnya', 'subject' => $subject, 'body' => $body,
            'attachments' => [UploadedFile::fake()->create('panduan.pdf', 40, 'application/pdf')],
        ])->assertRedirect()->assertSessionHasNoErrors();

        return MessageThread::query()->where('subject', $subject)->sole();
    }

    public function test_master_can_choose_asm_as_recipient(): void
    {
        $this->actingAs($this->master)->get(route('master.messages.create'))->assertOk()->assertSee('Asmara Putri');
    }

    public function test_asm_sees_reads_and_replies_to_master_message(): void
    {
        $thread = $this->sendFromMaster();

        // Badge & jumlah belum dibaca.
        $this->actingAs($this->asm)->getJson(route('asm.messages.unread-count'))->assertOk()->assertJson(['count' => 1]);
        $this->actingAs($this->asm)->get(route('asm.dashboard'))->assertOk()->assertSee('Komunikasi (1 belum dibaca)');

        // Daftar dengan penanda belum dibaca.
        $this->actingAs($this->asm)->get(route('asm.messages.index'))->assertOk()
            ->assertSee('Evaluasi area minggu ini')->assertSee('Belum dibaca')->assertSee('1 percakapan belum dibaca.');

        // Buka -> tertandai dibaca.
        $this->actingAs($this->asm)->get(route('asm.messages.show', $thread))->assertOk()
            ->assertSee('Mohon kirim ringkasan kunjungan.')->assertSee('panduan.pdf');
        $this->actingAs($this->asm)->getJson(route('asm.messages.unread-count'))->assertJson(['count' => 0]);
        $this->actingAs($this->asm)->get(route('asm.messages.index'))->assertDontSee('aria-label="Belum dibaca"', false);

        // Lampiran Master bisa dibuka ASM peserta.
        $masterFile = $thread->messages()->first()->attachments()->first();
        $this->actingAs($this->asm)->get(route('asm.messages.attachments', $masterFile))->assertOk();

        // Balas dengan lampiran.
        $this->actingAs($this->asm)->post(route('asm.messages.reply', $thread), [
            'body' => 'Siap, ringkasan terlampir.',
            'attachments' => [UploadedFile::fake()->create('ringkasan.pdf', 30, 'application/pdf')],
        ])->assertRedirect(route('asm.messages.show', $thread).'#pesan-terbaru');
        $this->assertSame(2, $thread->messages()->count());

        // Master melihat balasan dan menunggu balasan Master.
        $this->actingAs($this->master)->get(route('master.messages.show', $thread))->assertSee('Siap, ringkasan terlampir.');
        $this->assertSame('Menunggu balasan Anda', $thread->fresh()->waitingLabelFor($this->master));
        $this->assertSame('Menunggu balasan Master', $thread->fresh()->waitingLabelFor($this->asm));

        // Balasan master baru -> belum dibaca lagi.
        $this->travel(1)->minutes();
        app(MessageService::class)->reply($thread->fresh(), $this->master, 'Terima kasih.');
        $this->actingAs($this->asm)->getJson(route('asm.messages.unread-count'))->assertJson(['count' => 1]);
    }

    public function test_reply_validation(): void
    {
        $thread = $this->sendFromMaster();

        $this->actingAs($this->asm)->post(route('asm.messages.reply', $thread), ['body' => '   '])->assertSessionHasErrors('body');
        $this->assertSame(1, $thread->messages()->count());
    }

    public function test_other_asm_cannot_access_thread_or_attachment(): void
    {
        $thread = $this->sendFromMaster();
        $file = $thread->messages()->first()->attachments()->first();

        $this->actingAs($this->otherAsm)->get(route('asm.messages.index'))->assertOk()->assertDontSee('Evaluasi area minggu ini');
        $this->actingAs($this->otherAsm)->get(route('asm.messages.show', $thread))->assertNotFound();
        $this->actingAs($this->otherAsm)->post(route('asm.messages.reply', $thread), ['body' => 'Halo'])->assertNotFound();
        $this->actingAs($this->otherAsm)->get(route('asm.messages.attachments', $file))->assertNotFound();
        $this->actingAs($this->otherAsm)->getJson(route('asm.messages.unread-count'))->assertJson(['count' => 0]);
        $this->assertSame(1, $thread->messages()->count());
    }

    public function test_sales_and_logistik_are_forbidden(): void
    {
        $thread = $this->sendFromMaster();

        foreach ([User::factory()->create(), User::factory()->logistik()->create()] as $user) {
            $this->actingAs($user)->get(route('asm.messages.index'))->assertForbidden();
            $this->actingAs($user)->get(route('asm.messages.show', $thread))->assertForbidden();
            $this->actingAs($user)->getJson(route('asm.messages.unread-count'))->assertForbidden();
            $this->actingAs($user)->post(route('asm.messages.reply', $thread), ['body' => 'Halo'])->assertForbidden();
        }
    }

    public function test_closed_thread_cannot_be_replied(): void
    {
        $thread = $this->sendFromMaster();
        app(MessageService::class)->close($thread, $this->master);

        $this->actingAs($this->asm)->get(route('asm.messages.show', $thread))->assertOk()->assertSee('Tidak bisa dibalas lagi');
        $this->actingAs($this->asm)->post(route('asm.messages.reply', $thread), ['body' => 'Halo?'])->assertSessionHas('error');
        $this->assertSame(1, $thread->messages()->count());
    }

    public function test_empty_inbox(): void
    {
        $this->actingAs($this->asm)->get(route('asm.messages.index'))->assertOk()->assertSee('Belum ada pesan.');
    }
}
