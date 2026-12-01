@php
    $company = \App\Models\SystemSetting::get('company_profile', [
        'name' => 'PT AGUNG TRANS SOLUSINDO',
        'address' => 'Gedung Cyber 2 Lantai 15, Jl. H.R. Rasuna Said Blok X-5 No. 13, Jakarta Selatan',
        'phone' => '+62 21 5299 8000',
        'email' => 'ops@genie-logistics.co.id',
    ]);
    $statusText = $daysLeft < 0
        ? 'Sudah melewati batas Free Time (' . abs($daysLeft) . ' hari)'
        : "Tersisa {$daysLeft} hari sebelum Free Time berakhir";
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $emailSubject }}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; line-height: 1.6; color: #1c1c1e; margin: 0; padding: 24px; background-color: #f5f5f7; }
        .card { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 32px; border: 1px solid #e5e5ea; }
        .header { border-bottom: 2px solid #dc2626; padding-bottom: 16px; margin-bottom: 20px; }
        .title { font-size: 18px; font-weight: 700; color: #dc2626; margin: 0; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #fee2e2; color: #b91c1c; margin-top: 8px; }
        .detail-table { width: 100%; border-collapse: collapse; margin: 20px 0; font-size: 14px; }
        .detail-table td { padding: 8px 12px; border-bottom: 1px solid #f2f2f7; }
        .detail-table td.label { width: 38%; color: #636366; font-weight: 500; }
        .detail-table td.value { font-weight: 600; font-family: monospace; }
        .footer { margin-top: 28px; padding-top: 16px; border-top: 1px solid #e5e5ea; font-size: 12px; color: #8e8e93; }
    </style>
</head>
<body>
<div class="card">
    <div class="header">
        <h2 class="title">PERINGATAN MITIGASI DEMURRAGE KONTAINER</h2>
        <div style="font-size: 13px; color: #636366;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</div>
        <span class="badge">URGENCY: {{ $urgency }} — {{ $statusText }}</span>
    </div>

    <p>Mohon perhatian segera tim Operasional / Delivery Order dan pihak terkait untuk menindaklanjuti kontainer berikut sebelum terkena biaya demurrage pelayaran:</p>

    <table class="detail-table">
        <tr>
            <td class="label">Nomor Proyek</td>
            <td class="value">{{ $shipment->project_no }}</td>
        </tr>
        <tr>
            <td class="label">Importir / Klien</td>
            <td class="value" style="font-family: inherit;">{{ $shipment->client?->name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Nomor B/L / AWB</td>
            <td class="value">{{ $shipment->nomor_bl_awb ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Nomor Kontainer</td>
            <td class="value">{{ $shipment->nomor_kontainer ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Status DO</td>
            <td class="value">{{ $shipment->status_do ?? 'PENDING_REQUEST' }}</td>
        </tr>
        <tr>
            <td class="label">Batas Free Time</td>
            <td class="value">{{ $shipment->free_time_expired_at ? $shipment->free_time_expired_at->format('d/m/Y H:i') : '-' }}</td>
        </tr>
    </table>

    <p>Segera koordinasikan penebusan DO pelayaran, penerbitan SPPB, dan penugasan armada trucking untuk Gate-Out dari TPS pelabuhan.</p>

    <div class="footer">
        <strong>{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</strong><br>
        {{ $company['address'] ?? 'Jakarta Selatan' }}<br>
        Telp: {{ $company['phone'] ?? '-' }} | Email: {{ $company['email'] ?? '-' }}
    </div>
</div>
</body>
</html>
