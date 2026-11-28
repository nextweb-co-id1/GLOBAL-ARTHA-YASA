<?php

namespace App\Http\Requests\Logistik;

use App\Enums\ProductUnit;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Form pengajuan / revisi SKU baru oleh Logistik. SKU boleh dikosongkan (otomatis PRD-0001)
 * dan unik termasuk produk terhapus.
 */
class ProductFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isLogistik();
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($v) => is_string($v) ? trim($v) : $v;
        // Harga boleh diketik "15.000" -> 15000.
        $price = is_string($this->input('selling_price')) ? preg_replace('/[^\d]/', '', $this->input('selling_price')) : $this->input('selling_price');

        $this->merge([
            'sku' => filled($this->input('sku')) ? mb_strtoupper($clean($this->input('sku'))) : null,
            'name' => $clean($this->input('name')),
            'category' => filled($this->input('category')) ? $clean($this->input('category')) : null,
            'barcode' => filled($this->input('barcode')) ? $clean($this->input('barcode')) : null,
            'selling_price' => $price === '' ? null : $price,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $product = $this->route('product');
        $ignoreId = $product instanceof Product ? $product->id : null;

        // Pengajuan perubahan SKU yang sudah disetujui: tanpa SKU & foto, alasan wajib.
        if ($this->routeIs('logistik.products.change-request.store')) {
            return [
                'name' => ['required', 'string', 'min:3', 'max:150'],
                'category' => ['nullable', 'string', 'max:50'],
                'unit' => ['required', Rule::in(ProductUnit::values())],
                'unit_content' => ['nullable', 'integer', 'min:1', 'max:100000'],
                'barcode' => ['nullable', 'string', 'max:50', 'regex:/^[0-9A-Za-z\-]+$/'],
                'selling_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
                'min_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
                'description' => ['nullable', 'string', 'max:2000'],
                'reason' => ['required', 'string', 'min:5', 'max:500'],
            ];
        }

        return [
            'sku' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9._\-]+$/',
                Rule::unique('products', 'sku')->ignore($ignoreId)],
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'category' => ['nullable', 'string', 'max:50'],
            'unit' => ['required', Rule::in(ProductUnit::values())],
            'unit_content' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'barcode' => ['nullable', 'string', 'max:50', 'regex:/^[0-9A-Za-z\-]+$/'],
            'selling_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'sku.unique' => 'SKU sudah dipakai produk lain.',
            'sku.regex' => 'SKU hanya boleh huruf besar, angka, titik, garis bawah, atau tanda minus.',
            'name.required' => 'Nama produk wajib diisi.',
            'name.min' => 'Nama produk minimal 3 karakter.',
            'unit.required' => 'Pilih satuan.',
            'unit.in' => 'Satuan tidak valid.',
            'unit_content.min' => 'Isi per satuan minimal 1.',
            'barcode.regex' => 'Barcode hanya boleh huruf, angka, atau tanda minus.',
            'selling_price.required' => 'Harga jual wajib diisi.',
            'selling_price.integer' => 'Harga jual harus berupa angka.',
            'selling_price.min' => 'Harga jual harus lebih dari 0.',
            'min_stock.required' => 'Stok minimum wajib diisi (isi 0 bila tidak ada).',
            'photo.image' => 'Foto harus berupa gambar.',
            'photo.mimes' => 'Foto harus berformat JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
            'photo.uploaded' => 'Foto gagal diunggah. Ukuran maksimal 2 MB.',
            'reason.required' => 'Tulis alasan perubahan.',
            'reason.min' => 'Alasan minimal 5 karakter.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama produk',
            'category' => 'kategori',
            'unit_content' => 'isi per satuan',
            'selling_price' => 'harga jual',
            'min_stock' => 'stok minimum',
            'description' => 'deskripsi',
        ];
    }
}
