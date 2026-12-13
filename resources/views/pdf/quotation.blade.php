<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Penawaran Harga (Quotation) - {{ $quotation->quotation_number ?? 'QUO-202610-0001' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8.5pt;
            color: #1e293b;
            line-height: 1.35;
            margin: 0;
            padding: 0;
            background-color: {{ empty($isPdf) ? '#f1f5f9' : '#ffffff' }};
        }
        .page-container {
            {{ empty($isPdf) ? 'max-width: 210mm; min-height: 297mm; margin: 18px auto; background: #ffffff; padding: 12mm; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;' : 'width: 100%;' }}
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
        .quotation-badge {
            font-size: 15pt;
            font-weight: bold;
            color: #0369a1;
            text-align: right;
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
        .box-info {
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
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .font-bold { font-weight: bold; }
        .terms-box {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 8pt;
            margin-bottom: 15px;
        }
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
            <strong style="font-size: 12px;">Surat Penawaran Harga (Quotation) Forwarder &amp; PPJK</strong>
            <span style="font-size: 11px; color: #94a3b8; margin-left: 10px;">No: {{ $quotation->quotation_number ?? $quotation->quotation_no ?? '-' }}</span>
        </div>
        <div style="display: flex; gap: 8px; align-items: center;">
            <a href="{{ route('pdf.quotation', ['id' => $quotation->id, 'download' => 1]) }}" style="background: #059669; color: #ffffff; text-decoration: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700;">
                Download PDF
            </a>
            <button type="button" onclick="window.print()" style="background: #0284c7; color: #ffffff; border: none; padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer;">
                Cetak Penawaran / Simpan PDF
            </button>
        </div>
    </div>
    @endif

    <div class="page-container">

    @php
        $company = \App\Support\CompanyProfile::get();
        $quoLines = $quotation->lines ?? collect();
        if ($quoLines->isEmpty() && !empty($quotation->rincian_biaya) && is_array($quotation->rincian_biaya)) {
            $quoLines = collect($quotation->rincian_biaya)->map(function ($row) {
                return (object) [
                    'description' => $row['description'] ?? ($row['item'] ?? 'Layanan'),
                    'unit' => $row['unit'] ?? 'Shipment',
                    'quantity' => (float) ($row['quantity'] ?? ($row['qty'] ?? 1)),
                    'unit_price_idr' => (float) ($row['unit_price_idr'] ?? ($row['rate'] ?? ($row['amount'] ?? 0))),
                    'subtotal_idr' => (float) ($row['subtotal_idr'] ?? ($row['amount'] ?? 0)),
                ];
            });
        }
        $quoTotal = (float) ($quotation->total_idr ?? $quotation->total_estimate ?? 0);
    @endphp

    <!-- Kop PT Agung Trans Solusindo -->
    <table class="header-table">
        <tr>
            <td width="60%">
                <div class="company-title">{{ $company['name'] }}</div>
                <div class="company-subtitle">
                    Integrated Freight Logistics & Customs Brokerage Specialist<br>
                    {{ $company['address'] }}<br>
                    Telp: {{ $company['phone'] }} | Email: {{ $company['email'] }} | NPWP: {{ $company['npwp'] }}
                </div>
            </td>
            <td width="40%">
                <div class="quotation-badge">QUOTATION</div>
                <div style="font-size: 9pt; font-weight: bold; text-align: right; color: #334155; margin-top: 4px;">
                    NO: {{ $quotation->quotation_number ?? $quotation->quotation_no ?? '-' }}
                </div>
                <div style="font-size: 8pt; text-align: right; color: #64748b;">
                    Tanggal Terbit: {{ $quotation->issue_date ? $quotation->issue_date->translatedFormat('d F Y') : '-' }}<br>
                    Berlaku Sampai: <strong>{{ $quotation->valid_until ? $quotation->valid_until->translatedFormat('d F Y') : '-' }}</strong>
                </div>
            </td>
        </tr>
    </table>

    <!-- Data Klien & Rincian Pengiriman -->
    <table class="meta-table">
        <tr>
            <td width="50%">
                <div class="box-info">
                    <strong>KEPADA YTH (CLIENT):</strong><br>
                    <span style="font-size: 10pt; font-weight: bold; color: #0f172a;">{{ $quotation->client->name ?? '-' }}</span><br>
                    <strong>Alamat:</strong> {{ $quotation->client->address ?? '-' }}<br>
                    <strong>Attn:</strong> {{ $quotation->client->pic_name ?? '-' }}<br>
                    <strong>Email / Telp:</strong> {{ $quotation->client->email ?? '-' }} / {{ $quotation->client->phone ?? '-' }}
                </div>
            </td>
            <td width="50%">
                <div class="box-info">
                    <strong>SPESIFIKASI RUTE & LAYANAN:</strong><br>
                    <strong>Rute Pengiriman:</strong> {{ $quotation->pelabuhan_asal ?? $quotation->origin_port ?? '-' }} &rarr; {{ $quotation->pelabuhan_tujuan ?? $quotation->destination_port ?? '-' }}<br>
                    <strong>Tipe Layanan / Term:</strong> {{ $quotation->term_of_shipment ?? 'Customs Clearance & Freight Forwarding' }}<br>
                    <strong>Status Penawaran:</strong> {{ strtoupper((string) ($quotation->status ?? 'DRAFT')) }}<br>
                    <strong>Dibuat Oleh:</strong> {{ $quotation->creator->name ?? 'Tim Marketing & Commercial' }}
                </div>
            </td>
        </tr>
    </table>

    <p style="margin: 8px 0;">
        Dengan hormat,<br>
        Bersama ini kami dari <strong>{{ $company['name'] }}</strong> menyampaikan penawaran harga resmi untuk penanganan jasa pengiriman dan pengurusan kepabeanan impor/ekspor sebagai berikut:
    </p>

    <!-- Tabel Rincian Penawaran Biaya -->
    <table class="data-table">
        <thead>
            <tr>
                <th width="5%" class="text-center">No</th>
                <th width="45%">Uraian Jasa / Layanan</th>
                <th width="15%" class="text-center">Qty / Satuan</th>
                <th width="15%" class="text-right">Tarif Satuan (IDR)</th>
                <th width="20%" class="text-right">Jumlah Total (IDR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($quoLines as $idx => $line)
            <tr>
                <td class="text-center">{{ $idx + 1 }}</td>
                <td><strong>{{ $line->description ?? '-' }}</strong></td>
                <td class="text-center">{{ number_format((float) ($line->quantity ?? 1), 0, ',', '.') }} {{ $line->unit ?? 'Unit' }}</td>
                <td class="text-right">{{ number_format((float) ($line->unit_price_idr ?? 0), 0, ',', '.') }}</td>
                <td class="text-right font-bold">{{ number_format((float) ($line->subtotal_idr ?? 0), 0, ',', '.') }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="5" class="text-center" style="color: #64748b; padding: 12px;">Belum ada rincian komponen biaya yang tercatat pada quotation ini.</td>
            </tr>
            @endforelse
            @if((float) ($quotation->ppn_idr ?? 0) > 0)
            <tr>
                <td colspan="4" class="text-right">Subtotal Sebelum Pajak:</td>
                <td class="text-right">Rp {{ number_format((float) ($quotation->subtotal_idr ?? 0), 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td colspan="4" class="text-right">PPN:</td>
                <td class="text-right">Rp {{ number_format((float) $quotation->ppn_idr, 0, ',', '.') }}</td>
            </tr>
            @endif
            <tr style="background-color: #f8fafc;">
                <td colspan="4" class="font-bold text-right">TOTAL ESTIMASI PENAWARAN (ESTIMATED TOTAL):</td>
                <td class="text-right font-bold" style="font-size: 10pt; color: #0284c7;">
                    Rp {{ number_format($quoTotal, 0, ',', '.') }}
                </td>
            </tr>
        </tbody>
    </table>

    <!-- Syarat & Ketentuan -->
    <div class="terms-box">
        <strong>SYARAT DAN KETENTUAN (TERMS & CONDITIONS):</strong>
        <ol style="margin: 4px 0 0 15px; padding: 0;">
            <li>Penawaran harga di atas <strong>belum termasuk</strong> pungutan resmi Bea Masuk dan Pajak Impor (PPN, PPh) yang ditetapkan oleh Direktorat Jenderal Bea dan Cukai.</li>
            <li>Belum termasuk biaya denda keterlambatan pengembalian kontainer (Demurrage) dan sewa tempat penumpukan (Storage) melebihi batas waktu bebas (*Free Time*) yang diberikan pihak pelayaran/pelabuhan.</li>
            <li>Belum termasuk biaya pemeriksaan fisik (Behandle SPJM), timbang kargo pelabuhan, atau karantina bilamana ditetapkan oleh Pejabat Bea Cukai.</li>
            <li>Masa berlaku penawaran harga ini adalah 30 hari kalender sejak tanggal terbit.</li>
            <li>Termin pembayaran: 14 hari kalender setelah barang sampai di gudang dan invoice diterima.</li>
        </ol>
    </div>

    <!-- Tanda Tangan & Konfirmasi Order -->
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td width="50%" class="text-center" style="border: 1px solid #cbd5e1; padding: 10px;">
                <strong>Diajukan Oleh,</strong><br>
                <strong>{{ $company['name'] }}</strong><br><br><br><br>
                ( <strong>{{ $quotation->creator->name ?? 'Account Manager' }}</strong> )<br>
                <small>Account Manager & Logistics Consultant</small>
            </td>
            <td width="50%" class="text-center" style="border: 1px solid #cbd5e1; padding: 10px; background-color: #fafafa;">
                <strong>Disetujui / Dikonfirmasi Oleh Klien,</strong><br>
                <strong>{{ $quotation->client->name ?? '-' }}</strong><br><br><br><br>
                ( ___________________________ )<br>
                <small>Nama Terang, Jabatan & Cap Perusahaan</small>
            </td>
        </tr>
    </table>
    </div>

</body>
</html>
