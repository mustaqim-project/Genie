@php
    $company = \App\Support\CompanyProfile::get();
    $tpsLocation = $shipment->tps_location ?? $shipment->pelabuhan_bongkar ?? $shipment->port_of_discharge ?? 'Pelabuhan Tujuan';
    $jalurPabean = strtoupper((string) ($shipment->customs_channel ?? $shipment->ceisaDocument?->jalur ?? ''));
    $jalurLabel = $jalurPabean !== '' ? ('JALUR ' . $jalurPabean) : 'Menunggu Penetapan Jalur';
    $etaDateVal = $shipment->eta_date ?? $shipment->eta ?? null;
    $statusLabel = strtoupper((string) ($shipment->status ?? $shipment->status_tahap ?? 'IN_TRANSIT'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemberitahuan Status Kargo &amp; Jadwal Kedatangan (ETA)</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f5f5f7; color: #1c1c1e; margin: 0; padding: 24px 12px; line-height: 1.55;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f5f5f7;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; border: 1px solid #e5e5ea; overflow: hidden;">
                    <tr>
                        <td style="border-top: 4px solid #0284c7; border-bottom: 1px solid #e5e5ea; padding: 22px 28px;">
                            <h1 style="margin: 0; font-size: 17px; font-weight: 700; color: #0f172a;">{{ $company['name'] }}</h1>
                            <p style="margin: 4px 0 0; font-size: 12px; color: #475569;">Divisi Traffic &amp; Armada &bull; Pembaruan Kedatangan Kargo (ETA)</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 28px;">
                            @if(!empty($customBody))
                                <div style="white-space: pre-wrap; font-size: 13.5px; line-height: 1.65; color: #334155; margin-bottom: 20px;">
                                    {!! nl2br(e($customBody)) !!}
                                </div>
                            @else
                                <p style="margin: 0 0 10px; font-size: 14.5px; font-weight: 600; color: #0f172a;">Yth. Bapak/Ibu Tim Logistik {{ $shipment->client->nama_perusahaan ?? $shipment->client->name ?? 'Perusahaan Mitra' }},</p>
                                <p style="margin: 0 0 18px; font-size: 13.5px; color: #475569;">
                                    Berikut pembaruan status pergerakan kargo dan perkiraan waktu tiba sarana pengangkut (ETA) untuk pengapalan Anda:
                                </p>
                            @endif

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; margin-bottom: 18px;">
                                <tr>
                                    <td style="padding: 16px; text-align: center;">
                                        <div style="font-size: 11px; color: #166534; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;">Estimasi Waktu Tiba (ETA / Sandar)</div>
                                        <div style="font-size: 20px; color: #15803d; font-weight: 700; margin-top: 4px;">{{ $etaDateVal ? date('d F Y - H:i', strtotime((string) $etaDateVal)) . ' WIB' : 'Dalam Konfirmasi Pelayaran' }}</div>
                                        <div style="font-size: 11.5px; color: #0369a1; font-weight: 600; margin-top: 6px;">Status Terkini: {{ $statusLabel }}</div>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e5e5ea; border-radius: 10px; font-size: 13px; margin-bottom: 22px;">
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">No. Job / Proyek</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 700; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $shipment->project_no ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Kapal / Maskapai</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $shipment->nama_kapal ?? $shipment->vessel_name ?? '-' }} (Voy: {{ $shipment->voyage_no ?? $shipment->voyage_number ?? '-' }})</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Nomor B/L / AWB</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $shipment->nomor_bl_awb ?? $shipment->bl_number ?? $shipment->m_awb ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Dermaga / TPS Tujuan</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $tpsLocation }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; {{ ($shipment->truck_plate_number || $shipment->driver_name || $shipment->driver_phone) ? 'border-bottom: 1px solid #e5e5ea;' : '' }} color: #64748b;">Jalur Kepabeanan</td>
                                    <td style="padding: 9px 14px; {{ ($shipment->truck_plate_number || $shipment->driver_name || $shipment->driver_phone) ? 'border-bottom: 1px solid #e5e5ea;' : '' }} text-align: right; font-weight: 700; color: {{ $jalurPabean == 'HIJAU' ? '#15803d' : ($jalurPabean == 'MERAH' ? '#b91c1c' : '#b45309') }};">
                                        {{ $jalurLabel }}
                                    </td>
                                </tr>
                                @if($shipment->truck_plate_number || $shipment->driver_name || $shipment->driver_phone)
                                <tr>
                                    <td style="padding: 9px 14px; color: #64748b;">Armada &amp; Supir</td>
                                    <td style="padding: 9px 14px; text-align: right; font-weight: 600; color: #0f172a;">
                                        {{ $shipment->truck_plate_number ?: '-' }} &bull; {{ $shipment->driver_name ?: '-' }}
                                        @if($shipment->driver_phone)
                                            ({{ $shipment->driver_phone }})
                                        @endif
                                    </td>
                                </tr>
                                @endif
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $shipment->portal_token ? route('portal.track', $shipment->portal_token) : route('portal.index') }}" style="display: inline-block; background-color: #0284c7; color: #ffffff; text-decoration: none; padding: 11px 26px; border-radius: 8px; font-weight: 600; font-size: 13.5px;">
                                            Buka Live Tracking &amp; Unduh Surat Jalan
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f8fafc; border-top: 1px solid #e5e5ea; padding: 16px 28px; text-align: center; font-size: 12px; color: #64748b;">
                            <p style="margin: 0 0 4px;">Armada trucking siap diberangkatkan ke gudang penerima setelah kontainer memperoleh SPPB.</p>
                            <p style="margin: 0; font-weight: 600; color: #334155;">{{ $company['name'] }} &bull; {{ $company['phone'] }} &bull; {{ $company['email'] }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>