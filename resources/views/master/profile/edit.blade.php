{{--
    Profil Saya (khusus master). Gaya mengikuti halaman Pengguna:
    header band + kartu pertama menimpa header, teks berwarna tanpa badge, dark mode.

    Error per kartu memakai error bag terpisah:
    - updateProfile      -> kartu Informasi profil
    - updatePassword     -> kartu Ganti password
    - logoutOtherDevices -> dialog Keluar dari perangkat lain (dibuka otomatis bila ada error)
--}}
@php
    $card = 'flex flex-col rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';
    $cardDesc = 'mt-0.5 text-sm text-slate-500 dark:text-slate-400';
    $cardBody = 'grid flex-1 grid-cols-1 content-start gap-x-5 gap-y-5 p-5 sm:p-6 md:grid-cols-2';
    $cardFooter = 'mt-auto flex border-t border-slate-200 px-5 py-4 sm:px-6 md:justify-end dark:border-slate-800';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';

    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    $dd = 'mt-1 min-w-0 break-words text-sm font-medium text-slate-900 dark:text-slate-100';
    $muted = 'font-normal text-slate-500 dark:text-slate-400';

    $btnBase = 'inline-flex h-11 w-full items-center justify-center whitespace-nowrap rounded-md px-5 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:focus-visible:ring-offset-slate-900';
    $btnPrimary = $btnBase.' bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500';
    $btnOutline = $btnBase.' border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $btnDangerOutline = $btnBase.' border border-red-300 bg-white text-red-700 hover:bg-red-50 focus-visible:ring-red-600 dark:border-red-900 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-red-950 dark:focus-visible:ring-red-400';
    $btnDanger = $btnBase.' bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600 dark:bg-red-600 dark:hover:bg-red-500 dark:focus-visible:ring-red-400';

    $tz = 'Asia/Jakarta';
    $formatDate = fn ($date) => $date?->timezone($tz)->locale('id')->isoFormat('D MMM YYYY');
    $formatDateTime = fn ($date) => $date?->timezone($tz)->locale('id')->isoFormat('D MMM YYYY, HH.mm');

    $profileErrors = $errors->updateProfile;
    $passwordErrors = $errors->updatePassword;
    $logoutErrors = $errors->logoutOtherDevices;
    $appErrors = $errors->appSettings;

    // Nilai awal form identitas aplikasi (old() bila validasi gagal).
    $brandForm = [
        'name' => (string) old('app_name', $appBrand['name']),
        'company' => (string) old('company_name', $appBrand['company']),
        'currentLogo' => $appBrand['logo_url'],
        'removeLogo' => (bool) old('remove_logo', false),
    ];
@endphp

