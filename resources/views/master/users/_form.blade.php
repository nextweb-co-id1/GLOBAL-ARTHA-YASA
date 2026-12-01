{{--
    Multi-kartu form tambah / ubah pengguna (ASM & Logistik).
    - Tambah: pilih role ASM atau Logistik. Akun Sales dibuat ASM & disetujui Master.
    - Ubah: role dikunci (badge read-only).
    Variabel: $user (User), $areaOptions, $mode ('create' | 'edit').

    Kartu 1: Akun login (username, password)
    Kartu 2: Data pribadi (nama, panggilan, NIK, email, HP)
    Kartu 3: Data kepegawaian (role, jabatan, area, ASM, tanggal gabung, status)
    Kartu 4: Rekening (bank / e-wallet)
--}}
@php
    $isCreate = $mode === 'create';
    $oldRole = old('role', $user->role);
    $role = $isCreate
        ? (in_array($oldRole, \App\Models\User::MANAGEABLE_ROLES, true) ? $oldRole : 'asm')
        : $user->role;
    $selectedArea = (string) old('area_id', $user->area_id);
    $currentAreaInactive = ! $isCreate && $user->area && ! $user->area->is_active;

    $badge = 'inline-flex shrink-0 items-center rounded px-2 py-0.5 text-xs font-semibold';
    $roleBadge = [
        'asm' => 'bg-blue-50 text-blue-800 dark:bg-blue-500/10 dark:text-blue-400',
        'logistik' => 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-400',
    ];

    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800';
    $cardBody = 'grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2';
    $radioCard = 'flex min-h-[44px] cursor-pointer items-start gap-3 rounded-lg border border-slate-300 bg-white p-4 transition-colors hover:bg-slate-50 has-[:checked]:border-blue-800 has-[:checked]:bg-blue-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-blue-700 has-[:focus-visible]:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800 dark:has-[:checked]:border-blue-500 dark:has-[:checked]:bg-blue-500/10 dark:has-[:focus-visible]:ring-blue-500 dark:has-[:focus-visible]:ring-offset-slate-900';
    $radio = 'mt-0.5 h-4 w-4 shrink-0 border-slate-300 text-blue-800 focus:ring-0 focus:ring-offset-0 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500';
@endphp

