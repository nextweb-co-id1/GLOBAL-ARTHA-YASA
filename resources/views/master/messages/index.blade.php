{{--
    Message Box (role master): daftar percakapan tiket dengan ASM.
    Data dari MessageInboxService. Urut: belum dibaca dulu, lalu pesan terakhir terbaru.
--}}
@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $threads Dikirim controller (->paginate()->withQueryString()). */
    use App\Http\Controllers\Master\MessageController;
    use App\Services\MessageInboxService;

    $viewer = auth()->user();
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $muted = 'text-slate-500 dark:text-slate-400';
    $kpiLink = 'block min-w-0 p-4 transition-colors hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:p-5 dark:hover:border-slate-600 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-950';
    $kpiActive = 'border-blue-700 ring-1 ring-blue-700 dark:border-blue-500 dark:ring-blue-500';

    $hasFilters = $filters['q'] !== '' || $filters['status'] !== 'terbuka' || $filters['category'] !== '' || $filters['asm'] !== null || $filters['state'] !== '' || $filters['related'] !== null;

    $kpis = [
        ['label' => 'Belum dibaca', 'value' => $stats['unread'], 'class' => 'text-red-700 dark:text-red-400', 'note' => 'Ada balasan baru dari ASM',
         'url' => route('master.messages.index', ['keadaan' => 'belum_dibaca']), 'active' => $filters['state'] === 'belum_dibaca'],
        ['label' => 'Menunggu balasan Anda', 'value' => $stats['waiting_me'], 'class' => 'text-amber-700 dark:text-amber-400', 'note' => 'Pesan terakhir dari ASM',
         'url' => route('master.messages.index', ['keadaan' => 'menunggu_anda']), 'active' => $filters['state'] === 'menunggu_anda'],
        ['label' => 'Menunggu balasan ASM', 'value' => $stats['waiting_asm'], 'class' => 'text-blue-700 dark:text-blue-400', 'note' => 'Pesan terakhir dari Master',
         'url' => route('master.messages.index', ['keadaan' => 'menunggu_asm']), 'active' => $filters['state'] === 'menunggu_asm'],
        ['label' => 'Selesai bulan ini', 'value' => $stats['closed_month'], 'class' => 'text-emerald-700 dark:text-emerald-400', 'note' => 'Percakapan ditandai selesai',
         'url' => route('master.messages.index', ['status' => 'selesai']), 'active' => $filters['status'] === 'selesai' && $filters['state'] === ''],
    ];

    $stateClass = fn (?string $label) => match ($label) {
        'Menunggu balasan Anda' => 'text-amber-700 dark:text-amber-400',
        'Selesai' => 'text-emerald-700 dark:text-emerald-400',
        default => 'text-slate-500 dark:text-slate-400',
    };
@endphp

