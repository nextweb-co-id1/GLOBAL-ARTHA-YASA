{{--
    Satu pesan. Dipakai halaman percakapan dan respon polling (HTML yang sama).
    Pesan master di kanan (biru), pesan ASM di kiri (slate). Isi di-escape, URL jadi link (Linkify).
    Variabel: $message (Message + user, attachments), $thread, $viewer.
    Gambar memanggil openImage() milik elemen induk (dialog pratinjau).
--}}
@php
    $fromMaster = (bool) $message->user?->isMaster();
    $time = $message->created_at?->copy()->timezone('Asia/Jakarta')->format('H.i');
    $bubble = $fromMaster
        ? 'border-blue-100 bg-blue-50 dark:border-blue-500/20 dark:bg-blue-500/10'
        : 'border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800';
    $senderName = $message->user?->name ?? 'Pengguna terhapus';
    $senderLabel = $message->user && $message->user->id === $viewer->id ? 'Anda' : $senderName;
@endphp

<li id="pesan-{{ $message->id }}" data-message-id="{{ $message->id }}"
    @class(['flex min-w-0', 'justify-end' => $fromMaster, 'justify-start' => ! $fromMaster])>
    <div class="min-w-0 max-w-[85%] sm:max-w-[75%]">
        <p @class(['mb-1 text-xs text-slate-500 dark:text-slate-400', 'text-right' => $fromMaster])>
            <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $senderLabel }}</span>
            @if ($fromMaster && $senderLabel !== 'Anda')<span> (Master)</span>@endif
            <span class="tabular-nums">· {{ $time }}</span>
        </p>
        <div class="rounded-lg border px-4 py-3 text-sm text-slate-900 dark:text-slate-100 {{ $bubble }}">
            {{-- Isi di-escape (Linkify meng-escape dulu); baris baru dipertahankan lewat whitespace-pre-line. --}}
            @if (trim((string) $message->body) !== '')
                <p class="whitespace-pre-line break-words">{{ \App\Support\Linkify::html($message->body) }}</p>
            @endif

            @if ($message->attachments->isNotEmpty())
                <ul @class(['flex flex-wrap gap-2', 'mt-3' => trim((string) $message->body) !== '']) aria-label="Lampiran">
                    @foreach ($message->attachments as $file)
                        @php $url = route($attachmentRoute ?? 'master.messages.attachments', $file); @endphp
                        <li class="min-w-0">
                            @if ($file->isImage())
                                <button type="button"
                                        x-on:click="openImage(@js($url), @js($file->original_name), $el)"
                                        class="block overflow-hidden rounded-md border border-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:border-slate-700"
                                        aria-label="Lihat gambar {{ $file->original_name }}">
                                    <img src="{{ $url }}" alt="Lampiran {{ $file->original_name }}" loading="lazy" class="h-24 w-24 object-cover">
                                </button>
                            @else
                                <a href="{{ $url }}" target="_blank" rel="noopener"
                                   class="inline-flex min-h-[44px] max-w-full items-center gap-1 rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:min-h-0 dark:border-slate-700 dark:bg-slate-900 dark:text-blue-400">
                                    <span class="truncate">{{ $file->original_name }}</span>
                                    <span class="shrink-0 font-normal tabular-nums text-slate-500 dark:text-slate-400">· {{ $file->sizeLabel() }}</span>
                                </a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</li>
