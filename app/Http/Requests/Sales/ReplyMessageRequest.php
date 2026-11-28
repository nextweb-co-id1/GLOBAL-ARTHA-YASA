<?php

namespace App\Http\Requests\Sales;

use App\Http\Requests\Master\ReplyMessageRequest as MasterReplyMessageRequest;

/** Balas pesan dari menu Pesan Sales: aturan sama dengan balasan Master, khusus akun Sales. */
class ReplyMessageRequest extends MasterReplyMessageRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSales();
    }
}
