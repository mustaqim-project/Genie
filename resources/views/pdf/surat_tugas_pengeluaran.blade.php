@php
    $company = \App\Support\CompanyProfile::get();
    $shp = $surat->shipment;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Tugas Pengeluaran Barang - {{ $surat->surat_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 15mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9.5pt; color: #1e293b; margin: 0; line-height: 1.45; background: {{ !empty($isPdf) ? '#ffffff' : '#f1f5f9' }}; }
        .page-container { {{ !empty($isPdf) ? 'width: 100%;' : 'max-width: 210mm; min-height: 297mm; margin: 18px auto; background: #ffffff; padding: 15mm; box-shadow: 0 6px 24px rgba(15,23,42,0.08); border-radius: 6px; box-sizing: border-box;' }} }
        .no-print { font-family: system-ui, -apple-system, sans-serif; }
        .hdr { border-bottom: 3px double #0284c7; padding-bottom: 10px; margin-bottom: 14px; }
        .hdr h1 { margin: 0; font-size: 14pt; color: #0f172a; text-transform: uppercase; }
        .hdr p { margin: 2px 0 0; font-size: 8.5pt; color: #475569; }
        .title { text-align: center; margin: 12px 0 14px; }
        .title h2 { margin: 0; font-size: 12pt; text-decoration: underline; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; font-size: 9pt; vertical-align: top; }
        th { background: #f8fafc; width: 34%; color: #334155; }
        .section-lbl { font-size: 9pt; font-weight: bold; text-transform: uppercase; color: #0369a1; margin: 14px 0 4px; letter-spacing: 0.4px; }
        .sign-table { width: 100%; margin-top: 26px; border: none; }
        .sign-table td { border: none; width: 50%; padding: 0; vertical-align: top; }
        @media print {
            body { background: #ffffff; }
            .page-container { margin: 0; padding: 0; box-shadow: none; border-radius: 0; max-width: 100%; min-height: auto; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    @if(empty($isPdf))
    <div class="no-print" style="position: sticky; top: 0; z-index: 50; background: #0f172a; color: #fff; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; border-bottom: 1px solid #1e293b;">
        <div style="display: flex; align-items: center; gap: 12px;">
            <a href="{{ route('core.traffic.ops') }}" style="background: rgba(255,255,255,0.1); color: #e2e8f0; text-decoration: none; padding: 6px 12px; border-radius: 6px; font-size: 11px; font-weight: 600;">&larr; Kembali ke Traffic Ops</a>
            <span style="font-size: 12px; font-weight: 700;">Surat Tugas Pengeluaran Barang: {{ $surat->surat_no }}</span>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('core.traffic.ops.surat-tugas.print', ['suratId' => $surat->id, 'download' => 1]) }}" style="background: #10b981; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700;">Download PDF</a>
            <button type="button" onclick="window.print()" style="background: #0284c7; color: #fff; border: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer;">Cetak</button>
        </div>
    </div>
    @endif

    <div class="page-container">
        <div class="hdr">
            <h1>{{ $company['name'] }}</h1>
            <p>International Freight Forwarder &amp; Customs Brokerage (PPJK) &bull; {{ $company['address'] }} &bull; Telp: {{ $company['phone'] }} &bull; NPWP: {{ $company['npwp'] }}</p>
        </div>
        <div class="title">
            <h2>SURAT TUGAS PENGELUARAN BARANG (GATE OUT)</h2>
            <div style="font-family:monospace;font-size:9pt;margin-top:4px;">No: {{ $surat->surat_no }}</div>
        </div>

        <div class="section-lbl">1. Rincian Kargo &amp; Dokumen Kepabeanan</div>
        <table>
            <tr><th>No. Proyek GENIE</th><td><strong>{{ $shp?->project_no ?? '-' }}</strong></td></tr>
            <tr><th>Consignee / Client</th><td>{{ $surat->client_name ?? ($shp?->client?->name ?? '-') }}</td></tr>
            <tr><th>No. B/L &amp; Nomor AJU</th><td>{{ $surat->bl_number ?? ($shp?->nomor_bl_awb ?? '-') }} &bull; AJU: {{ $surat->aju_number ?? '-' }}</td></tr>
            <tr><th>No. Kontainer</th><td style="font-family:monospace;font-weight:bold;">{{ $surat->container_no ?? ($shp?->nomor_kontainer ?? '-') }}</td></tr>
            <tr><th>Moda &amp; Sarana Angkut</th><td>{{ $surat->transport_mode === 'AIR' ? 'Udara (Air Freight)' : 'Laut (Sea Freight)' }} - {{ $surat->vessel_flight_name ?? ($shp?->nama_kapal ?? '-') }}</td></tr>
            <tr><th>Skema Muatan</th><td><strong>{{ $surat->cargo_type }}</strong> &bull; Tonase: {{ number_format((float) ($surat->tonnage_kg ?? 0), 2) }} Kg &bull; Kubikasi: {{ number_format((float) ($surat->volume_cbm ?? 0), 2) }} CBM</td></tr>
            <tr><th>Gudang Muat / Tujuan TPS</th><td>{{ $surat->warehouse_name ?? ($shp?->tps_location ?? '-') }}</td></tr>
            <tr><th>Instruksi / Catatan</th><td>{{ $surat->notes ?? 'Pengeluaran barang sesuai SPPB resmi.' }}</td></tr>
        </table>

        <div class="section-lbl">2. Penugasan Armada Trucking &amp; Kontak Pengemudi</div>
        <table>
            <tr><th>Vendor Trucking / Ekspedisi</th><td>{{ $shp?->trucking_vendor_name ?: '-' }}</td></tr>
            <tr><th>No. Polisi Truk Trailer</th><td style="font-family:monospace;font-weight:bold;color:#0369a1;">{{ $shp?->truck_plate_number ?: '-' }}</td></tr>
            <tr><th>Nama Pengemudi / Supir</th><td><strong>{{ $shp?->driver_name ?: '-' }}</strong></td></tr>
            <tr><th>Nomor HP / WhatsApp Supir</th><td style="font-family:monospace;font-weight:bold;">{{ $shp?->driver_phone ?: '-' }}</td></tr>
            <tr><th>No. Surat Jalan Ekspedisi</th><td style="font-family:monospace;">{{ $shp?->surat_jalan_number ?: '-' }}</td></tr>
        </table>

        <table class="sign-table">
            <tr>
                <td>
                    <p>Diterima oleh Pelaksana / Supir,</p>
                    <br><br><br>
                    <p><strong>( {{ $shp?->driver_name ?: '......................................' }} )</strong><br>
                    <span style="font-size:8pt;color:#64748b;font-family:monospace;">HP: {{ $shp?->driver_phone ?: '-' }}</span></p>
                </td>
                <td style="text-align:right;">
                    <p>Jakarta, {{ now()->translatedFormat('d F Y') }}<br>Kepala Operasional Traffic,</p>
                    <br><br><br>
                    <p><strong>{{ $company['name'] }}</strong></p>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