<form method="POST" action="{{ $isCreate ? route('master.users.store') : route('master.users.update', $user) }}"
      x-data="{ role: @js($role), submitting: false }"
      x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
      novalidate
      class="flex flex-col gap-6">
    @csrf
    @unless ($isCreate)
        @method('PUT')
    @endunless

    {{-- ============================================================
         Kartu 1: Akun login
    ============================================================ --}}
    <section aria-labelledby="card-login-heading" class="{{ $card }}">
        <div class="{{ $cardHeader }}">
            <h2 id="card-login-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Akun login</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Pengguna masuk ke aplikasi memakai username, bukan email.</p>
        </div>
        <div class="{{ $cardBody }}">
            {{-- Username --}}
            <div class="min-w-0">
                <x-input-label for="username" value="Username" />
                <x-text-input id="username" name="username" type="text" class="mt-1.5 block w-full"
                              :value="old('username', $user->username)"
                              required minlength="4" maxlength="30"
                              autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false"
                              aria-describedby="username-hint" />
                <p id="username-hint" class="{{ $hint }}">4–30 karakter: huruf kecil, angka, titik, atau underscore.</p>
                <x-input-error :messages="$errors->get('username')" class="mt-1.5" />
            </div>

            {{-- Kolom kanan sengaja kosong --}}
            <div class="hidden md:block" aria-hidden="true"></div>

            {{-- Password (hanya saat tambah) --}}
            @if ($isCreate)
                <div class="min-w-0">
                    <x-input-label for="password" value="Password" />
                    <div class="mt-1.5">
                        <x-password-input id="password" name="password" class="block w-full"
                                          required minlength="8" autocomplete="new-password"
                                          aria-describedby="password-hint" />
                    </div>
                    <p id="password-hint" class="{{ $hint }}">Minimal 8 karakter.</p>
                    <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="password_confirmation" value="Konfirmasi password" />
                    <div class="mt-1.5">
                        <x-password-input id="password_confirmation" name="password_confirmation"
                                          class="block w-full" required autocomplete="new-password" />
                    </div>
                    <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1.5" />
                </div>
            @endif
        </div>
    </section>

    {{-- ============================================================
         Kartu 2: Data pribadi
    ============================================================ --}}
    <section aria-labelledby="card-pribadi-heading" class="{{ $card }}">
        <div class="{{ $cardHeader }}">
            <h2 id="card-pribadi-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data pribadi</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Identitas dan kontak pengguna. NIK disimpan terenkripsi.</p>
        </div>
        <div class="{{ $cardBody }}">
            {{-- Nama lengkap --}}
            <div class="min-w-0">
                <x-input-label for="name" value="Nama lengkap" />
                <x-text-input id="name" name="name" type="text" class="mt-1.5 block w-full"
                              :value="old('name', $user->name)"
                              required maxlength="100" autocomplete="off" />
                <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
            </div>

            {{-- Nama panggilan --}}
            <div class="min-w-0">
                <x-input-label for="nickname">Nama panggilan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <x-text-input id="nickname" name="nickname" type="text" class="mt-1.5 block w-full"
                              :value="old('nickname', $user->nickname)"
                              maxlength="30" autocomplete="off" />
                <x-input-error :messages="$errors->get('nickname')" class="mt-1.5" />
            </div>

            {{-- NIK --}}
            <div class="min-w-0">
                <x-input-label for="nik" value="NIK (KTP)" />
                <x-text-input id="nik" name="nik" type="text" inputmode="numeric" class="mt-1.5 block w-full"
                              :value="old('nik')"
                              :placeholder="$isCreate ? null : $user->nik_masked"
                              :required="$isCreate"
                              maxlength="16" autocomplete="off" aria-describedby="nik-hint" />
                <p id="nik-hint" class="{{ $hint }}">
                    16 digit sesuai KTP.
                    @if (! $isCreate && $user->nik_masked)
                        Kosongkan jika tidak diubah.
                    @endif
                </p>
                <x-input-error :messages="$errors->get('nik')" class="mt-1.5" />
            </div>

            {{-- Email --}}
            <div class="min-w-0">
                <x-input-label for="email">Email <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <x-text-input id="email" name="email" type="email" class="mt-1.5 block w-full"
                              :value="old('email', $user->email)"
                              autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="email-hint" />
                <p id="email-hint" class="{{ $hint }}">Hanya untuk kontak, tidak dipakai untuk login.</p>
                <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
            </div>

            {{-- No HP --}}
            <div class="min-w-0">
                <x-input-label for="phone" value="Nomor handphone" />
                <x-text-input id="phone" name="phone" type="tel" inputmode="tel" class="mt-1.5 block w-full"
                              :value="old('phone', $user->phone)"
                              required autocomplete="off" aria-describedby="phone-hint" />
                <p id="phone-hint" class="{{ $hint }}">Dipakai untuk komunikasi WhatsApp. Contoh: 081234567890.</p>
                <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
            </div>

            {{-- Kolom kanan sengaja kosong --}}
            <div class="hidden md:block" aria-hidden="true"></div>
        </div>
    </section>

    {{-- ============================================================
         Kartu 3: Data kepegawaian
    ============================================================ --}}
    <section aria-labelledby="card-pegawai-heading" class="{{ $card }}">
        <div class="{{ $cardHeader }}">
            <h2 id="card-pegawai-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data kepegawaian</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Informasi jabatan dan wilayah kerja.</p>
        </div>
        <div class="{{ $cardBody }}">
            {{-- Role: lebar penuh. Tambah = pilih ASM/Logistik; Ubah = dikunci. --}}
            @if ($isCreate)
                <fieldset class="min-w-0 md:col-span-2" aria-describedby="role-hint">
                    <legend class="block text-sm font-medium text-slate-700 dark:text-slate-300">Role</legend>
                    <div class="mt-1.5 grid grid-cols-1 gap-3 md:grid-cols-2">
                        <label class="{{ $radioCard }}">
                            <input type="radio" name="role" value="asm" x-model="role" class="{{ $radio }}" required @checked($role === 'asm')>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">Area Sales Manager</span>
                                <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">Membawahi dan membuat akun Sales di wilayahnya.</span>
                            </span>
                        </label>
                        <label class="{{ $radioCard }}">
                            <input type="radio" name="role" value="logistik" x-model="role" class="{{ $radio }}" required @checked($role === 'logistik')>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">Logistik</span>
                                <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">Mengelola stok dan pengiriman barang.</span>
                            </span>
                        </label>
                    </div>
                    <p id="role-hint" class="{{ $hint }}">Akun Sales dibuat oleh ASM dan disetujui Master lewat halaman Approval.</p>
                    <x-input-error :messages="$errors->get('role')" class="mt-1.5" />
                </fieldset>
            @else
                <div class="min-w-0 md:col-span-2">
                    <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Role</p>
                    <p class="mt-1.5">
                        <span class="{{ $badge }} {{ $roleBadge[$user->role] ?? $roleBadge['asm'] }}">{{ $user->roleName() }}</span>
                    </p>
                    <p class="{{ $hint }}">Role tidak bisa diubah supaya data ASM dan Logistik tidak tercampur.</p>
                </div>
            @endif

            {{-- Jabatan --}}
            <div class="min-w-0">
                <x-input-label for="position">Jabatan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <x-text-input id="position" name="position" type="text" class="mt-1.5 block w-full"
                              :value="old('position', $user->position)"
                              maxlength="50" autocomplete="off" aria-describedby="position-hint" />
                <p id="position-hint" class="{{ $hint }}">Diisi otomatis sesuai role jika dikosongkan.</p>
                <x-input-error :messages="$errors->get('position')" class="mt-1.5" />
            </div>

            {{-- Area tugas --}}
            <div class="min-w-0">
                <x-input-label for="area_id">Area tugas <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <x-select-input id="area_id" name="area_id" class="mt-1.5 block w-full">
                    <option value="">Tanpa area</option>
                    @foreach ($areaOptions as $areaOpt)
                        <option value="{{ $areaOpt->id }}" @selected($selectedArea === (string) $areaOpt->id)>
                            {{ $areaOpt->name }}
                        </option>
                    @endforeach
                </x-select-input>
                {{-- ASM: area kerja per periode diatur lewat menu Rotasi Area ASM. --}}
                <p class="{{ $hint }}" x-show="role === 'asm'" @if ($role !== 'asm') style="display: none" @endif>Area kerja ASM diatur lewat menu Rotasi Area ASM.</p>
                @if ($currentAreaInactive)
                    <p class="{{ $hint }}">Area saat ini ({{ $user->area->name }}) sudah nonaktif. Pilih area yang aktif.</p>
                @endif
                <x-input-error :messages="$errors->get('area_id')" class="mt-1.5" />
            </div>

            {{-- Tanggal bergabung --}}
            <div class="min-w-0">
                <x-input-label for="joined_at" value="Tanggal gabung" />
                <x-text-input id="joined_at" name="joined_at" type="date" class="mt-1.5 block w-full"
                              :value="old('joined_at', $user->joined_at?->format('Y-m-d'))"
                              max="{{ now()->toDateString() }}" required />
                <x-input-error :messages="$errors->get('joined_at')" class="mt-1.5" />
            </div>

            {{-- Status aktif --}}
            <div class="min-w-0">
                <p id="status-label" class="block text-sm font-medium text-slate-700 dark:text-slate-300">Status</p>
                <input type="hidden" name="is_active" value="0">
                <label for="is_active"
                       class="mt-1.5 flex min-h-[44px] cursor-pointer items-center justify-between gap-4 rounded-md border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900">
                    <span class="text-base text-slate-900 lg:text-sm dark:text-slate-100">Akun aktif</span>
                    <span class="relative inline-flex shrink-0 items-center">
                        <input type="checkbox" id="is_active" name="is_active" value="1" role="switch" class="peer sr-only"
                               aria-describedby="status-hint" @checked(old('is_active', $user->is_active ?? true))>
                        <span aria-hidden="true" class="h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-blue-800 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-700 peer-focus-visible:ring-offset-2 motion-reduce:transition-none dark:bg-slate-700 dark:peer-checked:bg-blue-600 dark:peer-focus-visible:ring-blue-500 dark:peer-focus-visible:ring-offset-slate-900"></span>
                        <span aria-hidden="true" class="pointer-events-none absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-5 motion-reduce:transition-none"></span>
                    </span>
                </label>
                <p id="status-hint" class="{{ $hint }}">Akun nonaktif tidak bisa masuk ke aplikasi.</p>
                <x-input-error :messages="$errors->get('is_active')" class="mt-1.5" />
            </div>
        </div>
    </section>

    {{-- ============================================================
         Kartu 4: Rekening
    ============================================================ --}}
    @include('users._payment-account-fields', ['isCreate' => $isCreate, 'user' => $user ?? null, 'card' => $card, 'cardHeader' => $cardHeader, 'cardBody' => $cardBody, 'hint' => $hint])

    {{-- Tombol aksi --}}
    <div class="flex flex-col-reverse gap-3 md:flex-row md:justify-end">
        <a href="{{ route('master.users.index') }}"
           class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
            Batal
        </a>
        <button type="submit"
                x-bind:disabled="submitting"
                class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
            <span x-text="submitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
        </button>
    </div>
</form>
