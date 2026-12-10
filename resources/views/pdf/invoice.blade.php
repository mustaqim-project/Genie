<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>INVOICE {{ $invoice->invoice_number ?? $invoice->invoice_no }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 9pt;
            color: #1F2937;
            line-height: 1.42;
            margin: 0;
            padding: 0;
            background-color: {{ empty($isPdf) ? '#EEF1F4' : '#FFFFFF' }};
        }
        .no-print-bar {
            background: #1C1C1E;
            color: #FFFFFF;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 9.5pt;
        }
        .no-print-actions {
            display: flex;
            gap: 8px;
        }
        .btn-bar {
            display: inline-block;
            text-decoration: none;
            padding: 7px 14px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 9pt;
            border: none;
            cursor: pointer;
        }
        .btn-bar-primary {
            background: #B5892E;
            color: #FFFFFF;
        }
        .btn-bar-secondary {
            background: #334155;
            color: #FFFFFF;
        }
        .page-sheet {
            width: 100%;
            max-width: {{ empty($isPdf) ? '210mm' : '100%' }};
            min-height: {{ empty($isPdf) ? '297mm' : 'auto' }};
            margin: {{ empty($isPdf) ? '18px auto 32px auto' : '0' }};
            background: #FFFFFF;
            position: relative;
            @if(empty($isPdf))
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.12);
            @endif
        }
        .header-cream {
            background-color: #F6F2E7;
            padding: 26px 36px 4px 36px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            vertical-align: top;
            padding: 0;
        }
        .company-meta {
            text-align: right;
            font-size: 8.5pt;
            line-height: 1.45;
            color: #1F2937;
        }
        .company-name {
            font-weight: 400;
            color: #111827;
            letter-spacing: 0.2px;
        }
        .wave-img {
            width: 100%;
            height: 28px;
            display: block;
            margin: 0;
            border: 0;
        }
        .content-wrap {
            padding: 2px 36px 96px 36px;
        }
        .npwp-row {
            text-align: right;
            font-size: 8.5pt;
            color: #1F2937;
            margin-bottom: 4px;
        }
        .client-name {
            font-size: 9.5pt;
            color: #111827;
            margin-top: 4px;
            margin-bottom: 14px;
        }
        .invoice-title {
            font-size: 18pt;
            color: #B5892E;
            font-weight: 400;
            margin: 0 0 12px 0;
            letter-spacing: 0.2px;
        }
        .date-strip {
            width: 100%;
            background-color: #EDF1F5;
            border-radius: 7px;
            margin-bottom: 18px;
            border-collapse: collapse;
        }
        .date-strip td {
            width: 50%;
            padding: 10px 14px;
            vertical-align: top;
            font-size: 9pt;
            color: #1F2937;
        }
        .date-label {
            font-weight: 700;
            margin-bottom: 2px;
            display: block;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 22px;
        }
        .items-table thead th {
            background-color: #FFFFFF;
            color: #1F2937;
            font-weight: 700;
            font-size: 9pt;
            padding: 7px 8px;
            border-bottom: 1.4px solid #374151;
            text-align: right;
        }
        .items-table thead th.col-desc {
            text-align: left;
            padding-left: 6px;
        }
        .items-table tbody td {
            padding: 7px 8px;
            font-size: 8.5pt;
            color: #1F2937;
            vertical-align: top;
            text-align: right;
            border-bottom: 1px solid #E5E7EB;
        }
        .items-table tbody td.col-desc {
            text-align: left;
            padding-left: 6px;
        }
        .items-table tbody tr.row-odd td {
            background-color: #F4F6F8;
        }
        .items-table tbody tr.row-even td {
            background-color: #FFFFFF;
        }
        .bottom-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        .bottom-grid td {
            vertical-align: top;
            padding: 0;
        }
        .payment-note {
            font-size: 8.5pt;
            color: #374151;
            line-height: 1.55;
            padding-right: 18px;
        }
        .payment-comm {
            color: #111827;
            margin-bottom: 12px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #CBD5E1;
        }
        .summary-table td {
            padding: 6px 10px;
            font-size: 8.8pt;
            border-bottom: 1px solid #E2E8F0;
            color: #1F2937;
        }
        .summary-table tr.sum-odd td {
            background-color: #F4F6F8;
        }
        .summary-table tr.sum-even td {
            background-color: #FFFFFF;
        }
        .summary-table tr.sum-total td {
            background-color: #F4F6F8;
            border-top: 1px solid #CBD5E1;
            border-bottom: none;
            color: #B5892E;
            font-weight: 700;
            padding: 7px 10px;
        }
        .text-right {
            text-align: right;
        }
        .footer-banner {
            position: {{ empty($isPdf) ? 'absolute' : 'fixed' }};
            bottom: 0;
            left: 0;
            right: 0;
            width: 100%;
        }
        .footer-wave-img {
            width: 100%;
            height: 32px;
            display: block;
            margin: 0;
            border: 0;
        }
        .footer-body {
            background-color: #E5E9ED;
            text-align: center;
            padding: 4px 36px 14px 36px;
            font-size: 8.5pt;
            color: #1F2937;
            line-height: 1.5;
        }
        .footer-page {
            font-size: 8pt;
            color: #374151;
            margin-top: 4px;
        }
        @media print {
            body {
                background-color: #FFFFFF !important;
            }
            .no-print-bar {
                display: none !important;
            }
            .page-sheet {
                max-width: none !important;
                min-height: auto !important;
                margin: 0 !important;
                box-shadow: none !important;
            }
            .footer-banner {
                position: fixed !important;
                bottom: 0;
                left: 0;
                right: 0;
            }
        }
    </style>
