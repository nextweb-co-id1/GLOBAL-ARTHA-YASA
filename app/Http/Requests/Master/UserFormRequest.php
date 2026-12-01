<?php

namespace App\Http\Requests\Master;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Aturan bersama untuk form tambah & ubah pengguna (ASM / Logistik) oleh master.
 * Akses dibatasi oleh middleware route (auth + role:master).
 *
 * - Tambah: role dipilih di form (hanya ASM atau Logistik, lihat StoreUserRequest).
 * - Ubah: role dikunci, aturan memakai role akun yang sedang diubah.
 */
abstract class UserFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Akun yang sedang diubah (null saat tambah).
     */
    protected function managedUser(): ?User
    {
        $user = $this->route('managedUser');

        return $user instanceof User ? $user : null;
    }

    /**
     * Role yang dipakai untuk menentukan aturan: role akun (ubah) atau input role (tambah).
     */
    protected function targetRole(): ?string
    {
        if ($user = $this->managedUser()) {
            return $user->role;
        }

        $role = $this->input('role');

        return is_string($role) ? $role : null;
    }

    protected function prepareForValidation(): void
    {
        $data = [
            'is_active' => $this->boolean('is_active'),
        ];

        if (is_string($this->input('username'))) {
            $data['username'] = Str::lower(trim($this->input('username')));
        }

        if (is_string($this->input('name'))) {
            $data['name'] = trim(preg_replace('/\s+/', ' ', $this->input('name')));
        }

        // No HP: buang spasi, titik, tanda hubung, dan kurung; kosong -> null.
        if ($this->has('phone')) {
            $phone = preg_replace('/[\s.\-()]/', '', (string) $this->input('phone'));
            $data['phone'] = $phone === '' ? null : $phone;
        }

        // NIK: buang spasi dan tanda hubung.
        if (is_string($this->input('nik'))) {
            $nik = preg_replace('/[\s\-]/', '', $this->input('nik'));
            $data['nik'] = $nik === '' ? null : $nik;
        }

        // Nomor rekening / e-wallet: buang spasi, titik, dan tanda hubung.
        if ($this->has('bni_account_number') && $this->input('bni_account_number') !== null) {
            $number = preg_replace('/[\s.\-]/', '', (string) $this->input('bni_account_number'));
            $data['bni_account_number'] = $number === '' ? null : $number;
        }

        // Bank / e-wallet. Form lama (tanpa pilihan) yang mengirim nomor dianggap BNI.
        if ($this->has('payment_provider')) {
            $provider = trim((string) $this->input('payment_provider'));
            $data['payment_provider'] = $provider === '' ? null : $provider;
        } elseif (filled($data['bni_account_number'] ?? null)) {
            $data['payment_provider'] = 'bni';
        }
        foreach (['payment_provider_other', 'account_holder_name'] as $field) {
            if ($this->has($field)) {
                $value = trim(preg_replace('/\s+/', ' ', (string) $this->input($field)));
                $data[$field] = $value === '' ? null : $value;
            }
        }
        if (array_key_exists('payment_provider', $data) && $data['payment_provider'] !== 'lainnya') {
            $data['payment_provider_other'] = null;
        }

        // Area kosong -> null (area opsional untuk Logistik).
        if ($this->input('area_id') === '') {
            $data['area_id'] = null;
        }

        $this->merge($data);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $ignoreId = $this->managedUser()?->id;
        $isUpdate = $ignoreId !== null;

        return [
            'name'               => ['required', 'string', 'max:100'],
            'username'           => User::usernameRules($ignoreId),
            // Rule::unique ikut memeriksa akun yang di-soft delete.
            'email'              => ['nullable', 'email', Rule::unique('users', 'email')->ignore($ignoreId)],
            'nickname'           => ['nullable', 'string', 'max:30'],
            'phone'              => ['required', 'string', 'regex:'.User::PHONE_REGEX],
            // Area tugas opsional untuk ASM & Logistik. Area kerja ASM per periode diatur
            // lewat menu Rotasi Area ASM.
            'area_id'            => ['nullable', 'integer', Rule::exists('areas', 'id')->where('is_active', true)],
            'joined_at'          => ['required', 'date', 'before_or_equal:today'],
            'position'           => ['nullable', 'string', 'max:50'],
            'nik'                => $isUpdate
                ? ['nullable', 'regex:/^\d{16}$/']
                : ['required', 'regex:/^\d{16}$/'],
            // Format nomor dicek per bank / e-wallet di after().
            'bni_account_number' => ['nullable', 'string', 'max:30'],
            'payment_provider'   => ['nullable', 'string', Rule::in(array_keys(User::paymentProviders()))],
            'payment_provider_other' => ['nullable', 'required_if:payment_provider,lainnya', 'string', 'max:100'],
            'account_holder_name' => ['nullable', 'string', 'max:100'],
            'is_active'          => ['boolean'],
        ];
    }

    /**
     * Keunikan NIK dicek lewat nik_hash (kolom nik terenkripsi tidak bisa dicek unik).
     * Akun yang di-soft delete ikut diperiksa supaya tidak bentrok saat dipulihkan.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $nik = $this->input('nik');

                if (! is_string($nik) || ! preg_match('/^\d{16}$/', $nik) || $validator->errors()->has('nik')) {
                    return;
                }

                $taken = User::withTrashed()
                    ->where('nik_hash', User::hashNik($nik))
                    ->when($this->managedUser(), fn ($q, User $user) => $q->whereKeyNot($user->id))
                    ->exists();

                if ($taken) {
                    $validator->errors()->add('nik', 'NIK sudah terdaftar pada pengguna lain.');
                }
            },
            fn (Validator $validator) => $this->validatePaymentAccount($validator),
        ];
    }

    /**
     * Nomor rekening sesuai jenisnya: bank = angka sejumlah digit bank itu, e-wallet = nomor HP,
     * lainnya = 4–30 huruf/angka. Nomor diisi tanpa memilih bank / e-wallet -> ditolak.
     */
    private function validatePaymentAccount(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['bni_account_number', 'payment_provider'])) {
            return;
        }

        $number = $this->input('bni_account_number');
        $code = $this->input('payment_provider');
        if (blank($number)) {
            // Ubah: nomor kosong = tidak diubah. Tapi bila jenis bank / e-wallet diganti, nomor lama
            // (milik bank sebelumnya) tidak boleh dipakai -> wajib isi nomor baru.
            $existing = $this->managedUser();
            if ($existing && filled($existing->bni_account_number) && filled($code)
                && $code !== ($existing->payment_provider ?: 'bni')) {
                $validator->errors()->add('bni_account_number', 'Bank / e-wallet diganti: isi nomor rekening / akun yang baru.');
            }
            // Masih punya nomor tersimpan tetapi pilihan bank dikosongkan.
            if ($existing && filled($existing->bni_account_number) && $this->has('payment_provider') && blank($code)) {
                $validator->errors()->add('payment_provider', 'Pilih bank / e-wallet untuk nomor yang tersimpan.');
            }

            return;
        }
        if (blank($code)) {
            $validator->errors()->add('payment_provider', 'Pilih bank / e-wallet untuk nomor ini.');

            return;
        }

        $provider = User::paymentProviders()[$code];
        $label = $code === 'lainnya' ? ($this->input('payment_provider_other') ?: 'lainnya') : $provider['label'];
        $number = (string) $number;

        $error = match ($provider['type']) {
            'bank' => (function () use ($provider, $number, $label) {
                [$min, $max] = $provider['digits'] ?? [6, 20];
                if (preg_match('/^\d+$/', $number) && strlen($number) >= $min && strlen($number) <= $max) {
                    return null;
                }

                return 'Nomor rekening '.$label.' harus terdiri dari '.($min === $max ? $min : $min.'–'.$max).' digit angka.';
            })(),
            'ewallet' => preg_match('/^(08|628)\d{8,13}$/', $number)
                ? null
                : 'Nomor '.$label.' harus nomor HP yang terdaftar (diawali 08 atau 628, 10–15 digit).',
            default => preg_match('/^[A-Za-z0-9]{4,30}$/', $number)
                ? null
                : 'Nomor rekening / akun harus 4–30 huruf atau angka.',
        };

        if ($error) {
            $validator->errors()->add('bni_account_number', $error);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required'              => 'Nama lengkap wajib diisi.',
            'name.max'                   => 'Nama lengkap maksimal 100 karakter.',
            'name.string'                => 'Nama lengkap tidak valid.',
            'username.required'          => 'Username wajib diisi.',
            'username.min'               => 'Username minimal 4 karakter.',
            'username.max'               => 'Username maksimal 30 karakter.',
            'username.regex'             => 'Username hanya boleh berisi huruf kecil, angka, titik, dan underscore.',
            'username.unique'            => 'Username ini sudah dipakai.',
            'username.string'            => 'Username tidak valid.',
            'email.email'                => 'Format email tidak valid.',
            'email.unique'               => 'Email ini sudah dipakai oleh pengguna lain.',
            'nickname.string'               => 'Nama panggilan tidak valid.',
            'nickname.max'               => 'Nama panggilan maksimal 30 karakter.',
            'phone.required'             => 'Nomor handphone wajib diisi.',
            'phone.regex'                => 'Nomor handphone harus diawali 08 atau +62 dan terdiri dari 10–15 digit.',
            'phone.string'               => 'Nomor handphone tidak valid.',
            'role.required'              => 'Pilih role pengguna.',
            'role.in'                    => 'Role harus ASM atau Logistik.',
            'area_id.integer'            => 'Area tugas tidak valid.',
            'area_id.exists'             => 'Area tugas harus area yang aktif.',
            'joined_at.required'         => 'Tanggal gabung wajib diisi.',
            'joined_at.date'             => 'Format tanggal gabung tidak valid.',
            'joined_at.before_or_equal'  => 'Tanggal gabung tidak boleh di masa depan.',
            'position.string'               => 'Jabatan tidak valid.',
            'position.max'               => 'Jabatan maksimal 50 karakter.',
            'nik.required'               => 'NIK (KTP) wajib diisi.',
            'nik.regex'                  => 'NIK harus terdiri dari 16 digit angka.',
            'bni_account_number.max'     => 'Nomor rekening / akun maksimal 30 karakter.',
            'payment_provider.in'        => 'Bank / e-wallet tidak valid.',
            'payment_provider_other.required_if' => 'Tulis nama bank / e-wallet lainnya.',
            'payment_provider_other.max' => 'Nama bank / e-wallet maksimal 100 karakter.',
            'account_holder_name.max'    => 'Nama pemilik rekening maksimal 100 karakter.',
            'is_active.boolean'          => 'Status aktif tidak valid.',
            'password.required'          => 'Password wajib diisi.',
            'password.min'               => 'Password minimal 8 karakter.',
            'password.confirmed'         => 'Konfirmasi password tidak cocok.',
            'password.string'            => 'Password tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name'               => 'nama lengkap',
            'username'           => 'username',
            'email'              => 'email',
            'nickname'           => 'nama panggilan',
            'phone'              => 'nomor handphone',
            'role'               => 'role',
            'area_id'            => 'area tugas',
            'joined_at'          => 'tanggal gabung',
            'position'           => 'jabatan',
            'nik'                => 'NIK',
            'bni_account_number' => 'nomor rekening / e-wallet',
            'payment_provider'   => 'bank / e-wallet',
            'payment_provider_other' => 'nama bank / e-wallet lainnya',
            'account_holder_name' => 'nama pemilik rekening',
            'password'           => 'password',
        ];
    }
}
