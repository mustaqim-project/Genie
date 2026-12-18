<?php

namespace App\Services\Shipment;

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

class DocumentExtractionService
{
    use \App\Services\Shipment\Extraction\ExtractsPdfTextAndOcrTrait;
    use \App\Services\Shipment\Extraction\DetectsPartiesAndTransportTrait;
    use \App\Services\Shipment\Extraction\ParsesCargoAndCommercialTrait;
    use \App\Services\Shipment\Extraction\ExtractsBundleAndCooTrait;

    protected CeisaHsCodeService $hsCodeService;
    protected CeisaKursService $kursService;

    /** @var array<string, array<string, mixed>> */
    protected static array $fileTextCache = [];

    public function __construct(CeisaHsCodeService $hsCodeService, CeisaKursService $kursService)
    {
        $this->hsCodeService = $hsCodeService;
        $this->kursService = $kursService;
        $this->ensurePdfParserAutoloaded();
    }

    /**
     * Memastikan class Smalot\PdfParser terautoload dengan baik di berbagai environment
     */
    protected function ensurePdfParserAutoloaded(): void
    {
        if (!class_exists(\Smalot\PdfParser\Parser::class)) {
            spl_autoload_register(function ($class) {
                $prefix = 'Smalot\\PdfParser\\';
                $baseDir = base_path('vendor/smalot/pdfparser/src/Smalot/PdfParser/');
                $len = strlen($prefix);
                if (strncmp($prefix, $class, $len) !== 0) {
                    return;
                }
                $relativeClass = substr($class, $len);
                $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
                if (file_exists($file)) {
                    require_once $file;
                }
            });
        }
    }

    /**
     * Ekstraksi cerdas dengan pilihan mode fleksibel:
     * - false / '0' / 'off': 100% Rule Engine + BTKI DB (tanpa AI)
     * - true / '1' / 'force': Paksa AI Hybrid (fail-closed jika AI tidak aktif/gagal)
     * - 'auto' / 'if_available': Aktifkan AI secara otomatis jika tersedia, dan fallback aman ke Tanpa-AI jika belum dikonfigurasi/gagal.
     */
    public function extractFromDocumentsAuto(
        array $files,
        ?string $selectedClientId = null,
        ?string $aiModel = null,
        string|bool $aiMode = 'auto',
        ?string $preferredType = null
    ): array {
        $modeStr = is_bool($aiMode) ? ($aiMode ? '1' : '0') : strtolower(trim((string) $aiMode));

        if (in_array($modeStr, ['0', 'false', 'off', 'no_ai'], true)) {
            $res = $this->extractFromDocuments($files, $selectedClientId, $aiModel, false, $preferredType);
            $res['ai_available'] = $this->isAiServiceAvailable();
            return $res;
        }

        if (in_array($modeStr, ['1', 'true', 'force', 'on'], true)) {
            $res = $this->extractFromDocuments($files, $selectedClientId, $aiModel, true, $preferredType);
            $res['ai_available'] = $this->isAiServiceAvailable();
            return $res;
        }

        // Mode 'auto' (aktifkan AI jika tersedia, atau fallback mulus ke Rule Engine Tanpa-AI)
        $aiAvailable = $this->isAiServiceAvailable();
        if ($aiAvailable) {
            try {
                $res = $this->extractFromDocuments($files, $selectedClientId, $aiModel, true, $preferredType);
                $res['ai_available'] = true;
                $res['ai_auto_activated'] = true;
                return $res;
            } catch (\Throwable $e) {
                $offline = $this->extractFromDocuments($files, $selectedClientId, null, false, $preferredType);
                $offline['ai_available'] = true;
                $offline['ai_auto_activated'] = false;
                $offline['ai_warning'] = 'Gateway AI gagal (' . $e->getMessage() . '), fallback otomatis ke Rule Engine Tanpa-AI.';
                return $offline;
            }
        }

        $offline = $this->extractFromDocuments($files, $selectedClientId, null, false, $preferredType);
        $offline['ai_available'] = false;
        $offline['ai_auto_activated'] = false;
        return $offline;
    }