</head>
<body>
@php
    $invoiceNo = $invoice->invoice_number ?? $invoice->invoice_no ?? '-';
    $invDate = $invoice->invoice_date ?? $invoice->tanggal;
    $dueDate = $invoice->due_date ?? $invoice->jatuh_tempo;
    $invDateText = $invDate ? $invDate->format('d/m/Y') : now()->format('d/m/Y');
    $dueDateText = $dueDate ? $dueDate->format('d/m/Y') : '-';

    $logoPath = public_path('images/atrans-logo.png');
    $logoDataUri = is_file($logoPath)
        ? ('data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath)))
        : null;

    $topWaveSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 44" preserveAspectRatio="none"><rect width="1000" height="44" fill="#FFFFFF"/><path d="M0,0 L1000,0 L1000,26 C720,42 320,38 0,6 Z" fill="#F6F2E7"/></svg>';
    $topWaveUri = 'data:image/svg+xml;base64,' . base64_encode($topWaveSvg);

    $bottomWaveSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 46" preserveAspectRatio="none"><rect width="1000" height="46" fill="#FFFFFF"/><path d="M0,16 C280,36 720,2 1000,26 L1000,46 L0,46 Z" fill="#E5E9ED"/></svg>';
    $bottomWaveUri = 'data:image/svg+xml;base64,' . base64_encode($bottomWaveSvg);

    $ppnRateNum = (float) ($invoice->ppn_rate_pct ?? 1.1);
    $ppnRateLabel = 'PPN ' . rtrim(rtrim(number_format($ppnRateNum, 2, '.', ''), '0'), '.') . '%';

    $displayRows = [];
    if ($invoice->lines && $invoice->lines->isNotEmpty()) {
        foreach ($invoice->lines as $line) {
            $qtyLine = (float) ($line->qty ?? 1);
            $unitPrice = (float) ($line->unit_price_idr ?? ($qtyLine > 0 ? ((float) $line->amount / $qtyLine) : (float) $line->amount));
            $unitText = trim((string) ($line->unit ?? ''));
            $isTaxable = !$invoice->isRembes()
                && strtoupper((string) ($line->line_kind ?? 'JASA')) !== 'REMBES'
                && (float) ($invoice->ppn_jasa_idr ?? 0) > 0;

            $displayRows[] = [
                'description' => (string) $line->description,
                'qty' => $qtyLine,
                'unit' => $unitText,
                'unit_price' => $unitPrice,
                'tax_label' => $isTaxable ? $ppnRateLabel : '-',
                'amount' => (float) $line->amount,
            ];
        }
    } else {
        $legacyCandidates = [
            [
                'description' => 'Bea Masuk & Pajak Impor - Billing MPN G3 No. ' . ($invoice->shipment?->ceisaDocument?->kode_billing ?? ($invoice->shipment?->billing_code ?? '-')),
                'taxable' => false,
                'amount' => (float) ($invoice->talangan_pabean_idr ?? 0),
            ],
            [
                'description' => 'Penebusan Delivery Order (DO), THC, & Port Charges Pelayaran',
                'taxable' => (float) ($invoice->ppn_jasa_idr ?? 0) > 0 && !$invoice->isRembes(),
                'amount' => (float) ($invoice->biaya_pelayaran_idr ?? 0),
            ],
            [
                'description' => 'Customs Clearance & Penanganan Dokumen',
                'taxable' => (float) ($invoice->ppn_jasa_idr ?? 0) > 0 && !$invoice->isRembes(),
                'amount' => (float) ($invoice->jasa_ppjk_idr ?? 0),
            ],
            [
                'description' => 'Trucking Inland Transport Trailer',
                'taxable' => (float) ($invoice->ppn_jasa_idr ?? 0) > 0 && !$invoice->isRembes(),
                'amount' => (float) ($invoice->biaya_trucking_idr ?? 0),
            ],
        ];
        foreach ($legacyCandidates as $cand) {
            if ($cand['amount'] > 0) {
                $displayRows[] = [
                    'description' => $cand['description'],
                    'qty' => 1.0,
                    'unit' => 'Shipment',
                    'unit_price' => $cand['amount'],
                    'tax_label' => $cand['taxable'] ? $ppnRateLabel : '-',
                    'amount' => $cand['amount'],
                ];
            }
        }
        if (empty($displayRows)) {
            $displayRows[] = [
                'description' => 'Biaya Layanan Pengiriman',
                'qty' => 1.0,
                'unit' => 'Shipment',
                'unit_price' => 0.0,
                'tax_label' => '-',
                'amount' => 0.0,
            ];
        }
    }
@endphp

@if(empty($isPdf))
    <div class="no-print-bar">
        <div>
            <strong>Preview Invoice</strong>
            <span style="color: #94A3B8; margin-left: 10px;">{{ $invoiceNo }}</span>
        </div>
        <div class="no-print-actions">
            <a href="{{ route('pdf.invoice', [$invoice->id, 'download' => 1]) }}" class="btn-bar btn-bar-secondary">
                Download PDF
            </a>
            <button type="button" onclick="window.print()" class="btn-bar btn-bar-primary">
                Cetak / Simpan PDF
            </button>
        </div>
    </div>
@endif

<div class="page-sheet">
    <!-- Top Header Banner with Cream Background + Smooth Wave -->
    <div class="header-cream">
        <table class="header-table">
            <tr>
                <td width="45%" style="vertical-align: middle;">
                    @if($logoDataUri)
                        <img src="{{ $logoDataUri }}" alt="A-TRANS Logo" style="height: 74px; width: auto; display: block;">
                    @else
                        <div style="font-size: 16pt; font-weight: 700; color: #0F4C75;">A-TRANS</div>
                    @endif
                </td>
                <td width="55%" class="company-meta">
                    <div class="company-name">PT AGUNG TRANS SOLUSINDO</div>
                    <div>090.556.604.8-034.000</div>
                    <div>Jl. Trembesi No.Blok D, Pademangan Tim., Kec.</div>
                    <div>Pademangan, Jakarta Utara</div>
                    <div>Daerah Khusus Ibukota Jakarta JK 14410</div>
                    <div>Indonesia</div>
                </td>
            </tr>
        </table>
    </div>
    <img src="{{ $topWaveUri }}" alt="" class="wave-img">

    <!-- Main Invoice Body -->
    <div class="content-wrap">
        <div class="npwp-row">NPWP: 090.556.604.8-034.000</div>

        <div class="client-name">{{ strtoupper((string) ($invoice->client?->name ?? '-')) }}</div>

        <h1 class="invoice-title">Invoice {{ $invoiceNo }}</h1>

        <table class="date-strip">
            <tr>
                <td>
                    <span class="date-label">Invoice Date</span>
                    <span>{{ $invDateText }}</span>
                </td>
                <td>
                    <span class="date-label">Due Date</span>
                    <span>{{ $dueDateText }}</span>
                </td>
            </tr>
        </table>

        <!-- Line Items Table -->
        <table class="items-table">
            <thead>
                <tr>
                    <th width="43%" class="col-desc">Description</th>
                    <th width="15%">Quantity</th>
                    <th width="14%">Unit Price</th>
                    <th width="11%">Taxes</th>
                    <th width="17%">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($displayRows as $idx => $row)
                    <tr class="{{ $idx % 2 === 0 ? 'row-odd' : 'row-even' }}">
                        <td class="col-desc">{!! nl2br(e($row['description'])) !!}</td>
                        <td>
                            {{ number_format($row['qty'], 2, '.', ',') }}@if($row['unit'] !== '') {{ $row['unit'] }}@endif
                        </td>
                        <td>{{ number_format($row['unit_price'], 2, '.', ',') }}</td>
                        <td>{{ $row['tax_label'] }}</td>
                        <td>Rp {{ number_format($row['amount'], 2, '.', ',') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- Payment Instructions + Totals Summary -->
        <table class="bottom-grid">
            <tr>
                <td width="56%" class="payment-note">
                    <div class="payment-comm">
                        Payment Communication: <strong>{{ $invoiceNo }}</strong>
                    </div>
                    <div>Please Make Your Payment to</div>
                    <div>BCA, Agung Trans Solusindo 288-8805-333</div>
                    <div>MANDIRI, Agung Trans Solusindo 118-00156-94481</div>
                </td>
                <td width="44%">
                    <table class="summary-table">
                        <tr class="sum-odd">
                            <td>Untaxed Amount</td>
                            <td class="text-right">Rp {{ number_format((float) ($invoice->subtotal_idr ?? 0), 2, '.', ',') }}</td>
                        </tr>
                        <tr class="sum-even">
                            <td>Taxes</td>
                            <td class="text-right">Rp {{ number_format((float) ($invoice->ppn_jasa_idr ?? 0), 2, '.', ',') }}</td>
                        </tr>
                        <tr class="sum-total">
                            <td>Total</td>
                            <td class="text-right">Rp {{ number_format((float) ($invoice->total_tagihan_idr ?? 0), 2, '.', ',') }}</td>
                        </tr>
                        @if((float) ($invoice->deposit_deducted_idr ?? 0) > 0)
                            <tr class="sum-even">
                                <td>Deposit Deducted</td>
                                <td class="text-right">Rp {{ number_format((float) $invoice->deposit_deducted_idr, 2, '.', ',') }}</td>
                            </tr>
                            <tr class="sum-odd">
                                <td style="font-weight: 700;">Amount Due</td>
                                <td class="text-right" style="font-weight: 700;">Rp {{ number_format((float) ($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr ?? 0), 2, '.', ',') }}</td>
                            </tr>
                        @endif
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <!-- Bottom Footer Banner with Smooth Wave -->
    <div class="footer-banner">
        <img src="{{ $bottomWaveUri }}" alt="" class="footer-wave-img">
        <div class="footer-body">
            <div>Call Us at 02138882136 or admin@agungtranssolusindo.com</div>
            <div class="footer-page">Page 1 / 1</div>
        </div>
    </div>
</div>

@if(!empty($bundleAttachments))
    <style>
        .inv-bundle-page {
            page-break-before: always;
            background: #FFFFFF;
            padding: 14mm 16mm;
            width: 100%;
            max-width: {{ empty($isPdf) ? '210mm' : '100%' }};
            margin: {{ empty($isPdf) ? '18px auto 32px auto' : '0' }};
        }
        .inv-bundle-banner {
            border-left: 4px solid #B5892E;
            background: #F8F5EC;
            padding: 8px 12px;
            margin-bottom: 12px;
        }
        .inv-bundle-banner-title {
            font-size: 10.5pt;
            font-weight: 700;
            color: #111827;
        }
        .inv-bundle-banner-sub {
            font-size: 8pt;
            color: #4B5563;
            margin-top: 2px;
        }
        .inv-bundle-img {
            max-width: 100%;
            max-height: 235mm;
            border: 1px solid #CBD5E1;
            display: block;
            margin: 6px auto 0 auto;
        }
        .inv-bundle-box {
            background: #F8FAFC;
            border: 1px solid #CBD5E1;
            padding: 10px 12px;
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: 7.5pt;
            line-height: 1.45;
            white-space: pre-wrap;
            word-break: break-word;
            color: #1E293B;
        }
        .inv-bundle-tax-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 8.5pt;
        }
        .inv-bundle-tax-table th,
        .inv-bundle-tax-table td {
            border: 1px solid #CBD5E1;
            padding: 5px 8px;
            text-align: left;
        }
        .inv-bundle-tax-table th {
            width: 34%;
            background: #F1F5F9;
            color: #334155;
            font-weight: 700;
        }
    </style>

    @foreach($bundleAttachments as $attIdx => $att)
        <div class="inv-bundle-page">
            <div class="inv-bundle-banner">
                <div class="inv-bundle-banner-title">Lampiran #{{ $attIdx + 1 }}: {{ $att['title'] }}</div>
                <div class="inv-bundle-banner-sub">
                    Invoice: {{ $invoiceNo }} &bull; Berkas: {{ $att['filename'] }}
                    @if(!empty($att['subtitle'])) &bull; {{ $att['subtitle'] }} @endif
                </div>
            </div>

            @if(!empty($att['tax_meta']))
                @php $tm = $att['tax_meta']; @endphp
                <table class="inv-bundle-tax-table">
                    <tr><th>Arah &amp; Kode Transaksi</th><td>{{ $tm['direction'] }} &bull; Kode {{ $tm['kode_transaksi'] }}</td></tr>
                    <tr><th>Nomor Faktur Pajak (NSFP / Coretax)</th><td><strong>{{ $tm['nomor_faktur_pajak'] }}</strong></td></tr>
                    <tr><th>Tanggal &amp; Masa Pajak</th><td>{{ $tm['tanggal_faktur'] }} &bull; Masa {{ $tm['masa_pajak'] }}</td></tr>
                    <tr><th>Lawan Transaksi &amp; NPWP</th><td>{{ $tm['nama'] }} (NPWP: {{ $tm['npwp'] }})</td></tr>
                    <tr><th>DPP / DPP Nilai Lain</th><td>Rp {{ number_format($tm['dpp'], 0, ',', '.') }} @if($tm['dpp_lain'] > 0) (DPP Nilai Lain: Rp {{ number_format($tm['dpp_lain'], 0, ',', '.') }}) @endif</td></tr>
                    <tr><th>Nilai PPN</th><td><strong>Rp {{ number_format($tm['ppn'], 0, ',', '.') }}</strong></td></tr>
                    <tr><th>Status Pelaporan &amp; Ref Coretax</th><td>{{ $tm['status'] }} &bull; Ref: {{ $tm['coretax_reference'] }} (Lapor: {{ $tm['reported_at'] }})</td></tr>
                </table>
            @endif

            @if($att['kind'] === 'system_html')
                @if(!empty($att['html_style']))
                    <style>{!! $att['html_style'] !!}</style>
                @endif
                <div class="inv-bundle-system-doc">{!! $att['html_body'] !!}</div>
            @elseif($att['kind'] === 'pdf_images' && !empty($att['page_images']))
                @foreach($att['page_images'] as $pgIdx => $pgUri)
                    <div @if($pgIdx > 0) style="page-break-before: always; padding-top: 8px;" @endif>
                        <img src="{{ $pgUri }}" alt="{{ $att['title'] }} Halaman {{ $pgIdx + 1 }}" class="inv-bundle-img">
                    </div>
                @endforeach
            @elseif($att['kind'] === 'image' && !empty($att['data_uri']))
                <img src="{{ $att['data_uri'] }}" alt="{{ $att['title'] }}" class="inv-bundle-img">
            @elseif(!empty($att['extracted_text']))
                <div class="inv-bundle-box">{{ $att['extracted_text'] }}</div>
            @elseif(empty($att['tax_meta']))
                <div class="inv-bundle-box">Berkas terlampir pada arsip digital GENIE ({{ $att['filename'] }}).</div>
            @endif
        </div>
    @endforeach
@endif

</body>
</html>
