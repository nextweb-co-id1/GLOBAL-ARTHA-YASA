<?php

namespace App\Http\Requests\Master;

use App\Models\AsmAreaRotation;

/**
 * Ubah rotasi. Aturan mengikuti status rotasi:
 * - Akan datang & selesai : semua field (tanggal & aturan bentrok ASM tetap berlaku).
 * - Berjalan              : hanya tanggal selesai & catatan (field lain diabaikan).
 */
class UpdateAsmRotationRequest extends AsmRotationFormRequest
{
    private function rotation(): ?AsmAreaRotation
    {
        $rotation = $this->route('rotation');

        return $rotation instanceof AsmAreaRotation ? $rotation : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rotation = $this->rotation();

        if ($rotation?->isRunning()) {
            return [
                'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$rotation->start_date->toDateString()],
                'notes' => ['nullable', 'string', 'max:500'],
            ];
        }

        return $this->fullRules($rotation);
    }
}
