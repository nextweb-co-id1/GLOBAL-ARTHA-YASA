{{--
    Percakapan Message Box. Desktop: daftar percakapan kiri, isi kanan. Mobile (< lg): hanya isi, dengan
    tombol "Kembali ke daftar" (filter daftar ikut terbawa).

    Polling pesan baru: 15 detik ke master.messages.poll?after={id terakhir}, HANYA saat tab aktif
    (interval dihentikan saat tab tersembunyi & dibersihkan saat komponen dihapus; satu interval saja).
    Server sekaligus menandai sudah dibaca.

    Variabel: $thread (+ messages.user, messages.attachments, asm, related), $viewer, $asmArea, $relatedInfo,
    $canReply, dan data daftar dari MessageController::listData().
--}}
@php
    use App\Http\Controllers\Master\MessageController;
    use App\Models\Message;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    $dd = 'mt-1 min-w-0 break-words text-sm font-medium text-slate-900 dark:text-slate-100';
    $muted = 'text-slate-500 dark:text-slate-400';
    $link = 'rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $textarea = 'block max-h-80 min-h-[44px] w-full resize-none rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $btnPrimary = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $btnOutline = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-900 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 lg:h-10 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $asm = $thread->asm;
    $roleLabel = $asm?->isSales() ? 'Sales' : 'ASM';
    $created = $thread->created_at?->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY');
    $messages = $thread->messages;
    $lastId = (int) ($messages->last()?->id ?? 0);
    $lastDay = $messages->isNotEmpty() ? MessageController::dayKey($messages->last()) : '';
    $state = $thread->waitingLabelFor($viewer);
    $asmUrl = $asm && ! $asm->trashed() && in_array($asm->role, \App\Models\User::MANAGEABLE_ROLES, true) ? route('master.users.show', $asm) : null;
    $backUrl = route('master.messages.index', $listQuery);
    $maxBody = Message::MAX_BODY;
@endphp

