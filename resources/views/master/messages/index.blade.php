{{--
    Message Box (role master): percakapan internal dengan ASM (tiket perubahan data, approval tertahan,
    revisi laporan). Desktop: dua kolom (daftar kiri, "Pilih percakapan" kanan). Mobile: daftar saja.
    Data: MessageController::listData() (MessageInboxService, paginator ->withQueryString()).
--}}
<x-master-layout title="Message Box" :flash="false">
    <x-page-header label="KOMUNIKASI" title="Message Box" subtitle="Percakapan internal dengan Area Sales Manager.">
        <x-slot:actions>
            <x-page-header-button :href="route('master.messages.create')">Pesan Baru</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        @include('master.messages._filters', ['action' => route('master.messages.index')])

        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]">
            @include('master.messages._list', ['viewer' => auth()->user(), 'activeId' => null])

            <section aria-label="Isi percakapan" class="hidden min-h-[24rem] items-center justify-center rounded-xl border border-slate-200 bg-white px-6 py-16 text-center shadow-sm lg:flex dark:border-slate-800 dark:bg-slate-900">
                <div>
                    <x-icon name="chat-bubble-left-right" class="mx-auto h-10 w-10 text-slate-400 dark:text-slate-500" />
                    <p class="mt-3 text-base font-semibold text-slate-900 dark:text-slate-100">Pilih percakapan</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Pilih percakapan di sebelah kiri untuk membaca dan membalas, atau mulai lewat tombol Pesan Baru.</p>
                </div>
            </section>
        </div>
    </x-page-overlap>
</x-master-layout>
