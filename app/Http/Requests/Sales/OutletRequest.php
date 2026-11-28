<?php

namespace App\Http\Requests\Sales;

use App\Http\Requests\Master\OutletFormRequest;

/**
 * Form outlet oleh Sales: daftar outlet baru (mode 'create') atau ajukan perubahan data
 * outlet (mode 'change', approval Master lewat OutletChangeRequestService).
 *
 * Pembersihan input & pesan mengikuti form outlet master (OutletFormRequest), tanpa area
 * (selalu area kerja hari ini), status order (dihitung dari order), dan status aktif.
 * Outlet baru WAJIB titik lokasi (Sales berada di lokasi saat mendaftarkan).
 */
class OutletRequest extends OutletFormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSales();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['area_id'], $rules['order_status'], $rules['is_active']);

        if ($this->isChange()) {
            unset($rules['photo'], $rules['notes']);
            $rules['reason'] = ['required', 'string', 'min:5', 'max:500'];
        } else {
            $rules['latitude'] = ['required', 'numeric', 'between:-90,90'];
            $rules['longitude'] = ['required', 'numeric', 'between:-180,180'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'latitude.required' => 'Tandai titik lokasi outlet (gunakan lokasi saya atau klik peta).',
            'longitude.required' => 'Tandai titik lokasi outlet (gunakan lokasi saya atau klik peta).',
            'reason.required' => 'Tulis alasan perubahan.',
            'reason.min' => 'Alasan minimal 5 karakter.',
        ] + parent::messages();
    }

    private function isChange(): bool
    {
        return $this->routeIs('sales.outlets.change-request.store');
    }
}
