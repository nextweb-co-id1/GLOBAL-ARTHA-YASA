<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;

/** Absen pagi / sore Sales: foto selfie + koordinat GPS wajib (aturan sama dengan absensi ASM). */
class AttendancePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSales();
    }

    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            // Absen datang terlambat: alasan (wajib, dicek di AttendanceService) + bukti opsional.
            'late_reason' => ['nullable', 'string', 'max:1000'],
            'late_proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Foto wajib diambil.',
            'photo.image' => 'File harus berupa foto.',
            'photo.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
            'latitude.required' => 'Lokasi wajib diizinkan.',
            'latitude.numeric' => 'Koordinat latitude tidak valid.',
            'latitude.between' => 'Koordinat latitude tidak valid.',
            'longitude.required' => 'Lokasi wajib diizinkan.',
            'longitude.numeric' => 'Koordinat longitude tidak valid.',
            'longitude.between' => 'Koordinat longitude tidak valid.',
            'late_reason.max' => 'Alasan terlambat maksimal 1000 karakter.',
            'late_proof.mimes' => 'Bukti harus berformat JPG, PNG, WEBP, atau PDF.',
            'late_proof.max' => 'Ukuran bukti maksimal 5 MB.',
        ];
    }
}