    public function isAiServiceAvailable(): bool
    {
        if (!class_exists(\App\Services\Ai\OpenAiCustomsService::class)) {
            return false;
        }
        try {
            $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
            return method_exists($aiService, 'isAvailable')
                ? $aiService->isAvailable()
                : ($aiService->getEndpoint() !== '' && $aiService->getApiKey() !== '');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Ekstraksi cerdas dari seluruh dokumen yang diunggah (B/L, Invoice, Packing List, dll).
     * Tipe kepabeanan (IMPORT atau EXPORT) wajib dipilih eksplisit - tidak ada deteksi otomatis.
     */
    public function extractFromDocuments(array $files, ?string $selectedClientId = null, ?string $aiModel = null, bool $useAi = false, ?string $preferredType = null): array
    {
        $normalizedType = strtoupper(trim((string) $preferredType));
        if (!in_array($normalizedType, ['IMPORT', 'EXPORT'], true)) {
            throw new \InvalidArgumentException('Tipe kepabeanan (IMPORT atau EXPORT) wajib dipilih terlebih dahulu.');
        }

        $this->ensurePdfParserAutoloaded();
        $expanded = $this->expandAndClassifyBundle($files, $useAi);
        $rawTextCombined = $expanded['combined_text'];
        $fileNames = $expanded['file_names'];
        $bundleFilesDetected = $expanded['bundle_files_detected'];
        $hasImageOnlyFiles = $expanded['has_image_only'];
        $filesData = $expanded['files_data'];
        $sections = $this->extractDocumentSections($filesData);
        $blSource = trim($sections['bl_text']) !== '' ? $sections['bl_text'] : $rawTextCombined;
        $invoiceOnlySource = trim($sections['invoice_text']);
        $invoiceSource = $invoiceOnlySource !== '' ? $invoiceOnlySource : $rawTextCombined;
        $packingSource = trim($sections['packing_text']);
        $cooSource = trim((string) ($sections['coo_text'] ?? ''));
        $hasStructuredItemSource = ($invoiceOnlySource !== '' || $packingSource !== '');

        // 1. Jenis Layanan sesuai pilihan eksplisit pengguna (Impor BC 2.0 atau Ekspor BC 3.0)
        $isExport = ($normalizedType === 'EXPORT');
        $jenisLayanan = $isExport ? 'EKSPORT_BC30' : 'IMPORT_BC20';

        // 2. AI Bundle Extraction (fail-closed jika $useAi === true)
        $aiUsed = false;
        $aiBundle = [];
        if ($useAi) {
            if (!class_exists(\App\Services\Ai\OpenAiCustomsService::class)) {
                throw new \RuntimeException('Layanan AI OpenAiCustomsService tidak tersedia.');
            }

            /** @var \App\Services\Ai\OpenAiCustomsService $aiService */
            $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
            $aiBundle = $aiService->analyzeDocumentBundle($filesData, $aiModel, $isExport ? 'EXPORT' : 'IMPORT');

            if (empty($aiBundle['success'])) {
                throw new \RuntimeException((string) ($aiBundle['error'] ?? 'Ekstraksi dokumen melalui gateway AI gagal.'));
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
                throw new \RuntimeException('Respon AI bundle kosong atau tidak memuat field kepabeanan yang valid.');
            }

            $aiUsed = true;
        }

        // 3. Deteksi Vendor Pelayaran (Shipping Line) - prioritaskan dokumen B/L
        $shippingVendor = $this->detectShippingVendor($blSource, $fileNames)
            ?? $this->detectShippingVendor($rawTextCombined, $fileNames);
        if ($aiUsed && !$shippingVendor && !empty($aiBundle['shipping_line'])) {
            $shippingVendor = $this->detectShippingVendor((string) $aiBundle['shipping_line'], []);
        }

        // 4. Deteksi Client / Consignee / Exporter (hanya mencocokkan klien existing, tidak pernah auto-create)
        $clientText = $rawTextCombined;
        if ($aiUsed && !empty($aiBundle['client_name'])) {
            $clientText .= "\nIMPORTER:\n" . $aiBundle['client_name'];
            if (!empty($aiBundle['client_npwp'])) {
                $clientText .= "\nNPWP: " . $aiBundle['client_npwp'];
            }
        }
        $localClientCandidate = $this->detectLocalClientCandidate($clientText, $isExport);
        $client = $this->detectClient($clientText, $selectedClientId, $isExport);

        // 5. Deteksi Eksportir / Supplier (BC 2.0) atau Buyer / Consignee (BC 3.0) - prioritaskan Invoice, lalu B/L
        $exporterData = $this->detectExporter($invoiceSource, $isExport);
        if (empty($exporterData['name']) || empty($exporterData['address']) || empty($exporterData['country'])) {
            $blExporter = $blSource !== $invoiceSource ? $this->detectExporter($blSource, $isExport) : [];
            $combinedExporter = $this->detectExporter($rawTextCombined, $isExport);
            $exporterData['name'] = $exporterData['name'] ?? ($blExporter['name'] ?? $combinedExporter['name'] ?? null);
            $exporterData['address'] = $exporterData['address'] ?? ($blExporter['address'] ?? $combinedExporter['address'] ?? null);
            $exporterData['country'] = $exporterData['country'] ?? ($blExporter['country'] ?? $combinedExporter['country'] ?? null);
        }
        if ($aiUsed) {
            $exporterData['name'] = $exporterData['name'] ?? ($aiBundle['partner_name'] ?? $aiBundle['shipper_name'] ?? $aiBundle['buyer_nama'] ?? null);
            $exporterData['address'] = $exporterData['address'] ?? ($aiBundle['partner_address'] ?? $aiBundle['buyer_alamat'] ?? null);
            $exporterData['country'] = $exporterData['country'] ?? ($aiBundle['partner_country'] ?? $aiBundle['buyer_negara'] ?? null);
        }

        // 6. Deteksi Nomor B/L atau AWB & Tanggal B/L - khusus dari dokumen B/L (fallback teks gabungan)
        $blNumber = $this->detectBlNumber($blSource, $fileNames, $shippingVendor)
            ?? $this->detectBlNumber($rawTextCombined, $fileNames, $shippingVendor);
        if ($aiUsed && !empty($aiBundle['bl_number'])) {
            $blNumber = (string) $aiBundle['bl_number'];
        }
        $blDate = $this->detectBlDate($blSource) ?? $this->detectBlDate($rawTextCombined);
        if ($aiUsed && !empty($aiBundle['bl_date'])) {
            $blDate = $this->parseFlexibleDate((string) $aiBundle['bl_date']) ?? (string) $aiBundle['bl_date'];
        }

        // 7. Deteksi Nomor Invoice & Tanggal - khusus dari dokumen Invoice (fallback teks gabungan)
        $invoiceInfo = $this->detectInvoiceHeader($invoiceSource);
        if (empty($invoiceInfo['number']) || empty($invoiceInfo['date'])) {
            $fallbackInv = $this->detectInvoiceHeader($rawTextCombined);
            $invoiceInfo['number'] = $invoiceInfo['number'] ?? ($fallbackInv['number'] ?? null);
            $invoiceInfo['date'] = $invoiceInfo['date'] ?? ($fallbackInv['date'] ?? null);
        }
        if ($aiUsed) {
            $invoiceInfo['number'] = !empty($aiBundle['invoice_number']) ? (string) $aiBundle['invoice_number'] : $invoiceInfo['number'];
            $invoiceInfo['date'] = !empty($aiBundle['invoice_date']) ? (string) $aiBundle['invoice_date'] : ($aiBundle['bl_date'] ?? $invoiceInfo['date']);
        }
        if (!$blDate && !empty($invoiceInfo['date'])) {
            $blDate = $invoiceInfo['date'];
        }

        // 7b. Deteksi Nomor & Tanggal Packing List (prioritaskan segmen PL, fallback ke Invoice No jika PL memakai nomor Invoice)
        $packingInfo = $this->detectPackingListHeader($packingSource, $invoiceInfo);
        if ($aiUsed && !empty($aiBundle['packing_list_number'])) {
            $packingInfo['number'] = (string) $aiBundle['packing_list_number'];
        }
        if ($aiUsed && !empty($aiBundle['packing_list_date'])) {
            $packingInfo['date'] = $this->parseFlexibleDate((string) $aiBundle['packing_list_date']) ?? (string) $aiBundle['packing_list_date'];
        }

        // 8. Deteksi Sarana Pengangkut (Vessel / Flight & Voyage) - dari dokumen B/L
        $vesselData = $this->detectVesselAndVoyage($blSource, $shippingVendor);
        if (empty($vesselData['name']) || empty($vesselData['voyage'])) {
            $fallbackVessel = $this->detectVesselAndVoyage($rawTextCombined, $shippingVendor);
            $vesselData['name'] = $vesselData['name'] ?? ($fallbackVessel['name'] ?? null);
            $vesselData['voyage'] = $vesselData['voyage'] ?? ($fallbackVessel['voyage'] ?? null);
        }
        if ($aiUsed) {
            $vesselData['name'] = !empty($aiBundle['vessel_name']) ? (string) $aiBundle['vessel_name'] : $vesselData['name'];
            $vesselData['voyage'] = !empty($aiBundle['voyage_number'] ?? $aiBundle['voyage_no'] ?? null)
                ? (string) ($aiBundle['voyage_number'] ?? $aiBundle['voyage_no'])
                : $vesselData['voyage'];
        }

        // 9. Deteksi Pelabuhan Muat, Bongkar, & Kantor Pabean - dari dokumen B/L
        $ports = $this->detectPorts($blSource, $isExport);
        if (empty($ports['pol_code']) || empty($ports['pod_code']) || empty($ports['pol'])) {
            $fallbackPorts = $this->detectPorts($rawTextCombined, $isExport);
            foreach (['pol', 'pod', 'pol_code', 'pod_code', 'kode_kantor', 'pod_delivery'] as $pKey) {
                if (empty($ports[$pKey]) && !empty($fallbackPorts[$pKey])) {
                    $ports[$pKey] = $fallbackPorts[$pKey];
                }
            }
        }
        if ($aiUsed) {
            if (!empty($aiBundle['port_of_loading'])) {
                $polResolved = $this->resolvePortFromReference((string) $aiBundle['port_of_loading'], $isExport);
                $ports['pol'] = $polResolved['code'] ?? (string) $aiBundle['port_of_loading'];
                $ports['pol_code'] = $polResolved['code'] ?? $ports['pol_code'];
            }
            if (!empty($aiBundle['port_of_discharge'])) {
                $podResolved = $this->resolvePortFromReference((string) $aiBundle['port_of_discharge'], !$isExport);
                $ports['pod'] = $podResolved['code'] ?? (string) $aiBundle['port_of_discharge'];
                $ports['pod_code'] = $podResolved['code'] ?? $ports['pod_code'];
            }
            if (empty($ports['pod_delivery']) && !empty($aiBundle['place_of_delivery'])) {
                $ports['pod_delivery'] = Str::limit(trim((string) $aiBundle['place_of_delivery']), 100, '');
            }
            if (empty($ports['kode_kantor'])) {
                $localIdPort = $isExport ? ($ports['pol_code'] ?? null) : ($ports['pod_code'] ?? null);
                $ports['kode_kantor'] = $this->resolveKantorByPort($localIdPort);
            }
        }
        if (empty($exporterData['country'])) {
            $targetPortCode = $isExport ? ($ports['pod_code'] ?? null) : ($ports['pol_code'] ?? null);
            if ($targetPortCode && strlen($targetPortCode) >= 2) {
                $candCountry = strtoupper(substr($targetPortCode, 0, 2));
                $negaraOpts = CeisaReference::options('negara');
                if ($candCountry !== 'ZZ' && (empty($negaraOpts) || isset($negaraOpts[$candCountry]))) {
                    $exporterData['country'] = $candCountry;
                }
            }
        }

        $vesselFlag = $this->detectVesselFlag(
            $blSource . "\n" . $rawTextCombined,
            $shippingVendor,
            $vesselData['name'] ?? null,
            $ports,
            $isExport
        );
        if ($aiUsed && empty($vesselFlag) && !empty($aiBundle['vessel_flag'])) {
            $candFlag = strtoupper(trim((string) $aiBundle['vessel_flag']));
            if (preg_match('/^[A-Z]{2}$/', $candFlag)) {
                $vesselFlag = $candFlag;
                CeisaReference::ensureExists('negara', $vesselFlag);
            }
        } elseif (!empty($vesselFlag)) {
            CeisaReference::ensureExists('negara', $vesselFlag);
        }

        // Deteksi Cara Pengangkutan CEISA ('1' Laut, '4' Udara) - dari B/L
        $caraAngkut = $this->detectTransportMode($blSource, $fileNames, $ports, $blNumber);
        if ($aiUsed && in_array((string) ($aiBundle['transport_mode'] ?? ''), ['1', '4'], true)) {
            $caraAngkut = (string) $aiBundle['transport_mode'];
        }

        // 10. Deteksi Tanggal ETA & ETD - prioritaskan B/L
        $etaDate = $this->detectEtaDate($blSource, $blDate ?: ($invoiceInfo['date'] ?? null))
            ?? $this->detectEtaDate($rawTextCombined, $invoiceInfo['date'] ?? null);
        if ($aiUsed && !empty($aiBundle['eta'])) {
            try {
                $etaDate = Carbon::parse((string) $aiBundle['eta']);
            } catch (\Throwable) {
            }
        }
        $bundleExtras = $this->extractBundleExtras($blSource, $fileNames, $etaDate);
        if (empty($bundleExtras['coo_number']) || empty($bundleExtras['sc_po_number']) || empty($bundleExtras['commodity_summary'])) {
            $combinedExtras = $this->extractBundleExtras($rawTextCombined, $fileNames, $etaDate);
            foreach (['etd_date', 'coo_number', 'sc_po_number', 'commodity_summary'] as $exKey) {
                if (empty($bundleExtras[$exKey]) && !empty($combinedExtras[$exKey])) {
                    $bundleExtras[$exKey] = $combinedExtras[$exKey];
                }
            }
        }
        $cooDetails = $this->extractCooDetails($cooSource !== '' ? $cooSource : $rawTextCombined, $fileNames);
        if (!empty($cooDetails['coo_number'])) {
            $bundleExtras['coo_number'] = $cooDetails['coo_number'];
        }
        if ($aiUsed) {
            if (!empty($aiBundle['etd'])) {
                $bundleExtras['etd_date'] = (string) $aiBundle['etd'];
            }
            if (!empty($aiBundle['commodity_summary'])) {
                $bundleExtras['commodity_summary'] = (string) $aiBundle['commodity_summary'];
            }
            if (empty($bundleExtras['sc_po_number']) && !empty($aiBundle['sc_po_number'])) {
                $bundleExtras['sc_po_number'] = trim((string) $aiBundle['sc_po_number']);
            }
            if (empty($bundleExtras['coo_number']) && !empty($aiBundle['coo_number'])) {
                $bundleExtras['coo_number'] = trim((string) $aiBundle['coo_number']);
            }
            if (empty($cooDetails['coo_date']) && !empty($aiBundle['coo_date'])) {
                $cooDetails['coo_date'] = $this->parseFlexibleDate((string) $aiBundle['coo_date']) ?? (string) $aiBundle['coo_date'];
            }
        }

        // 11. Deteksi Kontainer (Jumlah, Nomor & Validasi ISO 6346) - khusus dari B/L (fallback teks gabungan)
        $containerData = $this->detectContainers($blSource, $fileNames, $shippingVendor);
        if ((int) ($containerData['count'] ?? 0) === 0 || empty($containerData['numbers'])) {
            $fallbackCont = $this->detectContainers($rawTextCombined, $fileNames, $shippingVendor);
            if ((int) ($fallbackCont['count'] ?? 0) > 0 && !empty($fallbackCont['numbers'])) {
                $containerData = $fallbackCont;
            }
        }
        if ($aiUsed) {
            $aiContainers = $aiBundle['nomor_kontainer'] ?? null;
            if (empty($aiContainers) && !empty($aiBundle['container_numbers']) && is_array($aiBundle['container_numbers'])) {
                $aiContainers = implode(', ', $aiBundle['container_numbers']);
            }
            if (!empty($aiContainers)) {
                $containerData['numbers'] = (string) $aiContainers;
                $containerData['count'] = max(1, (int) ($aiBundle['total_kontainer'] ?? count(array_filter(explode(',', $containerData['numbers'])))));
            }
        }
        $normalizedContainers = $this->normalizeAndValidateContainers($containerData['numbers'] ?? '');
        if (!empty($normalizedContainers['valid_numbers'])) {
            $cleanContainerList = implode(', ', $normalizedContainers['valid_numbers']);
            $containerData['numbers'] = $cleanContainerList;
            $containerData['count'] = max((int) ($containerData['count'] ?? 0), count($normalizedContainers['valid_numbers']));
        }
        $containerContextText = $blSource ?: $rawTextCombined;
        if ($aiUsed && !empty($aiBundle['ukuran_kontainer'])) {
            $containerContextText = trim($containerContextText . ' ' . (string) $aiBundle['ukuran_kontainer']);
        }
        $containerDetails = $this->buildContainerDetails($normalizedContainers['valid_numbers'] ?? [], $containerContextText);

        // 12. Deteksi Kemasan & Bobot (Tab Kemasan & Petikemas -> prioritaskan B/L, lalu Packing List/Invoice)
        $packageData = $this->detectPackagingAndWeights($blSource);
        $blHadKemasan = ($packageData['total_kemasan'] > 0);
        if (!$blHadKemasan || $packageData['total_bruto'] <= 0 || $packageData['total_netto'] <= 0 || empty($packageData['merk_kemasan'])) {
            $fallbackPkg = $this->detectPackagingAndWeights(trim($packingSource . "\n" . $invoiceSource . "\n" . $rawTextCombined));
            if (!$blHadKemasan && $fallbackPkg['total_kemasan'] > 0) {
                $packageData['total_kemasan'] = $fallbackPkg['total_kemasan'];
            }
            if ((!$blHadKemasan || empty($packageData['jenis_kemasan'])) && !empty($fallbackPkg['jenis_kemasan'])) {
                $packageData['jenis_kemasan'] = $fallbackPkg['jenis_kemasan'];
            }
            if (empty($packageData['merk_kemasan']) && !empty($fallbackPkg['merk_kemasan'])) {
                $packageData['merk_kemasan'] = $fallbackPkg['merk_kemasan'];
            }
            if ($packageData['total_bruto'] <= 0 && $fallbackPkg['total_bruto'] > 0) {
                $packageData['total_bruto'] = $fallbackPkg['total_bruto'];
            }
            if ($packageData['total_netto'] <= 0 && $fallbackPkg['total_netto'] > 0) {
                $packageData['total_netto'] = $fallbackPkg['total_netto'];
            }
        }
        if ($aiUsed) {
            if (!empty($aiBundle['total_kemasan'])) {
                $packageData['total_kemasan'] = (int) $aiBundle['total_kemasan'];
            }
            if (!empty($aiBundle['jenis_kemasan'])) {
                $packageData['jenis_kemasan'] = $this->normalizeKemasanCode((string) $aiBundle['jenis_kemasan']);
            }
            if (!empty($aiBundle['merk_kemasan'])) {
                $packageData['merk_kemasan'] = mb_substr(trim((string) $aiBundle['merk_kemasan']), 0, 50);
            }
            $aiBruto = $aiBundle['total_bruto'] ?? $aiBundle['gross_weight_kg'] ?? null;
            if ($aiBruto !== null && (float) $aiBruto > 0) {
                $packageData['total_bruto'] = (float) $aiBruto;
            }
            $aiNetto = $aiBundle['total_netto'] ?? $aiBundle['net_weight_kg'] ?? null;
            if ($aiNetto !== null && (float) $aiNetto > 0) {
                $packageData['total_netto'] = (float) $aiNetto;
            }
        }

        // 13. Deteksi Nilai Komersial & Valuta (PIB/PEB) - khusus dari dokumen Invoice (fallback teks gabungan)
        $commercialData = $this->detectCommercialValues($invoiceSource, $isExport);
        if ((float) ($commercialData['value'] ?? 0) <= 0) {
            $fallbackComm = $this->detectCommercialValues($rawTextCombined, $isExport);
            if ((float) ($fallbackComm['value'] ?? 0) > 0) {
                $commercialData = $fallbackComm;
            }
        }
        if ($aiUsed) {
            if (!empty($aiBundle['currency'])) {
                $commercialData['currency'] = strtoupper((string) $aiBundle['currency']);
                $kursInfo = $this->kursService->getActiveKurs($commercialData['currency']);
                $commercialData['kurs'] = (float) ($kursInfo['nilai_kurs'] ?? $commercialData['kurs'] ?? 0);
            }
            $aiCif = $aiBundle['total_cif'] ?? $aiBundle['total_amount'] ?? null;
            if ($aiCif !== null && (float) $aiCif > 0) {
                $commercialData['value'] = (float) $aiCif;
            }
            $aiFob = $aiBundle['total_fob'] ?? null;
            if ($aiFob !== null && (float) $aiFob > 0) {
                $commercialData['fob'] = (float) $aiFob;
            } elseif ($commercialData['value'] > 0 && ($commercialData['fob'] ?? 0) <= 0) {
                $commercialData['fob'] = $commercialData['value'];
            }
            if (isset($aiBundle['freight']) && (float) $aiBundle['freight'] > 0) {
                $commercialData['freight'] = (float) $aiBundle['freight'];
            }
            if (isset($aiBundle['insurance']) && (float) $aiBundle['insurance'] > 0) {
                $commercialData['insurance'] = (float) $aiBundle['insurance'];
            }
            if (!empty($aiBundle['incoterm'])) {
                $commercialData['incoterm'] = strtoupper((string) $aiBundle['incoterm']);
            }
        }
        $commercialData['exporter_country'] = $exporterData['country'] ?? null;
        $defaultPpnRate = TaxRule::activeRate('PPN_UMUM', null, 11.0);

        // 14. Deteksi Rincian Item Barang Kargo & Pos Tarif HS Code BTKI 2022
        // Pisahkan sumber Invoice vs Packing List agar baris Packing List tidak menduplikasi item Invoice,
        // namun tetap melengkapi bobot NW/GW maupun item tambahan sah yang hanya tercantum di Packing List.
        $extractStructuredItems = function () use ($invoiceOnlySource, $packingSource, $jenisLayanan, $packageData, $commercialData, $aiModel): array {
            $invItems = [];
            if ($invoiceOnlySource !== '') {
                $invItems = $this->detectCargoItems(
                    $invoiceOnlySource,
                    $jenisLayanan,
                    $packageData,
                    $commercialData,
                    $aiModel,
                    false,
                    $packingSource !== '' ? $packingSource : null
                );
            }
            $plItems = [];
            if ($packingSource !== '') {
                $plItems = $this->detectCargoItems($packingSource, $jenisLayanan, $packageData, $commercialData, $aiModel, false);
                foreach ($plItems as &$pi) {
                    $pi['__from_packing_list'] = true;
                }
                unset($pi);
            }
            if (!empty($invItems) && !empty($plItems)) {
                return array_merge($invItems, $plItems);
            }
            return !empty($invItems) ? $invItems : $plItems;
        };

        $cargoItems = [];
        if ($aiUsed && !empty($aiBundle['items']) && is_array($aiBundle['items'])) {
            $ruleItemsByNo = [];
            if ($hasStructuredItemSource) {
                foreach ($extractStructuredItems() as $ri) {
                    $ruleItemsByNo[(int) ($ri['nomor_urut'] ?? (count($ruleItemsByNo) + 1))] = $ri;
                }
            }

            foreach ($aiBundle['items'] as $idx => $aiItem) {
                if (!is_array($aiItem)) {
                    continue;
                }
                $desc = trim((string) ($aiItem['uraian_barang'] ?? $aiItem['description'] ?? ''));
                $rawHs = trim((string) ($aiItem['kode_hs'] ?? $aiItem['hs_code'] ?? ''));
                if ($desc === '' && $rawHs === '') {
                    continue;
                }
                $cleanHs = preg_replace('/[^0-9]/', '', $rawHs);
                $tariff = strlen($cleanHs) >= 8
                    ? $this->hsCodeService->getTariffAndLartas($cleanHs)
                    : ($desc !== '' ? $this->hsCodeService->classifyCommodity($desc, $jenisLayanan) : ['code' => null]);

                $noUrut = (int) ($aiItem['nomor_urut'] ?? ($idx + 1));
                $ruleMatch = $ruleItemsByNo[$noUrut] ?? null;
                $rawAiUnit = trim((string) ($aiItem['satuan_cipl'] ?? ($aiItem['satuan_barang'] ?? ($aiItem['unit'] ?? ($ruleMatch['satuan_cipl'] ?? '')))));
                $rawAiPkg = (int) ($aiItem['jumlah_kemasan'] ?? ($ruleMatch['jumlah_kemasan'] ?? 1));
                $rawAiFob = $this->parseLocalizedNumber((string) ($aiItem['nilai_fob'] ?? ($ruleMatch['nilai_fob'] ?? 0)));
                $rawAiUnitPrice = $this->parseLocalizedNumber((string) ($aiItem['unit_price'] ?? 0));

                $rawAiQtyVal = $aiItem['jumlah_satuan'] ?? ($aiItem['qty'] ?? ($aiItem['quantity'] ?? null));
                if ($rawAiQtyVal === null || $rawAiQtyVal === '') {
                    $resolvedQty = (float) ($ruleMatch['jumlah_satuan'] ?? $rawAiPkg);
                } elseif (is_string($rawAiQtyVal)) {
                    $resolvedQty = $this->resolveInvoiceQtyWithPriceCheck($rawAiQtyVal, $rawAiUnitPrice, $rawAiFob);
                } else {
                    $resolvedQty = (float) $rawAiQtyVal;
                    if ($rawAiUnitPrice > 0 && $rawAiFob > 0 && abs($resolvedQty * 1000.0 * $rawAiUnitPrice - $rawAiFob) / max(1.0, $rawAiFob) <= 0.02 && abs($resolvedQty * $rawAiUnitPrice - $rawAiFob) / max(1.0, $rawAiFob) > 0.15) {
                        $resolvedQty *= 1000.0;
                    }
                }
                if ($ruleMatch !== null && isset($ruleMatch['jumlah_satuan']) && (float) $ruleMatch['jumlah_satuan'] > 0) {
                    $aiSameAsPkg = abs($resolvedQty - (float) $rawAiPkg) < 1e-6;
                    $ruleDiffFromPkg = abs((float) $ruleMatch['jumlah_satuan'] - (float) ($ruleMatch['jumlah_kemasan'] ?? 0)) > 1e-6;
                    if ($aiSameAsPkg && $ruleDiffFromPkg) {
                        $resolvedQty = (float) $ruleMatch['jumlah_satuan'];
                        if (!empty($ruleMatch['satuan_cipl'])) {
                            $rawAiUnit = (string) $ruleMatch['satuan_cipl'];
                        }
                    }
                }

                $cargoItems[] = [
                    'nomor_urut' => $noUrut,
                    'uraian_barang' => $desc !== '' ? strtoupper($desc) : ($tariff['desc'] ?? 'COMMODITY'),
                    'kode_hs' => mb_substr((string) ($rawHs !== '' ? $rawHs : ($tariff['code'] ?? '')), 0, 20) ?: null,
                    'hs_confidence_score' => (float) ($aiItem['hs_confidence_score'] ?? ($tariff['confidence_score'] ?? 0.95)),
                    'hs_legal_basis' => mb_substr((string) ($tariff['legal'] ?? 'AI Bundle Extraction BTKI 2022'), 0, 250),
                    'negara_asal' => mb_substr(strtoupper((string) ($aiItem['negara_asal'] ?? ($isExport ? 'ID' : ($exporterData['country'] ?? '')))), 0, 10),
                    'jumlah_kemasan' => $rawAiPkg,
                    'jumlah_satuan' => (float) $resolvedQty,
                    'jenis_kemasan' => $this->normalizeKemasanCode($aiItem['jenis_kemasan'] ?? ($packageData['jenis_kemasan'] ?? 'PK')),
                    'satuan_barang' => $this->normalizeSatuanCode($rawAiUnit, (string) ($ruleMatch['satuan_barang'] ?? ($tariff['satuan'] ?? 'PCE'))),
                    'satuan_cipl' => $rawAiUnit !== '' ? mb_strtoupper($rawAiUnit, 'UTF-8') : null,
                    'berat_netto' => (float) ($aiItem['berat_netto'] ?? ($ruleMatch['berat_netto'] ?? 0)),
                    'berat_bruto' => (float) ($aiItem['berat_bruto'] ?? ($ruleMatch['berat_bruto'] ?? 0)),
                    'nilai_fob' => $rawAiFob,
                    'tarif_bm_persen' => (float) ($tariff['bm'] ?? 0.0),
                    'tarif_ppn_persen' => (float) ($tariff['ppn'] ?? $defaultPpnRate),
                    'tarif_pph_persen' => (float) ($tariff['pph'] ?? 2.5),
                    'has_lartas' => (bool) ($tariff['has_lartas'] ?? false),
                    'lartas_info' => $tariff['lartas'] ?? 'Non-Lartas',
                    'required_documents' => $tariff['required_documents'] ?? [],
                ];
            }
        }

        if (empty($cargoItems) && $hasStructuredItemSource) {
            $cargoItems = $extractStructuredItems();
        }
        if (empty($cargoItems)) {
            $cargoItems = $this->detectCargoItems($rawTextCombined, $jenisLayanan, $packageData, $commercialData, $aiModel, false);
        }

        // Cross-enrich HS Code & Negara Asal item dari Form E / COO & B/L (saat Invoice tidak mencantumkan HS Code)
        if (!empty($cargoItems)) {
            $cargoItems = $this->enrichCargoItemsFromCooAndBl($cargoItems, $cooDetails, $blSource, $jenisLayanan);
        }

        // Prioritaskan Kamus HS Code Klien (client_hs_codes) jika klien sudah teridentifikasi & item belum punya HS eksplisit
        $resolvedClientId = $client?->id ?? $selectedClientId;
        if (!empty($cargoItems) && $resolvedClientId) {
            $cargoItems = $this->applyClientHsDictionary($cargoItems, $resolvedClientId, $isExport);
        }
        foreach ($cargoItems as &$ci) {
            unset($ci['has_explicit_hs']);
        }
        unset($ci);

        // Deduplikasi item kargo agar tidak terjadi penghitungan ganda antar dokumen (Invoice vs Packing List)
        $dedupResult = $this->deduplicateCargoItems($cargoItems);
        $cargoItems = $dedupResult['items'];
        $duplicateItemsRemoved = $dedupResult['duplicates_removed'];
        foreach ($cargoItems as &$ciClean) {
            unset($ciClean['__from_packing_list']);
        }
        unset($ciClean);

        // Jika total_cif belum terdeteksi dari ringkasan teks, gunakan akumulasi total FOB/nilai baris Invoice
        if ((float) ($commercialData['value'] ?? 0) <= 0 && !empty($cargoItems)) {
            $sumItemsFob = round(collect($cargoItems)->sum(fn ($it) => (float) ($it['nilai_fob'] ?? 0)), 2);
            if ($sumItemsFob > 0) {
                $commercialData['value'] = $sumItemsFob;
                if ((float) ($commercialData['fob'] ?? 0) <= 0) {
                    $commercialData['fob'] = $sumItemsFob;
                }
            }
        }

        // Jika rincian item menghasilkan akumulasi bobot & kemasan, lengkapi totals yang masih 0
        if (!empty($cargoItems)) {
            $sumNetto = 0.0;
            $sumBruto = 0.0;
            $sumKemasan = 0;

            foreach ($cargoItems as $it) {
                $sumNetto += (float) ($it['berat_netto'] ?? 0);
                $sumBruto += (float) ($it['berat_bruto'] ?? 0);
                $sumKemasan += (int) ($it['jumlah_kemasan'] ?? 0);
            }

            if ($packageData['total_kemasan'] === 0 && $sumKemasan > 0) {
                $packageData['total_kemasan'] = $sumKemasan;
            }
            if ($packageData['total_bruto'] <= 0 && $sumBruto > 0) {
                $packageData['total_bruto'] = round($sumBruto, 2);
            }
            if ($packageData['total_netto'] <= 0 && $sumNetto > 0) {
                $packageData['total_netto'] = round($sumNetto, 2);
            }
        }

        if ($packageData['total_netto'] > 0 && $packageData['total_bruto'] > 0 && $packageData['total_netto'] > $packageData['total_bruto']) {
            // Amankan jika kolom Netto & Bruto tertukar saat ekstraksi OCR
            [$packageData['total_netto'], $packageData['total_bruto']] = [$packageData['total_bruto'], $packageData['total_netto']];
        }

        $commoditySummary = $bundleExtras['commodity_summary']
            ?: collect($cargoItems)->pluck('uraian_barang')->filter()->take(3)->implode(', ');

        // 15. Agregasi auto-deteksi seluruh 72 jenis dokumen CEISA 4.0 & ekstraksi field penempatan terintegrasi (BC 2.0 & BC 3.0)
        $classifier = app(\App\Services\Ceisa\CustomsDocumentClassifierService::class);
        $detectedSupportingDocs = [];
        $integratedFields = [
            'nomor_bc11' => null,
            'tanggal_bc11' => null,
            'pos_bc11' => null,
            'subpos_bc11' => null,
            'kode_tps' => null,
            'nomor_do' => null,
            'master_bl_number' => null,
            'master_bl_date' => null,
            'kode_asuransi' => null,
            'kode_cara_bayar' => null,
            'kode_jenis_ekspor' => null,
            'flag_migas' => null,
            'bank_kode' => null,
            'bank_nama' => null,
            'detected_nib' => null,
            'detected_api_type' => null,
            'detected_lartas_codes' => [],
            'detected_facility_codes' => [],
            'detected_ska_codes' => [],
        ];
        $specNotes = [];
        $extraEta = null;
        $extraEtd = null;
        $extraContainers = null;

        $aiClassByFile = [];
        if ($aiUsed && !empty($aiBundle['file_classifications']) && is_array($aiBundle['file_classifications'])) {
            foreach ($aiBundle['file_classifications'] as $fc) {
                if (is_array($fc) && !empty($fc['filename'])) {
                    $aiClassByFile[strtolower(trim((string) $fc['filename']))] = $fc;
                }
            }
        }

        $detectedCooCeisaCode = null;
        $detectedCooKodeFasilitas = null;

        foreach ($filesData as $fEntry) {
            $fName = (string) ($fEntry['filename'] ?? ($fEntry['name'] ?? 'document.pdf'));
            $fText = (string) ($fEntry['text'] ?? '');
            $cRes = $classifier->classify($fName, $fText, $isExport);
            $aiFc = $aiClassByFile[strtolower(trim($fName))] ?? null;

            // Jika teks OCR kosong/minim (PDF scan gambar) dan AI Vision mengembalikan kode CEISA yang valid, upgrade klasifikasi
            if ($aiFc !== null && (strlen(trim($fText)) < 40 || ($cRes['kode_dokumen'] ?? '999') === '999')) {
                $aiKode = trim((string) ($aiFc['kode_dokumen'] ?? ''));
                if ($aiKode !== '' && \App\Services\Ceisa\CustomsDocumentClassifierService::catalog($aiKode) !== null) {
                    $cat = \App\Services\Ceisa\CustomsDocumentClassifierService::catalog($aiKode);
                    $cRes['kode_dokumen'] = $aiKode;
                    $cRes['label'] = $cat['label'] ?? $cRes['label'];
                    $cRes['category'] = $cat['category'] ?? $cRes['category'];
                    $cRes['slot'] = $cat['slot'] ?? $cRes['slot'];
                    $cRes['placement'] = \App\Services\Ceisa\CustomsDocumentClassifierService::placementFor($aiKode);
                    $cRes['confidence'] = max((int) ($cRes['confidence'] ?? 60), (int) ($aiFc['confidence'] ?? 85));
                }
            }

            $kodeDok = $cRes['kode_dokumen'];
            $flds = $cRes['extracted_fields'] ?? [];
            if (in_array($kodeDok, \App\Services\Ceisa\CustomsDocumentClassifierService::SKA_CODES, true)) {
                if ($detectedCooCeisaCode === null || $kodeDok === '860') {
                    $detectedCooCeisaCode = $kodeDok;
                }
                if (empty($detectedCooKodeFasilitas) && !empty($flds['kode_fasilitas'])) {
                    $detectedCooKodeFasilitas = (string) $flds['kode_fasilitas'];
                }
            }

            $detectedSupportingDocs[] = [
                'kode_dokumen' => $kodeDok,
                'nama_dokumen' => $cRes['label'],
                'category' => $cRes['category'],
                'nomor_dokumen' => $cRes['nomor_dokumen'],
                'tanggal_dokumen' => $cRes['tanggal_dokumen'],
                'filename' => $fName,
                'confidence' => $cRes['confidence'],
                'placement' => $cRes['placement'],
                'extracted_fields' => $flds,
            ];

            foreach ([
                'nomor_bc11', 'tanggal_bc11', 'pos_bc11', 'subpos_bc11', 'kode_tps', 'nomor_do',
                'master_bl_number', 'master_bl_date', 'kode_asuransi', 'kode_cara_bayar',
                'kode_jenis_ekspor', 'flag_migas', 'bank_kode', 'bank_nama',
            ] as $fk) {
                if (empty($integratedFields[$fk]) && !empty($flds[$fk])) {
                    $integratedFields[$fk] = $flds[$fk];
                }
            }
            if (empty($integratedFields['detected_nib']) && !empty($flds['nib'])) {
                $integratedFields['detected_nib'] = $flds['nib'];
            }
            if (empty($integratedFields['detected_api_type']) && !empty($flds['api_type'])) {
                $integratedFields['detected_api_type'] = $flds['api_type'];
            }
            if ((float) ($commercialData['insurance'] ?? 0) <= 0 && !empty($flds['asuransi']) && (float) $flds['asuransi'] > 0) {
                $commercialData['insurance'] = (float) $flds['asuransi'];
            }
            if ($packageData['total_bruto'] <= 0 && !empty($flds['bruto']) && (float) $flds['bruto'] > 0) {
                $packageData['total_bruto'] = (float) $flds['bruto'];
            }
            if ($packageData['total_netto'] <= 0 && !empty($flds['netto']) && (float) $flds['netto'] > 0) {
                $packageData['total_netto'] = (float) $flds['netto'];
            }
            if ($extraEta === null && !empty($flds['tanggal_tiba'])) {
                $extraEta = $flds['tanggal_tiba'];
            }
            if ($extraEtd === null && !empty($flds['tanggal_ekspor'])) {
                $extraEtd = $flds['tanggal_ekspor'];
            }
            if ($extraContainers === null && !empty($flds['nomor_kontainer'])) {
                $extraContainers = $flds['nomor_kontainer'];
            }
            if (!empty($flds['cara_angkut']) && empty($containerData['numbers']) && $caraAngkut === '1' && $flds['cara_angkut'] === '4') {
                $caraAngkut = '4';
            }
            if (!empty($flds['spesifikasi_ringkas'])) {
                $specNotes[] = $flds['spesifikasi_ringkas'];
            }
            if (!empty($cRes['placement']['is_lartas'])) {
                $integratedFields['detected_lartas_codes'][] = $kodeDok;
            }
            if (!empty($cRes['placement']['is_facility'])) {
                $integratedFields['detected_facility_codes'][] = $kodeDok;
            }
            if (!empty($cRes['placement']['is_ska'])) {
                $integratedFields['detected_ska_codes'][] = $kodeDok;
            }
        }

        if ($etaDate === null && $extraEta !== null) {
            try {
                $etaDate = Carbon::parse($extraEta);
            } catch (\Throwable) {
            }
        }
        if (empty($bundleExtras['etd_date']) && $extraEtd !== null) {
            $bundleExtras['etd_date'] = $extraEtd;
        }
        if (empty($containerData['numbers']) && $extraContainers !== null) {
            $containerData['numbers'] = $extraContainers;
            $containerData['count'] = count(array_filter(explode(',', $extraContainers)));
        }

        $integratedFields['detected_lartas_codes'] = array_values(array_unique($integratedFields['detected_lartas_codes']));
        $integratedFields['detected_facility_codes'] = array_values(array_unique($integratedFields['detected_facility_codes']));
        $integratedFields['detected_ska_codes'] = array_values(array_unique($integratedFields['detected_ska_codes']));
        $integratedFields['item_spec_notes'] = Str::limit(implode('; ', array_values(array_unique($specNotes))), 240, '');

        $detectedSchema = $classifier->detectDeclarationSchema($detectedSupportingDocs, $rawTextCombined, $isExport, [
            'origin_country' => $exporterData['country'] ?? null,
            'incoterm' => $commercialData['incoterm'] ?? null,
            'jenis_kemasan' => $packageData['jenis_kemasan'] ?? null,
            'cara_angkut' => $caraAngkut,
            'items' => $cargoItems,
            'existing_fields' => [
                'kode_cara_bayar' => $integratedFields['kode_cara_bayar'] ?? null,
                'kode_jenis_ekspor' => $integratedFields['kode_jenis_ekspor'] ?? null,
                'flag_migas' => $integratedFields['flag_migas'] ?? null,
                'kode_asuransi' => $integratedFields['kode_asuransi'] ?? null,
            ],
        ]);

        $extractionMode = $aiUsed ? 'AI_HYBRID' : 'RULE_ENGINE_NO_AI';

        $pelabuhanOptsAll = CeisaReference::options('pelabuhan');

        $blAccuracy = 0;
        if ($blNumber) $blAccuracy += 40;
        if (!empty($vesselData['name'])) $blAccuracy += 20;
        if (!empty($ports['pol_code'])) $blAccuracy += 20;
        if (!empty($ports['pod_code'])) $blAccuracy += 19;

        $invAccuracy = 0;
        if (!empty($invoiceInfo['number'])) $invAccuracy += 40;
        if (!empty($invoiceInfo['date'])) $invAccuracy += 20;
        if ((float) ($commercialData['value'] ?? 0) > 0) $invAccuracy += 25;
        if (!empty($exporterData['name'])) $invAccuracy += 14;

        $plAccuracy = 0;
        if (!empty($cargoItems)) {
            $plAccuracy += 50;
            $withHs = collect($cargoItems)->filter(fn ($it) => !empty($it['kode_hs']))->count();
            $plAccuracy += (int) round(($withHs / count($cargoItems)) * 28);
            if ($packageData['total_bruto'] > 0 && $packageData['total_kemasan'] > 0) {
                $plAccuracy += 20;
            }
        }

        $result = [
            'client_id' => $client?->id ?? $selectedClientId,
            'client_name' => $client?->name ?? ($aiUsed ? ($aiBundle['client_name'] ?? null) : null) ?? ($localClientCandidate['name'] ?? null),
            'client_npwp' => $client?->npwp ?? ($aiUsed ? ($aiBundle['client_npwp'] ?? null) : null) ?? ($localClientCandidate['npwp'] ?? null),
            'client_address' => $client?->address ?? ($aiUsed ? ($aiBundle['client_address'] ?? null) : null) ?? ($localClientCandidate['address'] ?? null),
            'client_email' => $client?->email ?? ($localClientCandidate['email'] ?? null),
            'client_pic_name' => $client?->pic_name ?? ($localClientCandidate['pic_name'] ?? null),
            'client_phone' => $client?->phone ?? ($localClientCandidate['phone'] ?? null),
            'exporter_name' => $exporterData['name'],
            'exporter_address' => $exporterData['address'],
            'exporter_country' => $exporterData['country'] ?? null,
            'supplier_nama' => !$isExport ? $exporterData['name'] : null,
            'supplier_alamat' => !$isExport ? $exporterData['address'] : null,
            'supplier_negara' => !$isExport ? ($exporterData['country'] ?? null) : null,
            'buyer_nama' => $isExport ? $exporterData['name'] : null,
            'buyer_alamat' => $isExport ? $exporterData['address'] : null,
            'buyer_negara' => $isExport ? ($exporterData['country'] ?? null) : null,
            'shipping_vendor_id' => $shippingVendor?->id,
            'shipping_vendor_name' => $shippingVendor?->name,
            'type' => $isExport ? 'EXPORT' : 'IMPORT',
            'jenis_layanan' => $jenisLayanan,
            'cara_pengangkutan' => $caraAngkut,
            'bl_number' => $blNumber,
            'invoice_number' => $invoiceInfo['number'],
            'invoice_date' => $invoiceInfo['date'],
            'packing_list_number' => $packingInfo['number'],
            'packing_list_date' => $packingInfo['date'],
            'tgl_bl' => $blDate,
            'vessel_name' => $vesselData['name'],
            'voyage_number' => $vesselData['voyage'],
            'vessel_flag' => $vesselFlag,
            'bendera_kapal' => $vesselFlag,
            'port_of_loading' => $ports['pol'],
            'port_of_discharge' => $ports['pod'],
            'port_of_loading_code' => $ports['pol_code'] ?? null,
            'port_of_discharge_code' => $ports['pod_code'] ?? null,
            'port_of_loading_label' => !empty($ports['pol_code']) ? ($ports['pol_code'] . ' - ' . ($pelabuhanOptsAll[$ports['pol_code']] ?? $ports['pol'])) : null,
            'port_of_discharge_label' => !empty($ports['pod_code']) ? ($ports['pod_code'] . ' - ' . ($pelabuhanOptsAll[$ports['pod_code']] ?? $ports['pod'])) : null,
            'kode_kantor' => $ports['kode_kantor'] ?? null,
            'place_of_delivery' => $ports['pod_delivery'] ?? null,
            'eta' => $etaDate?->format('Y-m-d'),
            'etd_date' => $bundleExtras['etd_date'],
            'free_time_days' => 7,
            'total_kontainer' => $containerData['count'],
            'nomor_kontainer' => $containerData['numbers'],
            'container_details' => $containerDetails,
            'total_kemasan' => $packageData['total_kemasan'],
            'jenis_kemasan' => $packageData['jenis_kemasan'] ?: 'PK',
            'merk_kemasan' => $packageData['merk_kemasan'] ?? 'N/M',
            'total_bruto' => $packageData['total_bruto'],
            'total_netto' => $packageData['total_netto'],
            'currency' => $commercialData['currency'],
            'incoterm' => $commercialData['incoterm'] ?? null,
            'total_cif' => $commercialData['value'],
            'total_fob' => $commercialData['fob'] ?? $commercialData['value'],
            'freight' => $commercialData['freight'] ?? 0.0,
            'insurance' => $commercialData['insurance'] ?? 0.0,
            'ndbm_kurs' => $commercialData['kurs'],
            'commodity_summary' => Str::limit((string) $commoditySummary, 250, ''),
            'coo_number' => $bundleExtras['coo_number'],
            'coo_date' => $cooDetails['coo_date'] ?? null,
            'coo_form_type' => $cooDetails['coo_form_type'] ?? null,
            'coo_origin_country' => $cooDetails['coo_origin_country'] ?? null,
            'coo_ceisa_code' => $detectedCooCeisaCode ?? $classifier->resolveCooCodeFromMetadata($cooDetails['coo_form_type'] ?? null, $bundleExtras['coo_number'] ?? null, $cooSource),
            'coo_kode_fasilitas' => $detectedCooKodeFasilitas ?? $classifier->resolveFacilityCodeFromFormType($cooDetails['coo_form_type'] ?? null, $bundleExtras['coo_number'] ?? null, $cooSource),
            'sc_po_number' => $bundleExtras['sc_po_number'],
            'nomor_bc11' => $integratedFields['nomor_bc11'],
            'tanggal_bc11' => $integratedFields['tanggal_bc11'],
            'pos_bc11' => $integratedFields['pos_bc11'],
            'subpos_bc11' => $integratedFields['subpos_bc11'],
            'kode_tps' => $integratedFields['kode_tps'],
            'nomor_do' => $integratedFields['nomor_do'],
            'master_bl_number' => $integratedFields['master_bl_number'],
            'master_bl_date' => $integratedFields['master_bl_date'],
            'kode_asuransi' => $integratedFields['kode_asuransi'],
            'kode_cara_bayar' => $detectedSchema['kode_cara_bayar'] ?? $integratedFields['kode_cara_bayar'],
            'kode_jenis_prosedur' => !$isExport ? ($detectedSchema['kode_jenis_prosedur'] ?? '1') : null,
            'kode_jenis_impor' => !$isExport ? ($detectedSchema['kode_jenis_impor'] ?? '1') : null,
            'kode_tutup_pu' => !$isExport ? ($detectedSchema['kode_tutup_pu'] ?? '11') : null,
            'kode_jenis_nilai' => !$isExport ? ($detectedSchema['kode_jenis_nilai'] ?? 'NTR') : null,
            'flag_vd' => !$isExport ? ($detectedSchema['flag_vd'] ?? 'T') : null,
            'tariff_scheme' => !$isExport ? ($detectedSchema['tariff_scheme'] ?? 'MFN_UMUM') : null,
            'recommended_fasilitas_bm' => !$isExport ? ($detectedSchema['recommended_fasilitas_bm'] ?? '1') : null,
            'kode_jenis_ekspor' => $isExport ? ($detectedSchema['kode_jenis_ekspor'] ?? ($integratedFields['kode_jenis_ekspor'] ?? '1')) : null,
            'kode_kategori_ekspor' => $isExport ? ($detectedSchema['kode_kategori_ekspor'] ?? '1') : null,
            'kode_cara_dagang' => $isExport ? ($detectedSchema['kode_cara_dagang'] ?? '1') : null,
            'flag_curah' => $isExport ? ($detectedSchema['flag_curah'] ?? '2') : null,
            'flag_migas' => $isExport ? ($detectedSchema['flag_migas'] ?? ($integratedFields['flag_migas'] ?? '2')) : null,
            'flag_barkir' => $isExport ? ($detectedSchema['flag_barkir'] ?? 'T') : null,
            'detected_schema_label' => $detectedSchema['schema_label'] ?? '',
            'detected_schema_badges' => $detectedSchema['schema_badges'] ?? [],
            'detected_schema' => $detectedSchema,
            'bank_kode' => $integratedFields['bank_kode'],
            'bank_nama' => $integratedFields['bank_nama'],
            'detected_nib' => $integratedFields['detected_nib'],
            'detected_api_type' => $integratedFields['detected_api_type'],
            'item_spec_notes' => $integratedFields['item_spec_notes'],
            'detected_lartas_codes' => $integratedFields['detected_lartas_codes'],
            'detected_facility_codes' => $integratedFields['detected_facility_codes'],
            'detected_ska_codes' => $integratedFields['detected_ska_codes'],
            'detected_supporting_docs' => $detectedSupportingDocs,
            'extraction_mode' => $extractionMode,
            'ai_used' => $aiUsed,
            'has_image_only_files' => $hasImageOnlyFiles,
            'ocr_used' => collect($bundleFilesDetected)->contains(fn ($f) => !empty($f['ocr_used'])),
            'catatan' => sprintf(
                'Diekstrak via %s dari %d berkas (%s).',
                $aiUsed ? 'AI + Rule Engine' : 'Rule Engine Offline (Tanpa AI)',
                count($fileNames),
                implode(', ', $fileNames)
            ),
            'items' => $cargoItems,
            'bundle_files_detected' => $bundleFilesDetected,
            'accuracy_scores' => [
                'bl_accuracy' => $blAccuracy,
                'invoice_accuracy' => $invAccuracy,
                'packing_list_accuracy' => $plAccuracy,
                'overall_accuracy' => (int) round(($blAccuracy + $invAccuracy + $plAccuracy) / 3),
            ],
            'files_processed' => $fileNames,
            'container_validation' => $normalizedContainers,
            'duplicate_items_removed' => $duplicateItemsRemoved,
            'duplicate_shipment' => $this->checkDuplicateShipment($blNumber),
        ];

        $result['cross_validation'] = $this->runCrossValidation($result, $bundleFilesDetected);

        return $result;
    }


    public function getKursService(): CeisaKursService
    {
        return $this->kursService;
    }

    /**
     * Ekstraksi ringkas 1 dokumen secara penuh (100% Tanpa AI) untuk BatchImportService & MCP tools.
     *
     * @return array<string, mixed>
     */
    public function extractSingleDocumentSummary(string $text, ?string $origName = null, bool $isExport = false, ?string $clientId = null): array
    {
        $fileNames = $origName ? [$origName] : [];
        $vendor = $this->detectShippingVendor($text, $fileNames);
        $blNumber = $this->detectBlNumber($text, $fileNames, $vendor);
        $invoiceHeader = $this->detectInvoiceHeader($text);
        $ports = $this->detectPorts($text, $isExport);
        $containers = $this->detectContainers($text, $fileNames, $vendor);
        $normalizedCont = $this->normalizeAndValidateContainers((string) ($containers['numbers'] ?? ''));
        $packages = $this->detectPackagingAndWeights($text);
        if (($packages['total_netto'] ?? 0) > ($packages['total_bruto'] ?? 0) && ($packages['total_bruto'] ?? 0) > 0) {
            [$packages['total_bruto'], $packages['total_netto']] = [$packages['total_netto'], $packages['total_bruto']];
        }
        $exporter = $this->detectExporter($text, $isExport);
        $localClient = $this->detectLocalClientCandidate($text, $isExport);
        $commercial = $this->detectCommercialValues($text, $isExport);
        $commercial['exporter_country'] = $exporter['country'] ?? ($isExport ? 'ID' : null);

        $jenisLayanan = $isExport ? 'EKSPORT_BC30' : 'IMPORT_BC20';
        $items = $this->detectCargoItems($text, $jenisLayanan, $packages, $commercial, null, false);
        if (!empty($items) && $clientId) {
            $items = $this->applyClientHsDictionary($items, $clientId, $isExport);
        }

        return [
            'bl_number' => $blNumber,
            'invoice_number' => $invoiceHeader['number'] ?? null,
            'invoice_date' => $invoiceHeader['date'] ?? null,
            'pol_code' => $ports['pol_code'] ?? $ports['pol'] ?? null,
            'pod_code' => $ports['pod_code'] ?? $ports['pod'] ?? null,
            'nomor_kontainer' => !empty($normalizedCont['valid_numbers']) ? implode(', ', $normalizedCont['valid_numbers']) : ($containers['numbers'] ?? null),
            'total_kontainer' => (int) ($containers['count'] ?? 0),
            'importer_name' => $localClient['name'] ?? null,
            'importer_npwp' => $localClient['npwp'] ?? null,
            'exporter_name' => $exporter['name'] ?? null,
            'exporter_country' => $exporter['country'] ?? null,
            'currency' => $commercial['currency'] ?? 'USD',
            'total_value' => (float) ($commercial['value'] ?? 0),
            'total_bruto' => (float) ($packages['total_bruto'] ?? 0),
            'total_netto' => (float) ($packages['total_netto'] ?? 0),
            'total_kemasan' => (int) ($packages['total_kemasan'] ?? 0),
            'items' => $items,
        ];
    }
}
