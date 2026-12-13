@php
    $company = \App\Support\CompanyProfile::get();
    $quotationPdfUrl = !empty($quotation?->id)
        ? \Illuminate\Support\Facades\URL::temporarySignedRoute('public.pdf.quotation', now()->addDays(30), ['id' => $quotation->id])
        : '#';
    $originPort = $quotation->pelabuhan_asal ?? $quotation->origin_port ?? $quotation->origin ?? '-';
    $destPort = $quotation->pelabuhan_tujuan ?? $quotation->destination_port ?? $quotation->destination ?? '-';
    $scopeText = $quotation->term_of_shipment ?? $quotation->service_type ?? 'Customs Clearance & Delivery';
    $totalQuotationIdr = (float) ($quotation->total_idr ?? $quotation->total_estimate ?? $quotation->total_amount ?? 0);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penawaran Harga Ekspor Impor - {{ $quotation->quotation_number ?? 'QUO' }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f5f5f7; color: #1c1c1e; margin: 0; padding: 24px 12px; line-height: 1.55;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f5f5f7;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; border: 1px solid #e5e5ea; overflow: hidden;">
                    <tr>
                        <td style="border-top: 4px solid #0284c7; border-bottom: 1px solid #e5e5ea; padding: 22px 28px;">
                            <h1 style="margin: 0; font-size: 17px; font-weight: 700; color: #0f172a;">{{ $company['name'] }}</h1>
                            <p style="margin: 4px 0 0; font-size: 12px; color: #475569;">Divisi Marketing &amp; Komersial &bull; Jasa Kepabeanan &amp; Freight Forwarding</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 28px;">
                            @if(!empty($customBody))
                                <div style="white-space: pre-wrap; font-size: 13.5px; line-height: 1.65; color: #334155; margin-bottom: 20px;">
                                    {!! nl2br(e($customBody)) !!}
                                </div>
                            @else
                                <p style="margin: 0 0 10px; font-size: 14.5px; font-weight: 600; color: #0f172a;">Yth. Bapak/Ibu {{ $quotation->client->pic_name ?? 'Pimpinan' }},</p>
                                <p style="margin: 0 0 18px; font-size: 13.5px; color: #475569;">
                                    Terima kasih atas kepercayaan Anda kepada {{ $company['name'] }}. Bersama email ini kami lampirkan surat penawaran harga resmi (Quotation) untuk kebutuhan jasa kepabeanan dan logistik perusahaan Anda:
                                </p>
                            @endif

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e5e5ea; border-radius: 10px; font-size: 13px; margin-bottom: 18px;">
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Nomor Penawaran</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 700; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $quotation->quotation_number ?? $quotation->quotation_no ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Perusahaan Klien</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $quotation->client->nama_perusahaan ?? $quotation->client->name ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Layanan / Ruang Lingkup</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $scopeText }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Rute Logistik</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $originPort }} &rarr; {{ $destPort }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; color: #64748b;">Masa Berlaku Penawaran</td>
                                    <td style="padding: 9px 14px; text-align: right; font-weight: 600; color: #b45309;">Sampai {{ $quotation->valid_until ? date('d F Y', strtotime($quotation->valid_until)) : '14 Hari ke depan' }}</td>
                                </tr>
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f0f9ff; border: 1px solid #bae6fd; border-radius: 10px; margin-bottom: 16px;">
                                <tr>
                                    <td style="padding: 16px; text-align: center;">
                                        <div style="font-size: 11px; color: #0369a1; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;">Estimasi Nilai Penawaran (IDR)</div>
                                        <div style="font-size: 24px; color: #0f172a; font-weight: 700; margin-top: 4px;">Rp {{ number_format($totalQuotationIdr, 0, ',', '.') }}</div>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin: 0 0 20px; font-size: 12.5px; color: #475569; line-height: 1.55;">
                                Penawaran ini mencakup jasa pengurusan PIB/PEB, pemantauan jalur kepabeanan, koordinasi perizinan lartas, dan pengiriman armada. Salinan PDF lengkap terlampir pada email ini.
                            </p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $quotationPdfUrl }}" style="display: inline-block; background-color: #0284c7; color: #ffffff; text-decoration: none; padding: 11px 26px; border-radius: 8px; font-weight: 600; font-size: 13.5px;">
                                            Unduh Salinan PDF Resmi
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f8fafc; border-top: 1px solid #e5e5ea; padding: 16px 28px; text-align: center; font-size: 12px; color: #64748b;">
                            <p style="margin: 0 0 4px;">Untuk penyesuaian atau negosiasi volume kargo, silakan balas email ini.</p>
                            <p style="margin: 0; font-weight: 600; color: #334155;">{{ $company['name'] }} &bull; {{ $company['phone'] }} &bull; {{ $company['email'] }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>