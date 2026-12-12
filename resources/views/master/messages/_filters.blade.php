{{--
    Filter daftar percakapan (pola <x-filter-bar> /master/outlets): otomatis, nilai di URL, mobile memakai tombol "Filter".
    Di halaman percakapan, action = URL percakapan itu (percakapan tetap terbuka saat filter diubah).
    Variabel: $filters, $asmOptions, $categories, $statuses, $listRelatedInfo, $action.
--}}
@php
    use App\Services\MessageInboxService;
@endphp

<section aria-label="Filter percakapan" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-800 dark:bg-slate-900">
    @if ($listRelatedInfo)
        <p class="mb-4 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
            Percakapan terkait: <span class="font-semibold">{{ $listRelatedInfo['title'] }}</span>
        </p>
    @endif
    <x-filter-bar id="message-filter" :action="$action" label="Filter percakapan" mobile-toggle
                  :active="MessageInboxService::hasFilters($filters)" :active-count="MessageInboxService::activeCount($filters)"
                  :clear-url="$action"
                  :hidden="array_filter([
                      'keadaan' => $filters['state'],
                      'terkait' => $filters['related'] ? $filters['related']['alias'].':'.$filters['related']['id'] : null,
                  ])">
        <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari" placeholder="Subjek, isi pesan, atau nama ASM" />
        <div class="min-w-0">
            <x-input-label for="filter-asm" value="ASM" />
            <x-searchable-select id="filter-asm" name="asm" :options="['' => 'Semua ASM'] + $asmOptions"
                                 :selected="$filters['asm']" placeholder="Semua ASM" empty-text="Tidak ada ASM" class="mt-1.5" />
        </div>
        <div class="min-w-0">
            <x-input-label for="filter-kategori" value="Kategori" />
            <x-select-input id="filter-kategori" name="kategori" class="mt-1.5 block h-11 w-full">
                <option value="">Semua</option>
                @foreach ($categories as $value => $label)
                    <option value="{{ $value }}" @selected($filters['category'] === $value)>{{ $label }}</option>
                @endforeach
            </x-select-input>
        </div>
        <div class="min-w-0">
            <x-input-label for="filter-status" value="Status" />
            <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                <option value="">Semua</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </x-select-input>
        </div>
        <label class="flex min-h-[44px] cursor-pointer items-center gap-2 self-end text-sm text-slate-700 lg:h-11 dark:text-slate-300">
            <input type="checkbox" name="belum_dibaca" value="1" @checked($filters['unread'])
                   class="h-5 w-5 rounded border-slate-300 text-blue-800 focus:ring-blue-700 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-500">
            Belum dibaca saja
        </label>
    </x-filter-bar>
</section>
