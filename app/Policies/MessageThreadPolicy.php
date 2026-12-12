<?php

namespace App\Policies;

use App\Models\MessageAttachment;
use App\Models\MessageThread;
use App\Models\User;

/**
 * Akses percakapan Message Box (dipakai Master, ASM, Sales).
 * - Master: semua percakapan Master–ASM/Sales (kotak masuk tim Master; setiap percakapan
 *   dimulai oleh Master, jadi semuanya milik tim Master).
 * - ASM: hanya percakapan miliknya (asm_id).
 * - Role lain: tidak ada.
 */
class MessageThreadPolicy
{
    public function view(User $user, MessageThread $thread): bool
    {
        // Peserta (asm_id) bisa ASM atau Sales (menu Pesan Sales).
        return $user->isMaster() || (($user->isAsm() || $user->isSales()) && (int) $thread->asm_id === (int) $user->id);
    }

    /** Membalas: peserta, percakapan masih terbuka, dan ASM/Sales peserta masih aktif. */
    public function reply(User $user, MessageThread $thread): bool
    {
        return $this->view($user, $thread) && $thread->isOpen() && $thread->participantIsActive();
    }

    /** Menandai selesai / membuka kembali. */
    public function close(User $user, MessageThread $thread): bool
    {
        return $this->view($user, $thread);
    }

    /** Membuka lampiran: hanya peserta percakapan pemilik lampiran. */
    public function viewAttachment(User $user, MessageAttachment $attachment): bool
    {
        $thread = $attachment->message?->thread;

        return $thread !== null && $this->view($user, $thread);
    }
}
