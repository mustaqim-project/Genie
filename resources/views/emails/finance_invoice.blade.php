@php
    $company = \App\Support\CompanyProfile::get();
    $invoicePdfUrl = !empty($invoice?->id)
        ? \Illuminate\Support\Facades\URL::temporarySignedRoute('public.pdf.invoice', now()->addDays(30), ['id' => $invoice->id])
        : '#';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemberitahuan Tagihan Invoice - {{ $invoice->invoice_number ?? 'INV' }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f5f5f7; color: #1c1c1e; margin: 0; padding: 24px 12px; line-height: 1.55;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f5f5f7;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; border: 1px solid #e5e5ea; overflow: hidden;">
                    <tr>
                        <td style="border-top: 4px solid #0f172a; border-bottom: 1px solid #e5e5ea; padding: 22px 28px;">
                            <h1 style="margin: 0; font-size: 17px; font-weight: 700; color: #0f172a;">{{ $company['name'] }}</h1>
                            <p style="margin: 4px 0 0; font-size: 12px; color: #475569;">Divisi Finance &amp; Penagihan &bull; Invoice &amp; Faktur Pajak Klien</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 28px;">
                            @if(!empty($customBody))
                                <div style="white-space: pre-wrap; font-size: 13.5px; line-height: 1.65; color: #334155; margin-bottom: 20px;">
                                    {!! nl2br(e($customBody)) !!}
                                </div>
                            @else
                                <p style="margin: 0 0 10px; font-size: 14.5px; font-weight: 600; color: #0f172a;">Kepada Yth. Bagian Keuangan {{ $invoice->client->nama_perusahaan ?? $invoice->client->name ?? 'Klien Mitra' }},</p>
                                <p style="margin: 0 0 18px; font-size: 13.5px; color: #475569;">
                                    Bersama ini kami sampaikan lembar tagihan resmi (Invoice) atas penyelesaian jasa kepabeanan dan operasional kargo perusahaan Anda:
                                </p>
                            @endif

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e5e5ea; border-radius: 10px; font-size: 13px; margin-bottom: 18px;">
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Nomor Invoice</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 700; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $invoice->invoice_number ?? $invoice->invoice_no ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">No. Proyek / B/L</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $invoice->shipment->project_no ?? '-' }} / {{ $invoice->shipment->nomor_bl_awb ?? $invoice->shipment->bl_number ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; {{ (!empty($invoice->deposit_deducted_idr) && $invoice->deposit_deducted_idr > 0) ? 'border-bottom: 1px solid #e5e5ea;' : '' }} color: #64748b;">Tanggal Jatuh Tempo</td>
                                    <td style="padding: 9px 14px; {{ (!empty($invoice->deposit_deducted_idr) && $invoice->deposit_deducted_idr > 0) ? 'border-bottom: 1px solid #e5e5ea;' : '' }} text-align: right; font-weight: 700; color: #b91c1c;">{{ $invoice->due_date ? date('d F Y', strtotime($invoice->due_date)) : '14 Hari dari Invoice' }}</td>
                                </tr>
                                @if(!empty($invoice->deposit_deducted_idr) && $invoice->deposit_deducted_idr > 0)
                                <tr>
                                    <td style="padding: 9px 14px; color: #047857;">Pemotongan Deposit Klien</td>
                                    <td style="padding: 9px 14px; text-align: right; font-weight: 600; color: #047857;">- Rp {{ number_format($invoice->deposit_deducted_idr, 0, ',', '.') }}</td>
                                </tr>
                                @endif
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f0f9ff; border: 1px solid #bae6fd; border-radius: 10px; margin-bottom: 18px;">
                                <tr>
                                    <td style="padding: 16px; text-align: center;">
                                        <div style="font-size: 11px; color: #0369a1; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;">Sisa Tagihan yang Wajib Dibayarkan</div>
                                        <div style="font-size: 24px; color: #0f172a; font-weight: 700; margin-top: 4px;">Rp {{ number_format($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr ?? 0, 0, ',', '.') }}</div>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border-top: 1px solid #e5e5ea; border-bottom: 1px solid #e5e5ea; margin-bottom: 20px;">
                                <tr>
                                    <td style="padding: 12px 0; font-size: 12.5px; color: #334155;">
                                        <strong style="color: #0f172a;">Rekening Pembayaran Resmi {{ $company['name'] }}:</strong><br>
                                        Bank BCA: <strong>{{ $company['bank_bca'] }}</strong><br>
                                        Bank Mandiri: <strong>{{ $company['bank_mandiri'] }}</strong><br>
                                        NPWP: <strong>{{ $company['npwp'] }}</strong>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $invoicePdfUrl }}" style="display: inline-block; background-color: #0284c7; color: #ffffff; text-decoration: none; padding: 11px 26px; border-radius: 8px; font-weight: 600; font-size: 13.5px;">
                                            Unduh Dokumen Faktur &amp; Invoice PDF
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f8fafc; border-top: 1px solid #e5e5ea; padding: 16px 28px; text-align: center; font-size: 12px; color: #64748b;">
                            <p style="margin: 0 0 4px;">Mohon kirimkan bukti transfer melalui balasan email ini agar status tagihan dapat diperbarui.</p>
                            <p style="margin: 0; font-weight: 600; color: #334155;">{{ $company['name'] }} &bull; {{ $company['phone'] }} &bull; {{ $company['email'] }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>