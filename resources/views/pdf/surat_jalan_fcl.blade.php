<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Jalan Pengiriman Kontainer FCL - {{ $shipment->surat_jalan_number ?? $shipment->project_no }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10.5px; line-height: 1.4; color: #1e293b; margin: 0; background: {{ !empty($isPdf) ? '#ffffff' : '#f1f5f9' }}; }
        .page-container { {{ !empty($isPdf) ? 'width: 100%;' : 'max-width: 210mm; min-height: 297mm; margin: 18px auto; background: #ffffff; padding: 14mm; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;' }} }
        .no-print { font-family: system-ui, -apple-system, sans-serif; }
        .header-table { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 12px; }
        .company-name { font-size: 16px; font-weight: bold; color: #0f172a; letter-spacing: -0.2px; }
        .company-sub { font-size: 9px; color: #475569; line-height: 1.35; }
        .doc-title { text-align: right; }
        .doc-title h1 { margin: 0; font-size: 14px; color: #0f172a; text-transform: uppercase; }
        .doc-title .badge { display: inline-block; background: #f1f5f9; color: #0369a1; border: 1px solid #cbd5e1; padding: 2px 8px; border-radius: 4px; font-weight: bold; font-size: 9px; margin-top: 3px; }
        .meta-table { width: 100%; margin-bottom: 10px; border-collapse: collapse; }
        .meta-table td { vertical-align: top; font-size: 10.5px; }
        .info-card { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; }
        .info-card h4 { margin: 0 0 4px 0; font-size: 9.5px; text-transform: uppercase; color: #334155; letter-spacing: 0.3px; }
        .item-table { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 12px; }
        .item-table th { background: #0f172a; color: #ffffff; padding: 6px 8px; font-size: 9.5px; text-transform: uppercase; text-align: left; }
        .item-table td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 10px; vertical-align: top; }
        .item-table tr:nth-child(even) { background: #f8fafc; }
        .terms-box { background: #f8fafc; border: 1px solid #cbd5e1; border-left: 3px solid #0284c7; padding: 7px 10px; border-radius: 4px; font-size: 9px; color: #334155; margin-bottom: 10px; }
        .sign-table { width: 100%; margin-top: 18px; border-collapse: collapse; }
        .sign-table td { width: 25%; text-align: center; vertical-align: top; font-size: 9.5px; }
        .sign-box { border: 1px dashed #94a3b8; height: 58px; border-radius: 4px; margin: 5px 8px; }
        .footer-note { margin-top: 12px; font-size: 9px; color: #475569; border-top: 1px solid #cbd5e1; padding-top: 6px; }
        @media print {
            body { background: #ffffff; }
            .page-container { margin: 0; padding: 0; border: none; border-radius: 0; max-width: 100%; min-height: auto; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    @if(empty($isPdf))
    <div class="no-print" style="position: sticky; top: 0; z-index: 50; background: #0f172a; color: #fff; padding: 10px 20px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; border-bottom: 1px solid #1e293b;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <a href="{{ route('core.traffic.index') }}" style="background: #1e293b; border: 1px solid #334155; color: #e2e8f0; text-decoration: none; padding: 6px 12px; border-radius: 6px; font-size: 11px; font-weight: 600;">&larr; Kembali ke Traffic</a>
            <span style="font-size: 12px; font-weight: 700;">Surat Jalan: FCL</span>
            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=fcl" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #0284c7; color: #fff; font-weight: 700;">FCL</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=lcl" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">LCL / Air</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=inter_factory" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">Antar Pabrik</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=empty_depo" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">Empty Depo</a>
            </div>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=fcl&download=1" style="background: #059669; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700;">Download PDF</a>
            <button type="button" onclick="window.print()" style="background: #0284c7; color: #fff; border: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer;">Cetak</button>
        </div>
    </div>
    @endif

    <div class="page-container">
    <?php $company = \App\Support\CompanyProfile::get(); ?>
    <table class="header-table">
        <tr>
            <td style="width: 55%;">
                <div class="company-name">{{ $company['name'] }}</div>
                <div class="company-sub">
                    PPJK &amp; INTERNATIONAL FREIGHT FORWARDING<br>
                    {{ $company['address'] }}<br>
                    Telp: {{ $company['phone'] }} | Email: {{ $company['email'] }} | NPWP: {{ $company['npwp'] }}
                </div>
            </td>
            <td style="width: 45%;" class="doc-title">
                <h1>SURAT JALAN PENGELUARAN KONTAINER (FCL)</h1>
                <div class="badge">TEMPLATE 1: PELABUHAN &rarr; GUDANG KLIEN</div>
                <div style="font-size: 12px; font-weight: bold; margin-top: 5px; font-family: monospace;">
                    NO: {{ $shipment->surat_jalan_number ?: 'SJ-FCL-' . date('Ym') . '-' . substr($shipment->id, 0, 6) }}
                </div>
                <div style="font-size: 9.5px; color: #64748b;">Tanggal: {{ \Carbon\Carbon::parse($shipment->gate_out_at ?? $shipment->delivery_date ?? now())->translatedFormat('d F Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width: 49%;">
                <div class="info-card">
                    <h4>Penerima / Gudang Tujuan Pengiriman</h4>
                    <div style="font-size: 11.5px; font-weight: bold; color: #0f172a;">{{ $shipment->client->name ?? '-' }}</div>
                    <div>Alamat: {{ $shipment->destination_address ?? ($shipment->client->address ?? '-') }}</div>
                    <div>Kontak/PIC: {{ $shipment->client->pic_name ?? '-' }} ({{ $shipment->client->phone ?? '-' }})</div>
                </div>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%;">
                <div class="info-card">
                    <h4>Armada Trucking &amp; Data Pengemudi</h4>
                    <div>Vendor Ekspedisi: <b>{{ $shipment->trucking_vendor_name ?: '-' }}</b></div>
                    <div>No. Polisi Truk: <b style="font-family: monospace; font-size: 11.5px; color: #0284c7;">{{ $shipment->truck_plate_number ?: '-' }}</b></div>
                    <div>Nama Pengemudi / Supir: <b>{{ $shipment->driver_name ?: '-' }}</b></div>
                    <div>No. HP / WhatsApp Supir: <b style="font-family: monospace; color: #0f172a;">{{ $shipment->driver_phone ?: '-' }}</b></div>
                    <div>Lokasi Muat (Gate Out): <b>{{ $shipment->tps_location ?: ($shipment->pelabuhan_bongkar ?: '-') }}</b></div>
                </div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width: 100%;">
                <div class="info-card">
                    <h4>Referensi Dokumen Kepabeanan &amp; Pelayaran</h4>
                    <table style="width: 100%; font-size: 10px;">
                        <tr>
                            <td>No. Project: <b>{{ $shipment->project_no }}</b></td>
                            <td>No. B/L: <b>{{ $shipment->nomor_bl_awb ?: '-' }}</b></td>
                            <td>Pelayaran: <b>{{ $shipment->shippingVendor->name ?? '-' }}</b></td>
                        </tr>
                        <tr>
                            <td>Kapal / Voyage: <b>{{ $shipment->nama_kapal ?: '-' }} / {{ $shipment->voyage_no ?: '-' }}</b></td>
                            <td>Pelabuhan Bongkar: <b>{{ $shipment->pelabuhan_bongkar ?: '-' }}</b></td>
                            <td>Respon Bea Cukai: <b style="color: #15803d;">{{ $shipment->customs_channel ? 'JALUR ' . $shipment->customs_channel : '-' }}</b></td>
                        </tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <table class="item-table">
        <thead>
            <tr>
                <th style="width: 5%; text-align: center;">No</th>
                <th style="width: 28%;">Nomor Kontainer / Peti Kemas</th>
                <th style="width: 17%;">Ukuran / Kemasan</th>
                <th style="width: 24%;">Nomor Segel (Seal)</th>
                <th style="width: 26%;">Komoditas &amp; Muatan</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="text-align: center; font-weight: bold;">1</td>
                <td>
                    <b style="font-size: 11.5px; font-family: monospace;">{{ $shipment->nomor_kontainer ?: ($shipment->total_kontainer ? $shipment->total_kontainer . ' Kontainer' : '-') }}</b>
                </td>
                <td>{{ $shipment->jenis_kemasan ?: '-' }}</td>
                <td>
                    Pelayaran: <b>{{ $shipment->old_seal_number ?: '-' }}</b><br>
                    Bea Cukai: <b>{{ $shipment->new_seal_number ?: '-' }}</b>
                </td>
                <td>
                    <b>{{ $shipment->commodity_summary ?: 'Sesuai Dokumen PIB / BL' }}</b><br>
                    <span style="color: #64748b;">Bruto: {{ $shipment->total_bruto ? number_format((float) $shipment->total_bruto, 0, ',', '.') . ' Kg' : '-' }}</span>
                </td>
            </tr>
        </tbody>
    </table>

    <?php
        $dtFcl = \App\Models\DocumentTemplate::getTemplate('SJ_FCL_DEFAULT', 'traffic');
        $termsFcl = $dtFcl?->terms_and_conditions ?? \App\Models\SystemSetting::get('surat_jalan_terms', '1. Segel kontainer/koli wajib dalam keadaan utuh saat serah terima. 2. Penerima wajib membubuhkan stempel resmi, tanda tangan, nama jelas & jam terima barang pada lembar putih. 3. Klaim kerusakan/kekurangan kargo harus dicatat langsung di lembar surat jalan sebelum truk meninggalkan lokasi.');
        $signeeFcl = $dtFcl?->signee_name ?? \App\Models\SystemSetting::get('surat_jalan_signee_name', 'Petugas Operasional Traffic');
        $phoneFcl = $dtFcl?->emergency_phone ?? \App\Models\SystemSetting::get('surat_jalan_emergency_phone', $company['phone'] ?? '-');
    ?>

    <div class="terms-box">
        <b>SYARAT &amp; KETENTUAN PENGIRIMAN (SOP LOGISTIK):</b><br>
        {!! nl2br(e($termsFcl)) !!}
        @if($phoneFcl)
            <div style="margin-top: 3px; font-weight: bold; color: #0f172a;">Hotline / Emergency Dispatch: {{ $phoneFcl }}</div>
        @endif
    </div>

    <table class="sign-table">
        <tr>
            <td>
                <div>Pengemudi / Supir</div>
                <div class="sign-box"></div>
                <div>( {{ $shipment->driver_name ?: '.......................' }} )</div>
                <div style="font-size: 8.5px; color: #475569; font-family: monospace;">HP: {{ $shipment->driver_phone ?: '-' }}</div>
            </td>
            <td>
                <div>Petugas Traffic / Lapangan</div>
                <div class="sign-box"></div>
                <div>( {{ $signeeFcl }} )</div>
            </td>
            <td>
                <div>Petugas Gate Out TPS</div>
                <div class="sign-box"></div>
                <div>( ....................... )</div>
            </td>
            <td>
                <div>Penerima Gudang Klien</div>
                <div class="sign-box"></div>
                <div>( ....................... )</div>
                <div style="font-size: 8px; color: #94a3b8;">Tgl &amp; Cap Gudang</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Dokumen ini diterbitkan secara otomatis oleh Sistem GENIE Logistics ERP ({{ $company['name'] }}). Tembusan: 1. Penerima Gudang, 2. Ekspedisi Trucking, 3. Arsip Pabean PPJK, 4. Finance.
    </div>
    </div>

</body>
</html>
