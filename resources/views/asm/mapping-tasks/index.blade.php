{{--
    Mapping Task (ASM): task kunjungan harian per sales untuk satu tanggal.
    Pola tampilan mengikuti Daily Task per Area (master) & Rotasi Area Sales (ASM):
    header band, kartu statistik menimpa header, filter otomatis, teks status berwarna (tanpa badge),
    dialog konfirmasi yang sama. Urutan diubah lewat tombol Naik/Turun (JSON ke route reorder, tanpa reload).
--}}
@php
    use App\Enums\DailyTaskStatus;
    use App\Http\Controllers\Asm\MappingTaskController;
    use App\Models\DailyTask;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $n) => number_format($n, 0, ',', '.');
    $canCreate = $hasAreas && $hasSales;
    $editableDate = ! $dateInfo['isPast'];

    $hasFilters = $filters['sales'] !== '' || $filters['status'] !== '' || $filters['q'] !== '';
    $dateParam = fn (string $d) => $d === DailyTask::today() ? [] : ['date' => $d];
    $withFilters = fn (string $d) => array_filter($filters, fn ($v) => $v !== '') + $dateParam($d);
    $createUrl = fn (array $q = []) => route('asm.mapping-tasks.create', $q + ($editableDate ? ['date' => $date] : []));

    $navButton = 'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $link = 'rounded font-medium text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $avatar = 'inline-flex shrink-0 items-center justify-center rounded-full bg-blue-100 font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-400';

    $action = 'inline-flex min-h-[44px] items-center rounded text-sm font-medium hover:underline focus:outline-none focus-visible:ring-2 md:min-h-0';
    $actionLink = $action.' text-blue-700 hover:text-blue-900 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
    $actionDanger = $action.' text-red-700 hover:text-red-800 focus-visible:ring-red-600 dark:text-red-400 dark:hover:text-red-300 dark:focus-visible:ring-red-400';
    $moveBtn = 'inline-flex h-11 w-11 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 disabled:cursor-not-allowed disabled:opacity-40 md:h-8 md:w-8 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 [&>svg]:h-4 [&>svg]:w-4';

    $time = fn ($dt) => $dt ? $dt->timezone('Asia/Jakarta')->format('H.i') : null;
@endphp

