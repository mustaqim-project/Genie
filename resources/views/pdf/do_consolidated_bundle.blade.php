<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bundel Dokumen DO - {{ $shipment->project_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9.5pt; color: #0f172a; line-height: 1.4; margin: 0; padding: 0; background: #ffffff; }
        .cover { border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        .cover h1 { margin: 0; font-size: 13.5pt; color: #0f172a; text-transform: uppercase; }
        .cover p { margin: 4px 0 0; font-size: 8.5pt; color: #475569; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 9pt; text-align: left; vertical-align: top; }
        th { background: #f8fafc; width: 30%; color: #334155; font-weight: bold; }
        .doc-block { page-break-before: always; border-top: 2px solid #0f172a; padding-top: 10px; }
        .doc-img { max-width: 100%; max-height: 210mm; margin-top: 8px; border: 1px solid #cbd5e1; }
        .pdf-extract { background: #f8fafc; border: 1px solid #cbd5e1; padding: 10px; font-family: 'Courier New', Courier, monospace; font-size: 8.5pt; white-space: pre-wrap; word-break: break-word; color: #1e293b; }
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
        <tr><th>Consignee / Klien</th><td>{{ $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? '-' }}</td></tr>
        <tr><th>Maskapai Pelayaran</th><td>{{ $shipment->shippingVendor?->name ?? '-' }}</td></tr>
        <tr><th>No. B/L &amp; Kontainer</th><td>{{ $shipment->nomor_bl_awb ?? '-' }} &bull; {{ $shipment->nomor_kontainer ?? '-' }}</td></tr>
        <tr><th>Nomor &amp; Status DO</th><td><strong>{{ $shipment->nomor_do ?? '-' }}</strong> ({{ $shipment->status_do ?? 'DRAFT' }}) &bull; Berlaku s/d: {{ $shipment->do_expired_at?->format('d/m/Y') ?? '-' }}</td></tr>
        <tr><th>ETA Kedatangan</th><td>{{ $shipment->eta_date?->format('d/m/Y H:i') ?? '-' }}</td></tr>
        <tr><th>Total Lampiran DO</th><td>{{ count($bundleItems) }} Dokumen Terintegrasi</td></tr>
    </table>

    @foreach($bundleItems as $idx => $item)
        <div class="doc-block">
            <h3 style="margin:0 0 4px; font-size: 11pt; color: #0f172a;">Lampiran #{{ $idx + 1 }}: {{ $item['title'] }}</h3>
            <div style="font-size:8.5pt; color:#475569; margin-bottom:8px;">
                Nama Berkas: {{ $item['filename'] }} &bull; Diunggah: {{ $item['uploaded_at'] }}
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
