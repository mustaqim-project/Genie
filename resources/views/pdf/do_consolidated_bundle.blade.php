<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bundel Dokumen DO - {{ $shipment->project_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9.5pt; color: #1e293b; }
        .cover { border: 2px solid #0284c7; padding: 14px; border-radius: 6px; margin-bottom: 14px; }
        .cover h1 { margin: 0; font-size: 14pt; color: #0284c7; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 8px; font-size: 9pt; text-align: left; }
        th { background: #f1f5f9; width: 30%; }
        .doc-block { page-break-before: always; border-top: 2px solid #cbd5e1; padding-top: 10px; }
        .doc-img { max-width: 100%; max-height: 210mm; margin-top: 8px; border: 1px solid #e2e8f0; }
        .pdf-extract { background: #f8fafc; border: 1px solid #cbd5e1; padding: 10px; font-family: monospace; font-size: 8pt; white-space: pre-wrap; word-break: break-word; }
    </style>
</head>
<body>
    @php($company = \App\Support\CompanyProfile::get())
    <div class="cover">
        <h1>BUNDEL LENGKAP DOKUMEN DELIVERY ORDER (DO)</h1>
        <p>{{ $company['name'] }} &bull; Dicetak pada {{ now()->format('d M Y H:i') }} WIB</p>
    </div>

    <table>
        <tr><th>No. Proyek GENIE</th><td><strong>{{ $shipment->project_no }}</strong></td></tr>
        <tr><th>Consignee / Client</th><td>{{ $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? '-' }}</td></tr>
        <tr><th>Maskapai Pelayaran</th><td>{{ $shipment->shippingVendor?->name ?? '-' }}</td></tr>
        <tr><th>No. B/L &amp; Kontainer</th><td>{{ $shipment->nomor_bl_awb ?? '-' }} • {{ $shipment->nomor_kontainer ?? '-' }}</td></tr>
        <tr><th>Nomor &amp; Status DO</th><td><strong>{{ $shipment->nomor_do ?? '-' }}</strong> ({{ $shipment->status_do ?? 'DRAFT' }}) • Exp: {{ $shipment->do_expired_at?->format('d/m/Y') ?? '-' }}</td></tr>
        <tr><th>ETA Kedatangan</th><td>{{ $shipment->eta_date?->format('d/m/Y H:i') ?? '-' }}</td></tr>
        <tr><th>Total Lampiran DO</th><td>{{ count($bundleItems) }} Dokumen Terintegrasi</td></tr>
    </table>

    @foreach($bundleItems as $idx => $item)
        <div class="doc-block">
            <h3 style="margin:0 0 4px;">Lampiran #{{ $idx + 1 }}: {{ $item['title'] }}</h3>
            <div style="font-size:8.5pt; color:#64748b; margin-bottom:8px;">
                Nama Berkas: {{ $item['filename'] }} • Diunggah: {{ $item['uploaded_at'] }}
            </div>
            @if($item['kind'] === 'image' && !empty($item['data_uri']))
                <img src="{{ $item['data_uri'] }}" alt="{{ $item['title'] }}" class="doc-img">
            @elseif($item['kind'] === 'pdf' && !empty($item['extracted_text']))
                <div class="pdf-extract">{{ $item['extracted_text'] }}</div>
            @else
                <div class="pdf-extract">Berkas terlampir pada arsip digital ({{ $item['filename'] }}).</div>
            @endif
        </div>
    @endforeach
</body>
</html>
