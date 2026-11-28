{{--
    Riwayat Approval (Logistik): semua pengajuan milik user — Input Stok, Edit Stok, SKU baru —
    dengan keputusan & catatan Master. $rows berisi objek dari ApprovalHistoryController.
--}}
@php
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $date = fn ($d) => $d?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH:mm');
    $hasFilters = collect($filters)->contains(fn ($v) => $v !== '');
    $statusClass = [
        'pending' => 'text-amber-700 dark:text-amber-400',
        'approved' => 'text-emerald-700 dark:text-emerald-400',
        'rejected' => 'text-red-700 dark:text-red-400',
    ];
    $kindClass = [
        'input' => 'text-emerald-700 dark:text-emerald-400',
        'edit' => 'text-amber-700 dark:text-amber-400',
        'sku' => 'text-blue-700 dark:text-blue-400',
        'sku_change' => 'text-violet-700 dark:text-violet-400',
    ];
    $detail = fn ($r) => match ($r->kind) {
        'input' => '+'.$num((int) $r->quantity).' di '.$r->area,
        'edit' => $num((int) $r->stock_at_request).' → '.$num((int) $r->quantity).' di '.$r->area,
        'sku_change' => 'SKU '.$r->sku.' · perubahan data',
        default => 'SKU '.$r->sku,
    };
    $kpis = [
        ['label' => 'Total pengajuan', 'value' => $stats['total'], 'class' => 'text-blue-700 dark:text-blue-400', 'status' => ''],
        ['label' => 'Menunggu', 'value' => $stats['pending'], 'class' => $statusClass['pending'], 'status' => 'pending'],
        ['label' => 'Disetujui', 'value' => $stats['approved'], 'class' => $statusClass['approved'], 'status' => 'approved'],
        ['label' => 'Ditolak', 'value' => $stats['rejected'], 'class' => $statusClass['rejected'], 'status' => 'rejected'],
    ];
@endphp

<x-logistik-layout title="Riwayat Approval" :flash="false">
    <x-page-header label="PERSETUJUAN" title="Riwayat Approval" subtitle="Semua pengajuan stok dan SKU Anda beserta keputusan Master." />

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <a href="{{ route('logistik.approval-history.index', array_filter(['status' => $kpi['status'], 'kind' => $filters['kind']])) }}"
                   @class([$card, 'block p-4 hover:border-blue-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:p-5 dark:hover:border-slate-600',
                           'border-blue-700 ring-1 ring-blue-700 dark:border-blue-500 dark:ring-blue-500' => $kpi['status'] !== '' && $filters['status'] === $kpi['status']])>
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-400">{{ $kpi['label'] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $kpi['class'] }}">{{ $num($kpi['value']) }}</p>
                </a>
            @endforeach
        </div>

        <section aria-label="Riwayat pengajuan" class="{{ $card }}">
            <div class="border-b border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <x-filter-bar :action="route('logistik.approval-history.index')" label="Filter riwayat" grid="md:grid-cols-2 lg:grid-cols-4"
                              :active="$hasFilters" :summary="'Menampilkan '.$num($rows->total()).' pengajuan'">
                    <x-filter-search class="md:col-span-2" name="q" :value="$filters['q']" label="Cari produk" placeholder="Nama atau SKU" />
                    <div class="min-w-0">
                        <x-input-label for="filter-kind" value="Jenis" />
                        <x-select-input id="filter-kind" name="kind" class="mt-1.5 block h-11 w-full">
                            <option value="">Semua</option>
                            @foreach ($kinds as $value => $label)
                                <option value="{{ $value }}" @selected($filters['kind'] === $value)>{{ $label }}</option>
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
                </x-filter-bar>
            </div>

            @if ($rows->isEmpty())
                <div class="px-4 py-12 text-center">
                    <p class="text-sm text-slate-600 dark:text-slate-400">{{ $hasFilters ? 'Tidak ada pengajuan yang cocok dengan filter.' : 'Belum ada pengajuan.' }}</p>
                </div>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-slate-800" data-testid="history-list">
                    @foreach ($rows as $r)
                        <li>
                            <a href="{{ $r->url }}" class="flex flex-col gap-2 px-4 py-4 hover:bg-slate-50 focus:outline-none focus-visible:bg-slate-50 sm:flex-row sm:items-start sm:justify-between sm:px-6 dark:hover:bg-slate-800/50">
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold uppercase tracking-wider {{ $kindClass[$r->kind] ?? '' }}">{{ $kinds[$r->kind] ?? $r->kind }}</p>
                                    <p class="mt-0.5 break-words font-semibold text-slate-900 dark:text-slate-100">{{ $r->product_name }}</p>
                                    <p class="text-sm text-slate-600 dark:text-slate-400">{{ $detail($r) }}</p>
                                    @if ($r->status === 'rejected' && $r->rejection_note)
                                        <p class="mt-1 text-sm text-red-700 dark:text-red-400">Catatan: {{ $r->rejection_note }}</p>
                                    @endif
                                </div>
                                <div class="shrink-0 sm:text-right">
                                    <p class="text-sm font-bold {{ $statusClass[$r->status] ?? '' }}">{{ $statuses[$r->status] ?? $r->status }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Diajukan {{ $date($r->submitted_at) }}</p>
                                    @if ($r->decided_at)
                                        <p class="text-xs text-slate-500 dark:text-slate-400">Diputuskan {{ $r->decider ?? 'Master' }} · {{ $date($r->decided_at) }}</p>
                                    @endif
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($rows->hasPages())
                    <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                        {{ $rows->onEachSide(1)->links('pagination.master') }}
                    </div>
                @endif
            @endif
        </section>
    </x-page-overlap>
</x-logistik-layout>
