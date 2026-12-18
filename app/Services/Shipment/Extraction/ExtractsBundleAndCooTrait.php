<?php

namespace App\Services\Shipment\Extraction;

use App\Models\CeisaReference;
use App\Models\Client;
use App\Models\ClientHsCode;
use App\Models\ShippingVendor;
use App\Models\TaxRule;
use App\Services\Ceisa\CeisaHsCodeService;
use App\Services\Ceisa\CeisaKursService;
use App\Services\Security\DocumentUploadGuard;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

trait ExtractsBundleAndCooTrait
{
    /**
     * Pisahkan teks bundle menjadi segmen B/L (pengangkut), Invoice (PIB komersial & item), Packing List, dan COO.
     * Mendukung baik berkas terpisah (BL.pdf, Invoice.pdf, PL.pdf) maupun PDF multi-halaman gabungan.
     *
     * @param  array<int, array<string, mixed>>  $filesData
     * @return array{bl_text:string,invoice_text:string,packing_text:string,coo_text:string}
     */
    protected function extractDocumentSections(array $filesData): array
    {
        $buckets = [
            'bl_text' => [],
            'invoice_text' => [],
            'packing_text' => [],
            'coo_text' => [],
        ];

        $mapDocTypeToBucket = static function (?string $docType): ?string {
            return match (strtoupper((string) $docType)) {
                'BL', 'BOOKING_RECEIPT', 'DO' => 'bl_text',
                'INV' => 'invoice_text',
                'PL' => 'packing_text',
                'COO' => 'coo_text',
                default => null,
            };
        };

        foreach ($filesData as $f) {
            $rawText = (string) ($f['text'] ?? '');
            if (trim($rawText) === '') {
                continue;
            }

            $docType = strtoupper((string) ($f['doc_type'] ?? 'ETC'));
            $defaultBucket = $mapDocTypeToBucket($docType);
            $pages = $f['pages'] ?? [];

            // Jika PDF memiliki > 1 halaman, klasifikasikan setiap halaman secara terpisah (menghindari judul di bawah halaman seperti Invoice/PL Evergreen)
            if (is_array($pages) && count($pages) > 1) {
                foreach ($pages as $pageText) {
                    $pt = trim((string) $pageText);
                    if ($pt === '') {
                        continue;
                    }
                    $pageType = $this->classifyBundleFile('', $pt)['doc_type'];
                    $pageBucket = $mapDocTypeToBucket($pageType) ?? $defaultBucket ?? 'bl_text';
                    $buckets[$pageBucket][] = $pt;
                }
                continue;
            }

            $lines = preg_split('/\r?\n/', $rawText) ?: [];

            $hasEmbeddedHeaders = (bool) preg_match(
                '/^\s*(?:COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|TAX\s+INVOICE|PACKING\s+LIST|WEIGHT\s+LIST|BILL\s+OF\s+LADING|OCEAN\s+BILL\s+OF\s+LADING|AIR\s+WAYBILL|CERTIFICATE\s+OF\s+ORIGIN|OVERLEAF\s+NOTES)\b/imu',
                $rawText
            );

            if (!$hasEmbeddedHeaders) {
                if ($defaultBucket) {
                    $buckets[$defaultBucket][] = $rawText;
                }
                continue;
            }

            $currentBucket = $defaultBucket ?? 'bl_text';
            $perSection = [
                'bl_text' => [],
                'invoice_text' => [],
                'packing_text' => [],
                'coo_text' => [],
            ];
            $recentNonEmpty = [];

            foreach ($lines as $line) {
                $trimmed = trim($line);
                $nextBucket = null;

                if (preg_match('/^\s*(?:COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|TAX\s+INVOICE|FAKTUR\s+PENJUALAN)\b/iu', $line)) {
                    $nextBucket = 'invoice_text';
                } elseif (preg_match('/^\s*(?:PACKING\s+LIST|WEIGHT\s+LIST|PACKING\s*&\s*WEIGHT\s+LIST)\b/iu', $line)) {
                    $nextBucket = 'packing_text';
                } elseif (preg_match('/^\s*(?:BILL\s+OF\s+LADING|OCEAN\s+BILL\s+OF\s+LADING|MASTER\s+BILL\s+OF\s+LADING|HOUSE\s+BILL\s+OF\s+LADING|AIR\s+WAYBILL|SEA\s+WAYBILL)\b/iu', $line)) {
                    $nextBucket = 'bl_text';
                } elseif (preg_match('/^\s*(?:CERTIFICATE\s+OF\s+ORIGIN|ASEAN[\-\s]*CHINA\s+FREE\s+TRADE|OVERLEAF\s+NOTES)\b/iu', $line)) {
                    $nextBucket = 'coo_text';
                }

                if ($nextBucket !== null && $nextBucket !== $currentBucket) {
                    $currentBucket = $nextBucket;
                    // Bawa 1-2 baris kop perusahaan tepat di atas judul Invoice/Packing List jika ada
                    if (in_array($currentBucket, ['invoice_text', 'packing_text'], true) && !empty($recentNonEmpty)) {
                        foreach (array_slice($recentNonEmpty, -2) as $headerLine) {
                            if (!preg_match('/^(?:B\/L|BILL\s+OF|VESSEL|CONTAINER|TOTAL|SUBTOTAL|PAGE|ATTACHED|M\.?V\.?|\([^)]*\)|\d+\s+)/iu', $headerLine) && !preg_match('/\b(?:B\/L\s*NO|ATTACHED\s+LIST|SHIPPING\s+AGENCY|JAKARTA\s+OFFICE)\b/iu', $headerLine)) {
                                $perSection[$currentBucket][] = $headerLine;
                            }
                        }
                    }
                }

                $perSection[$currentBucket][] = $line;
                if ($trimmed !== '') {
                    $recentNonEmpty[] = $trimmed;
                    if (count($recentNonEmpty) > 3) {
                        array_shift($recentNonEmpty);
                    }
                }
            }

            foreach ($perSection as $bKey => $bLines) {
                $joined = trim(implode("\n", $bLines));
                if ($joined !== '') {
                    $buckets[$bKey][] = $joined;
                }
            }
        }

        return [
            'bl_text' => implode("\n", $buckets['bl_text']),
            'invoice_text' => implode("\n", $buckets['invoice_text']),
            'packing_text' => implode("\n", $buckets['packing_text']),
            'coo_text' => implode("\n", $buckets['coo_text']),
        ];
    }

