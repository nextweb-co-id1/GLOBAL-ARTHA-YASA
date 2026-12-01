{{--
    Form ajukan / revisi akun Sales oleh ASM. Gaya sama dengan form Pengguna master
    (kartu Akun login, Data pribadi, Data kepegawaian, Rekening), TANPA pilihan role,
    TANPA pilihan ASM atasan (selalu ASM yang login), dan TANPA status aktif.
    Variabel: $user (User), $areaOptions (area ASM saat ini), $mode ('create' | 'edit').
--}}
@php
    $isCreate = $mode === 'create';
    $selectedArea = (string) old('area_id', $user->area_id);
    // Revisi: area lama bisa jadi bukan area ASM lagi (rotasi berganti) -> wajib pilih ulang.
    $areaOutsideScope = ! $isCreate && $user->area_id && ! $areaOptions->contains('id', $user->area_id);

    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800';
    $cardBody = 'grid grid-cols-1 gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2';
@endphp

<form method="POST" action="{{ $isCreate ? route('asm.sales-accounts.store') : route('asm.sales-accounts.update', $user) }}"
      x-data="{ submitting: false }"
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

            {{-- Password: wajib saat mengajukan; saat revisi kosongkan bila tidak diubah. --}}
                <div class="min-w-0">
                    <x-input-label for="password" value="Password" />
                    <div class="mt-1.5">
                        <x-password-input id="password" name="password" class="block w-full"
                                          :required="$isCreate" minlength="8" autocomplete="new-password"
                                          aria-describedby="password-hint" />
                    </div>
                    <p id="password-hint" class="{{ $hint }}">Minimal 8 karakter.{{ $isCreate ? '' : ' Kosongkan jika tidak diubah.' }}</p>
                    <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
                </div>
                <div class="min-w-0">
                    <x-input-label for="password_confirmation" value="Konfirmasi password" />
                    <div class="mt-1.5">
                        <x-password-input id="password_confirmation" name="password_confirmation"
                                          class="block w-full" :required="$isCreate" autocomplete="new-password" />
                    </div>
                    <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1.5" />
                </div>
        </div>
    </section>

    {{-- ============================================================
         Kartu 2: Data pribadi
    ============================================================ --}}
    <section aria-labelledby="card-pribadi-heading" class="{{ $card }}">
        <div class="{{ $cardHeader }}">
            <h2 id="card-pribadi-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data pribadi</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Identitas dan kontak sales. NIK disimpan terenkripsi.</p>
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
            {{-- Jabatan --}}
            <div class="min-w-0">
                <x-input-label for="position">Jabatan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                <x-text-input id="position" name="position" type="text" class="mt-1.5 block w-full"
                              :value="old('position', $user->position)"
                              maxlength="50" autocomplete="off" aria-describedby="position-hint" />
                <p id="position-hint" class="{{ $hint }}">Diisi otomatis "Sales" jika dikosongkan.</p>
                <x-input-error :messages="$errors->get('position')" class="mt-1.5" />
            </div>

            {{-- Area tugas: wajib, hanya area ASM saat ini (rotasi yang berjalan) --}}
            <div class="min-w-0">
                <x-input-label for="area_id" value="Area tugas" />
                <x-select-input id="area_id" name="area_id" class="mt-1.5 block w-full" required aria-describedby="area-hint">
                    <option value="">Pilih area</option>
                    @foreach ($areaOptions as $areaOpt)
                        <option value="{{ $areaOpt->id }}" @selected($selectedArea === (string) $areaOpt->id)>
                            {{ $areaOpt->name }}
                        </option>
                    @endforeach
                </x-select-input>
                <p id="area-hint" class="{{ $hint }}">Hanya area yang Anda pegang saat ini.</p>
                @if ($areaOutsideScope)
                    <p class="{{ $hint }}">Area sebelumnya ({{ $user->area?->name ?? '-' }}) bukan area Anda saat ini. Pilih area lain.</p>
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

        </div>
    </section>

    {{-- ============================================================
         Kartu 4: Rekening
    ============================================================ --}}
    @include('users._payment-account-fields', ['isCreate' => $isCreate, 'user' => $user ?? null, 'card' => $card, 'cardHeader' => $cardHeader, 'cardBody' => $cardBody, 'hint' => $hint])

    {{-- Tombol aksi --}}
    <div class="flex flex-col-reverse gap-3 md:flex-row md:justify-end">
        <a href="{{ $isCreate ? route('asm.sales-accounts.index') : route('asm.sales-accounts.show', $user) }}"
           class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
            Batal
        </a>
        <button type="submit"
                x-bind:disabled="submitting"
                class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
            <span x-text="submitting ? 'Mengirim...' : @js($isCreate ? 'Ajukan' : 'Ajukan ulang')">{{ $isCreate ? 'Ajukan' : 'Ajukan ulang' }}</span>
        </button>
    </div>
</form>
