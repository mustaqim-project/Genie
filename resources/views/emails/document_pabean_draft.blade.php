@php
    $company = \App\Support\CompanyProfile::get();
    $docTypeSlug = ($shipment->type ?? 'IMPORT') === 'EXPORT' ? 'peb' : 'pib';
    $customsPdfUrl = !empty($shipment?->id)
        ? \Illuminate\Support\Facades\URL::temporarySignedRoute('public.pdf.customs', now()->addDays(30), ['id' => $shipment->id, 'type' => $docTypeSlug])
        : '#';
    $portDisplay = $shipment->pelabuhan_bongkar ?? $shipment->port_of_discharge ?? $shipment->pelabuhan_muat ?? $shipment->port_of_loading ?? '-';
    $billingTotal = (float) ($shipment->ceisaDocument?->total_billing ?? $shipment->total_billing ?? 0);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfirmasi &amp; Approval Draft Dokumen Pabean PIB/PEB</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f5f5f7; color: #1c1c1e; margin: 0; padding: 24px 12px; line-height: 1.55;">
    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f5f5f7;">
        <tr>
            <td align="center">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; border: 1px solid #e5e5ea; overflow: hidden;">
                    <tr>
                        <td style="border-top: 4px solid #047857; border-bottom: 1px solid #e5e5ea; padding: 22px 28px;">
                            <h1 style="margin: 0; font-size: 17px; font-weight: 700; color: #0f172a;">{{ $company['name'] }}</h1>
                            <p style="margin: 4px 0 0; font-size: 12px; color: #475569;">Divisi Dokumen Kepabeanan &bull; Integrasi CEISA 4.0</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 28px;">
                            @if(!empty($customBody))
                                <div style="white-space: pre-wrap; font-size: 13.5px; line-height: 1.65; color: #334155; margin-bottom: 20px;">
                                    {!! nl2br(e($customBody)) !!}
                                </div>
                            @else
                                <p style="margin: 0 0 10px; font-size: 14.5px; font-weight: 600; color: #0f172a;">Yth. Tim Import-Export {{ $shipment->client->nama_perusahaan ?? $shipment->client->name ?? 'Perusahaan Mitra' }},</p>
                                <p style="margin: 0 0 18px; font-size: 13.5px; color: #475569;">
                                    Tim Dokumen kami telah menyelesaikan penyusunan Draft Pemberitahuan Pabean (PIB/PEB) untuk kargo Anda. Mohon diperiksa dan diberikan konfirmasi persetujuan sebelum kami kirim ke sistem CEISA 4.0 Bea Cukai:
                                </p>
                            @endif

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #fffbeb; border: 1px solid #fde68a; border-left: 4px solid #d97706; border-radius: 8px; margin-bottom: 18px;">
                                <tr>
                                    <td style="padding: 12px 14px; font-size: 12.5px; color: #78350f;">
                                        <strong>Penting:</strong> Pastikan Pos Tarif HS Code, uraian barang, valuta CIF/FOB, dan nomor perizinan (jika lartas) sudah sesuai dengan Invoice, Packing List, dan B/L atau AWB asli.
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e5e5ea; border-radius: 10px; font-size: 13px; margin-bottom: 22px;">
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Nomor Pengajuan (Aju)</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 700; font-family: 'Courier New', Courier, monospace; color: #0f172a;">{{ $shipment->ceisaDocument?->nomor_aju ?? $shipment->nomor_aju ?? 'DRAFT-AJU' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Jenis Dokumen</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $shipment->type == 'EXPORT' ? 'PEB (Pemberitahuan Ekspor Barang)' : 'PIB (Pemberitahuan Impor Barang)' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Nomor B/L / Master AWB</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $shipment->nomor_bl_awb ?? $shipment->bl_number ?? $shipment->m_awb ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; color: #64748b;">Pelabuhan Bongkar / Muat</td>
                                    <td style="padding: 9px 14px; border-bottom: 1px solid #e5e5ea; text-align: right; font-weight: 600; color: #0f172a;">{{ $portDisplay }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 9px 14px; color: #64748b;">Estimasi Pungutan Bea &amp; Pajak</td>
                                    <td style="padding: 9px 14px; text-align: right; font-weight: 700; color: #047857;">Rp {{ number_format($billingTotal, 0, ',', '.') }}</td>
                                </tr>
                            </table>

                            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                                <tr>
                                    <td align="center">
                                        <a href="{{ $customsPdfUrl }}" style="display: inline-block; background-color: #047857; color: #ffffff; text-decoration: none; padding: 11px 26px; border-radius: 8px; font-weight: 600; font-size: 13.5px;">
                                            Review &amp; Unduh Lembar Draft PDF
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f8fafc; border-top: 1px solid #e5e5ea; padding: 16px 28px; text-align: center; font-size: 12px; color: #64748b;">
                            <p style="margin: 0 0 4px;">Jika data sudah sesuai, balas email ini dengan format: <strong>"DRAFT APPROVED UNTUK SUBMIT"</strong>.</p>
                            <p style="margin: 0; font-weight: 600; color: #334155;">{{ $company['name'] }} &bull; {{ $company['phone'] }} &bull; {{ $company['email'] }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>