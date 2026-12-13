<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Setoran Pabean, Cukai, dan Pajak (SSPCP) - Kode Billing {{ $shipment->billing_code ?? ($shipment->ceisaDocument?->kode_billing ?? '-') }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8.5pt;
            color: #0f172a;
            line-height: 1.35;
            margin: 0;
            padding: 0;
            background-color: {{ empty($isPdf) ? '#f1f5f9' : '#ffffff' }};
        }
        .page-container {
            {{ empty($isPdf) ? 'max-width: 210mm; min-height: 297mm; margin: 18px auto; background: #ffffff; padding: 12mm; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;' : 'width: 100%;' }}
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 5px;
            margin-bottom: 10px;
        }
        .header h1 {
            font-size: 11pt;
            margin: 0 0 2px 0;
            text-transform: uppercase;
            font-weight: bold;
        }
        .header h2 {
            font-size: 9.5pt;
            margin: 0 0 2px 0;
            font-weight: bold;
        }
        .billing-box {
            border: 2px solid #1e3a8a;
            background-color: #eff6ff;
            padding: 10px 14px;
            border-radius: 6px;
            margin-bottom: 12px;
            text-align: center;
        }
        .billing-code {
            font-size: 18pt;
            font-weight: bold;
            color: #1e3a8a;
            letter-spacing: 3px;
            font-family: 'Courier New', Courier, monospace;
            margin: 4px 0;
        }
        .table-data {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .table-data th, .table-data td {
            border: 1px solid #334155;
            padding: 5px 8px;
        }
        .table-data th {
            background-color: #f1f5f9;
            font-weight: bold;
            font-size: 8pt;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .font-bold { font-weight: bold; }
        @media print {
            body { background: #ffffff; }
            .page-container { max-width: 100%; min-height: auto; margin: 0; padding: 0; border: none; border-radius: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

    @if(empty($isPdf))
    <div class="no-print" style="background: #0f172a; color: #ffffff; padding: 10px 20px; border-bottom: 1px solid #1e293b; display: flex; justify-content: space-between; align-items: center; gap: 10px; font-family: system-ui, -apple-system, sans-serif;">
        <div>
            <strong style="font-size: 12px;">Cetak Kode Billing MPN G3 / SSPCP DJBC</strong>
            <span style="font-size: 11px; color: #94a3b8; margin-left: 10px;">Proyek: {{ $shipment->shipment_number }}</span>
        </div>
        <div style="display: flex; gap: 8px; align-items: center;">
            <a href="{{ route('pdf.billing', ['id' => $shipment->id, 'download' => 1]) }}" style="background: #059669; color: #ffffff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700;">
                Download PDF
            </a>
            <button type="button" onclick="window.print()" style="background: #0284c7; color: #ffffff; border: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer;">
                Cetak Billing / Simpan PDF
            </button>
        </div>
    </div>
    @endif

    <div class="page-container">

    <!-- Header DJBC -->
    <div class="header">
        <h1>KEMENTERIAN KEUANGAN REPUBLIK INDONESIA</h1>
        <h2>DIREKTORAT JENDERAL BEA DAN CUKAI</h2>
        <p style="margin: 0; font-size: 8pt;">SURAT SETORAN PABEAN, CUKAI, DAN PAJAK (SSPCP) / CETAKAN KODE BILLING MPN G3</p>
    </div>

    @php
        $ceisa = $shipment->ceisaDocument;
        $raw = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];
        $isExport = $shipment->is_export;
        $billingCodeDisplay = $ceisa?->kode_billing ?: ($shipment->billing_code ?: '-');
        $billingExpiryFormatted = $ceisa?->tgl_jatuh_tempo_billing
            ? \Carbon\Carbon::parse($ceisa->tgl_jatuh_tempo_billing)->format('d F Y, H:i') . ' WIB'
            : 'Sesuai Masa Berlaku Kode Billing SIMPONI';
        $clientName = $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? ($ceisa?->nama_perusahaan_lokal ?: '-');
        $clientNpwp = $shipment->client?->npwp ?? ($ceisa?->npwp_perusahaan_lokal ?: ($raw['entitas'][0]['nomorIdentitas'] ?? '-'));
        $clientAddress = $shipment->client?->alamat ?? $shipment->client?->address ?? ($raw['entitas'][0]['alamatEntitas'] ?? '-');
        $kantorKode = $ceisa?->kode_kantor ?: ($raw['kodeKantor'] ?? '-');
        $kantorNama = $ceisa?->nama_kantor ?: ($kantorKode !== '-' ? 'Kantor Pabean ' . $kantorKode : '-');
        $jenisDokLabel = $isExport ? 'BC 3.0 (Pemberitahuan Ekspor Barang)' : 'BC 2.0 (Pemberitahuan Impor Barang)';
        $nomorAjuDisplay = $ceisa?->nomor_aju ?: ($raw['nomorAju'] ?? $shipment->project_no);
        $isBillingPaid = $shipment->isBillingPaid()
            || ($ceisa && (
                strtoupper((string) $ceisa->status_billing) === 'PAID'
                || in_array(strtoupper((string) $ceisa->status), ['BILLING_PAID', 'PAID'], true)
                || !empty($ceisa->nomor_daftar)
            ));

        $bm = 0.0;
        $ppn = 0.0;
        $pph = 0.0;
        $bk = 0.0;
        if ($ceisa) {
            $bm = (float) ($ceisa->bea_masuk ?? ($raw['bea_masuk'] ?? 0));
            $ppn = (float) ($ceisa->ppn ?? ($raw['ppn'] ?? 0));
            $pph = (float) ($ceisa->pph ?? ($raw['pph'] ?? 0));
            $bk = (float) ($raw['bea_keluar'] ?? 0);
            if (($bm + $ppn + $pph + $bk) <= 0 && !empty($raw['pungutan']) && is_array($raw['pungutan'])) {
                foreach ($raw['pungutan'] as $pg) {
                    if (!is_array($pg)) {
                        continue;
                    }
                    $jenis = strtoupper((string) ($pg['kodeJenisPungutan'] ?? $pg['jenis'] ?? ''));
                    $nilai = (float) ($pg['dibayar'] ?? $pg['nilai'] ?? 0);
                    if ($jenis === 'BM') {
                        $bm += $nilai;
                    } elseif ($jenis === 'PPN') {
                        $ppn += $nilai;
                    } elseif ($jenis === 'PPH') {
                        $pph += $nilai;
                    } elseif ($jenis === 'BK') {
                        $bk += $nilai;
                    }
                }
            }
            $total = ($bm + $ppn + $pph + $bk) > 0
                ? ($bm + $ppn + $pph + $bk)
                : (float) ($ceisa->total_billing ?? 0);
        } else {
            $total = 0.0;
        }
    @endphp

    <!-- Kotak Kode Billing Utama -->
    <div class="billing-box">
        <div style="font-size: 9pt; font-weight: bold; color: #475569; text-transform: uppercase;">
            KODE BILLING PEMBAYARAN KEPABEANAN (MPN G3)
        </div>
        <div class="billing-code">
            {{ $billingCodeDisplay }}
        </div>
        <div style="font-size: 8pt; color: {{ $isBillingPaid ? '#16a34a' : '#dc2626' }}; font-weight: bold;">
            @if($isBillingPaid)
                STATUS: LUNAS{{ $shipment->billing_bpn_number ? ' · NTPN/BPN: ' . $shipment->billing_bpn_number : '' }}
            @else
                BERLAKU SAMPAI DENGAN: {{ $billingExpiryFormatted }}
            @endif
        </div>
    </div>

    <!-- Rincian Wajib Bayar -->
    <table class="table-data">
        <tr>
            <td width="50%">
                <strong>IDENTITAS WAJIB BAYAR ({{ $isExport ? 'EKSPORTIR' : 'IMPORTIR' }}):</strong><br>
                Nama: <strong>{{ $clientName }}</strong><br>
                NPWP: {{ $clientNpwp }}<br>
                Alamat: {{ $clientAddress }}
            </td>
            <td width="50%">
                <strong>KANTOR PENERBIT &amp; DOKUMEN:</strong><br>
                Kantor Pabean: {{ $kantorKode !== '-' ? $kantorKode . ' - ' . $kantorNama : '-' }}<br>
                Jenis Dokumen: {{ $jenisDokLabel }}<br>
                Nomor Aju: {{ $nomorAjuDisplay }}
            </td>
        </tr>
    </table>

    <!-- Rincian Setoran Per Akun Mata Anggaran -->
    <table class="table-data">
        <thead>
            <tr>
                <th width="5%" class="text-center">No</th>
                <th width="20%">Mata Anggaran (Akun)</th>
                <th width="45%">Uraian Pembayaran Penerimaan Negara</th>
                <th width="30%" class="text-right">Jumlah Setoran (IDR)</th>
            </tr>
        </thead>
        <tbody>
            @if($isExport)
                <tr>
                    <td class="text-center">1</td>
                    <td class="font-bold">412121</td>
                    <td>Pendapatan Bea Keluar / Pungutan Ekspor (BC 3.0)</td>
                    <td class="text-right font-bold">{{ number_format($bk > 0 ? $bk : $total, 0, ',', '.') }}</td>
                </tr>
            @elseif(($bm + $ppn + $pph) > 0)
                <tr>
                    <td class="text-center">1</td>
                    <td class="font-bold">412111</td>
                    <td>Pendapatan Bea Masuk (BM) Impor Barang</td>
                    <td class="text-right font-bold">{{ number_format($bm, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="text-center">2</td>
                    <td class="font-bold">411123</td>
                    <td>Pajak Pertambahan Nilai (PPN) Impor</td>
                    <td class="text-right font-bold">{{ number_format($ppn, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="text-center">3</td>
                    <td class="font-bold">411124</td>
                    <td>Pajak Penghasilan (PPh) Pasal 22 Impor</td>
                    <td class="text-right font-bold">{{ number_format($pph, 0, ',', '.') }}</td>
                </tr>
            @else
                <tr>
                    <td class="text-center">1</td>
                    <td class="font-bold">MPN-G3</td>
                    <td>Total Pungutan Bea Masuk &amp; Pajak Dalam Rangka Impor (Billing {{ $billingCodeDisplay }})</td>
                    <td class="text-right font-bold">{{ number_format($total, 0, ',', '.') }}</td>
                </tr>
            @endif
            <tr style="background-color: #f8fafc;">
                <td colspan="3" class="font-bold text-right" style="font-size: 9pt;">TOTAL PENERIMAAN NEGARA DISETOR:</td>
                <td class="text-right font-bold" style="font-size: 10pt; color: #1e3a8a;">
                    Rp {{ number_format($total, 0, ',', '.') }}
                </td>
            </tr>
        </tbody>
    </table>

    <!-- Status Transaksi & Pembayaran -->
    <table class="table-data">
        <tr>
            <td width="60%">
                <strong>STATUS TRANSAKSI MPN G3:</strong><br>
                Status Pembayaran: <strong style="color: {{ $isBillingPaid ? '#16a34a' : '#ea580c' }};">
                    {{ $isBillingPaid ? 'LUNAS (TERVERIFIKASI SISTEM SIMPONI)' : 'MENUNGGU PEMBAYARAN DI BANK PERSEPSI / POS' }}
                </strong><br>
                @php
                    $ntbDisplay = $ceisa?->ntb ?? ($raw['ntb'] ?? '-');
                    $ntpnDisplay = $shipment->billing_bpn_number ?: ($ceisa?->ntpn ?? ($raw['ntpn'] ?? '-'));
                @endphp
                Nomor Transaksi Bank (NTB): {{ $isBillingPaid ? $ntbDisplay : '-' }}<br>
                Nomor Transaksi Penerimaan Negara (NTPN): {{ $isBillingPaid ? $ntpnDisplay : '-' }}
            </td>
            <td width="40%" class="text-center">
                Dicetak secara elektronik melalui<br>
                <strong>PT Agung Trans Solusindo - Genie ERP (Host-to-Host DJBC)</strong><br>
                Waktu Cetak: {{ now()->format('d/m/Y H:i:s') }} WIB
            </td>
        </tr>
    </table>
    </div>

</body>
</html>
