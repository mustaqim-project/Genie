<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Jalan Transfer Antar Pabrik (Kawasan Berikat) - {{ $shipment->surat_jalan_number ?? $shipment->project_no }}</title>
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
        .doc-title .badge { display: inline-block; background: #f1f5f9; color: #047857; border: 1px solid #cbd5e1; padding: 2px 8px; border-radius: 4px; font-weight: bold; font-size: 9px; margin-top: 3px; }
        .meta-table { width: 100%; margin-bottom: 10px; border-collapse: collapse; }
        .meta-table td { vertical-align: top; font-size: 10.5px; }
        .info-card { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; }
        .info-card h4 { margin: 0 0 4px 0; font-size: 9.5px; text-transform: uppercase; color: #334155; }
        .customs-card { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; margin-bottom: 10px; }
        .item-table { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 12px; }
        .item-table th { background: #0f172a; color: #ffffff; padding: 6px 8px; font-size: 9.5px; text-transform: uppercase; text-align: left; }
        .item-table td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 10px; vertical-align: top; }
        .item-table tr:nth-child(even) { background: #f8fafc; }
        .terms-box { background: #f8fafc; border: 1px solid #cbd5e1; border-left: 3px solid #059669; padding: 7px 10px; border-radius: 4px; font-size: 9px; color: #334155; margin-bottom: 10px; }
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
            <span style="font-size: 12px; font-weight: 700;">Surat Jalan: Antar Pabrik TPB</span>
            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=fcl" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">FCL</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=lcl" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">LCL / Air</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=inter_factory" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #059669; color: #fff; font-weight: 700;">Antar Pabrik</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=empty_depo" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">Empty Depo</a>
            </div>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=inter_factory&download=1" style="background: #059669; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700;">Download PDF</a>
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
                    PENGELUARAN DOKUMEN PABEAN TRANSFER ANTAR KAWASAN BERIKAT / GUDANG BERIKAT<br>
                    {{ $company['address'] }}<br>
                    Telp: {{ $company['phone'] }} | Email: {{ $company['email'] }} | NPWP: {{ $company['npwp'] }}
                </div>
            </td>
            <td style="width: 45%;" class="doc-title">
                <h1>SURAT JALAN TRANSFER ANTAR PABRIK</h1>
                <div class="badge">TEMPLATE 3: KAWASAN BERIKAT / TPB (BC 2.7 / BC 4.0)</div>
                <div style="font-size: 12px; font-weight: bold; margin-top: 5px; font-family: monospace;">
                    NO: {{ $shipment->surat_jalan_number ?: 'SJ-TPB-' . date('Ym') . '-' . substr($shipment->id, 0, 6) }}
                </div>
                <div style="font-size: 9.5px; color: #64748b;">Tanggal: {{ \Carbon\Carbon::parse($shipment->gate_out_at ?? $shipment->delivery_date ?? now())->translatedFormat('d F Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width: 49%;">
                <div class="info-card">
                    <h4>Pabrik Pengirim (Kawasan Berikat Asal)</h4>
                    <div style="font-size: 11.5px; font-weight: bold; color: #0f172a;">{{ $shipment->client->name ?? '-' }}</div>
                    <div>Alamat Asal: {{ $shipment->client->address ?? '-' }}</div>
                    <div>Lokasi / TPS: <b>{{ $shipment->tps_location ?: ($shipment->pelabuhan_muat ?: '-') }}</b></div>
                </div>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%;">
                <div class="info-card">
                    <h4>Pabrik Penerima (Tujuan Subkontrak / Gudang)</h4>
                    <div style="font-size: 11.5px; font-weight: bold; color: #047857;">{{ $shipment->destination_address ?? ($shipment->client->address ?? '-') }}</div>
                    <div>Kontak Penerima: {{ $shipment->client->pic_name ?? '-' }} ({{ $shipment->client->phone ?? '-' }})</div>
                    <div>Vendor Trucking: <b>{{ $shipment->trucking_vendor_name ?: '-' }}</b></div>
                </div>
            </td>
        </tr>
    </table>

    <div class="customs-card">
        <h4 style="margin: 0 0 4px 0; font-size: 9.5px; text-transform: uppercase; color: #047857;">Dokumen Pengesahan Pabean &amp; Data Armada Pengangkut</h4>
        <table style="width: 100%; font-size: 10px;">
            <tr>
                <td>No. Proyek: <b>{{ $shipment->project_no }}</b></td>
                <td>Nomor Pendaftaran / AJU BC: <b style="font-family: monospace;">{{ $shipment->ceisaDocument?->nomor_daftar ?: ($shipment->ceisaDocument?->nomor_aju ?: '-') }}</b></td>
                <td>Segel BC / Timah: <b style="font-family: monospace;">{{ $shipment->new_seal_number ?: '-' }}</b></td>
            </tr>
            <tr>
                <td>No. Polisi Truk: <b style="font-family: monospace;">{{ $shipment->truck_plate_number ?: '-' }}</b></td>
                <td>Nama Supir: <b>{{ $shipment->driver_name ?: '-' }}</b></td>
                <td>No. HP / WhatsApp Supir: <b style="font-family: monospace;">{{ $shipment->driver_phone ?: '-' }}</b></td>
            </tr>
        </table>
    </div>

    <table class="item-table">
        <thead>
            <tr>
                <th style="width: 5%; text-align: center;">No</th>
                <th style="width: 40%;">Deskripsi Bahan Baku / Komoditas</th>
                <th style="width: 15%; text-align: center;">Ref B/L / Kontainer</th>
                <th style="width: 20%; text-align: center;">Kemasan &amp; Jumlah</th>
                <th style="width: 20%; text-align: right;">Berat Netto / Bruto</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="text-align: center; font-weight: bold;">1</td>
                <td>
                    <b>{{ $shipment->commodity_summary ?: 'Sesuai Dokumen Pabean TPB' }}</b>
                </td>
                <td style="text-align: center; font-family: monospace;">{{ $shipment->nomor_kontainer ?: ($shipment->nomor_bl_awb ?: '-') }}</td>
                <td style="text-align: center; font-weight: bold;">
                    {{ $shipment->total_kemasan ? $shipment->total_kemasan . ' ' . ($shipment->jenis_kemasan ?? 'Kemasan') : ($shipment->jenis_kemasan ?: '-') }}
                </td>
                <td style="text-align: right; font-weight: bold;">
                    {{ $shipment->total_netto ? number_format((float) $shipment->total_netto, 0, ',', '.') . ' Kg' : ($shipment->total_bruto ? number_format((float) $shipment->total_bruto, 0, ',', '.') . ' Kg' : '-') }}
                </td>
            </tr>
        </tbody>
    </table>

    <?php
        $dtIf = \App\Models\DocumentTemplate::getTemplate('SJ_INTER_FACTORY_DEFAULT', 'traffic');
        $termsIf = $dtIf?->terms_and_conditions ?? '1. Pengeluaran barang antar Kawasan Berikat wajib dilengkapi persetujuan pabean BC 2.7 / BC 4.0 yang telah terbit barcode. 2. Truk pengangkut wajib memiliki izin subkontrak / pergerakan barang berikat dari Kantor Pelayanan Bea dan Cukai. 3. Lembar pelindung pengangkutan wajib dibawa sopir selama perjalanan.';
        $signeeIf = $dtIf?->signee_name ?? \App\Models\SystemSetting::get('surat_jalan_signee_name', 'Petugas Operasional Traffic');
        $phoneIf = $dtIf?->emergency_phone ?? \App\Models\SystemSetting::get('surat_jalan_emergency_phone', $company['phone'] ?? '-');
    ?>

    <div class="terms-box">
        <b>KLAUSUL KEPABEANAN ANTAR KAWASAN BERIKAT (BC 2.7 / BC 4.0):</b><br>
        {!! nl2br(e($termsIf)) !!}
        @if($phoneIf)
            <div style="margin-top: 3px; font-weight: bold; color: #0f172a;">Kontak Pengawalan / Hotline: {{ $phoneIf }}</div>
        @endif
    </div>

    <table class="sign-table">
        <tr>
            <td>
                <div>Pengirim (Gudang Asal)</div>
                <div class="sign-box"></div>
                <div>( {{ $signeeIf }} )</div>
            </td>
            <td>
                <div>Petugas Hanggar Bea Cukai Asal</div>
                <div class="sign-box"></div>
                <div>( ....................... )</div>
                <div style="font-size: 8px; color: #94a3b8;">NIP &amp; Cap Hanggar</div>
            </td>
            <td>
                <div>Pengemudi / Supir Truk</div>
                <div class="sign-box"></div>
                <div>( {{ $shipment->driver_name ?: '.......................' }} )</div>
                <div style="font-size: 8.5px; color: #475569; font-family: monospace;">HP: {{ $shipment->driver_phone ?: '-' }}</div>
            </td>
            <td>
                <div>Penerima (Pabrik Tujuan)</div>
                <div class="sign-box"></div>
                <div>( ....................... )</div>
                <div style="font-size: 8px; color: #94a3b8;">Tgl &amp; Cap Terima</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Barang berada dalam pengawasan pabean Republik Indonesia ({{ $company['name'] }}). Dilarang membuka segel bea cukai tanpa disaksikan petugas hanggar di pabrik tujuan.
    </div>
    </div>

</body>
</html>
