{{--
    Profil Saya untuk panel Sales & Logistik (salinan profil ASM: resources/views/asm/profile/edit.blade.php).
    Variabel tambahan: $layout ('sales-layout' | 'logistik-layout'), $prefix ('sales' | 'logistik').
    Area: area kerja hari ini (Sales) / "Semua area" (Logistik). Batasan sama dengan ASM:
    - Bisa diubah: nama panggilan, email, no HP, password.
    - Read-only (diatur Master): nama lengkap, username, jabatan, area aktif (rotasi), tanggal gabung.
    - Tanpa kartu Identitas aplikasi dan tanpa hapus akun.
    Gaya mengikuti halaman Pengguna:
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
@endphp

<x-dynamic-component :component="$layout" title="Profil Saya" :flash="false">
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
                        <p class="{{ $cardDesc }}">Perbarui nama panggilan dan kontak Anda.</p>
                    </div>

                    <form method="POST" action="{{ route($prefix.'.profile.update') }}" novalidate
                          x-data="{ submitting: false }" x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
                          class="flex flex-1 flex-col">
                        @csrf
                        @method('PATCH')

                        <div class="{{ $cardBody }}">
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

                    <form method="POST" action="{{ route($prefix.'.profile.password') }}" novalidate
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

            {{-- 3. Data kepegawaian (read-only, diatur Master) --}}
            <section aria-labelledby="employment-heading" class="{{ $card }}" data-testid="own-readonly">
                <div class="{{ $cardHeader }}">
                    <h2 id="employment-heading" class="{{ $cardTitle }}">Data kepegawaian</h2>
                    <p class="{{ $cardDesc }}">Diatur oleh Master.</p>
                </div>
                <dl class="grid grid-cols-1 gap-x-6 gap-y-4 p-5 sm:grid-cols-2 sm:p-6 xl:grid-cols-5">
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Nama lengkap</dt>
                        <dd class="{{ $dd }}">{{ $user->name }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Username</dt>
                        <dd class="{{ $dd }} break-all">{{ $user->username }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Jabatan</dt>
                        <dd class="{{ $dd }}">{{ $user->position ?: (\App\Models\User::DEFAULT_POSITIONS[$user->role] ?? $user->roleLabel()) }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Area aktif</dt>
                        <dd class="{{ $dd }}">{{ $areaLabel !== '' ? $areaLabel : 'Belum ada area' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="{{ $dt }}">Tanggal gabung</dt>
                        <dd class="{{ $dd }}">{{ $user->joined_at ? $user->joined_at->locale('id')->isoFormat('D MMM YYYY') : '-' }}</dd>
                    </div>
                </dl>
            </section>

            {{-- 4. Keamanan (tanpa hapus akun) --}}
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

                <form method="POST" action="{{ route($prefix.'.profile.logout-others') }}" novalidate x-on:submit="submitting = true" class="mt-4">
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
</x-dynamic-component>
