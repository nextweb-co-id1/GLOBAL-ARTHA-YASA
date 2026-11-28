{{--
    Laporan & selesai kunjungan: hasil (kartu pilihan), catatan, foto tambahan (maks N, dikompres),
    lokasi selesai diambil otomatis bila diizinkan (tidak wajib).
    Variabel: $visit (berjalan, milik user), $config (untuk Alpine "visitReport").
--}}
@php
    use App\Enums\VisitResult;
    use App\Models\Visit;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btnPrimary = 'inline-flex h-12 w-full items-center justify-center rounded-lg bg-blue-800 px-6 text-base font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 md:w-auto dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus-within:ring-2 focus-within:ring-blue-700 focus-within:ring-offset-2 sm:w-auto dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-within:ring-blue-500 dark:focus-within:ring-offset-slate-900';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
@endphp

<x-sales-layout title="Laporan Kunjungan" :breadcrumbs="[
    ['label' => 'Kunjungan', 'url' => route('sales.visits.index')],
    ['label' => 'Laporan'],
]" :flash="false">
    <x-page-header label="KUNJUNGAN" title="Laporan Kunjungan" :subtitle="$visit->outlet?->name.' · check-in '.Visit::clock($visit->check_in_at)">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.visits.index')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap>
        <form method="POST" action="{{ route('sales.visits.finish', $visit) }}" enctype="multipart/form-data" novalidate
              x-data="visitReport(@js($config + ['result' => old('result', $visit->result?->value ?? ''), 'notes' => old('notes', '')]))"
              x-on:submit="submit($event)" x-on:pageshow.window="submitting = false" class="space-y-4">
            @csrf
            <input type="hidden" name="latitude" x-bind:value="lat">
            <input type="hidden" name="longitude" x-bind:value="lng">
            <input type="file" name="photos[]" multiple x-ref="photosInput" class="hidden" tabindex="-1" aria-hidden="true">

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    <ul class="space-y-1">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (filled($visit->task?->notes))
                <section class="{{ $card }} p-4 sm:p-5">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Instruksi ASM</h2>
                    <p class="mt-1 break-words text-sm text-slate-700 dark:text-slate-300">{{ $visit->task->notes }}</p>
                </section>
            @endif

            {{-- Order (Take Order) & Titip/Konsinyasi --}}
            <section aria-labelledby="visit-order-title" class="{{ $card }} p-4 sm:p-5">
                <h2 id="visit-order-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Order &amp; Titip</h2>
                <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Order dari kunjungan ini otomatis mengisi hasil "Ada order".</p>
                @include('sales.visits._orders', ['visit' => $visit])
            </section>

            {{-- Hasil kunjungan --}}
            <fieldset class="{{ $card }} p-4 sm:p-5">
                <legend class="sr-only">Hasil kunjungan</legend>
                <p class="text-base font-semibold text-slate-900 dark:text-slate-100" aria-hidden="true">Hasil kunjungan</p>
                <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (VisitResult::cases() as $r)
                        <label class="flex min-h-[56px] cursor-pointer items-start gap-3 rounded-lg border px-3 py-3 focus-within:ring-2 focus-within:ring-blue-700 dark:focus-within:ring-blue-500"
                               x-bind:class="result === @js($r->value) ? 'border-blue-700 bg-blue-50 dark:border-blue-500 dark:bg-blue-500/10' : 'border-slate-200 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50'">
                            <input type="radio" name="result" value="{{ $r->value }}" x-model="result"
                                   class="mt-0.5 h-5 w-5 shrink-0 border-slate-300 text-blue-800 focus:ring-0 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500">
                            <span>
                                <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $r->label() }}</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $r->description() }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('result')" class="mt-2" />
            </fieldset>

            {{-- Catatan --}}
            <section class="{{ $card }} p-4 sm:p-5">
                <x-input-label for="notes">
                    Catatan <span class="font-normal text-slate-500 dark:text-slate-400" x-text="needsNotes ? '(wajib untuk Lainnya)' : '(opsional)'">(opsional)</span>
                </x-input-label>
                <textarea id="notes" name="notes" rows="3" maxlength="1000" x-model="notes" class="{{ $textarea }}"
                          placeholder="Mis. stok masih banyak, minta kunjungan minggu depan" x-bind:required="needsNotes"></textarea>
                <x-input-error :messages="$errors->get('notes')" class="mt-1.5" />
            </section>

            {{-- Foto tambahan --}}
            <section class="{{ $card }} p-4 sm:p-5">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Foto tambahan <span class="text-sm font-normal text-slate-500 dark:text-slate-400">(opsional, maks {{ $config['maxPhotos'] }})</span></h2>

                <ul class="mt-3 grid grid-cols-3 gap-2" x-show="photos.length" x-cloak>
                    <template x-for="(p, i) in photos" x-bind:key="p.url">
                        <li class="relative">
                            <img x-bind:src="p.url" x-bind:alt="'Foto tambahan ' + (i + 1)" class="aspect-square w-full rounded-lg border border-slate-200 object-cover dark:border-slate-800">
                            <button type="button" x-on:click="removePhoto(i)" x-bind:aria-label="'Hapus foto ' + (i + 1)"
                                    class="absolute right-1 top-1 inline-flex h-8 items-center rounded-md bg-white/90 px-2 text-xs font-semibold text-red-700 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 dark:bg-slate-900/90 dark:text-red-400">Hapus</button>
                        </li>
                    </template>
                </ul>

                <label class="{{ $btnOutline }} mt-3" x-show="remaining > 0">
                    <x-icon name="camera" />
                    <span x-text="busy ? 'Memproses foto...' : 'Tambah Foto'">Tambah Foto</span>
                    <input type="file" accept="image/*" multiple class="sr-only" x-on:change="addPhotos($event)" x-bind:disabled="busy">
                </label>
                <p x-cloak x-show="photoError" x-text="photoError" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-400"></p>
                <x-input-error :messages="array_merge($errors->get('photos'), $errors->get('photos.*'))" class="mt-2" />
            </section>

            {{-- Selesai --}}
            <section class="{{ $card }} sticky bottom-[calc(88px+env(safe-area-inset-bottom))] z-20 space-y-2 p-4 sm:p-5 lg:static">
                <p class="text-xs text-slate-500 dark:text-slate-400" aria-live="polite" x-text="locationNote"></p>
                <button type="submit" class="{{ $btnPrimary }}" x-bind:disabled="! canSubmit">
                    <span x-text="submitting ? 'Menyimpan...' : 'Selesai'">Selesai</span>
                </button>
            </section>
        </form>
    </x-page-overlap>
</x-sales-layout>
