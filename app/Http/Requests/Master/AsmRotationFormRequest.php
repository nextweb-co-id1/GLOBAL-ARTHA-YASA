<?php

namespace App\Http\Requests\Master;

use App\Models\AsmAreaRotation;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Aturan bersama form tambah & ubah rotasi area ASM.
 * Akses dibatasi middleware route (auth + role:master).
 */
abstract class AsmRotationFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        foreach (['end_date', 'notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field)) && trim($this->input($field)) === '') {
                $data[$field] = null;
            }
        }

        $this->merge($data);
    }

    /**
     * Aturan lengkap (rotasi baru / rotasi akan datang / rotasi selesai).
     *
     * Hanya ASM yang aktif, disetujui, belum dihapus, dan area aktif yang bisa dipilih.
     * Saat mengubah rotasi ($current), ASM/area yang SUDAH tercatat di rotasi itu tetap
     * diterima walau sekarang nonaktif (mis. mengubah catatan rotasi lama); memilih ASM/area
     * nonaktif yang lain tetap ditolak.
     *
     * Tanggal wajib format Y-m-d (input type="date"); format lain ditolak dengan pesan, bukan 500.
     *
     * @return array<string, mixed>
     */
    protected function fullRules(?AsmAreaRotation $current = null): array
    {
        $asmRule = Rule::exists('users', 'id')->where(function ($q) use ($current) {
            $q->where('role', User::ROLE_ASM)->where(function ($w) use ($current) {
                $w->where(fn ($ok) => $ok->where('is_active', true)
                    ->where('approval_status', User::APPROVAL_APPROVED)
                    ->whereNull('deleted_at'));
                if ($current !== null) {
                    $w->orWhere('id', $current->asm_id);
                }
            });
        });

        $areaRule = Rule::exists('areas', 'id')->where(function ($q) use ($current) {
            $q->where(function ($w) use ($current) {
                $w->where('is_active', true);
                if ($current !== null) {
                    $w->orWhere('id', $current->area_id);
                }
            });
        });

        return [
            'asm_id' => ['required', 'integer', $asmRule],
            'area_id' => ['required', 'integer', $areaRule],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'asm_id.required' => 'Pilih ASM.',
            'asm_id.integer' => 'ASM tidak valid.',
            'asm_id.exists' => 'ASM harus akun ASM yang aktif dan sudah disetujui.',
            'area_id.required' => 'Pilih area.',
            'area_id.integer' => 'Area tidak valid.',
            'area_id.exists' => 'Area harus area yang aktif.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date' => 'Format tanggal mulai tidak valid.',
            'start_date.date_format' => 'Format tanggal mulai tidak valid.',
            'end_date.date' => 'Format tanggal selesai tidak valid.',
            'end_date.date_format' => 'Format tanggal selesai tidak valid.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'notes.string' => 'Catatan tidak valid.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
            'end_previous.boolean' => 'Pilihan akhiri rotasi sebelumnya tidak valid.',
        ];
    }
}
