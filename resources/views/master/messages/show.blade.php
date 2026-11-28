{{--
    Halaman percakapan Message Box. Pesan baru masuk lewat polling 15 detik (hanya saat tab aktif)
    ke master.messages.poll?after={id terakhir}; server sekaligus menandai sudah dibaca.
    Variabel: $thread (+ messages.user, messages.attachments, asm, related), $viewer, $asmArea, $relatedInfo.
--}}
@php
    use App\Http\Controllers\Master\MessageController;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $cardHeader = 'border-b border-slate-200 px-5 py-4 dark:border-slate-800';
    $cardTitle = 'text-base font-semibold text-slate-900 dark:text-slate-100';
    $dt = 'text-xs font-medium text-slate-500 dark:text-slate-400';
    $dd = 'mt-1 min-w-0 break-words text-sm font-medium text-slate-900 dark:text-slate-100';
    $muted = 'text-slate-500 dark:text-slate-400';
    $link = 'rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $textarea = 'block max-h-80 min-h-[44px] w-full resize-none rounded-md border-slate-300 bg-white px-3 py-2 text-base text-slate-900 placeholder-slate-400 shadow-sm focus:border-blue-700 focus:ring-blue-700 lg:text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-blue-500 dark:focus:ring-blue-500';
    $btnPrimary = 'inline-flex h-11 items-center justify-center whitespace-nowrap rounded-md bg-blue-800 px-5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 lg:h-10 dark:bg-blue-600 dark:hover:bg-blue-500 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';

    $asm = $thread->asm;
    $created = $thread->created_at?->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY');
    $messages = $thread->messages;
    $lastId = (int) ($messages->last()?->id ?? 0);
    $lastDay = $messages->isNotEmpty() ? MessageController::dayKey($messages->last()) : '';
    $state = $thread->waitingLabelFor($viewer);
    $asmUrl = $asm && ! $asm->trashed() && in_array($asm->role, \App\Models\User::MANAGEABLE_ROLES, true) ? route('master.users.show', $asm) : null;
@endphp

