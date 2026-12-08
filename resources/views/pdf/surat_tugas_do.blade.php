<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Tugas Pengambilan DO — {{ $shipment->project_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #1e293b; line-height: 1.45; }
        .hdr { border-bottom: 3px double #0f172a; padding-bottom: 10px; margin-bottom: 16px; }
        .hdr h1 { margin: 0; font-size: 14pt; color: #0f172a; }
        .hdr p { margin: 2px 0 0; font-size: 8.5pt; color: #475569; }
        .title { text-align: center; margin: 14px 0; }
        .title h2 { margin: 0; font-size: 12.5pt; text-decoration: underline; }
        .title .no { font-size: 9.5pt; color: #334155; font-family: monospace; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; margin: 12px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; font-size: 9.5pt; }
        th { background: #f1f5f9; width: 32%; font-weight: bold; }
        .sign-box { margin-top: 28px; width: 100%; }
        .sign-col { width: 48%; display: inline-block; vertical-align: top; }
    </style>
</head>
<body>
    @php($company = \App\Support\CompanyProfile::get())
    <div class="hdr">
        <h1>{{ $company['name'] }}</h1>
        <p>International Freight Forwarder &amp; Customs Brokerage (PPJK) • {{ $company['address'] }} • NPWP: {{ $company['npwp'] }}</p>
    </div>

    <div class="title">
        <h2>SURAT TUGAS PENGAMBILAN DELIVERY ORDER (DO)</h2>
        <div class="no">Nomor: ST-DO/{{ date('Ym') }}/{{ strtoupper(substr($shipment->id, 0, 6)) }}</div>
    </div>

    <p>Yang bertanda tangan di bawah ini menugaskan kepada Petugas Operasional / Messenger:</p>
    <table>
        <tr><th>Nama Petugas</th><td>{{ $assigneeName ?? ($shipment->driver_name ?: 'Petugas Operasional DO PT Agung Trans Solusindo') }}</td></tr>
        <tr><th>Jabatan / Divisi</th><td>Operational / Shipping Line Desk</td></tr>
        <tr><th>Tujuan Agen Pelayaran</th><td>{{ $shipment->shippingVendor?->name ?? 'Agen Pelayaran Terkait' }}</td></tr>
    </table>

    <p>Untuk melakukan pengurusan penebusan dan pengambilan berkas resmi <strong>Delivery Order (DO)</strong> atas pengapalan sebagai berikut:</p>
    <table>
        <tr><th>No. Proyek GENIE</th><td><strong>{{ $shipment->project_no }}</strong></td></tr>
        <tr><th>Consignee / Klien</th><td>{{ $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? '-' }}</td></tr>
        <tr><th>No. Bill of Lading (B/L)</th><td><strong>{{ $shipment->nomor_bl_awb ?? '-' }}</strong></td></tr>
        <tr><th>Nama Kapal / Voyage</th><td>{{ $shipment->nama_kapal ?? '-' }} / Voy. {{ $shipment->voyage_no ?? '-' }}</td></tr>
        <tr><th>No. Kontainer</th><td>{{ $shipment->nomor_kontainer ?? ($shipment->total_kontainer . ' Unit') }}</td></tr>
        <tr><th>ETA / Pelabuhan</th><td>{{ $shipment->eta_date?->format('d/m/Y') ?? '-' }} • {{ $shipment->pelabuhan_bongkar ?? 'Tanjung Priok' }}</td></tr>
    </table>

    <p>Demikian Surat Tugas ini diterbitkan untuk dipergunakan sebagaimana mestinya. Segala dokumen asli hasil pengambilan harap segera diarsipkan ke sistem GENIE.</p>

    <div class="sign-box">
        <div class="sign-col">
            <p>Diterima oleh Pelaksana,</p>
            <br><br><br>
            <p><strong>( ...................................... )</strong></p>
        </div>
        <div class="sign-col" style="text-align:right;">
            <p>Jakarta, {{ now()->format('d F Y') }}<br>Kepala Divisi DO &amp; Operasional,</p>
            <br><br><br>
            <p><strong>PT Agung Trans Solusindo</strong></p>
        </div>
    </div>
</body>
</html>
