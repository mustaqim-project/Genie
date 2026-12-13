<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Jalan Pengembalian Kontainer Kosong (Empty Return) - {{ $shipment->surat_jalan_number ?? $shipment->project_no }}</title>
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
        .doc-title .badge { display: inline-block; background: #f1f5f9; color: #c2410c; border: 1px solid #cbd5e1; padding: 2px 8px; border-radius: 4px; font-weight: bold; font-size: 9px; margin-top: 3px; }
        .meta-table { width: 100%; margin-bottom: 10px; border-collapse: collapse; }
        .meta-table td { vertical-align: top; font-size: 10.5px; }
        .info-card { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; }
        .info-card h4 { margin: 0 0 4px 0; font-size: 9.5px; text-transform: uppercase; color: #334155; }
        .item-table { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 12px; }
        .item-table th { background: #0f172a; color: #ffffff; padding: 6px 8px; font-size: 9.5px; text-transform: uppercase; text-align: left; }
        .item-table td { border: 1px solid #cbd5e1; padding: 6px 8px; font-size: 10px; vertical-align: top; }
        .item-table tr:nth-child(even) { background: #f8fafc; }
        .terms-box { background: #f8fafc; border: 1px solid #cbd5e1; border-left: 3px solid #ea580c; padding: 7px 10px; border-radius: 4px; font-size: 9px; color: #334155; margin-bottom: 10px; }
        .eir-table { width: 100%; border: 1px solid #cbd5e1; background: #f8fafc; padding: 8px; border-radius: 4px; margin-bottom: 12px; font-size: 9.5px; }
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
            <span style="font-size: 12px; font-weight: 700;">Surat Jalan: Empty Depo</span>
            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=fcl" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">FCL</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=lcl" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">LCL / Air</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=inter_factory" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #1e293b; border: 1px solid #334155; color: #cbd5e1;">Antar Pabrik</a>
                <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=empty_depo" style="padding: 4px 10px; border-radius: 5px; font-size: 11px; text-decoration: none; background: #ea580c; color: #fff; font-weight: 700;">Empty Depo</a>
            </div>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('pdf.surat-jalan', $shipment->id) }}?template=empty_depo&download=1" style="background: #059669; color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700;">Download PDF</a>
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
                    PENGEMBALIAN PETI KEMAS KOSONG (EQUIPMENT INTERCHANGE RECEIPT - EIR RETURN)<br>
                    {{ $company['address'] }}<br>
                    Telp: {{ $company['phone'] }} | Email: {{ $company['email'] }} | NPWP: {{ $company['npwp'] }}
                </div>
            </td>
            <td style="width: 45%;" class="doc-title">
                <h1>SURAT JALAN PENGEMBALIAN EMPTY KONTAINER</h1>
                <div class="badge">TEMPLATE 4: GUDANG BONGKAR &rarr; DEPO PELAYARAN</div>
                <div style="font-size: 12px; font-weight: bold; margin-top: 5px; font-family: monospace;">
                    NO: {{ $shipment->surat_jalan_number ?: 'SJ-EMPTY-' . date('Ym') . '-' . substr($shipment->id, 0, 6) }}
                </div>
                <div style="font-size: 9.5px; color: #64748b;">Tanggal: {{ \Carbon\Carbon::parse($shipment->gate_out_at ?? $shipment->delivery_date ?? now())->translatedFormat('d F Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width: 49%;">
                <div class="info-card">
                    <h4>Pelayaran Pemilik Kontainer (Principal Line)</h4>
                    <div style="font-size: 11.5px; font-weight: bold; color: #0f172a;">{{ $shipment->shippingVendor->name ?? '-' }}</div>
                    <div>No. Delivery Order (D/O): <b style="font-family: monospace;">{{ $shipment->nomor_do ?: '-' }}</b></div>
                    <div>Batas Waktu Detention / Return: <b style="color: #dc2626;">{{ $shipment->do_expired_at ? \Carbon\Carbon::parse($shipment->do_expired_at)->format('d F Y') : ($shipment->free_time_expired_at ? \Carbon\Carbon::parse($shipment->free_time_expired_at)->format('d F Y') : '-') }}</b></div>
                </div>
            </td>
            <td style="width: 2%;"></td>
            <td style="width: 49%;">
                <div class="info-card">
                    <h4>Depo Kontainer Kosong &amp; Armada Pengangkut</h4>
                    <div>Depo / Lokasi Tujuan: <b style="font-size: 11.5px; color: #c2410c;">{{ $shipment->tps_location ?: ($shipment->pelabuhan_bongkar ?: '-') }}</b></div>
                    <div>Vendor Trucking: <b>{{ $shipment->trucking_vendor_name ?: '-' }}</b></div>
                    <div>No. Polisi Truk: <b style="font-family: monospace;">{{ $shipment->truck_plate_number ?: '-' }}</b></div>
                    <div>Nama Supir: <b>{{ $shipment->driver_name ?: '-' }}</b> &bull; HP: <b style="font-family: monospace;">{{ $shipment->driver_phone ?: '-' }}</b></div>
                </div>
            </td>
        </tr>
    </table>

    <table class="item-table">
        <thead>
            <tr>
                <th style="width: 5%; text-align: center;">No</th>
                <th style="width: 35%;">Nomor Kontainer</th>
                <th style="width: 20%; text-align: center;">Ukuran / Tipe</th>
                <th style="width: 20%; text-align: center;">Kondisi Kontainer</th>
                <th style="width: 20%; text-align: center;">Status Sapu / Cuci</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="text-align: center; font-weight: bold;">1</td>
                <td>
                    <b style="font-size: 12.5px; font-family: monospace;">{{ $shipment->nomor_kontainer ?: '-' }}</b><br>
                    <span style="font-size: 9px; color: #64748b;">Ref B/L: {{ $shipment->nomor_bl_awb ?: '-' }} | Proyek: {{ $shipment->project_no }}</span>
                </td>
                <td style="text-align: center; font-weight: bold;">{{ $shipment->jenis_kemasan ?: '-' }}</td>
                <td style="text-align: center; color: #15803d; font-weight: bold;">BAIK / LAYAK LAUT (CARGO WORTHY)</td>
                <td style="text-align: center;">BERSIH / SUDAH DISAPU</td>
            </tr>
        </tbody>
    </table>

    <?php
        $dtEd = \App\Models\DocumentTemplate::getTemplate('SJ_EMPTY_DEPO_DEFAULT', 'traffic');
        $termsEd = $dtEd?->terms_and_conditions ?? '1. Kontainer kosong wajib dikembalikan ke depo pelayaran dalam kondisi bersih, kering, dan bebas bau/residu. 2. Petugas depo pelayaran wajib menerbitkan bukti EIR (Equipment Interchange Receipt) penerimaan empty. 3. Kerusakan fisik pada dinding/lantai kontainer menjadi tanggung jawab sesuai ketentuan repair pelayaran.';
        $signeeEd = $dtEd?->signee_name ?? \App\Models\SystemSetting::get('surat_jalan_signee_name', 'Petugas Operasional Traffic');
        $phoneEd = $dtEd?->emergency_phone ?? \App\Models\SystemSetting::get('surat_jalan_emergency_phone', $company['phone'] ?? '-');
    ?>

    <div class="terms-box">
        <b>KETENTUAN PENGEMBALIAN EMPTY DEPO PELAYARAN (EIR RETURN):</b><br>
        {!! nl2br(e($termsEd)) !!}
        @if($phoneEd)
            <div style="margin-top: 3px; font-weight: bold; color: #0f172a;">Hotline Dispatch Depo: {{ $phoneEd }}</div>
        @endif
    </div>

    <table class="eir-table">
        <tr>
            <td style="width: 50%;">
                <b>Checklist Pemeriksaan Fisik Surveyor Depo:</b><br>
                [ &nbsp; ] Dinding Luar &amp; Lantai Kayu Utuh Tanpa Lubang<br>
                [ &nbsp; ] Pintu &amp; Karet Seal Menutup Rapat<br>
                [ &nbsp; ] Bebas dari Bau Bahan Kimia Berbahaya
            </td>
            <td style="width: 50%;">
                <b>Keterangan Depo Pelayaran:</b><br>
                Kontainer kosong diserahkan kembali ke area penumpukan depo pelayaran dalam kondisi aman untuk diterbitkan bukti EIR Masuk Depo.
            </td>
        </tr>
    </table>

    <table class="sign-table">
        <tr>
            <td>
                <div>Pengemudi Truk Trailer</div>
                <div class="sign-box"></div>
                <div>( {{ $shipment->driver_name ?: '.......................' }} )</div>
                <div style="font-size: 8.5px; color: #475569; font-family: monospace;">HP: {{ $shipment->driver_phone ?: '-' }}</div>
            </td>
            <td>
                <div>Petugas Gudang Pabrik</div>
                <div class="sign-box"></div>
                <div>( {{ $signeeEd }} )</div>
            </td>
            <td>
                <div>Gate Masuk Depo Empty</div>
                <div class="sign-box"></div>
                <div>( ....................... )</div>
            </td>
            <td>
                <div>Surveyor / Petugas Depo</div>
                <div class="sign-box"></div>
                <div>( ....................... )</div>
                <div style="font-size: 8px; color: #94a3b8;">Tgl &amp; Stempel Depo</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Surat jalan ini ({{ $company['name'] }}) sebagai bukti sah pengembalian kontainer kosong untuk klaim pengembalian jaminan kontainer (Container Deposit Refund) di kantor pelayaran.
    </div>
    </div>

</body>
</html>
