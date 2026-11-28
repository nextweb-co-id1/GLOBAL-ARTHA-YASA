<?php

namespace App\Http\Requests\Asm;

use App\Http\Requests\Master\ReplyMessageRequest as MasterReplyMessageRequest;

/** Balas pesan dari menu Komunikasi ASM: aturan sama dengan balasan Master, khusus akun ASM. */
class ReplyMessageRequest extends MasterReplyMessageRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAsm();
    }
}
