{{--
    Detail pengajuan Input Stok / Edit Stok. Aksi: Ubah & Batalkan (milik sendiri, menunggu),
    Ajukan ulang (ditolak). Variabel: $stockRequest, $currentStock, $canManage, $route, $isInput.
--}}
@php
    $r = $stockRequest;
    $title = $isInput ? 'Input Stok' : 'Edit Stok';
    $num = fn (int $v) => number_format($v, 0, ',', '.');
    $date = fn ($d) => $d?->timezone('Asia/Jakarta')->locale('id')->isoFormat('dddd, D MMM YYYY · HH:mm');
    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $dt = 'text-sm text-slate-500 dark:text-slate-400';
    $dd = 'mt-0.5 font-semibold text-slate-900 dark:text-slate-100';
    $btn = 'inline-flex h-11 w-full items-center justify-center rounded-lg px-4 text-sm font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 sm:w-auto lg:h-10';
    $expected = $isInput ? $r->stock_at_request + $r->quantity : $r->quantity;
    $isRejected = $r->status->value === 'rejected';
    $isApproved = $r->status->value === 'approved';
@endphp

<x-logistik-layout :title="'Detail '.$title" :breadcrumbs="[
    ['label' => $title, 'url' => route($route.'.index')],
    ['label' => 'Detail'],
]" :flash="false">
    <x-page-header label="STOK" :title="$r->product?->name ?? 'Pengajuan '.$title"
                   :subtitle="$title.' · '.($r->area?->name ?? '-')">
        <x-slot:actions>
            <x-page-header-button variant="outline" :href="route($route.'.index')">Kembali ke daftar</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-6">
        @include('master.users._flash')

        {{-- Status --}}
        <section aria-labelledby="status-heading" class="{{ $card }} p-5 sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="status-heading" class="{{ $dt }}">Status</h2>
                    <p class="mt-0.5 text-2xl font-bold {{ $r->statusClass() }}">{{ $r->statusLabel() }}</p>
                    @if ($r->decided_at)
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Oleh {{ $r->decider?->name ?? 'Master' }} · {{ $date($r->decided_at) }}</p>
                    @else
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Menunggu keputusan Master. Stok belum berubah.</p>
                    @endif
                </div>

                <div class="flex flex-col gap-3 sm:flex-row">
                    @if ($canManage)
                        <a href="{{ route($route.'.edit', $r) }}" class="{{ $btn }} bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500">Ubah</a>
                        @include('partials.confirm-delete', [
                            'action' => route($route.'.destroy', $r),
                            'button' => 'Batalkan pengajuan',
                            'title' => 'Batalkan pengajuan',
                            'message' => 'Pengajuan '.mb_strtolower($title).' '.($r->product?->name ?? '').' di '.($r->area?->name ?? '-').' akan dihapus dan tidak dikirim ke Master.',
                            'confirm' => 'Ya, batalkan',
                        ])
                    @elseif ($isRejected)
                        <a href="{{ route($route.'.create', ['from' => $r->id]) }}" class="{{ $btn }} bg-blue-800 text-white hover:bg-blue-900 focus-visible:ring-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500">Ajukan ulang</a>
                    @endif
                </div>
            </div>

            @if ($isRejected && $r->rejection_note)
                <div role="note" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                    <p class="font-semibold">Catatan penolakan</p>
                    <p class="mt-1 whitespace-pre-line">{{ $r->rejection_note }}</p>
                </div>
            @endif
        </section>

        {{-- Rincian --}}
        <section aria-labelledby="detail-heading" class="{{ $card }}">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-800">
                <h2 id="detail-heading" class="text-base font-semibold text-slate-900 dark:text-slate-100">Rincian pengajuan</h2>
            </div>
            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 p-5 sm:grid-cols-2 sm:p-6 lg:grid-cols-3">
                <div><dt class="{{ $dt }}">Produk</dt><dd class="{{ $dd }}">
                    @if ($r->product)
                        <a href="{{ route('logistik.products.show', $r->product) }}" class="hover:underline">{{ $r->product->name }}</a>
                        <span class="block text-xs font-normal text-slate-500 dark:text-slate-400">{{ $r->product->sku }} · {{ $r->product->unit_label }}</span>
                    @else - @endif
                </dd></div>
                <div><dt class="{{ $dt }}">Area</dt><dd class="{{ $dd }}">{{ $r->area?->name ?? '-' }}</dd></div>
                <div><dt class="{{ $dt }}">Jenis</dt><dd class="{{ $dd }} {{ $r->typeClass() }}">{{ $r->typeLabel() }}</dd></div>
                <div><dt class="{{ $dt }}">Stok saat diajukan</dt><dd class="{{ $dd }} tabular-nums">{{ $num($r->stock_at_request) }}</dd></div>
                <div><dt class="{{ $dt }}">{{ $isInput ? 'Jumlah masuk' : 'Stok baru' }}</dt><dd class="{{ $dd }} tabular-nums">{{ $isInput ? '+'.$num($r->quantity) : $num($r->quantity) }}</dd></div>
                <div><dt class="{{ $dt }}">{{ $isApproved ? 'Stok setelah disetujui' : 'Perkiraan stok setelah disetujui' }}</dt><dd class="{{ $dd }} tabular-nums text-blue-700 dark:text-blue-400">{{ $num($isApproved && $r->movement ? $r->movement->balance_after : $expected) }}</dd></div>
                @unless ($isApproved)
                    <div><dt class="{{ $dt }}">Stok saat ini</dt><dd class="{{ $dd }} tabular-nums">{{ $num($currentStock) }}</dd></div>
                @endunless
                <div><dt class="{{ $dt }}">Diajukan oleh</dt><dd class="{{ $dd }}">{{ $r->submitter?->name ?? '-' }}</dd></div>
                <div><dt class="{{ $dt }}">Tanggal diajukan</dt><dd class="{{ $dd }}">{{ $date($r->created_at) }}</dd></div>
                <div class="sm:col-span-2 lg:col-span-3"><dt class="{{ $dt }}">Alasan</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $r->reason }}</dd></div>
                <div class="sm:col-span-2 lg:col-span-3"><dt class="{{ $dt }}">Lampiran</dt><dd class="{{ $dd }}">
                    @if ($r->attachment_url)
                        <a href="{{ $r->attachment_url }}" target="_blank" rel="noopener" class="text-blue-700 hover:underline dark:text-blue-400">Lihat lampiran</a>
                    @else
                        <span class="font-normal text-slate-500 dark:text-slate-400">Tidak ada</span>
                    @endif
                </dd></div>
            </dl>
            @if (! $isApproved && ! $isRejected && $currentStock !== $r->stock_at_request)
                <p role="note" class="mx-5 mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 sm:mx-6 sm:mb-6 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                    Stok sudah berubah sejak diajukan ({{ $num($r->stock_at_request) }} → {{ $num($currentStock) }}).
                    {{ $isInput ? 'Jumlah masuk tetap ditambahkan ke stok terbaru saat disetujui.' : 'Saat disetujui, stok diset ke angka baru yang diajukan.' }}
                </p>
            @endif
        </section>
    </x-page-overlap>
</x-logistik-layout>
