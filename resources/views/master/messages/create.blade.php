{{--
    Pesan Baru (Master -> satu ASM aktif; Sales aktif juga bisa dipilih untuk menu Pesan panel Sales). Prefill lewat query (mis. dari halaman Approval):
    asm_id, category, subject, related_type (alias), related_id.
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800';
    $textarea = 'mt-1.5 block w-full rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $hint = 'mt-1.5 text-xs text-slate-500 dark:text-slate-400';
    $selectedAsm = (string) old('asm_id', $prefill['asm_id']);
    $selectedCategory = (string) old('category', $prefill['category']);
    $relatedType = old('related_type', $prefill['related_type']);
    $relatedId = old('related_id', $prefill['related_id']);
    $maxBody = \App\Models\Message::MAX_BODY;
    // Penerima aktif saja, dikelompokkan per role (ASM dulu). Label: nama · area.
    $recipientOptions = $recipients->groupBy('role')
        ->map(fn ($group) => $group->mapWithKeys(fn ($r) => [$r['id'] => $r['name'].($r['area'] ? ' · '.$r['area'] : '')])->all())
        ->all();
@endphp

<x-master-layout title="Pesan Baru" :breadcrumbs="[
    ['label' => 'Message Box', 'url' => route('master.messages.index')],
    ['label' => 'Pesan Baru'],
]" :flash="false">
    <x-page-header label="KOMUNIKASI" title="Pesan Baru" subtitle="Mulai percakapan dengan satu Area Sales Manager.">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('master.messages.index')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <form method="POST" action="{{ route('master.messages.store') }}" enctype="multipart/form-data" novalidate
              x-data="{ submitting: false, body: @js(old('body', '')) }"
              x-on:submit="if (submitting) { $event.preventDefault(); return; } submitting = true" x-on:pageshow.window="submitting = false"
              class="{{ $card }}">
            @csrf
            <div class="{{ $cardHeader }}">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Isi pesan</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Semua akun Master bisa melihat dan membalas percakapan ini.</p>
            </div>

            <div class="grid grid-cols-1 gap-5 p-5 sm:p-6 md:grid-cols-2">
                @if ($relatedInfo && $relatedType)
                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm md:col-span-2 dark:border-slate-800 dark:bg-slate-800/50" data-testid="related-info">
                        <p class="text-slate-700 dark:text-slate-300">
                            Terkait: <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $relatedInfo['title'] }}</span>
                            @if ($relatedInfo['url'])
                                <a href="{{ $relatedInfo['url'] }}" class="ml-1 rounded font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400">Lihat</a>
                            @endif
                        </p>
                        <input type="hidden" name="related_type" value="{{ $relatedType }}">
                        <input type="hidden" name="related_id" value="{{ $relatedId }}">
                    </div>
                @endif
                <x-input-error :messages="$errors->get('related_type')" class="md:col-span-2" />
                <x-input-error :messages="$errors->get('related_id')" class="md:col-span-2" />

                <div class="min-w-0">
                    <x-input-label for="asm_id" value="Kepada" />
                    <x-searchable-select id="asm_id" name="asm_id" :options="$recipientOptions" :selected="$selectedAsm"
                                         placeholder="Pilih ASM aktif" empty-text="Tidak ada ASM aktif" class="mt-1.5" />
                    @if ($recipients->isEmpty())
                        <p class="{{ $hint }}">Belum ada ASM atau Sales aktif.</p>
                    @endif
                    <x-input-error :messages="$errors->get('asm_id')" class="mt-1.5" />
                </div>

                <div class="min-w-0">
                    <x-input-label for="category" value="Kategori" />
                    <x-select-input id="category" name="category" class="mt-1.5 block h-11 w-full" required>
                        <option value="">Pilih kategori</option>
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}" @selected($selectedCategory === $value)>{{ $label }}</option>
                        @endforeach
                    </x-select-input>
                    <x-input-error :messages="$errors->get('category')" class="mt-1.5" />
                </div>

                <div class="min-w-0 md:col-span-2">
                    <x-input-label for="subject" value="Subjek" />
                    <x-text-input id="subject" name="subject" type="text" class="mt-1.5 block w-full" maxlength="150" required
                                  :value="old('subject', $prefill['subject'])" />
                    <x-input-error :messages="$errors->get('subject')" class="mt-1.5" />
                </div>

                <div class="min-w-0 md:col-span-2">
                    <x-input-label for="body" value="Pesan" />
                    <textarea id="body" name="body" rows="6" maxlength="{{ $maxBody }}" x-model="body"
                              aria-describedby="body-count" class="{{ $textarea }}">{{ old('body') }}</textarea>
                    <p id="body-count" class="{{ $hint }} text-right tabular-nums" aria-live="polite"><span x-text="body.length">{{ mb_strlen(old('body', '')) }}</span>/{{ number_format($maxBody, 0, ',', '.') }} karakter · wajib jika tanpa lampiran</p>
                    <x-input-error :messages="$errors->get('body')" class="mt-1.5" />
                </div>

                <div class="min-w-0 md:col-span-2">
                    <span class="block text-sm font-medium text-slate-700 dark:text-slate-300">Lampiran <span class="font-normal text-slate-500 dark:text-slate-400">(opsional)</span></span>
                    <div class="mt-1.5">
                        @include('master.messages._attachments-input', ['inputId' => 'attachments'])
                    </div>
                    <x-input-error :messages="array_merge($errors->get('attachments'), $errors->get('attachments.*') ? array_merge(...array_values($errors->get('attachments.*'))) : [])" class="mt-1.5" />
                </div>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-slate-200 px-5 py-4 sm:px-6 md:flex-row md:justify-end dark:border-slate-800">
                <a href="{{ route('master.messages.index') }}"
                   class="inline-flex h-11 w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 text-sm font-medium text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 md:w-auto lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">Batal</a>
                <button type="submit" x-bind:disabled="submitting"
                        class="inline-flex h-11 w-full items-center justify-center rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:w-auto lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900">
                    <span x-text="submitting ? 'Mengirim...' : 'Kirim'">Kirim</span>
                </button>
            </div>
        </form>
    </x-page-overlap>
</x-master-layout>
