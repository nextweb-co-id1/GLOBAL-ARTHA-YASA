{{--
    Form Pembayaran tagihan konsinyasi (manual & dari kunjungan). Boleh sebagian (cicil).
    Nominal: input Rupiah dengan pemisah ribuan + tombol "Bayar lunas"; tanggal bayar (default hari ini,
    tidak di masa depan); metode Tunai/Transfer; bukti (foto nota, dikompres di browser) + pratinjau; catatan.
    Memakai Alpine "consignmentPaymentForm" (resources/js/consignments.js).
    Variabel: $outlet (dengan area), $visit (Visit|null), $summary (outletSummary), $today, $config.
--}}
@php
    use App\Enums\ConsignmentPaymentMethod;
    use App\Models\ConsignmentDocument;
    use App\Models\Visit;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btnPrimary = 'inline-flex h-12 w-full items-center justify-center rounded-lg bg-blue-800 px-6 text-base font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-blue-800 bg-white px-5 text-base font-semibold text-blue-800 hover:bg-blue-50 focus-within:outline-none focus-within:ring-2 focus-within:ring-blue-700 focus-within:ring-offset-2 sm:w-auto dark:border-blue-500 dark:bg-slate-900 dark:text-blue-400 dark:hover:bg-slate-800 dark:focus-within:ring-blue-500 dark:focus-within:ring-offset-slate-900';
    $btnSmall = 'inline-flex h-11 shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500';
    $input = 'mt-1.5 block h-11 w-full rounded-md border-slate-300 bg-white px-3 text-base text-slate-900 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $radio = 'h-4 w-4 border-slate-300 text-blue-800 focus:ring-blue-700 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500 dark:focus:ring-blue-500';

    $backUrl = $visit ? (Route::has('sales.visits.index') ? route('sales.visits.index') : route('sales.consignments.index')) : route('sales.consignments.payments.create');
    $oldAmount = is_scalar(old('amount')) ? (int) preg_replace('/\D/', '', (string) old('amount')) : 0;
    $method = old('method', ConsignmentPaymentMethod::Tunai->value);
@endphp

