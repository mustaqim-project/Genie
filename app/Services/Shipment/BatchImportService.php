<?php

namespace App\Services\Shipment;

use App\Jobs\Import\ExtractBatchZipJob;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ImportApplication;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ImportFile;
use App\Models\ImportItem;
use App\Models\ImportValidation;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentItem;
use App\Models\ShippingVendor;
use App\Services\Ai\OpenAiCustomsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BatchImportService
{
    protected DocumentExtractionService $extractionService;

    public function __construct(DocumentExtractionService $extractionService)
    {
        $this->extractionService = $extractionService;
    }

    /**
     * Inisialisasi Batch Import Baru dari Unggahan File / Folder / ZIP
     */
    public function createBatch(
        array $uploadedFiles,
        ?string $clientId = null,
        ?string $notes = null,
        ?string $type = null,
        bool|string $useAi = false,
        ?string $aiModel = null
    ): ImportBatch {
        $isAutoAi = is_string($useAi) && in_array(strtolower(trim($useAi)), ['auto', 'if_available'], true);
        $resolvedUseAi = $isAutoAi
            ? (class_exists(OpenAiCustomsService::class) && app(OpenAiCustomsService::class)->isAvailable())
            : (bool) $useAi;
        $normalizedType = strtoupper(trim((string) $type));
        if (!in_array($normalizedType, ['IMPORT', 'EXPORT'], true)) {
            throw new \InvalidArgumentException('Tipe kepabeanan (IMPORT atau EXPORT) wajib dipilih terlebih dahulu.');
        }

        $batchNo = 'BATCH-' . date('Ymd-His') . '-' . strtoupper(Str::random(4));

        $batch = ImportBatch::create([
            'batch_no' => $batchNo,
            'uploaded_by_id' => auth()->id(),
            'client_id' => $clientId,
            'type' => $normalizedType,
            'status' => 'PROCESSING',
            'total_files' => count($uploadedFiles),
            'processed_files' => 0,
            'success_count' => 0,
            'error_count' => 0,
            'notes' => $notes,
        ]);

        $nonZipFiles = [];
        $zipFiles = [];

        foreach ($uploadedFiles as $file) {
            if (strtolower($file->getClientOriginalExtension()) === 'zip') {
                $zipFiles[] = $file;
            } else {
                $nonZipFiles[] = $file;
            }
        }

        $hasZip = !empty($zipFiles);

        // Proses seluruh berkas non-ZIP terlebih dahulu agar ImportFile & hitungan batch akurat sebelum job ZIP berjalan
        foreach ($nonZipFiles as $file) {
            $this->processUploadedFile($batch, $file, $resolvedUseAi, $aiModel, $isAutoAi);
        }

        // Simpan seluruh placeholder ZIP terlebih dahulu sebelum dispatch agar ExtractBatchZipJob mengetahui seluruh ZIP yang tertunda
        $zipPaths = [];
        foreach ($zipFiles as $file) {
            $origName = $file->getClientOriginalName();
            $fileSizeKb = (int) round($file->getSize() / 1024);
            $fileHash = hash_file('sha256', $file->getRealPath());
            $mime = $file->getMimeType() ?: 'application/zip';
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($origName));
            $storagePath = $file->storeAs(
                'import_batches/' . $batch->id,
                time() . '_' . Str::random(4) . '_' . $safeName,
                'private'
            );

            ImportFile::create([
                'batch_id' => $batch->id,
                'original_name' => $origName,
                'file_path' => $storagePath,
                'file_size_kb' => $fileSizeKb,
                'file_hash' => $fileHash,
                'mime_type' => $mime,
                'status' => 'UPLOADED',
            ]);

            $zipPaths[] = $storagePath;
        }

        foreach ($zipPaths as $storagePath) {
            ExtractBatchZipJob::dispatch($batch, $storagePath, $resolvedUseAi, $aiModel);
        }

        $batch->refresh();

        if (!$hasZip) {
            $batch->update([
                'status' => $batch->error_count > 0 && $batch->success_count === 0 ? 'FAILED' : 'DRAFT',
            ]);
        }

        AuditLog::record('BATCH_IMPORT_CREATED', 'ImportBatch', $batch->id, null, [
            'batch_no' => $batch->batch_no,
            'total_files' => $batch->total_files,
            'success' => $batch->success_count,
            'errors' => $batch->error_count,
            'use_ai' => $resolvedUseAi,
            'use_ai_mode' => $isAutoAi ? 'auto' : ($resolvedUseAi ? 'force' : 'off'),
        ]);

        return $batch;
    }

    /**
     * Memproses satu berkas dalam batch (Pemeriksaan keamanan, SHA-256, klasifikasi, ekstraksi)
     */
    public function processUploadedFile(
        ImportBatch $batch,
        UploadedFile $file,
        bool $useAi = false,
        ?string $aiModel = null,
        bool $fallbackOnAiError = false
    ): ImportFile {
        $origName = $file->getClientOriginalName();
        $fileSizeKb = (int) round($file->getSize() / 1024);
        $fileHash = hash_file('sha256', $file->getRealPath());
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        // 1. Deteksi Duplikat (SHA-256)
        $isDuplicate = ImportFile::where('file_hash', $fileHash)->exists();

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($origName));
        $storagePath = $file->storeAs('import_batches/' . $batch->id, time() . '_' . Str::random(4) . '_' . $safeName, 'private');

        $importFile = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => $origName,
            'file_path' => $storagePath,
            'file_size_kb' => $fileSizeKb,
            'file_hash' => $fileHash,
            'mime_type' => $mime,
            'status' => $isDuplicate ? 'DUPLICATE' : 'UPLOADED',
        ]);

        if ($isDuplicate) {
            $batch->increment('processed_files');
            $importFile->update(['error_message' => 'Berkas identik (hash duplikat) sudah pernah diunggah sebelumnya.']);
            return $importFile;
        }

        try {
            $text = $this->extractionService->extractTextFromFile($file);
            $detectedType = $this->classifyDocumentType($origName, $text);
            $aiBundle = null;

            if ($useAi) {
                try {
                    $aiBundle = $this->extractWithAiBundle(
                        $file->getRealPath(),
                        $origName,
                        $mime,
                        $text,
                        $batch,
                        $aiModel
                    );
                    $detectedType = $this->resolveAiClassifiedType($aiBundle, $origName, $detectedType);
                } catch (\Throwable $aiErr) {
                    if (!$fallbackOnAiError) {
                        throw $aiErr;
                    }
                    $aiBundle = null;
                }
            }

            $importFile->update([
                'detected_type' => $detectedType['type'],
                'type_confidence' => $detectedType['confidence'],
                'status' => 'EXTRACTED',
            ]);

            $doc = ImportDocument::create([
                'file_id' => $importFile->id,
                'batch_id' => $batch->id,
                'document_type' => $detectedType['type'],
                'page_range' => '1',
                'language' => 'id',
                'review_status' => 'PENDING',
            ]);

            if ($useAi && $aiBundle !== null) {
                $this->populateFromAiBundle($doc, $aiBundle);
            } else {
                $this->extractDocumentFields($doc, $text, $detectedType['type']);
            }

            $this->validateDocumentRules($doc);

            $importFile->update(['status' => 'READY']);
            $batch->increment('processed_files');
            $batch->increment('success_count');
        } catch (\Throwable $e) {
            $importFile->update([
                'status' => 'FAILED',
                'error_message' => $e->getMessage(),
            ]);
            $batch->increment('processed_files');
            $batch->increment('error_count');

            if ($useAi) {
                $batch->update(['status' => 'FAILED']);
                throw $e instanceof \RuntimeException ? $e : new \RuntimeException($e->getMessage(), 0, $e);
            }
        }

        return $importFile;
    }

    /**
     * Proses ekstraksi & OCR asinkron untuk berkas dari path fisik di storage / ZIP extraction (FIX-14).
     */
    public function processFileFromPath(
        ImportBatch $batch,
        string $filePath,
        string $origName,
        bool $useAi = false,
        ?string $aiModel = null
    ): ImportFile {
        $tempLocalPath = null;

        if (Storage::disk('private')->exists($filePath)) {
            $bytes = (string) Storage::disk('private')->get($filePath);
            $fileSizeKb = (int) round(strlen($bytes) / 1024);
            $fileHash = hash('sha256', $bytes);
            $mime = Storage::disk('private')->mimeType($filePath) ?: 'application/octet-stream';
            $diskPath = Storage::disk('private')->path($filePath);
            if (File::exists($diskPath)) {
                $localPath = $diskPath;
            } else {
                $tempDir = storage_path('app/private/tmp_ocr');
                if (!File::exists($tempDir)) {
                    File::makeDirectory($tempDir, 0750, true);
                }
                $ext = pathinfo($origName, PATHINFO_EXTENSION) ?: 'bin';
                $tempLocalPath = $tempDir . DIRECTORY_SEPARATOR . Str::uuid() . '.' . $ext;
                File::put($tempLocalPath, $bytes);
                $localPath = $tempLocalPath;
            }
        } else {
            $fileSizeKb = (int) round(File::size($filePath) / 1024);
            $fileHash = hash_file('sha256', $filePath);
            $mime = File::mimeType($filePath) ?: 'application/octet-stream';
            $localPath = $filePath;
        }

        try {
            $isDuplicate = ImportFile::where('file_hash', $fileHash)->exists();

            $importFile = ImportFile::create([
                'batch_id' => $batch->id,
                'original_name' => $origName,
                'file_path' => $filePath,
                'file_size_kb' => $fileSizeKb,
                'file_hash' => $fileHash,
                'mime_type' => $mime,
                'status' => $isDuplicate ? 'DUPLICATE' : 'UPLOADED',
            ]);

            if ($isDuplicate) {
                $batch->increment('processed_files');
                $importFile->update(['error_message' => 'Berkas identik (hash duplikat) sudah pernah diunggah sebelumnya.']);
                return $importFile;
            }

            try {
                $text = $this->extractionService->extractTextFromFile($localPath);
                $detectedType = $this->classifyDocumentType($origName, $text);
                $aiBundle = null;

                if ($useAi) {
                    $aiBundle = $this->extractWithAiBundle(
                        $localPath,
                        $origName,
                        $mime,
                        $text,
                        $batch,
                        $aiModel
                    );
                    $detectedType = $this->resolveAiClassifiedType($aiBundle, $origName, $detectedType);
                }

                $importFile->update([
                    'detected_type' => $detectedType['type'],
                    'type_confidence' => $detectedType['confidence'],
                    'status' => 'EXTRACTED',
                ]);

                $doc = ImportDocument::create([
                    'file_id' => $importFile->id,
                    'batch_id' => $batch->id,
                    'document_type' => $detectedType['type'],
                    'page_range' => '1',
                    'language' => 'id',
                    'review_status' => 'PENDING',
                ]);

                if ($useAi && $aiBundle !== null) {
                    $this->populateFromAiBundle($doc, $aiBundle);
                } else {
                    $this->extractDocumentFields($doc, $text, $detectedType['type']);
                }

                $this->validateDocumentRules($doc);

                $importFile->update(['status' => 'READY']);
                $batch->increment('processed_files');
                $batch->increment('success_count');
            } catch (\Throwable $e) {
                $importFile->update([
                    'status' => 'FAILED',
                    'error_message' => $e->getMessage(),
                ]);
                $batch->increment('processed_files');
                $batch->increment('error_count');

                if ($useAi) {
                    $batch->update(['status' => 'FAILED']);
                    throw $e instanceof \RuntimeException ? $e : new \RuntimeException($e->getMessage(), 0, $e);
                }
            }

            return $importFile;
        } finally {
            if ($tempLocalPath && File::exists($tempLocalPath)) {
                @File::delete($tempLocalPath);
            }
        }
    }

    /**
     * Panggil OpenAiCustomsService::analyzeDocumentBundle() secara fail-closed tanpa fallback dummy.
     */
    protected function extractWithAiBundle(
        string $localPath,
        string $origName,
        string $mime,
        string $text,
        ImportBatch $batch,
        ?string $aiModel = null
    ): array {
        /** @var OpenAiCustomsService $aiService */
        $aiService = app(OpenAiCustomsService::class);

        $fileEntry = [
            'filename' => $origName,
            'name' => $origName,
            'mime_type' => $mime,
            'text' => $text,
        ];

        if (str_starts_with($mime, 'image/') && File::exists($localPath)) {
            $dataUrl = 'data:' . $mime . ';base64,' . base64_encode((string) File::get($localPath));
            $fileEntry['image_data_url'] = $dataUrl;
            $fileEntry['image_data_urls'] = [$dataUrl];
        } elseif ((str_ends_with(strtolower($origName), '.pdf') || str_contains(strtolower($mime), 'pdf')) && File::exists($localPath)) {
            $trimmedText = trim($text);
            if ($trimmedText === '' || str_starts_with($trimmedText, 'FILENAME:')) {
                $pdfUrls = $this->extractionService->renderPdfPagesForAi($localPath, 4);
                if (!empty($pdfUrls)) {
                    $fileEntry['image_data_urls'] = $pdfUrls;
                    $fileEntry['image_data_url'] = $pdfUrls[0];
                }
            }
        }

        $aiBundle = $aiService->analyzeDocumentBundle([$fileEntry], $aiModel, $batch->type);

        if (empty($aiBundle['success'])) {
            throw new \RuntimeException((string) ($aiBundle['error'] ?? 'Ekstraksi dokumen AI gagal.'));
        }

        $hasMeaningfulPayload = !empty($aiBundle['bl_number'])
            || !empty($aiBundle['invoice_number'])
            || !empty($aiBundle['vessel_name'])
            || !empty($aiBundle['port_of_loading'])
            || !empty($aiBundle['port_of_discharge'])
            || !empty($aiBundle['client_name'])
            || !empty($aiBundle['partner_name'])
            || !empty($aiBundle['items'])
            || !empty($aiBundle['file_classifications'])
            || ((float) ($aiBundle['total_cif'] ?? $aiBundle['total_fob'] ?? $aiBundle['total_amount'] ?? 0) > 0);

        if (!$hasMeaningfulPayload) {
            throw new \RuntimeException('Respon AI bundle kosong atau tidak memuat data kepabeanan yang valid.');
        }

        return $aiBundle;
    }

    protected function resolveAiClassifiedType(array $aiBundle, string $origName, array $fallback): array
    {
        if (!empty($aiBundle['file_classifications']) && is_array($aiBundle['file_classifications'])) {
            foreach ($aiBundle['file_classifications'] as $cls) {
                if (!is_array($cls)) {
                    continue;
                }
                if (isset($cls['filename']) && strcasecmp((string) $cls['filename'], $origName) === 0 && !empty($cls['slot'])) {
                    return [
                        'type' => strtoupper((string) $cls['slot']),
                        'confidence' => (float) ($cls['confidence'] ?? 95.0),
                    ];
                }
            }
            $first = $aiBundle['file_classifications'][0] ?? null;
            if (is_array($first) && !empty($first['slot'])) {
                return [
                    'type' => strtoupper((string) $first['slot']),
                    'confidence' => (float) ($first['confidence'] ?? 95.0),
                ];
            }
        }

        return $fallback;
    }

    protected function populateFromAiBundle(ImportDocument $doc, array $aiBundle): void
    {
        $fieldMap = [
            'bl_number' => ['key' => 'nomor_bl_awb', 'label' => 'Nomor Bill of Lading (B/L)'],
            'invoice_number' => ['key' => 'nomor_invoice', 'label' => 'Nomor Commercial Invoice'],
            'currency' => ['key' => 'kode_valuta', 'label' => 'Mata Uang (Valuta)'],
            'nomor_kontainer' => ['key' => 'nomor_kontainer', 'label' => 'Nomor Peti Kemas (Container)'],
            'vessel_name' => ['key' => 'vessel_name', 'label' => 'Nama Kapal / Sarana Pengangkut'],
            'voyage_number' => ['key' => 'voyage_number', 'label' => 'Nomor Voyage'],
            'port_of_loading' => ['key' => 'port_of_loading', 'label' => 'Pelabuhan Muat (POL)'],
            'port_of_discharge' => ['key' => 'port_of_discharge', 'label' => 'Pelabuhan Bongkar (POD)'],
            'client_npwp' => ['key' => 'importer_npwp', 'label' => 'NPWP Importir/Eksportir'],
            'total_bruto' => ['key' => 'gross_weight', 'label' => 'Berat Kotor (Gross Weight)'],
            'total_netto' => ['key' => 'net_weight', 'label' => 'Berat Bersih (Net Weight)'],
        ];

        foreach ($fieldMap as $aiKey => $meta) {
            if (isset($aiBundle[$aiKey]) && $aiBundle[$aiKey] !== null && $aiBundle[$aiKey] !== '') {
                ImportField::create([
                    'document_id' => $doc->id,
                    'field_key' => $meta['key'],
                    'field_label' => $meta['label'],
                    'original_value' => (string) $aiBundle[$aiKey],
                    'confidence_score' => 96.0,
                    'page_number' => 1,
                    'bounding_box' => ['x' => 100, 'y' => 120, 'width' => 200, 'height' => 24],
                    'status' => 'DETECTED',
                ]);
            }
        }

        if (!empty($aiBundle['port_of_loading'])) {
            ImportField::updateOrCreate(
                ['document_id' => $doc->id, 'field_key' => 'pol'],
                [
                    'field_label' => 'POL',
                    'original_value' => (string) $aiBundle['port_of_loading'],
                    'confidence_score' => 96.0,
                    'page_number' => 1,
                    'status' => 'DETECTED',
                ]
            );
        }
        if (!empty($aiBundle['port_of_discharge'])) {
            ImportField::updateOrCreate(
                ['document_id' => $doc->id, 'field_key' => 'pod'],
                [
                    'field_label' => 'POD',
                    'original_value' => (string) $aiBundle['port_of_discharge'],
                    'confidence_score' => 96.0,
                    'page_number' => 1,
                    'status' => 'DETECTED',
                ]
            );
        }

        $totalAmount = $aiBundle['total_cif'] ?? $aiBundle['total_amount'] ?? $aiBundle['total_fob'] ?? null;
        if ($totalAmount !== null && (float) $totalAmount > 0) {
            ImportField::create([
                'document_id' => $doc->id,
                'field_key' => 'total_nilai_valuta',
                'field_label' => 'Total Nilai Komersial (CIF/FOB)',
                'original_value' => (string) ((float) $totalAmount),
                'confidence_score' => 96.0,
                'page_number' => 1,
                'bounding_box' => ['x' => 520, 'y' => 680, 'width' => 140, 'height' => 20],
                'status' => 'DETECTED',
            ]);
        }

        if (!empty($aiBundle['items']) && is_array($aiBundle['items'])) {
            foreach ($aiBundle['items'] as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $desc = trim((string) ($item['uraian_barang'] ?? $item['description'] ?? ''));
                $hs = trim((string) ($item['kode_hs'] ?? $item['hs_code'] ?? ''));
                if ($desc === '' && $hs === '') {
                    continue;
                }
                ImportItem::create([
                    'document_id' => $doc->id,
                    'item_no' => (int) ($item['nomor_urut'] ?? ($idx + 1)),
                    'description' => $desc !== '' ? $desc : 'Item ' . ($idx + 1),
                    'hs_code' => $hs !== '' ? $hs : null,
                    'quantity' => (float) ($item['jumlah_satuan'] ?? $item['qty'] ?? $item['quantity'] ?? $item['jumlah_kemasan'] ?? 1),
                    'unit' => (string) ($item['satuan_barang'] ?? $item['satuan_cipl'] ?? $item['jenis_kemasan'] ?? $item['unit'] ?? 'UNIT'),
                    'unit_price' => (float) ($item['unit_price'] ?? 0),
                    'total_price' => (float) ($item['nilai_fob'] ?? $item['total_price'] ?? $item['value'] ?? 0),
                    'gross_weight' => (float) ($item['berat_bruto'] ?? $item['gross_weight'] ?? 0),
                    'net_weight' => (float) ($item['berat_netto'] ?? $item['net_weight_kg'] ?? $item['net_weight'] ?? 0),
                    'country_of_origin' => (string) ($item['negara_asal'] ?? $item['country_of_origin'] ?? 'CN'),
                    'confidence_score' => (float) ($item['hs_confidence_score'] ?? 95.0),
                ]);
            }
        }
    }

    /**
     * Klasifikasi Cerdas Jenis Dokumen Ekspor-Impor
     */
    protected function classifyDocumentType(string $filename, string $text): array
    {
        $fn = strtolower($filename);
        $t = strtoupper($text);

        if (str_contains($fn, 'invoice') || str_contains($t, 'COMMERCIAL INVOICE')) {
            return ['type' => 'INVOICE', 'confidence' => 96.5];
        }
        if (str_contains($fn, 'packing') || str_contains($t, 'PACKING LIST')) {
            return ['type' => 'PACKING_LIST', 'confidence' => 95.0];
        }
        if (str_contains($fn, 'bl') || str_contains($fn, 'bill') || str_contains($t, 'BILL OF LADING')) {
            return ['type' => 'BL_AWB', 'confidence' => 98.0];
        }
        if (str_contains($fn, 'coo') || str_contains($t, 'CERTIFICATE OF ORIGIN') || str_contains($t, 'FORM E')) {
            return ['type' => 'COO_FORME', 'confidence' => 92.0];
        }
        if (str_contains($fn, 'pib') || str_contains($t, 'PEMBERITAHUAN IMPOR BARANG')) {
            return ['type' => 'PIB', 'confidence' => 99.0];
        }
        if (str_contains($fn, 'sppb') || str_contains($t, 'SURAT PERSETUJUAN PENGELUARAN')) {
            return ['type' => 'SPPB', 'confidence' => 99.0];
        }
        if (str_contains($fn, 'do') || str_contains($t, 'DELIVERY ORDER')) {
            return ['type' => 'DO_ORIGINAL', 'confidence' => 94.0];
        }

        return ['type' => 'OTHER', 'confidence' => 60.0];
    }

    /**
     * Ekstraksi Nilai Field Kunci dan Posisi Bounding Box
     */
    protected function extractDocumentFields(ImportDocument $doc, string $text, string $type): void
    {
        $doc->loadMissing(['batch', 'file']);
        $isExport = strtoupper((string) ($doc->batch?->type ?? 'IMPORT')) === 'EXPORT';
        $clientId = $doc->batch?->client_id;
        $origName = $doc->file?->original_name;

        $normalized = (string) preg_replace(
            '/(?<!^)(?<!\s)(?=(?:COMMERCIAL\s+INVOICE|INVOICE\s*(?:NO|NUMBER)|B\/L\s*(?:NO|NUMBER|#)|BL\s*(?:NO|NUMBER|#)|BILL\s+OF\s+LADING|NPWP\s*:|CONTAINER\b|POL\s*:|POD\s*:|GROSS\s+WEIGHT|NET\s+WEIGHT|TOTAL\s+AMOUNT|HS\s*(?:CODE)?\s*[:\.]?\s*\d))/i',
            "\n",
            $text
        );

        $summary = $this->extractionService->extractSingleDocumentSummary($normalized, $origName, $isExport, $clientId);
        $fields = [];
        $seenKeys = [];

        $addField = static function (string $key, string $label, string $val, float $conf, array $bbox) use (&$fields, &$seenKeys): void {
            $cleanVal = trim($val);
            if ($cleanVal === '' || isset($seenKeys[$key])) {
                return;
            }
            $seenKeys[$key] = true;
            $fields[] = [
                'field_key' => $key,
                'field_label' => $label,
                'original_value' => $cleanVal,
                'confidence_score' => $conf,
                'bounding_box' => $bbox,
            ];
        };

        if (!empty($summary['bl_number'])) {
            $addField('nomor_bl_awb', 'Nomor Bill of Lading (B/L)', (string) $summary['bl_number'], 98.0, ['x' => 120, 'y' => 140, 'width' => 200, 'height' => 24]);
        }
        if (!empty($summary['invoice_number'])) {
            $addField('nomor_invoice', 'Nomor Commercial Invoice', (string) $summary['invoice_number'], 96.0, ['x' => 380, 'y' => 140, 'width' => 180, 'height' => 24]);
        }
        if (!empty($summary['total_value']) && (float) $summary['total_value'] > 0) {
            $addField('kode_valuta', 'Mata Uang (Valuta)', (string) ($summary['currency'] ?? 'USD'), 94.0, ['x' => 450, 'y' => 680, 'width' => 60, 'height' => 20]);
            $addField('total_nilai_valuta', 'Total Nilai Komersial (CIF/FOB)', (string) $summary['total_value'], 95.0, ['x' => 520, 'y' => 680, 'width' => 140, 'height' => 20]);
        }
        if (!empty($summary['nomor_kontainer'])) {
            $addField('nomor_kontainer', 'Nomor Peti Kemas (Container)', (string) $summary['nomor_kontainer'], 97.0, ['x' => 120, 'y' => 320, 'width' => 160, 'height' => 22]);
        }
        if (!empty($summary['pol_code'])) {
            $addField('pol', 'Port of Loading (POL)', (string) $summary['pol_code'], 94.0, ['x' => 120, 'y' => 240, 'width' => 120, 'height' => 20]);
        }
        if (!empty($summary['pod_code'])) {
            $addField('pod', 'Port of Discharge (POD)', (string) $summary['pod_code'], 94.0, ['x' => 320, 'y' => 240, 'width' => 120, 'height' => 20]);
        }
        if (!empty($summary['importer_npwp'])) {
            $addField('importer_npwp', 'NPWP Importir', (string) $summary['importer_npwp'], 95.0, ['x' => 120, 'y' => 190, 'width' => 180, 'height' => 20]);
        }
        if (!empty($summary['total_bruto']) && (float) $summary['total_bruto'] > 0) {
            $addField('gross_weight', 'Gross Weight (KG)', (string) $summary['total_bruto'], 93.0, ['x' => 120, 'y' => 540, 'width' => 120, 'height' => 20]);
        }
        if (!empty($summary['total_netto']) && (float) $summary['total_netto'] > 0) {
            $addField('net_weight', 'Net Weight (KG)', (string) $summary['total_netto'], 93.0, ['x' => 320, 'y' => 540, 'width' => 120, 'height' => 20]);
        }

        // Pertahankan regex fallback ringan jika ada label singkat non-standar (mis. "POL: CNYTN", "INV-NO")
        if (!isset($seenKeys['nomor_bl_awb']) && preg_match('/(?:B\/L|BL|WAYBILL)\s*(?:NO|NUMBER|#)?\s*[:\.#]?\s*([A-Z0-9\-\/]{6,30})/i', $normalized, $m)) {
            $addField('nomor_bl_awb', 'Nomor Bill of Lading (B/L)', $m[1], 95.0, ['x' => 120, 'y' => 140, 'width' => 200, 'height' => 24]);
        }
        if (!isset($seenKeys['nomor_invoice']) && preg_match('/(?:INVOICE)\s*(?:NO|NUMBER)?\s*[:\.]?\s*([A-Z0-9\-\/]{4,30})/i', $normalized, $m)) {
            $addField('nomor_invoice', 'Nomor Commercial Invoice', $m[1], 94.0, ['x' => 380, 'y' => 140, 'width' => 180, 'height' => 24]);
        }
        if (!isset($seenKeys['pol']) && preg_match('/\bPOL\s*[:\s]\s*([A-Z0-9]{3,15})/i', $normalized, $m)) {
            $addField('pol', 'Port of Loading (POL)', strtoupper($m[1]), 91.0, ['x' => 120, 'y' => 240, 'width' => 120, 'height' => 20]);
        }
        if (!isset($seenKeys['pod']) && preg_match('/\bPOD\s*[:\s]\s*([A-Z0-9]{3,15})/i', $normalized, $m)) {
            $addField('pod', 'Port of Discharge (POD)', strtoupper($m[1]), 91.0, ['x' => 320, 'y' => 240, 'width' => 120, 'height' => 20]);
        }

        foreach ($fields as $f) {
            ImportField::create(array_merge($f, [
                'document_id' => $doc->id,
                'page_number' => 1,
                'status' => 'DETECTED',
            ]));
        }

        // Ekstraksi rincian item barang penuh (dari Invoice/PL/Generic Table + ClientHsCode + BTKI DB)
        $extractedItems = $summary['items'] ?? [];
        if (!empty($extractedItems)) {
            foreach ($extractedItems as $idx => $item) {
                $qty = max(0.0001, (float) ($item['jumlah_satuan'] ?? $item['jumlah_kemasan'] ?? 1));
                $totalPrice = (float) ($item['nilai_fob'] ?? 0);
                ImportItem::create([
                    'document_id' => $doc->id,
                    'item_no' => (int) ($item['nomor_urut'] ?? ($idx + 1)),
                    'description' => (string) ($item['uraian_barang'] ?? ('Commodity Item ' . ($idx + 1))),
                    'hs_code' => !empty($item['kode_hs']) ? (string) $item['kode_hs'] : null,
                    'quantity' => $qty,
                    'unit' => (string) ($item['satuan_barang'] ?? $item['satuan_cipl'] ?? 'PCE'),
                    'unit_price' => $qty > 0 && $totalPrice > 0 ? round($totalPrice / $qty, 4) : 0,
                    'total_price' => $totalPrice,
                    'gross_weight' => (float) ($item['berat_bruto'] ?? 0),
                    'net_weight' => (float) ($item['berat_netto'] ?? 0),
                    'country_of_origin' => (string) ($item['negara_asal'] ?? ($isExport ? 'ID' : ($summary['exporter_country'] ?? 'CN'))),
                    'confidence_score' => min(100.0, max(1.0, ((float) ($item['hs_confidence_score'] ?? 0.92)) * (((float) ($item['hs_confidence_score'] ?? 0.92)) <= 1.0 ? 100.0 : 1.0))),
                ]);
            }
        } elseif (preg_match_all('/\b(?:HS\s*(?:CODE)?\s*[:\.]?\s*)(\d{4}\.?\d{2}\.?\d{2})\b/i', $normalized, $hsMatches)) {
            $uniqueHs = array_values(array_unique($hsMatches[1]));
            foreach ($uniqueHs as $idx => $hsCode) {
                ImportItem::create([
                    'document_id' => $doc->id,
                    'item_no' => $idx + 1,
                    'description' => "Commodity Item " . ($idx + 1) . " (HS {$hsCode})",
                    'hs_code' => $hsCode,
                    'quantity' => 1,
                    'unit' => 'UNIT',
                    'unit_price' => 0,
                    'total_price' => 0,
                    'confidence_score' => 90.0,
                ]);
            }
        }
    }

    /**
     * Evaluasi Aturan Validasi Silang (V01 - V10)
     */
    protected function validateDocumentRules(ImportDocument $doc): void
    {
        $validator = app(CrossDocumentValidationService::class);
        $validator->validateDocument($doc);
    }

    /**
     * Terapkan Data Dokumen Impor ke Shipment Nyata (Apply to Project)
     */
    public function applyDocumentToShipment(ImportDocument $document, ?string $targetShipmentId = null): Shipment
    {
        return DB::transaction(function () use ($document, $targetShipmentId) {
            $document->loadMissing(['batch.client', 'file', 'fields']);
            $fields = $document->fields->keyBy('field_key');

            $blNumber = $fields->get('nomor_bl_awb')?->effective_value
                ?? $fields->get('bl_number')?->effective_value
                ?? $fields->get('bill_of_lading')?->effective_value
                ?? ('BL-' . strtoupper(Str::random(8)));

            $containerNo = $fields->get('nomor_kontainer')?->effective_value
                ?? $fields->get('container_number')?->effective_value;
            $currency = $fields->get('kode_valuta')?->effective_value
                ?? $fields->get('currency')?->effective_value
                ?? 'USD';
            $totalAmount = (float) ($fields->get('total_nilai_valuta')?->effective_value
                ?? $fields->get('total_amount')?->effective_value
                ?? $fields->get('total_cif')?->effective_value
                ?? 0);

            $shipment = $targetShipmentId
                ? Shipment::findOrFail($targetShipmentId)
                : Shipment::where('nomor_bl_awb', $blNumber)->first();

            if (!$shipment) {
                $resolvedType = strtoupper(trim((string) ($document->batch?->type ?? '')));
                if (!in_array($resolvedType, ['IMPORT', 'EXPORT'], true)) {
                    throw new \InvalidArgumentException('Tipe kepabeanan batch (IMPORT atau EXPORT) belum dipilih.');
                }

                $client = $document->batch?->client;
                if (!$client) {
                    throw new \InvalidArgumentException('Klien untuk batch import belum ditentukan atau tidak ditemukan.');
                }

                if (!$client->hasValidSuratKuasa(30)) {
                    throw new \DomainException($client->suratKuasaFailureReason(30));
                }

                // Buat shipment baru dalam status draft pengumpulan dokumen
                $projectNo = Shipment::generateProjectNo();

                $shipment = Shipment::create([
                    'project_no' => $projectNo,
                    'client_id' => $client->id,
                    'jenis_layanan' => $resolvedType === 'EXPORT' ? 'EKSPORT_BC30' : 'IMPORT_BC20',
                    'nomor_bl_awb' => $blNumber,
                    'tgl_bl_awb' => now()->toDateString(),
                    'shipping_vendor_id' => ShippingVendor::first()?->id,
                    'nomor_kontainer' => $containerNo,
                    'kode_valuta' => $currency,
                    'total_nilai_valuta' => $totalAmount,
                    'total_cif' => $totalAmount,
                    'status_tahap' => 'DOC_COLLECTING',
                ]);
            }

            // Tautkan berkas sebagai ShipmentDocument versi terkini
            ShipmentDocument::create([
                'shipment_id' => $shipment->id,
                'jenis_dokumen' => $document->document_type,
                'nama_file' => $document->file->original_name,
                'file_path' => $document->file->file_path,
                'file_size_kb' => $document->file->file_size_kb,
                'status' => 'VERIFIED',
                'version' => 1,
                'is_current' => true,
                'verified_by_user_id' => auth()->id(),
                'verified_at' => now(),
                'catatan' => "Diimpor secara otomatis via Batch Import {$document->batch->batch_no}",
            ]);

            // Catat record aplikasi batch import
            ImportApplication::create([
                'batch_id' => $document->batch_id,
                'shipment_id' => $shipment->id,
                'idempotency_key' => "APP-{$document->id}-{$shipment->id}",
                'applied_data_payload' => $fields->map(fn($f) => $f->effective_value)->toArray(),
                'applied_by_id' => auth()->id(),
                'can_rollback_until' => now()->addHours(24),
            ]);

            $document->update([
                'shipment_id' => $shipment->id,
                'review_status' => 'APPROVED',
                'reviewed_by_id' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            // Tetap DRAFT selama masih ada dokumen yang belum diterapkan
            if ($document->batch && !$document->batch->documents()->whereNull('shipment_id')->exists()) {
                $document->batch->update(['status' => 'COMPLETED']);
            }

            AuditLog::record('APPLY_IMPORT_TO_SHIPMENT', 'Shipment', $shipment->id, null, [
                'batch_no' => $document->batch->batch_no,
                'document_id' => $document->id,
                'bl_number' => $shipment->nomor_bl_awb,
            ]);

            return $shipment;
        });
    }

    /**
     * Cek apakah batch draft dapat dihapus (tidak terhubung ke shipment non-draft / terkirim CEISA).
     */
    public function isBatchDeletable(ImportBatch $batch): bool
    {
        $linkedShipmentIds = $batch->documents()
            ->whereNotNull('shipment_id')
            ->pluck('shipment_id')
            ->unique()
            ->all();

        if (empty($linkedShipmentIds)) {
            return true;
        }

        $shipments = Shipment::withoutGlobalScope('client_access')
            ->withTrashed()
            ->whereIn('id', $linkedShipmentIds)
            ->get();

        foreach ($shipments as $shipment) {
            if (!$shipment->isDraftDeletable()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Hapus batch import draft beserta seluruh aset file fisik dan record dokumen terkait.
     */
    public function deleteBatchAndAssets(ImportBatch $batch): array
    {
        if (!$this->isBatchDeletable($batch)) {
            throw new \RuntimeException('Batch tidak dapat dihapus karena terdapat dokumen yang telah diterapkan ke proyek aktif/terkirim CEISA.');
        }

        $workflowService = app(ShipmentWorkflowService::class);

        return DB::transaction(function () use ($batch, $workflowService) {
            $batch->loadMissing(['files', 'documents']);

            $fileIds = $batch->files->pluck('id')->all();
            $deletedFiles = 0;

            foreach ($batch->files as $file) {
                if ($workflowService->deleteStorageFileIfUnreferenced($file->file_path, [], $fileIds)) {
                    $deletedFiles++;
                }
            }

            $batchDir = "import_batches/{$batch->id}";
            foreach (['private', 'public'] as $diskName) {
                $disk = Storage::disk($diskName);
                if ($disk->exists($batchDir) && empty($disk->allFiles($batchDir))) {
                    $disk->deleteDirectory($batchDir);
                }
            }

            $batchNo = $batch->batch_no;
            AuditLog::record('DELETE_DRAFT_IMPORT_BATCH', 'ImportBatch', $batch->id, [
                'batch_no' => $batchNo,
                'status' => $batch->status,
                'deleted_files' => $deletedFiles,
            ], null);

            foreach ($batch->documents as $doc) {
                $doc->validations()->delete();
                $doc->fields()->delete();
                $doc->items()->delete();
                $doc->delete();
            }

            ImportApplication::where('batch_id', $batch->id)->delete();
            $batch->files()->delete();
            $batch->delete();

            return [
                'batch_no' => $batchNo,
                'deleted_files' => $deletedFiles,
            ];
        });
    }

    /**
     * Hapus satu dokumen hasil ekstraksi draft dalam batch beserta aset file fisiknya.
     */
    public function deleteDocumentAndAssets(ImportDocument $document): array
    {
        if ($document->shipment_id) {
            $shipment = Shipment::withoutGlobalScope('client_access')
                ->withTrashed()
                ->find($document->shipment_id);

            if ($shipment && !$shipment->isDraftDeletable()) {
                throw new \RuntimeException('Dokumen batch tidak dapat dihapus karena proyek terkait sudah melewati tahap draft / terkirim CEISA.');
            }
        }

        $workflowService = app(ShipmentWorkflowService::class);

        return DB::transaction(function () use ($document, $workflowService) {
            $document->loadMissing(['file', 'batch']);
            $batch = $document->batch;
            $file = $document->file;
            $deletedFiles = 0;

            AuditLog::record('DELETE_DRAFT_IMPORT_DOCUMENT', 'ImportDocument', $document->id, [
                'batch_no' => $batch?->batch_no,
                'document_type' => $document->document_type,
                'file_name' => $file?->original_name,
            ], null);

            $document->validations()->delete();
            $document->fields()->delete();
            $document->items()->delete();
            $document->delete();

            if ($file && !$file->documents()->exists()) {
                if ($workflowService->deleteStorageFileIfUnreferenced($file->file_path, [], [$file->id])) {
                    $deletedFiles++;
                }
                $file->delete();
            }

            if ($batch) {
                $remainingFiles = $batch->files()->count();
                $remainingDocs = $batch->documents()->count();
                $batch->update([
                    'total_files' => $remainingFiles,
                    'processed_files' => $remainingFiles,
                    'success_count' => $remainingDocs,
                ]);
            }

            return [
                'batch_id' => $batch?->id,
                'deleted_files' => $deletedFiles,
            ];
        });
    }
}
