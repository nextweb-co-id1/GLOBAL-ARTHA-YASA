{{--
    Halaman utama Konsinyasi (Sales): ringkasan titipan & tagihan di area sendiri dan navigasi ke
    Stok konsinyasi, Titip, Lapor terjual, Pembayaran, Retur, dan Riwayat dokumen.
    Variabel: $stats (outlets, units, value, outstanding, debtors, paidThisMonth, pending,
    titip, lapor, retur, documents — angka dokumen = bulan ini).
--}}
@php
    use App\Models\ConsignmentDocument;

    $card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $navCard = $card.' block p-5 transition hover:border-blue-500 hover:bg-blue-50/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 sm:p-6 dark:hover:border-blue-400 dark:hover:bg-blue-500/5 dark:focus-visible:ring-blue-500';
    $num = fn (int $n) => number_format($n, 0, ',', '.');

    $nav = [
        ['url' => route('sales.consignments.stock'), 'icon' => 'archive-box-arrow-down', 'title' => 'Stok konsinyasi', 'desc' => 'Sisa barang titipan per outlet',
         'value' => $num($stats['outlets']), 'caption' => 'Outlet dengan titipan', 'color' => 'text-blue-700 dark:text-blue-400'],
        ['url' => route('sales.consignments.titip.create'), 'icon' => 'arrow-down-tray', 'title' => 'Titip barang', 'desc' => 'Titipkan barang dari stok area ke outlet',
         'value' => $num($stats['titip']), 'caption' => 'Dokumen titip bulan ini', 'color' => 'text-blue-700 dark:text-blue-400'],
        ['url' => route('sales.consignments.report.create'), 'icon' => 'document-text', 'title' => 'Lapor terjual', 'desc' => 'Catat barang titipan yang sudah terjual',
         'value' => $num($stats['lapor']), 'caption' => 'Dokumen lapor bulan ini', 'color' => 'text-violet-700 dark:text-violet-400'],
        ['url' => route('sales.consignments.payments.index'), 'icon' => 'banknotes', 'title' => 'Pembayaran', 'desc' => 'Terima pembayaran tagihan (boleh cicil)',
         'value' => $num($stats['debtors']), 'caption' => 'Outlet dengan piutang', 'color' => 'text-amber-700 dark:text-amber-400'],
        ['url' => route('sales.consignments.return.create'), 'icon' => 'arrows-right-left', 'title' => 'Retur', 'desc' => 'Tarik barang titipan dari outlet',
         'value' => $num($stats['retur']), 'caption' => 'Dokumen retur bulan ini', 'color' => 'text-rose-700 dark:text-rose-400'],
        ['url' => route('sales.consignments.documents'), 'icon' => 'clock', 'title' => 'Riwayat dokumen', 'desc' => 'Titip, lapor terjual, dan retur',
         'value' => $num($stats['documents']), 'caption' => 'Dokumen bulan ini', 'color' => 'text-slate-900 dark:text-slate-100'],
    ];
@endphp

<x-sales-layout title="Konsinyasi" :flash="false">
    <x-page-header label="TRANSAKSI" title="Konsinyasi" subtitle="Kelola barang titipan di outlet area Anda.">
        <x-slot:actions>
            <x-page-header-button :href="route('sales.consignments.titip.create')">Titip Barang</x-page-header-button>
        </x-slot:actions>
    </x-page-header>

    <x-page-overlap class="space-y-4">
        @include('master.users._flash')

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Nilai titipan di outlet</p>
                <p class="mt-1 break-words text-xl font-bold tabular-nums text-slate-900 sm:text-2xl dark:text-slate-100">{{ ConsignmentDocument::rupiah($stats['value']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $num($stats['units']) }} unit di {{ $num($stats['outlets']) }} outlet</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Piutang konsinyasi</p>
                <p class="mt-1 break-words text-xl font-bold tabular-nums text-amber-700 sm:text-2xl dark:text-amber-400">{{ ConsignmentDocument::rupiah($stats['outstanding']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Sisa tagihan semua outlet</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Pembayaran bulan ini</p>
                <p class="mt-1 break-words text-xl font-bold tabular-nums text-emerald-700 sm:text-2xl dark:text-emerald-400">{{ ConsignmentDocument::rupiah($stats['paidThisMonth']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tervalidasi</p>
            </div>
            <div class="{{ $card }} p-5">
                <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Menunggu validasi</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-amber-700 dark:text-amber-400">{{ $num($stats['pending']) }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dokumen &amp; pembayaran</p>
            </div>
        </div>

        <nav aria-label="Menu konsinyasi" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($nav as $item)
                <a href="{{ $item['url'] }}" class="{{ $navCard }}">
                    <span class="flex items-center gap-2 text-base font-semibold text-slate-900 dark:text-slate-100">
                        <x-icon :name="$item['icon']" class="h-5 w-5 text-blue-700 dark:text-blue-400" />
                        {{ $item['title'] }}
                    </span>
                    <span class="mt-2 block text-xs text-slate-500 dark:text-slate-400">{{ $item['desc'] }}</span>
                    <span class="mt-3 block text-3xl font-bold tabular-nums {{ $item['color'] }}">{{ $item['value'] }}</span>
                    <span class="mt-1 block text-sm text-slate-600 dark:text-slate-400">{{ $item['caption'] }}</span>
                </a>
            @endforeach
        </nav>
    </x-page-overlap>
</x-sales-layout>
