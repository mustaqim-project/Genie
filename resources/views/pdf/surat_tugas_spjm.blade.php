<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Tugas SPJM &amp; Pemeriksaan Fisik — {{ $shipment->project_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #1e293b; line-height: 1.45; }
        .hdr { border-bottom: 3px double #991b1b; padding-bottom: 10px; margin-bottom: 16px; }
        .hdr h1 { margin: 0; font-size: 14pt; color: #0f172a; }
        .hdr p { margin: 2px 0 0; font-size: 8.5pt; color: #475569; }
        .badge { display: inline-block; padding: 3px 8px; background: #fee2e2; color: #991b1b; font-weight: bold; font-size: 8.5pt; border-radius: 4px; margin-top: 4px; }
        .title { text-align: center; margin: 14px 0; }
        .title h2 { margin: 0; font-size: 12pt; text-decoration: underline; color: #991b1b; }
        .title .no { font-size: 9.5pt; color: #334155; font-family: monospace; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; margin: 12px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; font-size: 9.5pt; }
        th { background: #fef2f2; width: 34%; font-weight: bold; }
    </style>
</head>
<body>
    <div class="hdr">
        <h1>PT AGUNG TRANS SOLUSINDO</h1>
        <p>International Freight Forwarder &amp; Customs Brokerage (PPJK) • Tanjung Priok, Jakarta Utara</p>
        <span class="badge">MANDATORI SPJM — JALUR MERAH / PEMERIKSAAN FISIK</span>
    </div>

    <div class="title">
        <h2>SURAT TUGAS PENDAMPINGAN SPJM &amp; BEHANDLE</h2>
        <div class="no">Nomor: ST-SPJM/{{ date('Ym') }}/{{ strtoupper(substr($shipment->id, 0, 6)) }}</div>
    </div>

    <p>Dengan ini menugaskan Petugas Lapangan / Pemeriksa PPJK untuk mendampingi Pemeriksaan Fisik Barang (Behandle) sesuai Surat Pemberitahuan Jalur Merah (SPJM):</p>
    <table>
        <tr><th>No. Proyek / AJU</th><td><strong>{{ $shipment->project_no }}</strong> • AJU: {{ $shipment->ceisaDocument?->nomor_aju ?? '-' }}</td></tr>
        <tr><th>Importir / Consignee</th><td>{{ $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? '-' }}</td></tr>
        <tr><th>Nomor Tiket SPJM</th><td><strong>{{ $shipment->spjm_ticket ?? ($shipment->customs_channel ?: 'SPJM-AKTIF') }}</strong></td></tr>
        <tr><th>Jadwal Pemeriksaan</th><td>{{ $shipment->inspection_scheduled_at?->format('d/m/Y H:i') ?? 'Sesuai penjadwalan TPS / Bea Cukai' }}</td></tr>
        <tr><th>Lokasi TPS / Tempat Penimbunan</th><td>{{ $shipment->tps_location ?? $shipment->pelabuhan_bongkar ?? '-' }}</td></tr>
        <tr><th>No. B/L &amp; Kontainer</th><td>{{ $shipment->nomor_bl_awb ?? '-' }} • {{ $shipment->nomor_kontainer ?? '-' }}</td></tr>
        <tr><th>Pelaksana Lapangan</th><td>{{ $assigneeName ?? 'Petugas Lapangan & Traffic PT Agung Trans Solusindo' }}</td></tr>
    </table>

    <p><strong>Instruksi Wajib:</strong> Petugas wajib mendokumentasikan foto pemeriksaan kontainer, mencatat nomor segel lama &amp; segel baru setelah selesai behandle, dan mengunggah Berita Acara ke GENIE ERP.</p>

    <div style="margin-top:32px; text-align:right;">
        <p>Jakarta, {{ now()->format('d F Y') }}<br>Manager Operasional &amp; Kepabeanan,</p>
        <br><br><br>
        <p><strong>PT Agung Trans Solusindo</strong></p>
    </div>
</body>
</html>
