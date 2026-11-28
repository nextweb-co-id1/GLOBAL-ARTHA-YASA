{{-- Komunikasi (ASM): percakapan dari Master. ASM membalas, tidak memulai percakapan. --}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $time = fn ($d) => $d?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM, HH.mm');
@endphp

<x-asm-layout title="Komunikasi" :flash="false">
    <x-page-header label="KOMUNIKASI" title="Komunikasi" :subtitle="$unread ? $unread.' percakapan belum dibaca.' : 'Info dan instruksi dari Master. Balas langsung di percakapan.'" />

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <section aria-label="Daftar percakapan" class="{{ $card }}">
            @if ($threads->isEmpty())
                <div class="px-4 py-12 text-center">
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada pesan.</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Info atau instruksi dari Master akan muncul di sini.</p>
                </div>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-800" data-testid="asm-thread-list">
                    @foreach ($threads as $t)
                        @php $unreadThread = (bool) $t->unread_for_viewer; @endphp
                        <li>
                            <a href="{{ route('asm.messages.show', $t) }}" class="flex items-start justify-between gap-3 px-4 py-4 hover:bg-slate-50 sm:px-6 dark:hover:bg-slate-800/50">
                                <div class="min-w-0">
                                    <p @class(['break-words text-slate-900 dark:text-slate-100', 'font-bold' => $unreadThread, 'font-medium' => ! $unreadThread])>
                                        @if ($unreadThread)<span class="mr-1 inline-block h-2 w-2 rounded-full bg-red-600 align-middle" aria-label="Belum dibaca"></span>@endif
                                        {{ $t->subject }}
                                    </p>
                                    <p class="truncate text-sm text-slate-600 dark:text-slate-400">{{ $t->latestMessage?->user?->name }}: {{ \Illuminate\Support\Str::limit($t->latestMessage?->body, 90) }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $t->category?->label() }} · dari {{ $t->creator?->name }}</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $time($t->last_message_at) }}</p>
                                    <p @class(['text-xs font-semibold', 'text-emerald-700 dark:text-emerald-400' => ! $t->isOpen(), 'text-blue-700 dark:text-blue-400' => $t->isOpen()])>{{ $t->isOpen() ? 'Terbuka' : 'Selesai' }}</p>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($threads->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">{{ $threads->onEachSide(1)->links('pagination.master') }}</div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-asm-layout>
