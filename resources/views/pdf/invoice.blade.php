<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Invoice Penagihan Klien - {{ $invoice->invoice_number ?? 'INV-202610-0001' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8.5pt;
            color: #1e293b;
            line-height: 1.3;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .company-title {
            font-size: 14pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px 0;
        }
        .company-subtitle {
            font-size: 8pt;
            color: #475569;
            margin: 0;
        }
        .invoice-title-box {
            text-align: right;
        }
        .invoice-badge {
            font-size: 16pt;
            font-weight: bold;
            color: #1e40af;
            letter-spacing: 1px;
            margin: 0;
        }
        .meta-table {
            width: 100%;
            margin-bottom: 12px;
            border-collapse: collapse;
        }
        .meta-table td {
            vertical-align: top;
            padding: 4px;
        }
        .client-box {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            padding: 8px 10px;
            border-radius: 4px;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .data-table th, .data-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
        }
        .data-table th {
            background-color: #f1f5f9;
            color: #0f172a;
            font-weight: bold;
            font-size: 8pt;
            text-transform: uppercase;
        }
        .category-header {
            background-color: #e2e8f0;
            font-weight: bold;
            color: #1e293b;
            font-size: 8pt;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .font-bold { font-weight: bold; }
        .total-box {
            width: 45%;
            margin-left: auto;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .total-box td {
            padding: 4px 8px;
        }
        .grand-total {
            background-color: #1e293b;
            color: #ffffff;
            font-size: 10pt;
            font-weight: bold;
        }
        .payment-info {
            border: 1px solid #e2e8f0;
            background-color: #f8fafc;
            padding: 8px 10px;
            border-radius: 4px;
            font-size: 8pt;
        }
        @media print {
            .no-print { display: none; }
        }
    </style>
</head>
<body>

    @if(empty($isPdf))
    <div class="no-print" style="background: #1e293b; color: white; padding: 10px 15px; margin-bottom: 15px; border-radius: 6px; display: flex; justify-content: space-between; align-items: center;">
        <div>
            <strong style="font-size: 11pt;">Invoice Penagihan Klien</strong>
            <span style="font-size: 9pt; color: #94a3b8; margin-left: 10px;">ID Invoice: {{ $invoice->id }}</span>
        </div>
        <div>
            <button onclick="window.print()" style="background: #2563eb; color: white; border: none; padding: 6px 14px; border-radius: 4px; font-weight: bold; cursor: pointer;">
                Cetak Invoice / Simpan PDF
            </button>
        </div>
    </div>
    @endif

    <!-- Kop Perusahaan PT Agung Trans Solusindo -->
    <table class="header-table">
        <tr>
            <td width="60%">
                <div class="company-title">PT AGUNG TRANS SOLUSINDO</div>
                <div class="company-subtitle">
                    International Freight Forwarding & Customs Brokerage (PPJK)<br>
                    Jl. Enggano Raya No. 45, Tanjung Priok, Jakarta Utara 14310<br>
                    Telp: (021) 4390-8821 | Email: billing@agungtrans.co.id | NPWP: 03.882.910.4-041.000
                </div>
            </td>
            <td width="40%" class="invoice-title-box">
                <div class="invoice-badge">INVOICE</div>
                <div style="font-size: 9pt; font-weight: bold; color: #334155; margin-top: 4px;">
                    NO: {{ $invoice->invoice_number }}
                </div>
                <div style="font-size: 8pt; color: #64748b;">
                    Tanggal: {{ $invoice->invoice_date->translatedFormat('d F Y') }}<br>
                    Jatuh Tempo: <strong>{{ $invoice->due_date ? $invoice->due_date->translatedFormat('d F Y') : '-' }}</strong>
                </div>
            </td>
        </tr>
    </table>

    <!-- Data Klien & Rujukan Pengiriman -->
    <table class="meta-table">
        <tr>
            <td width="55%">
                <div class="client-box">
                    <strong>TAGIHAN KEPADA (BILL TO):</strong><br>
                    <span style="font-size: 10pt; font-weight: bold; color: #0f172a;">{{ $invoice->client?->name ?? '-' }}</span><br>
                    <strong>NPWP:</strong> {{ $invoice->client?->npwp ?? '-' }}<br>
                    <strong>Alamat:</strong> {{ $invoice->client?->address ?? '-' }}<br>
                    <strong>Attn / PIC:</strong> {{ $invoice->client?->pic_name ?? 'Bagian Keuangan & Impor' }} ({{ $invoice->client?->phone ?? '-' }})
                </div>
            </td>
            <td width="45%">
                <div class="client-box">
                    <strong>RUJUKAN PENGIRIMAN (SHIPMENT DETAILS):</strong><br>
                    <strong>Job Order:</strong> {{ $invoice->shipment?->project_no ?? $invoice->shipment?->shipment_number ?? '-' }}<br>
                    <strong>B/L No:</strong> {{ $invoice->shipment?->nomor_bl_awb ?? $invoice->shipment?->bl_number ?? '-' }}<br>
                    <strong>Kapal / Voyage:</strong> {{ $invoice->shipment?->nama_kapal ?? $invoice->shipment?->vessel_name ?? '-' }} / {{ $invoice->shipment?->voyage_no ?? $invoice->shipment?->voyage_number ?? '-' }}<br>
                    <strong>Pelabuhan:</strong> {{ $invoice->shipment?->pelabuhan_muat ?? $invoice->shipment?->port_of_loading ?? '-' }} &rarr; {{ $invoice->shipment?->pelabuhan_bongkar ?? $invoice->shipment?->port_of_discharge ?? '-' }}<br>
                    <strong>Status Operasional:</strong> {{ $invoice->shipment?->status_tahap ?? $invoice->shipment?->status ?? '-' }}
                </div>
            </td>
        </tr>
    </table>

    <!-- Tabel Rincian Biaya -->
    <table class="data-table">
        <thead>
            <tr>
                <th width="5%" class="text-center">No</th>
                <th width="40%">Deskripsi</th>
                <th width="9%" class="text-right">Qty</th>
                <th width="12%" class="text-center">Satuan</th>
                <th width="16%" class="text-right">Harga Satuan (IDR)</th>
                <th width="18%" class="text-right">Jumlah (IDR)</th>
            </tr>
        </thead>
        <tbody>
            @if($invoice->lines && $invoice->lines->isNotEmpty())
                @foreach($invoice->lines as $idx => $line)
                    @php
                        $qtyLine = (float) ($line->qty ?? 1);
                        $unitLabel = trim((string) ($line->unit ?? '')) ?: '-';
                        $unitLine = (float) ($line->unit_price_idr ?? ($qtyLine > 0 ? ((float) $line->amount / $qtyLine) : $line->amount));
                        $qtyFormatted = number_format($qtyLine, $qtyLine == floor($qtyLine) ? 0 : 2, ',', '.');
                    @endphp
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td>{{ $line->description }}</td>
                        <td class="text-right">{{ $qtyFormatted }}</td>
                        <td class="text-center">{{ $unitLabel }}</td>
                        <td class="text-right">{{ number_format($unitLine, 0, ',', '.') }}</td>
                        <td class="text-right font-bold">{{ number_format($line->amount, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            @else
                @php
                    $legacyRows = array_values(array_filter([
                        [
                            'description' => 'Bea Masuk & Pajak Impor — Billing MPN G3 No. ' . ($invoice->shipment?->ceisaDocument?->kode_billing ?? ($invoice->shipment?->billing_code ?? '-')),
                            'amount' => (float) ($invoice->talangan_pabean_idr ?? 0),
                        ],
                        [
                            'description' => 'Penebusan Delivery Order (DO), THC, & Port Charges Pelayaran',
                            'amount' => (float) ($invoice->biaya_pelayaran_idr ?? 0),
                        ],
                        [
                            'description' => 'Biaya Pengurusan Dokumen & Penanganan Kargo',
                            'amount' => (float) ($invoice->jasa_ppjk_idr ?? 0),
                        ],
                        [
                            'description' => 'Trucking Inland Transport Trailer',
                            'amount' => (float) ($invoice->biaya_trucking_idr ?? 0),
                        ],
                    ], static fn ($r) => $r['amount'] > 0));
                @endphp
                @forelse($legacyRows as $idx => $row)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td>{{ $row['description'] }}</td>
                        <td class="text-right">1</td>
                        <td class="text-center">Shipment</td>
                        <td class="text-right">{{ number_format($row['amount'], 0, ',', '.') }}</td>
                        <td class="text-right font-bold">{{ number_format($row['amount'], 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="text-center">1</td>
                        <td>Biaya Layanan Pengiriman</td>
                        <td class="text-right">1</td>
                        <td class="text-center">Shipment</td>
                        <td class="text-right">0</td>
                        <td class="text-right font-bold">0</td>
                    </tr>
                @endforelse
            @endif
        </tbody>
    </table>

    <!-- Ringkasan Total & Perpajakan -->
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td width="55%" style="vertical-align: top;">
                <div class="payment-info">
                    <strong>PETUNJUK PEMBAYARAN (BANK TRANSFER):</strong><br>
                    Pembayaran mohon ditransfer penuh ke rekening resmi PT Agung Trans Solusindo:<br><br>
                    <strong>BANK MANDIRI (KCP TANJUNG PRIOK)</strong><br>
                    No. Rekening: <strong>120-00-1928374-1</strong> (IDR)<br>
                    Atas Nama: <strong>PT AGUNG TRANS SOLUSINDO</strong><br><br>
                    <strong>BANK CENTRAL ASIA (KCU ENGGANO)</strong><br>
                    No. Rekening: <strong>084-3928172</strong> (IDR)<br>
                    Atas Nama: <strong>PT AGUNG TRANS SOLUSINDO</strong><br><br>
                    <small><em>*Mohon cantumkan No. Invoice [{{ $invoice->invoice_number }}] pada berita transfer dan kirimkan bukti ke finance@agungtrans.co.id.</em></small>
                </div>
            </td>
            <td width="45%" style="vertical-align: top;">
                <table class="total-box">
                    <tr>
                        <td class="font-bold">Subtotal:</td>
                        <td class="text-right font-bold">Rp {{ number_format($invoice->subtotal_idr, 0, ',', '.') }}</td>
                    </tr>
                    @if((float) ($invoice->ppn_jasa_idr ?? 0) > 0)
                        <tr>
                            <td class="font-bold">PPN ({{ number_format((float) ($invoice->ppn_rate_pct ?? 1.1), 1) }}%):</td>
                            <td class="text-right">Rp {{ number_format($invoice->ppn_jasa_idr, 0, ',', '.') }}</td>
                        </tr>
                    @endif
                    <tr class="grand-total">
                        <td style="padding: 8px;">TOTAL TAGIHAN:</td>
                        <td class="text-right" style="padding: 8px;">Rp {{ number_format($invoice->total_tagihan_idr, 0, ',', '.') }}</td>
                    </tr>
                    @if((float) ($invoice->deposit_deducted_idr ?? 0) > 0)
                        <tr>
                            <td class="font-bold">Potongan Deposit:</td>
                            <td class="text-right font-bold">Rp {{ number_format($invoice->deposit_deducted_idr, 0, ',', '.') }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="font-bold">Sisa Tagihan:</td>
                        <td class="text-right font-bold">Rp {{ number_format($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr, 0, ',', '.') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Tanda Tangan Resmi -->
    <table style="width: 100%; margin-top: 25px;">
        <tr>
            <td width="60%">
                <div style="font-size: 8pt; color: #475569;">
                    Status Pembayaran: <strong style="color: {{ $invoice->status === 'PAID' ? '#16a34a' : '#d97706' }};">{{ $invoice->status }}</strong><br>
                    Invoice ini dicetak secara sah melalui Sistem PATS_CEISA ERP.
                </div>
            </td>
            <td width="40%" class="text-center">
                Jakarta, {{ $invoice->invoice_date->translatedFormat('d F Y') }}<br>
                <strong>Finance & Billing Department</strong><br>
                <strong>PT AGUNG TRANS SOLUSINDO</strong><br><br><br><br>
                ( <u>DEWI KURNIAWATI, S.E.</u> )<br>
                <small>Finance Manager</small>
            </td>
        </tr>
    </table>

</body>
</html>
