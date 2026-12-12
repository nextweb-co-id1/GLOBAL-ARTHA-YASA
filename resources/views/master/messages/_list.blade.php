{{--
    Daftar percakapan (kolom kiri). Urut pesan terakhir terbaru; percakapan belum dibaca ditebalkan,
    jumlah pesan belum dibaca berupa teks kecil berwarna (tanpa badge). Pagination global versi ringkas.
    Desktop (lg): kolom setinggi wadah; daftar di-scroll sendiri, pagination tetap terlihat di bawah.
    Variabel: $threads (paginator), $filters, $listQuery, $unreadTotal, $viewer, $activeId (?int).
--}}
@php
    use App\Http\Controllers\Master\MessageController;
    use App\Services\MessageInboxService;

    $muted = 'text-slate-500 dark:text-slate-400';
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $activeId ??= null;
@endphp

<section aria-labelledby="thread-list-title" class="flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white shadow-sm lg:h-full lg:min-h-0 dark:border-slate-800 dark:bg-slate-900">
    <div class="flex shrink-0 items-baseline justify-between gap-3 border-b border-slate-200 px-4 py-4 sm:px-5 dark:border-slate-800">
        <h2 id="thread-list-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">Percakapan</h2>
        <p class="text-sm font-semibold tabular-nums {{ $unreadTotal > 0 ? 'text-red-700 dark:text-red-400' : $muted }}" data-testid="unread-total">
            {{ $unreadTotal > 0 ? $num($unreadTotal).' belum dibaca' : 'Semua sudah dibaca' }}
        </p>
    </div>

    @if ($threads->isEmpty())
        <div class="px-4 py-12 text-center lg:flex-1">
            @if (MessageInboxService::hasFilters($filters))
                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Tidak ada percakapan yang cocok.</p>
                <p class="mt-1 text-sm {{ $muted }}">Ubah atau hapus filter.</p>
            @else
                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada percakapan.</p>
                <p class="mt-1 text-sm {{ $muted }}">Mulai percakapan lewat tombol Pesan Baru.</p>
            @endif
        </div>
    @else
        <ul class="divide-y divide-slate-100 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:overscroll-contain dark:divide-slate-800" data-testid="thread-list">
            @foreach ($threads as $item)
                @php
                    $unreadCount = (int) ($item->unread_count ?? 0);
                    $unread = $unreadCount > 0;
                    $last = $item->latestMessage;
                    $fromMe = $last && $last->user?->isMaster();
                    $lastBody = $last ? trim(preg_replace('/\s+/', ' ', (string) $last->body)) : '';
                    $snippet = $last
                        ? ($fromMe ? 'Anda: ' : '').($lastBody !== '' ? \Illuminate\Support\Str::limit($lastBody, 90) : 'Lampiran')
                        : '';
                    $active = $activeId === $item->id;
                    $inactive = ! $item->participantIsActive();
                @endphp
                <li>
                    <a href="{{ route('master.messages.show', [$item] + $listQuery) }}"
                       @if ($active) aria-current="page" @endif
                       @if ($unread) data-unread="1" @endif
                       @class([
                           'block min-w-0 px-4 py-3.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-700 sm:px-5 dark:focus-visible:ring-blue-500',
                           'bg-blue-50 dark:bg-blue-500/10' => $active,
                           'hover:bg-slate-50 dark:hover:bg-slate-800/50' => ! $active,
                       ])>
                        <span class="flex min-w-0 items-baseline justify-between gap-3">
                            <span @class(['truncate text-sm text-slate-900 dark:text-slate-100', 'font-semibold' => $unread, 'font-medium' => ! $unread])>
                                {{ $item->asm?->name ?? 'Pengguna terhapus' }}@if ($inactive)<span class="font-normal {{ $muted }}"> (nonaktif)</span>@endif
                            </span>
                            <span class="shrink-0 whitespace-nowrap text-xs tabular-nums {{ $unread ? 'font-semibold text-slate-900 dark:text-slate-100' : $muted }}">{{ MessageController::relativeTime($item->last_message_at) }}</span>
                        </span>
                        <span @class(['mt-0.5 block truncate text-sm', 'font-semibold text-slate-900 dark:text-slate-100' => $unread, 'text-slate-800 dark:text-slate-200' => ! $unread])>{{ $item->subject }}</span>
                        <span @class(['mt-0.5 block truncate text-sm', 'text-slate-700 dark:text-slate-300' => $unread, $muted => ! $unread])>{{ $snippet }}</span>
                        <span class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs">
                            <span class="{{ $muted }}">{{ $item->category_label }}</span>
                            <span class="{{ $muted }}" aria-hidden="true">·</span>
                            <span class="font-semibold {{ $item->status->textClass() }}">{{ $item->status->label() }}</span>
                            @if ($unread)
                                <span class="{{ $muted }}" aria-hidden="true">·</span>
                                <span class="font-semibold text-red-700 dark:text-red-400">{{ $num($unreadCount) }} belum dibaca</span>
                            @endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        {{-- Di luar area scroll: selalu terlihat di bawah kolom. --}}
        <div class="shrink-0 rounded-b-xl border-t border-slate-200 bg-white px-4 py-3 sm:px-5 dark:border-slate-800 dark:bg-slate-900" data-testid="thread-pagination">
            {{ $threads->onEachSide(1)->links('vendor.pagination.app', ['itemLabel' => 'percakapan', 'compact' => true]) }}
        </div>
    @endif
</section>
