<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu pesan dalam percakapan Message Box. Dibuat lewat App\Services\MessageService.
 */
class Message extends Model
{
    /** Panjang maksimal isi pesan (karakter). Isi boleh kosong bila pesan berisi lampiran. */
    public const MAX_BODY = 2000;

    protected $fillable = ['thread_id', 'user_id', 'body'];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(MessageThread::class, 'thread_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class)->orderBy('id');
    }
}