<x-master-layout :title="$thread->subject" :breadcrumbs="[
    ['label' => 'Message Box', 'url' => route('master.messages.index')],
    ['label' => 'Percakapan'],
]" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'image',
            image: { url: '', name: '' },
            trigger: null,
            submitting: false,
            lastId: {{ $lastId }},
            lastDay: @js($lastDay),
            polling: false,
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
            scrollToLatest(smooth = false) {
                const end = document.getElementById('pesan-terbaru');
                if (end) end.scrollIntoView({ block: 'end', behavior: smooth ? 'smooth' : 'auto' });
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
                        const nearBottom = window.innerHeight + window.scrollY >= document.body.scrollHeight - 200;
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
                setInterval(() => this.poll(), 15000);
                document.addEventListener('visibilitychange', () => this.poll());
            },
         }"
         x-on:keydown.escape.window="close()">

        <x-page-header :label="mb_strtoupper($thread->category_label)" :title="$thread->subject"
                       :subtitle="'Dengan '.($asm?->name ?? '-').' · dibuat '.$created">
            <x-slot:actions>
                <x-page-header-button variant="outline" :href="route('master.messages.index')">Kembali ke daftar</x-page-header-button>
                @if ($thread->isOpen())
                    <x-page-header-button x-on:click="ask('close', $el)">Tandai selesai</x-page-header-button>
                @else
                    <x-page-header-button x-on:click="ask('reopen', $el)">Buka kembali</x-page-header-button>
                @endif
            </x-slot:actions>
        </x-page-header>

        <x-page-overlap class="space-y-6">
            @include('master.users._flash')

            {{-- 1. Info percakapan --}}
            <section aria-label="Info percakapan" class="{{ $card }}">
                <dl class="grid grid-cols-1 gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="{{ $dt }}">Status</dt>
                        <dd class="{{ $dd }} font-bold {{ $thread->status->textClass() }}" data-testid="thread-status">{{ $thread->status->label() }}</dd>
                        @if ($state && $thread->isOpen())
                            <dd class="mt-0.5 text-xs font-semibold {{ $state === 'Menunggu balasan Anda' ? 'text-amber-700 dark:text-amber-400' : $muted }}">{{ $state }}</dd>
                        @elseif (! $thread->isOpen())
                            <dd class="mt-0.5 text-xs {{ $muted }}">oleh {{ $thread->closer?->name ?? '-' }} · {{ $thread->closed_at?->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH.mm') }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="{{ $dt }}">{{ $thread->asm?->isSales() ? 'Sales' : 'ASM' }}</dt>
                        <dd class="{{ $dd }}">
                            @if ($asmUrl)
                                <a href="{{ $asmUrl }}" class="{{ $link }}">{{ $asm->name }}</a>
                            @else
                                {{ $asm?->name ?? '-' }}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="{{ $dt }}">Area</dt>
                        <dd class="{{ $dd }}">{{ $asmArea ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="{{ $dt }}">Item terkait</dt>
                        <dd class="{{ $dd }}">
                            @if ($relatedInfo)
                                <span class="font-normal">{{ $relatedInfo['title'] }}</span>
                                @if ($relatedInfo['url'])
                                    <a href="{{ $relatedInfo['url'] }}" class="{{ $link }} ml-1">Lihat</a>
                                @endif
                            @else
                                <span class="font-normal {{ $muted }}">Tidak ada</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            {{-- 2. Pesan --}}
            <section aria-labelledby="messages-title" class="{{ $card }}">
                <div class="{{ $cardHeader }}">
                    <h2 id="messages-title" class="{{ $cardTitle }}">Pesan</h2>
                </div>

                <ol x-ref="list" class="space-y-4 px-4 py-5 sm:px-6" aria-live="polite" data-testid="message-list">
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
                <div id="pesan-terbaru" class="scroll-mb-40 lg:scroll-mb-56"></div>

                {{-- 3. Balas (lengket di bawah kartu pada desktop) --}}
                <div class="rounded-b-xl border-t border-slate-200 bg-white px-4 py-4 sm:px-6 lg:sticky lg:bottom-0 lg:z-10 dark:border-slate-800 dark:bg-slate-900">
                    @if ($thread->isOpen())
                        <form method="POST" action="{{ route('master.messages.reply', $thread) }}" enctype="multipart/form-data" novalidate
                              x-data="{ sending: false, text: @js(old('body', '')) }"
                              x-on:submit="if (! text.trim()) { $event.preventDefault(); $refs.reply?.focus(); return; } sending = true"
                              x-on:pageshow.window="sending = false">
                            @csrf
                            <label for="reply-body" class="sr-only">Tulis balasan</label>
                            <textarea id="reply-body" x-ref="reply" name="body" rows="2" maxlength="5000" required x-model="text"
                                      placeholder="Tulis balasan... (Ctrl/Cmd + Enter untuk kirim)"
                                      x-init="$nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 320) + 'px'; })"
                                      x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 320) + 'px'"
                                      x-on:keydown.enter="if ($event.ctrlKey || $event.metaKey) { $event.preventDefault(); $el.form?.requestSubmit(); }"
                                      class="{{ $textarea }}">{{ old('body') }}</textarea>
                            <x-input-error :messages="array_merge($errors->get('body'), $errors->get('attachments'), $errors->get('attachments.*') ? array_merge(...array_values($errors->get('attachments.*'))) : [])" class="mt-1.5" />
                            <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                @include('master.messages._attachments-input', ['inputId' => 'reply-attachments', 'compact' => true])
                                <button type="submit" class="{{ $btnPrimary }} w-full sm:w-auto" x-bind:disabled="sending || ! text.trim()"
                                        x-text="sending ? 'Mengirim...' : 'Kirim'">Kirim</button>
                            </div>
                        </form>
                    @else
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-sm text-slate-600 dark:text-slate-400">Percakapan ini sudah selesai.</p>
                            <button type="button" class="{{ $btnPrimary }}" x-on:click="ask('reopen', $el)">Buka kembali</button>
                        </div>
                    @endif
                </div>
            </section>
        </x-page-overlap>

        @include('master.messages._dialog')
    </div>
</x-master-layout>
