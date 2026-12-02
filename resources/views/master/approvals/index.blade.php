{{--
    Approval (role master): kotak masuk pengajuan dari semua handler di config/approvals.php.
    Data dari ApprovalInboxService. Status default: Menunggu.
--}}
@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $items Dikirim controller (->paginate()->withQueryString()). */
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $local = fn ($dt) => $dt?->copy()->timezone('Asia/Jakarta')->locale('id');
    $date = fn ($dt) => $dt ? $local($dt)->isoFormat('D MMM YYYY') : '-';
    $ago = fn ($dt) => $dt ? $local($dt)->diffForHumans() : '';

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $muted = 'text-slate-500 dark:text-slate-400';
    $th = 'px-3 py-3 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $link = 'rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';

    $hasFilters = $filters['status'] !== 'menunggu' || $filters['type'] !== '' || $filters['area'] !== null || $filters['q'] !== '';
    $avg = $stats['avg_days'] === null ? '-' : number_format($stats['avg_days'], 1, ',', '.').' hari';

    $kpis = [
        ['label' => 'Menunggu', 'value' => $num($stats['pending']), 'class' => 'text-amber-700 dark:text-amber-400',
         'note' => $stats['oldest_days'] === null ? 'Tidak ada yang menunggu' : 'Pengajuan paling lama '.$num($stats['oldest_days']).' hari',
         'url' => route('master.approvals.index')],
        ['label' => 'Disetujui', 'value' => $num($stats['approved']), 'class' => 'text-emerald-700 dark:text-emerald-400',
         'note' => '30 hari terakhir', 'url' => route('master.approvals.index', ['status' => 'disetujui'])],
        ['label' => 'Ditolak', 'value' => $num($stats['rejected']), 'class' => 'text-red-700 dark:text-red-400',
         'note' => '30 hari terakhir', 'url' => route('master.approvals.index', ['status' => 'ditolak'])],
        ['label' => 'Rata-rata waktu keputusan', 'value' => $avg, 'class' => 'text-blue-700 dark:text-blue-400',
         'note' => 'Dari pengajuan sampai diputuskan', 'url' => null],
    ];
    $kpiLink = 'transition-colors hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 dark:hover:border-slate-600 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-950';

    $reviewUrl = fn ($item) => route('master.approvals.show', [$item->type, $item->id]);
@endphp

