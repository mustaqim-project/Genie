<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kode Verifikasi 2FA - Genie ERP</title>
</head>
<body style="margin: 0; padding: 0; background-color: #0B1120; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #F8FAFC;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #0B1120; padding: 36px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 540px; background-color: #111827; border: 1px solid #1E293B; border-radius: 16px; overflow: hidden;">
                    <tr>
                        <td style="padding: 28px 28px 20px; text-align: center; border-bottom: 1px solid #1E293B;">
                            <div style="display: inline-block; width: 42px; height: 42px; line-height: 42px; background-color: #0284C7; border-radius: 10px; color: #ffffff; font-weight: 800; font-size: 22px; text-align: center;">
                                G
                            </div>
                            <h1 style="margin: 12px 0 4px; font-size: 18px; font-weight: 700; color: #ffffff; letter-spacing: -0.02em;">Genie ERP</h1>
                            <p style="margin: 0; font-size: 12px; color: #94A3B8; font-weight: 500;">Autentikasi Keamanan Dua Langkah (2FA)</p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 28px;">
                            <p style="margin: 0 0 12px; font-size: 14.5px; color: #E2E8F0; line-height: 1.5;">
                                Halo, <strong>{{ $user->name }}</strong>,
                            </p>
                            <p style="margin: 0 0 20px; font-size: 13px; color: #94A3B8; line-height: 1.6;">
                                Kami menerima permintaan masuk ke akun Genie ERP Anda. Gunakan kode verifikasi di bawah ini untuk menyelesaikan proses login:
                            </p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #030712; border: 1px solid #1E293B; border-radius: 12px; margin-bottom: 20px;">
                                <tr>
                                    <td style="padding: 22px; text-align: center;">
                                        <div style="font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.12em; color: #38BDF8; margin-bottom: 8px;">
                                            Kode Verifikasi 6-Digit
                                        </div>
                                        <div style="font-family: 'Courier New', Courier, monospace; font-size: 36px; font-weight: 800; letter-spacing: 10px; color: #ffffff;">
                                            {{ $otpCode }}
                                        </div>
                                        <div style="font-size: 11.5px; color: #94A3B8; margin-top: 8px;">
                                            Berlaku selama 10 menit &bull; Sekali pakai
                                        </div>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin: 0 0 18px; font-size: 12px; color: #94A3B8; line-height: 1.6;">
                                <strong style="color: #F59E0B;">Peringatan Keamanan:</strong> Jangan membagikan kode ini kepada siapa pun, termasuk staf IT atau pimpinan.
                            </p>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #0F172A; border: 1px solid #1E293B; border-radius: 10px; font-size: 11.5px; color: #94A3B8;">
                                <tr>
                                    <td style="padding: 9px 12px; border-bottom: 1px solid #1E293B;"><strong>Alamat IP</strong></td>
                                    <td style="padding: 9px 12px; border-bottom: 1px solid #1E293B; font-family: 'Courier New', Courier, monospace; text-align: right; color: #E2E8F0;">{{ $ipAddress }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 12px;"><strong>Waktu Permintaan</strong></td>
                                    <td style="padding: 9px 12px; text-align: right; color: #E2E8F0;">{{ now()->timezone('Asia/Jakarta')->format('d M Y, H:i:s') }} WIB</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 20px 28px; background-color: #030712; border-top: 1px solid #1E293B; text-align: center; font-size: 11.5px; color: #64748B;">
                            <p style="margin: 0 0 6px;">
                                Jika Anda tidak merasa melakukan percobaan masuk ini, segera ubah kata sandi Anda atau hubungi Administrator Sistem.
                            </p>
                            <p style="margin: 0; color: #475569;">
                                &copy; {{ date('Y') }} PT Agung Trans Solusindo &bull; Genie ERP
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
