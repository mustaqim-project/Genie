<?php

namespace App\Services\Finance;

use App\Models\ClientInvoice;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InvoicePdfBundleService
{
    /**
     * Kumpulkan semua dokumen project yang dapat dipilih sebagai lampiran dalam 1 PDF Invoice.
     *
     * @return array<string, array{label:string,items:array<int, array<string, mixed>>}>
     */
    public function collectAvailableAttachments(ClientInvoice $invoice): array
    {
        $invoice->loadMissing([
            'client',
            'taxInvoices',
            'shipment.client',
            'shipment.ceisaDocument',
            'shipment.documents',
            'shipment.doDocuments',
            'shipment.doPaymentRequests',
            'shipment.expenseRequests',
        ]);

        $shipment = $invoice->shipment;
        $groups = [
            'tax' => ['label' => 'Faktur Pajak Project & e-Faktur Coretax', 'items' => []],
            'customs_generated' => ['label' => 'Dokumen Pabean Sistem (PDF PIB / PEB / Billing)', 'items' => []],
            'customs_uploaded' => ['label' => 'Berkas Upload PIB / PEB & Kepabeanan', 'items' => []],
            'do_and_costs' => ['label' => 'Dokumen DO, Bukti Bayar & Pengeluaran Project', 'items' => []],
        ];

        // 1. Faktur Pajak Project & e-Faktur Coretax (terkait Invoice & Shipment)
        $taxList = collect($invoice->taxInvoices ?? [])
            ->merge($shipment?->taxInvoices ?? [])
            ->unique('id')
            ->values();

        foreach ($taxList as $pti) {
            $hasFile = !empty($pti->efaktur_file_path) && Storage::disk('private')->exists($pti->efaktur_file_path);
            $groups['tax']['items'][] = [
                'key' => 'tax_invoice:' . $pti->id,
                'title' => 'Faktur Pajak ' . $pti->tax_direction . ($pti->nomor_faktur_pajak ? " ({$pti->nomor_faktur_pajak})" : ''),
                'subtitle' => trim(($pti->status_label ?? $pti->reporting_status) . ' • Masa ' . ($pti->masa_pajak ?? '-') . ($hasFile ? ' • File Coretax' : ' • Data Tercatat')),
                'filename' => $pti->efaktur_file_name ?: ('efaktur_' . ($pti->nomor_faktur_pajak ?: $pti->id)),
                'ext' => $hasFile ? strtolower(pathinfo((string) ($pti->efaktur_file_name ?: $pti->efaktur_file_path), PATHINFO_EXTENSION)) : 'coretax_data',
                'file_path' => $hasFile ? $pti->efaktur_file_path : null,
                'model' => $pti,
            ];
        }

        // 2. Dokumen Sistem Generate (PDF PIB BC 2.0, PDF PEB BC 3.0, Billing MPN)
        if ($shipment) {
            $isExport = $shipment->jenis_layanan === 'EKSPORT_BC30';
            $groups['customs_generated']['items'][] = [
                'key' => $isExport ? 'system:peb' : 'system:pib',
                'title' => $isExport ? 'PDF PEB BC 3.0 (Sistem)' : 'PDF PIB BC 2.0 (Sistem)',
                'subtitle' => trim(($shipment->project_no ?? '-') . ($shipment->ceisaDocument?->nomor_aju ? ' • Aju ' . $shipment->ceisaDocument->nomor_aju : '')),
                'filename' => ($isExport ? 'PEB-BC30-' : 'PIB-BC20-') . ($shipment->shipment_number ?? $shipment->project_no) . '.pdf',
                'ext' => 'system_view',
                'file_path' => null,
                'shipment' => $shipment,
                'view_name' => $isExport ? 'pdf.peb' : 'pdf.pib',
            ];

            if (!empty($shipment->ceisaDocument?->kode_billing) && view()->exists('pdf.billing_mpn')) {
                $groups['customs_generated']['items'][] = [
                    'key' => 'system:billing',
                    'title' => 'Billing Pabean MPN G3 (Sistem)',
                    'subtitle' => 'Kode Billing: ' . $shipment->ceisaDocument->kode_billing,
                    'filename' => 'BILLING-MPN-' . $shipment->ceisaDocument->kode_billing . '.pdf',
                    'ext' => 'system_view',
                    'file_path' => null,
                    'shipment' => $shipment,
                    'view_name' => 'pdf.billing_mpn',
                ];
            }

            // 3. Berkas Upload untuk PIB/PEB & Kepabeanan (ShipmentDocument)
            foreach ($shipment->documents as $sd) {
                if (empty($sd->file_path) || !Storage::disk('private')->exists($sd->file_path)) {
                    continue;
                }
                $filename = $sd->nama_file ?: basename($sd->file_path);
                $groups['customs_uploaded']['items'][] = [
                    'key' => 'shipment_doc:' . $sd->id,
                    'title' => $sd->title_label ?? $sd->jenis_dokumen,
                    'subtitle' => trim(($sd->jenis_dokumen ?? 'DOKUMEN') . ($sd->nomor_dokumen ? " • No. {$sd->nomor_dokumen}" : '') . ' • ' . $filename),
                    'filename' => $filename,
                    'ext' => strtolower(pathinfo($filename, PATHINFO_EXTENSION)),
                    'file_path' => $sd->file_path,
                ];
            }

            // 4. Dokumen DO, Bukti Pembayaran & Biaya Pengeluaran
            foreach ($shipment->doDocuments as $dd) {
                if (empty($dd->file_path) || !Storage::disk('private')->exists($dd->file_path)) {
                    continue;
                }
                $filename = $dd->original_filename ?: basename($dd->file_path);
                $groups['do_and_costs']['items'][] = [
                    'key' => 'do_doc:' . $dd->id,
                    'title' => $dd->title ?: $dd->doc_category,
                    'subtitle' => $dd->doc_category . ' • ' . $filename,
                    'filename' => $filename,
                    'ext' => strtolower(pathinfo($filename, PATHINFO_EXTENSION)),
                    'file_path' => $dd->file_path,
                ];
            }

            foreach ($shipment->doPaymentRequests as $dp) {
                if (!empty($dp->payment_proof_path) && Storage::disk('private')->exists($dp->payment_proof_path)) {
                    $filename = basename($dp->payment_proof_path);
                    $groups['do_and_costs']['items'][] = [
                        'key' => 'do_pay_proof:' . $dp->id,
                        'title' => 'Bukti Pembayaran DO (' . $dp->request_no . ')',
                        'subtitle' => 'Rp ' . number_format((float) $dp->amount_idr, 0, ',', '.') . ' • ' . $filename,
                        'filename' => $filename,
                        'ext' => strtolower(pathinfo($filename, PATHINFO_EXTENSION)),
                        'file_path' => $dp->payment_proof_path,
                    ];
                }
            }

            foreach ($shipment->expenseRequests as $er) {
                if (!empty($er->payment_proof_path) && Storage::disk('private')->exists($er->payment_proof_path)) {
                    $filename = basename($er->payment_proof_path);
                    $groups['do_and_costs']['items'][] = [
                        'key' => 'expense_proof:' . $er->id,
                        'title' => 'Bukti Bayar Biaya (' . $er->request_no . ')',
                        'subtitle' => $er->category . ' • Rp ' . number_format((float) $er->amount_idr, 0, ',', '.'),
                        'filename' => $filename,
                        'ext' => strtolower(pathinfo($filename, PATHINFO_EXTENSION)),
                        'file_path' => $er->payment_proof_path,
                    ];
                }
                if (!empty($er->attachment_path) && Storage::disk('private')->exists($er->attachment_path)) {
                    $filename = basename($er->attachment_path);
                    $groups['do_and_costs']['items'][] = [
                        'key' => 'expense_att:' . $er->id,
                        'title' => 'Lampiran Tagihan Biaya (' . $er->request_no . ')',
                        'subtitle' => $er->category . ' • ' . $filename,
                        'filename' => $filename,
                        'ext' => strtolower(pathinfo($filename, PATHINFO_EXTENSION)),
                        'file_path' => $er->attachment_path,
                    ];
                }
            }
        }

        if (!empty($invoice->proof_file_path) && Storage::disk('private')->exists($invoice->proof_file_path)) {
            $filename = basename($invoice->proof_file_path);
            $groups['do_and_costs']['items'][] = [
                'key' => 'invoice_proof:' . $invoice->id,
                'title' => 'Bukti Pembayaran Invoice (' . ($invoice->invoice_number ?? $invoice->invoice_no) . ')',
                'subtitle' => $filename,
                'filename' => $filename,
                'ext' => strtolower(pathinfo($filename, PATHINFO_EXTENSION)),
                'file_path' => $invoice->proof_file_path,
            ];
        }

        return array_filter($groups, static fn (array $g) => count($g['items']) > 0);
    }

    /**
     * Siapkan payload render untuk lampiran-lampiran yang dipilih user ke dalam 1 PDF Invoice.
     *
     * @param  array<int, string>  $selectedKeys
     * @return array<int, array<string, mixed>>
     */
    public function prepareSelectedBundleEntries(ClientInvoice $invoice, array $selectedKeys): array
    {
        $selectedSet = array_values(array_unique(array_filter(array_map('strval', $selectedKeys))));
        if ($selectedSet === []) {
            return [];
        }

        $flatMap = [];
        foreach ($this->collectAvailableAttachments($invoice) as $group) {
            foreach ($group['items'] as $item) {
                $flatMap[$item['key']] = $item;
            }
        }

        $entries = [];
        foreach ($selectedSet as $key) {
            if (!isset($flatMap[$key])) {
                continue;
            }
            $entries[] = $this->renderEntry($flatMap[$key]);
        }

        return $entries;
    }

    /**
     * Ubah satu item lampiran menjadi struktur siap-render untuk view PDF konsolidasi.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function renderEntry(array $item): array
    {
        $base = [
            'key' => $item['key'],
            'title' => $item['title'],
            'subtitle' => $item['subtitle'] ?? '',
            'filename' => $item['filename'] ?? '-',
            'kind' => 'other',
            'page_images' => [],
            'data_uri' => null,
            'extracted_text' => null,
            'html_style' => null,
            'html_body' => null,
            'tax_meta' => null,
        ];

        // 1. Dokumen sistem generated (PDF PIB / PDF PEB / Billing MPN)
        if (($item['ext'] ?? '') === 'system_view' && !empty($item['view_name']) && !empty($item['shipment'])) {
            $shipment = $item['shipment'];
            $shipment->loadMissing(['client', 'ceisaDocument', 'items.customsDocuments', 'itemCustomsDocuments', 'documents']);
            $rawHtml = view($item['view_name'], ['shipment' => $shipment, 'isPdf' => true])->render();
            $parsed = $this->extractBodyAndStyles($rawHtml);
            $base['kind'] = 'system_html';
            $base['html_style'] = $parsed['style'];
            $base['html_body'] = $parsed['body'];
            return $base;
        }

        // 2. Metadata Faktur Pajak Coretax (jika belum ada file fisik atau XML/CSV)
        if (isset($item['model'])) {
            $pti = $item['model'];
            $base['tax_meta'] = [
                'direction' => $pti->tax_direction,
                'kode_transaksi' => $pti->faktur_kode_transaksi,
                'nomor_faktur_pajak' => $pti->nomor_faktur_pajak ?: '-',
                'tanggal_faktur' => $pti->tanggal_faktur?->format('d/m/Y') ?? '-',
                'masa_pajak' => $pti->masa_pajak ?? '-',
                'npwp' => $pti->npwp_lawan_transaksi ?? '-',
                'nama' => $pti->nama_lawan_transaksi ?? '-',
                'dpp' => (float) $pti->dpp_idr,
                'dpp_lain' => (float) $pti->dpp_nilai_lain_idr,
                'ppn' => (float) $pti->ppn_idr,
                'status' => $pti->status_label,
                'coretax_reference' => $pti->coretax_reference ?: '-',
                'reported_at' => $pti->reported_at?->format('d/m/Y H:i') ?? '-',
            ];
        }

        $filePath = $item['file_path'] ?? null;
        if (!$filePath || !Storage::disk('private')->exists($filePath)) {
            $base['kind'] = $base['tax_meta'] ? 'tax_card' : 'other';
            return $base;
        }

        $fullPath = Storage::disk('private')->path($filePath);
        $ext = strtolower((string) ($item['ext'] ?? pathinfo($fullPath, PATHINFO_EXTENSION)));

        // 3. Gambar (JPG/PNG/WEBP/GIF)
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $raw = @file_get_contents($fullPath);
            if ($raw !== false) {
                $mime = $ext === 'jpg' ? 'jpeg' : $ext;
                $base['kind'] = 'image';
                $base['data_uri'] = 'data:image/' . $mime . ';base64,' . base64_encode($raw);
                return $base;
            }
        }

        // 4. XML / CSV / TXT (khususnya e-Faktur Coretax XML/CSV)
        if (in_array($ext, ['xml', 'csv', 'txt'], true)) {
            $rawText = @file_get_contents($fullPath);
            $base['kind'] = $base['tax_meta'] ? 'tax_card' : 'text';
            $base['extracted_text'] = Str::limit((string) $rawText, 4500);
            return $base;
        }

        // 5. File PDF (PDF e-Faktur Coretax, BL PDF, Packing List PDF, SPPB PDF, dll)
        if ($ext === 'pdf') {
            $pageImages = $this->renderPdfPagesToImages($fullPath);
            if ($pageImages !== []) {
                $base['kind'] = 'pdf_images';
                $base['page_images'] = $pageImages;
                return $base;
            }

            $base['kind'] = $base['tax_meta'] ? 'tax_card_with_pdf' : 'pdf';
            if (class_exists(\Smalot\PdfParser\Parser::class)) {
                try {
                    $parser = new \Smalot\PdfParser\Parser();
                    $parsed = $parser->parseFile($fullPath);
                    $text = trim($parsed->getText());
                    $base['extracted_text'] = $text !== '' ? Str::limit($text, 4500) : 'Dokumen PDF visual (scan/binary) terlampir pada arsip digital GENIE.';
                } catch (\Throwable) {
                    $base['extracted_text'] = 'Berkas PDF terlampir pada arsip digital GENIE.';
                }
            }
            return $base;
        }

        return $base;
    }

    /**
     * Konversi halaman PDF menjadi gambar PNG Data URI bila Imagick tersedia di server.
     *
     * @return array<int, string>
     */
    protected function renderPdfPagesToImages(string $pdfPath): array
    {
        if (!extension_loaded('imagick') || !class_exists(\Imagick::class)) {
            return [];
        }

        $images = [];
        try {
            $imagick = new \Imagick();
            $imagick->setResolution(140, 140);
            $imagick->readImage($pdfPath);
            $pageCount = min(10, $imagick->getNumberImages());
            for ($i = 0; $i < $pageCount; $i++) {
                $imagick->setIteratorIndex($i);
                $imagick->setImageFormat('png');
                $blob = $imagick->getImageBlob();
                if ($blob !== '') {
                    $images[] = 'data:image/png;base64,' . base64_encode($blob);
                }
            }
            $imagick->clear();
            $imagick->destroy();
        } catch (\Throwable) {
            return [];
        }

        return $images;
    }

    /**
     * Ekstrak tag <style> dan isi <body> dari template PDF Laravel agar dapat disisipkan bersih ke 1 PDF.
     *
     * @return array{style:string,body:string}
     */
    protected function extractBodyAndStyles(string $rawHtml): array
    {
        $styles = '';
        if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $rawHtml, $matches)) {
            $joined = implode("\n", $matches[1]);
            // Hapus @page global agar margin invoice utama tetap terjaga rapi
            $joined = preg_replace('/@page\s*\{[^}]*\}/is', '', $joined) ?? $joined;
            // Scope selector body/html ke wrapper .inv-bundle-system-doc agar CSS invoice utama tidak tertimpa
            $joined = preg_replace('/(^|[\},])\s*(html|body)(\s*[\{,:.\s])/im', '$1 .inv-bundle-system-doc$3', $joined) ?? $joined;
            $styles = $joined;
        }

        $body = $rawHtml;
        if (preg_match('/<body\b[^>]*>(.*?)<\/body>/is', $rawHtml, $bodyMatch)) {
            $body = $bodyMatch[1];
        }

        // Hapus .no-print-bar jika view menyertakannya
        $body = preg_replace('/<div[^>]*class="[^"]*no-print-bar[^"]*"[^>]*>.*?<\/div>/is', '', $body) ?? $body;

        return [
            'style' => trim($styles),
            'body' => trim($body),
        ];
    }
}
