@php
    $company = \App\Support\CompanyProfile::get();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Info Pembayaran Billing Pabean &amp; Upload BPN</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; line-height: 1.6; color: #1c1c1e; background: #f5f5f7; margin: 0; padding: 24px;">
    <div style="max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 16px; border: 1px solid #e5e5ea; overflow: hidden;">
        <div style="background: #0284c7; padding: 24px 28px; color: #ffffff;">
            <h2 style="margin: 0; font-size: 18px;">{{ $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO' }}</h2>
            <div style="font-size: 12px; opacity: 0.9; margin-top: 4px;">Pemberitahuan Kode Billing Pabean MPN G3 &amp; Upload BPN</div>
        </div>
        <div style="padding: 28px;">
            <p style="margin-top: 0;">Yth. <strong>{{ $shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? 'Customer' }}</strong>,</p>
            <p>Berikut informasi Kode Billing MPN G3 untuk pengapalan proyek <strong>{{ $shipment->project_no }}</strong> (No. B/L: <strong>{{ $shipment->nomor_bl_awb ?? '-' }}</strong>):</p>

            <div style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; padding: 16px; margin: 18px 0;">
                <div style="font-size: 12px; color: #64748b;">Kode Billing MPN G3</div>
                <div style="font-size: 20px; font-weight: 700; font-family: monospace; color: #0f172a; margin: 4px 0;">{{ $billingCode }}</div>
                <div style="font-size: 14px; font-weight: 700; color: #059669;">Total Tagihan: Rp {{ number_format((float) $totalBilling, 0, ',', '.') }}</div>
            </div>

            @if(!empty($customNotes))
                <div style="background: #fffbeb; border-left: 4px solid #f59e0b; padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                    <strong>Catatan Tim Dokumen:</strong><br>
                    {!! nl2br(e($customNotes)) !!}
                </div>
            @endif

            <p>Setelah melakukan pembayaran billing, mohon langsung mengunggah bukti <strong>BPN (Bukti Penerimaan Negara)</strong> beserta nomor NTPN ke tautan portal di bawah ini agar kami dapat memantau respon penjaluran Bea Cukai:</p>

            <p style="text-align: center; margin: 22px 0;">
                <a href="{{ $portalUploadUrl }}" style="display: inline-block; background: #0284c7; color: #ffffff; text-decoration: none; font-weight: 700; padding: 12px 24px; border-radius: 10px; font-size: 14px;">
                    Upload BPN Pembayaran Billing di Portal
                </a>
            </p>

            <p style="font-size: 12px; color: #64748b;">Tautan langsung: <a href="{{ $portalUploadUrl }}">{{ $portalUploadUrl }}</a></p>
        </div>
    </div>
</body>
</html>
