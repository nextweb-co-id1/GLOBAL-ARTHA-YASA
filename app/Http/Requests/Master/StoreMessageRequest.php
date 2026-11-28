<?php

namespace App\Http\Requests\Master;

use App\Enums\MessageCategory;
use App\Models\User;
use App\Services\MessageRelatedResolver;
use Illuminate\Validation\Rule;

/**
 * Pesan baru (Master -> ASM): penerima ASM aktif & approved, kategori, subjek, pesan,
 * lampiran, dan item terkait opsional (alias dari MessageRelatedResolver).
 */
class StoreMessageRequest extends ReplyMessageRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (is_string($this->input('subject'))) {
            $this->merge(['subject' => trim($this->input('subject'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $resolver = app(MessageRelatedResolver::class);

        return parent::rules() + [
            'asm_id' => ['required', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q
                ->whereIn('role', [User::ROLE_ASM, User::ROLE_SALES])
                ->where('is_active', true)
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->whereNull('deleted_at'))],
            'category' => ['required', Rule::in(MessageCategory::values())],
            'subject' => ['required', 'string', 'max:150'],
            'related_type' => ['nullable', 'string', Rule::in($resolver->aliases()), 'required_with:related_id'],
            'related_id' => ['nullable', 'integer', 'required_with:related_type',
                function (string $attribute, mixed $value, \Closure $fail) use ($resolver) {
                    if ($value !== null && $resolver->allowed($this->input('related_type'))
                        && $resolver->resolve($this->input('related_type'), $value) === null) {
                        $fail('Item terkait tidak ditemukan.');
                    }
                }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'asm_id.required' => 'Pilih penerima (ASM atau Sales).',
            'asm_id.integer' => 'Penerima tidak valid.',
            'asm_id.exists' => 'Penerima harus ASM atau Sales yang aktif.',
            'category.required' => 'Pilih kategori.',
            'category.in' => 'Kategori tidak valid.',
            'subject.required' => 'Subjek wajib diisi.',
            'subject.string' => 'Subjek tidak valid.',
            'subject.max' => 'Subjek maksimal 150 karakter.',
            'related_type.in' => 'Item terkait tidak diizinkan.',
            'related_type.required_with' => 'Item terkait tidak lengkap.',
            'related_id.integer' => 'Item terkait tidak valid.',
            'related_id.required_with' => 'Item terkait tidak lengkap.',
        ];
    }
}
