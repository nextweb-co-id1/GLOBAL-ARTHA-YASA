{{--
    Detail SKU (Logistik): status approval, data produk, stok per area, pintasan input/edit stok.
    Variabel: $product, $canEdit (milik sendiri & belum disetujui), $stockRows.
--}}
@php
    use App\Enums\StockStatus;

    $p = $product;
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $date = fn ($d) => $d?->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY · HH:mm');
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $dt = 'text-sm text-slate-500 dark:text-slate-400';
    $dd = 'mt-0.5 font-semibold text-slate-900 dark:text-slate-100';
    $btn = 'inline-flex h-11 w-full items-center justify-center rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 sm:w-auto lg:h-10';
    $status = $p->approval_status;
    $isApproved = $status->value === 'approved';
    $usable = $isApproved && $p->is_active;
    $link = 'text-sm font-medium text-blue-700 hover:underline dark:text-blue-400';
@endphp

<x-logistik-layout :title="$p->name" :breadcrumbs="[
    ['label' => 'Input SKU', 'url' => route('logistik.products.index')],
    ['label' => $p->sku],
]" :flash="false">
    <x-page-header label="PRODUK" :title="$p->name" :subtitle="$p->sku.' · '.$p->unit_label">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route('logistik.products.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        <section aria-labelledby="status-heading" class="{{ $card }} p-5 sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="status-heading" class="{{ $dt }}">Status approval</h2>
                    <p class="mt-0.5 text-2xl font-bold {{ $status->textClass() }}">{{ $status->label() }}{{ $isApproved && ! $p->is_active ? ' · Nonaktif' : '' }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        Diajukan {{ $p->creator?->name ?? '-' }} · {{ $date($p->created_at) }}
                        @if (! ($status->value === 'pending') && $p->approved_at)
                            <br>Diputuskan {{ $p->approver?->name ?? 'Master' }} · {{ $date($p->approved_at) }}
                        @endif
                    </p>
                </div>
                <div class="flex flex-col gap-3 sm:flex-row">
                    @if ($canEdit)
                        <a href="{{ route('logistik.products.edit', $p) }}" class="{{ $btn }} bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500">{{ $status->value === 'rejected' ? 'Revisi & ajukan ulang' : 'Ubah' }}</a>
                        @include('partials.confirm-delete', [
                            'action' => route('logistik.products.destroy', $p),
                            'button' => 'Hapus pengajuan',
                            'title' => 'Hapus pengajuan SKU',
                            'message' => 'Pengajuan SKU '.$p->sku.' ('.$p->name.') akan dihapus dan tidak dikirim ke Master.',
                            'confirm' => 'Ya, hapus',
                        ])
                    @elseif ($usable)
                        <a href="{{ route('logistik.stock-inputs.create', ['product' => $p->id]) }}" class="{{ $btn }} bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500">Input stok</a>
                        <a href="{{ route('logistik.stock-edits.create', ['product' => $p->id]) }}" class="{{ $btn }} border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">Edit stok</a>
                    @endif
                    @if ($isApproved && ! $pendingChange)
                        <a href="{{ route('logistik.products.change-request.edit', $p) }}" class="{{ $btn }} border border-slate-300 bg-white text-slate-900 hover:bg-slate-50 focus-visible:ring-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800">Ajukan perubahan data</a>
                    @endif
                </div>
            </div>
            @if ($pendingChange)
                <p role="status" class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    Perubahan data SKU sedang menunggu approval Master.
                </p>
            @endif
            @if ($status->value === 'rejected' && $p->rejection_note)
                <div role="note" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    <p class="font-semibold">Catatan penolakan</p>
                    <p class="mt-1 whitespace-pre-line">{{ $p->rejection_note }}</p>
                </div>
            @endif
        </section>

        <section aria-labelledby="data-heading" class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                <h2 id="data-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Data produk</h2>
            </div>
            <div class="flex flex-col gap-5 p-5 sm:p-6 md:flex-row">
                @if ($p->photo_url)
                    <img src="{{ $p->photo_url }}" alt="Foto produk {{ $p->name }}" loading="lazy" class="h-40 w-40 shrink-0 rounded-lg border border-slate-200 object-cover dark:border-slate-800">
                @endif
                <dl class="grid min-w-0 flex-1 grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="{{ $dt }}">SKU</dt><dd class="{{ $dd }}">{{ $p->sku }}</dd></div>
                    <div><dt class="{{ $dt }}">Kategori</dt><dd class="{{ $dd }}">{{ $p->category ?: '-' }}</dd></div>
                    <div><dt class="{{ $dt }}">Satuan</dt><dd class="{{ $dd }}">{{ $p->unit_label }}</dd></div>
                    <div><dt class="{{ $dt }}">Harga jual</dt><dd class="{{ $dd }} tabular-nums">{{ \App\Models\Product::rupiah($p->selling_price) }}</dd></div>
                    <div><dt class="{{ $dt }}">Stok minimum per area</dt><dd class="{{ $dd }} tabular-nums">{{ $num($p->min_stock) }}</dd></div>
                    <div><dt class="{{ $dt }}">Barcode</dt><dd class="{{ $dd }}">{{ $p->barcode ?: '-' }}</dd></div>
                    <div class="sm:col-span-2 lg:col-span-3"><dt class="{{ $dt }}">Deskripsi</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $p->description ?: '-' }}</dd></div>
                </dl>
            </div>
        </section>

        @if ($changeRequests->isNotEmpty())
            <section aria-labelledby="change-heading" class="{{ $card }}">
                <h2 id="change-heading" class="border-b border-slate-200 px-5 py-4 text-base font-semibold text-slate-900 sm:px-6 dark:border-slate-800 dark:text-slate-100">Pengajuan perubahan data</h2>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800" data-testid="product-change-list">
                    @foreach ($changeRequests as $cr)
                        <li class="px-5 py-3 sm:px-6">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <p class="text-sm text-slate-600 dark:text-slate-400">{{ $cr->submitter?->name }} · {{ $date($cr->created_at) }}</p>
                                <span class="text-sm font-bold {{ $cr->status->textClass() }}">{{ $cr->status->label() }}</span>
                            </div>
                            <ul class="mt-1 text-sm text-slate-800 dark:text-slate-200">
                                @foreach ($cr->changeSet() as $field => $change)
                                    <li><span class="text-slate-500 dark:text-slate-400">{{ \App\Models\ProductChangeRequest::fieldLabel($field) }}:</span>
                                        {{ \App\Models\ProductChangeRequest::display($field, $change['old'] ?? null) }} → <span class="font-semibold">{{ \App\Models\ProductChangeRequest::display($field, $change['new'] ?? null) }}</span></li>
                                @endforeach
                            </ul>
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Alasan: {{ $cr->reason }}</p>
                            @if ($cr->rejection_note)
                                <p class="mt-1 text-sm text-red-700 dark:text-red-400">Catatan Master: {{ $cr->rejection_note }}</p>
                            @endif
                            @if ($cr->isPending() && (int) $cr->submitted_by === (int) auth()->id())
                                <div class="mt-2">
                                    @include('partials.confirm-delete', [
                                        'action' => route('logistik.products.change-request.destroy', $cr),
                                        'button' => 'Batalkan pengajuan',
                                        'title' => 'Batalkan pengajuan perubahan',
                                        'message' => 'Pengajuan perubahan SKU '.$p->sku.' akan dihapus dan tidak dikirim ke Master.',
                                        'confirm' => 'Ya, batalkan',
                                    ])
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($isApproved)
            <section aria-labelledby="stock-heading" class="{{ $card }}">
                <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                    <h2 id="stock-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Stok per area</h2>
                </div>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($stockRows as $row)
                        @php $st = StockStatus::for($row['quantity'], (int) $p->min_stock); @endphp
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 sm:px-6">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-900 dark:text-slate-100">{{ $row['area']->name }}{{ $row['area']->is_active ? '' : ' (nonaktif)' }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $row['updated_at'] ? 'Diperbarui '.$date($row['updated_at']) : 'Belum ada stok' }}</p>
                            </div>
                            <div class="flex items-center gap-4">
                                <span class="text-lg font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $num($row['quantity']) }}</span>
                                <span class="w-16 text-sm font-bold {{ $st->textClass() }}">{{ $st->label() }}</span>
                                @if ($usable && $row['area']->is_active)
                                    <a href="{{ route('logistik.stock-inputs.create', ['product' => $p->id, 'area' => $row['area']->id]) }}" class="{{ $link }}">Input</a>
                                    <a href="{{ route('logistik.stock-edits.create', ['product' => $p->id, 'area' => $row['area']->id]) }}" class="{{ $link }}">Edit</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </x-page-overlap>
</x-logistik-layout>
