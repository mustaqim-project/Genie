@php
    $company = \App\Support\CompanyProfile::get();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Info Pembayaran Billing Pabean &amp; Upload BPN</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; line-height: 1.6; color: #1c1c1e; background-color: #f5f5f7; margin: 0; padding: 24px 12px;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f5f5f7;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border: 1px solid #e5e5ea; border-radius: 12px; overflow: hidden;">
                    <tr>
                        <td style="border-top: 4px solid #0284c7; border-bottom: 1px solid #e5e5ea; padding: 22px 28px;">
                            <h1 style="margin: 0; font-size: 17px; font-weight: 700; color: #0f172a; line-height: 1.3;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</h1>
                            <p style="margin: 4px 0 0; font-size: 12px; color: #475569;">Pemberitahuan Kode Billing Pabean MPN G3 &amp; Upload BPN</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 28px; font-size: 13.5px; color: #1e293b;">
                            <p style="margin: 0 0 12px;">Yth. <strong>{{ $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? 'Customer' }}</strong>,</p>
                            <p style="margin: 0 0 18px; color: #334155;">Berikut informasi Kode Billing MPN G3 untuk pengapalan proyek <strong>{{ $shipment->project_no }}</strong> (No. B/L: <strong>{{ $shipment->nomor_bl_awb ?? '-' }}</strong>):</p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; margin-bottom: 18px;">
                                <tr>
                                    <td style="padding: 16px 18px;">
                                        <div style="font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b;">Kode Billing MPN G3</div>
                                        <div style="font-size: 20px; font-weight: 700; font-family: 'Courier New', Courier, monospace; color: #0f172a; margin: 4px 0 6px;">{{ $billingCode }}</div>
                                        <div style="font-size: 14px; font-weight: 700; color: #047857;">Total Tagihan: Rp {{ number_format((float) $totalBilling, 0, ',', '.') }}</div>
                                    </td>
                                </tr>
                            </table>

                            @if(!empty($customNotes))
                                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #fffbeb; border: 1px solid #fde68a; border-left: 4px solid #d97706; border-radius: 8px; margin-bottom: 18px;">
                                    <tr>
                                        <td style="padding: 12px 14px; font-size: 13px; color: #78350f;">
                                            <strong>Catatan Tim Dokumen:</strong><br>
                                            {!! nl2br(e($customNotes)) !!}
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <p style="margin: 0 0 20px; color: #334155;">Setelah melakukan pembayaran billing, mohon segera unggah bukti <strong>BPN (Bukti Penerimaan Negara)</strong> beserta nomor NTPN melalui tautan portal berikut agar kami dapat memantau respon penjaluran Bea Cukai:</p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 18px;">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $portalUploadUrl }}" style="display: inline-block; background-color: #0284c7; color: #ffffff; text-decoration: none; font-weight: 600; padding: 11px 24px; border-radius: 8px; font-size: 13.5px;">
                                            Upload BPN Pembayaran Billing di Portal
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin: 0; font-size: 12px; color: #64748b; word-break: break-all;">Tautan langsung: <a href="{{ $portalUploadUrl }}" style="color: #0284c7;">{{ $portalUploadUrl }}</a></p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f8fafc; border-top: 1px solid #e5e5ea; padding: 16px 28px; font-size: 12px; color: #64748b;">
                            <strong style="color: #334155;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</strong> &bull; {{ $company['phone'] ?? '-' }} &bull; {{ $company['email'] ?? '-' }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
