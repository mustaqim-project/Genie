@php($company = \App\Support\CompanyProfile::get())
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Tugas SPJM &amp; Pemeriksaan Fisik - {{ $shipment->project_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 15mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9.5pt; color: #1e293b; line-height: 1.45; margin: 0; background: {{ !empty($isPdf) ? '#ffffff' : '#f1f5f9' }}; }
        .page-container { {{ !empty($isPdf) ? 'width: 100%;' : 'max-width: 210mm; min-height: 297mm; margin: 18px auto; background: #ffffff; padding: 15mm; box-shadow: 0 6px 24px rgba(15,23,42,0.08); border-radius: 6px; box-sizing: border-box;' }} }
        .no-print { font-family: system-ui, -apple-system, sans-serif; }
        .hdr { border-bottom: 3px double #991b1b; padding-bottom: 10px; margin-bottom: 16px; }
        .hdr h1 { margin: 0; font-size: 14pt; color: #0f172a; text-transform: uppercase; }
        .hdr p { margin: 2px 0 0; font-size: 8.5pt; color: #475569; }
        .badge { display: inline-block; padding: 3px 8px; background: #fee2e2; color: #991b1b; font-weight: bold; font-size: 8.5pt; border-radius: 4px; margin-top: 5px; }
        .title { text-align: center; margin: 14px 0; }
        .title h2 { margin: 0; font-size: 12pt; text-decoration: underline; color: #991b1b; }
        .title .no { font-size: 9.5pt; color: #334155; font-family: monospace; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; margin: 12px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; font-size: 9pt; vertical-align: top; }
        th { background: #fef2f2; width: 34%; font-weight: bold; color: #7f1d1d; }
        .sign-table { width: 100%; margin-top: 28px; border: none; }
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
            <a href="{{ route('core.do.index') }}" style="background: rgba(255,255,255,0.1); color: #e2e8f0; text-decoration: none; padding: 6px 12px; border-radius: 6px; font-size: 11px; font-weight: 600;">&larr; Kembali ke Modul DO</a>
            <span style="font-size: 12px; font-weight: 700;">Surat Tugas SPJM: {{ $shipment->project_no }}</span>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('pdf.surat-tugas-spjm', $shipment->id) }}?download=1{{ !empty($assigneeName) ? '&assignee=' . urlencode($assigneeName) : '' }}" style="background: #10b981; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700;">Download PDF</a>
            <button type="button" onclick="window.print()" style="background: #dc2626; color: #fff; border: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer;">Cetak</button>
        </div>
    </div>
    @endif

    <div class="page-container">
        <div class="hdr">
            <h1>{{ $company['name'] }}</h1>
            <p>International Freight Forwarder &amp; Customs Brokerage (PPJK) &bull; {{ $company['address'] }} &bull; Telp: {{ $company['phone'] }} &bull; NPWP: {{ $company['npwp'] }}</p>
            <span class="badge">MANDATORI SPJM - JALUR MERAH / PEMERIKSAAN FISIK</span>
        </div>

        <div class="title">
            <h2>SURAT TUGAS PENDAMPINGAN SPJM &amp; BEHANDLE</h2>
            <div class="no">Nomor: ST-SPJM/{{ date('Ym') }}/{{ strtoupper(substr($shipment->id, 0, 6)) }}</div>
        </div>

        <p>Dengan ini menugaskan Petugas Lapangan / Pemeriksa PPJK untuk mendampingi Pemeriksaan Fisik Barang (Behandle) sesuai Surat Pemberitahuan Jalur Merah (SPJM):</p>
        <table>
            <tr><th>No. Proyek / AJU</th><td><strong>{{ $shipment->project_no }}</strong> &bull; AJU: {{ $shipment->ceisaDocument?->nomor_aju ?? '-' }}</td></tr>
            <tr><th>Importir / Consignee</th><td>{{ $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? '-' }}</td></tr>
            <tr><th>Nomor Tiket SPJM</th><td><strong>{{ $shipment->spjm_ticket ?? ($shipment->customs_channel ?: 'SPJM-AKTIF') }}</strong></td></tr>
            <tr><th>Jadwal Pemeriksaan</th><td>{{ $shipment->inspection_scheduled_at?->format('d/m/Y H:i') ?? 'Sesuai penjadwalan TPS / Bea Cukai' }}</td></tr>
            <tr><th>Lokasi TPS / Tempat Penimbunan</th><td>{{ $shipment->tps_location ?? $shipment->pelabuhan_bongkar ?? '-' }}</td></tr>
            <tr><th>No. B/L &amp; Kontainer</th><td>{{ $shipment->nomor_bl_awb ?? '-' }} &bull; {{ $shipment->nomor_kontainer ?? '-' }}</td></tr>
            <tr><th>Pelaksana Lapangan</th><td>{{ $assigneeName ?? 'Petugas Lapangan &amp; Traffic ' . $company['name'] }}</td></tr>
        </table>

        <p><strong>Instruksi Wajib:</strong> Petugas wajib mendokumentasikan foto pemeriksaan kontainer, mencatat nomor segel lama &amp; segel baru setelah selesai behandle, dan mengunggah Berita Acara ke GENIE ERP.</p>

        <table class="sign-table">
            <tr>
                <td>
                    <p>Diterima oleh Pelaksana Lapangan,</p>
                    <br><br><br>
                    <p><strong>( {{ $assigneeName ?: '......................................' }} )</strong></p>
                </td>
                <td style="text-align:right;">
                    <p>Jakarta, {{ now()->translatedFormat('d F Y') }}<br>Manager Operasional &amp; Kepabeanan,</p>
                    <br><br><br>
                    <p><strong>{{ $company['name'] }}</strong></p>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
