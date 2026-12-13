<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Jalan Kargo LCL / Udara - {{ $shipment->surat_jalan_number ?? $shipment->project_no }}</title>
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
        .doc-title .badge { display: inline-block; background: #f1f5f9; color: #4338ca; border: 1px solid #cbd5e1; padding: 2px 8px; border-radius: 4px; font-weight: bold; font-size: 9px; margin-top: 3px; }
        .meta-table { width: 100%; margin-bottom: 10px; border-collapse: collapse; }
        .meta-table td { vertical-align: top; font-size: 10.5px; }
        .info-card { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; }
        .info-card h4 { margin: 0 0 4px 0; font-size: 9.5px; text-transform: uppercase; color: #334155; }
        .item-table { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 12px; }
        .item-table th { background: #0f172a; color: #ffffff; padding: 6px 8px; font-size: 9.5px; text-transform: uppercase; text-align: left; }
        .item-table td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 10px; vertical-align: top; }
        .item-table tr:nth-child(even) { background: #f8fafc; }
        .terms-box { background: #f8fafc; border: 1px solid #cbd5e1; border-left: 3px solid #4338ca; padding: 7px 10px; border-radius: 4px; font-size: 9px; color: #334155; margin-bottom: 10px; }
        .checklist-table { width: 100%; border: 1px solid #cbd5e1; border-radius: 4px; padding: 7px 9px; margin-bottom: 12px; background: #f8fafc; font-size: 9.5px; }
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
            <span style="font-size: 12px; font-weight: 700;">Surat Jalan: LCL / Air Freight</span>
            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=fcl" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">FCL</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=lcl" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #4338ca; color: #fff; font-weight: 700;">LCL / Air</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=inter_factory" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">Antar Pabrik</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=empty_depo" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">Empty Depo</a>
            </div>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=lcl&download=1" style="background: #059669; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700;">Download PDF</a>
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
                    PPJK &amp; AIR-FREIGHT / LCL SERVICES<br>
                    {{ $company['address'] }}<br>
                    Telp: {{ $company['phone'] }} | Email: {{ $company['email'] }} | NPWP: {{ $company['npwp'] }}
                </div>
            </td>
            <td style="width: 45%;" class="doc-title">
                <h1>SURAT JALAN KARGO LCL &amp; UDARA</h1>
                <div class="badge">TEMPLATE 2: GUDANG CFS / AIRPORT &rarr; GUDANG KLIEN</div>
                <div style="font-size: 12px; font-weight: bold; margin-top: 5px; font-family: monospace;">
                    NO: {{ $shipment->surat_jalan_number ?: 'SJ-LCL-' . date('Ym') . '-' . substr($shipment->id, 0, 6) }}
                </div>
                <div style="font-size: 9.5px; color: #64748b;">Tanggal: {{ \Carbon\Carbon::parse($shipment->gate_out_at ?? $shipment->delivery_date ?? now())->translatedFormat('d F Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width: 49%;">
                <div class="info-card">
                    <h4>Penerima / Alamat Bongkar Kargo</h4>
                    <div style="font-size: 11.5px; font-weight: bold; color: #0f172a;">{{ $shipment->client->name ?? '-' }}</div>
                    <div>Alamat: {{ $shipment->destination_address ?? ($shipment->client->address ?? '-') }}</div>
                    <div>Kontak: {{ $shipment->client->pic_name ?? '-' }} ({{ $shipment->client->phone ?? '-' }})</div>
                </div>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%;">
                <div class="info-card">
                    <h4>Armada Angkutan Box / Kargo</h4>
                    <div>Vendor Ekspedisi: <b>{{ $shipment->trucking_vendor_name ?: '-' }}</b></div>
                    <div>No. Polisi Armada: <b style="font-family: monospace; font-size: 11.5px; color: #4338ca;">{{ $shipment->truck_plate_number ?: '-' }}</b></div>
                    <div>Nama Pengemudi / Supir: <b>{{ $shipment->driver_name ?: '-' }}</b></div>
                    <div>No. HP / WhatsApp Supir: <b style="font-family: monospace; color: #0f172a;">{{ $shipment->driver_phone ?: '-' }}</b></div>
                    <div>Lokasi Muat: <b>{{ $shipment->tps_location ?: ($shipment->pelabuhan_bongkar ?: '-') }}</b></div>
                </div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width: 100%;">
                <div class="info-card">
                    <h4>Informasi Penerbangan / Stripping CFS</h4>
                    <table style="width: 100%; font-size: 10px;">
                        <tr>
                            <td>No. Master AWB / BL: <b>{{ $shipment->nomor_bl_awb ?: '-' }}</b></td>
                            <td>Flight / Vessel: <b>{{ $shipment->nama_kapal ?: '-' }} {{ $shipment->voyage_no ?: '' }}</b></td>
                            <td>Asal (Origin): <b>{{ $shipment->pelabuhan_muat ?: '-' }}</b></td>
                        </tr>
                        <tr>
                            <td>No. PIB / Proyek: <b>{{ $shipment->project_no }}</b></td>
                            <td>Tgl Tiba: <b>{{ $shipment->actual_arrival_date ? \Carbon\Carbon::parse($shipment->actual_arrival_date)->format('d/m/Y H:i') : '-' }}</b></td>
                            <td>Status Pabean: <b style="color: #4338ca;">{{ $shipment->customs_channel ? 'JALUR ' . $shipment->customs_channel : '-' }}</b></td>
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
                <th style="width: 35%;">Uraian Barang / Komoditas</th>
                <th style="width: 20%; text-align: center;">Kemasan / Packaging</th>
                <th style="width: 20%; text-align: right;">Berat Bruto (Kg)</th>
                <th style="width: 20%; text-align: center;">Tanda / Marking Koli</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="text-align: center; font-weight: bold;">1</td>
                <td>
                    <b>{{ $shipment->commodity_summary ?: 'Sesuai Dokumen AWB / BL' }}</b><br>
                    <span style="font-size: 9px; color: #64748b;">Ref Kontainer / Master: {{ $shipment->nomor_kontainer ?: ($shipment->nomor_bl_awb ?: '-') }}</span>
                </td>
                <td style="text-align: center; font-weight: bold; font-family: monospace;">
                    {{ $shipment->total_kemasan ? $shipment->total_kemasan . ' ' . ($shipment->jenis_kemasan ?? 'Koli') : ($shipment->jenis_kemasan ?: '-') }}
                </td>
                <td style="text-align: right; font-weight: bold; font-family: monospace;">
                    {{ $shipment->total_bruto ? number_format((float) $shipment->total_bruto, 1, ',', '.') . ' Kg' : '-' }}
                </td>
                <td style="text-align: center; font-family: monospace;">
                    {{ $shipment->client->code ?? $shipment->project_no }}
                </td>
            </tr>
        </tbody>
    </table>

    <?php
        $dtLcl = \App\Models\DocumentTemplate::getTemplate('SJ_LCL_DEFAULT', 'traffic');
        $termsLcl = $dtLcl?->terms_and_conditions ?? '1. Jumlah koli, kemasan, dan tanda marking kargo wajib dicocokkan dengan delivery note sebelum serah terima kargo. 2. Kargo parsial ditimbang dan dihitung ulang di gudang CFS penimbunan sementara. 3. Lembar stempel penerima menjadi bukti sah penyerahan kargo freight forwarder.';
        $signeeLcl = $dtLcl?->signee_name ?? \App\Models\SystemSetting::get('surat_jalan_signee_name', 'Petugas Operasional Traffic');
        $phoneLcl = $dtLcl?->emergency_phone ?? \App\Models\SystemSetting::get('surat_jalan_emergency_phone', $company['phone'] ?? '-');
    ?>

    <div class="terms-box">
        <b>SYARAT &amp; KETENTUAN PENGIRIMAN KARGO LCL / UDARA:</b><br>
        {!! nl2br(e($termsLcl)) !!}
        @if($phoneLcl)
            <div style="margin-top: 3px; font-weight: bold; color: #0f172a;">Hotline / Emergency Dispatch: {{ $phoneLcl }}</div>
        @endif
    </div>

    <table class="checklist-table">
        <tr>
            <td style="width: 33%;"><b>Checklist Fisik:</b> [ &nbsp; ] Kemasan Utuh &amp; Kering</td>
            <td style="width: 33%;">[ &nbsp; ] Label Koli Terbaca Sesuai AWB</td>
            <td style="width: 34%;">[ &nbsp; ] Jumlah Koli Lengkap Dihitung</td>
        </tr>
    </table>

    <table class="sign-table">
        <tr>
            <td>
                <div>Pengemudi / Kurir</div>
                <div class="sign-box"></div>
                <div>( {{ $shipment->driver_name ?: '.......................' }} )</div>
                <div style="font-size: 8.5px; color: #475569; font-family: monospace;">HP: {{ $shipment->driver_phone ?: '-' }}</div>
            </td>
            <td>
                <div>Petugas Gudang CFS</div>
                <div class="sign-box"></div>
                <div>( {{ $signeeLcl }} )</div>
            </td>
            <td>
                <div>Pemeriksa Security Gate</div>
                <div class="sign-box"></div>
                <div>( ....................... )</div>
            </td>
            <td>
                <div>Penerima Barang Klien</div>
                <div class="sign-box"></div>
                <div>( ....................... )</div>
                <div style="font-size: 8px; color: #94a3b8;">Nama Terang, Tgl &amp; Cap</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Diterbitkan oleh GENIE System ({{ $company['name'] }}). Lembar 1: Arsip Penagihan Klien, Lembar 2: Tanda Terima Gudang Klien, Lembar 3: Ekspedisi.
    </div>
    </div>

</body>
</html>
