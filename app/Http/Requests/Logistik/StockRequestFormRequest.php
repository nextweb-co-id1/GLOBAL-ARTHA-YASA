<?php

namespace App\Http\Requests\Logistik;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Form pengajuan Input Stok / Edit Stok (Logistik). Aturan bisnis (produk harus approved &
 * aktif, area aktif, tidak dobel, stok baru berbeda) dicek StockRequestService.
 */
class StockRequestFormRequest extends FormRequest
{
    public const MAX_QUANTITY = 1_000_000;

    public function authorize(): bool
    {
        return (bool) $this->user()?->isLogistik();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'quantity' => ['required', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'remove_attachment' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Pilih produk.',
            'product_id.exists' => 'Produk tidak ditemukan.',
            'area_id.required' => 'Pilih area.',
            'area_id.exists' => 'Area tidak ditemukan.',
            'quantity.required' => 'Jumlah wajib diisi.',
            'quantity.integer' => 'Jumlah harus bilangan bulat.',
            'quantity.min' => 'Jumlah tidak boleh kurang dari 0.',
            'quantity.max' => 'Jumlah maksimal '.number_format(self::MAX_QUANTITY, 0, ',', '.').'.',
            'reason.required' => 'Alasan wajib diisi.',
            'reason.min' => 'Alasan minimal 5 karakter.',
            'reason.max' => 'Alasan maksimal 1.000 karakter.',
            'attachment.mimes' => 'Lampiran harus berformat JPG, PNG, WEBP, atau PDF.',
            'attachment.max' => 'Ukuran lampiran maksimal 4 MB.',
            'attachment.uploaded' => 'Lampiran gagal diunggah. Ukuran maksimal 4 MB.',
        ];
    }
}
