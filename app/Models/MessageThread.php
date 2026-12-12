<?php

namespace App\Models;

use App\Enums\MessageCategory;
use App\Enums\ThreadStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Percakapan Message Box (tiket) antara tim Master dan satu ASM.
 *
 * - Semua master boleh melihat & membalas semua percakapan; ASM hanya miliknya (asm_id).
 * - "Menunggu balasan" dihitung dari pengirim pesan terakhir (tidak disimpan):
 *   waiting_for = 'master' bila pesan terakhir dari ASM, 'asm' bila dari master, null bila selesai.
 * - Belum dibaca: ada pesan dari PIHAK LAIN setelah last_read_at pengguna itu
 *   (master: pesan dari ASM; ASM: pesan dari master).
 */
class MessageThread extends Model
{
    protected $fillable = [
        'subject',
        'category',
        'status',
        'created_by',
        'asm_id',
        'related_type',
        'related_id',
        'last_message_at',
        'closed_by',
        'closed_at',
    ];

    protected $attributes = [
        'status' => 'open',
    ];

    protected function casts(): array
    {
        return [
            'category' => MessageCategory::class,
            'status' => ThreadStatus::class,
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    // ------------------------------------------------------------------
    // Relasi
    // ------------------------------------------------------------------

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function asm(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asm_id')->withTrashed();
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'thread_id')->orderBy('created_at')->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class, 'thread_id')->latestOfMany();
    }

    public function reads(): HasMany
    {
        return $this->hasMany(MessageThreadRead::class, 'thread_id');
    }

    /** Item terkait (opsional): pengajuan approval, outlet, task harian. */
    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    // ------------------------------------------------------------------
    // Accessor & status
    // ------------------------------------------------------------------

    protected function categoryLabel(): Attribute
    {
        return Attribute::get(fn () => $this->category?->label());
    }

    public function isOpen(): bool
    {
        return $this->status === ThreadStatus::Open;
    }

    public const INACTIVE_TEXT = 'Akun penerima sudah nonaktif atau dihapus. Percakapan bisa dibaca, tetapi tidak bisa dibalas.';

    /** Peserta (ASM/Sales, asm_id) masih aktif: ada, tidak dihapus, aktif, dan disetujui. */
    public function participantIsActive(): bool
    {
        $asm = $this->relationLoaded('asm') ? $this->asm : $this->asm()->first();

        return $asm !== null && ! $asm->trashed() && (bool) $asm->is_active && $asm->isApproved();
    }

    /**
     * Siapa yang ditunggu balasannya: 'master' | 'asm' | null (selesai / belum ada pesan).
     * Memakai kolom last_sender_id (scope withLastSender) bila ada, selain itu relasi latestMessage.
     */
    protected function waitingFor(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->isOpen()) {
                return null;
            }
            $sender = array_key_exists('last_sender_id', $this->attributes)
                ? $this->attributes['last_sender_id']
                : $this->latestMessage?->user_id;
            if ($sender === null) {
                return null;
            }

            return (int) $sender === (int) $this->asm_id ? 'master' : 'asm';
        });
    }

    /** Teks keadaan dari sudut pandang $viewer, mis. "Menunggu balasan Anda". */
    public function waitingLabelFor(User $viewer): ?string
    {
        $waiting = $this->waiting_for;
        if ($waiting === null) {
            return $this->isOpen() ? null : 'Selesai';
        }
        $mine = ($waiting === 'master' && $viewer->isMaster()) || ($waiting === 'asm' && (int) $viewer->id === (int) $this->asm_id);
        if ($mine) {
            return 'Menunggu balasan Anda';
        }

        return $waiting === 'asm' ? 'Menunggu balasan '.($this->asm?->isSales() ? 'Sales' : 'ASM') : 'Menunggu balasan Master';
    }

    /** Belum dibaca oleh $user? Memakai kolom unread_for_viewer (scope withUnreadFor) bila ada. */
    public function isUnreadFor(User $user): bool
    {
        if (array_key_exists('unread_for_viewer', $this->attributes) && (int) ($this->attributes['unread_viewer_id'] ?? 0) === $user->id) {
            return (bool) $this->attributes['unread_for_viewer'];
        }

        return static::query()->whereKey($this->id)->unreadFor($user)->exists();
    }

    // ------------------------------------------------------------------
    // Scope
    // ------------------------------------------------------------------

    /** Percakapan yang boleh dilihat: master = semua, ASM = miliknya, role lain = tidak ada. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match (true) {
            $user->isMaster() => null,
            // asm_id = peserta percakapan (ASM, atau Sales untuk menu Pesan Sales).
            $user->isAsm(), $user->isSales() => $query->where('message_threads.asm_id', $user->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** Tambah kolom last_sender_id (pengirim pesan terakhir). */
    public function scopeWithLastSender(Builder $query): void
    {
        $this->ensureSelect($query);
        $query->selectRaw('('.self::lastSenderSql().') as last_sender_id');
    }

    /** Tambah kolom unread_for_viewer (0/1) untuk $user. */
    public function scopeWithUnreadFor(Builder $query, User $user): void
    {
        $this->ensureSelect($query);
        [$sql, $bindings] = self::unreadSql($user);
        $query->selectRaw("(CASE WHEN {$sql} THEN 1 ELSE 0 END) as unread_for_viewer", $bindings)
            ->selectRaw('? as unread_viewer_id', [$user->id]);
    }

    /** Tambah kolom unread_count: jumlah pesan pihak lain yang belum dibaca $user. */
    public function scopeWithUnreadCountFor(Builder $query, User $user): void
    {
        $this->ensureSelect($query);
        [$sql, $bindings] = self::unreadSql($user, count: true);
        $query->selectRaw("({$sql}) as unread_count", $bindings);
    }

    public function scopeUnreadFor(Builder $query, User $user): void
    {
        [$sql, $bindings] = self::unreadSql($user);
        $query->whereRaw($sql, $bindings);
    }

    /** Keadaan menunggu: 'master' (pesan terakhir dari ASM) / 'asm' (dari master). Hanya yang terbuka. */
    public function scopeWaitingFor(Builder $query, string $side): void
    {
        $query->where('message_threads.status', ThreadStatus::Open->value)
            ->whereRaw('('.self::lastSenderSql().') '.($side === 'master' ? '=' : '<>').' message_threads.asm_id');
    }

    public static function lastSenderSql(): string
    {
        return 'SELECT m.user_id FROM messages m WHERE m.thread_id = message_threads.id ORDER BY m.created_at DESC, m.id DESC LIMIT 1';
    }

    /**
     * EXISTS pesan dari pihak lain setelah last_read_at $user.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public static function unreadSql(User $user, bool $count = false): array
    {
        $other = $user->isMaster() ? 'm.user_id = message_threads.asm_id' : 'm.user_id <> message_threads.asm_id';
        $where = "FROM messages m WHERE m.thread_id = message_threads.id AND {$other}"
            .' AND m.created_at > COALESCE((SELECT r.last_read_at FROM message_thread_reads r WHERE r.thread_id = message_threads.id AND r.user_id = ?), ?)';

        return [
            $count ? "SELECT COUNT(*) {$where}" : "EXISTS (SELECT 1 {$where})",
            [$user->id, '1970-01-01 00:00:00'],
        ];
    }

    private function ensureSelect(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }
    }
}
