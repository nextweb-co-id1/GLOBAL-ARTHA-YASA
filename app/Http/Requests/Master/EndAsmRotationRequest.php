<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Akhiri rotasi berjalan. Batas tanggal (>= mulai, <= hari ini) dicek di AsmRotationService.
 */
class EndAsmRotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'end_date.date_format' => 'Format tanggal selesai tidak valid.',
        ];
    }
}
