<?php

namespace App\Http\Requests;

use App\Http\Requests\Asm\UpdateAsmProfileRequest;

/**
 * Ubah profil sendiri oleh Sales / Logistik: aturan sama dengan profil ASM (hanya nama panggilan,
 * email, no HP; selebihnya diatur atasan/Master). Error di bag "updateProfile".
 */
class UpdateOwnProfileRequest extends UpdateAsmProfileRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) ($user?->isSales() || $user?->isLogistik());
    }
}
