{{--
    Kartu "Rekening" bersama (form pengguna Master & form akun Sales ASM).
    Pilihan semua bank, bank digital, BPD, dan e-wallet (config/payment_providers.php) + "Lainnya"
    (nama diketik sendiri). Nomor disimpan terenkripsi di users.bni_account_number.

    Variabel: $isCreate (bool), $user (?User), $card, $cardHeader, $cardBody, $hint (kelas CSS form induk).
--}}
@php
    $providers = \App\Models\User::paymentProviders();
    $groups = [
        'Bank' => array_filter($providers, fn ($p) => $p['type'] === 'bank'),
        'E-Wallet' => array_filter($providers, fn ($p) => $p['type'] === 'ewallet'),
    ];
    // Untuk Alpine: jenis & jumlah digit per kode.
    $meta = collect($providers)->map(fn ($p) => ['type' => $p['type'], 'label' => $p['label'], 'digits' => $p['digits'] ?? null])->all();

    $savedProvider = $isCreate ? null : ($user->payment_provider ?: ($user->bni_account_number ? 'bni' : null));
    $selected = old('payment_provider', $savedProvider ?? '');
    $masked = $isCreate ? null : $user->bni_account_masked;
@endphp

<section aria-labelledby="card-rekening-heading" class="{{ $card }}"
         x-data="{
             meta: @js($meta),
             provider: @js($selected),
             get info() { return this.meta[this.provider] ?? null; },
             get type() { return this.info?.type ?? null; },
             get numberLabel() {
                 if (this.type === 'ewallet') return 'Nomor HP ' + this.info.label;
                 if (this.type === 'bank') return 'Nomor rekening ' + this.info.label;
                 return 'Nomor rekening / akun';
             },
             get numberHint() {
                 if (this.type === 'ewallet') return 'Nomor HP yang terdaftar di ' + this.info.label + ', diawali 08 atau 628.';
                 if (this.type === 'bank' && this.info.digits) {
                     const [a, b] = this.info.digits;
                     return (a === b ? a : a + '–' + b) + ' digit angka.';
                 }
                 if (this.type === 'other') return '4–30 huruf atau angka.';
                 return 'Pilih bank / e-wallet dulu.';
             },
         }">
    <div class="{{ $cardHeader }}">
        <h2 id="card-rekening-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Rekening</h2>
        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Rekening bank atau e-wallet untuk pembayaran. Opsional. Nomor disimpan terenkripsi.</p>
    </div>
    <div class="{{ $cardBody }}">
        {{-- Bank / e-wallet --}}
        <div class="min-w-0" x-on:change="provider = $event.detail.value">
            <x-input-label for="payment_provider" value="Bank / e-wallet" />
            <div class="mt-1.5">
                <x-searchable-select 
                    name="payment_provider"
                    :options="$groups + ['Tidak ada di daftar' => ['lainnya' => 'Lainnya (tulis sendiri)…']]"
                    :selected="$selected"
                    placeholder="— Tidak ada / belum diisi —"
                    id="payment_provider"
                    aria-describedby="provider-hint"
                />
            </div>
            <p id="provider-hint" class="{{ $hint }}">Bank umum, bank digital, bank daerah, atau e-wallet (DANA, GoPay, OVO, ShopeePay, dll.).</p>
            <x-input-error :messages="$errors->get('payment_provider')" class="mt-1.5" />
        </div>
                    id="payment_provider"
                    aria-describedby="provider-hint"
                />
            </div>
            <p id="provider-hint" class="{{ $hint }}">Bank umum, bank digital, bank daerah, atau e-wallet (DANA, GoPay, OVO, ShopeePay, dll.).</p>
            <x-input-error :messages="$errors->get('payment_provider')" class="mt-1.5" />
        </div>

        {{-- Nama bank / e-wallet lainnya --}}
        <div class="min-w-0" x-show="provider === 'lainnya'" x-cloak @if ($selected !== 'lainnya') style="display: none" @endif>
            <x-input-label for="payment_provider_other" value="Nama bank / e-wallet" />
            <x-text-input id="payment_provider_other" name="payment_provider_other" type="text" class="mt-1.5 block w-full"
                          :value="old('payment_provider_other', $isCreate ? null : $user->payment_provider_other)"
                          maxlength="100" placeholder="Mis. BPR Sejahtera, Flip, Jenius Pay"
                          x-bind:required="provider === 'lainnya'" x-bind:disabled="provider !== 'lainnya'" />
            <x-input-error :messages="$errors->get('payment_provider_other')" class="mt-1.5" />
        </div>

        {{-- Nomor rekening / akun --}}
        <div class="min-w-0">
            <x-input-label for="bni_account_number"><span x-text="numberLabel">Nomor rekening / akun</span></x-input-label>
            <x-text-input id="bni_account_number" name="bni_account_number" type="text"
                          class="mt-1.5 block w-full"
                          :value="old('bni_account_number')"
                          :placeholder="$masked"
                          x-bind:inputmode="type === 'other' ? 'text' : 'numeric'"
                          maxlength="30" autocomplete="off" aria-describedby="account-number-hint" />
            <p id="account-number-hint" class="{{ $hint }}">
                <span x-text="numberHint"></span>
                @if ($masked)
                    Kosongkan jika tidak diubah.
                @endif
            </p>
            <x-input-error :messages="$errors->get('bni_account_number')" class="mt-1.5" />
        </div>

        {{-- Nama pemilik --}}
        <div class="min-w-0">
            <x-input-label for="account_holder_name" value="Nama pemilik rekening" />
            <x-text-input id="account_holder_name" name="account_holder_name" type="text" class="mt-1.5 block w-full"
                          :value="old('account_holder_name', $isCreate ? null : $user->account_holder_name)"
                          maxlength="100" autocomplete="off" placeholder="Sesuai buku tabungan / aplikasi" />
            <p class="{{ $hint }}">Opsional. Isi bila berbeda dari nama lengkap.</p>
            <x-input-error :messages="$errors->get('account_holder_name')" class="mt-1.5" />
        </div>
    </div>
</section>
