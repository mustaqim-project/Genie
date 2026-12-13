@php
    $company = \App\Support\CompanyProfile::get();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $emailSubject }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; line-height: 1.55; color: #1c1c1e; margin: 0; padding: 24px 12px; background-color: #f5f5f7;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f5f5f7;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; border: 1px solid #e5e5ea; overflow: hidden;">
                    <tr>
                        <td style="border-top: 4px solid #0284c7; border-bottom: 1px solid #e5e5ea; padding: 22px 28px;">
                            @if(!empty($customHeader))
                                <div style="font-size: 13px; color: #0f172a; line-height: 1.5;">
                                    {!! nl2br(e($customHeader)) !!}
                                </div>
                            @else
                                <h1 style="margin: 0; font-size: 17px; font-weight: 700; color: #0f172a;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }} (PPJK RESMI)</h1>
                                <p style="margin: 4px 0 0; font-size: 12px; color: #475569;">Divisi Delivery Order &amp; Hubungan Pelayaran</p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 28px; font-size: 13.5px; color: #1c1c1e;">
                            @if(!empty($customBody))
                                <div style="font-size: 13.5px; line-height: 1.65; color: #1c1c1e;">
                                    @if(strip_tags((string) $customBody) !== (string) $customBody)
                                        {!! app(\App\Services\Email\HtmlSanitizerService::class)->sanitize((string) $customBody) !!}
                                    @else
                                        {!! nl2br(e($customBody)) !!}
                                    @endif
                                </div>
                            @else
                                <p style="margin: 0 0 12px;">Kepada Yth.<br><strong>Tim Finance &amp; Rilis DO {{ $shipment->vendor?->name ?? 'Pelayaran' }}</strong></p>

                                <p style="margin: 0 0 16px; color: #334155;">Dengan hormat,<br>
                                Kami dari {{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }} mengajukan permohonan penerbitan invoice tagihan pelayaran resmi (Ocean Freight, THC, Cleaning, dan DO Release Fee) untuk pengapalan kontainer pabean berikut:</p>

                                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e5e5ea; border-radius: 10px; font-size: 13px; margin-bottom: 18px;">
                                    <tr>
                                        <td style="width: 38%; padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Nomor B/L / AWB</td>
                                        <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $shipment->nomor_bl_awb }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Nama Kapal &amp; Voyage</td>
                                        <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; color: #0f172a;">{{ $shipment->nama_kapal }} / {{ $shipment->voyage_no }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Nama Consignee / Klien</td>
                                        <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; color: #0f172a;">{{ $shipment->client?->name ?? '-' }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Nomor Kontainer</td>
                                        <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $shipment->nomor_kontainer }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 9px 14px; color: #64748b; font-weight: 500;">Estimasi Tiba (ETA)</td>
                                        <td style="padding: 9px 14px; font-weight: 600; color: #0f172a;">{{ $shipment->eta_date ? $shipment->eta_date->format('d/m/Y H:i') : 'Menunggu Jadwal' }}</td>
                                    </tr>
                                </table>

                                @if(!empty($customNotes))
                                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #fffbeb; border: 1px solid #fde68a; border-left: 4px solid #d97706; border-radius: 8px; margin-bottom: 16px;">
                                    <tr>
                                        <td style="padding: 12px 14px; font-size: 13px; color: #78350f;">
                                            <strong>Catatan Khusus Pengajuan:</strong><br>
                                            {{ $customNotes }}
                                        </td>
                                    </tr>
                                </table>
                                @endif

                                <p style="margin: 0 0 12px; color: #334155;">Mohon dapat mengirimkan invoice beserta nomor rekening bank resmi pelayaran agar kami dapat segera melakukan penyelesaian pembayaran sebelum masa <em>Free Time</em> kontainer berakhir.</p>
                                <p style="margin: 0; color: #334155;">Terima kasih atas kerja samanya.</p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f8fafc; border-top: 1px solid #e5e5ea; padding: 16px 28px; font-size: 12px; color: #64748b;">
                            @if(!empty($customFooter))
                                {!! nl2br(e($customFooter)) !!}
                            @else
                                <strong style="color: #334155;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</strong><br>
                                {{ $company['address'] ?? 'Jakarta Selatan' }}<br>
                                Hotline Operasional: {{ $company['phone'] ?? '-' }} &bull; Email: {{ $company['email'] ?? '-' }}
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
