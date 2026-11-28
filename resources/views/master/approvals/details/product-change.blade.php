{{-- Detail pengajuan perubahan data SKU (dari Logistik). $subject = ProductChangeRequest, $detail: rows. --}}
@php
    use App\Models\ProductChangeRequest;

    $product = $subject->product;
    $th = 'px-3 py-3 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
    $show = fn (string $field, ?string $v) => ProductChangeRequest::display($field, $v);
@endphp

<section aria-labelledby="detail-product" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-product" class="{{ $cardTitle }}">Produk</h2>
    </div>
    <dl class="{{ $dl }}">
        <div><dt class="{{ $dt }}">SKU</dt><dd class="{{ $dd }}">{{ $product?->sku ?? '-' }}</dd></div>
        <div>
            <dt class="{{ $dt }}">Nama</dt>
            <dd class="{{ $dd }}">
                @if ($product && ! $product->trashed())
                    <a href="{{ route('master.products.show', $product) }}" class="rounded font-semibold text-blue-700 hover:underline dark:text-blue-400">{{ $product->name }}</a>
                @else
                    {{ $product?->name ?? '-' }} <span class="font-normal {{ $muted }}">(dihapus)</span>
                @endif
            </dd>
        </div>
        <div class="sm:col-span-2"><dt class="{{ $dt }}">Alasan</dt><dd class="{{ $dd }} whitespace-pre-line font-normal">{{ $subject->reason }}</dd></div>
    </dl>
</section>

<section aria-labelledby="detail-changes" class="{{ $card }}">
    <div class="{{ $cardHeader }}">
        <h2 id="detail-changes" class="{{ $cardTitle }}">Data yang diubah</h2>
        <p class="mt-0.5 text-sm {{ $muted }}">{{ count($detail['rows']) }} data diubah.</p>
    </div>
    <table class="w-full table-fixed text-left text-sm" data-testid="product-changes-table">
        <thead>
            <tr class="border-b border-slate-200 dark:border-slate-800">
                <th scope="col" class="{{ $th }} w-1/3 pl-5">Data</th>
                <th scope="col" class="{{ $th }}">Saat ini</th>
                <th scope="col" class="{{ $th }} pr-5">Diajukan</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            @foreach ($detail['rows'] as $row)
                <tr class="align-top">
                    <th scope="row" class="py-3 pl-5 pr-3 font-medium text-slate-700 dark:text-slate-300">{{ $row['label'] }}</th>
                    <td class="break-words px-3 py-3 text-slate-700 dark:text-slate-300">
                        {{ $show($row['field'], $row['current']) }}
                        @if ($subject->isPending() && $row['drifted'])
                            <span class="mt-1 block text-xs font-normal text-amber-700 dark:text-amber-400">Sudah berubah sejak diajukan</span>
                        @endif
                    </td>
                    <td class="break-words py-3 pl-3 pr-5 font-semibold text-slate-900 dark:text-slate-100">{{ $show($row['field'], $row['new']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
