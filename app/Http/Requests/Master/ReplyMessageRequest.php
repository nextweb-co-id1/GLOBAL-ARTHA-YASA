<?php

namespace App\Http\Requests\Master;

use App\Models\Message;
use App\Models\MessageAttachment;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Balas percakapan Message Box: teks (wajib jika tanpa lampiran, maks. 2.000 karakter) + lampiran
 * opsional (maks. 3 file, JPG/PNG/PDF, maks. 2 MB per file). Dipakai juga sisi ASM & Sales.
 */
class ReplyMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isMaster();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'required_without:attachments', 'string', 'max:'.Message::MAX_BODY],
            'attachments' => ['nullable', 'array', 'max:'.MessageAttachment::MAX_FILES],
            'attachments.*' => ['file', 'mimes:'.implode(',', MessageAttachment::EXTENSIONS), 'max:'.MessageAttachment::MAX_KB],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required_without' => 'Pesan wajib diisi jika tanpa lampiran.',
            'body.string' => 'Pesan tidak valid.',
            'body.max' => 'Pesan maksimal '.number_format(Message::MAX_BODY, 0, ',', '.').' karakter.',
            'attachments.array' => 'Lampiran tidak valid.',
            'attachments.max' => 'Lampiran maksimal '.MessageAttachment::MAX_FILES.' file.',
            'attachments.*.file' => 'Lampiran gagal diunggah.',
            'attachments.*.mimes' => 'Lampiran harus berupa JPG, PNG, atau PDF.',
            'attachments.*.max' => 'Ukuran lampiran maksimal 2 MB per file.',
        ];
    }

    /** Isi pesan (string kosong bila hanya lampiran). */
    public function body(): string
    {
        return (string) ($this->validated('body') ?? '');
    }

    /** @return list<\Illuminate\Http\UploadedFile> */
    public function uploadedFiles(): array
    {
        return array_values(array_filter((array) $this->file('attachments', [])));
    }
}