<x-master-layout title="Approval" :flash="false">
    <x-page-header label="PERSETUJUAN" title="Approval" subtitle="Tinjau pengajuan dari ASM dan Logistik." />

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- Kartu statistik --}}
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                @php $tag = $kpi['url'] ? 'a' : 'div'; @endphp
                <{{ $tag }} @if ($kpi['url']) href="{{ $kpi['url'] }}" @endif
                    @class([$card, 'block min-w-0 p-4 sm:p-5', $kpiLink => $kpi['url']])>
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $kpi['label'] }}</p>
                    <p class="mt-1.5 break-words text-2xl font-bold leading-tight tracking-tight tabular-nums sm:text-[28px] {{ $kpi['class'] }}">{{ $kpi['value'] }}</p>
                    <p class="mt-1.5 break-words text-xs text-slate-500 sm:text-sm dark:text-slate-400">{{ $kpi['note'] }}</p>
                </{{ $tag }}>
            @endforeach
        </div>

        {{-- Kartu utama --}}
        <section aria-labelledby="approval-list-title" class="{{ $card }}">
            <h2 id="approval-list-title" class="sr-only">Daftar pengajuan</h2>
            <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <x-filter-bar :action="route('master.approvals.index')" label="Filter pengajuan"
                              grid="md:grid-cols-2 lg:grid-cols-5"
                              :active="$hasFilters"
                              :summary="'Menampilkan '.$num($items->total()).' dari '.$num($statusTotal).' pengajuan'">
                    <div class="min-w-0">
                        <x-input-label for="filter-status" value="Status" />
                        <x-select-input id="filter-status" name="status" class="mt-1.5 block h-11 w-full">
                            @foreach ($statuses as $value => $label)
                                {{-- "Menunggu" = default (nilai kosong supaya URL bersih). --}}
                                <option value="{{ $value === 'menunggu' ? '' : $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-jenis" value="Jenis" />
                        <input type="text"
                               id="filter-jenis"
                               name="jenis"
                               list="jenis-options"
                               value="{{ $filters['type'] }}"
                               placeholder="Semua jenis"
                               autocomplete="off"
                               class="mt-1.5 block h-11 w-full rounded-md border-slate-300 shadow-sm transition-colors focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-400 dark:focus:border-blue-500 dark:focus:ring-blue-500 sm:text-sm">
                        <datalist id="jenis-options">
                            <option value="">Semua</option>
                            @foreach ($handlers as $key => $handler)
                                <option value="{{ $key }}">{{ $handler->label() }} ({{ $num($pendingCounts[$key] ?? 0) }})</option>
                            @endforeach
                        </datalist>
                    </div>
                    <div class="min-w-0">
                        <x-input-label for="filter-area" value="Area" />
                        <input type="text"
                               id="filter-area"
                               name="area"
                               list="area-options"
                               value="{{ $filters['area'] }}"
                               placeholder="Semua area"
                               autocomplete="off"
                               class="mt-1.5 block h-11 w-full rounded-md border-slate-300 shadow-sm transition-colors focus:border-blue-700 focus:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:placeholder:text-slate-400 dark:focus:border-blue-500 dark:focus:ring-blue-500 sm:text-sm">
                        <datalist id="area-options">
                            <option value="">Semua area</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}">{{ $area->name }}</option>
                            @endforeach
                        </datalist>
                    </div>
                    <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari" placeholder="Nama pengaju atau ringkasan" />
                </x-filter-bar>
            </div>

            @if ($items->isEmpty())
                <p class="px-4 py-12 text-center text-sm {{ $muted }}">
                    {{ $hasFilters ? 'Tidak ada pengajuan yang cocok dengan filter.' : 'Tidak ada pengajuan yang menunggu.' }}
                </p>
            @else
                {{-- Desktop --}}
                <div class="hidden overflow-x-auto lg:block">
                    <table class="w-full min-w-[960px] text-left text-sm" data-testid="approval-table">
                        <thead>
                            <tr class="whitespace-nowrap border-b border-slate-200 dark:border-slate-800">
                                <th scope="col" class="{{ $th }} pl-5">Diajukan</th>
                                <th scope="col" class="{{ $th }}">Jenis</th>
                                <th scope="col" class="{{ $th }}">Ringkasan</th>
                                <th scope="col" class="{{ $th }}">Pengaju</th>
                                <th scope="col" class="{{ $th }}">Area</th>
                                <th scope="col" class="{{ $th }}">Status</th>
                                <th scope="col" class="{{ $th }} pr-5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($items as $item)
                                <tr class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                    <td class="whitespace-nowrap py-3 pl-5 pr-3">
                                        <p class="tabular-nums text-slate-900 dark:text-slate-100">{{ $date($item->submitted_at) }}</p>
                                        <p class="text-xs {{ $muted }}">{{ $ago($item->submitted_at) }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 font-semibold text-slate-900 dark:text-slate-100">{{ $item->typeLabel }}</td>
                                    <td class="min-w-[14rem] max-w-[22rem] px-3 py-3 text-slate-700 dark:text-slate-300">
                                        <p class="break-words">{{ $item->summary }}</p>
                                    </td>
                                    <td class="min-w-[9rem] px-3 py-3">
                                        <p class="text-slate-900 dark:text-slate-100">{{ $item->submitter ?? '-' }}</p>
                                        @if ($item->submitter_role)
                                            <p class="text-xs {{ $muted }}">{{ $item->submitter_role }}</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-slate-700 dark:text-slate-300">{{ $item->area ?? '-' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 font-bold {{ $item->statusClass() }}">{{ $item->statusLabel() }}</td>
                                    <td class="whitespace-nowrap py-3 pl-3 pr-5 text-right">
                                        <a href="{{ $reviewUrl($item) }}" class="{{ $link }}" aria-label="Tinjau {{ $item->typeLabel }}: {{ $item->title }}">Tinjau</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile & tablet --}}
                <ul class="divide-y divide-slate-100 lg:hidden dark:divide-slate-800">
                    @foreach ($items as $item)
                        <li class="px-5 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 font-semibold text-slate-900 dark:text-slate-100">{{ $item->typeLabel }}</p>
                                <span class="shrink-0 text-sm font-bold {{ $item->statusClass() }}">{{ $item->statusLabel() }}</span>
                            </div>
                            <p class="mt-1 break-words text-sm text-slate-700 dark:text-slate-300">{{ $item->summary }}</p>
                            <p class="mt-0.5 text-xs {{ $muted }}">{{ $item->submitter ?? '-' }} · {{ $item->area ?? 'Tanpa area' }} · {{ $ago($item->submitted_at) }}</p>
                            <a href="{{ $reviewUrl($item) }}" class="{{ $link }} mt-1 inline-flex min-h-[44px] items-center text-sm" aria-label="Tinjau {{ $item->typeLabel }}: {{ $item->title }}">Tinjau</a>
                        </li>
                    @endforeach
                </ul>

                @if ($items->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $items->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-master-layout>
