<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lampiran pesan. File di disk PRIVATE ("local" = storage/app/private/messages),
 * hanya bisa dibuka lewat route terproteksi (master.messages.attachments).
 */
class MessageAttachment extends Model
{
    public const UPDATED_AT = null;

    public const DISK = 'local';

    public const DIR = 'messages';

    public const MAX_FILES = 3;

    /** Ukuran maksimal per file (KB) = 2 MB. */
    public const MAX_KB = 2048;

    /** Ekstensi yang diizinkan (aturan validasi mimes): JPG, PNG, PDF. */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'pdf'];

    /** Teks aturan untuk pesan error & keterangan form. */
    public const RULE_TEXT = 'JPG, PNG, atau PDF, maksimal 2 MB per file';

    /** Gambar yang ditampilkan sebagai pratinjau (webp: lampiran lama sebelum aturan JPG/PNG/PDF). */
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    protected $fillable = ['message_id', 'path', 'original_name', 'mime', 'size'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function isImage(): bool
    {
        return in_array($this->mime, self::IMAGE_MIMES, true);
    }

    /** "240 KB", "1,2 MB". */
    public function sizeLabel(): string
    {
        $kb = $this->size / 1024;

        return $kb >= 1024
            ? rtrim(rtrim(number_format($kb / 1024, 1, ',', '.'), '0'), ',').' MB'
            : max(1, (int) round($kb)).' KB';
    }
}