    /**
     * Ekstrak & klasifikasi seluruh file bundle (mendukung multi-file & arsip ZIP)
     * 100% deterministik tanpa AI.
     *
     * @return array{combined_text:string,file_names:array<int,string>,bundle_files_detected:array<int,array<string,mixed>>,has_image_only:bool}
     */
    protected function expandAndClassifyBundle(array $files, bool $includeVisionImages = false): array
    {
        $combinedText = '';
        $fileNames = [];
        $bundleFilesDetected = [];
        $filesData = [];
        $hasImageOnly = false;
        $tempDirs = [];
        $seenContentHashes = [];

        $flatFiles = [];
        foreach ($files as $key => $item) {
            if (is_array($item) && isset($item['path'])) {
                $flatFiles[] = [
                    'key' => (string) ($item['doc_type'] ?? $key),
                    'file' => (string) $item['path'],
                    'orig_name' => isset($item['name']) && trim((string) $item['name']) !== '' ? (string) $item['name'] : null,
                ];
            } elseif (is_array($item)) {
                foreach ($item as $subIdx => $subFile) {
                    if (is_array($subFile) && isset($subFile['path'])) {
                        $flatFiles[] = [
                            'key' => (string) ($subFile['doc_type'] ?? ($key . '_' . $subIdx)),
                            'file' => (string) $subFile['path'],
                            'orig_name' => isset($subFile['name']) && trim((string) $subFile['name']) !== '' ? (string) $subFile['name'] : null,
                        ];
                    } else {
                        $flatFiles[] = ['key' => $key . '_' . $subIdx, 'file' => $subFile, 'orig_name' => null];
                    }
                }
            } else {
                $flatFiles[] = ['key' => (string) $key, 'file' => $item, 'orig_name' => null];
            }
        }

        try {
            foreach ($flatFiles as $entry) {
                $key = $entry['key'];
                $file = $entry['file'];
                $origName = $entry['orig_name']
                    ?? ($file instanceof UploadedFile ? $file->getClientOriginalName() : (is_string($file) ? basename($file) : 'document'));
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION) ?: (is_string($file) ? pathinfo($file, PATHINFO_EXTENSION) : ''));
                $mime = $file instanceof UploadedFile ? (string) ($file->getClientMimeType() ?: 'application/octet-stream') : (is_string($file) && file_exists($file) ? (string) (@mime_content_type($file) ?: 'application/octet-stream') : 'application/octet-stream');

                // Jika arsip ZIP, validasi keamanan Zip Bomb & ekstrak (dengan Pure-PHP fallback bila ZipArchive tidak aktif)
                if ($ext === 'zip') {
                    $zipPath = $file instanceof UploadedFile ? $file->getRealPath() : (string) $file;
                    if ($zipPath && file_exists($zipPath)) {
                        $zipEntries = \App\Services\Ceisa\CeisaDocumentService::readZipEntriesSafe($zipPath);
                        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_bundle_' . uniqid('', true);
                        @mkdir($tmpDir, 0750, true);
                        $tempDirs[] = $tmpDir;

                        $blockedExtractMimes = [
                            'text/x-php',
                            'application/x-httpd-php',
                            'application/x-php',
                            'text/html',
                            'image/svg+xml',
                            'application/x-dosexec',
                            'application/x-executable',
                            'application/javascript',
                            'text/javascript',
                        ];

                        foreach ($zipEntries as $entryItem) {
                            if ($entryItem['is_dir']) {
                                continue;
                            }
                            $norm = $entryItem['norm'];
                            $baseName = $entryItem['base_name'];
                            if (
                                str_contains($norm, '__MACOSX/')
                                || str_starts_with($baseName, '._')
                                || str_starts_with($baseName, '.')
                                || in_array(strtolower($baseName), ['thumbs.db', 'desktop.ini'], true)
                            ) {
                                continue;
                            }
                            $subExt = $entryItem['ext'];
                            if (!array_key_exists($subExt, DocumentUploadGuard::ALLOWED_BUNDLE_EXTRACT_MIMES)) {
                                continue;
                            }
                            $bytes = $entryItem['bytes'];
                            if ($bytes === '') {
                                continue;
                            }
                            $zipEntryHash = hash('sha256', $bytes);
                            if (isset($seenContentHashes[$zipEntryHash])) {
                                continue;
                            }
                            $seenContentHashes[$zipEntryHash] = true;
                            $subName = $baseName;
                            $inMemMime = DocumentUploadGuard::detectMimeFromBytes($bytes);
                            if ($inMemMime !== '' && in_array($inMemMime, $blockedExtractMimes, true)) {
                                continue;
                            }
                            if (in_array($subExt, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'bmp', 'xlsx', 'xls'], true)) {
                                $validation = DocumentUploadGuard::validateBytes($subExt, $bytes, DocumentUploadGuard::ALLOWED_BUNDLE_EXTRACT_MIMES);
                                if (!$validation['ok']) {
                                    continue;
                                }
                            }

                            $safeDiskName = $entryItem['index'] . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $subName);
                            $extractedPath = $tmpDir . DIRECTORY_SEPARATOR . $safeDiskName;
                            @file_put_contents($extractedPath, $bytes);

                            $extractedRes = $this->extractTextAndPages($extractedPath);
                            $text = $extractedRes['text'];
                            $subMime = (string) (@mime_content_type($extractedPath) ?: 'application/octet-stream');
                            $classified = $this->classifyBundleFile($subName, $text, is_numeric($key) || str_starts_with((string) $key, 'bundle_files') || str_starts_with((string) $key, 'documents') ? null : $key);
                            $isEmptyText = !empty($extractedRes['is_empty_text']);
                            $isImg = in_array($subExt, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true) || $isEmptyText;
                            if ($isEmptyText || (in_array($subExt, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true) && empty($extractedRes['ocr_used']))) {
                                $hasImageOnly = true;
                            }
                            $fileNames[] = $subName;
                            $combinedText .= "\n--- FILE: {$norm} ({$classified['doc_type']}) ---\n" . $text;
                            $pdfPageUrls = ($includeVisionImages && $subExt === 'pdf' && (!empty($extractedRes['needs_vision_render']) || $isEmptyText || !empty($extractedRes['ocr_used'])))
                                ? $this->renderPdfPagesAsDataUrls($extractedPath, 4)
                                : [];
                            $subImageUrl = in_array($subExt, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true)
                                ? $this->buildImageDataUrl($subMime, $bytes)
                                : ($pdfPageUrls[0] ?? null);
                            $filesData[] = [
                                'filename' => $subName,
                                'zip_path' => $norm,
                                'name' => $subName,
                                'mime_type' => $subMime,
                                'doc_type' => $classified['doc_type'],
                                'ceisa_code' => $classified['ceisa_code'] ?? null,
                                'text' => $text,
                                'pages' => $extractedRes['pages'],
                                'ocr_used' => !empty($extractedRes['ocr_used']),
                                'image_data_url' => $subImageUrl,
                                'image_data_urls' => !empty($pdfPageUrls) ? $pdfPageUrls : ($subImageUrl ? [$subImageUrl] : []),
                            ];
                            $bundleFilesDetected[] = array_merge($classified, [
                                'filename' => $subName,
                                'zip_path' => $norm,
                                'folder_path' => str_contains($norm, '/') ? trim(dirname($norm), './') : '',
                                'extension' => $subExt,
                                'text_length' => $isEmptyText ? 0 : strlen(trim($text)),
                                'is_image_only' => $isImg,
                                'ocr_used' => !empty($extractedRes['ocr_used']),
                                'from_zip' => $origName,
                            ]);
                        }
                        continue;
                    }
                }

                $text = '';
                $pages = [];
                $filePath = null;
                $extractedRes = ['is_empty_text' => false, 'ocr_used' => false];
                if ($file instanceof UploadedFile) {
                    $filePath = $file->getRealPath() ?: $file->getPathname();
                    if ($filePath && is_file($filePath)) {
                        $fileHash = @hash_file('sha256', $filePath);
                        if ($fileHash !== false && isset($seenContentHashes[$fileHash])) {
                            continue;
                        }
                        if ($fileHash !== false) {
                            $seenContentHashes[$fileHash] = true;
                        }
                    }
                    $extractedRes = $this->extractTextAndPages($file);
                    $text = $extractedRes['text'];
                    $pages = $extractedRes['pages'];
                } elseif (is_string($file) && file_exists($file)) {
                    $filePath = $file;
                    $fileHash = @hash_file('sha256', $filePath);
                    if ($fileHash !== false && isset($seenContentHashes[$fileHash])) {
                        continue;
                    }
                    if ($fileHash !== false) {
                        $seenContentHashes[$fileHash] = true;
                    }
                    $extractedRes = $this->extractTextAndPages($file);
                    $text = $extractedRes['text'];
                    $pages = $extractedRes['pages'];
                }

                $classified = $this->classifyBundleFile($origName, $text, is_numeric($key) ? null : $key);
                $isEmptyText = !empty($extractedRes['is_empty_text']);
                $isImg = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true) || $isEmptyText;
                if ($isEmptyText || (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true) && empty($extractedRes['ocr_used']))) {
                    $hasImageOnly = true;
                }

                $imageDataUrl = null;
                $imageDataUrls = [];
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true) && $filePath && is_file($filePath) && (filesize($filePath) ?: 0) <= 6 * 1024 * 1024) {
                    $rawBytes = @file_get_contents($filePath);
                    if ($rawBytes !== false) {
                        $detectedMime = @mime_content_type($filePath) ?: $mime;
                        $imageDataUrl = $this->buildImageDataUrl((string) $detectedMime, $rawBytes);
                        if ($imageDataUrl !== null) {
                            $imageDataUrls = [$imageDataUrl];
                        }
                    }
                } elseif ($includeVisionImages && $ext === 'pdf' && $filePath && is_file($filePath) && (!empty($extractedRes['needs_vision_render']) || $isEmptyText || !empty($extractedRes['ocr_used']))) {
                    $imageDataUrls = $this->renderPdfPagesAsDataUrls($filePath, 4);
                    $imageDataUrl = $imageDataUrls[0] ?? null;
                }

                $fileNames[] = $origName;
                $combinedText .= "\n--- FILE: {$origName} ({$classified['doc_type']}) ---\n" . $text;
                $filesData[] = [
                    'filename' => $origName,
                    'name' => $origName,
                    'mime_type' => $mime,
                    'doc_type' => $classified['doc_type'],
                    'ceisa_code' => $classified['ceisa_code'] ?? null,
                    'text' => $text,
                    'pages' => $pages,
                    'ocr_used' => !empty($extractedRes['ocr_used']),
                    'image_data_url' => $imageDataUrl,
                    'image_data_urls' => $imageDataUrls,
                ];
                $bundleFilesDetected[] = array_merge($classified, [
                    'filename' => $origName,
                    'extension' => $ext,
                    'text_length' => $isEmptyText ? 0 : strlen(trim($text)),
                    'is_image_only' => $isImg,
                    'ocr_used' => !empty($extractedRes['ocr_used']),
                    'from_zip' => null,
                ]);
            }
        } finally {
            // Bersihkan folder temp ZIP
            foreach ($tempDirs as $dir) {
                if (is_dir($dir)) {
                    $filesIt = new \RecursiveIteratorIterator(
                        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                        \RecursiveIteratorIterator::CHILD_FIRST
                    );
                    foreach ($filesIt as $f) {
                        $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
                    }
                    @rmdir($dir);
                }
            }
        }

        return [
            'combined_text' => $combinedText,
            'file_names' => $fileNames,
            'bundle_files_detected' => $bundleFilesDetected,
            'files_data' => $filesData,
            'has_image_only' => $hasImageOnly,
        ];
    }

    /**
     * Bangun Data URL base64 untuk payload Vision AI pada file scan/gambar (batas 6 MB).
     */
    protected function buildImageDataUrl(?string $mime, string $bytes): ?string
    {
        if ($bytes === '' || strlen($bytes) > 6 * 1024 * 1024) {
            return null;
        }

        $safeMime = strtolower(trim((string) $mime));
        if (!str_starts_with($safeMime, 'image/')) {
            $safeMime = DocumentUploadGuard::detectMimeFromBytes($bytes) ?: 'image/jpeg';
        }
        if (!str_starts_with($safeMime, 'image/')) {
            return null;
        }

        return "data:{$safeMime};base64," . base64_encode($bytes);
    }

    /**
     * Klasifikasi jenis dokumen kepabeanan & pengiriman 100% deterministik tanpa AI.
     *
     * @return array{
     *     doc_type:string,
     *     doc_label:string,
     *     confidence:int,
     *     ceisa_code?:string,
     *     ceisa_label?:string,
     *     ceisa_category?:string,
     *     nomor_dokumen?:string,
     *     tanggal_dokumen?:string,
     *     placement?:array<string,mixed>,
     *     extracted_fields?:array<string,mixed>
     * }
     */
    public function classifyBundleFile(string $filename, string $text = '', ?string $slotHint = null): array
    {
        $labels = \App\Models\ShipmentDocument::DOC_TYPES;

        if ($slotHint) {
            $hintMap = [
                'bl_file' => 'BL',
                'invoice_file' => 'INV',
                'packing_list_file' => 'PL',
                'coo_file' => 'COO',
                'sc_po_file' => 'SC_PO',
                'insurance_file' => 'INS',
                'booking_file' => 'BOOKING_RECEIPT',
                'lartas_file' => 'LARTAS',
                'do_file' => 'DO',
            ];
            if (isset($hintMap[$slotHint])) {
                $code = $hintMap[$slotHint];
                return ['doc_type' => $code, 'doc_label' => $labels[$code] ?? $code, 'confidence' => 100];
            }
        }

        $fname = strtoupper($filename);
        $sample = strtoupper(substr($text, 0, 5000));

        // Dokumen status/respon kepabeanan CEISA tetap diprioritaskan untuk portal respon
        $statusRules = [
            'SPJM' => ['SPJM', 'JALUR MERAH', 'SURAT PEMBERITAHUAN JALUR MERAH'],
            'SPPB' => ['SPPB', 'SURAT PERSETUJUAN PENGELUARAN BARANG'],
            'NPD' => ['NPD', 'NOTA PERMINTAAN DOKUMEN'],
            'DNP' => ['DNP', 'DEKLARASI NILAI PABEAN'],
            'NHI' => ['NHI', 'NOTA HASIL INTELIJEN'],
            'BERITA_ACARA' => ['BERITA ACARA', 'BA PEMERIKSAAN', 'SLIM'],
        ];
        foreach ($statusRules as $statusCode => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($fname, $kw) || ($sample !== '' && str_contains($sample, $kw))) {
                    return [
                        'doc_type' => $statusCode,
                        'doc_label' => $labels[$statusCode] ?? $statusCode,
                        'confidence' => 95,
                    ];
                }
            }
        }

        // Delegasikan deteksi 72 jenis dokumen pelengkap CEISA 4.0 ke classifier terpusat
        $classified = app(\App\Services\Ceisa\CustomsDocumentClassifierService::class)
            ->classify($filename, $text, false);

        $bundleType = $classified['bundle_doc_type'] ?? 'ETC';
        if ($bundleType === 'INV' && str_contains($sample, 'PACKING LIST') && str_contains($sample, 'NET WEIGHT')) {
            $classified['confidence'] = min(99, max((int) $classified['confidence'], 90));
        }

        return [
            'doc_type' => $bundleType,
            'doc_label' => $labels[$bundleType] ?? $classified['label'],
            'confidence' => (int) ($classified['confidence'] ?? 80),
            'ceisa_code' => $classified['kode_dokumen'],
            'ceisa_label' => $classified['label'],
            'ceisa_category' => $classified['category'],
            'nomor_dokumen' => $classified['nomor_dokumen'],
            'tanggal_dokumen' => $classified['tanggal_dokumen'],
            'placement' => $classified['placement'],
            'extracted_fields' => $classified['extracted_fields'],
        ];
    }

    /**
     * Ekstraksi field tambahan bundle (ETD, COO, SC/PO, Ringkasan Komoditas).
     */
    protected function extractBundleExtras(string $text, array $fileNames, ?Carbon $etaDate = null): array
    {
        $etdDate = null;
        if (preg_match('/\b(?:ETD|ON BOARD DATE|SHIPPED ON BOARD|DATE OF DEPARTURE)[:\s]*(\d{4}[-\/]\d{1,2}[-\/]\d{1,2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{2,4}|\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4})/i', $text, $m)) {
            try {
                $etdDate = Carbon::parse(str_replace('/', '-', trim($m[1])))->format('Y-m-d');
            } catch (\Throwable $e) {
                $etdDate = null;
            }
        }

        $cooNumber = null;
        if (preg_match('/\b(?:REFERENCE\s+NO\.?|REF\.?\s*NO\.?|CERTIFICATE\s+NO\.?|COO\s+NO\.?|SKA\s+NO\.?|FORM\s+[A-Z]{1,4}\s+(?:NO\.?|REF\.?|REFERENCE)|E\-?COO\s+NO\.?)\s*[:\s#\-]*([A-Z0-9\-\/]{6,30})\b/i', $text, $m)) {
            $candCoo = trim($m[1]);
            if (preg_match('/\d/', $candCoo) && !preg_match('/^(?:DATE|OF|ISSUED|THE|PEOPLE|REPUBLIC|CHINA|INDONESIA|REFERENCE|NUMBER)$/i', $candCoo)) {
                $cooNumber = $candCoo;
            }
        }
        if (!$cooNumber && preg_match('/\b(?:CERTIFICATE\s+OF\s+ORIGIN|FORM\s+[A-Z]{1,4}|COO|SKA|E\-?COO)\b[^\r\n]*[\r\n]+\s*(?:REFERENCE\s+NO\.?|REF\.?\s*NO\.?|NO\.?)[\s:：#\-]+([A-Z0-9\-\/]{6,30})/i', $text, $m)) {
            $candCoo = trim($m[1]);
            if (preg_match('/\d/', $candCoo)) {
                $cooNumber = $candCoo;
            }
        }

        $scPoNumber = null;
        if (preg_match('/\b(?:SALES\s+CONTRACT|PURCHASE\s+ORDER|CONTRACT\s*(?:NO\.?|#)|P\/O\s*(?:NO\.?|#)?|S\/C\s*(?:NO\.?|#)?|PO\s*(?:NO\.?|#))[:\s#\-]*([A-Z0-9\-\/]{4,25})\b/i', $text, $m)) {
            $candPo = trim($m[1]);
            if (preg_match('/\d/', $candPo) && !preg_match('/^(?:RTER|DATE|NUMBER|NO|IS)$/i', $candPo)) {
                $scPoNumber = $candPo;
            }
        }

        $commoditySummary = null;
        if (preg_match_all('/(?:DESCRIPTION OF GOODS|COMMODITY|URAIAN BARANG)[:\s]*[\r\n]+\s*([^\r\n]{4,120})/i', $text, $cmMatches)) {
            foreach ($cmMatches[1] as $candSum) {
                $cleanSum = trim((string) preg_replace('/\s+/', ' ', $candSum));
                if (!preg_match('/^(?:MEGA\s+PLAZA|RASUNA\s+SAID|JAKARTA|M\.V\.|CONTAINER\s+NO|SHIPPER|NO\.\s*AND\s+SEAL|\(\d+\)|TEL:|FAX:|E-MAIL:|TOTAL\s+NUMBER)/i', $cleanSum)) {
                    $commoditySummary = $cleanSum;
                    break;
                }
            }
        }

        return [
            'etd_date' => $etdDate,
            'coo_number' => $cooNumber,
            'sc_po_number' => $scPoNumber,
            'commodity_summary' => $commoditySummary,
        ];
    }

    /**
     * API publik untuk membaca nomor referensi & tanggal pengesahan Certification COO / Form E / SKA.
     *
     * @param  array<int, string>  $fileNames
     * @return array{coo_number:?string,coo_date:?string,coo_form_type:?string,coo_origin_country:?string,items:array<int,array<string,string>>}
     */
    public function extractCooMetadata(string $text, array $fileNames = []): array
    {
        return $this->extractCooDetails($text, $fileNames);
    }

    /**
     * Ekstrak metadata & daftar pos HS Code dari Form E / Form D / Form AK / RCEP / COO / SKA (multi-negara).
     *
     * @param  array<int, string>  $fileNames
     * @return array{coo_number:?string,coo_date:?string,coo_form_type:?string,coo_origin_country:?string,items:array<int,array<string,string>>}
     */
    protected function extractCooDetails(string $text, array $fileNames = []): array
    {
        $cooNumber = null;
        $cooDate = null;
        $cooFormType = null;
        $cooOrigin = null;
        $cooItems = [];

        $formPatterns = [
            'FORM E (ACFTA)' => '/\b(?:FORM\s+E|ACFTA|ASEAN[\-\s]*CHINA\s+FREE\s+TRADE)\b/i',
            'FORM D (ATIGA)' => '/\b(?:FORM\s+D|ATIGA|ASEAN\s+TRADE\s+IN\s+GOODS)\b/i',
            'FORM AK (AKFTA)' => '/\b(?:FORM\s+AK|AKFTA|ASEAN[\-\s]*KOREA)\b/i',
            'FORM AI (AIFTA)' => '/\b(?:FORM\s+AI|AIFTA|ASEAN[\-\s]*INDIA)\b/i',
            'FORM IJ (IJEPA)' => '/\b(?:FORM\s+IJ|IJEPA|INDONESIA[\-\s]*JAPAN)\b/i',
            'FORM AANZ' => '/\b(?:FORM\s+AANZ|AANZFTA)\b/i',
            'RCEP COO' => '/\bRCEP\b/i',
            'SKA / COO' => '/\b(?:CERTIFICATE\s+OF\s+ORIGIN|SURAT\s+KETERANGAN\s+ASAL|E\-?COO|原产地|原産地|원산지증명서)\b/iu',
        ];
        foreach ($formPatterns as $label => $pat) {
            if (preg_match($pat, $text)) {
                $cooFormType = $label;
                break;
            }
        }

        if (preg_match('/\b(?:REFERENCE\s+NO\.?|REF\.?\s*NO\.?|CERTIFICATE\s+NO\.?|COO\s+NO\.?|SKA\s+NO\.?|NO\.?\s*SKA)\s*[:\s#\-]*([A-Z0-9\-\/]{6,30})\b/i', $text, $m)) {
            $cand = strtoupper(trim($m[1]));
            if (preg_match('/\d/', $cand) && !preg_match('/^(?:ACFTA|ATIGA|RCEP|FORM|VERIFICATION|ORIGIN|CUSTOMS)$/i', $cand)) {
                $cooNumber = $cand;
            }
        }
        if (!$cooNumber) {
            foreach ($fileNames as $fn) {
                if (preg_match('/\b(?:FE|FD|FA|COO|SKA|FORME)[\s_\-]+([A-Z0-9\-]{6,28})\b/i', pathinfo($fn, PATHINFO_FILENAME), $fm)) {
                    $cooNumber = strtoupper(trim($fm[1]));
                    break;
                }
            }
        }

        // Tanggal penerbitan Form E / COO: prioritaskan Box 12 Certification (lalu Box 11 Declaration), jangan pernah ambil Departure date Box 3
        $cooDate = $this->extractCooCertificationDate($text);

        if (preg_match('/(?:ISSUED\s+IN|PRODUCED\s+IN)\s+([^\r\n(]{3,45})/i', $text, $om)) {
            $cooOrigin = $this->resolveCountryFromText($om[1]);
        }

        // Ekstrak pasangan deskripsi + HS Code dari Form E Box 7 ("PACKAGES OF JOSS PAPER\nHS CODE: 4821. 90")
        $lines = preg_split('/\r?\n/', $text) ?: [];
        $lineCount = count($lines);
        for ($i = 0; $i < $lineCount; $i++) {
            $line = trim($lines[$i]);
            if (preg_match('/\bHS\s*(?:CODE|NO\.?|NUMBER)?\s*[:\s#\-]*([0-9Oo]{4})[\.\s]*([0-9Oo]{2})(?:[\.\s]*([0-9Oo]{2}))?\b/i', $line, $hm)) {
                $d1 = str_ireplace(['O', 'o'], '0', $hm[1]);
                $d2 = str_ireplace(['O', 'o'], '0', $hm[2]);
                $d3 = !empty($hm[3]) ? str_ireplace(['O', 'o'], '0', $hm[3]) : '';
                $digits = $d1 . $d2 . $d3;
                $formattedHs = strlen($digits) >= 8
                    ? substr($digits, 0, 4) . '.' . substr($digits, 4, 2) . '.' . substr($digits, 6, 2)
                    : substr($digits, 0, 4) . '.' . substr($digits, 4, 2) . '.00';

                // Gabungkan 1-3 baris di atasnya sebagai konteks nama barang
                $descParts = [];
                for ($back = 1; $back <= 3 && ($i - $back) >= 0; $back++) {
                    $prev = trim($lines[$i - $back]);
                    if ($prev === '' || preg_match('/^(?:\d+\.|HS\s+CODE|"\w+"|\d+\s*KGS)/i', $prev)) {
                        if (!empty($descParts)) {
                            break;
                        }
                        continue;
                    }
                    $descParts[] = $prev;
                }
                $descContext = strtoupper(trim(implode(' ', array_reverse($descParts))));
                if ($descContext !== '') {
                    $cooItems[] = [
                        'desc' => $descContext,
                        'hs_clean' => $digits,
                        'hs_formatted' => $formattedHs,
                    ];
                }
            }
        }

        return [
            'coo_number' => $cooNumber,
            'coo_date' => $cooDate,
            'coo_form_type' => $cooFormType,
            'coo_origin_country' => $cooOrigin,
            'items' => $cooItems,
        ];
    }

    /**
     * Ekstrak tanggal pengesahan (Box 12 Certification / Box 11 Declaration) pada dokumen Form E / COO / SKA.
     * Tidak pernah mengambil Departure Date (Box 3) ataupun tanggal Invoice (Box 10).
     */
    protected function extractCooCertificationDate(string $text): ?string
    {
        if (trim($text) === '') {
            return null;
        }

        // 1a. Prioritaskan blok setelah header Box 12 Certification ("Certification" / "It is hereby certified...") ke depan agar tidak mundur ke Box 3/Box 10
        if (preg_match_all('/(?:CERTIFICATION\b|IT\s+IS\s+HEREBY\s+CE[A-Z]*)/iu', $text, $certHeaders, PREG_OFFSET_CAPTURE)) {
            foreach ($certHeaders[0] as $marker) {
                $offset = (int) $marker[1];
                $snippet = substr($text, $offset, 550);
                $snippet = preg_replace('/\bOVERLEAF\s+NOTES\b.*/is', '', $snippet) ?? $snippet;
                $parsed = $this->parseCertificationBlockDate($snippet);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        // 1b. Fallback Box 12: 180 karakter tepat di atas "Place and date, signature and stamp of certifying authority"
        if (preg_match_all('/PLACE\s+AND\s+DATE,?\s*SIGNATURE\s+AND\s+STAMP/iu', $text, $placeMarkers, PREG_OFFSET_CAPTURE)) {
            foreach ($placeMarkers[0] as $marker) {
                $offset = (int) $marker[1];
                $start = max(0, $offset - 180);
                $snippet = substr($text, $start, 260);
                $snippet = preg_replace('/^.*\b(?:DEPARTURE\s+DATE|NUMBER,\s*DATE\s+OF\s+INVOICES)\b[^\r\n]*/ims', '', $snippet) ?? $snippet;
                $parsed = $this->parseCertificationBlockDate($snippet);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        // 2. Fallback: blok Box 11 Declaration by the exporter (hingga Box 12 / signature of authorised signatory)
        if (preg_match_all('/(?:DECLARATION\s+BY\s+THE\s+EXPORTER|COMPLY\s+WITH\s+THE\s+ORIGIN\s+REQUIREMENTS)([\s\S]{0,600}?)(?:\b12\.|\bCERTIFICATION\b|\bOVERLEAF\s+NOTES\b|$)/iu', $text, $declMatches)) {
            foreach ($declMatches[1] as $declBlock) {
                $parsed = $this->parseCertificationBlockDate($declBlock);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        // 3. Fallback: label tanggal resmi penerbitan COO / SKA (bukan Departure date / Invoice date)
        if (preg_match('/(?:ISSUED\s+DATE|CERTIFICATION\s+DATE|DATE\s+OF\s+ISSUE|TANGGAL\s+SKA|TANGGAL\s+COO)[\s:]+([A-Z]{2,9}[\.\s]+\d{1,2},?\s*\d{4}|\d{4}[-\/]\d{1,2}[-\/]\d{1,2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{4}|\d{4}\s*年\s*\d{1,2}\s*月\s*\d{1,2}\s*日?)/iu', $text, $dm)) {
            return $this->parseFlexibleDate($dm[1]);
        }

        return null;
    }

    /**
     * Parsing tanggal dari blok Certification / Declaration Form E (toleran terhadap noise stempel OCR seperti "YO_V. 302 2026").
     */
    protected function parseCertificationBlockDate(string $block): ?string
    {
        // 1. Coba format tanggal bersih standar (atau CJK) terlebih dahulu
        if (preg_match('/(\d{4}[-\/\.]\d{1,2}[-\/\.]\d{1,2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{4}|\d{4}\s*年\s*\d{1,2}\s*月\s*\d{1,2}\s*日?|\b\d{1,2}\s+(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\.?\s+20\d{2}\b|\b(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\.?\s+\d{1,2},?\s*20\d{2}\b)/iu', $block, $cleanM)) {
            $parsed = $this->parseFlexibleDate($cleanM[1]);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        // 2. Toleransi OCR stempel merah Box 12 ("China, YO_V. 302 2026" / "HOV. 30, 2026" -> NOV. 30, 2026)
        $monthPatterns = [
            1 => '/^(?:JAN(?:UARY)?|J[A4]N)$/i',
            2 => '/^(?:FEB(?:RUARY)?|F[E3]B)$/i',
            3 => '/^(?:MAR(?:CH)?|M[A4]R)$/i',
            4 => '/^(?:APR(?:IL)?|[A4]PR)$/i',
            5 => '/^MAY$/i',
            6 => '/^JUNE?$/i',
            7 => '/^JULY?$/i',
            8 => '/^AUG(?:UST)?$/i',
            9 => '/^SEPT?(?:EMBER)?$/i',
            10 => '/^(?:OCT(?:OBER)?|0CT(?:OBER)?)$/i',
            11 => '/^(?:[NYMHVWIK][O0Q_]{1,2}V(?:EMBER)?|N[O0]U|NO_?V)$/i',
            12 => '/^(?:[D0]EC(?:EMBER)?)$/i',
        ];

        if (preg_match_all('/\b([A-Z0-9_]{3,10})[\.\s_,]+([0-9OIl]{1,3})[,\.\s_]+(20\d{2})\b/iu', $block, $ocrMatches, PREG_SET_ORDER)) {
            foreach ($ocrMatches as $om) {
                $rawMonth = preg_replace('/[^A-Z0-9]/i', '', $om[1]) ?? '';
                $monthNum = null;
                foreach ($monthPatterns as $num => $pat) {
                    if (preg_match($pat, $rawMonth)) {
                        $monthNum = $num;
                        break;
                    }
                }
                if ($monthNum === null) {
                    continue;
                }

                $dayRaw = preg_replace('/[^0-9]/', '', strtr(strtoupper($om[2]), ['O' => '0', 'L' => '1', 'I' => '1'])) ?? '';
                $yearInt = (int) $om[3];
                $dayInt = (int) $dayRaw;
                if (($dayInt < 1 || $dayInt > 31) && strlen($dayRaw) === 3) {
                    // Koma setelah tanggal 2-digit kadang terbaca angka ekstra akibat garis stempel ("30," -> "302")
                    $dayInt = (int) substr($dayRaw, 0, 2);
                }

                if ($dayInt >= 1 && $dayInt <= 31 && checkdate($monthNum, $dayInt, $yearInt)) {
                    return sprintf('%04d-%02d-%02d', $yearInt, $monthNum, $dayInt);
                }
            }
        }

        return null;
    }

    /**
     * Lengkapi item kargo Invoice/Packing List yang belum memiliki HS Code menggunakan referensi Form E / COO & B/L.
     */
    protected function enrichCargoItemsFromCooAndBl(array $items, array $cooDetails, string $blSource, string $jenisLayanan): array
    {
        $cooItems = $cooDetails['items'] ?? [];
        $cooOrigin = $cooDetails['coo_origin_country'] ?? null;

        // Tangkap fallback HS eksplisit pada B/L ("CANDLES\nHSCODE:340600")
        $blHsEntries = [];
        if (preg_match_all('/([A-Z][A-Z0-9\s\-\/]{2,50})[\r\n]+\s*HS\s*CODE\s*[:\s\-]*([0-9\.]{6,10})/i', $blSource, $bm, PREG_SET_ORDER)) {
            foreach ($bm as $row) {
                $d = preg_replace('/[^0-9]/', '', $row[2]);
                if (strlen($d) >= 6) {
                    $fmt = strlen($d) >= 8 ? substr($d, 0, 4) . '.' . substr($d, 4, 2) . '.' . substr($d, 6, 2) : substr($d, 0, 4) . '.' . substr($d, 4, 2) . '.00';
                    $blHsEntries[] = ['desc' => strtoupper(trim($row[1])), 'hs_clean' => $d, 'hs_formatted' => $fmt];
                }
            }
        }
        $allHsRefs = array_merge($cooItems, $blHsEntries);

        foreach ($items as &$item) {
            if (!empty($cooOrigin) && empty($item['negara_asal']) && $jenisLayanan !== 'EKSPORT_BC30') {
                $item['negara_asal'] = $cooOrigin;
            }
            if ((!empty($item['kode_hs']) && (float) ($item['hs_confidence_score'] ?? 0) >= 0.97) || empty($allHsRefs)) {
                continue;
            }

            $itemDesc = strtoupper(trim((string) ($item['uraian_barang'] ?? '')));
            if ($itemDesc === '') {
                continue;
            }
            $itemTokens = array_values(array_filter(preg_split('/[^A-Z0-9]+/', $itemDesc) ?: [], fn ($t) => strlen($t) >= 2));

            $bestRef = null;
            $bestScore = 0;
            foreach ($allHsRefs as $ref) {
                $refDesc = (string) ($ref['desc'] ?? '');
                if (str_contains($refDesc, $itemDesc)) {
                    $score = 100 + strlen($itemDesc);
                } else {
                    $matches = 0;
                    $longKeywordMatch = false;
                    foreach ($itemTokens as $tok) {
                        if (str_contains($refDesc, $tok)) {
                            $matches++;
                            if (strlen($tok) >= 5 && $refDesc === $tok) {
                                $longKeywordMatch = true;
                            }
                        }
                    }
                    $score = $longKeywordMatch
                        ? 80
                        : (count($itemTokens) > 0 ? (int) round(($matches / count($itemTokens)) * 90) : 0);
                }
                if ($score >= 55 && $score > $bestScore) {
                    $bestScore = $score;
                    $bestRef = $ref;
                }
            }

            if ($bestRef) {
                $tariff = $this->hsCodeService->getTariffAndLartas($bestRef['hs_clean']);
                $item['kode_hs'] = !empty($tariff['code']) ? (string) $tariff['code'] : $bestRef['hs_formatted'];
                $item['hs_confidence_score'] = max((float) ($item['hs_confidence_score'] ?? 0), 0.92);
                $item['hs_legal_basis'] = !empty($cooItems) ? 'Cross-Ref COO/Form E + BTKI 2022' : 'Cross-Ref B/L + BTKI 2022';
                if (!empty($tariff['success'])) {
                    $item['tarif_bm_persen'] = (float) ($tariff['bm'] ?? $item['tarif_bm_persen'] ?? 0);
                    $item['tarif_ppn_persen'] = (float) ($tariff['ppn'] ?? $item['tarif_ppn_persen'] ?? 11.0);
                    $item['tarif_pph_persen'] = (float) ($tariff['pph'] ?? $item['tarif_pph_persen'] ?? 2.5);
                    $item['has_lartas'] = (bool) ($tariff['has_lartas'] ?? false);
                    $item['lartas_info'] = (string) ($tariff['lartas'] ?? 'Non-Lartas');
                }
            }
        }
        unset($item);

        return $items;
    }

    /**
     * Cross-validation deterministik antar dokumen sebelum draft PIB/PEB atau post CEISA.
     *
     * @return array{is_ready:bool,score:int,checks:array<int,array<string,string>>}
     */
    protected function runCrossValidation(array $extracted, array $bundleFiles): array
    {
        $checks = [];
        $types = collect($bundleFiles)->pluck('doc_type')->unique()->values()->all();

        $checks[] = [
            'label' => 'Nomor B/L / AWB',
            'status' => !empty($extracted['bl_number']) ? 'ok' : 'warn',
            'detail' => !empty($extracted['bl_number']) ? $extracted['bl_number'] : 'Belum terbaca dari dokumen - periksa atau isi manual',
        ];
        $checks[] = [
            'label' => 'Commercial Invoice & Nilai',
            'status' => (!empty($extracted['invoice_number']) && ($extracted['total_cif'] ?? 0) > 0) ? 'ok' : 'warn',
            'detail' => ($extracted['invoice_number'] ?? 'Tanpa No Invoice') . ' · ' . ($extracted['currency'] ?? 'USD') . ' ' . number_format((float) ($extracted['total_cif'] ?? 0), 2),
        ];
        $checks[] = [
            'label' => 'Identitas Importir / Eksportir (NPWP)',
            'status' => !empty($extracted['client_npwp']) ? 'ok' : 'warn',
            'detail' => ($extracted['client_name'] ?? '-') . (!empty($extracted['client_npwp']) ? ' (NPWP ' . $extracted['client_npwp'] . ')' : ' - NPWP belum terisi'),
        ];
        $checks[] = [
            'label' => 'Bobot Netto & Bruto',
            'status' => (($extracted['total_bruto'] ?? 0) >= ($extracted['total_netto'] ?? 0) && ($extracted['total_bruto'] ?? 0) > 0) ? 'ok' : 'warn',
            'detail' => 'Netto ' . number_format((float) ($extracted['total_netto'] ?? 0), 2) . ' KG / Bruto ' . number_format((float) ($extracted['total_bruto'] ?? 0), 2) . ' KG',
        ];

        $hasLartas = collect($extracted['items'] ?? [])->contains(fn ($it) => !empty($it['has_lartas']));
        $checks[] = [
            'label' => 'Klasifikasi HS & Lartas (' . count($extracted['items'] ?? []) . ' Item)',
            'status' => !empty($extracted['items']) ? ($hasLartas ? 'warn' : 'ok') : 'warn',
            'detail' => $hasLartas
                ? 'Ada barang terindikasi Lartas - pastikan dokumen LS/PI/SNI dilampirkan'
                : (count($extracted['items'] ?? []) . ' pos barang siap dipetakan ke draft CEISA'),
        ];

        $requiredMandatory = ($extracted['type'] ?? 'IMPORT') === 'EXPORT' ? ['INV', 'PL'] : ['BL', 'INV', 'PL'];
        $missing = array_values(array_diff($requiredMandatory, $types));
        $checks[] = [
            'label' => 'Kelengkapan Bundle Minimal (' . implode(', ', $requiredMandatory) . ')',
            'status' => empty($missing) ? 'ok' : 'warn',
            'detail' => empty($missing) ? 'Lengkap terdeteksi (' . implode(', ', $types) . ')' : 'Belum terdeteksi: ' . implode(', ', $missing),
        ];

        // Cek Duplikasi B/L pada Shipment Aktif
        $dupShp = $extracted['duplicate_shipment'] ?? null;
        $checks[] = [
            'label' => 'Anti-Duplikasi B/L & Proyek',
            'status' => $dupShp ? 'warn' : 'ok',
            'detail' => $dupShp
                ? "B/L {$extracted['bl_number']} sudah terdaftar pada proyek {$dupShp['shipment_number']} ({$dupShp['status_tahap']})"
                : 'Nomor B/L unik, belum ada proyek duplikat',
        ];

        // Cek Konsistensi Nilai Header vs Total FOB Item
        $itemsFobSum = collect($extracted['items'] ?? [])->sum(fn ($it) => (float) ($it['nilai_fob'] ?? 0));
        $headerVal = (float) ($extracted['total_fob'] ?? $extracted['total_cif'] ?? 0);
        $fobMismatch = ($itemsFobSum > 0 && $headerVal > 0) && (abs($headerVal - $itemsFobSum) / max(1.0, $headerVal) > 0.05);
        $checks[] = [
            'label' => 'Sinkronisasi Nilai Header vs Item',
            'status' => $fobMismatch ? 'warn' : 'ok',
            'detail' => $fobMismatch
                ? 'Selisih >5%: Header ' . number_format($headerVal, 2) . ' vs Total Item ' . number_format($itemsFobSum, 2)
                : 'Total nilai header selaras dengan rincian barang',
        ];

        $okCount = collect($checks)->where('status', 'ok')->count();
        $score = (int) round(($okCount / max(1, count($checks))) * 100);

        return [
            'is_ready' => $okCount >= 5 && !$dupShp,
            'score' => $score,
            'checks' => $checks,
        ];
    }

    /**
     * Cek apakah nomor B/L sudah terdaftar di proyek Shipment aktif untuk mencegah proyek tumpang tindih.
     */
    protected function checkDuplicateShipment(?string $blNumber): ?array
    {
        if (empty($blNumber) || trim($blNumber) === '') {
            return null;
        }

        $existing = \App\Models\Shipment::where('nomor_bl_awb', trim($blNumber))
            ->select(['id', 'project_no', 'status_tahap'])
            ->first();

        if (!$existing) {
            return null;
        }

        return [
            'id' => $existing->id,
            'shipment_number' => $existing->project_no,
            'status_tahap' => $existing->status_tahap,
        ];
    }

}
