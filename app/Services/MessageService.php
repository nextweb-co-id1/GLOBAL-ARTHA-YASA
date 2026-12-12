<?php

namespace App\Services;

use App\Enums\MessageCategory;
use App\Enums\ThreadStatus;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageThread;
use App\Models\MessageThreadRead;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Message Box internal (Master <-> ASM). Semua perubahan dalam DB::transaction dan selalu
 * memperbarui last_message_at. Lampiran disimpan di disk PRIVATE (MessageAttachment::DISK).
 *
 * Kesalahan aturan dilempar sebagai ValidationException (siap dipakai form sisi ASM nanti).
 */
class MessageService
{
    public function __construct(private readonly MessageRelatedResolver $related) {}

    /**
     * Master memulai percakapan ke satu ASM aktif.
     *
     * @param  list<UploadedFile>  $files
     */
    public function startThread(User $by, User $asm, string $subject, string $category, string $body, array $files = [], ?Model $related = null): MessageThread
    {
        $errors = array_filter([
            'created_by' => $by->isMaster() ? null : 'Hanya Master yang bisa memulai percakapan.',
            // Penerima: ASM, atau Sales (dibalas lewat menu Pesan panel Sales).
            'asm_id' => ($asm->isAsm() || $asm->isSales()) && $asm->is_active && $asm->isApproved() && ! $asm->trashed() ? null : 'Penerima harus ASM atau Sales yang aktif.',
            'category' => MessageCategory::tryFrom($category) ? null : 'Kategori tidak valid.',
            'subject' => trim($subject) === '' ? 'Subjek wajib diisi.' : (mb_strlen(trim($subject)) > 150 ? 'Subjek maksimal 150 karakter.' : null),
            'related_type' => $related && $this->related->aliasOf($related) === null ? 'Item terkait tidak diizinkan.' : null,
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $this->checkBody($body, $files);

        $stored = [];
        try {
            return DB::transaction(function () use ($by, $asm, $subject, $category, $body, $files, $related, &$stored) {
                $now = now();
                $thread = MessageThread::create([
                    'subject' => trim($subject),
                    'category' => $category,
                    'status' => ThreadStatus::Open,
                    'created_by' => $by->id,
                    'asm_id' => $asm->id,
                    'related_type' => $related?->getMorphClass(),
                    'related_id' => $related?->getKey(),
                    'last_message_at' => $now,
                ]);
                $this->addMessage($thread, $by, $body, $files, $stored, $now);
                $this->markRead($thread, $by, $now);

                return $thread;
            });
        } catch (\Throwable $e) {
            Storage::disk(MessageAttachment::DISK)->delete($stored);
            throw $e;
        }
    }

    /**
     * Balas percakapan. Percakapan Selesai tidak bisa dibalas sampai dibuka kembali.
     *
     * @param  list<UploadedFile>  $files
     */
    public function reply(MessageThread $thread, User $by, string $body, array $files = []): Message
    {
        $this->checkBody($body, $files);

        $stored = [];
        try {
            return DB::transaction(function () use ($thread, $by, $body, $files, &$stored) {
                $locked = MessageThread::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isOpen()) {
                    throw ValidationException::withMessages(['body' => 'Percakapan ini sudah selesai. Buka kembali untuk membalas.']);
                }
                if (! $locked->participantIsActive()) {
                    throw ValidationException::withMessages(['body' => MessageThread::INACTIVE_TEXT]);
                }

                $now = now();
                $message = $this->addMessage($locked, $by, $body, $files, $stored, $now);
                $locked->forceFill(['last_message_at' => $now])->save();
                $this->markRead($locked, $by, $now);
                $thread->setRawAttributes($locked->getAttributes(), true);

                return $message;
            });
        } catch (\Throwable $e) {
            Storage::disk(MessageAttachment::DISK)->delete($stored);
            throw $e;
        }
    }

    public function close(MessageThread $thread, User $by): void
    {
        DB::transaction(function () use ($thread, $by) {
            $thread->forceFill(['status' => ThreadStatus::Closed, 'closed_by' => $by->id, 'closed_at' => now()])->save();
        });
    }

    public function reopen(MessageThread $thread, User $by): void
    {
        DB::transaction(function () use ($thread) {
            $thread->forceFill(['status' => ThreadStatus::Open, 'closed_by' => null, 'closed_at' => null])->save();
        });
    }

    /** Tandai sudah dibaca sampai sekarang (atau sampai $at). */
    public function markRead(MessageThread $thread, User $user, ?Carbon $at = null): void
    {
        DB::transaction(fn () => MessageThreadRead::query()->updateOrCreate(
            ['thread_id' => $thread->id, 'user_id' => $user->id],
            ['last_read_at' => $at ?? now()],
        ));
    }

    /** Jumlah percakapan yang belum dibaca $user (master: ada pesan ASM setelah last_read_at-nya). */
    public function unreadCountFor(User $user): int
    {
        return MessageThread::query()->visibleTo($user)->unreadFor($user)->count();
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $stored  path yang sudah disimpan (untuk dibersihkan bila gagal)
     */
    private function addMessage(MessageThread $thread, User $by, string $body, array $files, array &$stored, Carbon $at): Message
    {
        $message = new Message(['thread_id' => $thread->id, 'user_id' => $by->id, 'body' => trim($body)]); // '' = hanya lampiran
        $message->created_at = $at;
        $message->updated_at = $at;
        $message->save();

        foreach ($files as $file) {
            $path = $file->store(MessageAttachment::DIR.'/'.$thread->id, MessageAttachment::DISK);
            $stored[] = $path;
            $message->attachments()->create([
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime' => $file->getMimeType() ?? 'application/octet-stream',
                'size' => (int) $file->getSize(),
            ]);
        }

        return $message;
    }

    /** @param  list<UploadedFile>  $files */
    private function checkBody(string $body, array $files): void
    {
        $errors = [];
        $text = trim($body);
        // Teks wajib bila tanpa lampiran.
        if ($text === '' && $files === []) {
            $errors['body'] = 'Pesan wajib diisi jika tanpa lampiran.';
        } elseif (mb_strlen($text) > Message::MAX_BODY) {
            $errors['body'] = 'Pesan maksimal '.number_format(Message::MAX_BODY, 0, ',', '.').' karakter.';
        }
        if (count($files) > MessageAttachment::MAX_FILES) {
            $errors['attachments'] = 'Lampiran maksimal '.MessageAttachment::MAX_FILES.' file.';
        }
        foreach ($files as $file) {
            if (! in_array(strtolower($file->getClientOriginalExtension()), MessageAttachment::EXTENSIONS, true)
                || $file->getSize() > MessageAttachment::MAX_KB * 1024) {
                $errors['attachments'] = 'Lampiran harus '.MessageAttachment::RULE_TEXT.'.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
