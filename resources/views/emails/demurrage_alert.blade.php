@php
    $company = \App\Support\CompanyProfile::get();
    $statusText = $daysLeft < 0
        ? 'Sudah melewati batas Free Time (' . abs($daysLeft) . ' hari)'
        : "Tersisa {$daysLeft} hari sebelum Free Time berakhir";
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
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border: 1px solid #e5e5ea; border-radius: 12px; overflow: hidden;">
                    <tr>
                        <td style="border-top: 4px solid #dc2626; border-bottom: 1px solid #e5e5ea; padding: 22px 28px;">
                            <h1 style="margin: 0; font-size: 17px; font-weight: 700; color: #b91c1c;">Peringatan Mitigasi Demurrage Kontainer</h1>
                            <p style="margin: 4px 0 10px; font-size: 12.5px; color: #475569;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</p>
                            <span style="display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; background-color: #fee2e2; color: #b91c1c;">
                                {{ strtoupper((string) $urgency) }} &bull; {{ $statusText }}
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 28px; font-size: 13.5px; color: #1e293b;">
                            <p style="margin: 0 0 16px; color: #334155;">Mohon perhatian tim Operasional dan Delivery Order untuk menindaklanjuti kontainer berikut sebelum terkena biaya demurrage pelayaran:</p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border: 1px solid #e5e5ea; border-radius: 10px; border-collapse: separate; border-spacing: 0; font-size: 13px; margin-bottom: 18px;">
                                <tr>
                                    <td style="width: 38%; padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Nomor Proyek</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $shipment->project_no }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Importir / Klien</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; color: #0f172a;">{{ $shipment->client?->name ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Nomor B/L / AWB</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $shipment->nomor_bl_awb ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Nomor Kontainer</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $shipment->nomor_kontainer ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b; font-weight: 500;">Status DO</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; font-weight: 600; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $shipment->status_do ?? 'PENDING_REQUEST' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; color: #64748b; font-weight: 500;">Batas Free Time</td>
                                    <td style="padding: 9px 14px; font-weight: 700; font-family: 'Courier New', Courier, monospace; color: #b91c1c;">{{ $shipment->free_time_expired_at ? $shipment->free_time_expired_at->format('d/m/Y H:i') : '-' }}</td>
                                </tr>
                            </table>

                            <p style="margin: 0; color: #334155;">Segera koordinasikan penebusan DO pelayaran, penerbitan SPPB, dan penugasan armada trucking untuk Gate-Out dari TPS pelabuhan.</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f8fafc; border-top: 1px solid #e5e5ea; padding: 16px 28px; font-size: 12px; color: #64748b;">
                            <strong style="color: #334155;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</strong><br>
                            {{ $company['address'] ?? 'Jakarta Selatan' }}<br>
                            Telp: {{ $company['phone'] ?? '-' }} &bull; Email: {{ $company['email'] ?? '-' }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