<x-master-layout title="Profil Saya" :flash="false">
    <x-page-header label="AKUN" title="Profil Saya" subtitle="Kelola data diri dan keamanan akun Anda." />

    <div x-data="{
            dialog: false,
            trigger: null,
            submitting: false,
            init() {
                @if ($logoutErrors->any())
                    this.$nextTick(() => this.ask(null));
                @endif
            },
            ask(el) {
                this.trigger = el;
                this.submitting = false;
                this.dialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$nextTick(() => document.getElementById('logout_password')?.focus());
            },
            close() {
                if (! this.dialog || this.submitting) return;
                this.dialog = false;
                document.documentElement.classList.remove('overflow-hidden');
                this.$focusSafely(this.trigger ?? this.$refs.logoutTrigger);
            },
            trap(e) {
                if (! this.$refs.dialog) return;
                const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex=\'-1\'])')]
                    .filter(el => el.offsetParent !== null);
                if (! items.length) return;
                const first = items[0], last = items[items.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            },
         }"
         x-on:keydown.escape.window="close()">

        <x-page-overlap class="space-y-6">
            {{-- Pesan sukses / gagal (solid, bisa ditutup) --}}
            @include('master.users._flash')

            {{-- 1. Kartu ringkasan --}}
            <section aria-label="Ringkasan akun" class="flex flex-col rounded-xl border border-slate-200 bg-white shadow-sm xl:flex-row dark:border-slate-800 dark:bg-slate-900">
                <div class="flex min-w-0 items-center gap-4 p-5 xl:w-[38%] xl:shrink-0">
                    <span class="inline-flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-blue-100 text-lg font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400" aria-hidden="true">{{ $user->initials() }}</span>
                    <div class="min-w-0">
                        <p class="break-words text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $user->name }}</p>
                        <p class="mt-0.5 break-words text-sm text-slate-500 dark:text-slate-400">
                            {{ '@'.$user->username }} · <span class="font-semibold text-blue-700 dark:text-blue-400">{{ $user->roleLabel() }}</span>
                        </p>
                    </div>
                </div>

                <dl class="grid flex-1 grid-cols-1 content-center gap-x-6 gap-y-4 border-t border-slate-200 p-5 sm:grid-cols-2 xl:grid-cols-4 xl:border-l xl:border-t-0 dark:border-slate-800">
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Email</dt>
                        <dd class="{{ $dd }} break-all">{{ $user->email ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">No HP</dt>
                        <dd class="{{ $dd }}">{{ $user->phone ?: '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Akun dibuat</dt>
                        <dd class="{{ $dd }}">{{ $formatDate($user->created_at) ?? '-' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Login sebelumnya</dt>
                        <dd class="{{ $dd }}">
                            @if ($previousLoginAt)
                                {{ $formatDateTime($previousLoginAt) }}
                                @if ($previousLoginIp)
                                    <span class="block break-all {{ $muted }}">IP {{ $previousLoginIp }}</span>
                                @endif
                            @else
                                -
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            {{-- 2. Informasi profil & Ganti password: 1 kolom, 2 kolom mulai lg; tinggi disamakan. --}}
            <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-2">
                {{-- a. Informasi profil --}}
                <section aria-labelledby="profile-heading" class="{{ $card }}">
                    <div class="{{ $cardHeader }}">
                        <h2 id="profile-heading" class="{{ $cardTitle }}">Informasi profil</h2>
                        <p class="{{ $cardDesc }}">Perbarui nama dan kontak Anda.</p>
                    </div>

                    <form method="POST" action="{{ route('master.profile.update') }}" novalidate
                          x-data="{ submitting: false }" x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
                          class="flex flex-1 flex-col">
                        @csrf
                        @method('PATCH')

                        <div class="{{ $cardBody }}">
                            <div class="min-w-0">
                                <x-input-label for="name" value="Nama lengkap" />
                                <x-text-input id="name" name="name" type="text" class="mt-1.5 block w-full"
                                              :value="old('name', $user->name)" required maxlength="100" autocomplete="name" />
                                <x-input-error :messages="$profileErrors->get('name')" class="mt-1.5" />
                            </div>

                            <div class="min-w-0">
                                <x-input-label for="nickname" value="Nama panggilan" />
                                <x-text-input id="nickname" name="nickname" type="text" class="mt-1.5 block w-full"
                                              :value="old('nickname', $user->nickname)" maxlength="30" autocomplete="nickname" />
                                <x-input-error :messages="$profileErrors->get('nickname')" class="mt-1.5" />
                            </div>

                            <div class="min-w-0">
                                <x-input-label for="email" value="Email" />
                                <x-text-input id="email" name="email" type="email" class="mt-1.5 block w-full"
                                              :value="old('email', $user->email)" autocomplete="email"
                                              autocapitalize="none" spellcheck="false" />
                                <x-input-error :messages="$profileErrors->get('email')" class="mt-1.5" />
                            </div>

                            <div class="min-w-0">
                                <x-input-label for="phone" value="No HP" />
                                <x-text-input id="phone" name="phone" type="tel" inputmode="tel" class="mt-1.5 block w-full"
                                              :value="old('phone', $user->phone)" maxlength="20" autocomplete="tel"
                                              placeholder="08xxxxxxxxxx" aria-describedby="phone-hint" />
                                <p id="phone-hint" class="{{ $hint }}">Diawali 08 atau +62.</p>
                                <x-input-error :messages="$profileErrors->get('phone')" class="mt-1.5" />
                            </div>

                            <div class="min-w-0">
                                <p class="block text-sm font-medium text-slate-700 dark:text-slate-300">Username</p>
                                <p class="mt-1.5 break-all text-sm text-slate-500 dark:text-slate-400">{{ $user->username }}</p>
                                <p class="{{ $hint }}">Username tidak bisa diubah.</p>
                            </div>
                        </div>

                        <div class="{{ $cardFooter }}">
                            <button type="submit" x-bind:disabled="submitting" class="{{ $btnPrimary }}">
                                <span x-text="submitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
                            </button>
                        </div>
                    </form>
                </section>

                {{-- b. Ganti password --}}
                <section id="ganti-password" aria-labelledby="password-heading" class="{{ $card }} scroll-mt-24">
                    <div class="{{ $cardHeader }}">
                        <h2 id="password-heading" class="{{ $cardTitle }}">Ganti password</h2>
                        <p class="{{ $cardDesc }}">Gunakan minimal 8 karakter.</p>
                    </div>

                    <form method="POST" action="{{ route('master.profile.password') }}" novalidate
                          x-data="{ submitting: false }" x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
                          class="flex flex-1 flex-col">
                        @csrf
                        @method('PUT')

                        {{-- Username tersembunyi untuk pengelola password browser --}}
                        <input type="text" name="username" value="{{ $user->username }}" autocomplete="username" class="hidden" tabindex="-1" aria-hidden="true" readonly>

                        <div class="grid flex-1 grid-cols-1 content-start gap-y-5 p-5 sm:p-6">
                            <div class="min-w-0">
                                <x-input-label for="current_password" value="Password saat ini" />
                                <div class="mt-1.5">
                                    <x-password-input id="current_password" name="current_password" class="block w-full"
                                                      required autocomplete="current-password" />
                                </div>
                                <x-input-error :messages="$passwordErrors->get('current_password')" class="mt-1.5" />
                            </div>

                            <div class="min-w-0">
                                <x-input-label for="password" value="Password baru" />
                                <div class="mt-1.5">
                                    <x-password-input id="password" name="password" class="block w-full"
                                                      required minlength="8" autocomplete="new-password" />
                                </div>
                                <x-input-error :messages="$passwordErrors->get('password')" class="mt-1.5" />
                            </div>

                            <div class="min-w-0">
                                <x-input-label for="password_confirmation" value="Konfirmasi password baru" />
                                <div class="mt-1.5">
                                    <x-password-input id="password_confirmation" name="password_confirmation" class="block w-full"
                                                      required autocomplete="new-password" />
                                </div>
                                <x-input-error :messages="$passwordErrors->get('password_confirmation')" class="mt-1.5" />
                            </div>
                        </div>

                        <div class="{{ $cardFooter }}">
                            <button type="submit" x-bind:disabled="submitting" class="{{ $btnPrimary }}">
                                <span x-text="submitting ? 'Menyimpan...' : 'Ganti password'">Ganti password</span>
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            {{-- 3. Identitas aplikasi (berlaku untuk seluruh pengguna) --}}
            <section id="identitas-aplikasi" aria-labelledby="app-settings-heading" class="{{ $card }} scroll-mt-24">
                <div class="{{ $cardHeader }}">
                    <h2 id="app-settings-heading" class="{{ $cardTitle }}">Identitas aplikasi</h2>
                    <p class="{{ $cardDesc }}">Berlaku untuk seluruh pengguna: sidebar, judul tab browser, dan halaman login.</p>
                </div>

                <form method="POST" action="{{ route('master.profile.app-settings') }}" enctype="multipart/form-data" novalidate
                      x-data="{
                          name: @js($brandForm['name']),
                          fallbackInitials: @js($appBrand['initials']),
                          currentLogo: @js($brandForm['currentLogo']),
                          removeLogo: @js($brandForm['removeLogo']),
                          fileUrl: null,
                          submitting: false,
                          get previewName() { return this.name.trim() || 'Nama aplikasi'; },
                          {{-- Sama dengan SettingService::appInitials(): huruf pertama dua kata pertama. --}}
                          get previewInitials() {
                              const initials = this.name.trim().split(/\s+/).filter(Boolean).slice(0, 2)
                                  .map(word => Array.from(word)[0]).join('').toUpperCase();
                              return initials || this.fallbackInitials;
                          },
                          get previewLogo() { return this.fileUrl ?? (this.removeLogo ? null : this.currentLogo); },
                          pick(event) {
                              const file = event.target.files?.[0];
                              if (this.fileUrl) URL.revokeObjectURL(this.fileUrl);
                              this.fileUrl = file && file.type.startsWith('image/') ? URL.createObjectURL(file) : null;
                              if (file) this.removeLogo = false;
                          },
                          clearFile() {
                              if (this.fileUrl) URL.revokeObjectURL(this.fileUrl);
                              this.fileUrl = null;
                              this.$refs.logoInput.value = '';
                          },
                      }"
                      x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
                      class="flex flex-1 flex-col">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="remove_logo" x-bind:value="removeLogo ? 1 : 0" value="{{ $brandForm['removeLogo'] ? 1 : 0 }}">

                    <div class="flex flex-col gap-6 p-5 sm:p-6 xl:flex-row">
                        <div class="grid min-w-0 flex-1 grid-cols-1 content-start gap-x-5 gap-y-5 md:grid-cols-2">
                            <div class="min-w-0">
                                <x-input-label for="app_name" value="Nama aplikasi" />
                                <x-text-input id="app_name" name="app_name" type="text" class="mt-1.5 block w-full"
                                              x-model="name" :value="$brandForm['name']" required maxlength="60" autocomplete="off" />
                                <x-input-error :messages="$appErrors->get('app_name')" class="mt-1.5" />
                            </div>

                            <div class="min-w-0">
                                <x-input-label for="company_name" value="Nama perusahaan" />
                                <x-text-input id="company_name" name="company_name" type="text" class="mt-1.5 block w-full"
                                              :value="$brandForm['company']" required maxlength="100" autocomplete="organization"
                                              aria-describedby="company-hint" />
                                <p id="company-hint" class="{{ $hint }}">Tampil di halaman login dan hak cipta.</p>
                                <x-input-error :messages="$appErrors->get('company_name')" class="mt-1.5" />
                            </div>


                            <div class="min-w-0 md:col-span-2">
                                <x-input-label for="logo" value="Logo" />
                                <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" x-ref="logoInput"
                                       x-on:change="pick($event)" aria-describedby="logo-hint"
                                       class="mt-1.5 block w-full min-w-0 rounded-md border border-slate-300 bg-white text-base text-slate-700 shadow-sm file:mr-3 file:h-11 file:cursor-pointer file:border-0 file:border-r file:border-slate-300 file:bg-slate-50 file:px-4 file:text-sm file:font-medium file:text-slate-900 hover:file:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 lg:text-sm lg:file:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:file:border-slate-700 dark:file:bg-slate-800 dark:file:text-slate-100 dark:hover:file:bg-slate-700 dark:focus-visible:ring-blue-500">
                                <p id="logo-hint" class="{{ $hint }}">PNG, JPG, atau WEBP, maksimal 1 MB. Sebaiknya persegi. Tanpa logo, dipakai inisial dari nama aplikasi.</p>

                                {{-- Logo saat ini / file baru + tombol teks --}}
                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                    <template x-if="fileUrl">
                                        <span class="flex items-center gap-x-3">
                                            <span class="text-slate-600 dark:text-slate-400">Logo baru dipilih.</span>
                                            <button type="button" x-on:click="clearFile()"
                                                    class="inline-flex min-h-[44px] items-center rounded font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 lg:min-h-0 dark:text-blue-400 dark:focus-visible:ring-blue-500">Batal pilih</button>
                                        </span>
                                    </template>
                                    <template x-if="! fileUrl && currentLogo && ! removeLogo">
                                        <span class="flex items-center gap-x-3">
                                            <img x-bind:src="currentLogo" alt="Logo saat ini" class="h-8 w-8 rounded-md border border-slate-200 object-contain dark:border-slate-700">
                                            <button type="button" x-on:click="removeLogo = true"
                                                    class="inline-flex min-h-[44px] items-center rounded font-semibold text-red-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 lg:min-h-0 dark:text-red-400 dark:focus-visible:ring-red-400">Hapus logo</button>
                                        </span>
                                    </template>
                                    <template x-if="! fileUrl && currentLogo && removeLogo">
                                        <span class="flex items-center gap-x-3">
                                            <span class="text-red-700 dark:text-red-400">Logo akan dihapus saat disimpan.</span>
                                            <button type="button" x-on:click="removeLogo = false"
                                                    class="inline-flex min-h-[44px] items-center rounded font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 lg:min-h-0 dark:text-blue-400 dark:focus-visible:ring-blue-500">Batal</button>
                                        </span>
                                    </template>
                                </div>
                                <x-input-error :messages="$appErrors->get('logo')" class="mt-1.5" />
                                <x-input-error :messages="$appErrors->get('remove_logo')" class="mt-1.5" />
                            </div>
                        </div>

                        {{-- Pratinjau langsung: seperti header sidebar --}}
                        <div class="min-w-0 xl:w-80 xl:shrink-0">
                            <p class="text-sm font-medium text-slate-700 dark:text-slate-300">Pratinjau</p>
                            <div class="mt-1.5 flex h-16 items-center gap-3 overflow-hidden rounded-lg border border-slate-200 bg-white px-5 dark:border-slate-800 dark:bg-slate-900" aria-hidden="true">
                                <template x-if="previewLogo">
                                    <img x-bind:src="previewLogo" alt="" class="h-8 w-8 shrink-0 rounded-md object-contain">
                                </template>
                                <template x-if="! previewLogo">
                                    <span x-text="previewInitials"
                                          class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-blue-800 text-[13px] font-bold text-white dark:bg-blue-600"></span>
                                </template>
                                <div class="min-w-0 leading-tight">
                                    <p class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="previewName">{{ $brandForm['name'] }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Panel Master</p>
                                </div>
                            </div>
                            <p class="{{ $hint }}">Perubahan tampil di sini sebelum disimpan.</p>
                        </div>
                    </div>

                    <div class="{{ $cardFooter }}">
                        <button type="submit" x-bind:disabled="submitting" class="{{ $btnPrimary }}">
                            <span x-text="submitting ? 'Menyimpan...' : 'Simpan pengaturan'">Simpan pengaturan</span>
                        </button>
                    </div>
                </form>
            </section>

            {{-- 4. Pengaturan absensi --}}
            <section id="pengaturan-absensi" aria-labelledby="attendance-heading" class="{{ $card }} scroll-mt-24">
                <div class="{{ $cardHeader }}">
                    <h2 id="attendance-heading" class="{{ $cardTitle }}">Pengaturan absensi</h2>
                    <p class="{{ $cardDesc }}">Jam masuk, toleransi keterlambatan, dan hari kerja untuk ASM dan Sales.</p>
                </div>

                @php
                    $settingService = app(App\Services\SettingService::class);
                    $currentWorkDays = old('work_days', explode(',', $settingService->get('attendance_work_days', '1,2,3,4,5,6')));
                    $workDaysOptions = [
                        1 => 'Senin',
                        2 => 'Selasa',
                        3 => 'Rabu',
                        4 => 'Kamis',
                        5 => 'Jumat',
                        6 => 'Sabtu',
                        7 => 'Minggu',
                    ];
                @endphp

                <form method="POST" action="{{ route('master.profile.attendance-settings') }}" novalidate
                      x-data="{ submitting: false }" x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
                      class="flex flex-1 flex-col">
                    @csrf
                    @method('PATCH')

                    <div class="grid flex-1 grid-cols-1 content-start gap-y-5 p-5 sm:p-6">
                        <div class="grid gap-x-5 gap-y-5 md:grid-cols-2">
                            <div class="min-w-0">
                                <x-input-label for="attendance_start_time" value="Jam masuk" />
                                <x-text-input id="attendance_start_time" name="attendance_start_time" type="time"
                                              class="mt-1.5 block w-full"
                                              :value="old('attendance_start_time', $settingService->get('attendance_start_time', '08:00'))"
                                              required aria-describedby="start-time-hint" />
                                <p id="start-time-hint" class="{{ $hint }}">Format 24 jam (HH:MM). Absen masuk setelah jam ini + toleransi = terlambat.</p>
                                <x-input-error :messages="$errors->attendanceSettings->get('attendance_start_time')" class="mt-1.5" />
                            </div>

                            <div class="min-w-0">
                                <x-input-label for="attendance_late_tolerance" value="Toleransi (menit)" />
                                <x-text-input id="attendance_late_tolerance" name="attendance_late_tolerance" type="text"
                                              inputmode="numeric" data-angka class="mt-1.5 block w-full" data-min="0" data-max="120"
                                              :value="old('attendance_late_tolerance', $settingService->get('attendance_late_tolerance', '0'))"
                                              required aria-describedby="tolerance-hint" />
                                <p id="tolerance-hint" class="{{ $hint }}">0-120 menit. Toleransi 0 = tanpa toleransi, 10 = terlambat jika absen setelah 08:10.</p>
                                <x-input-error :messages="$errors->attendanceSettings->get('attendance_late_tolerance')" class="mt-1.5" />
                            </div>
                        </div>

                        <div class="min-w-0">
                            <fieldset>
                                <legend class="block text-sm font-medium text-slate-700 dark:text-slate-300">Hari kerja</legend>
                                <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-7">
                                    @foreach ($workDaysOptions as $dayNum => $dayName)
                                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2 lg:min-h-0">
                                            <input type="checkbox" name="work_days[]" value="{{ $dayNum }}"
                                                   @checked(in_array((string) $dayNum, $currentWorkDays))
                                                   class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-2 focus:ring-blue-700 focus:ring-offset-2 dark:border-slate-700 dark:bg-slate-800 dark:focus:ring-blue-500 dark:focus:ring-offset-slate-900">
                                            <span class="text-sm text-slate-700 dark:text-slate-300">{{ $dayName }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <p class="{{ $hint }} mt-2">Minimal 1 hari harus dipilih. Hari kerja digunakan untuk menghitung kehadiran dalam rekap bulanan.</p>
                                <x-input-error :messages="$errors->attendanceSettings->get('work_days')" class="mt-1.5" />
                            </fieldset>
                        </div>
                    </div>

                    <div class="{{ $cardFooter }}">
                        <button type="submit" x-bind:disabled="submitting" class="{{ $btnPrimary }}">
                            <span x-text="submitting ? 'Menyimpan...' : 'Simpan pengaturan'">Simpan pengaturan</span>
                        </button>
                    </div>
                </form>
            </section>

            {{-- 5. Keamanan --}}
            <section aria-labelledby="security-heading" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="security-heading" class="{{ $cardTitle }}">Keamanan</h2>
                </div>
                <div class="flex flex-col gap-4 p-5 sm:p-6 md:flex-row md:items-center md:justify-between">
                    <p class="min-w-0 text-sm text-slate-600 dark:text-slate-400">
                        Jika Anda login di perangkat lain dan lupa keluar, keluarkan semua sesi lain di sini.
                    </p>
                    <button type="button" x-ref="logoutTrigger" x-on:click="ask($el)"
                            aria-haspopup="dialog" class="{{ $btnDangerOutline }} shrink-0">
                        Keluar dari perangkat lain
                    </button>
                </div>
            </section>
        </x-page-overlap>

        {{-- Dialog konfirmasi (markup & gaya sama dengan dialog halaman Pengguna).
             Mobile: panel dari bawah. Desktop: di tengah. --}}
        <div x-cloak x-show="dialog" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
            <div x-show="dialog" x-on:click="close()" aria-hidden="true"
                 x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                 x-transition:leave="transition-opacity duration-100 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                 class="absolute inset-0 bg-slate-900/60"></div>

            <div x-ref="dialog" x-show="dialog" role="dialog" tabindex="-1" aria-modal="true" aria-labelledby="logout-dialog-title" aria-describedby="logout-dialog-desc"
                 x-on:keydown.tab="trap($event)"
                 x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-full opacity-0 sm:translate-y-2" x-transition:enter-end="translate-y-0 opacity-100"
                 x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-full opacity-0 sm:translate-y-2"
                 class="relative w-full max-w-md rounded-t-xl border border-slate-200 bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] shadow-sm sm:rounded-xl sm:pb-6 dark:border-slate-800 dark:bg-slate-900">
                <h2 id="logout-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100">Keluar dari perangkat lain</h2>
                <p id="logout-dialog-desc" class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                    Semua sesi lain akan dikeluarkan. Sesi di perangkat ini tetap login. Masukkan password saat ini untuk melanjutkan.
                </p>

                <form method="POST" action="{{ route('master.profile.logout-others') }}" novalidate x-on:submit="submitting = true" class="mt-4">
                    @csrf
                    <input type="text" name="username" value="{{ $user->username }}" autocomplete="username" class="hidden" tabindex="-1" aria-hidden="true" readonly>

                    <x-input-label for="logout_password" value="Password saat ini" />
                    <div class="mt-1.5">
                        <x-password-input id="logout_password" name="password" class="block w-full"
                                          required autocomplete="current-password" />
                    </div>
                    <x-input-error :messages="$logoutErrors->get('password')" class="mt-1.5" />

                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" x-on:click="close()" x-bind:disabled="submitting" class="{{ $btnOutline }}">Batal</button>
                        <button type="submit" x-bind:disabled="submitting" class="{{ $btnDanger }}">
                            <span x-text="submitting ? 'Memproses...' : 'Keluarkan sesi lain'">Keluarkan sesi lain</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-master-layout>