<x-master-layout :title="$thread->subject" :breadcrumbs="[
    ['label' => 'Message Box', 'url' => route('master.messages.index')],
    ['label' => 'Percakapan'],
]" :flash="false">
    <x-page-header label="KOMUNIKASI" title="Message Box" subtitle="Percakapan internal dengan Area Sales Manager.">
        <x-slot:actions>
            <x-page-header-button :href="route('master.messages.create')">Pesan Baru</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- Filter & daftar hanya di desktop; di mobile halaman ini berisi percakapan saja. --}}
        <div class="hidden lg:block">
            @include('master.messages._filters', ['action' => route('master.messages.show', $thread)])
        </div>

        {{-- Desktop: tinggi mengisi layar di bawah topbar (4rem); daftar & isi percakapan di-scroll sendiri. --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:h-[calc(100dvh-6rem)] lg:min-h-[28rem] lg:scroll-mt-20 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] lg:items-stretch" id="message-box">
            <div class="hidden lg:block lg:h-full lg:min-h-0">
                @include('master.messages._list', ['activeId' => $thread->id])
            </div>

            <section aria-labelledby="thread-title" class="{{ $card }} flex min-w-0 flex-col lg:h-full lg:min-h-0"
                     x-data="{
                        dialog: false,
                        mode: 'image',
                        image: { url: '', name: '' },
                        trigger: null,
                        submitting: false,
                        lastId: {{ $lastId }},
                        lastDay: @js($lastDay),
                        polling: false,
                        timer: null,
                        onVisibility: null,
                        ask(mode, el) {
                            this.mode = mode;
                            this.trigger = el;
                            this.submitting = false;
                            this.dialog = true;
                            document.documentElement.classList.add('overflow-hidden');
                            this.$focusDialog(() => this.$refs.dialog);
                        },
                        openImage(url, name, el) {
                            this.image = { url, name };
                            this.ask('image', el);
                        },
                        close() {
                            if (! this.dialog || this.submitting) return;
                            this.dialog = false;
                            document.documentElement.classList.remove('overflow-hidden');
                            this.$focusSafely(this.trigger);
                        },
                        trap(e) {
                            if (! this.$refs.dialog) return;
                            const items = [...this.$refs.dialog.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex=\'-1\'])')]
                                .filter(el => el.offsetParent !== null);
                            if (! items.length) return;
                            const first = items[0], last = items[items.length - 1];
                            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                            else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
                        },
                        // Desktop: area pesan punya scroll sendiri; mobile: halaman yang di-scroll.
                        ownScroll() {
                            const s = this.$refs.scroller;
                            return s && getComputedStyle(s).overflowY === 'auto' ? s : null;
                        },
                        nearBottom() {
                            const s = this.ownScroll();
                            return s ? s.scrollTop + s.clientHeight >= s.scrollHeight - 160
                                     : window.innerHeight + window.scrollY >= document.body.scrollHeight - 200;
                        },
                        scrollToLatest(smooth = false) {
                            const s = this.ownScroll();
                            if (s) { s.scrollTo({ top: s.scrollHeight, behavior: smooth ? 'smooth' : 'auto' }); return; }
                            const end = document.getElementById('pesan-terbaru');
                            if (end) end.scrollIntoView({ block: 'end', behavior: smooth ? 'smooth' : 'auto' });
                        },
                        startPolling() {
                            if (this.timer) return; // satu interval saja
                            this.timer = setInterval(() => this.poll(), 15000);
                        },
                        stopPolling() {
                            if (this.timer) clearInterval(this.timer);
                            this.timer = null;
                        },
                        poll() {
                            if (this.polling || document.visibilityState !== 'visible') return;
                            this.polling = true;
                            fetch(@js(route('master.messages.poll', $thread)) + '?after=' + this.lastId, {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                credentials: 'same-origin',
                            })
                                .then(r => r.ok ? r.json() : null)
                                .then(data => {
                                    const list = this.$refs.list;
                                    if (! data || ! Array.isArray(data.messages) || ! list) return;
                                    const nearBottom = this.nearBottom();
                                    data.messages.forEach(m => {
                                        if (m.id <= this.lastId) return;
                                        if (m.day !== this.lastDay) {
                                            const sep = document.createElement('li');
                                            sep.setAttribute('role', 'separator');
                                            sep.className = 'flex items-center gap-3 py-1 text-xs font-medium text-slate-500 dark:text-slate-400';
                                            sep.innerHTML = '<span class=\'h-px flex-1 bg-slate-200 dark:bg-slate-800\'></span><span></span><span class=\'h-px flex-1 bg-slate-200 dark:bg-slate-800\'></span>';
                                            sep.children[1].textContent = m.day_label;
                                            list.appendChild(sep);
                                            this.lastDay = m.day;
                                        }
                                        list.insertAdjacentHTML('beforeend', m.html);
                                        this.lastId = m.id;
                                    });
                                    if (data.messages.length && nearBottom) this.$nextTick(() => this.scrollToLatest(true));
                                })
                                .catch(() => {})
                                .finally(() => { this.polling = false; });
                        },
                        init() {
                            this.$nextTick(() => this.scrollToLatest());
                            this.onVisibility = () => {
                                if (document.visibilityState === 'visible') { this.poll(); this.startPolling(); }
                                else this.stopPolling();
                            };
                            document.addEventListener('visibilitychange', this.onVisibility);
                            if (document.visibilityState === 'visible') this.startPolling();
                        },
                        destroy() {
                            this.stopPolling();
                            if (this.onVisibility) document.removeEventListener('visibilitychange', this.onVisibility);
                            this.onVisibility = null;
                        },
                     }"
                     x-on:keydown.escape.window="close()">

                {{-- Kepala percakapan --}}
                <div class="shrink-0 border-b border-slate-200 px-4 py-4 sm:px-5 dark:border-slate-800">
                    <a href="{{ $backUrl }}" class="{{ $link }} mb-3 inline-flex min-h-[44px] items-center gap-1 text-sm lg:hidden">
                        <span aria-hidden="true">&larr;</span> Kembali ke daftar
                    </a>
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <h2 id="thread-title" class="break-words text-lg font-semibold text-slate-900 dark:text-slate-100">{{ $thread->subject }}</h2>
                            <p class="mt-0.5 text-sm {{ $muted }}">Dengan {{ $asm?->name ?? 'pengguna terhapus' }} · dibuat {{ $created }}</p>
                        </div>
                        @if ($thread->isOpen())
                            <button type="button" class="{{ $btnOutline }} shrink-0" x-on:click="ask('close', $el)">Tandai Selesai</button>
                        @else
                            <button type="button" class="{{ $btnOutline }} shrink-0" x-on:click="ask('reopen', $el)">Buka Kembali</button>
                        @endif
                    </div>

                    <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-4">
                        <div>
                            <dt class="{{ $dt }}">Kategori</dt>
                            <dd class="{{ $dd }}">{{ $thread->category_label }}</dd>
                        </div>
                        <div>
                            <dt class="{{ $dt }}">Status</dt>
                            <dd class="{{ $dd }} font-semibold {{ $thread->status->textClass() }}" data-testid="thread-status">{{ $thread->status->label() }}</dd>
                            @if ($state && $thread->isOpen())
                                <dd class="mt-0.5 text-xs font-semibold {{ $state === 'Menunggu balasan Anda' ? 'text-amber-700 dark:text-amber-400' : $muted }}">{{ $state }}</dd>
                            @elseif (! $thread->isOpen())
                                <dd class="mt-0.5 text-xs {{ $muted }}">oleh {{ $thread->closer?->name ?? '-' }} · {{ $thread->closed_at?->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm') }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt class="{{ $dt }}">{{ $roleLabel }}</dt>
                            <dd class="{{ $dd }}">
                                @if ($asmUrl)
                                    <a href="{{ $asmUrl }}" class="{{ $link }}">{{ $asm->name }}</a>
                                @else
                                    {{ $asm?->name ?? '-' }}
                                @endif
                                @if ($asmArea)<span class="block text-xs font-normal {{ $muted }}">{{ $asmArea }}</span>@endif
                            </dd>
                        </div>
                        <div>
                            <dt class="{{ $dt }}">Data terkait</dt>
                            <dd class="{{ $dd }}">
                                @if ($relatedInfo)
                                    @if ($relatedInfo['url'])
                                        <a href="{{ $relatedInfo['url'] }}" class="{{ $link }}">{{ $relatedInfo['title'] }}</a>
                                    @else
                                        <span class="font-normal">{{ $relatedInfo['title'] }}</span>
                                    @endif
                                @else
                                    <span class="font-normal {{ $muted }}">Tidak ada</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                </div>

                {{-- Pesan (desktop: di-scroll sendiri) --}}
                <div x-ref="scroller" class="lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:overscroll-contain" data-testid="message-scroller">
                <ol x-ref="list" class="space-y-4 px-4 py-5 sm:px-5" aria-live="polite" aria-label="Pesan" data-testid="message-list">
                    @php $prevDay = null; @endphp
                    @foreach ($messages as $message)
                        @php $day = MessageController::dayKey($message); @endphp
                        @if ($day !== $prevDay)
                            <li role="separator" class="flex items-center gap-3 py-1 text-xs font-medium text-slate-500 dark:text-slate-400">
                                <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                                <span>{{ MessageController::dayLabel($message->created_at) }}</span>
                                <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                            </li>
                            @php $prevDay = $day; @endphp
                        @endif
                        @include('master.messages._message', ['message' => $message, 'thread' => $thread, 'viewer' => $viewer])
                    @endforeach
                </ol>
                <div id="pesan-terbaru" class="scroll-mb-40 lg:scroll-mb-0"></div>
                </div>

                {{-- Balas (desktop: selalu di bawah kolom, di luar area scroll) --}}
                <div class="shrink-0 rounded-b-xl border-t border-slate-200 bg-white px-4 py-4 sm:px-5 dark:border-slate-800 dark:bg-slate-900">
                    @if ($canReply)
                        <form method="POST" action="{{ route('master.messages.reply', [$thread] + $listQuery) }}" enctype="multipart/form-data" novalidate
                              x-data="{ sending: false, text: @js(old('body', '')), files: 0 }"
                              x-on:attachments-changed="files = $event.detail.count"
                              x-on:submit="if (sending || (! text.trim() && files === 0)) { $event.preventDefault(); if (! sending) $refs.reply?.focus(); return; } sending = true"
                              x-on:pageshow.window="sending = false">
                            @csrf
                            <label for="reply-body" class="sr-only">Tulis balasan</label>
                            {{-- Enter = baris baru; kirim lewat tombol Kirim. --}}
                            <textarea id="reply-body" x-ref="reply" name="body" rows="2" maxlength="{{ $maxBody }}" x-model="text"
                                      placeholder="Tulis balasan..." aria-describedby="reply-count"
                                      x-init="$nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 320) + 'px'; })"
                                      x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 320) + 'px'"
                                      class="{{ $textarea }}">{{ old('body') }}</textarea>
                            <div class="mt-1 flex items-start justify-between gap-3">
                                <x-input-error :messages="array_merge($errors->get('body'), $errors->get('attachments'), $errors->get('attachments.*') ? array_merge(...array_values($errors->get('attachments.*'))) : [])" />
                                <p id="reply-count" class="ml-auto shrink-0 text-xs tabular-nums {{ $muted }}" aria-live="polite"><span x-text="text.length">{{ mb_strlen(old('body', '')) }}</span>/{{ number_format($maxBody, 0, ',', '.') }}</p>
                            </div>
                            <div class="mt-2 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                @include('master.messages._attachments-input', ['inputId' => 'reply-attachments', 'compact' => true])
                                <button type="submit" class="{{ $btnPrimary }} w-full sm:w-auto" x-bind:disabled="sending || (! text.trim() && files === 0)"
                                        x-text="sending ? 'Mengirim...' : 'Kirim'">Kirim</button>
                            </div>
                        </form>
                    @elseif (! $thread->isOpen())
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-sm text-slate-600 dark:text-slate-400">Percakapan ini sudah selesai.</p>
                            <button type="button" class="{{ $btnPrimary }}" x-on:click="ask('reopen', $el)">Buka Kembali</button>
                        </div>
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-400" data-testid="reply-disabled">{{ \App\Models\MessageThread::INACTIVE_TEXT }}</p>
                    @endif
                </div>

                @include('master.messages._dialog')
            </section>
        </div>
    </x-page-overlap>
</x-master-layout>
