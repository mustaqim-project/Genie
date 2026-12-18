<?php

namespace App\Services\Shipment;

use App\Models\AuditLog;
use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientHsCode;
use App\Models\ClientInvoice;
use App\Models\ImportApplication;
use App\Models\ImportDocument;
use App\Models\ImportFile;
use App\Models\InspectionPhoto;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentItem;
use App\Models\ShipmentItemDocument;
use App\Models\ShippingVendor;
use App\Models\SystemSetting;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use App\Services\Security\DocumentUploadGuard;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ShipmentWorkflowService
{
    protected CeisaDocumentService $ceisaService;
    protected DocumentExtractionService $extractionService;

    public function __construct(CeisaDocumentService $ceisaService, DocumentExtractionService $extractionService)
    {
        $this->ceisaService = $ceisaService;
        $this->extractionService = $extractionService;
    }

    /**
     * Parsing Berkas Dokumen untuk Pratinjau Langsung (Live Preview AJAX).
     * Default $useAi = false (100% Rule Engine + BTKI DB). Mendukung 'auto' untuk aktifkan AI jika tersedia.
     */
    public function parseDocumentsForPreview(
        array $files,
        ?string $clientId = null,
        ?string $aiModel = null,
        bool|string $useAi = false,
        ?string $preferredType = null
    ): array {
        if (is_string($useAi) && in_array(strtolower(trim($useAi)), ['auto', 'if_available'], true)) {
            return $this->extractionService->extractFromDocumentsAuto($files, $clientId, $aiModel, 'auto', $preferredType);
        }

        return $this->extractionService->extractFromDocuments(
            $files,
            $clientId,
            $aiModel,
            is_bool($useAi) ? $useAi : filter_var($useAi, FILTER_VALIDATE_BOOLEAN),
            $preferredType
        );
    }

    /**
     * 1. Tim Document Create Project Shipment (Tradisional atau via Form)
     */
    public function createProject(array $data, int|string|null $userId = null, bool $allowDraftWithoutSuratKuasa = false): Shipment
    {
        $client = !empty($data['client_id']) ? Client::find($data['client_id']) : null;
        if (!$client) {
            throw new \DomainException('Klien / Importir / Eksportir wajib dipilih.');
        }
        if (!$client->is_active) {
            throw new \DomainException($client->suratKuasaFailureReason(30));
        }
        if (!$allowDraftWithoutSuratKuasa && !$client->hasValidSuratKuasa(30)) {
            throw new \DomainException($client->suratKuasaFailureReason(30));
        }

        $projectNo = Shipment::generateProjectNo();
        
        $rawEta = $data['eta_date'] ?? $data['eta'] ?? null;
        $eta = $rawEta ? Carbon::parse($rawEta) : now()->addDays(3);
        $freeTimeDays = (int) ($data['free_time_days'] ?? 7);
        if ($freeTimeDays <= 0) {
            $freeTimeDays = 7;
        }
        $freeTimeExpiredAt = (clone $eta)->addDays($freeTimeDays);

        $valuta = $data['kode_valuta'] ?? $data['currency'] ?? 'USD';
        $ndbm = (float) ($data['ndbm_kurs'] ?? 0);
        if ($ndbm <= 0) {
            $kursInfo = $this->extractionService->getKursService()->getActiveKurs($valuta);
            $ndbm = (float) ($kursInfo['nilai_kurs'] ?? ($valuta === 'CNY' ? 2200.0 : 15850.0));
        }
        $nilaiValuta = (float) ($data['total_nilai_valuta'] ?? $data['total_cif'] ?? 0);
        $nilaiIdr = $nilaiValuta * $ndbm;

        $rawType = strtoupper(trim((string) ($data['jenis_layanan'] ?? $data['type'] ?? '')));
        if (!in_array($rawType, ['IMPORT', 'EXPORT', 'IMPORT_BC20', 'EKSPORT_BC30'], true)) {
            throw new \InvalidArgumentException('Tipe kepabeanan (IMPORT atau EXPORT) wajib dipilih salah satu.');
        }
        $jenisLayanan = in_array($rawType, ['EXPORT', 'EKSPORT_BC30'], true) ? 'EKSPORT_BC30' : 'IMPORT_BC20';

        $shipment = Shipment::create([
            'project_no' => mb_substr((string) $projectNo, 0, 40),
            'client_id' => $data['client_id'],
            'jenis_layanan' => $jenisLayanan,
            'nomor_bl_awb' => mb_substr((string) ($data['nomor_bl_awb'] ?? $data['bl_number'] ?? ''), 0, 50),
            'tgl_bl_awb' => $data['tgl_bl_awb'] ?? null,
            'shipping_vendor_id' => $data['shipping_vendor_id'] ?? null,
            'nama_kapal' => !empty($data['nama_kapal'] ?? $data['vessel_name'] ?? null) ? mb_substr((string) ($data['nama_kapal'] ?? $data['vessel_name']), 0, 250) : null,
            'voyage_no' => !empty($data['voyage_no'] ?? $data['voyage_number'] ?? null) ? mb_substr((string) ($data['voyage_no'] ?? $data['voyage_number']), 0, 30) : null,
            'pelabuhan_muat' => !empty($data['pelabuhan_muat'] ?? $data['port_of_loading'] ?? null) ? mb_substr((string) ($data['pelabuhan_muat'] ?? $data['port_of_loading']), 0, 50) : null,
            'pelabuhan_bongkar' => mb_substr((string) ($data['pelabuhan_bongkar'] ?? $data['port_of_discharge'] ?? ''), 0, 50),
            'eta_date' => $eta,
            'etd_date' => !empty($data['etd_date']) ? Carbon::parse($data['etd_date']) : null,
            'doc_received_at' => $data['doc_received_at'] ?? now(),
            'doc_completed_at' => $data['doc_completed_at'] ?? null,
            'commodity_summary' => $data['commodity_summary'] ?? null,
            'free_time_days' => $freeTimeDays,
            'free_time_expired_at' => $freeTimeExpiredAt,
            'total_kontainer' => (int) ($data['total_kontainer'] ?? 0),
            'nomor_kontainer' => !empty($data['nomor_kontainer']) ? mb_substr((string) $data['nomor_kontainer'], 0, 100) : null,
            'total_kemasan' => (int) ($data['total_kemasan'] ?? 0),
            'jenis_kemasan' => !empty($data['jenis_kemasan']) ? mb_substr((string) $data['jenis_kemasan'], 0, 50) : '',
            'total_bruto' => (float) ($data['total_bruto'] ?? 0),
            'total_netto' => (float) ($data['total_netto'] ?? 0),
            'kode_valuta' => mb_substr(strtoupper(trim((string) $valuta)), 0, 10),
            'total_nilai_valuta' => $nilaiValuta,
            'ndbm_kurs' => $ndbm,
            'total_nilai_idr' => $nilaiIdr,
            'status_tahap' => 'DOC_COLLECTING',
            'status_do' => 'PENDING_REQUEST',
            'catatan' => $data['catatan'] ?? 'Shipment baru dibuka oleh Tim Dokumen.',
            'created_by_user_id' => $userId,
        ]);

        // Inisialisasi Slot Checklist Dokumen Berversi (sesuai standar Tracking Dok + Export)
        $slots = [
            'INVOICE' => 'Commercial Invoice Pemasok / Eksportir',
            'PACKING_LIST' => 'Packing List Rincian Barang & Kemasan',
            'BL_AWB' => 'Bill of Lading (B/L) Asli / Sea Waybill',
            'COO_FORME' => 'Certificate of Origin (Form E / Form AK / SKA)',
            'SC_PO' => 'Sales Contract / Purchase Order (SC / PO)',
            'INSURANCE' => 'Polis Sertifikat Asuransi Pengangkutan',
            'PERIJINAN_LARTAS' => 'Persetujuan Impor / LS Surveyor / BPOM / LRT',
            'DO_ORIGINAL' => $jenisLayanan === 'EKSPORT_BC30'
                ? 'Delivery Order (DO) Ekspor / Empty Container Release'
                : 'Delivery Order (DO) Pelayaran Rilis Resmi',
            'BUKTI_BAYAR_BILLING' => 'Bukti Penerimaan Negara (BPN) Billing MPN G3',
            'POD_SURAT_JALAN' => 'Bukti Pengantaran Gudang / Surat Jalan (POD)',
            'ETC' => 'Dokumen Pendukung Lainnya (ETC)',
        ];
        if ($jenisLayanan === 'EKSPORT_BC30') {
            $slots['BOOKING_RECEIPT'] = 'Booking Confirmation / Shipping Instruction / NPE';
        }

        foreach ($slots as $code => $label) {
            ShipmentDocument::create([
                'shipment_id' => $shipment->id,
                'jenis_dokumen' => $code,
                'nama_file' => null,
                'status' => 'MISSING',
                'catatan' => $label,
            ]);
        }

        // Otomatis tetapkan PIC 11 tahapan berdasarkan beban terendah (autoPic)
        $this->autoAssignPics($shipment);

        // Otomatis inisialisasi data Delivery Order (DO) untuk proyek PIB & PEB
        $this->ensureDoInitializedForShipment($shipment);

        // Inisialisasi pencatatan KPI per step (Tim Dok Drafter 11 Step + Tim DO 9 Step)
        try {
            $kpi = app(WorkflowStepKpiService::class);
            $kpi->ensureInitialized($shipment);
            $actor = $userId ? (string) $userId : (auth()->id() ? (string) auth()->id() : null);
            $kycComplete = (bool) ($client->legal_completeness['is_complete'] ?? false);
            if ($kycComplete) {
                $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_01_LEGAL_CUSTOMER', $actor, 'Legalitas customer lengkap (NIB, NPWP, KTP, Surat Kuasa).');
            } else {
                $kpi->startStep($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_01_LEGAL_CUSTOMER', $actor, 'Menunggu kelengkapan legalitas customer.');
                $kpi->startStep($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_02_INPUT_GENERATE_PIB', $actor);
            }
            if (!empty($shipment->nomor_bl_awb)) {
                $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DO, 'DO_01_INTAKE_DRAFT', $actor, 'Draft impor & B/L masuk ke antrean DO.');
            } else {
                $kpi->startStep($shipment, \App\Models\ShipmentStepLog::TRACK_DO, 'DO_01_INTAKE_DRAFT', $actor);
            }
        } catch (\Throwable) {
        }

        return $shipment;
    }

    /**
     * Pastikan antrian & kelengkapan Delivery Order (DO) otomatis terbuat untuk shipment PIB/PEB.
     */
    public function ensureDoInitializedForShipment(Shipment $shipment): void
    {
        $dirty = false;
        if (empty($shipment->status_do)) {
            $shipment->status_do = 'PENDING_REQUEST';
            $dirty = true;
        }
        if (empty($shipment->free_time_expired_at)) {
            $baseEta = $shipment->eta_date ? $shipment->eta_date->copy() : now()->addDays(3);
            $freeDays = max(1, (int) ($shipment->free_time_days ?: 7));
            $shipment->free_time_expired_at = $baseEta->addDays($freeDays);
            $dirty = true;
        }
        if (empty($shipment->do_email_recipient) && !empty($shipment->shipping_vendor_id)) {
            $vendor = $shipment->relationLoaded('shippingVendor')
                ? $shipment->shippingVendor
                : ShippingVendor::find($shipment->shipping_vendor_id);
            $vendorEmail = $vendor?->pic_email ?: $vendor?->email;
            if (!empty($vendorEmail)) {
                $shipment->do_email_recipient = $vendorEmail;
                $dirty = true;
            }
        }
        if ($dirty) {
            $shipment->save();
        }

        ShipmentDocument::firstOrCreate(
            [
                'shipment_id' => $shipment->id,
                'jenis_dokumen' => 'DO_ORIGINAL',
            ],
            [
                'nama_file' => null,
                'status' => 'MISSING',
                'catatan' => $shipment->jenis_layanan === 'EKSPORT_BC30'
                    ? 'Delivery Order (DO) Ekspor / Empty Container Release'
                    : 'Delivery Order (DO) Pelayaran Rilis Resmi',
            ]
        );

        try {
            $alreadyLogged = \App\Models\ShipmentEvent::where('shipment_id', $shipment->id)
                ->where('process_code', 'DO_AUTO_CREATED')
                ->exists();
            if (!$alreadyLogged) {
                \App\Models\ShipmentEvent::create([
                    'shipment_id' => $shipment->id,
                    'process_code' => 'DO_AUTO_CREATED',
                    'from_status' => $shipment->status_tahap ?: 'DOC_COLLECTING',
                    'to_status' => $shipment->status_tahap ?: 'DOC_COLLECTING',
                    'actor_id' => auth()->id(),
                    'note' => 'Antrian Delivery Order (DO) otomatis dibuat saat pembuatan proyek ' . ($shipment->jenis_layanan === 'EKSPORT_BC30' ? 'PEB (BC 3.0)' : 'PIB (BC 2.0)') . '.',
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
        }
    }

    /**
     * 1b. Tim Document Create Project Cepat Berbasis Upload Bundle Dokumen
     * Mendukung mode 100% Tanpa AI (default) maupun AI opsional.
     */
    public function createProjectFromUploadedDocuments(array $files, array $overrides = [], int|string|null $userId = null): Shipment
    {
        $rawUseAi = $overrides['use_ai'] ?? false;
        $isAutoAi = is_string($rawUseAi) && in_array(strtolower(trim($rawUseAi)), ['auto', 'if_available'], true);
        $useAi = !$isAutoAi && filter_var($rawUseAi, FILTER_VALIDATE_BOOLEAN);
        $preferredType = strtoupper(trim((string) ($overrides['type'] ?? '')));
        if (!in_array($preferredType, ['IMPORT', 'EXPORT'], true)) {
            throw new \InvalidArgumentException('Tipe kepabeanan (IMPORT atau EXPORT) wajib dipilih terlebih dahulu.');
        }
        $aiModel = !empty($overrides['ai_model']) ? (string) $overrides['ai_model'] : null;

        // 1. Jalankan ekstraksi dokumen (default tanpa AI, atau auto-AI jika tersedia)
        $extracted = $isAutoAi
            ? $this->extractionService->extractFromDocumentsAuto(
                $files,
                $overrides['client_id'] ?? null,
                $aiModel,
                'auto',
                $preferredType
            )
            : $this->extractionService->extractFromDocuments(
                $files,
                $overrides['client_id'] ?? null,
                $aiModel,
                $useAi,
                $preferredType
            );

        // 2. Gabungkan data ekstraksi dengan input form (overrides jika user mengoreksi)
        $mergedData = array_merge($extracted, array_filter($overrides, fn($val) => !is_null($val) && $val !== '' && !is_array($val)));

        // Pastikan client_id tersedia tanpa fallback silent ke Client::first()
        if (empty($mergedData['client_id'])) {
            throw new \InvalidArgumentException('Klien / Importir / Eksportir tidak terdeteksi dari dokumen. Harap pilih klien secara manual.');
        }

        // 3. Buat Project Shipment (izinkan simpan sebagai DRAFT meski Surat Kuasa PPJK belum lengkap)
        $isDraftOnly = (($overrides['after_action'] ?? 'project') !== 'post_ceisa');
        $shipment = $this->createProject($mergedData, $userId, $isDraftOnly);

        // 4. Hubungkan berkas fisik yang diupload ke Slot Checklist Dokumen Berversi
        $fileMapping = [
            'bl_file' => 'BL_AWB',
            'invoice_file' => 'INVOICE',
            'packing_list_file' => 'PACKING_LIST',
            'coo_file' => 'COO_FORME',
            'sc_po_file' => 'SC_PO',
            'insurance_file' => 'INSURANCE',
            'booking_file' => 'BOOKING_RECEIPT',
            'lartas_file' => 'PERIJINAN_LARTAS',
            'etc_file' => 'ETC',
        ];

        $docCodeMap = [
            'BL' => 'BL_AWB',
            'INV' => 'INVOICE',
            'PL' => 'PACKING_LIST',
            'COO' => 'COO_FORME',
            'SC_PO' => 'SC_PO',
            'INS' => 'INSURANCE',
            'BOOKING_RECEIPT' => 'BOOKING_RECEIPT',
            'LARTAS' => 'PERIJINAN_LARTAS',
            'DO' => 'DO_ORIGINAL',
            'SPJM' => 'SPJM',
            'SPPB' => 'SPPB',
            'NPD' => 'NPD',
            'DNP' => 'DNP',
            'NHI' => 'NHI',
            'BERITA_ACARA' => 'BERITA_ACARA',
            'ETC' => 'ETC',
        ];

        $userClassifications = is_array($overrides['bundle_classifications'] ?? null)
            ? $overrides['bundle_classifications']
            : [];

        foreach ($fileMapping as $inputKey => $docCode) {
            if (isset($files[$inputKey]) && $files[$inputKey]) {
                $this->uploadDocument($shipment, $docCode, $files[$inputKey], "Diunggah saat pembukaan proyek (" . ($extracted['extraction_mode'] ?? 'RULE_ENGINE') . ").");
            }
        }

        // Tangani upload bundle_files[] atau documents[] (termasuk jika ada arsip ZIP)
        foreach (['bundle_files', 'documents'] as $multiKey) {
            if (isset($files[$multiKey]) && is_array($files[$multiKey])) {
                foreach ($files[$multiKey] as $f) {
                    if ($f instanceof \Illuminate\Http\UploadedFile) {
                        $origName = $f->getClientOriginalName();
                        $ext = strtolower($f->getClientOriginalExtension());

                        if ($ext === 'zip') {
                            $this->attachZipBundleDocuments($shipment, $f, $userClassifications, $docCodeMap);
                            continue;
                        }

                        $rawText = $this->extractionService->extractTextFromFile($f);
                        $detected = $this->extractionService->classifyBundleFile($origName, $rawText);
                        $shortCode = strtoupper((string) ($userClassifications[$origName] ?? $detected['doc_type']));
                        $targetSlot = $docCodeMap[$shortCode] ?? 'ETC';

                        $this->uploadDocument($shipment, $targetSlot, $f, "Auto-detect bundle [{$shortCode}] ({$detected['confidence']}%).");
                    }
                }
            }
        }

        // 5. Simpan Item Barang Hasil Deteksi (deduplikasi pengaman sebelum simpan)
        if (!empty($extracted['items'])) {
            $dedupItems = $this->extractionService->deduplicateCargoItems($extracted['items'])['items'];
            foreach ($dedupItems as $itemData) {
                $itemData['shipment_id'] = $shipment->id;
                ShipmentItem::create($itemData);
            }
            $shipment->update(['status_tahap' => 'HS_DETECTED']);
        }

        // Jika dokumen inti (BL, Invoice, Packing List) sudah terunggah, sesuaikan status & timestamp
        $hasBL = $shipment->documents()->where('jenis_dokumen', 'BL_AWB')->where('status', '!=', 'MISSING')->exists();
        $hasInv = $shipment->documents()->where('jenis_dokumen', 'INVOICE')->where('status', '!=', 'MISSING')->exists();
        $hasPL = $shipment->documents()->where('jenis_dokumen', 'PACKING_LIST')->where('status', '!=', 'MISSING')->exists();

        if ($hasBL && $hasInv && $hasPL) {
            $shipment->update([
                'status_tahap' => 'DOC_READY',
                'doc_completed_at' => now(),
            ]);
        }

        return $shipment;
    }

    /**
     * Ekstrak berkas dalam arsip ZIP dan simpan setiap dokumennya ke ShipmentDocument.
     */
    protected function attachZipBundleDocuments(Shipment $shipment, \Illuminate\Http\UploadedFile $zipFile, array $userClassifications, array $docCodeMap): void
    {
        try {
            $entries = CeisaDocumentService::readZipEntriesSafe((string) $zipFile->getRealPath());
        } catch (\Throwable $e) {
            $this->uploadDocument($shipment, 'ETC', $zipFile, 'Bundle ZIP diunggah sebagai arsip.');
            return;
        }

        if ($entries === []) {
            $this->uploadDocument($shipment, 'ETC', $zipFile, 'Bundle ZIP diunggah sebagai arsip.');
            return;
        }

        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_attach_' . uniqid('', true);
        @mkdir($tmpDir, 0755, true);

        try {
            $resolvedTmpBase = realpath($tmpDir);
            foreach ($entries as $entry) {
                $norm = (string) ($entry['norm'] ?? '');
                $isDir = (bool) ($entry['is_dir'] ?? false);

                if ($norm === '' || $isDir || str_contains($norm, '__MACOSX/')) {
                    continue;
                }
                if (str_contains($norm, '..') || str_starts_with($norm, '/') || preg_match('/^[A-Za-z]:/', $norm)) {
                    continue;
                }

                $name = (string) ($entry['base_name'] ?? basename($norm));
                $ext = (string) ($entry['ext'] ?? strtolower(pathinfo($name, PATHINFO_EXTENSION)));
                if (
                    $name === ''
                    || str_starts_with($name, '.')
                    || in_array(strtolower($name), ['thumbs.db', 'desktop.ini'], true)
                    || !array_key_exists($ext, DocumentUploadGuard::ALLOWED_DOCUMENT_MIMES)
                ) {
                    continue;
                }

                $bytes = $entry['bytes'] ?? '';
                if (!is_string($bytes) || $bytes === '') {
                    continue;
                }

                // Validasi MIME & magic bytes di memori sebelum menyentuh disk/temp
                $validation = DocumentUploadGuard::validateBytes($ext, $bytes);
                if (!$validation['ok']) {
                    continue;
                }

                $i = (int) ($entry['index'] ?? 0);

                $safeDiskName = $i . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
                $entryPath = $tmpDir . DIRECTORY_SEPARATOR . $safeDiskName;
                if (@file_put_contents($entryPath, $bytes) === false) {
                    @unlink($entryPath);
                    continue;
                }

                $resolvedEntry = realpath($entryPath);
                if (!$resolvedTmpBase || !$resolvedEntry || !str_starts_with($resolvedEntry, $resolvedTmpBase . DIRECTORY_SEPARATOR) || !is_readable($resolvedEntry)) {
                    @unlink($entryPath);
                    continue;
                }

                if ($ext === 'xlsx' && !DocumentUploadGuard::isValidOoxmlFile($resolvedEntry)) {
                    @unlink($resolvedEntry);
                    continue;
                }

                $detectedMime = $validation['mime'];

                $text = $this->extractionService->extractTextFromFile($resolvedEntry);
                $detected = $this->extractionService->classifyBundleFile($name, $text);
                $shortCode = strtoupper((string) ($userClassifications[$norm] ?? $userClassifications[$name] ?? $detected['doc_type']));
                $targetSlot = $docCodeMap[$shortCode] ?? 'ETC';

                $uploadedProxy = new \Illuminate\Http\UploadedFile(
                    $resolvedEntry,
                    $name,
                    $detectedMime,
                    null,
                    true
                );
                $this->uploadDocument($shipment, $targetSlot, $uploadedProxy, "Diekstrak otomatis dari bundle ZIP ({$zipFile->getClientOriginalName()}).");
            }
        } finally {
            if (is_dir($tmpDir)) {
                $cleanIt = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($tmpDir, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($cleanIt as $f) {
                    $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
                }
                @rmdir($tmpDir);
            }
        }
    }

    /**
     * Resolve path berkas pada disk private (utama) dengan fallback legacy disk public.
     */
    public function resolveDiskFilePath(?string $filePath): ?string
    {
        if (empty($filePath)) {
            return null;
        }
        if (Storage::disk('private')->exists($filePath)) {
            return Storage::disk('private')->path($filePath);
        }
        if (Storage::disk('public')->exists($filePath)) {
            return Storage::disk('public')->path($filePath);
        }
        return null;
    }

    /**
     * 1c. Sinkronisasi Ulang Data Proyek dari Dokumen Terunggah
     */
    public function reSyncShipmentFromDocuments(Shipment $shipment): array
    {
        // Hanya ambil versi dokumen aktif (is_current = true) agar versi lama tidak tumpang tindih
        $docs = $shipment->documents()
            ->where('is_current', true)
            ->whereNotNull('file_path')
            ->get();
        if ($docs->isEmpty()) {
            $docs = $shipment->documents()->whereNotNull('file_path')->get();
        }
        $filesToExtract = [];
        foreach ($docs as $d) {
            $fullPath = $this->resolveDiskFilePath($d->file_path);
            if ($fullPath && file_exists($fullPath)) {
                $filesToExtract[] = [
                    'path' => $fullPath,
                    'name' => $d->nama_file ?: basename($fullPath),
                    'doc_type' => $d->jenis_dokumen,
                ];
            } else {
                $filesToExtract[$d->jenis_dokumen] = $d->nama_file;
            }
        }

        $extracted = $this->extractionService->extractFromDocuments(
            $filesToExtract,
            $shipment->client_id,
            null,
            false,
            $shipment->type
        );

        $currency = !empty($extracted['currency']) ? $extracted['currency'] : ($shipment->kode_valuta ?? 'USD');
        $cifValuta = (float) (($extracted['total_cif'] ?? 0) > 0 ? $extracted['total_cif'] : $shipment->total_nilai_valuta);
        $kurs = (float) (($extracted['ndbm_kurs'] ?? 0) > 0 ? $extracted['ndbm_kurs'] : ($shipment->ndbm_kurs ?? 0));
        if ($kurs <= 0) {
            $kursInfo = $this->extractionService->getKursService()->getActiveKurs($currency);
            $kurs = (float) ($kursInfo['nilai_kurs'] ?? ($currency === 'CNY' ? 2200.0 : 15850.0));
        }

        $shipment->update([
            'nomor_bl_awb' => !empty($extracted['bl_number']) ? $extracted['bl_number'] : $shipment->nomor_bl_awb,
            'shipping_vendor_id' => $extracted['shipping_vendor_id'] ?? $shipment->shipping_vendor_id,
            'nama_kapal' => !empty($extracted['vessel_name']) ? $extracted['vessel_name'] : $shipment->nama_kapal,
            'voyage_no' => !empty($extracted['voyage_number']) ? $extracted['voyage_number'] : $shipment->voyage_no,
            'pelabuhan_muat' => !empty($extracted['port_of_loading']) ? $extracted['port_of_loading'] : $shipment->pelabuhan_muat,
            'pelabuhan_bongkar' => !empty($extracted['port_of_discharge']) ? $extracted['port_of_discharge'] : $shipment->pelabuhan_bongkar,
            'total_kontainer' => ($extracted['total_kontainer'] ?? 0) > 0 ? $extracted['total_kontainer'] : $shipment->total_kontainer,
            'nomor_kontainer' => !empty($extracted['nomor_kontainer']) ? $extracted['nomor_kontainer'] : $shipment->nomor_kontainer,
            'total_kemasan' => ($extracted['total_kemasan'] ?? 0) > 0 ? $extracted['total_kemasan'] : $shipment->total_kemasan,
            'jenis_kemasan' => !empty($extracted['jenis_kemasan']) ? mb_substr((string) $extracted['jenis_kemasan'], 0, 50) : $shipment->jenis_kemasan,
            'total_bruto' => ($extracted['total_bruto'] ?? 0) > 0 ? $extracted['total_bruto'] : $shipment->total_bruto,
            'total_netto' => ($extracted['total_netto'] ?? 0) > 0 ? $extracted['total_netto'] : $shipment->total_netto,
            'kode_valuta' => $currency,
            'ndbm_kurs' => $kurs,
            'total_nilai_valuta' => $cifValuta,
            'total_nilai_idr' => round($cifValuta * $kurs),
            'status_tahap' => 'HS_DETECTED',
        ]);

        if (!empty($extracted['items'])) {
            $dedupedItems = $this->extractionService->deduplicateCargoItems($extracted['items'])['items'];
            $existingItems = $shipment->items()->orderBy('nomor_urut')->get();

            $normalizeDescKey = static function (?string $text): string {
                $clean = strtoupper(trim((string) $text));
                $clean = (string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $clean);
                return (string) preg_replace('/\s+/', ' ', trim($clean));
            };

            $matchedExistingIds = [];
            $nextUrut = (int) ($existingItems->max('nomor_urut') ?? 0) + 1;

            foreach ($dedupedItems as $itemData) {
                $canonNew = $normalizeDescKey($itemData['uraian_barang'] ?? '');
                $newFob = round((float) ($itemData['nilai_fob'] ?? 0), 2);
                $matchedExisting = null;

                foreach ($existingItems as $exItem) {
                    if (in_array($exItem->id, $matchedExistingIds, true)) {
                        continue;
                    }
                    $canonEx = $normalizeDescKey($exItem->uraian_barang);
                    $exFob = round((float) ($exItem->nilai_fob ?? 0), 2);
                    $sameDesc = ($canonNew !== '' && $canonNew === $canonEx);
                    $sameUrutAndNearFob = ((int) ($itemData['nomor_urut'] ?? 0) > 0
                        && (int) $exItem->nomor_urut === (int) ($itemData['nomor_urut'] ?? 0)
                        && ($newFob <= 0 || $exFob <= 0 || abs($newFob - $exFob) <= max(0.05, $exFob * 0.01)));

                    if ($sameDesc || $sameUrutAndNearFob) {
                        $matchedExisting = $exItem;
                        break;
                    }
                }

                if ($matchedExisting !== null) {
                    $matchedExistingIds[] = $matchedExisting->id;
                    $updates = [];
                    $newHs = preg_replace('/[^0-9]/', '', (string) ($itemData['kode_hs'] ?? ''));
                    $oldHs = preg_replace('/[^0-9]/', '', (string) ($matchedExisting->kode_hs ?? ''));
                    if (strlen($newHs) > strlen($oldHs)) {
                        $updates['kode_hs'] = $itemData['kode_hs'];
                        if (isset($itemData['tarif_bm_persen'])) {
                            $updates['tarif_bm_persen'] = $itemData['tarif_bm_persen'];
                        }
                    }
                    if ((float) ($matchedExisting->berat_netto ?? 0) <= 0 && (float) ($itemData['berat_netto'] ?? 0) > 0) {
                        $updates['berat_netto'] = (float) $itemData['berat_netto'];
                    }
                    if ((float) ($matchedExisting->berat_bruto ?? 0) <= 0 && (float) ($itemData['berat_bruto'] ?? 0) > 0) {
                        $updates['berat_bruto'] = (float) $itemData['berat_bruto'];
                    }
                    if ((float) ($matchedExisting->nilai_fob ?? 0) <= 0 && $newFob > 0) {
                        $updates['nilai_fob'] = $newFob;
                    }
                    if (!empty($updates)) {
                        $matchedExisting->update($updates);
                    }
                    continue;
                }

                $itemData['shipment_id'] = $shipment->id;
                $itemData['nomor_urut'] = $nextUrut++;
                ShipmentItem::create($itemData);
            }
        }

        return $extracted;
    }

    /**
     * 2. Upload Berkas Dokumen ke Project
     */
    public function uploadDocument(Shipment $shipment, string $jenisDokumen, $file, ?string $catatan = null, bool $replaceSlot = true): ShipmentDocument
    {
        $hasUploadedFile = ShipmentDocument::where('shipment_id', $shipment->id)
            ->where('jenis_dokumen', $jenisDokumen)
            ->whereNotNull('file_path')
            ->exists();
        $latestVersion = (int) (ShipmentDocument::where('shipment_id', $shipment->id)
            ->where('jenis_dokumen', $jenisDokumen)
            ->max('version') ?? 0);

        $incomingHash = null;
        if (is_object($file) && method_exists($file, 'getClientOriginalName')) {
            $realPathPre = $file->getRealPath() ?: $file->getPathname();
            if ($realPathPre && file_exists($realPathPre)) {
                $incomingHash = hash_file('sha256', $realPathPre) ?: null;
            }
        }

        // Nonaktifkan seluruh entri aktif sebelumnya di slot yang sama jika $replaceSlot = true (re-upload revisi),
        // atau placeholder tanpa berkas / berkas ber-hash identik agar multi-dokumen berbeda tetap aktif tanpa duplikasi file identik.
        $deactivateQuery = ShipmentDocument::where('shipment_id', $shipment->id)
            ->where('jenis_dokumen', $jenisDokumen)
            ->where('is_current', true);
        if (!$replaceSlot) {
            $deactivateQuery->where(function ($q) use ($incomingHash) {
                $q->whereNull('file_path');
                if ($incomingHash !== null) {
                    $q->orWhere('file_hash', $incomingHash);
                }
            });
        }
        $deactivateQuery->update(['is_current' => false]);

        $newVersion = $hasUploadedFile ? max(2, $latestVersion + 1) : 1;

        $doc = new ShipmentDocument([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => $jenisDokumen,
            'version' => $newVersion,
            'is_current' => true,
        ]);

        if (is_object($file) && method_exists($file, 'getClientOriginalName')) {
            $safeBaseName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file->getClientOriginalName()));
            $filename = time() . '_v' . $newVersion . '_' . $safeBaseName;
            $path = $file->storeAs('shipment_docs/' . $shipment->id, $filename, 'private');
            $doc->nama_file = $file->getClientOriginalName();
            $doc->file_path = $path;
            $doc->file_size_kb = round($file->getSize() / 1024);
            $realPath = $file->getRealPath() ?: $file->getPathname();
            if ($realPath && file_exists($realPath)) {
                $doc->file_hash = hash_file('sha256', $realPath);
            }
        } else {
            // Simulasi nama file jika diupload via form dummy / string
            $doc->nama_file = strtolower($jenisDokumen) . '_v' . $newVersion . '_' . $shipment->project_no . '.pdf';
            $doc->file_path = 'simulated/' . $doc->nama_file;
            $doc->file_size_kb = 480;
        }

        $doc->status = 'UPLOADED';
        $doc->catatan = $catatan ?? "Berkas {$jenisDokumen} versi {$newVersion} berhasil dilampirkan.";
        $doc->save();

        return $doc;
    }

    /**
     * 3. Verifikasi Kelengkapan Dokumen oleh Supervisor Dokumen
     */
    public function verifyDocument(ShipmentDocument|string $document, int|string $verifierUserId, string $status = 'VERIFIED', ?string $catatan = null): void
    {
        if (is_string($document)) {
            $document = ShipmentDocument::findOrFail($document);
        }

        $document->update([
            'status' => $status,
            'verified_by_user_id' => $verifierUserId,
            'verified_at' => now(),
            'catatan' => $catatan ?? $document->catatan,
        ]);

        $shipment = $document->shipment;

        // Jika 3 dokumen utama (Invoice, PL, BL) sudah VERIFIED, update status ke DOC_READY
        if ($shipment->isDocumentComplete() && $shipment->status_tahap === 'DOC_COLLECTING') {
            $shipment->update([
                'status_tahap' => 'DOC_READY',
            ]);
        }
    }

    /**
     * 3b. Verifikasi Cepat Seluruh Dokumen Terunggah oleh Supervisor (Bulk Verify)
     */
    public function verifyAllDocuments(Shipment $shipment, int|string $verifierUserId): int
    {
        $docs = $shipment->documents()->whereIn('status', ['UPLOADED', 'MISSING'])->get();
        $verifiedCount = 0;

        foreach ($docs as $doc) {
            $updateData = [
                'status' => 'VERIFIED',
                'verified_by_user_id' => $verifierUserId,
                'verified_at' => now(),
            ];

            // Jika belum ada file, buatkan placeholder
            if (!$doc->nama_file) {
                $doc->nama_file = strtolower($doc->jenis_dokumen) . '_' . $shipment->project_no . '_verified.pdf';
                $doc->file_path = 'verified_docs/' . $doc->nama_file;
                $doc->file_size_kb = 350;
            }

            $doc->update($updateData);
            $verifiedCount++;
        }

        if ($shipment->status_tahap === 'DOC_COLLECTING') {
            $shipment->update(['status_tahap' => 'DOC_READY']);
        }

        return $verifiedCount;
    }

    /**
     * 4. Deteksi Otomatis HS Code dari Berkas Packing List (AI/BTKI Extraction Engine & Lartas Sync)
     */
    public function detectHsCodeFromPackingList(Shipment $shipment, ?string $rawText = null, ?\Illuminate\Http\UploadedFile $uploadedFile = null): array
    {
        $extractedItems = [];
        $textToProcess = $rawText;

        // 1. Jika ada berkas baru diupload
        if ($uploadedFile) {
            $textToProcess = $this->extractionService->extractTextFromFile($uploadedFile);
        }

        // 2. Jika tidak ada input teks/file langsung, periksa apakah ada dokumen PACKING_LIST tersimpan di storage
        if (empty($textToProcess)) {
            $plDoc = $shipment->documents()->where('jenis_dokumen', 'PACKING_LIST')->first();
            if ($plDoc && $plDoc->file_path) {
                $fullPath = $this->resolveDiskFilePath($plDoc->file_path);
                if ($fullPath && file_exists($fullPath)) {
                    $textToProcess = $this->extractionService->extractTextFromFile($fullPath);
                }
            }
        }

        $packages = [
            'total_kemasan' => $shipment->total_kemasan ?? 1,
            'jenis_kemasan' => $shipment->jenis_kemasan ?? 'PKGS',
            'total_bruto' => $shipment->total_bruto ?? 0.0,
            'total_netto' => $shipment->total_netto ?? 0.0,
        ];
        $commercial = [
            'currency' => $shipment->currency ?? 'USD',
            'value' => $shipment->total_cif ?? 0.0,
            'total_cif' => $shipment->total_cif ?? 0.0,
            'total_fob' => $shipment->total_cif ?? 0.0,
            'kurs' => $shipment->ndbm_kurs ?? 16200.0,
        ];

        // 3. Jalankan parsing cerdas konten packing list jika teks tersedia
        if (!empty($textToProcess)) {
            // Deteksi juga mata uang dan nilai komersial langsung dari dokumen
            $detectedCommercial = $this->extractionService->detectCommercialValues($textToProcess, ($shipment->type ?? '') === 'EXPORT');
            if (!empty($detectedCommercial['currency'])) {
                $commercial = $detectedCommercial;
                $shipment->update([
                    'kode_valuta' => $detectedCommercial['currency'],
                    'ndbm_kurs' => $detectedCommercial['kurs'],
                    'total_nilai_valuta' => $detectedCommercial['value'],
                    'total_nilai_idr' => round($detectedCommercial['value'] * $detectedCommercial['kurs']),
                ]);
            }
            $extractedItems = $this->extractionService->detectCargoItems($textToProcess, $shipment->type ?? 'IMPORT', $packages, $commercial);
        }

        // 4. Fallback jika tidak ada teks/item yang dapat diekstrak
        if (empty($extractedItems)) {
            $contextText = ($shipment->bl_number ?? '') . ' ' . ($shipment->vessel_name ?? '');
            $extractedItems = $this->extractionService->detectCargoItems($contextText, $shipment->type ?? 'IMPORT', $packages, $commercial);
        }

        // 4b. Prioritaskan Kamus HS Code per Klien (client_hs_codes) jika tersedia
        if ($shipment->client_id) {
            $clientHsList = ClientHsCode::with('hsCode')->where('client_id', $shipment->client_id)->get();
            if ($clientHsList->isNotEmpty()) {
                if (!empty($extractedItems)) {
                    foreach ($extractedItems as &$extItem) {
                        $desc = mb_strtolower(trim((string) ($extItem['uraian_barang'] ?? '')));
                        foreach ($clientHsList as $ch) {
                            $clientDesc = mb_strtolower(trim((string) ($ch->uraian_barang_client ?? '')));
                            if ($clientDesc !== '' && ($desc === $clientDesc || str_contains($desc, $clientDesc) || str_contains($clientDesc, $desc))) {
                                if ($ch->hsCode?->code) {
                                    $extItem['kode_hs'] = $ch->hsCode->code;
                                    $extItem['hs_confidence_score'] = 1.0;
                                    $extItem['hs_legal_basis'] = 'Kamus HS Code Klien';
                                    $extItem['negara_asal'] = $ch->negara_asal_default ?: ($extItem['negara_asal'] ?? 'CN');
                                    $extItem['tarif_bm_persen'] = (float) ($ch->tarif_bm_persen ?? $ch->hsCode->duty_bm ?? 0.0);
                                    $extItem['tarif_ppn_persen'] = (float) ($ch->tarif_ppn_persen ?? $ch->hsCode->duty_ppn ?? 11.0);
                                    $extItem['tarif_pph_persen'] = (float) ($ch->tarif_pph_persen ?? $ch->hsCode->duty_pph ?? 2.5);
                                }
                                break;
                            }
                        }
                    }
                    unset($extItem);
                } elseif (!empty($textToProcess)) {
                    $idx = 1;
                    foreach ($clientHsList as $ch) {
                        $clientDesc = trim((string) ($ch->uraian_barang_client ?? ''));
                        if ($clientDesc !== '' && stripos($textToProcess, $clientDesc) !== false && $ch->hsCode?->code) {
                            $extractedItems[] = [
                                'nomor_urut' => $idx++,
                                'uraian_barang' => strtoupper($clientDesc),
                                'kode_hs' => $ch->hsCode->code,
                                'hs_confidence_score' => 1.0,
                                'hs_legal_basis' => 'Kamus HS Code Klien',
                                'negara_asal' => $ch->negara_asal_default ?: ($shipment->type === 'EXPORT' ? 'ID' : 'CN'),
                                'jumlah_kemasan' => (int) ($shipment->total_kemasan ?: 1),
                                'jenis_kemasan' => $shipment->jenis_kemasan ?: 'UNIT',
                                'berat_netto' => (float) ($shipment->total_netto ?: 0),
                                'berat_bruto' => (float) ($shipment->total_bruto ?: 0),
                                'nilai_fob' => (float) ($shipment->total_nilai_valuta ?: 0),
                                'tarif_bm_persen' => (float) ($ch->tarif_bm_persen ?? $ch->hsCode->duty_bm ?? 0.0),
                                'tarif_ppn_persen' => (float) ($ch->tarif_ppn_persen ?? $ch->hsCode->duty_ppn ?? 11.0),
                                'tarif_pph_persen' => (float) ($ch->tarif_pph_persen ?? $ch->hsCode->duty_pph ?? 2.5),
                            ];
                        }
                    }
                }
            }
        }

        // Hapus item lama sebelum mengisi hasil deteksi baru
        $shipment->items()->delete();

        foreach ($extractedItems as $itemData) {
            ShipmentItem::create([
                'shipment_id' => $shipment->id,
                'nomor_urut' => $itemData['nomor_urut'] ?? 1,
                'uraian_barang' => $itemData['uraian_barang'] ?? 'COMMODITY',
                'kode_hs' => $itemData['kode_hs'] ?? null,
                'hs_confidence_score' => $itemData['hs_confidence_score'] ?? 0.98,
                'hs_legal_basis' => $itemData['hs_legal_basis'] ?? null,
                'negara_asal' => $itemData['negara_asal'] ?? ($shipment->type === 'EXPORT' ? 'ID' : 'CN'),
                'jumlah_kemasan' => (int) ($itemData['jumlah_kemasan'] ?? 1),
                'jenis_kemasan' => $itemData['jenis_kemasan'] ?? 'PCE',
                'berat_netto' => (float) ($itemData['berat_netto'] ?? 0),
                'berat_bruto' => (float) ($itemData['berat_bruto'] ?? 0),
                'nilai_fob' => (float) ($itemData['nilai_fob'] ?? 0),
                'tarif_bm_persen' => (float) ($itemData['tarif_bm_persen'] ?? 0.0),
                'tarif_ppn_persen' => (float) ($itemData['tarif_ppn_persen'] ?? 11.0),
                'tarif_pph_persen' => (float) ($itemData['tarif_pph_persen'] ?? 2.5),
            ]);
        }

        $itemsSumFob = (float) $shipment->items()->sum('nilai_fob');
        if ($itemsSumFob > 0) {
            $totalCif = max($itemsSumFob, (float) $shipment->total_nilai_valuta);
            $shipment->update([
                'total_nilai_valuta' => $totalCif,
                'total_nilai_idr' => round($totalCif * (float) $shipment->ndbm_kurs),
                'status_tahap' => 'HS_DETECTED',
            ]);
        } else {
            $shipment->update([
                'status_tahap' => 'HS_DETECTED',
            ]);
        }

        // Sinkronkan dokumen CEISA pabean jika sudah dibuat
        if ($shipment->ceisaDocument) {
            $shipment->ceisaDocument->update([
                'kode_valuta' => $shipment->kode_valuta,
                'ndbm_kurs' => $shipment->ndbm_kurs,
                'total_nilai' => $shipment->total_nilai_valuta,
                'total_nilai_idr' => $shipment->total_nilai_idr,
            ]);
        }

        // 5. Otomatis sinkronkan dan buat slot perizinan dokumen tambahan (Lartas)
        if ($shipment->items()->exists()) {
            app(\App\Services\Ceisa\CeisaHsCodeService::class)->verifyPackingList($shipment, false);
        }

        return $extractedItems;
    }

    /**
     * 4e. Hasilkan Draft Deklarasi Pabean (BC 2.0 PIB / BC 3.0 PEB) untuk MCP Tool & Workflow
     */
    public function generateDeclarationDraft(string $shipmentId, string $type = 'BC20'): array
    {
        $shipment = Shipment::with(['items', 'client', 'vendor'])->findOrFail($shipmentId);
        $ceisaDoc = app(\App\Services\Ceisa\CeisaHsCodeService::class)->generatePibOrPebFromPackingList($shipment);

        return [
            'success' => true,
            'message' => "Draft deklarasi {$type} ({$ceisaDoc->nomor_aju}) berhasil disiapkan.",
            'document_id' => $ceisaDoc->id,
            'nomor_aju' => $ceisaDoc->nomor_aju,
            'jenis_dokumen' => $ceisaDoc->jenis_dokumen,
            'status' => $ceisaDoc->status,
        ];
    }

    /**
     * 4b. Tambah Item Barang Kargo Baru Manual & Sinkronkan Lartas
     */
    public function addCargoItem(Shipment $shipment, array $data): ShipmentItem
    {
        $maxUrut = (int) $shipment->items()->max('nomor_urut');
        $item = ShipmentItem::create([
            'shipment_id' => $shipment->id,
            'nomor_urut' => $maxUrut + 1,
            'uraian_barang' => $data['uraian_barang'] ?? $data['item_name'] ?? 'ITEM CARGO',
            'kode_hs' => $data['kode_hs'] ?? $data['hs_code'] ?? null,
            'hs_confidence_score' => 1.0,
            'hs_legal_basis' => $data['hs_legal_basis'] ?? $data['description'] ?? 'Input Manual Pengguna',
            'negara_asal' => $data['negara_asal'] ?? $data['country_of_origin'] ?? 'CN',
            'jumlah_kemasan' => (int) ($data['jumlah_kemasan'] ?? $data['quantity'] ?? 1),
            'jenis_kemasan' => $data['jenis_kemasan'] ?? $data['package_unit'] ?? 'CTN',
            'berat_netto' => (float) ($data['berat_netto'] ?? $data['net_weight'] ?? 100),
            'berat_bruto' => (float) ($data['berat_bruto'] ?? $data['gross_weight'] ?? 120),
            'nilai_fob' => (float) ($data['nilai_fob'] ?? $data['cif_amount'] ?? 1000),
            'tarif_bm_persen' => (float) ($data['tarif_bm_persen'] ?? 5.0),
            'tarif_ppn_persen' => (float) ($data['tarif_ppn_persen'] ?? 11.0),
            'tarif_pph_persen' => (float) ($data['tarif_pph_persen'] ?? 2.5),
        ]);

        // Sinkronkan dokumen lartas untuk item baru
        app(\App\Services\Ceisa\CeisaHsCodeService::class)->verifyPackingList($shipment);

        return $item;
    }

    /**
     * 4c. Update Item Barang Kargo & Sinkronkan Ulang Lartas
     */
    public function updateCargoItem(ShipmentItem $item, array $data): ShipmentItem
    {
        $oldHs = $item->kode_hs;
        $newHs = $data['kode_hs'] ?? $data['hs_code'] ?? $item->kode_hs;

        $item->update([
            'uraian_barang' => $data['uraian_barang'] ?? $data['item_name'] ?? $item->uraian_barang,
            'kode_hs' => $newHs,
            'hs_legal_basis' => $data['hs_legal_basis'] ?? $data['description'] ?? $item->hs_legal_basis,
            'negara_asal' => $data['negara_asal'] ?? $data['country_of_origin'] ?? $item->negara_asal,
            'jumlah_kemasan' => isset($data['jumlah_kemasan']) ? (int) $data['jumlah_kemasan'] : (isset($data['quantity']) ? (int) $data['quantity'] : $item->jumlah_kemasan),
            'jenis_kemasan' => $data['jenis_kemasan'] ?? $data['package_unit'] ?? $item->jenis_kemasan,
            'berat_netto' => isset($data['berat_netto']) ? (float) $data['berat_netto'] : (isset($data['net_weight']) ? (float) $data['net_weight'] : $item->berat_netto),
            'berat_bruto' => isset($data['berat_bruto']) ? (float) $data['berat_bruto'] : (isset($data['gross_weight']) ? (float) $data['gross_weight'] : $item->berat_bruto),
            'nilai_fob' => isset($data['nilai_fob']) ? (float) $data['nilai_fob'] : (isset($data['cif_amount']) ? (float) $data['cif_amount'] : $item->nilai_fob),
            'tarif_bm_persen' => isset($data['tarif_bm_persen']) ? (float) $data['tarif_bm_persen'] : $item->tarif_bm_persen,
            'tarif_ppn_persen' => isset($data['tarif_ppn_persen']) ? (float) $data['tarif_ppn_persen'] : $item->tarif_ppn_persen,
            'tarif_pph_persen' => isset($data['tarif_pph_persen']) ? (float) $data['tarif_pph_persen'] : $item->tarif_pph_persen,
        ]);

        $shipment = $item->shipment;

        // Jika HS code berubah, hapus dokumen perizinan lama yang masih status MISSING
        if ($oldHs !== $newHs) {
            \App\Models\ShipmentItemDocument::where('shipment_item_id', $item->id)
                ->where('status', 'MISSING')
                ->delete();
        }

        // Re-sinkronkan kebutuhan dokumen lartas di database
        if ($shipment) {
            app(\App\Services\Ceisa\CeisaHsCodeService::class)->verifyPackingList($shipment);
        }

        return $item;
    }

    /**
     * 4d. Hapus Item Barang Kargo & Bersihkan Relasi Dokumen Lartas
     */
    public function deleteCargoItem(ShipmentItem $item): void
    {
        $shipment = $item->shipment;

        // Bersihkan relasi dokumen perizinan item ini
        \App\Models\ShipmentItemDocument::where('shipment_item_id', $item->id)->delete();
        $item->delete();

        if ($shipment) {
            app(\App\Services\Ceisa\CeisaHsCodeService::class)->verifyPackingList($shipment);
        }
    }

    /**
     * 5. Generate Dokumen Pabean Resmi (BC 2.0 PIB / BC 3.0 PEB) Otomatis Berbasis Data Packing List & HS Code
     */
    public function generateCeisaDocFromShipment(Shipment $shipment): CeisaDocument
    {
        return app(\App\Services\Ceisa\CeisaHsCodeService::class)->generatePibOrPebFromPackingList($shipment);
    }

    /**
     * 6. Submit ke CEISA 4.0 hingga Kode Billing Terbit (Tim Dokumen Selesai -> Diteruskan ke Tim DO)
     */
    public function submitCeisaAndAdvanceToDo(Shipment $shipment): CeisaDocument
    {
        $ceisaDoc = $shipment->ceisaDocument;
        if (!$ceisaDoc || empty($ceisaDoc->raw_payload)) {
            $ceisaDoc = $this->generateCeisaDocFromShipment($shipment);
            $shipment->refresh();
        }

        // 1. Submit ke Gateway CEISA
        $this->ceisaService->submit($ceisaDoc);

        // 2. Poll Status & Ambil Kode Billing MPN G3 Resmi
        $this->ceisaService->checkStatus($ceisaDoc);
        $this->ceisaService->fetchResponse($ceisaDoc);
        $ceisaDoc->refresh();

        // 3. Update Status Shipment -> Proses Tim Dokumen Selesai, Diteruskan ke Tim DO
        $shipment->update([
            'status_tahap' => 'BILLING_ISSUED',
        ]);

        if ($ceisaDoc->kode_billing) {
            $billingDoc = $shipment->documents()->where('jenis_dokumen', 'BUKTI_BAYAR_BILLING')->first();
            if ($billingDoc) {
                $billingDoc->update([
                    'status' => 'UPLOADED',
                    'nama_file' => 'BILLING_MPNG3_' . $ceisaDoc->kode_billing . '.pdf',
                    'catatan' => 'Kode Billing MPN G3: ' . $ceisaDoc->kode_billing . ' terbit dari CEISA 4.0.',
                ]);
            }
        }

        return $ceisaDoc;
    }

    /**
     * 7. TIM DO: Kirim Permintaan Invoice Pelayaran Otomatis via Email
     * AUDIT-HIGH-02: Mendukung pemanggilan fleksibel (email eksplisit & catatan permohonan)
     */
    public function sendVendorEmailForDo(
        Shipment $shipment,
        ?string $recipientOrNotes = null,
        ?string $customNotes = null,
        array $options = []
    ): array {
        $vendor = $shipment->vendor ?? $shipment->shippingVendor;
        $company = SystemSetting::get('company_profile', []);
        $companyName = $company['name'] ?? 'PT AGUNG TRANS SOLUSINDO';
        $companyPhone = $company['phone'] ?? '+62 21 5299 8000';

        // Penanganan fleksibilitas argumen:
        // Pola A: sendVendorEmailForDo($shipment, 'vendor@line.com', 'Catatan')
        // Pola B: sendVendorEmailForDo($shipment, 'Catatan')
        $recipient = null;
        $notes = null;

        if ($customNotes !== null) {
            $recipient = $recipientOrNotes;
            $notes = $customNotes;
        } elseif ($recipientOrNotes !== null && filter_var($recipientOrNotes, FILTER_VALIDATE_EMAIL)) {
            $recipient = $recipientOrNotes;
        } else {
            $notes = $recipientOrNotes;
        }

        if (empty($recipient)) {
            $recipient = $vendor?->pic_email ?? 'import.documentation@maersk.com';
        }
        $vendorName = $vendor?->name ?? 'Pelayaran / Shipping Line';
        $clientName = $shipment->client?->name ?? 'Klien';

        // Format Konten Email Permintaan Invoice Pelayaran (bisa di-override per pengiriman)
        $defaultSubject = "URGENT: Permintaan Invoice THC & DO Release - BL No: {$shipment->nomor_bl_awb} - {$clientName}";
        $customSubject = isset($options['subject']) ? trim((string) $options['subject']) : '';
        $subject = $customSubject !== '' ? $customSubject : $defaultSubject;

        $customBody = isset($options['body']) ? trim((string) $options['body']) : '';
        $hasCustomBody = $customBody !== '';
        $defaultBody = "Kepada Yth. Tim Finance & Rilis DO {$vendorName},\n\n"
              . "Dengan hormat,\n"
              . "Kami dari {$companyName} (PPJK Resmi) memohon rincian invoice tagihan pelayaran (Ocean Freight, THC, Cleaning, dan DO Fee) untuk pengapalan berikut:\n\n"
              . "- No. B/L : {$shipment->nomor_bl_awb}\n"
              . "- Nama Kapal / Voyage : {$shipment->nama_kapal} / {$shipment->voyage_no}\n"
              . "- Consignee : {$clientName}\n"
              . "- No. Kontainer : {$shipment->nomor_kontainer}\n"
              . "- Estimasi Tiba (ETA) : " . ($shipment->eta_date ? $shipment->eta_date->format('d/m/Y H:i') : '-') . "\n\n"
              . "Mohon dapat mengirimkan invoice beserta nomor rekening resmi pelayaran agar kami dapat segera melakukan pelunasan sebelum masa Free Time berakhir.\n\n"
              . ($notes ? "Catatan Tambahan: {$notes}\n\n" : "")
              . "Terima kasih atas kerja samanya.\n\n"
              . "Salam,\n"
              . "Tim Delivery Order (DO) - {$companyName}\n"
              . "Hotline Operasional: {$companyPhone}";
        $body = $hasCustomBody ? $customBody : $defaultBody;

        $rawCc = $options['cc'] ?? [];
        if (is_string($rawCc)) {
            $rawCc = preg_split('/[\s,;]+/', trim($rawCc), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $ccList = [];
        foreach ((array) $rawCc as $ccItem) {
            $ccEmail = strtolower(trim((string) $ccItem));
            if ($ccEmail !== '' && filter_var($ccEmail, FILTER_VALIDATE_EMAIL) && $ccEmail !== strtolower((string) $recipient)) {
                $ccList[] = $ccEmail;
            }
        }
        $ccList = array_values(array_unique($ccList));

        $shipment->update([
            'status_do' => 'EMAIL_SENT',
            'do_requested_at' => $shipment->do_requested_at ?? now(),
            'do_email_recipient' => $recipient,
            'status_tahap' => 'DO_PROCESSING',
        ]);

        // Kirim email riil via Mailable melalui akun email DO (FIX-10 + Email Center Isolation)
        $emailSent = false;
        $emailError = null;
        try {
            $mailer = \App\Services\DivisionMailService::getMailer('do');
            $pending = $mailer->to($recipient);
            if (!empty($ccList)) {
                $pending->cc($ccList);
            }
            $customHeader = isset($options['header']) ? trim((string) $options['header']) : null;
            $customFooter = isset($options['footer']) ? trim((string) $options['footer']) : null;
            $uploadedAttachments = is_array($options['attachments'] ?? null) ? $options['attachments'] : [];
            $pending->send(new \App\Mail\VendorDoRequestMail(
                $shipment,
                $notes,
                $subject,
                $hasCustomBody ? $body : null,
                $customHeader !== '' ? $customHeader : null,
                $customFooter !== '' ? $customFooter : null,
                $uploadedAttachments
            ));
            $emailSent = true;
            $shipment->update(['do_email_sent_at' => now()]);

            if (\Illuminate\Support\Facades\Schema::hasTable('email_messages')) {
                app(\App\Services\Email\EmailCenterService::class)->mirrorOutboundHistory(
                    accountCode: 'do',
                    to: $recipient,
                    subject: $subject,
                    bodyTextOrHtml: nl2br(e($body)),
                    linkedModule: 'do',
                    linkableType: Shipment::class,
                    linkableId: (string) $shipment->id
                );
            }
        } catch (\Throwable $e) {
            $emailError = $e->getMessage();
            \Illuminate\Support\Facades\Log::warning("Gagal mengirim email permintaan DO ke vendor {$recipient}: " . $emailError);
        }

        return [
            'recipient' => $recipient,
            'cc' => $ccList,
            'subject' => $subject,
            'body' => $body,
            'email_sent' => $emailSent,
            'email_error' => $emailError,
            'sent_at' => $emailSent ? now()->format('d/m/Y H:i:s') : null,
        ];
    }

    /**
     * 8. TIM DO: Update Rilis DO Pelayaran & Batas Waktu Expired DO
     */
    public function releaseDo(Shipment $shipment, string|array $nomorDo = [], ?string $doExpiredAt = null): void
    {
        $doFilePath = null;
        $providedNumber = null;
        $providedExpiredAt = null;
        if (is_array($nomorDo)) {
            $data = $nomorDo;
            $providedNumber = $data['do_number'] ?? ($data['nomor_do'] ?? null);
            $providedExpiredAt = $data['do_expired_at'] ?? null;
            $doFilePath = $data['do_file_path'] ?? null;
        } else {
            $providedNumber = $nomorDo;
            $providedExpiredAt = $doExpiredAt;
        }

        $effectiveNomorDo = ($providedNumber !== null && trim((string) $providedNumber) !== '')
            ? trim((string) $providedNumber)
            : ($shipment->nomor_do ?: null);

        $effectiveExpiredAt = !empty($providedExpiredAt)
            ? Carbon::parse($providedExpiredAt)
            : $shipment->do_expired_at;

        // Rilis DO hanya mengesahkan status DO tanpa mengubah/mendorong status_tahap ke Tim Traffic (berjalan paralel)
        $releaseUpdates = [
            'status_do' => 'DO_RELEASED',
        ];
        if ($effectiveNomorDo !== null) {
            $releaseUpdates['nomor_do'] = $effectiveNomorDo;
        }
        if ($effectiveExpiredAt !== null) {
            $releaseUpdates['do_expired_at'] = $effectiveExpiredAt;
        }
        $shipment->update($releaseUpdates);

        // Simpan / perbarui dokumen DO_ORIGINAL (buat otomatis bila slot belum ada agar file Valid DO tidak hilang)
        $ext = $doFilePath ? strtolower(pathinfo($doFilePath, PATHINFO_EXTENSION) ?: 'pdf') : 'pdf';
        $safeDoNo = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($effectiveNomorDo ?: $shipment->project_no ?: date('Ymd'))) ?: date('Ymd');
        \App\Models\ShipmentDocument::updateOrCreate(
            [
                'shipment_id' => $shipment->id,
                'jenis_dokumen' => 'DO_ORIGINAL',
            ],
            [
                'status' => 'VERIFIED',
                'nama_file' => 'DO_' . $safeDoNo . '.' . $ext,
                'file_path' => $doFilePath ?? ($shipment->documents()->where('jenis_dokumen', 'DO_ORIGINAL')->value('file_path')),
                'verified_at' => now(),
                'is_current' => true,
            ]
        );

        // Catat juga ke do_documents kategori VALID_DO bila berkas fisik diunggah
        if ($doFilePath && Schema::hasTable('do_documents')) {
            try {
                \App\Models\DoDocument::create([
                    'shipment_id' => $shipment->id,
                    'title' => $effectiveNomorDo ? "Valid DO Resmi ({$effectiveNomorDo})" : 'Valid DO Resmi',
                    'doc_category' => \App\Models\DoDocument::CATEGORY_VALID_DO,
                    'original_filename' => basename($doFilePath),
                    'file_path' => $doFilePath,
                    'mime_type' => $ext === 'pdf' ? 'application/pdf' : ('image/' . ($ext === 'jpg' ? 'jpeg' : $ext)),
                    'file_size_kb' => Storage::disk('private')->exists($doFilePath)
                        ? (int) max(1, round(Storage::disk('private')->size($doFilePath) / 1024))
                        : 1,
                    'uploaded_by_user_id' => auth()->id(),
                ]);
            } catch (\Throwable) {
            }
        }

        // Catat event & KPI DO Step 7 (Upload Valid DO) & Step 8 (Done)
        $eventLabel = $effectiveNomorDo ? "No. {$effectiveNomorDo}" : "Proyek {$shipment->project_no}";
        $expSuffix = $effectiveExpiredAt ? ' (Berlaku s/d ' . $effectiveExpiredAt->format('d/m/Y') . ').' : '.';
        try {
            \App\Models\ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'process_code' => 'DO_RELEASED',
                'from_status' => $shipment->status_tahap ?? 'DO_PROCESSING',
                'to_status' => $shipment->status_tahap ?? 'DO_RELEASED',
                'actor_id' => auth()->id(),
                'note' => "Valid DO {$eventLabel} dirilis{$expSuffix}",
                'created_at' => now(),
            ]);
            $kpi = app(WorkflowStepKpiService::class);
            $actorId = auth()->id() ? (string) auth()->id() : null;
            $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DO, 'DO_07_UPLOAD_VALID_DO', $actorId, "Valid DO {$eventLabel} dirilis.");
            $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DO, 'DO_08_DONE', $actorId, 'Proses DO selesai dirilis (DO Released).');
        } catch (\Throwable) {
        }

        // Email Automation Hook (DO Released: masuk antrian approval atau langsung kirim sesuai setting rule)
        try {
            $shipment->loadMissing('client');
            app(\App\Services\Email\EmailAutomationService::class)->trigger('do.released', [
                'recipient_email' => $shipment->client?->email ?? $shipment->do_email_recipient,
                'client_name' => $shipment->client?->name ?? 'Klien',
                'delivery_order_number' => $effectiveNomorDo ?: $shipment->project_no,
                'document_number' => $shipment->project_no,
                'due_date' => ($effectiveExpiredAt ?? now()->addDays(7))->format('d/m/Y'),
                'status' => 'DO_RELEASED',
                'linkable_type' => Shipment::class,
            ], (string) $shipment->id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Email automation trigger (do.released) dilewati: " . $e->getMessage());
        }
    }

    /**
     * 9. TIM TRAFFIC: Eksekusi Gate Out, Behandle & POD dengan Smart Skip Logic
     */
    public function advanceTraffic(Shipment $shipment, string $actionType, ?array $extra = null): void
    {
        $updateData = [];

        if (isset($extra['customs_channel'])) {
            $updateData['customs_channel'] = strtoupper($extra['customs_channel']);
        }

        if (isset($extra['trucking_vendor_reason'])) {
            $updateData['trucking_vendor_reason'] = $extra['trucking_vendor_reason'];
        }

        if (isset($extra['trucking_vendor_name'])) {
            $updateData['trucking_vendor_name'] = $extra['trucking_vendor_name'];
        }

        if (isset($extra['traffic_notes'])) {
            $updateData['catatan'] = $extra['traffic_notes'];
        }

        $postGateOutStatuses = ['TRAFFIC_GATE_OUT', 'GATE_OUT', 'DELIVERED_POD', 'DELIVERED', 'INVOICED_P19', 'P09_COMPLETED', 'COMPLETED'];

        if (in_array($actionType, ['SPPB_UPDATE', 'SPPB_RELEASED'])) {
            if (!in_array((string) $shipment->status_tahap, $postGateOutStatuses, true)) {
                $updateData['status_tahap'] = 'TRAFFIC_SPPB';
            }
        } elseif ($actionType === 'INSPECTION_CUSTOMS' || $actionType === 'HOLD') {
            if (!in_array((string) $shipment->status_tahap, $postGateOutStatuses, true)) {
                $updateData['status_tahap'] = 'TRAFFIC_HOLD';
            }
            // Set 4 checklist langkah pemeriksaan awal
            $updateData['customs_hold_steps'] = [
                ['name' => 'Kunjungan pemeriksa Bea Cukai', 'is_completed' => false],
                ['name' => 'Dokumen tambahan / perizinan dipenuhi', 'is_completed' => false],
                ['name' => 'Bongkar & pemeriksaan fisik kontainer', 'is_completed' => false],
                ['name' => 'Pengembalian segel pelayaran resmi', 'is_completed' => false],
            ];
        } elseif ($actionType === 'GATE_OUT') {
            $updateData['status_tahap'] = 'GATE_OUT';
            if (!empty($extra['truck_plate_number'])) {
                $updateData['truck_plate_number'] = strtoupper(trim((string) $extra['truck_plate_number']));
            }
            if (!empty($extra['driver_name'])) {
                $updateData['driver_name'] = trim((string) $extra['driver_name']);
            }
            if (array_key_exists('driver_phone', $extra) && filled($extra['driver_phone'])) {
                $updateData['driver_phone'] = trim((string) $extra['driver_phone']);
            }
            if (!empty($extra['trucking_vendor_name'])) {
                $updateData['trucking_vendor_name'] = trim((string) $extra['trucking_vendor_name']);
            }
            if (!empty($extra['surat_jalan_number'])) {
                $updateData['surat_jalan_number'] = trim((string) $extra['surat_jalan_number']);
            }
            if (!empty($extra['gate_out_at'])) {
                $updateData['gate_out_at'] = $extra['gate_out_at'] instanceof \Carbon\CarbonInterface
                    ? $extra['gate_out_at']
                    : Carbon::parse((string) $extra['gate_out_at']);
            } elseif (!$shipment->gate_out_at) {
                $updateData['gate_out_at'] = now();
            }
        } elseif (in_array($actionType, ['DELIVERED', 'DELIVERED_POD'])) {
            $updateData['status_tahap'] = 'DELIVERED_POD';
            $updateData['pod_signed_at'] = now();

            // Tandai atau buat dokumen POD sebagai VERIFIED agar foto/file POD selalu tersimpan
            $doc = $shipment->documents()->where('jenis_dokumen', 'POD_SURAT_JALAN')->first();
            $podPath = $extra['pod_file_path'] ?? $doc?->file_path;
            $podExt = $podPath ? strtolower(pathinfo((string) $podPath, PATHINFO_EXTENSION)) : '';
            $podFileName = 'POD_' . ($shipment->project_no ?: $shipment->id) . '.' . ($podExt !== '' ? $podExt : 'pdf');
            $podNote = 'POD fisik diterima dari ' . ($extra['receiver_name'] ?? 'Penerima Klien');

            if ($doc) {
                $doc->update([
                    'status' => 'VERIFIED',
                    'nama_file' => $podFileName,
                    'file_path' => $podPath,
                    'verified_at' => now(),
                    'catatan' => $podNote,
                ]);
            } elseif (!empty($podPath)) {
                $shipment->documents()->create([
                    'jenis_dokumen' => 'POD_SURAT_JALAN',
                    'status' => 'VERIFIED',
                    'is_current' => true,
                    'nama_file' => $podFileName,
                    'file_path' => $podPath,
                    'verified_at' => now(),
                    'catatan' => $podNote,
                ]);
            }
        }

        $shipment->update($updateData);
    }

    /**
     * 10. Generate Invoice Klien P19 (Finance) berdasarkan biaya riil aktual (zero hardcoded tariff defaults)
     */
    public function generateClientInvoice(Shipment $shipment, int|string|null $userId = null): ClientInvoice
    {
        if ($shipment->requiresDocReviewApprovalBlocking()) {
            throw new \RuntimeException('Penagihan Invoice diblokir: Draft PIB/PEB harus disetujui (Approve) oleh Customer atau SPV/Manager terlebih dahulu.');
        }

        if (empty($shipment->client_id)) {
            throw new \RuntimeException('Data Klien / Importir belum ditautkan pada shipment ini.');
        }

        return DB::transaction(function () use ($shipment, $userId) {
            // BR-13 Idempotency: jangan terbitkan invoice ganda untuk shipment yang sama (1 Project = 1 Nomor Invoice)
            $existing = ClientInvoice::findActivePrimaryForShipment($shipment->id, null, true);

            if ($existing) {
                $shipment->update(['status_tahap' => 'INVOICED_P19']);
                return $existing;
            }

            $talanganPabean = 0.0;
            $biayaPelayaran = 0.0;
            $jasaPpjk = 0.0;
            $trucking = 0.0;
            $quotationId = null;
            $lineItems = [];

            // 1. Talangan Pabean dari CeisaDocument (hanya bila BUKAN dibayar langsung oleh customer)
            $ceisaDoc = $shipment->ceisaDocument;
            if ($ceisaDoc && (float) ($ceisaDoc->total_billing ?? 0) > 0 && ($shipment->billing_payment_by ?? 'FINANCE') !== 'CUSTOMER') {
                $amt = (float) $ceisaDoc->total_billing;
                $talanganPabean += $amt;
                $lineItems[] = [
                    'description' => 'Talangan Bea Masuk & Pajak Impor (MPN G3)' . ($ceisaDoc->kode_billing ? " - Billing {$ceisaDoc->kode_billing}" : ''),
                    'line_kind' => 'REMBES',
                    'qty' => 1,
                    'unit' => 'Shipment',
                    'unit_price_idr' => $amt,
                    'amount' => $amt,
                ];
            }

            // 2. Biaya Operasional Lapangan riil (ShipmentOperationCost)
            foreach ($shipment->operationCosts()->get() as $cost) {
                $amt = (float) $cost->amount;
                if ($amt <= 0 || $cost->cost_category === 'REFUND') {
                    continue;
                }
                if ($cost->cost_category === 'TRUCKING') {
                    $trucking += $amt;
                } else {
                    $biayaPelayaran += $amt;
                }
                $lineItems[] = [
                    'description' => ($cost->category_label ?? $cost->cost_category) . ($cost->vendor_name ? " ({$cost->vendor_name})" : ''),
                    'line_kind' => in_array(strtoupper((string) $cost->cost_category), ['DO', 'EXTEND_DO_1', 'EXTEND_DO_2', 'EXTEND_DO_3', 'BHDL', 'STG', 'TKC', 'LOLO'], true) ? 'REMBES' : 'JASA',
                    'qty' => 1,
                    'unit' => 'Shipment',
                    'unit_price_idr' => $amt,
                    'amount' => $amt,
                ];
            }

            // 3. Tagihan Vendor disetujui/lunas (VendorBill APPROVED / PAID)
            foreach ($shipment->vendorBills()->whereIn('status', ['APPROVED', 'PAID'])->get() as $bill) {
                $amt = (float) $bill->amount;
                if ($amt <= 0) {
                    continue;
                }
                $vType = strtoupper((string) $bill->vendor_type);
                if ($vType === 'TRUCKING') {
                    $trucking += $amt;
                } elseif ($vType === 'CUSTOMS') {
                    $talanganPabean += $amt;
                } else {
                    $biayaPelayaran += $amt;
                }
                $lineItems[] = [
                    'description' => ($bill->vendor_type_label ?? $vType) . ($bill->ref_no ? " - Ref: {$bill->ref_no}" : ''),
                    'line_kind' => in_array($vType, ['CUSTOMS', 'TPS', 'SHIPPING_LINE'], true) ? 'REMBES' : 'JASA',
                    'qty' => 1,
                    'unit' => 'Shipment',
                    'unit_price_idr' => $amt,
                    'amount' => $amt,
                ];
            }

            // 4. Penawaran Harga (Quotation ACCEPTED) milik klien yang belum ditagihkan
            if ($shipment->client_id) {
                $invoicedQuotationIds = ClientInvoice::whereNotNull('quotation_id')->pluck('quotation_id')->all();
                $quotation = \App\Models\Quotation::with('lines')
                    ->where('client_id', $shipment->client_id)
                    ->where('status', 'ACCEPTED')
                    ->when(!empty($invoicedQuotationIds), fn ($q) => $q->whereNotIn('id', $invoicedQuotationIds))
                    ->latest('created_at')
                    ->first();

                if ($quotation) {
                    $quotationId = $quotation->id;
                    if ($quotation->lines->isNotEmpty()) {
                        foreach ($quotation->lines as $qLine) {
                            $amt = (float) $qLine->subtotal_idr;
                            if ($amt <= 0) {
                                continue;
                            }
                            $qQty = (float) ($qLine->quantity ?? 1);
                            $qUnitPrice = (float) ($qLine->unit_price_idr ?? ($qQty > 0 ? round($amt / $qQty, 2) : $amt));
                            $jasaPpjk += $amt;
                            $lineItems[] = [
                                'description' => $qLine->description,
                                'line_kind' => 'JASA',
                                'qty' => $qQty,
                                'unit' => trim((string) ($qLine->unit ?? '')) ?: null,
                                'unit_price_idr' => $qUnitPrice,
                                'amount' => $amt,
                            ];
                        }
                    } elseif ((float) $quotation->subtotal_idr > 0) {
                        $amt = (float) $quotation->subtotal_idr;
                        $jasaPpjk += $amt;
                        $lineItems[] = [
                            'description' => "Jasa Kepabeanan PPJK sesuai Penawaran {$quotation->quotation_no}",
                            'line_kind' => 'JASA',
                            'qty' => 1,
                            'unit' => 'Shipment',
                            'unit_price_idr' => $amt,
                            'amount' => $amt,
                        ];
                    }
                }
            }

            $subtotal = $talanganPabean + $biayaPelayaran + $jasaPpjk + $trucking;

            // PMK No. 71/PMK.03/2022: PPN Jasa Pengurusan Transportasi dari SystemSetting / TaxRule
            $dppJasa = $biayaPelayaran + $jasaPpjk + $trucking;
            $ppnRatePct = (float) \App\Models\SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1);
            $ppnJasa = round($dppJasa * ($ppnRatePct / 100), 2);
            $total = $subtotal + $ppnJasa;

            $invoice = ClientInvoice::create([
                'invoice_no' => ClientInvoice::generateInvoiceNo(),
                'invoice_type' => $dppJasa > 0 && $talanganPabean > 0 ? ClientInvoice::TYPE_GABUNGAN : ($dppJasa > 0 ? ClientInvoice::TYPE_JASA : ClientInvoice::TYPE_REMBES),
                'shipment_id' => $shipment->id,
                'quotation_id' => $quotationId,
                'client_id' => $shipment->client_id,
                'tanggal' => now(),
                'jatuh_tempo' => now()->addDays(14),
                'talangan_pabean_idr' => $talanganPabean,
                'biaya_pelayaran_idr' => $biayaPelayaran,
                'jasa_ppjk_idr' => $jasaPpjk,
                'biaya_trucking_idr' => $trucking,
                'subtotal_idr' => $subtotal,
                'ppn_jasa_idr' => $ppnJasa,
                'ppn_rate_pct' => $ppnRatePct,
                'total_tagihan_idr' => $total,
                'deposit_deducted_idr' => 0,
                'sisa_tagihan_idr' => $total,
                'status' => 'UNPAID',
                'created_by_user_id' => $userId ?? auth()->id(),
            ]);

            foreach ($lineItems as $lineItem) {
                \App\Models\ClientInvoiceLine::create([
                    'invoice_id' => $invoice->id,
                    'description' => $lineItem['description'],
                    'line_kind' => $lineItem['line_kind'] ?? 'JASA',
                    'qty' => $lineItem['qty'] ?? 1,
                    'unit' => $lineItem['unit'] ?? null,
                    'unit_price_idr' => $lineItem['unit_price_idr'] ?? $lineItem['amount'],
                    'amount' => $lineItem['amount'],
                ]);
            }

            $shipment->update([
                'status_tahap' => 'INVOICED_P19',
            ]);

            // Auto-Journaling Akuntansi Forwarding (DR Piutang AR, CR Pendapatan, CR PPN 1.1%, CR Talangan)
            if ($total > 0) {
                try {
                    $accountingService = app(\App\Services\Accounting\AccountingService::class);
                    $accountingService->recordClientInvoiceIssued($invoice, $userId ?? auth()->id());
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Gagal auto-journal invoice: " . $e->getMessage());
                }
            }

            // Email Automation Hook untuk invoice auto-generated
            try {
                $invoice->loadMissing('client');
                app(\App\Services\Email\EmailAutomationService::class)->trigger('finance.invoice_issued', [
                    'recipient_email' => $invoice->client?->email,
                    'client_name' => $invoice->client?->name ?? 'Klien',
                    'invoice_no' => $invoice->invoice_no,
                    'transaction_number' => $invoice->invoice_no,
                    'payment_amount' => 'Rp ' . number_format((float) $invoice->total_tagihan_idr, 0, ',', '.'),
                    'due_date' => $invoice->jatuh_tempo ? $invoice->jatuh_tempo->format('d/m/Y') : '-',
                    'linkable_type' => ClientInvoice::class,
                ], (string) $invoice->id);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Email automation trigger (generateClientInvoice) dilewati: " . $e->getMessage());
            }

            return $invoice;
        });
    }

    /**
     * 11. Penugasan Otomatis PIC Beban Terendah (Lowest Workload Balancing - autoPic)
     */
    public function autoAssignPics(Shipment $shipment): array
    {
        $assignments = [];
        $stages = Shipment::STAGES_PIPELINE;

        $todayStr = now()->toDateString();
        $leaveEmployeeIds = \App\Models\LeaveRequest::where('status', 'APPROVED')
            ->whereDate('from_date', '<=', $todayStr)
            ->whereDate('to_date', '>=', $todayStr)
            ->pluck('employee_id')
            ->filter()
            ->unique();

        $onLeaveUserIds = [];
        if ($leaveEmployeeIds->isNotEmpty()) {
            $empUsers = \App\Models\Employee::whereIn('id', $leaveEmployeeIds)
                ->whereNotNull('user_id')
                ->pluck('user_id');
            $directUsers = \App\Models\User::whereIn('employee_id', $leaveEmployeeIds)
                ->pluck('id');
            $onLeaveUserIds = $empUsers->merge($directUsers)->unique()->all();
        }

        foreach ($stages as $stg) {
            $roleCode = $stg['role'];
            $role = \App\Models\Role::where('code', $roleCode)->first();
            if (!$role) {
                continue;
            }

            // Ambil kandidat user aktif (kecualikan yang sedang cuti APPROVED hari ini)
            $candidates = $role->users()->where('is_active', true)->get();
            if ($candidates->isEmpty()) {
                continue;
            }

            $availableCandidates = $candidates
                ->reject(fn ($usr) => in_array($usr->id, $onLeaveUserIds, true))
                ->values();
            $pool = $availableCandidates->isNotEmpty() ? $availableCandidates : $candidates;

            // Urutkan berdasarkan beban kerja aktif terendah
            $sorted = $pool->sortBy(function ($usr) {
                return \App\Models\ShipmentPic::where('user_id', $usr->id)
                    ->whereHas('shipment', function ($sq) {
                        $sq->whereNull('closed_at');
                    })
                    ->count();
            })->values();

            $primaryPic = $sorted->first();
            $backupPic = $sorted->get(1);

            \App\Models\ShipmentPic::updateOrCreate(
                [
                    'shipment_id' => $shipment->id,
                    'process_code' => $stg['key'],
                ],
                [
                    'user_id' => $primaryPic->id,
                    'backup_id' => $backupPic?->id,
                ]
            );

            $assignments[$stg['key']] = [
                'primary' => $primaryPic->name,
                'backup' => $backupPic?->name,
            ];
        }

        return $assignments;
    }

    /**
     * 12. Ambil Alih PIC Tahap Tertentu (Take Over PIC)
     */
    public function takeOverPic(Shipment $shipment, string $processCode, int|string $newUserId): \App\Models\ShipmentPic
    {
        $pic = \App\Models\ShipmentPic::firstOrNew([
            'shipment_id' => $shipment->id,
            'process_code' => $processCode,
        ]);

        $oldUserId = $pic->user_id;
        $pic->user_id = $newUserId;
        if ($oldUserId && $oldUserId !== $newUserId) {
            $pic->backup_id = $oldUserId;
        }
        $pic->save();

        return $pic;
    }

    /**
     * 13. Pastikan setiap dokumen CeisaDocument (BC 2.0 / BC 3.0) terhubung dengan entitas Shipment (Tracking 11 Pos)
     */
    public function ensureShipmentForCeisaDocument(CeisaDocument $doc): Shipment
    {
        // 1. Cek relasi langsung atau relasi melalui foreign key (abaikan client_access scope agar tidak duplikat)
        $existing = Shipment::withoutGlobalScope('client_access')
            ->withTrashed()
            ->where('ceisa_document_id', $doc->id)
            ->first();
        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $this->ensureDoInitializedForShipment($existing);
            return $existing;
        }

        // 2. Tentukan jenis layanan
        $isExport = ($doc->jenis_dokumen === '30');
        $jenisLayanan = $isExport ? 'EKSPORT_BC30' : 'IMPORT_BC20';

        // 3. Tentukan client & vendor
        $client = null;
        if (!empty($doc->nama_perusahaan_lokal)) {
            $client = Client::where('name', 'like', "%{$doc->nama_perusahaan_lokal}%")->first();
        }
        if (!$client) {
            $client = Client::first();
        }
        if (!$client) {
            $fallbackName = trim((string) ($doc->nama_perusahaan_lokal ?: config('ceisa.company.name', 'Klien Umum PPJK'))) ?: 'Klien Umum PPJK';
            $fallbackCode = 'CLI-' . strtoupper(substr(md5($fallbackName), 0, 8));
            $client = Client::firstOrCreate(
                ['code' => $fallbackCode],
                [
                    'name' => $fallbackName,
                    'npwp' => $doc->npwp_perusahaan_lokal ?: config('ceisa.company.npwp', '0000000000000000'),
                    'client_type' => $isExport ? 'EKSPORTIR' : 'IMPORTIR_UMUM',
                    'is_active' => true,
                ]
            );
        }
        $vendor = ShippingVendor::first();

        // 4. Petakan status tahap
        $statusTahap = match ($doc->status) {
            'SPPB', 'NPE' => 'TRAFFIC_SPPB',
            'BILLING' => 'BILLING_ISSUED',
            'SUBMITTED', 'PROSES' => 'CEISA_SUBMITTED',
            default => 'DRAFT_REVIEW',
        };

        $valuta = $doc->kode_valuta ?: 'USD';
        $kurs = (float) ($doc->ndbm_kurs ?: 15850.0);
        $totalValuta = (float) ($doc->total_nilai ?? 0.0);
        $totalIdr = (float) ($doc->total_nilai_idr ?? ($totalValuta * $kurs));

        $header = $doc->raw_payload['header'] ?? [];
        $angkut = is_array($doc->raw_payload['pengangkut'][0] ?? null) ? $doc->raw_payload['pengangkut'][0] : [];
        $firstContainer = $doc->raw_payload['kontainer'][0]['nomorKontainer'] ?? null;

        $shipment = Shipment::create([
            'project_no' => Shipment::generateProjectNo(),
            'client_id' => $client?->id,
            'jenis_layanan' => $jenisLayanan,
            'nomor_bl_awb' => $header['nomorBl'] ?? $doc->nomor_bc11 ?? ('AJU-' . substr($doc->nomor_aju, -8)),
            'tgl_bl_awb' => $doc->tanggal_daftar ?? null,
            'shipping_vendor_id' => $vendor?->id,
            'nama_kapal' => $header['namaSaranaPengangkut'] ?? ($angkut['namaPengangkut'] ?? ($doc->nama_sarana_pengangkut ?? null)),
            'voyage_no' => $header['nomorVoyFlight'] ?? ($angkut['nomorPengangkut'] ?? ($doc->nomor_voyage ?? null)),
            'pelabuhan_muat' => $header['kodePelMuat'] ?? ($doc->raw_payload['kodePelMuat'] ?? null),
            'pelabuhan_bongkar' => $header['kodePelBongkar'] ?? ($doc->raw_payload['kodePelTujuan'] ?? ''),
            'eta_date' => $doc->tanggal_tiba ? Carbon::parse($doc->tanggal_tiba) : null,
            'free_time_days' => 7,
            'free_time_expired_at' => now()->addDays(7),
            'total_kontainer' => (int) ($doc->total_kontainer ?? 0),
            'nomor_kontainer' => $firstContainer,
            'total_kemasan' => (int) ($doc->total_kemasan ?? 0),
            'jenis_kemasan' => '',
            'total_bruto' => (float) ($doc->total_bruto ?? 0.0),
            'total_netto' => (float) ($doc->total_netto ?? 0.0),
            'kode_valuta' => $valuta,
            'total_nilai_valuta' => $totalValuta,
            'ndbm_kurs' => $kurs,
            'total_nilai_idr' => $totalIdr,
            'ceisa_document_id' => $doc->id,
            'status_tahap' => $statusTahap,
            'status_do' => in_array($doc->status, ['SPPB', 'NPE']) ? 'DO_RELEASED' : ($doc->status === 'BILLING' ? 'EMAIL_SENT' : 'PENDING_REQUEST'),
            'nomor_do' => in_array($doc->status, ['SPPB', 'NPE']) ? ('DO/RELEASE/' . date('Ym') . '/001') : null,
            'customs_channel' => $doc->jalur ?? 'HIJAU',
            'catatan' => "Sinkronisasi otomatis dokumen {$doc->jenis_dokumen_label} ({$doc->nomor_aju}) dengan sistem pelacakan 11 Pos alur pengapalan.",
        ]);

        // Inisialisasi 9 Slot Checklist Dokumen
        $slots = [
            'INVOICE' => 'Commercial Invoice Pemasok Luar Negeri',
            'PACKING_LIST' => 'Packing List Rincian Barang & Kemasan',
            'BL_AWB' => 'Bill of Lading (B/L) Asli / Sea Waybill',
            'COO_FORME' => 'Certificate of Origin (Form E / Form AK / SKA)',
            'INSURANCE' => 'Polis Sertifikat Asuransi Pengangkutan',
            'PERIJINAN_LARTAS' => 'Persetujuan Impor / LS Surveyor / BPOM (Jika Lartas)',
            'DO_ORIGINAL' => 'Delivery Order (DO) Pelayaran Rilis Resmi',
            'BUKTI_BAYAR_BILLING' => 'Bukti Penerimaan Negara (BPN) Billing MPN G3',
            'POD_SURAT_JALAN' => 'Bukti Pengantaran Gudang / Surat Jalan (POD)',
        ];

        $isCompletedStatus = in_array($doc->status, ['SPPB', 'NPE']);
        foreach ($slots as $code => $label) {
            $isVerified = $isCompletedStatus && in_array($code, ['INVOICE', 'PACKING_LIST', 'BL_AWB', 'COO_FORME', 'BUKTI_BAYAR_BILLING', 'DO_ORIGINAL']);
            ShipmentDocument::create([
                'shipment_id' => $shipment->id,
                'jenis_dokumen' => $code,
                'nama_file' => $isVerified ? (strtolower($code) . '_verified.pdf') : null,
                'status' => $isVerified ? 'VERIFIED' : 'MISSING',
                'catatan' => $label,
                'verified_at' => $isVerified ? now() : null,
            ]);
        }

        // Buat ShipmentItem jika ada di payload
        $rawBarang = $doc->raw_payload['barang'] ?? ($doc->raw_payload['item'] ?? []);
        if (!empty($rawBarang) && is_array($rawBarang)) {
            $urut = 1;
            foreach ($rawBarang as $b) {
                ShipmentItem::create([
                    'shipment_id' => $shipment->id,
                    'nomor_urut' => $urut++,
                    'uraian_barang' => $b['uraian'] ?? ($b['uraian_barang'] ?? 'Item Barang Kepabeanan'),
                    'kode_hs' => $b['hs_code'] ?? ($b['kode_hs'] ?? ($b['posTarif'] ?? null)),
                    'hs_confidence_score' => 0.95,
                    'hs_legal_basis' => 'BTKI 2022 / Penetapan Pabean',
                    'negara_asal' => $b['negara_asal'] ?? ($doc->negara_mitra_luar_negeri ?? 'CN'),
                    'jumlah_kemasan' => $b['jumlah'] ?? ($b['jumlah_kemasan'] ?? 10),
                    'jenis_kemasan' => $b['jenis_kemasan'] ?? 'CTN',
                    'berat_netto' => (float) ($b['netto'] ?? 1000.0),
                    'berat_bruto' => (float) ($b['bruto'] ?? 1100.0),
                    'nilai_fob' => (float) ($b['fob'] ?? ($b['cif'] ?? 10000.0)),
                    'tarif_bm_persen' => (float) ($b['tarif_bm'] ?? 5.0),
                    'tarif_ppn_persen' => (float) ($b['tarif_ppn'] ?? 11.0),
                    'tarif_pph_persen' => (float) ($b['tarif_pph'] ?? 2.5),
                ]);
            }
        }

        // Tetapkan PIC 11 Pos & otomatis buat antrian Delivery Order (DO)
        $shipment = $this->syncShipmentFromCeisaDocument($doc, $shipment, false);
        $this->autoAssignPics($shipment);
        $this->ensureDoInitializedForShipment($shipment);

        try {
            $kpi = app(WorkflowStepKpiService::class);
            $kpi->ensureInitialized($shipment);
            $actor = auth()->id() ? (string) auth()->id() : null;
            if ($client && ($client->legal_completeness['is_complete'] ?? false)) {
                $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_01_LEGAL_CUSTOMER', $actor, 'Legalitas customer lengkap.');
            }
        } catch (\Throwable) {
        }

        return $shipment;
    }

    /**
     * Hapus file fisik pada disk 'public' hanya jika tidak lagi dirujuk oleh record dokumen lain.
     */
    public function deleteStorageFileIfUnreferenced(
        ?string $filePath,
        array $excludeShipmentDocIds = [],
        array $excludeImportFileIds = [],
        array $excludeItemDocIds = [],
        array $excludePhotoIds = []
    ): bool {
        if (empty($filePath)) {
            return false;
        }

        $stillReferencedByShipmentDoc = ShipmentDocument::withTrashed()
            ->where('file_path', $filePath)
            ->when(!empty($excludeShipmentDocIds), fn($q) => $q->whereNotIn('id', $excludeShipmentDocIds))
            ->exists();

        if ($stillReferencedByShipmentDoc) {
            return false;
        }

        $stillReferencedByImportFile = ImportFile::query()
            ->where('file_path', $filePath)
            ->when(!empty($excludeImportFileIds), fn($q) => $q->whereNotIn('id', $excludeImportFileIds))
            ->exists();

        if ($stillReferencedByImportFile) {
            return false;
        }

        $stillReferencedByItemDoc = ShipmentItemDocument::withTrashed()
            ->where('file_path', $filePath)
            ->when(!empty($excludeItemDocIds), fn($q) => $q->whereNotIn('id', $excludeItemDocIds))
            ->exists();

        if ($stillReferencedByItemDoc) {
            return false;
        }

        $stillReferencedByPhoto = InspectionPhoto::withTrashed()
            ->where('file_path', $filePath)
            ->when(!empty($excludePhotoIds), fn($q) => $q->whereNotIn('id', $excludePhotoIds))
            ->exists();

        if ($stillReferencedByPhoto) {
            return false;
        }

        $deleted = false;
        foreach (['private', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($filePath)) {
                $deleted = (bool) $disk->delete($filePath) || $deleted;
            }
        }

        return $deleted;
    }

    /**
     * Hapus permanen proyek DRAFT beserta seluruh aset file dokumen & record turunannya.
     */
    public function deleteDraftProjectAndAssets(Shipment $shipment, bool $deleteLinkedCeisaDraft = true): array
    {
        if (!$shipment->isDraftDeletable()) {
            throw new \RuntimeException('Hanya proyek berstatus DRAFT (sebelum kirim CEISA & belum ada kode billing) yang dapat dihapus.');
        }

        return DB::transaction(function () use ($shipment, $deleteLinkedCeisaDraft) {
            $shipment->loadMissing(['ceisaDocument']);

            $shipmentDocs = $shipment->allDocuments()->withTrashed()->get();
            $itemDocs = $shipment->itemCustomsDocuments()->withTrashed()->get();
            $photos = $shipment->inspectionPhotos()->withTrashed()->get();

            $docIds = $shipmentDocs->pluck('id')->all();
            $itemDocIds = $itemDocs->pluck('id')->all();
            $photoIds = $photos->pluck('id')->all();

            $deletedFiles = 0;

            foreach ($shipmentDocs as $doc) {
                if ($this->deleteStorageFileIfUnreferenced($doc->file_path, $docIds, [], $itemDocIds, $photoIds)) {
                    $deletedFiles++;
                }
            }

            foreach ($itemDocs as $itemDoc) {
                if ($this->deleteStorageFileIfUnreferenced($itemDoc->file_path, $docIds, [], $itemDocIds, $photoIds)) {
                    $deletedFiles++;
                }
            }

            foreach ($photos as $photo) {
                if ($this->deleteStorageFileIfUnreferenced($photo->file_path, $docIds, [], $itemDocIds, $photoIds)) {
                    $deletedFiles++;
                }
            }

            foreach ([$shipment->do_file_path ?? null, $shipment->pod_file_path ?? null] as $extraPath) {
                if ($this->deleteStorageFileIfUnreferenced($extraPath, $docIds, [], $itemDocIds, $photoIds)) {
                    $deletedFiles++;
                }
            }

            $shipmentDir = "shipment_docs/{$shipment->id}";
            foreach (['private', 'public'] as $diskName) {
                $disk = Storage::disk($diskName);
                if ($disk->exists($shipmentDir) && empty($disk->allFiles($shipmentDir))) {
                    $disk->deleteDirectory($shipmentDir);
                }
            }

            $projectNo = $shipment->project_no;
            $ceisaDoc = $shipment->ceisaDocument;

            AuditLog::record('DELETE_DRAFT_PROJECT', 'Shipment', $shipment->id, [
                'project_no' => $projectNo,
                'status_tahap' => $shipment->status_tahap,
                'ceisa_document_id' => $ceisaDoc?->id,
                'deleted_files' => $deletedFiles,
            ], null);

            if (Schema::hasTable('import_documents')) {
                ImportDocument::where('shipment_id', $shipment->id)->update(['shipment_id' => null]);
            }
            if (Schema::hasTable('import_applications')) {
                ImportApplication::where('shipment_id', $shipment->id)->delete();
            }
            if (Schema::hasTable('shipment_stage_entries')) {
                DB::table('shipment_stage_entries')->where('shipment_id', $shipment->id)->delete();
            }
            if (Schema::hasTable('project_jump_requests')) {
                DB::table('project_jump_requests')->where('shipment_id', $shipment->id)->delete();
            }

            $shipment->itemCustomsDocuments()->withTrashed()->forceDelete();
            $shipment->items()->withTrashed()->forceDelete();
            $shipment->allDocuments()->withTrashed()->forceDelete();
            $shipment->inspectionPhotos()->withTrashed()->forceDelete();
            $shipment->pics()->delete();
            $shipment->events()->delete();
            $shipment->operationCosts()->delete();
            $shipment->costItems()->delete();

            $shipment->update(['ceisa_document_id' => null]);
            $shipment->forceDelete();

            if ($deleteLinkedCeisaDraft && $ceisaDoc && $ceisaDoc->isDraftDeletable()) {
                if (Schema::hasTable('ceisa_api_logs')) {
                    CeisaApiLog::where('nomor_aju', $ceisaDoc->nomor_aju)->delete();
                }
                if (Schema::hasTable('ceisa_document_versions')) {
                    DB::table('ceisa_document_versions')->where('ceisa_document_id', $ceisaDoc->id)->delete();
                }
                if (Schema::hasTable('document_review_comments')) {
                    DB::table('document_review_comments')->where('ceisa_document_id', $ceisaDoc->id)->delete();
                }
                $ceisaDoc->delete();
            }

            return [
                'project_no' => $projectNo,
                'deleted_files' => $deletedFiles,
            ];
        });
    }

    /**
     * Hapus permanen dokumen BC (2.0 / 3.0) berstatus DRAFT beserta proyek & aset dokumen terkait jika masih draft.
     */
    public function deleteDraftCeisaDocumentAndAssets(CeisaDocument $doc, bool $deleteDraftShipmentIfLinked = true): array
    {
        if (!$doc->isDraftDeletable()) {
            throw new \RuntimeException('Hanya dokumen pabean berstatus DRAFT (belum terkirim CEISA / belum memiliki kode billing) yang dapat dihapus.');
        }

        $linkedShipment = Shipment::withoutGlobalScope('client_access')
            ->withTrashed()
            ->where('ceisa_document_id', $doc->id)
            ->first();

        if ($linkedShipment) {
            if ($deleteDraftShipmentIfLinked) {
                return $this->deleteDraftProjectAndAssets($linkedShipment, true);
            }

            throw new \RuntimeException('Dokumen masih terhubung dengan proyek pengapalan aktif.');
        }

        return DB::transaction(function () use ($doc) {
            $nomorAju = $doc->nomor_aju;
            AuditLog::record('DELETE_DRAFT_CEISA_DOCUMENT', 'CeisaDocument', $doc->id, [
                'nomor_aju' => $nomorAju,
                'jenis_dokumen' => $doc->jenis_dokumen,
                'status' => $doc->status,
            ], null);

            if (Schema::hasTable('ceisa_api_logs')) {
                CeisaApiLog::where('nomor_aju', $nomorAju)->delete();
            }
            if (Schema::hasTable('ceisa_document_versions')) {
                DB::table('ceisa_document_versions')->where('ceisa_document_id', $doc->id)->delete();
            }
            if (Schema::hasTable('document_review_comments')) {
                DB::table('document_review_comments')->where('ceisa_document_id', $doc->id)->delete();
            }
            $doc->delete();

            return [
                'nomor_aju' => $nomorAju,
                'deleted_files' => 0,
            ];
        });
    }

    /**
     * Sinkronisasi lengkap data operasional dari CeisaDocument (BC 2.0 / BC 3.0) ke Shipment
     * agar setiap perubahan di modul /bc-20 maupun /bc-30 langsung tercermin di /core/do & /core/traffic.
     */
    public function syncShipmentFromCeisaDocument(CeisaDocument $doc, ?Shipment $shipment = null, bool $syncItems = true): Shipment
    {
        if ($shipment === null) {
            $shipment = Shipment::withoutGlobalScope('client_access')
                ->where('ceisa_document_id', $doc->id)
                ->first();

            if (!$shipment) {
                return $this->ensureShipmentForCeisaDocument($doc);
            }
        }

        $payload = is_array($doc->raw_payload) ? $doc->raw_payload : [];
        $header = is_array($payload['header'] ?? null) ? $payload['header'] : [];
        $firstCarrier = is_array($payload['pengangkut'][0] ?? null) ? $payload['pengangkut'][0] : [];
        $isExport = ((string) $doc->jenis_dokumen === '30');

        $updates = ['ceisa_document_id' => $doc->id];

        // 1. Jenis Layanan (BC 3.0 Eksport vs BC 2.0 Impor Laut/Udara)
        $caraAngkut = trim((string) ($firstCarrier['kodeCaraAngkut'] ?? ($payload['kodeCaraAngkut'] ?? ($payload['kodeJenisPengangkutan'] ?? ''))));
        if ($isExport) {
            $updates['jenis_layanan'] = 'EKSPORT_BC30';
        } elseif ($caraAngkut === '4') {
            $updates['jenis_layanan'] = 'IMPORT_AIR';
        } elseif ($caraAngkut !== '') {
            $updates['jenis_layanan'] = 'IMPORT_BC20';
        }

        // 2. Nomor & Tanggal B/L atau AWB (prioritas tab Dokumen 705/740/704/741, fallback header/payload)
        $blInfo = $this->extractBlFromCeisaPayload($payload, $header, (string) ($shipment->nomor_bl_awb ?? ''));
        if (!empty($blInfo['nomor'])) {
            $updates['nomor_bl_awb'] = $blInfo['nomor'];
        }
        if (!empty($blInfo['tanggal'])) {
            $updates['tgl_bl_awb'] = $blInfo['tanggal'];
        }

        // 3. Sarana Pengangkut (Kapal/Pesawat & Voyage/Flight)
        $vessel = trim((string) ($firstCarrier['namaPengangkut'] ?? ($header['namaSaranaPengangkut'] ?? ($payload['namaSaranaPengangkut'] ?? ''))));
        if ($vessel !== '') {
            $updates['nama_kapal'] = $vessel;
        }
        $voyage = trim((string) ($firstCarrier['nomorPengangkut'] ?? ($header['nomorVoyFlight'] ?? ($payload['nomorVoyFlight'] ?? ''))));
        if ($voyage !== '') {
            $updates['voyage_no'] = $voyage;
        }

        // 4. Pelabuhan Muat, Pelabuhan Bongkar, & Kode TPS
        $pol = strtoupper(trim((string) ($payload['kodePelMuat'] ?? ($header['kodePelMuat'] ?? ($payload['kodePelEkspor'] ?? ($header['kodePelEkspor'] ?? ''))))));
        if ($pol !== '') {
            $updates['pelabuhan_muat'] = $pol;
        }
        $pod = strtoupper(trim((string) ($payload['kodePelBongkar'] ?? ($header['kodePelBongkar'] ?? ($payload['kodePelTujuan'] ?? ($header['kodePelTujuan'] ?? ''))))));
        if ($pod !== '') {
            $updates['pelabuhan_bongkar'] = $pod;
        }

        $tps = strtoupper(trim((string) ($doc->kode_tps ?: ($payload['kodeTps'] ?? ($header['kodeTps'] ?? '')))));
        $isSyntheticExportTps = $isExport && $tps === 'TPS1' && trim((string) ($shipment->tps_location ?? '')) !== '';
        if ($tps !== '' && !$isSyntheticExportTps) {
            $updates['tps_location'] = $tps;
        }

        // 5. Tanggal Tiba (ETA untuk BC 2.0 + Free Time) & Tanggal Ekspor (ETD untuk BC 3.0)
        $rawTiba = $doc->tanggal_tiba ?: ($payload['tanggalTiba'] ?? ($header['tanggalTiba'] ?? null));
        $parsedEta = $this->parseCeisaSyncDate($rawTiba);
        if ($parsedEta) {
            if ($shipment->eta_date && $shipment->eta_date->format('Y-m-d') === $parsedEta->format('Y-m-d')) {
                $updates['eta_date'] = $shipment->eta_date;
            } else {
                $updates['eta_date'] = $parsedEta;
                if (empty($shipment->closed_at) && empty($shipment->gate_out_at)) {
                    $freeDays = max(1, (int) ($shipment->free_time_days ?: 7));
                    $updates['free_time_expired_at'] = $parsedEta->copy()->addDays($freeDays);
                }
            }
        }

        $rawEkspor = $payload['tanggalEkspor'] ?? ($firstCarrier['tanggalKeberangkatan'] ?? ($header['tanggalEkspor'] ?? null));
        $parsedEtd = $this->parseCeisaSyncDate($rawEkspor);
        if ($parsedEtd) {
            $updates['etd_date'] = $parsedEtd;
        }

        // 6. Kontainer, Kemasan, Berat, & Nilai Pabean
        if (array_key_exists('kontainer', $payload) && is_array($payload['kontainer'])) {
            $containerNos = collect($payload['kontainer'])
                ->map(fn ($c) => strtoupper(trim((string) (is_array($c) ? ($c['nomorKontainer'] ?? ($c['nomor'] ?? '')) : ''))))
                ->filter()
                ->unique()
                ->values()
                ->all();
            $updates['total_kontainer'] = count($payload['kontainer']);
            $updates['nomor_kontainer'] = !empty($containerNos) ? implode(', ', $containerNos) : null;
        } elseif ((int) ($doc->total_kontainer ?? 0) > 0) {
            $updates['total_kontainer'] = (int) $doc->total_kontainer;
        }

        if (!empty($payload['kemasan']) && is_array($payload['kemasan'])) {
            $sumKemasan = (int) collect($payload['kemasan'])->sum(fn ($k) => (int) ($k['jumlahKemasan'] ?? ($k['jumlah'] ?? 0)));
            $jenisList = collect($payload['kemasan'])
                ->map(fn ($k) => strtoupper(trim((string) ($k['kodeJenisKemasan'] ?? ($k['jenis'] ?? '')))))
                ->filter()
                ->unique()
                ->values()
                ->all();
            if ($sumKemasan > 0) {
                $updates['total_kemasan'] = $sumKemasan;
            }
            if (!empty($jenisList)) {
                $updates['jenis_kemasan'] = mb_substr(implode(', ', $jenisList), 0, 50);
            }
        } elseif ((int) ($doc->total_kemasan ?? 0) > 0) {
            $updates['total_kemasan'] = (int) $doc->total_kemasan;
        }

        if ((float) ($doc->total_bruto ?? 0) > 0) {
            $updates['total_bruto'] = (float) $doc->total_bruto;
        }
        if ((float) ($doc->total_netto ?? 0) > 0) {
            $updates['total_netto'] = (float) $doc->total_netto;
        }
        if (!empty($doc->kode_valuta)) {
            $updates['kode_valuta'] = strtoupper((string) $doc->kode_valuta);
        }
        if ((float) ($doc->ndbm_kurs ?? 0) > 0) {
            $updates['ndbm_kurs'] = (float) $doc->ndbm_kurs;
        }
        if ($doc->total_nilai !== null) {
            $updates['total_nilai_valuta'] = (float) $doc->total_nilai;
        }
        if ($doc->total_nilai_idr !== null) {
            $updates['total_nilai_idr'] = (float) $doc->total_nilai_idr;
        }

        // 7. Ringkasan Komoditas
        if (!empty($payload['barang']) && is_array($payload['barang'])) {
            $uraians = collect($payload['barang'])
                ->map(fn ($b) => trim((string) (is_array($b) ? ($b['uraian'] ?? ($b['uraianBarang'] ?? ($b['uraian_barang'] ?? ''))) : '')))
                ->filter()
                ->unique()
                ->take(3)
                ->values()
                ->all();
            if (!empty($uraians)) {
                $updates['commodity_summary'] = mb_substr(implode(', ', $uraians), 0, 250);
            }
        }

        // 8. Sinkronisasi Klien (Importir/Eksportir) dengan Client master tanpa menimpa bila masih default PPJK
        $matchedClient = $this->resolveExistingClientFromCeisa($doc, $payload, $isExport, !empty($shipment->client_id));
        if ($matchedClient && (string) $matchedClient->id !== (string) $shipment->client_id) {
            $updates['client_id'] = $matchedClient->id;
        }

        // 9. Deteksi Vendor Pelayaran/Maskapai saat data kapal/BL/kontainer berubah atau vendor belum terisi
        $effBl = (string) ($updates['nomor_bl_awb'] ?? ($shipment->nomor_bl_awb ?? ''));
        $effVessel = (string) ($updates['nama_kapal'] ?? ($shipment->nama_kapal ?? ''));
        $effCont = (string) ($updates['nomor_kontainer'] ?? ($shipment->nomor_kontainer ?? ''));
        $blChanged = isset($updates['nomor_bl_awb']) && $updates['nomor_bl_awb'] !== $shipment->nomor_bl_awb;
        $vesselChanged = isset($updates['nama_kapal']) && $updates['nama_kapal'] !== $shipment->nama_kapal;
        $contChanged = array_key_exists('nomor_kontainer', $updates) && $updates['nomor_kontainer'] !== $shipment->nomor_kontainer;

        if (empty($shipment->shipping_vendor_id) || $blChanged || $vesselChanged || $contChanged) {
            $vendorSignal = trim($effBl . ' ' . $effVessel . ' ' . $effCont);
            if ($vendorSignal !== '') {
                $matchedVendor = $this->extractionService->matchShippingVendorFromText($vendorSignal);
                if ($matchedVendor) {
                    $prevVendor = $shipment->shipping_vendor_id ? ShippingVendor::find($shipment->shipping_vendor_id) : null;
                    $prevEmail = $prevVendor?->pic_email ?: $prevVendor?->email;
                    $updates['shipping_vendor_id'] = $matchedVendor->id;
                    $newVendorEmail = $matchedVendor->pic_email ?: $matchedVendor->email;
                    if (!empty($newVendorEmail) && (empty($shipment->do_email_recipient) || ($prevEmail && strcasecmp((string) $shipment->do_email_recipient, $prevEmail) === 0))) {
                        $updates['do_email_recipient'] = $newVendorEmail;
                    }
                }
            }
        }

        // 10. Status Jalur / SPPB (non-regressive)
        if (!empty($doc->jalur)) {
            $jalurUp = strtoupper((string) $doc->jalur);
            $updates['customs_channel'] = $jalurUp;
            if ($jalurUp === 'MERAH') {
                $updates['spjm_received'] = true;
            }
        }
        if (strtoupper((string) $doc->status) === 'SPPB') {
            $updates['sppb_received'] = true;
        }

        $shipment->update($updates);
        $shipment = $shipment->fresh();

        if ($syncItems && !empty($payload['barang']) && is_array($payload['barang'])) {
            \App\Services\Ceisa\ShipmentItemSyncService::syncFromPayload($shipment, $payload, $isExport ? 'BC30' : 'BC20');
        }

        $this->ensureDoInitializedForShipment($shipment);

        return $shipment->fresh();
    }

    /**
     * Ekstrak Nomor & Tanggal B/L / AWB terbaik dari payload CEISA tanpa menimpa B/L asli dengan placeholder sintetik.
     *
     * @return array{nomor:?string,tanggal:?string}
     */
    protected function extractBlFromCeisaPayload(array $payload, array $header, string $currentShipmentBl = ''): array
    {
        $priorityCodes = ['705', '740', '704', '741'];
        $docs = is_array($payload['dokumen'] ?? null) ? $payload['dokumen'] : [];
        $matchedNo = null;
        $matchedDate = null;

        foreach ($priorityCodes as $targetCode) {
            foreach ($docs as $d) {
                if (!is_array($d) || (string) ($d['kodeDokumen'] ?? '') !== $targetCode) {
                    continue;
                }
                $cand = trim((string) ($d['nomorDokumen'] ?? ''));
                if ($cand !== '' && $cand !== '-') {
                    $matchedNo = $cand;
                    $matchedDate = $this->parseCeisaSyncDate($d['tanggalDokumen'] ?? null)?->toDateString();
                    break 2;
                }
            }
        }

        if ($matchedNo === null) {
            $fallback = trim((string) ($header['nomorBl'] ?? ($payload['nomorBl'] ?? ($payload['blNumber'] ?? ''))));
            if ($fallback !== '' && $fallback !== '-') {
                $matchedNo = $fallback;
            }
        }

        if ($matchedDate === null) {
            $matchedDate = $this->parseCeisaSyncDate($header['tanggalBl'] ?? ($payload['tanggalBl'] ?? null))?->toDateString();
        }

        // Hindari menimpa nomor B/L riil dengan placeholder bawaan DocumentBC20Service ('BL-YYYYMMDD-01')
        $isSyntheticPlaceholder = $matchedNo !== null && (bool) preg_match('/^BL-\d{8}-01$/', $matchedNo);
        $hasRealCurrentBl = $currentShipmentBl !== ''
            && !preg_match('/^(AJU-[A-Z0-9]+|BL-[A-Z0-9]{8}|BL-\d{8}-01)$/', $currentShipmentBl);

        if ($isSyntheticPlaceholder && $hasRealCurrentBl) {
            $matchedNo = null;
        }

        return [
            'nomor' => $matchedNo,
            'tanggal' => $matchedDate,
        ];
    }

    protected function parseCeisaSyncDate(mixed $raw): ?Carbon
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '' || $val === '-' || str_starts_with($val, '0000-00-00')) {
            return null;
        }

        try {
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $val)) {
                return Carbon::createFromFormat('d-m-Y', $val)->startOfDay();
            }
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $val)) {
                return Carbon::createFromFormat('d/m/Y', $val)->startOfDay();
            }

            return Carbon::parse($val);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function resolveExistingClientFromCeisa(CeisaDocument $doc, array $payload, bool $isExport, bool $hasExistingClient): ?Client
    {
        $targetKode = $isExport ? '2' : '1';
        $entitasList = is_array($payload['entitas'] ?? null) ? $payload['entitas'] : [];
        $targetEntity = collect($entitasList)->first(fn ($e) => is_array($e) && (string) ($e['kodeEntitas'] ?? '') === $targetKode);

        $rawName = trim((string) ($targetEntity['namaEntitas'] ?? ($doc->nama_perusahaan_lokal ?? '')));
        $rawNpwp = preg_replace('/[^0-9]/', '', (string) ($targetEntity['nomorIdentitas'] ?? ($doc->npwp_perusahaan_lokal ?? '')));

        $defaultPpjkName = trim((string) config('ceisa.company.name', ''));
        $defaultPpjkNpwp = preg_replace('/[^0-9]/', '', (string) config('ceisa.company.npwp', ''));

        $isFallbackPpjk = ($rawNpwp !== '' && $defaultPpjkNpwp !== '' && $rawNpwp === $defaultPpjkNpwp)
            && ($rawName === '' || ($defaultPpjkName !== '' && strcasecmp($rawName, $defaultPpjkName) === 0));
        if ($hasExistingClient && $isFallbackPpjk) {
            return null;
        }

        if ($rawNpwp !== '' && !preg_match('/^0+$/', $rawNpwp)) {
            $byNpwp = Client::where('npwp', $rawNpwp)->first();
            if (!$byNpwp && strlen($rawNpwp) === 22) {
                $npwp16 = substr($rawNpwp, 0, 16);
                $byNpwp = Client::where('npwp', $npwp16)
                    ->orWhere('npwp', 'like', $npwp16 . '%')
                    ->first();
            }
            if ($byNpwp) {
                return $byNpwp;
            }
        }

        if ($rawName !== '' && !($hasExistingClient && $defaultPpjkName !== '' && strcasecmp($rawName, $defaultPpjkName) === 0)) {
            return Client::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($rawName)])->first();
        }

        return null;
    }
}
