<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Tugas Pengeluaran Barang — {{ $surat->surat_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #1e293b; }
        .hdr { border-bottom: 3px double #0284c7; padding-bottom: 10px; margin-bottom: 14px; }
        .hdr h1 { margin: 0; font-size: 14pt; color: #0f172a; }
        .hdr p { margin: 2px 0 0; font-size: 8.5pt; color: #475569; }
        .title { text-align: center; margin: 12px 0; }
        .title h2 { margin: 0; font-size: 12pt; text-decoration: underline; }
        table { width: 100%; border-collapse: collapse; margin: 12px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; font-size: 9.5pt; }
        th { background: #f1f5f9; width: 34%; }
    </style>
</head>
<body>
    <div class="hdr">
        <h1>PT AGUNG TRANS SOLUSINDO</h1>
        <p>International Freight Forwarder &amp; Customs Brokerage (PPJK) • Tanjung Priok, Jakarta Utara</p>
    </div>
    <div class="title">
        <h2>SURAT TUGAS PENGELUARAN BARANG (GATE OUT)</h2>
        <div style="font-family:monospace;font-size:9pt;margin-top:4px;">No: {{ $surat->surat_no }}</div>
    </div>
    <table>
        <tr><th>No. Proyek GENIE</th><td><strong>{{ $surat->shipment?->project_no ?? '-' }}</strong></td></tr>
        <tr><th>Consignee / Client</th><td>{{ $surat->client_name ?? '-' }}</td></tr>
        <tr><th>No. B/L &amp; Nomor AJU</th><td>{{ $surat->bl_number ?? '-' }} • AJU: {{ $surat->aju_number ?? '-' }}</td></tr>
        <tr><th>No. Kontainer</th><td>{{ $surat->container_no ?? '-' }}</td></tr>
        <tr><th>Moda &amp; Sarana Angkut</th><td>{{ $surat->transport_mode === 'AIR' ? 'Udara (Air Freight)' : 'Laut (Sea Freight)' }} — {{ $surat->vessel_flight_name ?? '-' }}</td></tr>
        <tr><th>Skema Muatan</th><td><strong>{{ $surat->cargo_type }}</strong> • Tonase: {{ number_format((float) ($surat->tonnage_kg ?? 0), 2) }} Kg • Kubikasi: {{ number_format((float) ($surat->volume_cbm ?? 0), 2) }} CBM</td></tr>
        <tr><th>Gudang Muat / Tujuan TPS</th><td>{{ $surat->warehouse_name ?? '-' }}</td></tr>
        <tr><th>Instruksi / Catatan</th><td>{{ $surat->notes ?? 'Pengeluaran barang sesuai SPPB resmi.' }}</td></tr>
    </table>
    <div style="margin-top:32px; text-align:right;">
        <p>Jakarta, {{ now()->format('d F Y') }}<br>Kepala Operasional Traffic,</p>
        <br><br><br>
        <p><strong>PT Agung Trans Solusindo</strong></p>
    </div>
</body>
</html>
