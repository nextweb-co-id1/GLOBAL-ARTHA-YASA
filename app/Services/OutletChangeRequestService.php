<?php

namespace App\Services;

use App\Enums\OutletType;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan perubahan data outlet oleh ASM/Sales (dipakai form ASM/Sales nanti).
 * Outlet TIDAK berubah di sini: diterapkan saat Master menyetujui (OutletChangeApprovalHandler).
 *
 * Hanya field di config('approvals.outlet_change_fields') yang dihitung; field lain diabaikan.
 * Foto baru (opsional) disimpan di disk privat; baru menjadi foto outlet saat disetujui.
 * Kesalahan dilempar sebagai ValidationException.
 */
class OutletChangeRequestService
{
    /** @return list<string> */
    public static function allowedFields(): array
    {
        return array_values((array) config('approvals.outlet_change_fields', []));
    }

    /**
     * @param  array<string, mixed>  $data  nilai baru (boleh berisi field lain; diabaikan)
     * @param  UploadedFile|null  $photo  foto tampak depan baru (sudah divalidasi sebagai gambar)
     */
    public function submit(Outlet $outlet, array $data, ?string $reason, User $by, ?UploadedFile $photo = null): OutletChangeRequest
    {
        if (! in_array($by->role, [User::ROLE_ASM, User::ROLE_SALES], true)) {
            throw ValidationException::withMessages(['submitted_by' => 'Hanya akun ASM atau Sales yang bisa mengajukan perubahan outlet.']);
        }
        if ($outlet->trashed()) {
            throw ValidationException::withMessages(['outlet_id' => 'Outlet sudah dihapus.']);
        }

        $this->validate($data);
        $changes = self::diff($outlet, $data);

        if ($changes === [] && ! $photo) {
            throw ValidationException::withMessages(['changes' => 'Tidak ada data yang berubah.']);
        }

        $disk = Storage::disk(OutletChangeRequest::photoDisk());
        $photoPath = $photo?->store(OutletChangeRequest::PHOTO_DIR, OutletChangeRequest::photoDisk());
        if ($photo && ! $photoPath) {
            throw ValidationException::withMessages(['photo' => 'Foto gagal disimpan. Coba lagi.']);
        }

        try {
            return $this->create($outlet, $changes, $reason, $by, $photoPath ?: null);
        } catch (\Throwable $e) {
            if ($photoPath) {
                $disk->delete($photoPath); // pengajuan batal dibuat -> jangan tinggalkan file yatim
            }
            throw $e;
        }
    }

    private function create(Outlet $outlet, array $changes, ?string $reason, User $by, ?string $photoPath): OutletChangeRequest
    {
        return DB::transaction(function () use ($outlet, $changes, $reason, $by, $photoPath) {
            $pending = OutletChangeRequest::query()->pending()
                ->where('outlet_id', $outlet->id)
                ->lockForUpdate()
                ->exists();
            if ($pending) {
                throw ValidationException::withMessages(['outlet_id' => 'Masih ada pengajuan perubahan untuk outlet ini yang menunggu approval.']);
            }

            return OutletChangeRequest::create([
                'outlet_id' => $outlet->id,
                'submitted_by' => $by->id,
                'changes' => $changes,
                'photo_path' => $photoPath,
                'reason' => filled($reason) ? trim($reason) : null,
            ]);
        });
    }

    /**
     * Selisih data baru dengan outlet sekarang, hanya field yang diizinkan.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(Outlet $outlet, array $data): array
    {
        $changes = [];
        foreach (self::allowedFields() as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $old = self::normalize($field, $outlet->getAttribute($field));
            $new = self::normalize($field, $data[$field]);
            if ($old !== $new) {
                $changes[$field] = ['old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    /**
     * Nilai pembanding/penyimpanan: teks di-trim (kosong = null), tipe = value enum,
     * koordinat = string 7 desimal (sama dengan kolom decimal 10,7).
     */
    public static function normalize(string $field, mixed $value): ?string
    {
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return match ($field) {
            'latitude', 'longitude' => is_numeric($value) ? number_format((float) $value, 7, '.', '') : (string) $value,
            default => trim((string) $value),
        };
    }

    private function validate(array $data): void
    {
        $errors = [];
        foreach (['name', 'address', 'type'] as $required) {
            if (array_key_exists($required, $data) && self::normalize($required, $data[$required]) === null) {
                $errors[$required] = 'Data ini wajib diisi.';
            }
        }
        if (isset($data['type']) && ! isset($errors['type'])) {
            $type = $data['type'] instanceof OutletType ? $data['type']->value : (string) $data['type'];
            if (! in_array($type, OutletType::values(), true)) {
                $errors['type'] = 'Tipe outlet tidak valid.';
            }
        }
        foreach (['latitude' => 90, 'longitude' => 180] as $field => $max) {
            $value = $data[$field] ?? null;
            if ($value !== null && $value !== '' && (! is_numeric($value) || abs((float) $value) > $max)) {
                $errors[$field] = 'Koordinat tidak valid.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
