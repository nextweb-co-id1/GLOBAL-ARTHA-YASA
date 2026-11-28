{{--
    Take Order & Titip/Konsinyasi di kunjungan berjalan (Sales): dokumen yang sudah dibuat dari kunjungan ini
    ("Order: SO-... · Rp...", "Titip/Lapor terjual/Retur: KS?-... · Rp...", "Pembayaran: KSP-... · Rp...";
    yang dibatalkan tidak ditampilkan) dan tombol aksinya.
    Tombol & link hanya tampil bila route-nya sudah terdaftar (modul Order & Konsinyasi Sales dibuat terpisah):
    sales.visits.take-order, sales.visits.consignment ({visit}), sales.orders.show, sales.consignments.documents.show,
    sales.consignments.payments.show.
    Variabel: $visit (berjalan, dengan relasi orders, consignmentDocuments, consignmentPayments).
--}}
@php
    use App\Enums\ConsignmentStatus;
    use App\Enums\OrderStatus;
    use App\Models\ConsignmentDocument;
    use App\Models\Order;
    use Illuminate\Support\Facades\Route;

    $visitOrders = $visit->relationLoaded('orders')
        ? $visit->orders->reject(fn ($o) => $o->status === OrderStatus::Dibatalkan)->sortBy('id') : collect();
    $visitDocs = $visit->relationLoaded('consignmentDocuments')
        ? $visit->consignmentDocuments->reject(fn ($d) => $d->status === ConsignmentStatus::Dibatalkan)->sortBy('id') : collect();
    $visitPayments = $visit->relationLoaded('consignmentPayments')
        ? $visit->consignmentPayments->reject(fn ($p) => $p->status === ConsignmentStatus::Dibatalkan)->sortBy('id') : collect();

    $hasTakeOrder = Route::has('sales.visits.take-order');
    $hasConsignment = Route::has('sales.visits.consignment');
    $orderShow = Route::has('sales.orders.show');
    $docShow = Route::has('sales.consignments.documents.show');
    $paymentShow = Route::has('sales.consignments.payments.show');

    $btnOutline = 'inline-flex h-12 w-full items-center justify-center gap-2 rounded-lg border border-blue-800 bg-white px-5 text-base font-semibold text-blue-800 hover:bg-blue-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 focus-visible:ring-offset-2 sm:w-auto dark:border-blue-500 dark:bg-slate-900 dark:text-blue-400 dark:hover:bg-slate-800 dark:focus-visible:ring-blue-500 dark:focus-visible:ring-offset-slate-900';
    $link = 'rounded font-semibold text-blue-700 hover:text-blue-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-700 dark:text-blue-400 dark:hover:text-blue-300 dark:focus-visible:ring-blue-500';
@endphp

<div class="space-y-2" data-testid="visit-orders">
    @foreach ($visitOrders as $o)
        <p class="text-sm text-slate-700 dark:text-slate-300">
            Order:
            @if ($orderShow && $o->created_by === auth()->id())
                <a href="{{ route('sales.orders.show', $o->id) }}" class="{{ $link }} tabular-nums">{{ $o->number }}</a>
            @else
                <span class="tabular-nums">{{ $o->number }}</span>
            @endif
            · <span class="font-semibold tabular-nums">{{ Order::rupiah($o->total) }}</span>
            <span class="text-xs font-bold {{ $o->status->textClass() }}">{{ $o->status->label() }}</span>
        </p>
    @endforeach
    @foreach ($visitDocs as $d)
        <p class="text-sm text-slate-700 dark:text-slate-300">
            {{ $d->type->label() }}:
            @if ($docShow && $d->created_by === auth()->id())
                <a href="{{ route('sales.consignments.documents.show', $d->id) }}" class="{{ $link }} tabular-nums">{{ $d->number }}</a>
            @else
                <span class="tabular-nums">{{ $d->number }}</span>
            @endif
            · <span class="font-semibold tabular-nums">{{ ConsignmentDocument::rupiah($d->total) }}</span>
            <span class="text-xs font-bold {{ $d->status->textClass() }}">{{ $d->status->label() }}</span>
        </p>
    @endforeach
    @foreach ($visitPayments as $p)
        <p class="text-sm text-slate-700 dark:text-slate-300">
            Pembayaran:
            @if ($paymentShow && $p->created_by === auth()->id())
                <a href="{{ route('sales.consignments.payments.show', $p->id) }}" class="{{ $link }} tabular-nums">{{ $p->number }}</a>
            @else
                <span class="tabular-nums">{{ $p->number }}</span>
            @endif
            · <span class="font-semibold tabular-nums">{{ ConsignmentDocument::rupiah($p->amount) }}</span>
            <span class="text-xs font-bold {{ $p->status->textClass() }}">{{ $p->status->label() }}</span>
        </p>
    @endforeach

    @if ($hasTakeOrder || $hasConsignment)
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            @if ($hasTakeOrder)
                <a href="{{ route('sales.visits.take-order', $visit) }}" class="{{ $btnOutline }}">
                    <x-icon name="shopping-cart" />
                    {{ $visitOrders->isEmpty() ? 'Take Order' : 'Take Order lagi' }}
                </a>
            @endif
            @if ($hasConsignment)
                <a href="{{ route('sales.visits.consignment', $visit) }}" class="{{ $btnOutline }}">
                    <x-icon name="archive-box-arrow-down" />
                    Titip / Konsinyasi
                </a>
            @endif
        </div>
    @elseif ($visitOrders->isEmpty() && $visitDocs->isEmpty() && $visitPayments->isEmpty())
        <p class="text-sm text-slate-500 dark:text-slate-400">Belum ada order atau titip dari kunjungan ini.</p>
    @endif
</div>
