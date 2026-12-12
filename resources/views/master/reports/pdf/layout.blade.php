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
        .small { font-size: 7pt; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $title }}</h1>
        <div class="info">
            @yield('info')
            <div class="info-row"><strong>Dicetak:</strong> {{ now()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
        </div>
    </div>

    @yield('content')

    <div class="footer">
        <div>Dokumen ini digenerate otomatis oleh sistem ERP Global Artha Yasa</div>
        <div>Halaman 1 dari 1</div>
    </div>
</body>
</html>