<x-sales-layout title="Pembayaran" :breadcrumbs="$visit ? [
    ['label' => 'Kunjungan', 'url' => (Route::has('sales.visits.index') ? route('sales.visits.index') : route('sales.consignments.index'))],
    ['label' => 'Pembayaran'],
] : [
    ['label' => 'Konsinyasi', 'url' => route('sales.consignments.index')],
    ['label' => 'Pembayaran', 'url' => route('sales.consignments.payments.index')],
    ['label' => $outlet->name],
]" :flash="false">
    <x-page-header label="TRANSAKSI" title="Pembayaran" :subtitle="$outlet->name">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="$backUrl">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap>
        <form method="POST" action="{{ route('sales.consignments.payments.store', $outlet) }}" enctype="multipart/form-data" novalidate
              x-data="consignmentPaymentForm(@js($config + ['outstanding' => $summary['outstanding'], 'amount' => $oldAmount]))"
              x-on:submit="submit($event)" x-on:pageshow.window="submitting = false"
              class="space-y-4">
            @csrf
            @if ($visit)
                <input type="hidden" name="visit_id" value="{{ $visit->id }}">
            @endif
            <input type="hidden" name="amount" x-bind:value="amount || ''">
            {{-- Bukti hasil kompresi (diisi JS lewat DataTransfer). --}}
            <input type="file" name="proof" x-ref="proofInput" class="hidden" tabindex="-1" aria-hidden="true">

            @include('master.users._flash')

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    <ul class="space-y-1">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Outlet & tagihan --}}
            <section aria-labelledby="outlet-title" class="{{ $card }} p-4 sm:p-5 {{ $visit ? 'border-l-4 border-l-blue-600 dark:border-l-blue-500' : '' }}">
                @if ($visit)
                    <p class="text-xs font-semibold uppercase tracking-wider text-blue-700 dark:text-blue-400">Pembayaran dari kunjungan {{ Visit::clock($visit->check_in_at) }}</p>
                @endif
                <h2 id="outlet-title" class="mt-1 break-words text-lg font-bold text-slate-900 dark:text-slate-100">{{ $outlet->name }}</h2>
                <p class="mt-0.5 flex flex-wrap gap-x-3 text-sm">
                    <span class="text-slate-500 dark:text-slate-400">{{ $outlet->code }}</span>
                    <span class="text-slate-500 dark:text-slate-400">{{ $outlet->area?->name }}</span>
                </p>
                <p class="mt-3 text-lg font-semibold leading-relaxed text-slate-900 sm:text-xl dark:text-slate-100">
                    Total tagihan <span class="tabular-nums">{{ ConsignmentDocument::rupiah($summary['billed']) }}</span>,
                    sudah dibayar <span class="tabular-nums text-emerald-700 dark:text-emerald-400">{{ ConsignmentDocument::rupiah($summary['paid']) }}</span>,
                    sisa <span class="tabular-nums text-amber-700 dark:text-amber-400">{{ ConsignmentDocument::rupiah($summary['outstanding']) }}</span>
                </p>
                @if ($summary['pending'] > 0)
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ ConsignmentDocument::rupiah($summary['pending']) }} masih menunggu validasi dan tidak bisa dibayar lagi.</p>
                @endif
            </section>

            @if ($summary['outstanding'] < 1)
                <section class="{{ $card }} p-5 text-center text-sm text-slate-600 dark:text-slate-400">
                    Tidak ada sisa tagihan di outlet ini.
                </section>
            @else
                <section aria-labelledby="pay-title" class="{{ $card }} space-y-4 p-4 sm:p-5">
                    <h2 id="pay-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data pembayaran</h2>

                    {{-- Nominal --}}
                    <div>
                        <x-input-label for="amount-display">Nominal <span class="text-red-700 dark:text-red-400">*</span></x-input-label>
                        <div class="mt-1.5 flex gap-2">
                            <div class="relative min-w-0 flex-1">
                                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-base text-slate-500 lg:text-sm dark:text-slate-400">Rp</span>
                                <input id="amount-display" type="text" inputmode="numeric" autocomplete="off" placeholder="0"
                                       x-bind:value="amountText" x-on:input="onAmountInput($event)"
                                       x-bind:aria-invalid="overLimit ? 'true' : 'false'" aria-describedby="amount-help"
                                       class="block h-11 w-full rounded-md border-slate-300 bg-white pl-10 pr-3 text-base font-semibold tabular-nums text-slate-900 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:focus:border-blue-500 dark:focus:ring-blue-500">
                            </div>
                            <button type="button" class="{{ $btnSmall }}" x-on:click="payFull()">Bayar lunas</button>
                        </div>
                        <p id="amount-help" class="mt-1.5 text-xs" aria-live="polite">
                            <span x-show="overLimit" x-cloak class="font-semibold text-red-700 dark:text-red-400" x-text="'Melebihi sisa tagihan ' + rupiah(outstanding) + '.'"></span>
                            <span x-show="! overLimit && amount > 0 && remaining > 0" x-cloak class="text-slate-600 dark:text-slate-400" x-text="'Sisa setelah bayar ' + rupiah(remaining) + ' (cicilan).'"></span>
                            <span x-show="! overLimit && amount > 0 && remaining === 0" x-cloak class="font-semibold text-emerald-700 dark:text-emerald-400">Lunas.</span>
                        </p>
                        <x-input-error :messages="$errors->get('amount')" class="mt-1.5" />
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {{-- Tanggal --}}
                        <div>
                            <x-input-label for="paid_at">Tanggal bayar <span class="text-red-700 dark:text-red-400">*</span></x-input-label>
                            <input id="paid_at" name="paid_at" type="date" max="{{ $today }}" value="{{ old('paid_at', $today) }}" required class="{{ $input }}">
                            <x-input-error :messages="$errors->get('paid_at')" class="mt-1.5" />
                        </div>

                        {{-- Metode --}}
                        <fieldset>
                            <legend class="block text-sm font-medium text-slate-700 dark:text-slate-300">Metode <span class="text-red-700 dark:text-red-400">*</span></legend>
                            <div class="mt-1.5 flex gap-6">
                                @foreach (ConsignmentPaymentMethod::cases() as $m)
                                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-base text-slate-900 lg:text-sm dark:text-slate-100">
                                        <input type="radio" name="method" value="{{ $m->value }}" class="{{ $radio }}" @checked($method === $m->value)> {{ $m->label() }}
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('method')" class="mt-1.5" />
                        </fieldset>
                    </div>
                </section>

                {{-- Bukti --}}
                <section aria-labelledby="proof-title" class="{{ $card }} p-4 sm:p-5">
                    <h2 id="proof-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Bukti pembayaran <span class="text-red-700 dark:text-red-400">*</span></h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Foto nota atau bukti transfer. Foto dikecilkan otomatis sebelum dikirim.</p>

                    <div class="mt-3" x-show="photoPreview" x-cloak>
                        <button type="button" x-on:click="zoom = true" class="block w-full rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700" aria-label="Perbesar pratinjau bukti">
                            <img x-bind:src="photoPreview" alt="Pratinjau bukti pembayaran" class="max-h-72 w-full rounded-lg border border-slate-200 object-contain dark:border-slate-800">
                        </button>
                    </div>

                    <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                        <label class="{{ $btnOutline }}">
                            <x-icon name="camera" />
                            <span x-text="photoBusy ? 'Memproses foto...' : (photoReady ? 'Ambil Ulang Foto' : 'Ambil Foto')">Ambil Foto</span>
                            <input type="file" accept="image/*" capture="environment" class="sr-only" x-on:change="pickPhoto($event)" x-bind:disabled="photoBusy">
                        </label>
                        <label class="{{ $btnOutline }}">
                            <x-icon name="arrow-down-tray" />
                            <span>Unggah dari galeri</span>
                            <input type="file" accept="image/*" class="sr-only" x-on:change="pickPhoto($event)" x-bind:disabled="photoBusy">
                        </label>
                    </div>
                    <p x-cloak x-show="photoError" x-text="photoError" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-400"></p>
                    <x-input-error :messages="$errors->get('proof')" class="mt-1.5" />
                    @if ($errors->any())
                        <p class="mt-2 text-xs text-amber-700 dark:text-amber-400">Pilih ulang foto bukti setelah memperbaiki isian.</p>
                    @endif
                </section>

                {{-- Catatan --}}
                <section class="{{ $card }} p-4 sm:p-5">
                    <x-input-label for="notes">Catatan <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></x-input-label>
                    <textarea id="notes" name="notes" rows="3" maxlength="1000" class="{{ $textarea }}" placeholder="Mis. cicilan pertama, transfer ke rekening BCA">{{ old('notes') }}</textarea>
                    <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
                </section>

                {{-- Simpan (sticky) --}}
                <section aria-label="Simpan pembayaran" class="{{ $card }} sticky bottom-[calc(88px+env(safe-area-inset-bottom))] z-20 flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5 lg:bottom-4">
                    <p class="text-sm text-slate-700 dark:text-slate-300" aria-live="polite">
                        <span class="font-bold tabular-nums text-slate-900 dark:text-slate-100" x-text="'Bayar ' + rupiah(amount)">Bayar Rp 0</span>
                        <span x-show="! photoReady" class="text-amber-700 dark:text-amber-400">· Bukti belum dipilih</span>
                    <span class="mt-0.5 block text-xs text-amber-700 dark:text-amber-400">Menunggu validasi ASM; tagihan berkurang setelah divalidasi.</span>
                    </p>
                    <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="! canSubmit">
                        <span x-text="submitting ? 'Menyimpan...' : 'Simpan Pembayaran'">Simpan Pembayaran</span>
                    </button>
                </section>

                {{-- Perbesar pratinjau --}}
                <div x-cloak x-show="zoom" x-on:keydown.escape.window="zoom = false" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 p-4" x-on:click="zoom = false" role="dialog" aria-modal="true" aria-label="Pratinjau bukti">
                    <img x-bind:src="photoPreview" alt="Pratinjau bukti pembayaran" class="max-h-[85vh] max-w-full rounded-lg object-contain">
                </div>
            @endif
        </form>
    </x-page-overlap>
</x-sales-layout>