<x-asm-layout title="Mapping Task" :flash="false">
    <div x-data="{
            dialog: false,
            mode: 'cancel',
            target: { outlet: '', sales: '', date: '', cancelUrl: '', deleteUrl: '' },
            reason: '',
            trigger: null,
            submitting: false,
            toast: { show: false, text: '', type: 'success' },
            toastTimer: null,
            ask(mode, data, el) {
                this.mode = mode;
                this.target = data;
                this.reason = '';
                this.trigger = el;
                this.submitting = false;
                this.dialog = true;
                document.documentElement.classList.add('overflow-hidden');
                this.$focusDialog(() => this.$refs.dialog);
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
            showToast(text, type = 'success') {
                this.toast = { show: true, text, type };
                clearTimeout(this.toastTimer);
                this.toastTimer = setTimeout(() => { this.toast.show = false; }, 3500);
            },
         }"
         x-on:keydown.escape.window="close()"
         x-on:mapping-toast.window="showToast($event.detail.text, $event.detail.type)">

        <x-page-header label="PENUGASAN" title="Mapping Task" subtitle="Atur kunjungan harian sales di area Anda.">
            <x-slot:actions>
                @if ($canCreate)
                    <x-page-header-button :href="$createUrl()">Tambah Task</x-page-header-button>
                    <x-page-header-button variant="outline" :href="route('asm.mapping-tasks.copy', ['from' => $date])">Salin Jadwal</x-page-header-button>
                @else
                    <x-page-header-button disabled aria-disabled="true" aria-describedby="mapping-info" class="cursor-not-allowed opacity-60">Tambah Task</x-page-header-button>
                    <x-page-header-button variant="outline" disabled aria-disabled="true" aria-describedby="mapping-info" class="cursor-not-allowed opacity-60">Salin Jadwal</x-page-header-button>
                @endif
            </x-slot:actions>
        </x-page-header>

        {{-- Alert & kartu statistik, menimpa header band --}}
        <x-page-overlap class="space-y-4">
            @include('master.users._flash')

            @if (! $hasAreas)
                <p id="mapping-info" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    {{ MappingTaskController::NO_AREA_MESSAGE }}
                </p>
            @elseif (! $hasSales)
                <p id="mapping-info" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    {{ MappingTaskController::NO_SALES_MESSAGE }}
                    <a href="{{ route('asm.sales-accounts.index') }}" class="ml-1 font-semibold underline">Buka Akun Sales</a>
                </p>
            @endif

            @if ($errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 shadow-sm dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    {{ $errors->first() }}
                </div>
            @endif

            {{-- Rincian task yang dilewati saat Salin Jadwal --}}
            @if (session('copySkipped'))
                <div role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 shadow-sm dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    <p class="font-semibold">Task yang dilewati:</p>
                    <ul class="mt-1 space-y-1">
                        @foreach (session('copySkipped') as $row)
                            <li class="break-words">
                                <span class="font-medium">{{ $row['name'] }}:</span>
                                {{ collect($row['items'])->map(fn ($i) => $i['outlet'].' ('.$i['reason'].')')->join(', ') }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Total task</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $num($stats['total']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $num($stats['sales']) }} sales bertugas</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Selesai</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $num($stats['done']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $stats['total'] > 0 ? (int) round($stats['done'] / $stats['total'] * 100) : 0 }}% dari total</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Belum selesai</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['pending']) }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dijadwalkan + berjalan</p>
                </div>
                <div class="{{ $card }} p-5">
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Terlewat / Dibatalkan</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-red-700 dark:text-red-400">{{ $num($stats['missed']) }} <span class="text-lg font-semibold text-slate-500 dark:text-slate-400">/ {{ $num($stats['cancelled']) }}</span></p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $num($stats['missed']) }} terlewat · {{ $num($stats['cancelled']) }} dibatalkan</p>
                </div>
            </div>
        </x-page-overlap>

        {{-- Filter otomatis --}}
        <section aria-label="Filter task" class="{{ $card }} mt-6 overflow-visible p-4 sm:p-6">
            <x-filter-bar :action="route('asm.mapping-tasks.index')" label="Filter task"
                          grid="sm:grid-cols-2 lg:grid-cols-6"
                          :active="$hasFilters"
                          :clear-url="route('asm.mapping-tasks.index', $dateParam($date))"
                          :summary="'Menampilkan '.$num($filteredCount).' dari '.$num($stats['total']).' task'">
                {{-- Tanggal: ‹ [tanggal] › + Hari ini --}}
                <div class="min-w-0 sm:col-span-2">
                    <div class="flex items-baseline justify-between gap-3">
                        <x-input-label for="filter-date" value="Tanggal" />
                        @unless ($dateInfo['isToday'])
                            <a href="{{ route('asm.mapping-tasks.index', $withFilters(DailyTask::today())) }}" class="{{ $link }} text-sm">Hari ini</a>
                        @endunless
                    </div>
                    <div class="mt-1.5 flex items-center gap-2">
                        <a href="{{ route('asm.mapping-tasks.index', $withFilters($dateInfo['prev'])) }}" class="{{ $navButton }}" aria-label="Hari sebelumnya" title="Hari sebelumnya">
                            <x-icon name="chevron-left" />
                        </a>
                        <x-text-input id="filter-date" type="date" name="date" :value="$date" class="block h-11 min-w-0 flex-1" required />
                        <a href="{{ route('asm.mapping-tasks.index', $withFilters($dateInfo['next'])) }}" class="{{ $navButton }}" aria-label="Hari berikutnya" title="Hari berikutnya">
                            <x-icon name="chevron-right" />
                        </a>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ $dateInfo['label'] }}{{ $dateInfo['isToday'] ? ' (hari ini)' : '' }}</p>
                </div>

                <div class="min-w-0">
                    <x-input-label for="filter-sales" value="Sales" />
                    <x-searchable-select id="filter-sales" name="sales" class="mt-1.5"
                        :options="$salesOptions->map(fn($s) => ['value' => (string) $s->id, 'label' => $s->name])->prepend(['value' => '', 'label' => 'Semua'])"
                        :selected="$filters['sales']" />
                </div>
                
                <div class="min-w-0">
                    <x-input-label for="filter-status" value="Status" />
                    <x-searchable-select id="filter-status" name="status" class="mt-1.5"
                        :options="collect(\App\Enums\DailyTaskStatus::cases())->map(fn($st) => ['value' => $st->value, 'label' => $st->label()])->prepend(['value' => '', 'label' => 'Semua'])"
                        :selected="$filters['status']" />
                </div>
                
                <div class="min-w-0 sm:col-span-2 lg:col-span-2">
                    <x-filter-search name="q" :value="$filters['q']" placeholder="Cari outlet..." />
                </div>
            </x-filter-bar>
        </section>

        {{-- Daftar per sales --}}
        @if ($groups->isEmpty())
            <section class="{{ $card }} mt-6 px-4 py-12 text-center">
                @if ($hasFilters)
                    <p class="text-sm text-slate-600 dark:text-slate-400">Tidak ada task yang cocok dengan filter pada {{ $dateInfo['label'] }}.</p>
                    <a href="{{ route('asm.mapping-tasks.index', $dateParam($date)) }}" class="{{ $link }} mt-2 inline-flex min-h-[44px] items-center text-sm sm:min-h-0">Hapus filter</a>
                @else
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Belum ada task pada {{ $dateInfo['label'] }}.</p>
                    @if ($canCreate && $editableDate)
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tambahkan outlet untuk dikunjungi sales, atau salin jadwal dari tanggal lain.</p>
                    @endif
                @endif
            </section>
        @else
            @unless ($canReorder)
                <p class="mt-6 text-sm text-slate-500 dark:text-slate-400">Hapus filter status dan pencarian untuk mengubah urutan kunjungan.</p>
            @endunless

            <div class="mt-6 space-y-6">
                @foreach ($groups as $group)
                    @php
                        $sales = $group['sales'];
                        $cardId = 'sales-tasks-'.$sales->id;
                    @endphp
                    <section aria-labelledby="{{ $cardId }}-title" class="{{ $card }} overflow-hidden"
                             x-init="refresh()" x-bind:aria-busy="saving.toString()"
                             x-data="{
                                saving: false,
                                rows() { return [...this.$refs.list.querySelectorAll(':scope > li[data-task-id]')]; },
                                editable() { return this.rows().filter(r => r.dataset.editable === '1'); },
                                refresh() {
                                    this.rows().forEach((r, i) => { const s = r.querySelector('[data-seq]'); if (s) s.textContent = i + 1; });
                                    const list = this.editable();
                                    list.forEach((r, i) => {
                                        const up = r.querySelector('[data-move=up]'), down = r.querySelector('[data-move=down]');
                                        if (up) up.disabled = i === 0;
                                        if (down) down.disabled = i === list.length - 1;
                                    });
                                },
                                swap(a, b) {
                                    const mark = document.createComment('');
                                    a.replaceWith(mark); b.replaceWith(a); mark.replaceWith(b);
                                },
                                async move(button, dir) {
                                    if (this.saving) return;
                                    const row = button.closest('li[data-task-id]');
                                    const list = this.editable();
                                    const other = list[list.indexOf(row) + dir];
                                    if (! other) return;

                                    this.swap(row, other);
                                    this.refresh();
                                    const same = row.querySelector(dir < 0 ? '[data-move=up]' : '[data-move=down]');
                                    const opposite = row.querySelector(dir < 0 ? '[data-move=down]' : '[data-move=up]');
                                    (same && ! same.disabled ? same : opposite)?.focus();

                                    this.saving = true;
                                    try {
                                        const res = await window.axios.post(@js(route('asm.mapping-tasks.reorder')), {
                                            sales_id: {{ $sales->id }},
                                            date: @js($date),
                                            ids: this.editable().map(r => Number(r.dataset.taskId)),
                                        });
                                        this.$dispatch('mapping-toast', { text: res.data.message ?? 'Urutan disimpan.', type: 'success' });
                                    } catch (err) {
                                        this.swap(row, other);
                                        this.refresh();
                                        const msg = err.response?.data?.errors ? Object.values(err.response.data.errors)[0][0] : (err.response?.data?.message || 'Urutan gagal disimpan.');
                                        this.$dispatch('mapping-toast', { text: msg, type: 'error' });
                                    } finally {
                                        this.saving = false;
                                    }
                                },
                             }">
                        {{-- Header sales --}}
                        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-5 py-4">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="{{ $avatar }} h-10 w-10 text-sm" aria-hidden="true">{{ mb_strtoupper(mb_substr($sales->name, 0, 1)) }}</span>
                                <div class="min-w-0">
                                    <h2 id="{{ $cardId }}-title" class="break-words text-base font-semibold text-slate-900 dark:text-slate-100">{{ $sales->name }}</h2>
                                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $group['area'] ?? 'Belum punya area' }}</p>
                                </div>
                            </div>
                            <div class="flex w-full flex-wrap items-center gap-x-4 gap-y-2 sm:w-auto">
                                <span class="whitespace-nowrap text-sm font-medium tabular-nums text-slate-700 dark:text-slate-300">{{ $num($group['done']) }}/{{ $num($group['total']) }} selesai</span>
                                <span class="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-slate-200 sm:w-32 sm:flex-none dark:bg-slate-800"
                                      role="progressbar" aria-label="Progres {{ $sales->name }}"
                                      aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $group['percent'] }}">
                                    <span class="block h-full rounded-full bg-emerald-600" style="width: {{ $group['percent'] }}%"></span>
                                </span>
                                @if ($canCreate && $editableDate)
                                    <a href="{{ $createUrl(['sales_id' => $sales->id]) }}" class="{{ $actionLink }} whitespace-nowrap">Tambah outlet</a>
                                @endif
                            </div>
                        </div>

                        {{-- Judul kolom (md ke atas) --}}
                        <div class="hidden border-y border-slate-200 bg-slate-50 px-5 py-2 text-xs font-semibold uppercase tracking-wider text-slate-500 md:flex md:items-center md:gap-4 dark:border-slate-800 dark:bg-slate-800/40 dark:text-slate-400" aria-hidden="true">
                            <span class="w-8 shrink-0">No</span>
                            <span class="grid min-w-0 flex-1 grid-cols-[minmax(0,2fr)_6.5rem_6.5rem_8rem] gap-4">
                                <span>Outlet</span><span>Status outlet</span><span>Status task</span><span>Waktu</span>
                            </span>
                            <span class="w-64 shrink-0 text-right">Aksi</span>
                        </div>

                        <ul x-ref="list" class="divide-y divide-slate-100 border-t border-slate-200 md:border-t-0 dark:divide-slate-800 dark:border-slate-800">
                            @foreach ($group['tasks'] as $task)
                                @php
                                    $status = $task->effective_status;
                                    $outlet = $task->outlet;
                                    $editable = \App\Services\TaskMappingService::canEdit($task);
                                    $movable = $editable && $canReorder;
                                    $checkIn = $time($task->checked_in_at);
                                    $doneAt = $time($task->completed_at);
                                    $outletLabel = $outlet?->name ?? 'outlet';
                                    $payload = [
                                        'outlet' => $outletLabel,
                                        'sales' => $sales->name,
                                        'date' => $dateInfo['label'],
                                        'cancelUrl' => route('asm.mapping-tasks.cancel', $task),
                                        'deleteUrl' => route('asm.mapping-tasks.destroy', $task),
                                    ];
                                @endphp
                                <li data-task-id="{{ $task->id }}" data-editable="{{ $movable ? '1' : '0' }}"
                                    class="flex flex-wrap items-start gap-x-3 gap-y-2 px-5 py-3 md:flex-nowrap md:items-center md:gap-4">
                                    <span data-seq class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-100 text-sm font-semibold tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $task->sequence ?? '-' }}</span>

                                    <div class="min-w-0 flex-1 md:grid md:grid-cols-[minmax(0,2fr)_6.5rem_6.5rem_8rem] md:items-center md:gap-4">
                                        <div class="min-w-0">
                                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $outlet?->code }}</p>
                                            <p class="break-words font-semibold text-slate-900 dark:text-slate-100">
                                                {{ $outlet?->name ?? '-' }}
                                                @if ($outlet?->trashed())
                                                    <span class="font-normal text-slate-500 dark:text-slate-400">(dihapus)</span>
                                                @endif
                                            </p>
                                            @if (filled($outlet?->address))
                                                <p class="truncate text-xs text-slate-500 dark:text-slate-400" title="{{ $outlet->address }}">{{ \Illuminate\Support\Str::limit($outlet->address, 60) }}</p>
                                            @endif
                                            @if (filled($task->notes))
                                                <p class="mt-0.5 break-words text-xs text-slate-600 dark:text-slate-400"><span class="font-medium">Catatan:</span> {{ $task->notes }}</p>
                                            @endif
                                            @if ($status === DailyTaskStatus::Dibatalkan && filled($task->cancelled_reason))
                                                <p class="mt-0.5 break-words text-xs text-slate-500 dark:text-slate-400"><span class="font-medium">Alasan batal:</span> {{ $task->cancelled_reason }}</p>
                                            @endif
                                        </div>
                                        {{-- Mobile: status sebaris; md: masing-masing kolom grid --}}
                                        <div class="mt-1 flex flex-wrap gap-x-3 text-sm md:contents">
                                            <p class="font-bold {{ $outlet?->order_status?->textClass() }}"><span class="sr-only">Status outlet: </span>{{ $outlet?->order_status_label ?? '-' }}</p>
                                            <p class="font-bold {{ $status->textClass() }}"><span class="sr-only">Status task: </span>{{ $status->label() }}</p>
                                            <p class="text-xs tabular-nums text-slate-600 md:text-sm dark:text-slate-400">
                                                @if ($checkIn || $doneAt)
                                                    {{ $checkIn ? 'Check-in '.$checkIn : '' }}{{ $checkIn && $doneAt ? ' · ' : '' }}{{ $doneAt ? 'Selesai '.$doneAt : '' }}
                                                @else
                                                    <span class="hidden md:inline">-</span>
                                                @endif
                                            </p>
                                        </div>
                                    </div>

                                    <div class="flex w-full items-center justify-end gap-3 md:w-64 md:shrink-0">
                                        @if ($movable)
                                            <span class="mr-auto inline-flex gap-1.5 md:mr-0">
                                                <button type="button" data-move="up" class="{{ $moveBtn }}"
                                                        aria-label="Naikkan urutan {{ $outletLabel }}" title="Naik"
                                                        x-on:click="move($el, -1)"><x-icon name="chevron-up" /></button>
                                                <button type="button" data-move="down" class="{{ $moveBtn }}"
                                                        aria-label="Turunkan urutan {{ $outletLabel }}" title="Turun"
                                                        x-on:click="move($el, 1)"><x-icon name="chevron-down" /></button>
                                            </span>
                                        @endif
                                        @if ($editable)
                                            <a href="{{ route('asm.mapping-tasks.edit', $task) }}" class="{{ $actionLink }}" aria-label="Ubah task {{ $outletLabel }}">Ubah</a>
                                            <button type="button" class="{{ $actionDanger }}" aria-label="Batalkan task {{ $outletLabel }}"
                                                    x-on:click="ask('cancel', {{ Js::from($payload) }}, $el)">Batalkan</button>
                                            @if (\App\Services\TaskMappingService::canDelete($task))
                                                <button type="button" class="{{ $actionDanger }}" aria-label="Hapus task {{ $outletLabel }}"
                                                        x-on:click="ask('delete', {{ Js::from($payload) }}, $el)">Hapus</button>
                                            @endif
                                        @else
                                            <span class="hidden text-slate-400 md:inline dark:text-slate-500">-</span>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @endif

        {{-- Sales tanpa task pada tanggal ini --}}
        @if ($salesWithout->isNotEmpty() && $filters['sales'] === '')
            <p class="mt-4 text-sm text-slate-500 dark:text-slate-400">
                Belum ada task:
                @foreach ($salesWithout as $s)
                    <span class="whitespace-nowrap">
                        <span class="text-slate-700 dark:text-slate-300">{{ $s->name }}</span>
                        @if ($canCreate && $editableDate)
                            (<a href="{{ $createUrl(['sales_id' => $s->id]) }}" class="{{ $link }}" aria-label="Tambah task untuk {{ $s->name }}">Tambah</a>)
                        @endif{{ $loop->last ? '' : ',' }}
                    </span>
                @endforeach
            </p>
        @endif

        @include('asm.mapping-tasks._dialog')

        {{-- Toast (simpan urutan) --}}
        <div x-cloak x-show="toast.show"
             x-transition:enter="transition duration-150 ease-out motion-reduce:transition-none" x-transition:enter-start="translate-y-2 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
             x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             x-bind:role="toast.type === 'error' ? 'alert' : 'status'"
             x-bind:class="toast.type === 'error'
                 ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300'
                 : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300'"
             class="fixed bottom-[calc(96px+env(safe-area-inset-bottom))] left-1/2 z-40 w-[calc(100%-2rem)] max-w-sm -translate-x-1/2 rounded-lg border px-4 py-3 text-sm font-medium shadow-sm lg:bottom-6"
             x-text="toast.text"></div>
    </div>
</x-asm-layout>