<x-master-layout title="Message Box" :flash="false">
    <x-page-header label="KOMUNIKASI" title="Message Box" subtitle="Percakapan internal dengan Area Sales Manager.">
        <x-slot:actions>
            <x-page-header-button :href="route('master.messages.create')">Pesan Baru</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- Kartu statistik (klik = terapkan filter) --}}
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <a href="{{ $kpi['url'] }}" @class([$card, $kpiLink, $kpiActive => $kpi['active']]) @if ($kpi['active']) aria-current="true" @endif>
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $kpi['label'] }}</p>
                    <p class="mt-1.5 text-2xl font-bold leading-tight tracking-tight tabular-nums sm:text-[28px] {{ $kpi['class'] }}">{{ $num($kpi['value']) }}</p>
                    <p class="mt-1.5 break-words text-xs text-slate-500 sm:text-sm dark:text-slate-400">{{ $kpi['note'] }}</p>
                </a>
            @endforeach
        </div>

        <section aria-labelledby="thread-list-title" class="{{ $card }}">
            <h2 id="thread-list-title" class="sr-only">Daftar percakapan</h2>
            <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                @if ($relatedInfo)
                    <p class="mb-4 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
                        Percakapan terkait: <span class="font-semibold">{{ $relatedInfo['title'] }}</span>
                    </p>
                @endif
                <x-filter-bar :action="route('master.messages.index')" label="Filter percakapan"
                              grid="md:grid-cols-2 lg:grid-cols-5"
                              :active="$hasFilters"
                              :hidden="array_filter([
                                  'keadaan' => $filters['state'],
                                  'terkait' => $filters['related'] ? $filters['related']['alias'].':'.$filters['related']['id'] : null,
                              ])"
                              :summary="'Menampilkan '.$num($threads->total()).' dari '.$num($total).' percakapan'">
                    <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari" placeholder="Subjek atau isi pesan" />
                    <div class="min-w-0">
                        <x-input-label for="filter-status" value="Status" />
                        <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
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
                        <x-input-label for="filter-asm" value="ASM / Sales" />
                        <x-select-input id="filter-asm" name="asm" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach ($asms as $asm)
                                <option value="{{ $asm->id }}" @selected($filters['asm'] === $asm->id)>{{ $asm->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                </x-filter-bar>
            </div>

            @if ($threads->isEmpty())
                <div class="px-4 py-12 text-center">
                    @if ($hasFilters)
                        <p class="text-sm {{ $muted }}">Tidak ada percakapan yang cocok dengan filter.</p>
                    @else
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada percakapan.</p>
                        <p class="mt-1 text-sm {{ $muted }}">Mulai percakapan lewat tombol Pesan Baru.</p>
                    @endif
                </div>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-800" data-testid="thread-list">
                    @foreach ($threads as $thread)
                        @php
                            $unread = $thread->isUnreadFor($viewer);
                            $last = $thread->latestMessage;
                            $fromMaster = $last && $last->user?->isMaster();
                            $snippet = $last ? ($fromMaster ? 'Anda: ' : '').\Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $last->body), 120) : '';
                            $state = $thread->waitingLabelFor($viewer);
                            $area = MessageInboxService::areaOf($thread->asm);
                        @endphp
                        <li>
                            <a href="{{ route('master.messages.show', $thread) }}"
                               class="flex min-w-0 items-start gap-3 px-4 py-4 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 sm:px-6 dark:hover:bg-slate-800/50 dark:focus-visible:ring-blue-500"
                               @if ($unread) data-unread="1" @endif>
                                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blue-100 text-sm font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400" aria-hidden="true">{{ $thread->asm?->initials() ?? '?' }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex min-w-0 items-center gap-2">
                                        @if ($unread)
                                            <span class="h-2 w-2 shrink-0 rounded-full bg-blue-700 dark:bg-blue-400" aria-hidden="true"></span>
                                            <span class="sr-only">Belum dibaca:</span>
                                        @endif
                                        <span @class(['truncate text-slate-900 dark:text-slate-100', 'font-semibold' => $unread, 'font-medium' => ! $unread])>{{ $thread->subject }}</span>
                                    </span>
                                    <span class="mt-0.5 block truncate text-xs {{ $muted }}">{{ $thread->category_label }} · {{ $thread->asm?->name ?? '-' }}{{ $area ? ' · '.$area : '' }}</span>
                                    <span @class(['mt-1 block truncate text-sm', 'text-slate-900 dark:text-slate-100' => $unread, 'text-slate-600 dark:text-slate-400' => ! $unread])>{{ $snippet }}</span>
                                </span>
                                <span class="flex shrink-0 flex-col items-end gap-1 text-right">
                                    <span class="whitespace-nowrap text-xs tabular-nums {{ $muted }}">{{ MessageController::shortTime($thread->last_message_at) }}</span>
                                    @if ($state)
                                        <span class="max-w-[7rem] text-xs font-semibold sm:max-w-none {{ $stateClass($state) }}">{{ $state }}</span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($threads->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $threads->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-master-layout>
