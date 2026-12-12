<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #333; }
        h1 { font-size: 16pt; margin-bottom: 10px; color: #1e40af; }
        .header { margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid #1e40af; }
        .info { font-size: 8pt; color: #666; margin-bottom: 15px; }
        .info-row { margin: 3px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 8pt; }
        th { background: #1e40af; color: white; padding: 6px 4px; text-align: left; font-weight: 600; }
        td { padding: 5px 4px; border-bottom: 1px solid #e5e7eb; }
        tr:hover td { background: #f9fafb; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .number { font-family: 'DejaVu Sans Mono', monospace; }
        .footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #e5e7eb; font-size: 7pt; color: #666; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $title }}</h1>
        <div class="info">
            <div class="info-row"><strong>Jenis:</strong> {{ $filters['kind'] === 'per_item' ? 'Per Item' : 'Per Order' }}</div>
            <div class="info-row"><strong>Periode:</strong> {{ $filters['label'] }}</div>
            <div class="info-row"><strong>Dicetak:</strong> {{ now()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
        </div>
    </div>

    @if($kind === 'per_order')
        <table>
            <thead>
                <tr>
                    <th style="width: 10%">Tanggal</th>
                    <th style="width: 10%">No. Order</th>
                    <th style="width: 15%">Outlet</th>
                    <th style="width: 10%">Area</th>
                    <th class="text-right" style="width: 8%">Item</th>
                    <th class="text-right" style="width: 10%">Subtotal</th>
                    <th style="width: 12%">Dibuat Oleh</th>
                    <th style="width: 10%">Status</th>
                    <th style="width: 15%">Catatan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($orders as $order)
                <tr>
                    <td class="number">{{ $order->order_date?->format('d/m/Y') }}</td>
                    <td class="number">{{ $order->number }}</td>
                    <td>{{ $order->outlet?->name ?? '-' }}</td>
                    <td>{{ $order->area?->name ?? '-' }}</td>
                    <td class="text-right number">{{ (int) $order->items_count }}</td>
                    <td class="text-right number">{{ number_format((int) $order->total, 0, ',', '.') }}</td>
                    <td>{{ $order->creator?->name ?? '-' }}</td>
                    <td>{{ $order->status_label }}</td>
                    <td style="font-size: 7pt;">{{ Str::limit($order->notes ?? '', 50) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <table>
            <thead>
                <tr>
                    <th style="width: 10%">Tanggal</th>
                    <th style="width: 10%">No. Order</th>
                    <th style="width: 15%">Outlet</th>
                    <th style="width: 8%">SKU</th>
                    <th style="width: 20%">Produk</th>
                    <th class="text-right" style="width: 8%">Qty</th>
                    <th class="text-right" style="width: 10%">Harga</th>
                    <th class="text-right" style="width: 10%">Subtotal</th>
                    <th style="width: 9%">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                <tr>
                    <td class="number">{{ $item->order?->order_date?->format('d/m/Y') }}</td>
                    <td class="number">{{ $item->order?->number }}</td>
                    <td>{{ $item->order?->outlet?->name ?? '-' }}</td>
                    <td class="number" style="font-size: 7pt;">{{ $item->product?->sku ?? '-' }}</td>
                    <td>{{ Str::limit($item->product?->name ?? '-', 25) }}</td>
                    <td class="text-right number">{{ (int) $item->quantity }}</td>
                    <td class="text-right number">{{ number_format((int) $item->unit_price, 0, ',', '.') }}</td>
                    <td class="text-right number">{{ number_format((int) $item->line_total, 0, ',', '.') }}</td>
                    <td style="font-size: 7pt;">{{ $item->order?->status_label }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        <div>Dokumen ini digenerate otomatis oleh sistem ERP Global Artha Yasa</div>
        <div>Halaman 1 dari 1</div>
    </div>
</body>
</html>
