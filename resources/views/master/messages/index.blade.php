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

        {{-- Desktop: tinggi mengisi layar di bawah topbar (4rem); tiap kolom di-scroll sendiri. --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:h-[calc(100dvh-6rem)] lg:min-h-[28rem] lg:scroll-mt-20 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] lg:items-stretch" id="message-box">
            @include('master.messages._list', ['viewer' => auth()->user(), 'activeId' => null])

            <section aria-label="Isi percakapan" class="hidden flex-col items-center justify-center rounded-xl border border-slate-200 bg-white px-6 py-16 text-center shadow-sm lg:flex lg:h-full dark:border-slate-800 dark:bg-slate-900" data-testid="thread-empty">
                <svg class="h-12 w-12 text-slate-400 dark:text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 8.511c.884.284 1.5 1.128 1.5 2.097v4.286c0 1.136-.847 2.1-1.98 2.193-.34.027-.68.052-1.02.072v3.091l-3-3c-1.354 0-2.694-.055-4.02-.163a2.115 2.115 0 0 1-.825-.242m9.345-8.334a2.126 2.126 0 0 0-.476-.095 48.64 48.64 0 0 0-8.048 0c-1.131.094-1.976 1.057-1.976 2.192v4.286c0 .837.46 1.58 1.155 1.951m9.345-8.334V6.637c0-1.621-1.152-3.026-2.76-3.235A48.455 48.455 0 0 0 11.25 3c-2.115 0-4.198.137-6.24.402-1.608.209-2.76 1.614-2.76 3.235v6.226c0 1.621 1.152 3.026 2.76 3.235.577.075 1.157.14 1.74.194V21l4.155-4.155"/>
                </svg>
                <p class="mt-4 text-base font-semibold text-slate-900 dark:text-slate-100">Pilih percakapan untuk melihat pesan</p>
                <p class="mt-1 max-w-sm text-sm text-slate-500 dark:text-slate-400">Pilih percakapan di sebelah kiri untuk membaca dan membalas, atau mulai lewat tombol Pesan Baru.</p>
            </section>
        </div>
    </x-page-overlap>
</x-master-layout>
