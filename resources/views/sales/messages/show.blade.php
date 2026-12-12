{{--
    Percakapan (Sales): pesan dari Master & balasan Sales. Bubble memakai partial master
    (master/messages/_message) dengan route lampiran Sales. Variabel: $thread, $viewer.
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

<x-sales-layout :title="$thread->subject" :breadcrumbs="[
    ['label' => 'Pesan', 'url' => route('sales.messages.index')],
    ['label' => 'Percakapan'],
]" :flash="false">
    <x-page-header label="KOMUNIKASI" :title="$thread->subject"
                   :subtitle="($thread->category?->label() ?? '').' · dari '.($thread->creator?->name ?? 'Master').' · '.($thread->isOpen() ? 'Terbuka' : 'Selesai')">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('sales.messages.index')">Kembali</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- openImage(): gambar lampiran dibuka di tab baru. --}}
        <section class="{{ $card }} p-4 sm:p-6" x-data="{ openImage(url) { window.open(url, '_blank', 'noopener') } }">
            <ul class="space-y-4" data-testid="sales-messages">
                @foreach ($thread->messages as $message)
                    @include('master.messages._message', ['message' => $message, 'thread' => $thread, 'viewer' => $viewer, 'attachmentRoute' => 'sales.messages.attachments'])
                @endforeach
            </ul>
            <span id="pesan-terbaru"></span>
        </section>

        @if ($thread->isOpen())
            <form method="POST" action="{{ route('sales.messages.reply', $thread) }}" enctype="multipart/form-data" novalidate
                  x-data="{ submitting: false }" x-on:submit="submitting = true" class="{{ $card }} space-y-4 p-4 sm:p-6">
                @csrf
                <div>
                    <x-input-label for="body" value="Balas" />
                    <textarea id="body" name="body" rows="3" maxlength="{{ \App\Models\Message::MAX_BODY }}" placeholder="Tulis balasan… (wajib jika tanpa lampiran)"
                              class="mt-1.5 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ old('body') }}</textarea>
                    <x-input-error :messages="$errors->get('body')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="attachments">Lampiran <span class="font-normal text-slate-500 dark:text-slate-400">(opsional, maks. 3 file · {{ \App\Models\MessageAttachment::RULE_TEXT }})</span></x-input-label>
                    <input id="attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                           class="mt-1.5 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-blue-800 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-100">
                    <x-input-error :messages="array_merge($errors->get('attachments'), $errors->get('attachments.*'))" class="mt-1.5" />
                </div>
                <div class="flex justify-end">
                    <button type="submit" x-bind:disabled="submitting"
                            class="inline-flex h-11 w-full items-center justify-center rounded-lg bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60 sm:w-auto dark:bg-blue-600 dark:hover:bg-blue-500">
                        <span x-text="submitting ? 'Mengirim...' : 'Kirim balasan'">Kirim balasan</span>
                    </button>
                </div>
            </form>
        @else
            <p class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
                Percakapan ini sudah diselesaikan{{ $thread->closer ? ' oleh '.$thread->closer->name : '' }}. Tidak bisa dibalas lagi.
            </p>
        @endif
    </x-page-overlap>
</x-sales-layout>
