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
     * Tipe kepabeanan (IMPORT atau EXPORT) wajib dipilih eksplisit — tidak ada deteksi otomatis.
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
        $invoiceSource = trim($sections['invoice_text']) !== '' ? $sections['invoice_text'] : $rawTextCombined;
        $packingSource = trim($sections['packing_text']);
        $cooSource = trim((string) ($sections['coo_text'] ?? ''));
        $pibItemsSource = trim($sections['invoice_text'] . "\n" . $packingSource);
        $hasStructuredItemSource = $pibItemsSource !== '';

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

        // 3. Deteksi Vendor Pelayaran (Shipping Line) — prioritaskan dokumen B/L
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

        // 5. Deteksi Eksportir / Supplier (BC 2.0) atau Buyer / Consignee (BC 3.0) — prioritaskan Invoice, lalu B/L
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

        // 6. Deteksi Nomor B/L atau AWB & Tanggal B/L — khusus dari dokumen B/L (fallback teks gabungan)
        $blNumber = $this->detectBlNumber($blSource, $fileNames, $shippingVendor)
            ?? $this->detectBlNumber($rawTextCombined, $fileNames, $shippingVendor);
        if ($aiUsed && !empty($aiBundle['bl_number'])) {
            $blNumber = (string) $aiBundle['bl_number'];
        }
        $blDate = $this->detectBlDate($blSource) ?? $this->detectBlDate($rawTextCombined);
        if ($aiUsed && !empty($aiBundle['bl_date'])) {
            $blDate = $this->parseFlexibleDate((string) $aiBundle['bl_date']) ?? (string) $aiBundle['bl_date'];
        }

        // 7. Deteksi Nomor Invoice & Tanggal — khusus dari dokumen Invoice (fallback teks gabungan)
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

        // 8. Deteksi Sarana Pengangkut (Vessel / Flight & Voyage) — dari dokumen B/L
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

        // 9. Deteksi Pelabuhan Muat, Bongkar, & Kantor Pabean — dari dokumen B/L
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

        // Deteksi Cara Pengangkutan CEISA ('1' Laut, '4' Udara) — dari B/L
        $caraAngkut = $this->detectTransportMode($blSource, $fileNames, $ports, $blNumber);
        if ($aiUsed && in_array((string) ($aiBundle['transport_mode'] ?? ''), ['1', '4'], true)) {
            $caraAngkut = (string) $aiBundle['transport_mode'];
        }

        // 10. Deteksi Tanggal ETA & ETD — prioritaskan B/L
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

        // 11. Deteksi Kontainer (Jumlah, Nomor & Validasi ISO 6346) — khusus dari B/L (fallback teks gabungan)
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

        // 13. Deteksi Nilai Komersial & Valuta (PIB/PEB) — khusus dari dokumen Invoice (fallback teks gabungan)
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
        $cargoItems = [];
        if ($aiUsed && !empty($aiBundle['items']) && is_array($aiBundle['items'])) {
            $ruleItemsByNo = [];
            if ($hasStructuredItemSource) {
                foreach ($this->detectCargoItems($pibItemsSource, $jenisLayanan, $packageData, $commercialData, $aiModel, false) as $ri) {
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
            $cargoItems = $this->detectCargoItems($pibItemsSource, $jenisLayanan, $packageData, $commercialData, $aiModel, false);
        } elseif (empty($cargoItems)) {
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
            'sc_po_number' => $bundleExtras['sc_po_number'],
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

    /**
     * Membaca teks mentah dari file yang diupload (PDF, TXT, CSV, XLSX, XLS, Gambar)
     */
    public function extractTextFromFile(UploadedFile|string $file): string
    {
        return $this->extractTextAndPages($file)['text'];
    }

    /**
     * Membaca teks mentah sekaligus daftar teks per halaman (khusus PDF multi-halaman & Excel multi-sheet agar tiap halaman bisa diklasifikasikan akurat).
     *
     * @return array{text:string,pages:array<int,string>,is_empty_text:bool,ocr_used:bool,needs_vision_render?:bool}
     */
    protected function extractTextAndPages(UploadedFile|string $file): array
    {
        $this->ensurePdfParserAutoloaded();

        if ($file instanceof UploadedFile) {
            $ext = strtolower($file->getClientOriginalExtension());
            $path = $file->getRealPath() ?: $file->getPathname();
            $origName = $file->getClientOriginalName();
            try {
                $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: '');
            } catch (\Throwable) {
                $mime = (string) ($file->getClientMimeType() ?: (@mime_content_type($path) ?: ''));
            }
        } else {
            $path = $file;
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $mime = @mime_content_type($path) ?: '';
            $origName = basename($file);
        }

        $cacheKey = null;
        if ($path && @is_file($path)) {
            $real = @realpath($path) ?: $path;
            $fsize = @filesize($path);
            $fmtime = @filemtime($path);
            $sha = $fsize !== false && $fsize <= 25 * 1024 * 1024 ? @sha1_file($path) : false;
            $cacheKey = ($sha ?: "{$real}|{$fsize}|{$fmtime}") . "|{$ext}";
            if (isset(self::$fileTextCache[$cacheKey])) {
                return self::$fileTextCache[$cacheKey];
            }
        }

        $storeCache = function (array $res) use ($cacheKey): array {
            if ($cacheKey !== null) {
                if (count(self::$fileTextCache) >= 40) {
                    array_shift(self::$fileTextCache);
                }
                self::$fileTextCache[$cacheKey] = $res;
            }
            return $res;
        };

        // 1. Plain text formats
        if (in_array($ext, ['txt', 'csv', 'tsv', 'json'])) {
            $txt = $this->normalizeTextToUtf8((string) file_get_contents($path));
            return $storeCache(['text' => $txt, 'pages' => $txt !== '' ? [$txt] : [], 'is_empty_text' => trim($txt) === '', 'ocr_used' => false]);
        }

        // 2. Spreadsheet Excel (XLSX / XLS) via PhpSpreadsheet — baca seluruh worksheet & nilai hasil kalkulasi formula
        if (in_array($ext, ['xlsx', 'xls']) && class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            try {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                $sheetTexts = [];
                foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
                    $sheetTitle = trim((string) $sheet->getTitle());
                    $sheetLines = [];
                    foreach ($sheet->getRowIterator() as $row) {
                        $cellIterator = $row->getCellIterator();
                        $cellIterator->setIterateOnlyExistingCells(false);
                        $cells = [];
                        foreach ($cellIterator as $cell) {
                            try {
                                $val = trim((string) $cell->getFormattedValue());
                            } catch (\Throwable) {
                                $val = trim((string) $cell->getValue());
                            }
                            if ($val !== '') {
                                $cells[] = $val;
                            }
                        }
                        if (count($cells) === 2) {
                            $sheetLines[] = $cells[0] . ': ' . $cells[1];
                        } elseif (!empty($cells)) {
                            $sheetLines[] = implode(' | ', $cells);
                        }
                    }
                    if (!empty($sheetLines)) {
                        $sheetBody = ($sheetTitle !== '' ? "SHEET: {$sheetTitle}\n" : '') . implode("\n", $sheetLines);
                        $sheetTexts[] = $sheetBody;
                    }
                }
                $plainText = trim(implode("\n\n", $sheetTexts));
                if ($plainText !== '') {
                    return $storeCache(['text' => $plainText, 'pages' => $sheetTexts, 'is_empty_text' => false, 'ocr_used' => false]);
                }
            } catch (\Throwable $e) {
                // Fallback
            }
        }

        // 3. PDF Parsing (Smalot -> pdftotext -layout -> Pure-PHP RC4/Flate -> Hybrid Per-Page OCR)
        if ($ext === 'pdf' || str_contains($mime, 'pdf')) {
            if (!file_exists($path) || filesize($path) === 0) {
                return ['text' => "FILENAME: {$origName} (Empty or non-existent file)", 'pages' => [], 'is_empty_text' => true, 'ocr_used' => false];
            }
            if (filesize($path) > 25 * 1024 * 1024) {
                return ['text' => "FILENAME: {$origName} (File exceeds 25MB limit)", 'pages' => [], 'is_empty_text' => true, 'ocr_used' => false];
            }

            $header = (string) @file_get_contents($path, false, null, 0, 1024);
            if (!str_contains($header, '%PDF-')) {
                return ['text' => "FILENAME: {$origName} (Invalid PDF Header)", 'pages' => [], 'is_empty_text' => true, 'ocr_used' => false];
            }

            $content = (string) @file_get_contents($path, false, null, 0, 12 * 1024 * 1024);
            $isEncryptedPdf = str_contains($content, '/Encrypt');
            $ocrUsed = false;
            $needsVisionRender = false;

            // 3a. Smalot\PdfParser untuk PDF standar non-encrypted dengan text layer (periksa kecukupan teks PER HALAMAN)
            $smalotPages = [];
            if (!$isEncryptedPdf && class_exists(\Smalot\PdfParser\Parser::class)) {
                try {
                    $parser = new \Smalot\PdfParser\Parser();
                    $pdf = $parser->parseFile($path);
                    foreach ($pdf->getPages() as $pageIdx => $page) {
                        $smalotPages[$pageIdx + 1] = $this->normalizeTextToUtf8(trim((string) $page->getText()));
                    }
                    $joinedPages = trim(implode("\n\n", array_filter($smalotPages, fn ($p) => $p !== '')));
                    $missingPageNums = [];
                    foreach ($smalotPages as $pNum => $pTxt) {
                        if (!$this->isExtractedTextSufficient($pTxt)) {
                            $missingPageNums[] = $pNum;
                        }
                    }

                    if (!empty($smalotPages) && empty($missingPageNums) && $this->isExtractedTextSufficient($joinedPages)) {
                        return $storeCache([
                            'text' => $joinedPages,
                            'pages' => array_values($smalotPages),
                            'is_empty_text' => false,
                            'ocr_used' => false,
                        ]);
                    }

                    // Jika hanya sebagian halaman kosong (PDF hybrid teks + scan), jalankan OCR khusus pada halaman kosong
                    if (!empty($smalotPages) && !empty($missingPageNums) && count($missingPageNums) < count($smalotPages)) {
                        $partialOcr = $this->extractTextViaLocalOcr($path, true, $missingPageNums);
                        foreach ($missingPageNums as $idx => $pNum) {
                            $ocrPageTxt = $partialOcr['pages_by_num'][$pNum] ?? ($partialOcr['pages'][$idx] ?? '');
                            if ($this->isExtractedTextSufficient((string) $ocrPageTxt)) {
                                $smalotPages[$pNum] = trim((string) $ocrPageTxt);
                                $ocrUsed = true;
                            } else {
                                $needsVisionRender = true;
                            }
                        }
                        $mergedPages = array_values(array_filter($smalotPages, fn ($p) => trim((string) $p) !== ''));
                        $mergedText = trim(implode("\n\n", $mergedPages));
                        if ($this->isExtractedTextSufficient($mergedText)) {
                            return $storeCache([
                                'text' => $mergedText,
                                'pages' => $mergedPages,
                                'is_empty_text' => false,
                                'ocr_used' => $ocrUsed,
                                'needs_vision_render' => $needsVisionRender,
                            ]);
                        }
                    }

                    if (empty($smalotPages)) {
                        $parsedText = $this->normalizeTextToUtf8(trim((string) $pdf->getText()));
                        if ($this->isExtractedTextSufficient($parsedText)) {
                            return $storeCache(['text' => $parsedText, 'pages' => [$parsedText], 'is_empty_text' => false, 'ocr_used' => false]);
                        }
                    }
                } catch (\Throwable) {
                    // Lanjut ke pdftotext / dekriptor PHP / OCR
                }
            }

            // 3b. Poppler pdftotext -layout (menangani PDF Secured/Encrypted, ObjStm, CMap CJK multi-bahasa, dan kolom tabel sejajar)
            $popplerRes = $this->extractTextWithPdftotext($path);
            if (!empty($popplerRes['raw_pages'])) {
                $popplerPages = $popplerRes['raw_pages'];
                $missingPoppler = [];
                foreach ($popplerPages as $pNum => $pTxt) {
                    if (!$this->isExtractedTextSufficient($pTxt)) {
                        $missingPoppler[] = $pNum;
                    }
                }
                if (empty($missingPoppler) && !empty($popplerRes['text']) && $this->isExtractedTextSufficient($popplerRes['text'])) {
                    return $storeCache([
                        'text' => $popplerRes['text'],
                        'pages' => $popplerRes['pages'],
                        'is_empty_text' => false,
                        'ocr_used' => false,
                    ]);
                }
                if (!empty($missingPoppler) && count($missingPoppler) < count($popplerPages)) {
                    $partialOcr = $this->extractTextViaLocalOcr($path, true, $missingPoppler);
                    foreach ($missingPoppler as $idx => $pNum) {
                        $ocrPageTxt = $partialOcr['pages_by_num'][$pNum] ?? ($partialOcr['pages'][$idx] ?? '');
                        if ($this->isExtractedTextSufficient((string) $ocrPageTxt)) {
                            $popplerPages[$pNum] = trim((string) $ocrPageTxt);
                            $ocrUsed = true;
                        } else {
                            $needsVisionRender = true;
                        }
                    }
                    $mergedPages = array_values(array_filter($popplerPages, fn ($p) => trim((string) $p) !== ''));
                    $mergedText = trim(implode("\n\n", $mergedPages));
                    if ($this->isExtractedTextSufficient($mergedText)) {
                        return $storeCache([
                            'text' => $mergedText,
                            'pages' => $mergedPages,
                            'is_empty_text' => false,
                            'ocr_used' => $ocrUsed,
                            'needs_vision_render' => $needsVisionRender,
                        ]);
                    }
                }
            }

            // 3c. Pure-PHP PDF Stream & RC4 Standard Security Decryptor Fallback (tanpa binary eksternal)
            $purePhpText = $isEncryptedPdf
                ? $this->extractTextFromEncryptedPdfPurePhp($content)
                : $this->extractTextFromRawPdfStreams($content);
            $purePhpText = $this->normalizeTextToUtf8($purePhpText);
            if ($this->isExtractedTextSufficient($purePhpText)) {
                return $storeCache(['text' => $purePhpText, 'pages' => [$purePhpText], 'is_empty_text' => false, 'ocr_used' => false]);
            }

            // 3d. Local OCR Fallback penuh untuk PDF scan gambar & glyph vektor (misal Form E / SKA / B/L scan)
            $ocrRes = $this->extractTextViaLocalOcr($path, true);
            if (!empty($ocrRes['text']) && $this->isExtractedTextSufficient($ocrRes['text'])) {
                return $storeCache([
                    'text' => $ocrRes['text'],
                    'pages' => $ocrRes['pages'],
                    'is_empty_text' => false,
                    'ocr_used' => true,
                    'needs_vision_render' => true,
                ]);
            }

            return $storeCache([
                'text' => "FILENAME: {$origName}",
                'pages' => ["FILENAME: {$origName}"],
                'is_empty_text' => true,
                'ocr_used' => false,
                'needs_vision_render' => true,
            ]);
        }

        // 4. File Gambar (JPG/PNG/WEBP/BMP) — jalankan OCR lokal bila tersedia sebelum fallback metadata
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true)) {
            $ocrImg = $this->extractTextViaLocalOcr($path, false);
            $ocrText = trim((string) ($ocrImg['text'] ?? ''));
            $imgHeader = "IMAGE_FILE: {$origName} (OCR Image Parsing Active)";
            $fullImgText = $ocrText !== '' ? ($imgHeader . "\n" . $ocrText) : $imgHeader;
            return $storeCache([
                'text' => $fullImgText,
                'pages' => [$fullImgText],
                'is_empty_text' => $ocrText === '',
                'ocr_used' => $ocrText !== '',
                'needs_vision_render' => true,
            ]);
        }

        $fallbackText = "FILENAME: {$origName}";
        return $storeCache(['text' => $fallbackText, 'pages' => [$fallbackText], 'is_empty_text' => true, 'ocr_used' => false]);
    }

    protected function normalizeTextToUtf8(string $text): string
    {
        if ($text === '') {
            return '';
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $converted = @mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
            if (is_string($converted) && $converted !== '') {
                $text = $converted;
            }
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $scrubbed = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
            if (is_string($scrubbed)) {
                $text = $scrubbed;
            }
        }
        return str_replace("\x00", '', $text);
    }

    protected function isExtractedTextSufficient(string $text): bool
    {
        $text = $this->normalizeTextToUtf8($text);
        $alphaNum = preg_replace('/[^\p{L}\p{N}]/u', '', $text) ?? '';
        $len = mb_strlen($alphaNum, 'UTF-8');
        if ($len < 12) {
            return false;
        }
        // Tolak hasil dekode biner acak / font CID rusak
        $total = max(1, mb_strlen($text, 'UTF-8'));
        $replacementChars = substr_count($text, "\xEF\xBF\xBD") + substr_count($text, "\x00");
        if (($replacementChars / $total) >= 0.15) {
            return false;
        }
        // Pastikan bukan sekadar string angka/watermark pendek tanpa kata bermakna jika panjangnya < 25
        if ($len < 25) {
            $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($words) < 2 && !preg_match('/\b(BL|INV|PEB|PIB|FORM|HS|TOTAL|WEIGHT|USD|CNY|EUR)\b/i', $text)) {
                return false;
            }
        }
        return true;
    }

    protected function findExecutableBinary(array $candidates): ?string
    {
        $isWindows = PHP_OS_FAMILY === 'Windows';
        foreach ($candidates as $cand) {
            if (str_contains($cand, DIRECTORY_SEPARATOR) || str_contains($cand, '/')) {
                if (@is_file($cand)) {
                    return $cand;
                }
                continue;
            }
            $probe = $isWindows ? @shell_exec('where.exe ' . escapeshellarg($cand) . ' 2>NUL') : @shell_exec('command -v ' . escapeshellarg($cand) . ' 2>/dev/null');
            if ($probe) {
                $firstLine = trim((string) strtok($probe, "\r\n"));
                if ($firstLine !== '' && @is_file($firstLine)) {
                    return $firstLine;
                }
            }
        }
        return null;
    }

    /**
     * Ekstrak teks PDF dengan Poppler `pdftotext -layout` (mendukung Secured PDF, CJK, dan kolom kotak B/L).
     *
     * @return array{text:string,pages:array<int,string>}
     */
    protected function extractTextWithPdftotext(string $path): array
    {
        $bin = $this->findExecutableBinary([
            'pdftotext',
            'C:\\laragon\\bin\\git\\mingw64\\bin\\pdftotext.exe',
            'C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe',
            'C:\\poppler\\Library\\bin\\pdftotext.exe',
            '/usr/bin/pdftotext',
            '/usr/local/bin/pdftotext',
        ]);
        if (!$bin || !@is_file($path)) {
            return ['text' => '', 'pages' => []];
        }

        $cmd = escapeshellarg($bin) . ' -enc UTF-8 -layout ' . escapeshellarg($path) . ' -';
        $output = @shell_exec($cmd . (PHP_OS_FAMILY === 'Windows' ? ' 2>NUL' : ' 2>/dev/null'));
        if (!is_string($output) || trim($output) === '') {
            return ['text' => '', 'pages' => []];
        }

        $rawPages = preg_split('/\f/', $output) ?: [];
        $pages = [];
        $indexedRaw = [];
        foreach ($rawPages as $idx => $p) {
            $pt = $this->normalizeTextToUtf8(trim($p));
            $indexedRaw[$idx + 1] = $pt;
            if ($pt !== '') {
                $pages[] = $pt;
            }
        }
        // Hilangkan trailing form-feed kosong yang selalu muncul di akhir output pdftotext
        if (count($indexedRaw) > 1 && end($indexedRaw) === '') {
            array_pop($indexedRaw);
        }
        return [
            'text' => trim(implode("\n\n", $pages)),
            'pages' => $pages,
            'raw_pages' => $indexedRaw,
        ];
    }

    protected function extractTextFromRawPdfStreams(string $content): string
    {
        $plainText = '';
        $offset = 0;
        $contentLen = strlen($content);
        $maxExtractedLength = 300000;

        while (($streamPos = strpos($content, 'stream', $offset)) !== false) {
            $dataStart = $streamPos + 6;
            if ($dataStart < $contentLen && $content[$dataStart] === "\r") {
                $dataStart++;
            }
            if ($dataStart < $contentLen && $content[$dataStart] === "\n") {
                $dataStart++;
            }

            $endstreamPos = strpos($content, 'endstream', $dataStart);
            if ($endstreamPos === false) {
                break;
            }

            $streamLength = $endstreamPos - $dataStart;
            if ($streamLength > 0 && $streamLength <= 2 * 1024 * 1024) {
                $stream = rtrim(substr($content, $dataStart, $streamLength), "\r\n");
                $uncompressed = @gzuncompress($stream);
                if ($uncompressed === false) {
                    $uncompressed = @gzinflate($stream);
                }
                if ($uncompressed !== false) {
                    $uncompressed = substr($uncompressed, 0, 500000);
                    $plainText .= $this->extractOperatorsFromPdfContentStream($uncompressed);
                }
            }

            $offset = $endstreamPos + 9;
            if (strlen($plainText) >= $maxExtractedLength) {
                break;
            }
        }

        return $this->normalizeTextToUtf8(trim($plainText));
    }

    protected function extractOperatorsFromPdfContentStream(string $streamText): string
    {
        $out = '';
        $len = strlen($streamText);
        $i = 0;

        $readLiteralString = static function (string $s, int &$idx, int $max): string {
            $depth = 0;
            $buf = '';
            while ($idx < $max) {
                $ch = $s[$idx++];
                if ($ch === '\\') {
                    if ($idx < $max) {
                        $buf .= '\\' . $s[$idx++];
                    }
                    continue;
                }
                if ($ch === '(') {
                    $depth++;
                    if ($depth > 1) {
                        $buf .= '(';
                    }
                    continue;
                }
                if ($ch === ')') {
                    $depth--;
                    if ($depth <= 0) {
                        break;
                    }
                    $buf .= ')';
                    continue;
                }
                if ($depth > 0) {
                    $buf .= $ch;
                }
            }
            return $buf;
        };

        $lineTokens = [];
        while ($i < $len) {
            $ch = $streamText[$i];
            if ($ch === '(') {
                $lit = $readLiteralString($streamText, $i, $len);
                $decoded = $this->unescapePdfLiteralString($lit);
                // Cek operator setelah string literal ('Tj' atau '\'')
                $after = ltrim(substr($streamText, $i, 6));
                if (str_starts_with($after, 'Tj') || str_starts_with($after, "'")) {
                    if (trim($decoded) !== '') {
                        $lineTokens[] = $decoded;
                    }
                    $out .= $decoded . "\n";
                }
                continue;
            }
            if ($ch === '[') {
                $i++;
                $parts = [];
                while ($i < $len && $streamText[$i] !== ']') {
                    if ($streamText[$i] === '(') {
                        $parts[] = $this->unescapePdfLiteralString($readLiteralString($streamText, $i, $len));
                        continue;
                    }
                    $i++;
                }
                if ($i < $len && $streamText[$i] === ']') {
                    $i++;
                    $after = ltrim(substr($streamText, $i, 6));
                    if (str_starts_with($after, 'TJ')) {
                        $joined = implode('', $parts);
                        if (trim($joined) !== '') {
                            $out .= $joined . "\n";
                        }
                    }
                }
                continue;
            }
            $i++;
        }

        return $out;
    }

    protected function unescapePdfLiteralString(string $raw): string
    {
        $raw = strtr($raw, [
            '\\n' => "\n",
            '\\r' => "\r",
            '\\t' => "\t",
            '\\(' => '(',
            '\\)' => ')',
            '\\\\' => '\\',
        ]);
        return (string) preg_replace_callback('/\\\\([0-7]{1,3})/', fn ($m) => chr(octdec($m[1])), $raw);
    }

    protected function rc4Decrypt(string $key, string $data): string
    {
        $s = range(0, 255);
        $j = 0;
        $keyLen = strlen($key);
        if ($keyLen === 0) {
            return $data;
        }
        for ($i = 0; $i < 256; $i++) {
            $j = ($j + $s[$i] + ord($key[$i % $keyLen])) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
        }
        $i = 0;
        $j = 0;
        $out = '';
        $dataLen = strlen($data);
        for ($k = 0; $k < $dataLen; $k++) {
            $i = ($i + 1) & 255;
            $j = ($j + $s[$i]) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
            $out .= chr(ord($data[$k]) ^ $s[($s[$i] + $s[$j]) & 255]);
        }
        return $out;
    }

    /**
     * Pure-PHP Standard PDF Security Handler (V=1/V=2 R=2/R=3 RC4 dengan user password kosong).
     * Memastikan PDF B/L "Secured" tetap bisa diekstrak walau `pdftotext` tidak terpasang.
     */
    protected function extractTextFromEncryptedPdfPurePhp(string $content): string
    {
        if (!preg_match('/\/Filter\s*\/Standard\b(.*?)>>/s', $content, $encDict)) {
            return '';
        }
        $dict = $encDict[1];
        $r = preg_match('/\/R\s+(\d+)/', $dict, $rm) ? (int) $rm[1] : 2;
        $p = preg_match('/\/P\s+(-?\d+)/', $dict, $pm) ? (int) $pm[1] : 0;
        $keyLenBits = preg_match('/\/Length\s+(\d+)/', $dict, $lm) ? (int) $lm[1] : ($r >= 3 ? 128 : 40);
        $keyBytes = max(5, min(16, intdiv($keyLenBits, 8)));

        $oVal = '';
        if (preg_match('/\/O\s*<([0-9A-Fa-f]+)>/s', $dict, $om)) {
            $oVal = (string) @hex2bin(preg_replace('/\s+/', '', $om[1]));
        }
        if (strlen($oVal) < 32) {
            return '';
        }

        $id0 = '';
        if (preg_match('/\/ID\s*\[\s*<([0-9A-Fa-f]+)>/s', $content, $idm)) {
            $id0 = (string) @hex2bin(preg_replace('/\s+/', '', $idm[1]));
        }

        // Standard PDF Algorithm 2 (empty user password + padding)
        $pad = hex2bin('28bf4e5e4e758a4164004e56fffa01082e2e00b6d0683e802f0ca9fe6453697a');
        $hashInput = $pad . substr($oVal, 0, 32) . pack('V', $p) . $id0;
        if ($r >= 4 && str_contains($dict, '/EncryptMetadata false')) {
            $hashInput .= "\xff\xff\xff\xff";
        }
        $digest = md5($hashInput, true);
        if ($r >= 3) {
            for ($i = 0; $i < 50; $i++) {
                $digest = md5(substr($digest, 0, $keyBytes), true);
            }
        }
        $fileKey = substr($digest, 0, $keyBytes);

        // Dekripsi setiap objek stream PDF secara deterministik (mencegah lintasan antar-endobj & backtracking PCRE)
        $plainText = '';
        $pos = 0;
        while (preg_match('/(\d+)\s+(\d+)\s+obj\b/s', $content, $om, PREG_OFFSET_CAPTURE, $pos)) {
            $objNum = (int) $om[1][0];
            $genNum = (int) $om[2][0];
            $objBodyStart = $om[0][1] + strlen($om[0][0]);
            $endobjPos = strpos($content, 'endobj', $objBodyStart);
            if ($endobjPos === false) {
                break;
            }
            $objChunk = substr($content, $objBodyStart, $endobjPos - $objBodyStart);
            $pos = $endobjPos + 6;

            $streamKeywordPos = strpos($objChunk, 'stream');
            if ($streamKeywordPos === false) {
                continue;
            }
            $objDict = substr($objChunk, 0, $streamKeywordPos);
            if (str_contains($objDict, '/Subtype /Image') || str_contains($objDict, '/Subtype/Image')) {
                continue;
            }

            $dataStart = $streamKeywordPos + 6;
            $chunkLen = strlen($objChunk);
            if ($dataStart < $chunkLen && $objChunk[$dataStart] === "\r") {
                $dataStart++;
            }
            if ($dataStart < $chunkLen && $objChunk[$dataStart] === "\n") {
                $dataStart++;
            }
            $endstreamPos = strrpos($objChunk, 'endstream');
            if ($endstreamPos === false || $endstreamPos <= $dataStart) {
                continue;
            }

            $rawStream = rtrim(substr($objChunk, $dataStart, $endstreamPos - $dataStart), "\r\n");
            if ($rawStream === '' || strlen($rawStream) > 2 * 1024 * 1024) {
                continue;
            }

            $objKeyInput = $fileKey . substr(pack('V', $objNum), 0, 3) . substr(pack('V', $genNum), 0, 2);
            $objKey = substr(md5($objKeyInput, true), 0, min(16, $keyBytes + 5));
            $decrypted = $this->rc4Decrypt($objKey, $rawStream);

            if (str_contains($objDict, '/FlateDecode')) {
                $inflated = @gzuncompress($decrypted);
                if ($inflated === false) {
                    $inflated = @gzinflate($decrypted);
                }
                if ($inflated !== false) {
                    $plainText .= $this->extractOperatorsFromPdfContentStream($inflated);
                }
            } else {
                $plainText .= $this->extractOperatorsFromPdfContentStream($decrypted);
            }
        }

        return $this->normalizeTextToUtf8(trim($plainText));
    }

    /**
     * Preprocessing citra lokal (EXIF auto-orientation, upscaling teks kecil, grayscale & kontras)
     * menggunakan ext-gd + ext-exif sebelum OCR WinRT/Tesseract agar foto miring/pudar terbaca maksimal tanpa AI.
     */
    protected function preprocessImageForOcr(string $path): ?string
    {
        if (!@is_file($path) || !extension_loaded('gd')) {
            return null;
        }

        $info = @getimagesize($path);
        if (!is_array($info) || empty($info[0]) || empty($info[1]) || empty($info[2])) {
            return null;
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        $type = (int) $info[2];
        if ($width <= 1 || $height <= 1 || $width > 8000 || $height > 8000) {
            return null;
        }

        $img = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            IMAGETYPE_BMP => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : false,
            default => false,
        };

        if (!$img instanceof \GdImage) {
            return null;
        }

        $modified = false;

        try {
            // 1. Koreksi orientasi EXIF (foto HP yang terputar 90/180/270 derajat)
            if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $exif = @exif_read_data($path);
                $orientation = (int) ($exif['Orientation'] ?? 1);
                if ($orientation === 3) {
                    $rot = @imagerotate($img, 180, 0);
                    if ($rot instanceof \GdImage) {
                        imagedestroy($img);
                        $img = $rot;
                        $modified = true;
                    }
                } elseif ($orientation === 6) {
                    $rot = @imagerotate($img, -90, 0);
                    if ($rot instanceof \GdImage) {
                        imagedestroy($img);
                        $img = $rot;
                        $modified = true;
                    }
                } elseif ($orientation === 8) {
                    $rot = @imagerotate($img, 90, 0);
                    if ($rot instanceof \GdImage) {
                        imagedestroy($img);
                        $img = $rot;
                        $modified = true;
                    }
                }
            }

            // 2. Ratakan transparansi PNG/WEBP ke latar putih agar OCR tidak membaca alpha hitam
            $curW = imagesx($img);
            $curH = imagesy($img);
            $flat = imagecreatetruecolor($curW, $curH);
            if ($flat instanceof \GdImage) {
                $white = imagecolorallocate($flat, 255, 255, 255);
                imagefilledrectangle($flat, 0, 0, $curW, $curH, $white);
                imagecopy($flat, $img, 0, 0, 0, 0, $curW, $curH);
                imagedestroy($img);
                $img = $flat;
            }

            // 3. Upscale resolusi rendah (< 1500px lebar) agar huruf & digit tabel tajam
            if ($curW < 1500) {
                $targetW = min(2400, max(1600, $curW * 2));
                $scaled = @imagescale($img, $targetW, -1, IMG_BICUBIC);
                if ($scaled instanceof \GdImage) {
                    imagedestroy($img);
                    $img = $scaled;
                    $modified = true;
                }
            }

            // 4. Grayscale + penguatan kontras ringan agar teks dokumen pudar/berstempel lebih kontras
            if (@imagefilter($img, IMG_FILTER_GRAYSCALE)) {
                @imagefilter($img, IMG_FILTER_CONTRAST, -18);
                $modified = true;
            }

            if (!$modified) {
                return null;
            }

            $outPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_pre_ocr_' . uniqid('', true) . '.png';
            if (@imagepng($img, $outPath, 3) && @is_file($outPath)) {
                return $outPath;
            }
            @unlink($outPath);
            return null;
        } finally {
            imagedestroy($img);
        }
    }

    /**
     * Ekstraksi OCR lokal untuk PDF scan / glyph vektor (misal Form E / B/L scan) & berkas gambar.
     * Windows: WinRT Windows.Data.Pdf + Windows.Media.Ocr dengan rekonstruksi baris tabel spasial.
     * Linux/macOS: pdftoppm + tesseract apabila tersedia.
     *
     * @param  array<int, int>  $onlyPages  1-based page numbers (kosong = otomatis hingga 12 halaman)
     * @return array{text:string,pages:array<int,string>,pages_by_num?:array<int,string>}
     */
    protected function extractTextViaLocalOcr(string $path, bool $isPdf, array $onlyPages = []): array
    {
        if (!@is_file($path)) {
            return ['text' => '', 'pages' => []];
        }

        $onlyPagesFilter = implode(',', array_values(array_unique(array_filter(array_map('intval', $onlyPages), fn ($p) => $p > 0))));
        $preprocessedImg = !$isPdf ? $this->preprocessImageForOcr($path) : null;
        $targetInputPath = $preprocessedImg ?: $path;

        if (PHP_OS_FAMILY === 'Windows') {
            $tmpPs1 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_winrt_ocr_' . uniqid('', true) . '.ps1';
            $isPdfFlag = $isPdf ? '1' : '0';
            $psScript = <<<'PS1'
param([string]$TargetPath, [string]$IsPdf, [string]$OnlyPages = "")
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$asTaskGeneric = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
$asTaskAction = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction' })[0]
Function Await($WinRtTask, $ResultType) {
    $asTask = $asTaskGeneric.MakeGenericMethod($ResultType)
    $netTask = $asTask.Invoke($null, @($WinRtTask))
    $netTask.Wait(20000) | Out-Null
    $netTask.Result
}
Function AwaitAction($WinRtAction) {
    $netTask = $asTaskAction.Invoke($null, @($WinRtAction))
    $netTask.Wait(20000) | Out-Null
}
Function Format-OcrResultSpatial($ocrRes) {
    $words = New-Object System.Collections.Generic.List[object]
    foreach ($ln in $ocrRes.Lines) {
        if ($ln.Words -and $ln.Words.Count -gt 0) {
            foreach ($w in $ln.Words) {
                $r = $w.BoundingRect
                $words.Add([PSCustomObject]@{
                    Text = $w.Text
                    X = [double]$r.X
                    Y = [double]$r.Y
                    W = [double]$r.Width
                    H = [double]$r.Height
                    Cy = ([double]$r.Y + ([double]$r.Height / 2.0))
                })
            }
        } elseif ($ln.Text) {
            $words.Add([PSCustomObject]@{ Text = $ln.Text; X = 0.0; Y = 0.0; W = 100.0; H = 12.0; Cy = 0.0 })
        }
    }
    if ($words.Count -eq 0) { return @() }
    $sortedByY = $words | Sort-Object Cy, X
    $rows = New-Object System.Collections.Generic.List[object]
    foreach ($w in $sortedByY) {
        $placed = $false
        if ($rows.Count -gt 0) {
            $lastRow = $rows[$rows.Count - 1]
            $tol = [Math]::Max(8.0, $lastRow.AvgH * 0.55)
            if ([Math]::Abs($w.Cy - $lastRow.AvgCy) -le $tol) {
                $lastRow.Words.Add($w)
                $cnt = $lastRow.Words.Count
                $lastRow.AvgCy = (($lastRow.AvgCy * ($cnt - 1)) + $w.Cy) / $cnt
                $lastRow.AvgH = (($lastRow.AvgH * ($cnt - 1)) + $w.H) / $cnt
                $placed = $true
            }
        }
        if (-not $placed) {
            $list = New-Object System.Collections.Generic.List[object]
            $list.Add($w)
            $rows.Add([PSCustomObject]@{ AvgCy = $w.Cy; AvgH = $w.H; Words = $list })
        }
    }
    $outLines = @()
    foreach ($row in $rows) {
        $rowWords = $row.Words | Sort-Object X
        $sb = New-Object System.Text.StringBuilder
        $prevRight = $null
        foreach ($rw in $rowWords) {
            if ($null -ne $prevRight) {
                $gap = $rw.X - $prevRight
                $charW = [Math]::Max(4.0, $rw.W / [Math]::Max(1, $rw.Text.Length))
                if ($gap -gt ($charW * 2.2)) {
                    [void]$sb.Append("  ")
                } else {
                    [void]$sb.Append(" ")
                }
            }
            [void]$sb.Append($rw.Text)
            $prevRight = $rw.X + $rw.W
        }
        $lineStr = $sb.ToString().Trim()
        if ($lineStr -ne "") { $outLines += $lineStr }
    }
    return $outLines
}
[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime] | Out-Null
[Windows.Media.Ocr.OcrEngine,Windows.Foundation,ContentType=WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.BitmapDecoder,Windows.Foundation,ContentType=WindowsRuntime] | Out-Null
$engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages()
if (-not $engine) {
    [Windows.Globalization.Language,Windows.Globalization,ContentType=WindowsRuntime] | Out-Null
    $fallbackLang = New-Object Windows.Globalization.Language("en-US")
    $engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage($fallbackLang)
}
if (-not $engine) { exit 0 }
$file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($TargetPath)) ([Windows.Storage.StorageFile])
if ($IsPdf -eq '1') {
    [Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime] | Out-Null
    $pdfDoc = Await ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
    $total = [int]$pdfDoc.PageCount
    $pageList = @()
    if ($OnlyPages -ne "") {
        $pageList = $OnlyPages.Split(',') | ForEach-Object { [int]$_ } | Where-Object { $_ -ge 1 -and $_ -le $total }
    } else {
        $maxPages = [Math]::Min(12, $total)
        for ($p = 1; $p -le $maxPages; $p++) { $pageList += $p }
    }
    foreach ($pNum in $pageList) {
        $page = $pdfDoc.GetPage([uint32]($pNum - 1))
        $memStream = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
        $opts = New-Object Windows.Data.Pdf.PdfPageRenderOptions
        $targetW = [Math]::Max(2400, [Math]::Min(3600, [int]($page.Size.Width * 2.5)))
        $opts.DestinationWidth = [uint32]$targetW
        AwaitAction ($page.RenderToStreamAsync($memStream, $opts))
        $memStream.Seek(0)
        $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($memStream)) ([Windows.Graphics.Imaging.BitmapDecoder])
        $bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
        $res = Await ($engine.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
        Write-Output "=== OCR_PAGE_$($pNum) ==="
        Format-OcrResultSpatial $res | ForEach-Object { Write-Output $_ }
        $memStream.Dispose()
        $page.Dispose()
    }
} else {
    $stream = Await ($file.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
    $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
    $bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
    $res = Await ($engine.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
    Write-Output "=== OCR_PAGE_1 ==="
    Format-OcrResultSpatial $res | ForEach-Object { Write-Output $_ }
    $stream.Dispose()
}
PS1;
            try {
                $psBin = $this->findExecutableBinary([
                    'powershell',
                    'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe',
                    'pwsh',
                    'C:\\Program Files\\PowerShell\\7\\pwsh.exe',
                ]);
                if (!$psBin) {
                    return ['text' => '', 'pages' => []];
                }
                @file_put_contents($tmpPs1, $psScript);
                $winTarget = str_replace('/', '\\', realpath($targetInputPath) ?: $targetInputPath);
                $cmd = escapeshellarg($psBin) . ' -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($tmpPs1) . ' ' . escapeshellarg($winTarget) . ' ' . escapeshellarg($isPdfFlag) . ' ' . escapeshellarg($onlyPagesFilter) . ' 2>NUL';
                $rawOut = @shell_exec($cmd);
                if (is_string($rawOut) && trim($rawOut) !== '') {
                    preg_match_all('/=== OCR_PAGE_(\d+) ===\r?\n([\s\S]*?)(?=(?:=== OCR_PAGE_\d+ ===)|\z)/', $rawOut, $pageMatches, PREG_SET_ORDER);
                    $pages = [];
                    $pagesByNum = [];
                    foreach ($pageMatches as $pm) {
                        $pNum = (int) $pm[1];
                        $pText = trim($pm[2]);
                        if ($pText !== '') {
                            $pagesByNum[$pNum] = $pText;
                            $pages[] = $pText;
                        }
                    }
                    if (!empty($pages)) {
                        return ['text' => implode("\n\n", $pages), 'pages' => $pages, 'pages_by_num' => $pagesByNum];
                    }
                }
            } catch (\Throwable) {
            } finally {
                @unlink($tmpPs1);
                if ($preprocessedImg && @is_file($preprocessedImg)) {
                    @unlink($preprocessedImg);
                }
            }
            return ['text' => '', 'pages' => []];
        }

        // Linux / macOS: tesseract (+ pdftoppm / ghostscript / mutool / JPEG-stream PDF extractor)
        $tesseract = $this->findExecutableBinary(['tesseract', '/usr/bin/tesseract', '/usr/local/bin/tesseract']);
        if (!$tesseract) {
            if ($preprocessedImg && @is_file($preprocessedImg)) {
                @unlink($preprocessedImg);
            }
            return ['text' => '', 'pages' => []];
        }
        $runTesseractOnImage = static function (string $imgFile) use ($tesseract): string {
            $out = trim((string) @shell_exec(escapeshellarg($tesseract) . ' ' . escapeshellarg($imgFile) . ' stdout -l eng+ind --psm 6 2>/dev/null'));
            if ($out === '') {
                $out = trim((string) @shell_exec(escapeshellarg($tesseract) . ' ' . escapeshellarg($imgFile) . ' stdout --psm 4 2>/dev/null'));
            }
            if ($out === '') {
                $out = trim((string) @shell_exec(escapeshellarg($tesseract) . ' ' . escapeshellarg($imgFile) . ' stdout 2>/dev/null'));
            }
            return $out;
        };
        if (!$isPdf) {
            try {
                $txt = $runTesseractOnImage($targetInputPath);
                return $txt !== '' ? ['text' => $txt, 'pages' => [$txt], 'pages_by_num' => [1 => $txt]] : ['text' => '', 'pages' => []];
            } finally {
                if ($preprocessedImg && @is_file($preprocessedImg)) {
                    @unlink($preprocessedImg);
                }
            }
        }

        $tmpPrefix = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_ocr_' . uniqid('', true);
        try {
            $firstPage = !empty($onlyPages) ? min($onlyPages) : 1;
            $lastPage = !empty($onlyPages) ? max($onlyPages) : 12;
            $pdftoppm = $this->findExecutableBinary(['pdftoppm', '/usr/bin/pdftoppm', '/usr/local/bin/pdftoppm']);
            if ($pdftoppm) {
                @shell_exec(escapeshellarg($pdftoppm) . " -png -r 220 -f {$firstPage} -l {$lastPage} " . escapeshellarg($path) . ' ' . escapeshellarg($tmpPrefix) . ' 2>/dev/null');
            } else {
                $gs = $this->findExecutableBinary(['gs', '/usr/bin/gs', '/usr/local/bin/gs']);
                if ($gs) {
                    @shell_exec(escapeshellarg($gs) . " -dNOPAUSE -dBATCH -sDEVICE=png16m -r220 -dFirstPage={$firstPage} -dLastPage={$lastPage} -sOutputFile=" . escapeshellarg($tmpPrefix . '-%03d.png') . ' ' . escapeshellarg($path) . ' 2>/dev/null');
                } else {
                    $mutool = $this->findExecutableBinary(['mutool', '/usr/bin/mutool', '/usr/local/bin/mutool']);
                    if ($mutool) {
                        @shell_exec(escapeshellarg($mutool) . ' draw -r 220 -o ' . escapeshellarg($tmpPrefix . '-%d.png') . ' ' . escapeshellarg($path) . " {$firstPage}-{$lastPage} 2>/dev/null");
                    }
                }
            }

            $imgs = glob($tmpPrefix . '*.png') ?: [];
            if (empty($imgs)) {
                $pdfRaw = (string) @file_get_contents($path, false, null, 0, 15 * 1024 * 1024);
                if (preg_match_all('/(\xff\xd8\xff[\s\S]{1000,}?\xff\xd9)/', $pdfRaw, $jpgMatches)) {
                    foreach (array_slice($jpgMatches[1], 0, 12) as $jIdx => $jpgBytes) {
                        $jPath = $tmpPrefix . '_emb_' . ($jIdx + 1) . '.jpg';
                        if (@file_put_contents($jPath, $jpgBytes) !== false) {
                            $imgs[] = $jPath;
                        }
                    }
                }
            }

            natsort($imgs);
            $pages = [];
            $pagesByNum = [];
            $pageIdx = 0;
            foreach ($imgs as $imgPath) {
                $pageIdx++;
                $actualPageNum = $firstPage + $pageIdx - 1;
                if (!empty($onlyPages) && !in_array($actualPageNum, $onlyPages, true)) {
                    continue;
                }
                $pOut = $runTesseractOnImage($imgPath);
                if ($pOut !== '') {
                    $pagesByNum[$actualPageNum] = $pOut;
                    $pages[] = $pOut;
                }
            }
            return !empty($pages) ? ['text' => implode("\n\n", $pages), 'pages' => $pages, 'pages_by_num' => $pagesByNum] : ['text' => '', 'pages' => []];
        } catch (\Throwable) {
            return ['text' => '', 'pages' => []];
        } finally {
            foreach (array_merge(glob($tmpPrefix . '*.png') ?: [], glob($tmpPrefix . '*.jpg') ?: []) as $tmpImg) {
                @unlink($tmpImg);
            }
        }
    }

    /**
     * Render halaman PDF scan menjadi array Data URL JPEG/PNG untuk Vision AI.
     *
     * @return array<int, string>
     */
    public function renderPdfPagesForAi(string $path, int $maxPages = 4): array
    {
        return $this->renderPdfPagesAsDataUrls($path, $maxPages);
    }

    /**
     * Render halaman PDF scan menjadi array Data URL JPEG/PNG untuk dikirim ke Vision AI (maks 4 halaman, <= 4MB/halaman).
     *
     * @return array<int, string>
     */
    protected function renderPdfPagesAsDataUrls(string $path, int $maxPages = 4): array
    {
        if (!@is_file($path) || $maxPages <= 0) {
            return [];
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $tmpPs1 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_pdf_img_' . uniqid('', true) . '.ps1';
            $psScript = <<<'PS1'
param([string]$TargetPath, [int]$MaxPages = 4)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$asTaskGeneric = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
$asTaskAction = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction' })[0]
Function Await($WinRtTask, $ResultType) {
    $asTask = $asTaskGeneric.MakeGenericMethod($ResultType)
    $netTask = $asTask.Invoke($null, @($WinRtTask))
    $netTask.Wait(20000) | Out-Null
    $netTask.Result
}
Function AwaitAction($WinRtAction) {
    $netTask = $asTaskAction.Invoke($null, @($WinRtAction))
    $netTask.Wait(20000) | Out-Null
}
[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime] | Out-Null
[Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.BitmapDecoder,Windows.Foundation,ContentType=WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.BitmapEncoder,Windows.Foundation,ContentType=WindowsRuntime] | Out-Null
$file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($TargetPath)) ([Windows.Storage.StorageFile])
$pdfDoc = Await ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
$count = [Math]::Min($MaxPages, [int]$pdfDoc.PageCount)
for ($i = 0; $i -lt $count; $i++) {
    $page = $pdfDoc.GetPage([uint32]$i)
    $pngStream = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
    $opts = New-Object Windows.Data.Pdf.PdfPageRenderOptions
    $opts.DestinationWidth = [uint32]1600
    AwaitAction ($page.RenderToStreamAsync($pngStream, $opts))
    $pngStream.Seek(0)
    $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($pngStream)) ([Windows.Graphics.Imaging.BitmapDecoder])
    $bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
    $jpgStream = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
    $encoder = Await ([Windows.Graphics.Imaging.BitmapEncoder]::CreateAsync([Windows.Graphics.Imaging.BitmapEncoder]::JpegEncoderId, $jpgStream)) ([Windows.Graphics.Imaging.BitmapEncoder])
    $encoder.SetSoftwareBitmap($bitmap)
    AwaitAction ($encoder.FlushAsync())
    $size = [uint32]$jpgStream.Size
    if ($size -gt 0 -and $size -le 4194304) {
        $jpgStream.Seek(0)
        $reader = New-Object Windows.Storage.Streams.DataReader($jpgStream)
        [void](Await ($reader.LoadAsync($size)) ([uint32]))
        $bytes = New-Object byte[] $size
        $reader.ReadBytes($bytes)
        Write-Output ("DATAURL:" + [Convert]::ToBase64String($bytes))
        $reader.Dispose()
    }
    $jpgStream.Dispose()
    $pngStream.Dispose()
    $page.Dispose()
}
PS1;
            try {
                $psBin = $this->findExecutableBinary([
                    'powershell',
                    'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe',
                    'pwsh',
                    'C:\\Program Files\\PowerShell\\7\\pwsh.exe',
                ]);
                if ($psBin) {
                    @file_put_contents($tmpPs1, $psScript);
                    $winTarget = str_replace('/', '\\', realpath($path) ?: $path);
                    $cmd = escapeshellarg($psBin) . ' -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($tmpPs1) . ' ' . escapeshellarg($winTarget) . ' ' . $maxPages . ' 2>NUL';
                    $out = @shell_exec($cmd);
                    if (is_string($out) && preg_match_all('/^DATAURL:([A-Za-z0-9+\/=]+)$/m', $out, $m)) {
                        return array_map(fn (string $b64) => 'data:image/jpeg;base64,' . $b64, array_slice($m[1], 0, $maxPages));
                    }
                }
            } catch (\Throwable) {
            } finally {
                @unlink($tmpPs1);
            }
            return [];
        }

        $tmpPrefix = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_vimg_' . uniqid('', true);
        $urls = [];
        try {
            $pdftoppm = $this->findExecutableBinary(['pdftoppm', '/usr/bin/pdftoppm', '/usr/local/bin/pdftoppm']);
            if ($pdftoppm) {
                @shell_exec(escapeshellarg($pdftoppm) . " -jpeg -r 150 -f 1 -l {$maxPages} " . escapeshellarg($path) . ' ' . escapeshellarg($tmpPrefix) . ' 2>/dev/null');
            } else {
                $gs = $this->findExecutableBinary(['gs', '/usr/bin/gs', '/usr/local/bin/gs']);
                if ($gs) {
                    @shell_exec(escapeshellarg($gs) . " -dNOPAUSE -dBATCH -sDEVICE=jpeg -r150 -dFirstPage=1 -dLastPage={$maxPages} -sOutputFile=" . escapeshellarg($tmpPrefix . '-%03d.jpg') . ' ' . escapeshellarg($path) . ' 2>/dev/null');
                }
            }
            $imgs = glob($tmpPrefix . '*.jpg') ?: [];
            if (empty($imgs)) {
                $pdfRaw = (string) @file_get_contents($path, false, null, 0, 15 * 1024 * 1024);
                if (preg_match_all('/(\xff\xd8\xff[\s\S]{1000,}?\xff\xd9)/', $pdfRaw, $jpgMatches)) {
                    foreach (array_slice($jpgMatches[1], 0, $maxPages) as $jIdx => $jpgBytes) {
                        $jPath = $tmpPrefix . '_emb_' . ($jIdx + 1) . '.jpg';
                        if (@file_put_contents($jPath, $jpgBytes) !== false) {
                            $imgs[] = $jPath;
                        }
                    }
                }
            }
            natsort($imgs);
            foreach (array_slice($imgs, 0, $maxPages) as $imgPath) {
                $rawBytes = @file_get_contents($imgPath);
                if ($rawBytes !== false) {
                    $u = $this->buildImageDataUrl('image/jpeg', $rawBytes);
                    if ($u !== null) {
                        $urls[] = $u;
                    }
                }
            }
        } catch (\Throwable) {
        } finally {
            foreach (glob($tmpPrefix . '*.jpg') ?: [] as $tmpImg) {
                @unlink($tmpImg);
            }
        }
        return $urls;
    }

    /**
     * Penjaga agar tidak ada lagi deteksi otomatis Import vs Export.
     */
    protected function detectIsExport(string $text, array $fileNames): bool
    {
        throw new \LogicException('Deteksi otomatis Import/Export dinonaktifkan; pilih IMPORT atau EXPORT secara eksplisit.');
    }

    /**
     * Ekstrak kandidat nama, NPWP/Tax ID, alamat, email, PIC, dan telepon perusahaan Indonesia dari teks dokumen.
     *
     * @return array{name:?string,npwp:?string,address:?string,email:?string,pic_name:?string,phone:?string}
     */
    protected function detectLocalClientCandidate(string $text, bool $isExport = false): array
    {
        $extractedName = null;
        $extractedNpwp = null;
        $extractedAddress = null;
        $extractedEmail = null;
        $extractedPic = null;
        $extractedPhone = null;

        // 1. NPWP / TAX ID (mendukung 15-16 digit dipisah spasi/titik/strip, misal: "TAX ID : 0076 2299 7044 8000")
        if (preg_match('/(?:NPWP|TAX\s*ID)\s*[:\s#\-]*([0-9][0-9\.\-\s]{13,22}[0-9])/i', $text, $npwpMatch)) {
            $digits = preg_replace('/[^0-9]/', '', $npwpMatch[1]);
            if (strlen($digits) >= 15 && strlen($digits) <= 16) {
                $extractedNpwp = $digits;
            }
        }

        $roleLabel = $isExport
            ? '(?:EXPORTER(?:\'S)?|SHIPPER(?:\s*\/\s*EXPORTER)?|CONSIGNOR|PEMILIK\s+BARANG|EKSPORTIR|PENGIRIM|发货人|發貨人|托运人|荷送人|송하인|ABSENDER|EXP[ÉE]DITEUR|EXPEDIDOR|MITTENTE)'
            : '(?:IMPORTER|CONSIGNEE(?:\s*\([^)]*\))?|NOTIFY\s+PARTY(?:\s*\([^)]*\))?|IMPORTIR|PENERIMA|收货人|收貨人|荷受人|수하인|EMPF[ÄA]NGER|DESTINATAIRE|CONSIGNATARIO|ONTVANGER)';
        $ignoreCarrierPattern = '/\b(SHIPPING\s+AGENCY|FREIGHT\s+FORWARD|LOGISTICS\s+AGENCY|MARITIME\s+AGENCY|EVERGREEN\s+SHIPPING)\b/i';
        $stripRightColBox = static fn (string $line): string => trim((string) preg_replace('/\s{2,}\(\d{1,2}\)\s+[^\r\n]*$/', '', $line));

        // 2a. Satu baris: "CONSIGNEE: PT ..."
        if (preg_match('/' . $roleLabel . '[\s:：#\-]*((?:PT|CV|UD|FA|KOPERASI|YAYASAN|PERUM|PD)\.?\s+[^\r\n]{3,100})/iu', $text, $impMatch)) {
            $cand = $stripRightColBox($impMatch[1]);
            $cand = trim((string) preg_replace('/\s+(?:JLN|JL\.|KOMPLEK|ALAMAT|NPWP|TAX\s*ID|TELP|PHONE|FAX).*$/i', '', $cand));
            if ($cand !== '' && !preg_match($ignoreCarrierPattern, $cand)) {
                $extractedName = $cand;
            }
        }

        // 2b. Multi-baris kotak B/L & Invoice: "(3) Consignee(complete name and address)  (6) Export References\nPT KILAHUMA SEMESTA ABADI  (7) Forwarding..."
        if (!$extractedName && preg_match_all('/' . $roleLabel . '[^\r\n]*([\r\n]+(?:[^\r\n]+[\r\n]*){1,6})/iu', $text, $blockMatches)) {
            foreach ($blockMatches[1] as $block) {
                foreach (preg_split('/\r?\n/', $block) ?: [] as $bLine) {
                    $trimmedLine = $stripRightColBox(trim($bLine));
                    if (preg_match('/^((?:PT|CV|UD|FA|KOPERASI|YAYASAN|PERUM|PD)\.?\s+[A-Z0-9\s\.&,\-]{3,100})$/i', $trimmedLine, $lm)) {
                        $cand = trim((string) preg_replace('/\s+(?:JLN|JL\.|KOMPLEK|ALAMAT|NPWP|TAX\s*ID|TELP|PHONE|FAX).*$/i', '', $lm[1]));
                        if ($cand !== '' && !preg_match($ignoreCarrierPattern, $cand)) {
                            $extractedName = $cand;
                            break 2;
                        }
                    }
                }
            }
        }

        // 2c. Fallback baris PT/CV non-carrier
        if (!$extractedName && preg_match_all('/^((?:PT|CV)\.?\s+[A-Z0-9\s\.&,\-]{4,100})$/mi', $text, $ptLines)) {
            foreach ($ptLines[1] as $candLine) {
                $cand = $stripRightColBox(trim($candLine));
                if ($cand !== '' && !preg_match($ignoreCarrierPattern, $cand)) {
                    $extractedName = $cand;
                    break;
                }
            }
        }

        // 3. Alamat multi-baris di bawah nama perusahaan
        if ($extractedName) {
            $lines = preg_split('/\r?\n/', $text) ?: [];
            $collecting = false;
            $addrLines = [];
            foreach ($lines as $rawL) {
                $t = trim($rawL);
                if (!$collecting && str_contains(strtoupper($t), strtoupper($extractedName))) {
                    $collecting = true;
                    continue;
                }
                if ($collecting) {
                    if ($t === '' || preg_match('/^(?:NPWP|TAX\s*ID|EMAIL|PIC|SAME\s+AS|BL#|B\/L|INVOICE|VESSEL|PORT|DATE|\*+\s*TAX|SHIPPER|NOTIFY)/i', $t)) {
                        break;
                    }
                    $addrLines[] = rtrim($t, ' *');
                    if (count($addrLines) >= 4) {
                        break;
                    }
                }
            }
            if (!empty($addrLines)) {
                $extractedAddress = trim((string) preg_replace('/\s+/', ' ', implode(' ', $addrLines)));
            }
        }

        if (preg_match('/EMAIL\s*[:\s]+([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i', $text, $em)) {
            $extractedEmail = strtolower(trim($em[1]));
        }
        if (preg_match('/PIC\s*[:\s]+([A-Za-z\.\s]{2,40}?)(?:\s+(\+?\d[\d\s\-]{7,18})|\r|\n|$)/i', $text, $pm)) {
            $extractedPic = trim($pm[1]);
            if (!empty($pm[2])) {
                $extractedPhone = trim($pm[2]);
            }
        }

        return [
            'name' => $extractedName ?: null,
            'npwp' => $extractedNpwp ?: null,
            'address' => $extractedAddress ?: null,
            'email' => $extractedEmail ?: null,
            'pic_name' => $extractedPic ?: null,
            'phone' => $extractedPhone ?: null,
        ];
    }

    /**
     * Deteksi Klien Importir / Eksportir dari dokumen (hanya mencocokkan klien existing, tidak pernah auto-create).
     */
    protected function detectClient(string $text, ?string $selectedClientId, bool $isExport = false): ?Client
    {
        // 1. Jika pengguna telah memilih klien secara spesifik
        if ($selectedClientId) {
            $client = Client::find($selectedClientId);
            if ($client) {
                return $client;
            }
        }

        $upper = strtoupper((string) preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9\s]/i', ' ', $text)));
        $candidate = $this->detectLocalClientCandidate($text, $isExport);
        $extractedName = $candidate['name'];
        $extractedNpwp = $candidate['npwp'];

        $allClients = Client::query()
            ->orderByDesc('is_active')
            ->get(['id', 'name', 'npwp', 'address', 'email', 'pic_name', 'phone', 'is_active']);

        // 2. Cari di database lokal berdasarkan NPWP atau Nama
        if ($extractedNpwp) {
            $cleanNpwpDigits = preg_replace('/[^0-9]/', '', $extractedNpwp);
            $existing = $allClients->first(function ($c) use ($cleanNpwpDigits) {
                return !empty($c->npwp) && preg_replace('/[^0-9]/', '', $c->npwp) === $cleanNpwpDigits;
            });
            if ($existing) {
                return $existing;
            }
        }

        if ($extractedName) {
            $cleanName = strtoupper((string) preg_replace('/\s+/', ' ', trim(preg_replace('/[^A-Z0-9\s]/i', ' ', $extractedName))));
            if ($cleanName !== '') {
                $existing = $allClients->first(function ($c) use ($cleanName) {
                    $dbClean = strtoupper((string) preg_replace('/\s+/', ' ', trim(preg_replace('/[^A-Z0-9\s]/i', ' ', $c->name))));
                    return $dbClean !== '' && (str_contains($dbClean, $cleanName) || str_contains($cleanName, $dbClean));
                });
                if ($existing) {
                    return $existing;
                }
            }
        }

        // 3. Pencocokan klien existing berdasarkan kemunculan nama di teks
        foreach ($allClients as $c) {
            $nameClean = trim((string) preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9\s]/i', ' ', strtoupper($c->name))));
            if ($nameClean !== '' && strlen($nameClean) >= 4 && str_contains($upper, $nameClean)) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Deteksi Eksportir / Supplier Asing (BC 2.0) atau Buyer / Consignee Asing (BC 3.0)
     * dengan dukungan label & nama negara/kota multi-bahasa (EN, ID, ZH, JA, KO, DE, FR, ES, NL, IT).
     */
    protected function detectExporter(string $text, bool $isExport = false): array
    {
        $name = null;
        $address = null;
        $country = null;

        $isFormOrCarrierNoise = function (string $v): bool {
            $t = trim($v);
            if ($t === '' || mb_strlen($t) < 3) {
                return true;
            }
            // Baris nomor/angka saja atau garis tanda tangan
            if (preg_match('/^[\d\W_]+$/u', $t)) {
                return true;
            }
            if (preg_match('/^(?:\(\d+\)|FORM\s+NO|DOCUMENT\s+NO|EXPORT\s+REF|FORWARDING\s+AGENT|POINT\s+AND\s+COUNTRY|PRE\-?CARRIAGE|PLACE\s+OF|OCEAN\s+VESSEL|PORT\s+OF|PARTICULARS|CONTAINER\s+NO|QUANTITY\s+AND|DESCRIPTION\s+OF|MEASUREMENT|GROSS\s+WEIGHT|NET\s+WEIGHT|TOTAL\s+NUMBER|FREIGHT\s*&|REVENUE\s+TONS|SERVICE\s+TYPE|LADEN\s+ON|OVERLEAF|CONDITIONS|TO\s+ORDER|TO\s+THE\s+ORDER|SAME\s+AS|AS\s+PER|COMPLETE\s+NAME|INVOICE\s+NO|DATE\s*:|PACKING\s+LIST|COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|BILL\s+OF\s+LADING|SHIPPER\'S\s+LOAD|EXPORTER\'S\s+BUSINESS|PRODUCTS\s+CONSIGNED|DECLARATION\s+BY|CERTIFICATION\b|BY_+|M\.?V\.?\s+|ATTACHED\s+LIST)/iu', $t)) {
                return true;
            }
            if (preg_match('/\b(?:B\/L\s*NO\.?|ATTACHED\s+LIST|PAGE\s*:\s*\d|JAKARTA\s+OFFICE|BRANCH\s+OFFICE)\b/iu', $t) || preg_match('/^\s*\([^)]+\)\s*$/u', $t)) {
                return true;
            }
            // Hindari perusahaan pelayaran / forwarder sebagai pengirim barang
            if (preg_match('/(?:EVERGREEN\s+(?:SHIPPING|MARINE|LINE)|MAERSK\s+LINE|COSCO\s+SHIPPING|CMA\s+CGM|HAPAG[\-\s]LLOYD|MSC\s+MEDITERRANEAN|ONE\s*\(?OCEAN\s+NETWORK|YANG\s+MING|WAN\s+HAI|OOCL\b|SAMUDERA\s+INDONESIA|MERATUS|SHIPPING\s+AGENCY)/iu', $t)) {
                return true;
            }

            return false;
        };

        $isAddressLineOnly = function (string $v): bool {
            return (bool) preg_match('/\b(?:BUILDING|FLOORS?|JL\.|JALAN|STREET|ROAD|RD\.|AVENUE|AVE\.|KAV\.|ROOM\s+\d|SUITE\s+\d|DISTRICT|PROVINCE|PROVINSI|KODE\s+POS|KELURAHAN|KECAMATAN)\b/iu', $v);
        };

        $isValidPartnerCandidate = function (string $cand, bool $isExport) use ($isFormOrCarrierNoise, $isAddressLineOnly): bool {
            $t = trim($cand);
            if ($isFormOrCarrierNoise($t)) {
                return false;
            }
            if ($isAddressLineOnly($t) && !preg_match('/(?:CO\.,?\s*LTD|LIMITED|INC\.?|CORP\.?|GMBH|PTE\.?\s*LTD|LLC|S\.A\.|B\.V\.|SDN\.?\s*BHD|有限公司|株式会社|주식회사)/iu', $t)) {
                return false;
            }
            // Untuk BC 2.0 (impor), pengirim adalah pihak luar negeri -> abaikan PT/CV lokal Indonesia
            if (!$isExport && preg_match('/^(?:PT|CV|UD|PD|KOPERASI|YAYASAN)\.?\s+/iu', $t)) {
                return false;
            }
            if (!$isExport && preg_match('/\bINDONESIA\b/iu', $t)) {
                return false;
            }
            // Harus mengandung setidaknya 2 huruf (Latin atau CJK/Hangul)
            if (!preg_match('/[\p{L}]{2,}/u', $t)) {
                return false;
            }

            return true;
        };

        // 1. Pencocokan label multi-bahasa inline ("SHIPPER: ..." / "发货人：..." / "PENGIRIM: ...")
        $inlinePattern = $isExport
            ? '/(?:CONSIGNEE(?:\s*\(complete[^)]*\))?|BUYER|PURCHASER|IMPORTER|APPLICANT|BILL\s+TO|SOLD\s+TO|SHIP\s+TO|DELIVER\s+TO|PENERIMA|IMPORTIR|PEMBELI|TUJUAN\s+PENGIRIMAN|收货人|收貨人|买方|買方|进口商|進口商|客户|購買方|荷受人|輸入者|買主|受取人|수하인|수입자|매수인|구매자|EMPFÄNGER|EINFÜHRER|KÄUFER|DESTINATAIRE|IMPORTATEUR|ACHETEUR|CONSIGNATARIO|IMPORTADOR|COMPRADOR|IMPORTATORE|ACQUIRENTE|GEADRESSEERDE)\s*[:：\-]\s*(?:NO\s*[:：]\s*[^\r\n]+[\r\n]+)?([^\r\n]+)/iu'
            : '/(?:EXPORTER(?:\'S\s+BUSINESS\s+NAME)?|SHIPPER(?:\s*[\/&]\s*EXPORTER|\s+OR\s+EXPORTER)?|CONSIGNOR|SUPPLIER|SELLER|VENDOR|MANUFACTURER|SOLD\s+BY|BENEFICIARY|PENGIRIM|EKSPORTIR|PEMASOK|PENJUAL|PRODUSEN|NAMA\s+(?:PENGIRIM|EKSPORTIR|PEMASOK)|发货人|發貨人|托运人|托運人|出口商|出口方|出口企业|卖方|賣方|供应商|供應商|供货商|供貨商|出货人|荷送人|輸出者|荷主|売主|供給者|発送人|송하인|수출자|공급자|매도인|판매자|VERSENDER|AUSFÜHRER|ABSENDER|LIEFERANT|VERKÄUFER|EXPÉDITEUR|EXPORTATEUR|VENDEUR|FOURNISSEUR|REMITENTE|EXPORTADOR|PROVEEDOR|VENDEDOR|SPEDITORE|ESPORTATORE|FORNITORE|AFZENDER)\s*[:：\-]\s*(?:NO\s*[:：]\s*[^\r\n]+[\r\n]+)?([^\r\n]+)/iu';

        if (preg_match_all($inlinePattern, $text, $inlineMatches)) {
            foreach ($inlineMatches[1] as $rawCand) {
                $cand = trim((string) preg_replace('/\s{2,}.*$/', '', trim($rawCand)));
                // Hapus sisa sub-label kotak bersebelahan di PDF (misal "(5) Document No.", "INVOICE NO : AC2026...")
                $cand = trim((string) preg_replace('/\s*\(\d{1,2}\)\s+.*$/iu', '', $cand));
                $cand = trim((string) preg_replace('/\b(?:INVOICE\s*NO|DOCUMENT\s*NO|B\/L\s*NO|DATE|TAX\s*ID)\b.*$/iu', '', $cand));
                if ($cand !== '' && $isValidPartnerCandidate($cand, $isExport)) {
                    $name = $cand;
                    break;
                }
            }
        }

        // 2. Pencocokan blok multi-baris tepat setelah label header kotak (hentikan jika masuk kotak bernomor lain seperti (3), (14), (20))
        if (!$name) {
            $blockPattern = $isExport
                ? '/(?:CONSIGNEE|PRODUCTS\s+CONSIGNED\s+TO|BUYER|IMPORTER|PENERIMA|IMPORTIR|PEMBELI|收货人|收貨人|荷受人|수하인)[^\r\n]*((?:[\r\n]+[^\r\n]+){1,4})/iu'
                : '/(?:SHIPPER\s*[\/&]\s*EXPORTER|SHIPPER\s+OR\s+EXPORTER|PRODUCTS\s+CONSIGNED\s+FROM|EXPORTER\'?S?\s+BUSINESS\s+NAME|PENGIRIM\s*[\/&]?\s*EKSPORTIR|发货人|出口商|荷送人|輸出者|송하인|수출자)[^\r\n]*((?:[\r\n]+[^\r\n]+){1,4})/iu';

            if (preg_match_all($blockPattern, $text, $blockMatches)) {
                foreach ($blockMatches[1] as $blockBody) {
                    foreach (preg_split('/\r?\n/', $blockBody) ?: [] as $bLine) {
                        $cand = trim((string) preg_replace('/\s{2,}\(\d{1,2}\)\s+.*$/iu', '', trim($bLine)));
                        if ($cand === '') {
                            continue;
                        }
                        // Jika langsung masuk kotak formulir lain (mis. "(3) Consignee", "(14) Ocean Vessel", "(20) Description"), hentikan scan blok ini
                        if (preg_match('/^(?:\(\d+\)|CONSIGNEE|OCEAN\s+VESSEL|PORT\s+OF|PARTICULARS|DESCRIPTION\s+OF\s+GOODS)/iu', $cand)) {
                            break;
                        }
                        if ($isValidPartnerCandidate($cand, $isExport)) {
                            $name = $cand;
                            break 2;
                        }
                    }
                }
            }
        }

        // 3. Fallback tata letak PDF terpisah (Smalot PdfParser pada Evergreen B/L & Kop Commercial Invoice/Packing List)
        if (!$name && !$isExport) {
            $lines = preg_split('/\r?\n/', $text) ?: [];

            // 3a. Nama perusahaan berakhiran badan hukum internasional (mendukung Latin & CJK/KR serta spasi awal)
            $corpSuffixPattern = '/^\s*([^\r\n]{4,110}?(?:CO\.,?\s*LTD\.?|CO\.?\s*LIMITED|PTE\.?\s*LTD\.?|SDN\.?\s*BHD\.?|PTY\.?\s*LTD\.?|LIMITED|INC\.?|CORP\.?|CORPORATION|GMBH|AG|KG|LLC|L\.L\.C\.|LLP|PLC|B\.V\.|N\.V\.|S\.A\.S\.?|S\.A\.R\.L\.?|S\.R\.L\.?|S\.L\.|SP\.?\s*Z\s*O\.O\.?|K\.K\.|BHD\.?|BERHAD|有限公司|股份有限公司|株式会社|有限会社|주식회사|유한회사))(?:\s|$)/iu';

            foreach ($lines as $idx => $rawLine) {
                $cleanRow = trim((string) preg_replace('/\s{2,}\(\d{1,2}\)\s+.*$/iu', '', $rawLine));
                if (preg_match($corpSuffixPattern, $cleanRow, $cm)) {
                    $cand = trim($cm[1]);
                    if ($isValidPartnerCandidate($cand, $isExport)) {
                        $name = $cand;
                        break;
                    }
                }
            }

            // 3b. Kop di atas judul COMMERCIAL INVOICE / PACKING LIST / PROFORMA INVOICE jika belum terdeteksi
            if (!$name) {
                foreach ($lines as $idx => $rawLine) {
                    if (preg_match('/^\s*(?:COMMERCIAL\s+INVOICE|PACKING\s+LIST|PROFORMA\s+INVOICE)\s*$/iu', $rawLine)) {
                        for ($back = 1; $back <= 3 && ($idx - $back) >= 0; $back++) {
                            $cand = trim((string) $lines[$idx - $back]);
                            if ($isValidPartnerCandidate($cand, $isExport) && !preg_match('/\b(?:STREET|ROAD|AVE|AVENUE|FLOOR|ROOM|DISTRICT|NO\.\s*\d|ZIP|CODE|TEL|FAX|EMAIL)\b/iu', $cand)) {
                                $name = $cand;
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        // 4. Ekstrak alamat dari 1..4 baris tepat di bawah nama entitas (cek semua kemunculan jika ada di kop/kotak lain)
        if ($name) {
            $escapedName = preg_quote($name, '/');
            if (preg_match_all('/^[ \t]*' . $escapedName . '[ \t]*\r?\n((?:[^\r\n]+(?:\r?\n|$)){1,4})/imu', $text, $addrMatches)) {
                foreach ($addrMatches[1] as $block) {
                    $addrLines = [];
                    foreach (preg_split('/\r?\n/', $block) ?: [] as $aLine) {
                        $t = trim($aLine);
                        if (
                            $t === ''
                            || preg_match('/^(?:DATE|BL#|B\/L|AWB|INVOICE|IMPORTER|CONSIGNEE|SHIPPER|PORT|VESSEL|PT\b|CV\b|COMMERCIAL\s+INVOICE|PACKING\s+LIST|TAX\s+ID|NPWP|EMAIL|PIC\b|TEL\b|FAX\b|NO\.?\s+DESCRIPTION|\d+\s+[A-Z])/iu', $t)
                            || $isFormOrCarrierNoise($t)
                        ) {
                            break;
                        }
                        $addrLines[] = $t;
                    }
                    $cleanAddr = trim((string) preg_replace('/\s+/', ' ', implode(' ', $addrLines)));
                    if (mb_strlen($cleanAddr) > 6 && (!$address || mb_strlen($cleanAddr) > mb_strlen($address))) {
                        $address = mb_substr($cleanAddr, 0, 500);
                    }
                }
            }
        }

        // 5. Prioritaskan resolusi negara dari alamat/nama mitra dahulu sebelum memindai teks dokumen lain
        if ($address || $name) {
            $country = $this->resolveCountryFromText(trim(($name ?? '') . ' ' . ($address ?? '')));
        }
        if (!$country && preg_match('/(?:COUNTRY\s+OF\s+(?:ORIGIN|DESTINATION)|ORIGIN\s+COUNTRY|ISSUED\s+IN|BUYER\s+COUNTRY|NEGARA\s+ASAL|原产国|原産地|원산지)[\s:：#\-]+([^\r\n]{2,60})/iu', $text, $cm)) {
            $country = $this->resolveCountryFromText($cm[1]);
        }
        if (!$country && !$isExport) {
            // Hapus bagian prepaid/collect & cabang agen pelayaran serta INDONESIA agar tidak salah deteksi (misal "PREPAID AT HONG KONG")
            $foreignText = (string) preg_replace([
                '/\bINDONESIA\b/iu',
                '/(?:OCEAN\s+)?FREIGHT\s+PREPAID\s+AT\s+[^\r\n]+/iu',
                '/\(\d+\)\s*PREPAID\s+AT\s*[\r\n]+[^\r\n]+/iu',
                '/PREPAID\s+AT[\s:]+HONG\s+KONG/iu',
                '/EVERGREEN\s+SHIPPING\s+AGENCY[^\r\n]+/iu',
            ], ' ', $text);
            $country = $this->resolveCountryFromText($foreignText);
        }

        return [
            'name' => $name ? mb_substr($name, 0, 255) : null,
            'address' => $address,
            'country' => $country,
        ];
    }

    /**
     * Resolusi kode negara ISO-2 multi-bahasa dari CeisaReference 'negara' serta alias internasional & kota dagang.
     */
    protected function resolveCountryFromText(string $text): ?string
    {
        $raw = trim($text);
        $upper = mb_strtoupper($raw, 'UTF-8');
        if ($upper === '') {
            return null;
        }

        $negaraOpts = CeisaReference::options('negara');
        if (preg_match('/^\s*([A-Z]{2})\s*$/', $upper, $exactIso)) {
            if (empty($negaraOpts) || isset($negaraOpts[$exactIso[1]])) {
                return $exactIso[1];
            }
        }

        // Alias multi-bahasa (EN, ID, ZH, JA, KO, DE, FR, ES, NL, ISO-3)
        $commonAliases = [
            "PEOPLE'S REPUBLIC OF CHINA" => 'CN',
            'P.R. CHINA' => 'CN',
            'PR CHINA' => 'CN',
            'PRC' => 'CN',
            'TIONGKOK' => 'CN',
            'REPUBLIK RAKYAT TIONGKOK' => 'CN',
            'CINA' => 'CN',
            'RRT' => 'CN',
            'CHN' => 'CN',
            '中国' => 'CN',
            '中華人民共和國' => 'CN',
            '中华人民共和国' => 'CN',
            '中國' => 'CN',
            '중국' => 'CN',
            'UNITED STATES OF AMERICA' => 'US',
            'UNITED STATES' => 'US',
            'AMERIKA SERIKAT' => 'US',
            'U.S.A' => 'US',
            'USA' => 'US',
            '美国' => 'US',
            '美國' => 'US',
            '미국' => 'US',
            'UNITED KINGDOM' => 'GB',
            'INGGRIS' => 'GB',
            'BRITANIA RAYA' => 'GB',
            'GBR' => 'GB',
            '英国' => 'GB',
            '英國' => 'GB',
            'REPUBLIC OF KOREA' => 'KR',
            'SOUTH KOREA' => 'KR',
            'KOREA SELATAN' => 'KR',
            'KOREA' => 'KR',
            'KOR' => 'KR',
            '韩国' => 'KR',
            '韓國' => 'KR',
            '대한민국' => 'KR',
            '한국' => 'KR',
            'JAPAN' => 'JP',
            'JEPANG' => 'JP',
            'JPN' => 'JP',
            '日本' => 'JP',
            '일본' => 'JP',
            'TAIWAN' => 'TW',
            'TWN' => 'TW',
            '台湾' => 'TW',
            '台灣' => 'TW',
            '대만' => 'TW',
            'SINGAPORE' => 'SG',
            'SINGAPURA' => 'SG',
            'SGP' => 'SG',
            '新加坡' => 'SG',
            'シンガポール' => 'SG',
            '싱가포르' => 'SG',
            'MALAYSIA' => 'MY',
            'MYS' => 'MY',
            '马来西亚' => 'MY',
            '馬來西亞' => 'MY',
            'VIET NAM' => 'VN',
            'VIETNAM' => 'VN',
            'VNM' => 'VN',
            'THAILAND' => 'TH',
            'THA' => 'TH',
            '德国' => 'DE',
            '德國' => 'DE',
            'DEUTSCHLAND' => 'DE',
            'JERMAN' => 'DE',
            'GERMANY' => 'DE',
            'DEU' => 'DE',
            'NETHERLANDS' => 'NL',
            'NEDERLAND' => 'NL',
            'BELANDA' => 'NL',
            'NLD' => 'NL',
            '荷兰' => 'NL',
            'FRANCE' => 'FR',
            'FRANKREICH' => 'FR',
            'PRANCIS' => 'FR',
            'PERANCIS' => 'FR',
            'FRA' => 'FR',
            'ITALY' => 'IT',
            'ITALIA' => 'IT',
            'ITA' => 'IT',
            'SPAIN' => 'ES',
            'ESPANA' => 'ES',
            'ESPAÑA' => 'ES',
            'SPANYOL' => 'ES',
            'AUSTRALIA' => 'AU',
            'AUS' => 'AU',
            'INDIA' => 'IN',
            'IND' => 'IN',
            'HONG KONG' => 'HK',
            'HKG' => 'HK',
            '香港' => 'HK',
            '홍콩' => 'HK',
            'INDONESIA' => 'ID',
            'IDN' => 'ID',
        ];
        foreach ($commonAliases as $alias => $iso2) {
            $isNonAscii = preg_match('/[^\x00-\x7F]/', $alias) === 1;
            $matched = $isNonAscii
                ? mb_stripos($raw, $alias, 0, 'UTF-8') !== false
                : (bool) preg_match('/\b' . preg_quote($alias, '/') . '\b/iu', $upper);
            if ($matched) {
                CeisaReference::ensureExists('negara', $iso2);
                return $iso2;
            }
        }

        // Cocokkan nama negara dari tabel CeisaReference ('China', 'Japan', 'Singapore', dll.)
        $matches = [];
        foreach ($negaraOpts as $iso2 => $countryName) {
            $cleanCountry = strtoupper(trim((string) preg_replace('/\s*\(.*?\)\s*/', '', (string) $countryName)));
            if ($cleanCountry !== '' && strlen($cleanCountry) >= 4 && preg_match('/\b' . preg_quote($cleanCountry, '/') . '\b/i', $upper)) {
                $matches[$iso2] = strlen($cleanCountry);
            }
        }

        if (!empty($matches)) {
            arsort($matches);
            return (string) array_key_first($matches);
        }

        // Fallback kota industri / pelabuhan utama pada blok alamat pengirim
        $cityMap = [
            'HANGZHOU' => 'CN', 'GUANGZHOU' => 'CN', 'SHANGHAI' => 'CN', 'NINGBO' => 'CN',
            'SHENZHEN' => 'CN', 'QINGDAO' => 'CN', 'XIAMEN' => 'CN', 'YIWU' => 'CN',
            'FOSHAN' => 'CN', 'DONGGUAN' => 'CN', 'SUZHOU' => 'CN', 'WENZHOU' => 'CN',
            'TIANJIN' => 'CN', 'DALIAN' => 'CN', 'BEIJING' => 'CN', 'ZHEJIANG' => 'CN',
            'GUANGDONG' => 'CN', 'JIANGSU' => 'CN', 'FUJIAN' => 'CN', 'SHANDONG' => 'CN',
            'TOKYO' => 'JP', 'OSAKA' => 'JP', 'YOKOHAMA' => 'JP', 'NAGOYA' => 'JP', 'KOBE' => 'JP',
            'SEOUL' => 'KR', 'BUSAN' => 'KR', 'INCHEON' => 'KR',
            'TAIPEI' => 'TW', 'TAICHUNG' => 'TW', 'KAOHSIUNG' => 'TW',
            'BANGKOK' => 'TH', 'LAEM CHABANG' => 'TH',
            'HO CHI MINH' => 'VN', 'HAIPHONG' => 'VN', 'HANOI' => 'VN',
            'PORT KLANG' => 'MY', 'KUALA LUMPUR' => 'MY', 'PENANG' => 'MY',
            'MUMBAI' => 'IN', 'NHAVA SHEVA' => 'IN', 'CHENNAI' => 'IN', 'NEW DELHI' => 'IN',
        ];
        foreach ($cityMap as $city => $iso2) {
            if (preg_match('/\b' . preg_quote($city, '/') . '\b/i', $upper)) {
                CeisaReference::ensureExists('negara', $iso2);
                return $iso2;
            }
        }

        return null;
    }

    /**
     * Deteksi Vendor Pelayaran / Maskapai secara dinamis dari tabel ShippingVendor.
     */
    protected function detectShippingVendor(string $text, array $fileNames): ?ShippingVendor
    {
        $vendors = ShippingVendor::where('is_active', true)->get();
        if ($vendors->isEmpty()) {
            return null;
        }

        $upper = strtoupper($text . ' ' . implode(' ', $fileNames));

        // 1. Prioritas utama: cocokan langsung kode atau nama ShippingVendor aktif di DB
        foreach ($vendors as $v) {
            $code = strtoupper(trim((string) $v->code));
            $name = strtoupper(trim((string) $v->name));
            if ($code !== '' && strlen($code) >= 2 && preg_match('/\b' . preg_quote($code, '/') . '\b/', $upper)) {
                return $v;
            }
            if ($name !== '' && strlen($name) >= 4 && str_contains($upper, $name)) {
                return $v;
            }
            $coreWords = array_values(array_filter(
                preg_split('/[\s\-\.,()]+/', $name) ?: [],
                fn ($w) => strlen($w) >= 4 && !in_array($w, ['LINE', 'LINES', 'SHIPPING', 'CONTAINER', 'CARGO', 'CORP', 'LTD'], true)
            ));
            if (!empty($coreWords) && preg_match('/\b' . preg_quote($coreWords[0], '/') . '\b/', $upper)) {
                return $v;
            }
        }

        // 2. Fallback SCAC prefix kontainer/BL standar ISO ke record DB vendor
        $scacAliases = [
            'EGSU' => 'EVERGREEN',
            'EGLV' => 'EVERGREEN',
            'WHLU' => 'WHL',
            'WAN HAI' => 'WHL',
            'MSKU' => 'MAERSK',
            'ONEY' => 'OCEAN NETWORK EXPRESS',
            'COSU' => 'COSCO',
            'SITU' => 'SITC',
            'CMAU' => 'CMA',
            'MSCU' => 'MSC',
        ];
        foreach ($scacAliases as $scac => $targetToken) {
            if (str_contains($upper, $scac)) {
                foreach ($vendors as $v) {
                    if (str_contains(strtoupper((string) $v->name), $targetToken) || str_contains(strtoupper((string) $v->code), $targetToken)) {
                        return $v;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Deteksi Nomor B/L atau AWB (multi-bahasa: EN, ID, ZH, JA, KO, DE, FR, ES).
     */
    protected function detectBlNumber(string $text, array $fileNames, ?ShippingVendor $vendor): ?string
    {
        if (preg_match('/BL#\s*([A-Z0-9\-\/]{6,25})/i', $text, $matches)) {
            return trim($matches[1]);
        }

        // Format Evergreen / liner B/L di header tabel atau terpisah kolom: "(25) B/L NO. ... \n EGLV \n 147601906067" atau "B/L NO. EGLV147601906067"
        if (preg_match('/\bB\/?L\s*NO\.?[\s:：#\-]+(EGLV|COSU|MAEU|MSKU|WHLU|ONEY|CMAU|HLCU|SITU)[A-Z0-9\-\/]{6,22}\b/i', $text, $matches)
            && preg_match('/\bB\/?L\s*NO\.?[\s:：#\-]+([A-Z]{4}[0-9]{7,18})\b/i', $text, $mFull)) {
            return strtoupper(trim($mFull[1]));
        }

        if (preg_match('/\b(?:MASTER\s+B\/?L|HOUSE\s+B\/?L|OCEAN\s+B\/?L|BILL\s+OF\s+LADING|MASTER\s+AWB|HOUSE\s+AWB|MAWB|HAWB|AIR\s+WAYBILL|SEA\s+WAYBILL|WAYBILL|NOMOR\s+B\/?L|NO\.?\s*B\/?L|KONOSEMEN|CONOSEMEN|B\/?L|AWB|提单号|提單號|运单号|B\/L番号|船荷証券番号|선하증권번호|KONNOSSEMENT[\-\s]*NR|FRACHTBRIEF|N°?\s*(?:DE\s+)?CONNAISSEMENT|CONOCIMIENTO)\s*(?:NO\.?|NUMBER|NR\.?|N°|号|番号|번호)?[\s:：#\-]+([A-Z0-9\-\/]{6,25})/iu', $text, $matches)) {
            $cand = trim($matches[1]);
            if (!preg_match('/^(?:DATE|OF|ISSUED|SHIPPED|NO|NUMBER|IS|TANGGAL|ORIGINAL|THREE|TWO|ONE)$/i', $cand)) {
                return $cand;
            }
        }

        // Kotak (25) B/L NO. dengan kolom horizontal di sebelahnya: ambil SCAC + nomor pada 1-3 baris berikutnya
        if (preg_match('/\(\d{1,2}\)\s*B\/?L\s*NO\.?[^\r\n]*\r?\n([^\r\n]*\r?\n[^\r\n]*)/i', $text, $boxM)) {
            $boxBlock = $boxM[1];
            if (preg_match('/\b(EGLV|COSU|MAEU|MSKU|WHLU|ONEY|CMAU|HLCU|SITU|OOLL|YMLU|ZIMU|HDMU|KMTC)\b[\s\S]{0,60}?\b([0-9]{8,16})\b/i', $boxBlock, $sm)) {
                return strtoupper($sm[1]) . $sm[2];
            }
        }

        // Kotak (5) Document No. di baris bawahnya (misal "147601906067")
        if (preg_match('/\(\d{1,2}\)\s*DOCUMENT\s+NO\.?[^\r\n]*(?:\r?\n\s*){1,3}([A-Z0-9\-]{8,22})\b/i', $text, $docNoM)) {
            $candDocNo = trim($docNoM[1]);
            if (!preg_match('/^(?:EXPORT|FORWARDING|REFERENCES|COMPLETE)$/i', $candDocNo)) {
                return $candDocNo;
            }
        }

        // Format Evergreen / liner SCAC prefix terpisah baris (contoh: "EGLV\n147601906067")
        if (preg_match('/\b(EGLV|COSU|MAEU|MSKU|WHLU|ONEY|CMAU|HLCU|SITU)\s*[\r\n]+\s*([0-9]{8,16})\b/i', $text, $matches)) {
            return strtoupper($matches[1]) . $matches[2];
        }

        foreach ($fileNames as $fn) {
            if (preg_match('/(?:BL|AWB|MAWB|HAWB)[_\-]([A-Z0-9\-]{5,22})/i', $fn, $matches)) {
                return trim($matches[1]);
            }
        }

        return null;
    }

    /**
     * Deteksi Tanggal B/L / AWB secara terpisah dari Tanggal Invoice (multi-bahasa).
     */
    protected function detectBlDate(string $text): ?string
    {
        if (preg_match('/(?:B\/?L\s+DATE|AWB\s+DATE|DATE\s+OF\s+ISSUE|ISSUED\s+DATE|SHIPPED\s+ON\s+BOARD(?:\s+DATE)?|LADEN\s+ON\s+BOARD|TANGGAL\s+B\/?L|TGL\.?\s*B\/?L|TANGGAL\s+TERBIT|签发日期|装船日期|発行日|船積日|발행일|선적일|AUSSTELLUNGSDATUM|DATE\s+D\'ÉMISSION|FECHA\s+DE\s+EMISIÓN)[\s:：#\-]+([^\r\n]{6,32})/iu', $text, $m)) {
            $parsed = $this->parseFlexibleDate($m[1]);
            if ($parsed) {
                return $parsed;
            }
        }
        if (preg_match('/(?:GUANGZHOU|SHANGHAI|NINGBO|QINGDAO|SHENZHEN|TOKYO|YOKOHAMA|SINGAPORE|JAKARTA)[A-Z,\s]*([A-Z]{3}\.\s*\d{1,2},\s*\d{4})/i', $text, $m)) {
            return $this->parseFlexibleDate($m[1]);
        }

        return null;
    }

    /**
     * Parsing tanggal dari berbagai format dokumen ekspor-impor (termasuk format CJK YYYY年MM月DD日).
     */
    protected function parseFlexibleDate(?string $raw): ?string
    {
        $clean = trim((string) $raw);
        if ($clean === '') {
            return null;
        }
        // Format tanggal CJK/KR: "2026年11月28日" / "2026년 11월 28일"
        if (preg_match('/(\d{4})\s*[年년]\s*(\d{1,2})\s*[月월]\s*(\d{1,2})\s*[日일]?/u', $clean, $cjkM)) {
            return sprintf('%04d-%02d-%02d', (int) $cjkM[1], (int) $cjkM[2], (int) $cjkM[3]);
        }
        // Normalisasi nama bulan Indonesia -> Inggris
        $idMonths = [
            'JANUARI' => 'JANUARY', 'FEBRUARI' => 'FEBRUARY', 'MARET' => 'MARCH', 'MEI' => 'MAY',
            'JUNI' => 'JUNE', 'JULI' => 'JULY', 'AGUSTUS' => 'AUGUST', 'OKTOBER' => 'OCTOBER', 'DESEMBER' => 'DECEMBER',
        ];
        $clean = str_ireplace(array_keys($idMonths), array_values($idMonths), $clean);
        // Normalisasi "NOV.28,2026" atau "NOV. 07, 2026" -> "NOV 28, 2026"
        $clean = (string) preg_replace('/\b([A-Za-z]{3,9})\.\s*(\d{1,2}),\s*(\d{4})\b/', '$1 $2, $3', $clean);
        // Potong sisa teks setelah pola tanggal
        if (preg_match('/(\d{4}[-\/\.]\d{1,2}[-\/\.]\d{1,2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{2,4}|\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4}|[A-Za-z]{3,9}\s+\d{1,2},?\s*\d{4})/i', $clean, $m)) {
            $dateStr = str_replace(['/', '.'], '-', trim($m[1]));
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $dateStr)) {
                try {
                    return Carbon::createFromFormat('d-m-Y', $dateStr)->format('Y-m-d');
                } catch (\Throwable) {
                }
            }
            try {
                return Carbon::parse($dateStr)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Deteksi Nomor & Tanggal Commercial Invoice (multi-bahasa: EN, ID, ZH, JA, KO, DE, FR, ES, IT).
     */
    protected function detectInvoiceHeader(string $text): array
    {
        $number = null;
        $date = null;

        if (preg_match('/(?:COMMERCIAL\s+INVOICE\s*(?:NO\.?|NUMBER)|PROFORMA\s+INVOICE\s*(?:NO\.?|NUMBER)|INVOICE\s*(?:NO\.?|NUMBER)|INV\.?\s*NO\.?|NOMOR\s+(?:INVOICE|FAKTUR)|NO\.?\s*(?:INVOICE|FAKTUR)|FAKTUR\s*NO\.?|发票号码|发票号|発票番号|請求書番号|송장번호|인보이스\s*번호|RECHNUNG(?:SNUMMER|\s*NR\.?)|FACTURE\s*N°?|FACTURA\s*N°?|FATTURA\s*N\.?)[\s:：#\-\|]+([A-Z0-9\-\/]{4,30})/iu', $text, $m)) {
            $cand = trim($m[1]);
            if (!preg_match('/^(?:DATE|TANGGAL|OF|NO)$/i', $cand)) {
                $number = $cand;
            }
        } elseif (preg_match('/(?:^|\n)\s*NO\.?[\s:：#\-]+([A-Z0-9\-\/]{5,25})/iu', $text, $m)) {
            $number = trim($m[1]);
        }

        if (preg_match('/(?:INVOICE\s+DATE|TANGGAL\s+(?:INVOICE|FAKTUR)|TGL\.?\s*(?:INVOICE|FAKTUR)|开票日期|发票日期|発行日|請求日|발행일|RECHNUNGSDATUM|DATE\s+DE\s+FACTURE|FECHA\s+DE\s+FACTURA)[\s:：#\-]+([^\r\n]{6,32})/iu', $text, $m)) {
            $date = $this->parseFlexibleDate($m[1]);
        }
        if (!$date && preg_match('/\b(?:DATE|TANGGAL|TGL|FECHA|DATUM|日期|日付|날짜)[\s:：#\-]+([^\r\n]{6,32})/iu', $text, $m)) {
            $date = $this->parseFlexibleDate($m[1]);
        }

        return [
            'number' => $number,
            'date' => $date,
        ];
    }

    /**
     * Deteksi Nomor & Tanggal Packing List (mendukung dokumen P/L khusus maupun CIPL yang memakai Invoice No).
     *
     * @param  array{number: ?string, date: ?string}  $invoiceInfo
     * @return array{number: ?string, date: ?string}
     */
    protected function detectPackingListHeader(string $packingText, array $invoiceInfo = []): array
    {
        $number = null;
        $date = null;
        $trim = trim($packingText);

        if ($trim !== '') {
            if (preg_match('/(?:PACKING\s+LIST\s*(?:NO\.?|NUMBER)|P\/?L\s*(?:NO\.?|NUMBER)|P\.L\.?\s*NO\.?|NOMOR\s+PACKING\s+LIST|PACKING\s*NO\.?|装箱单号|梱包明細番号)[\s:：#\-]+([A-Z0-9\-\/]{4,30})/iu', $trim, $m)) {
                $cand = trim($m[1]);
                if (!preg_match('/^(?:DATE|TANGGAL|OF|NO)$/i', $cand)) {
                    $number = $cand;
                }
            }
            if (!$number) {
                $plInv = $this->detectInvoiceHeader($trim);
                if (!empty($plInv['number'])) {
                    $number = $plInv['number'];
                }
                if (!empty($plInv['date'])) {
                    $date = $plInv['date'];
                }
            } else {
                $plInv = $this->detectInvoiceHeader($trim);
                if (!empty($plInv['date'])) {
                    $date = $plInv['date'];
                }
            }
        }

        if (!$number && ($trim !== '' || !empty($invoiceInfo['number']))) {
            $number = $invoiceInfo['number'] ?? null;
        }
        if (!$date) {
            $date = $invoiceInfo['date'] ?? null;
        }

        return [
            'number' => $number,
            'date' => $date,
        ];
    }

    /**
     * Deteksi Kapal / Flight & Voyage (multi-bahasa: EN, ID, ZH, JA, KO, DE, FR, ES).
     */
    protected function detectVesselAndVoyage(string $text, ?ShippingVendor $vendor): array
    {
        $isNoiseOrClause = static function (string $cand): bool {
            $u = strtoupper(trim($cand));
            if ($u === '' || strlen($u) < 3) {
                return true;
            }
            if (preg_match('/^(?:PROVIDER|NO\.?(?:\s|$)|AND|NAME|\(\d+\)|COPY|NON[\-\s]*NEGOTIABLE|ORIGINAL|SURRENDERED|CLEAN\s+ON\s+BOARD|LADEN\s+ON\s+BOARD|PRE[\-\s]*CARRIAGE|PORT\s+OF(?:\s+(?:LOADING|DISCHARGE|RECEIPT|DELIVERY))?|PLACE\s+OF(?:\s+(?:RECEIPT|DELIVERY))?|ONWARD(?:\s+INLAND)?|EXPORT(?:\s+REFERENCES)?|BILL\s+OF\s+LADING|VOY(?:AGE)?\.?\s*(?:NO\.?)?)$/i', $u)) {
                return true;
            }
            if (preg_match('/^PROVIDER\b/i', $u)) {
                return true;
            }
            return (bool) preg_match('/\b(VESSEL\s+PROVIDER|AS\s+AGENT\s+FOR|DOING\s+BUSINESS\s+AS|CONTRACTED\s+SEPARATELY|APPARENT\s+GOOD\s+ORDER|RECEIVED\s+BY\s+THE|MERCHANTS?\s+ENTIRELY|TERMS\s+AND\s+CONDITIONS|FREIGHT\s+PREPAID|HEREBY\s+AGREE|SHIPPER\'?S?\s+LOAD|ONWARD\s+INLAND\s+ROUTING)\b/i', $u);
        };

        $stripWatermarkAndBoxPrefix = static function (string $raw): string {
            $s = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE|ORIGINAL)\b/i', ' ', $raw));
            $s = trim((string) preg_replace('/^\(\d+\)\s*/', '', $s));
            return trim((string) preg_replace('/\s+/', ' ', $s));
        };

        $line = null;
        $stripVesselPrefixOnLine = false;

        // 1. Cari berdasarkan label multi-bahasa (OCEAN VESSEL, VESSEL / VOY, NAMA KAPAL, 船名, 本船名, 선박명, NAVIRE, SCHIFFSNAME, BUQUE)
        // Catatan: hindari "CARRIER" telanjang maupun "Vessel Provider" di blok tanda tangan agen B/L
        $vesselLabelPattern = '/(?:OCEAN\s+VESSEL(?:\s*(?:NAME|VOY(?:AGE)?\.?\s*(?:NO\.?)?|\/\s*VOY(?:AGE)?\.?\s*(?:NO\.?)?))?|MOTHER\s+VESSEL|FEEDER\s+VESSEL|VESSEL(?!\s+PROVIDER\b)(?:\s*(?:NAME|VOY(?:AGE)?\.?\s*(?:NO\.?)?|\/\s*VOY(?:AGE)?\.?\s*(?:NO\.?)?))?|SHIP\s*VIA|CARRIER\s+NAME|FLIGHT\s*(?:NO\.?)?|NAMA\s+KAPAL|KAPAL\s*(?:\/\s*VOY)?|SARANA\s+PENGANGKUT|船名|本船名|本船|船名航次|선박명|선명|SCHIFFSNAME|NAVIRE|NOM\s+DU\s+NAVIRE|BUQUE)[\s:：#\/\.\-]+([^\r\n]+)/iu';
        if (preg_match_all($vesselLabelPattern, $text, $allMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($allMatches[1] as $rawMatch) {
                $rawCand = trim((string) preg_replace('/\s*\([A-Z]?\d{1,2}[A-Z]?\)\s*.*$/i', '', $rawMatch[0]));
                $cand = trim((string) preg_replace('/^(?:VOY(?:AGE)?\.?\s*(?:NO\.?)?)\b[\s:：\.\-]*/i', '', $rawCand));
                $cand = $stripWatermarkAndBoxPrefix($cand);
                if (!$isNoiseOrClause($cand)) {
                    $line = $cand;
                    break;
                }
            }
        }

        // 1b. Jika label berada di baris sendiri dan nilai kapal berada 1-3 baris di bawahnya (layout box B/L)
        if (!$line) {
            $lines = preg_split('/\r?\n/', $text) ?: [];
            $cnt = count($lines);
            for ($i = 0; $i < $cnt; $i++) {
                $cur = trim($lines[$i]);
                if (preg_match('/^(?:\(\d+\)\s*)?(?:OCEAN\s+VESSEL(?:\s+VOY\.?\s*NO\.?)?|VESSEL\s*(?:NAME|\/\s*VOY)?|NAMA\s+KAPAL|SARANA\s+PENGANGKUT|船名|本船名|선박명)\b/iu', $cur)) {
                    for ($j = $i + 1; $j <= min($i + 3, $cnt - 1); $j++) {
                        $nextRaw = trim((string) preg_replace('/\s*\([A-Z]?\d{1,2}[A-Z]?\)\s*.*$/i', '', $lines[$j]));
                        $nextClean = $stripWatermarkAndBoxPrefix($nextRaw);
                        if ($nextClean === '' || $isNoiseOrClause($nextClean)) {
                            continue;
                        }
                        if (preg_match('/^(?:M\.?\s*V\.?\s+|K\.?\s*M\.?\s+)?[A-Z][A-Z0-9\s\.\-]{2,35}\s+(?:V\.?\d+[A-Z0-9\-]*|\d{3,5}[-\/]?[A-Z0-9]{1,5})$/i', $nextClean)) {
                            $line = $nextClean;
                            $stripVesselPrefixOnLine = true;
                            break 2;
                        }
                    }
                }
            }
        }

        // 2. Pola "M.V. EVER BEFIT 1219-083A ..." (sering ada di B/L Attachment atau LADEN ON BOARD)
        if (!$line && preg_match('/\b(?:M\.?\s*V\.?|K\.?\s*M\.?|M\.?\s*T\.?|S\.?\s*S\.?)\s+([A-Z][A-Z0-9\s\.\-]{3,42}?)(?=\s+(?:B\/L|VOY(?:AGE)?\.?\s*NO|PAGE|ATTACHED|COPY|NON[\-\s]*NEGOTIABLE)\b|\r|\n|$)/mi', $text, $matches)) {
            $candMv = $stripWatermarkAndBoxPrefix($matches[1]);
            if (!$isNoiseOrClause($candMv)) {
                $line = $candMv;
                $stripVesselPrefixOnLine = true;
            }
        }

        // 3. Pola Carrier ternama + Voyage
        if (!$line && preg_match('/\b((?:EVER|MAERSK|COSCO|WAN\s+HAI|SITC|CMA|MSC|OOCL|ONE|YANG\s+MING|HYUNDAI|HMM|HAPAG|ZIM|KMTC|PIL|SINOKOR|SAMUDERA|MERATUS|TANTO|SPIL|RCL|HEUNG[\-\s]?A)\s+[A-Z]{2,20}\s+(?:V\.?)?[0-9]{2,5}[-\/]?[A-Z0-9]*)\b/i', $text, $matches)) {
            $line = trim($matches[1]);
        }

        // 4. Pola generik baris B/L "<NAMA KAPAL> <VOYAGE>" (tanpa hardcoded nama pelayaran, opsional diikuti pelabuhan di sebelah kanan)
        if (!$line) {
            foreach (preg_split('/\r?\n/', $text) ?: [] as $rawVLine) {
                $cleanedLine = $stripWatermarkAndBoxPrefix($rawVLine);
                $cleanedLine = trim((string) preg_replace('/\s+(?:B\/L\s*NO\.?|PAGE\s*\d+|ATTACHED).*$/i', '', $cleanedLine));
                // Buang nama pelabuhan/negara yang menempel di sisi kanan kolom PDF (misal "EVER BEFIT 1219-083A NANSHA,CHINA")
                $cleanedLine = trim((string) preg_replace('/\s+[A-Z]{4,}(?:[\s,]+[A-Z]{4,})+$/i', '', $cleanedLine));
                $cleanedLine = trim((string) preg_replace('/\s+[A-Z]{4,},[A-Z]{3,}$/i', '', $cleanedLine));
                if (preg_match('/^(?:M\.?\s*V\.?\s+|K\.?\s*M\.?\s+)?([A-Z][A-Z0-9\s\.\-]{3,30}?)\s+(V\.?\d+[A-Z0-9\-]*|\d{3,5}[-\/][A-Z0-9]{1,5}|\d{3,4}[ENSW])$/', $cleanedLine, $gv)) {
                    $candShip = trim($gv[1]);
                    if (!$isNoiseOrClause($candShip) && !preg_match('/^(?:NO|TAX|KODE|ROOM|GRAHA|JL|JALAN|STREET|FLOOR|BLOCK|FORM|PAGE|PT|CV|CONTAINER|SEAL|BL|INV|AC|EGSU|EGLV|DATE|NOV|DEC|JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT)\b/i', $candShip) && !preg_match('/\d{4,}/', $candShip)) {
                        $line = $cleanedLine;
                        $stripVesselPrefixOnLine = true;
                        break;
                    }
                }
            }
        }

        if ($line) {
            if ($stripVesselPrefixOnLine) {
                $line = trim((string) preg_replace('/^(?:M\.?\s*V\.?|K\.?\s*M\.?|M\.?\s*T\.?|S\.?\s*S\.?)\s+/i', '', $line));
            }
            $line = trim((string) preg_replace('/\s+(?:B\/L\s*NO\.?|PAGE|ATTACHED).*$/i', '', $line));
            $line = trim((string) preg_replace('/\s+[A-Z]{4,},[A-Z]{3,}$/i', '', $line));
            $line = trim((string) preg_replace('/(\s+(?:V\.?[0-9A-Z\-]+|\d{3,5}[-\/]?[A-Z0-9]{1,5}))\s+(?:NANSHA|GUANGZHOU|SHANGHAI|NINGBO|QINGDAO|SHENZHEN|YANTIAN|SHEKOU|XIAMEN|JAKARTA|SURABAYA|SINGAPORE|TOKYO|BUSAN|HONG\s+KONG)(?:[,\.\s]+[A-Z]+)*$/i', '$1', $line));

            if (preg_match('/^(.+?)\s+(?:\/?\s*(?:VOY(?:AGE)?\.?\s*(?:NO\.?)?|航次|항차|FAHRT)[\s:：#\-]*)(.+)$/iu', $line, $vm)) {
                return [
                    'name' => trim($vm[1]),
                    'voyage' => trim($vm[2]),
                ];
            }
            if (preg_match('/^(.+?)\s+(V\.?[0-9A-Z\-]+|\d{3,5}[-\/]?[A-Z0-9]{1,5})$/i', $line, $vm)) {
                return [
                    'name' => trim($vm[1]),
                    'voyage' => trim($vm[2]),
                ];
            }
            $voyage = null;
            if (preg_match('/\b(?:VOYAGE\s*(?:NO\.?)?|VOY\.?\s*NO\.?|NO\.?\s*VOYAGE|PERJALANAN|航次|항차|FAHRT)[\s:：#\-]+([A-Z0-9\-\/\.]{2,20})/iu', $text, $voyM)) {
                $candVoy = trim($voyM[1]);
                if (preg_match('/\d/', $candVoy) && !preg_match('/^(?:NO|PORT|LOADING|PRE|OCEAN|CARRIAGE|\(\d+\))$/i', $candVoy)) {
                    $voyage = $candVoy;
                }
            }
            return [
                'name' => $line,
                'voyage' => $voyage,
            ];
        }

        return [
            'name' => null,
            'voyage' => null,
        ];
    }

    /**
     * Deteksi Kode Negara Bendera Kapal / Sarana Pengangkut (2 huruf ISO) hanya bila tertera eksplisit di dokumen.
     */
    protected function detectVesselFlag(string $text, ?ShippingVendor $vendor = null, ?string $vesselName = null, array $ports = [], bool $isExport = false): ?string
    {
        $negaraOpts = CeisaReference::options('negara');
        $isValidNegara = static fn (?string $iso): bool => $iso !== null && $iso !== '' && (empty($negaraOpts) || isset($negaraOpts[strtoupper($iso)]));

        if (preg_match('/\b(?:FLAG(?:\s+OF\s+(?:VESSEL|SHIP|REGISTRY))?|VESSEL\s+FLAG|SHIP\s+FLAG|NATIONALITY\s+OF\s+SHIP|PORT\s+OF\s+REGISTRY|BENDERA(?:\s+KAPAL)?|船籍|国籍|선적국)\s*[:：#\-\s]+([A-Za-z\p{L}\s\.]{2,40})/iu', $text, $fm)) {
            $resolved = $this->resolveCountryFromText($fm[1]);
            if ($isValidNegara($resolved)) {
                return strtoupper((string) $resolved);
            }
        }

        if (preg_match('/\b(?:FLYING\s+THE|UNDER\s+THE|VESSEL\s+REGISTERED\s+IN)\s+([A-Z\s\.]{2,35}?)(?:\s+FLAG|\b)/iu', $text, $fm)) {
            $resolved = $this->resolveCountryFromText($fm[1]);
            if ($isValidNegara($resolved)) {
                return strtoupper((string) $resolved);
            }
        }

        // Tangkap kode bendera dalam tanda kurung tepat di samping nama kapal (contoh: "MV EVER BEFIT (SG)" atau "EVER BEFIT [PA]")
        if ($vesselName) {
            if (preg_match('/[\(\[]([A-Z]{2})[\)\]]/', $vesselName, $vInlineM)) {
                $candIso = strtoupper($vInlineM[1]);
                if ($isValidNegara($candIso)) {
                    return $candIso;
                }
            }
            $baseVessel = trim((string) preg_replace('/[\(\[][^)\]]*[\)\]]/', '', $vesselName));
            $vEsc = preg_quote($baseVessel, '/');
            if ($vEsc !== '' && preg_match('/\b' . $vEsc . '\s*(?:[0-9A-Z\-\/]+\s*)?[\(\[]([A-Z]{2})[\)\]]/i', $text, $vm)) {
                $candIso = strtoupper($vm[1]);
                if ($isValidNegara($candIso)) {
                    return $candIso;
                }
            }
        }

        return null;
    }

    /**
     * Peta kota/pelabuhan utama dunia (EN, ID, ZH, JA, KO, EU, US, ASEAN) ke UN/LOCODE 5-karakter standar CEISA.
     *
     * @return array<string, string>
     */
    protected function getMajorPortKeywordMap(): array
    {
        $pelabuhanOpts = CeisaReference::options('pelabuhan');
        $nanshaCode = isset($pelabuhanOpts['CNNSA']) && !isset($pelabuhanOpts['CNNSH']) ? 'CNNSA' : 'CNNSH';

        return [
            'NANSHA' => $nanshaCode,
            '南沙' => $nanshaCode,
            'GUANGZHOU' => 'CNCAN',
            '广州' => 'CNCAN',
            'HUANGPU' => 'CNCAN',
            'YANTIAN' => 'CNYTN',
            '盐田' => 'CNYTN',
            'SHEKOU' => isset($pelabuhanOpts['CNSHK']) ? 'CNSHK' : 'CNSZX',
            '蛇口' => isset($pelabuhanOpts['CNSHK']) ? 'CNSHK' : 'CNSZX',
            'SHENZHEN' => isset($pelabuhanOpts['CNSZX']) ? 'CNSZX' : 'CNYTN',
            '深圳' => isset($pelabuhanOpts['CNSZX']) ? 'CNSZX' : 'CNYTN',
            'SHANGHAI' => 'CNSHA',
            '上海' => 'CNSHA',
            'NINGBO' => 'CNNGB',
            '宁波' => 'CNNGB',
            'QINGDAO' => 'CNTAO',
            '青岛' => 'CNTAO',
            'XIAMEN' => 'CNXMN',
            '厦门' => 'CNXMN',
            'TIANJIN' => 'CNTXG',
            'XINGANG' => 'CNTXG',
            '天津' => 'CNTXG',
            'DALIAN' => isset($pelabuhanOpts['CNDLC']) ? 'CNDLC' : 'CNTXG',
            'HONG KONG' => 'HKHKG',
            'HONGKONG' => 'HKHKG',
            '香港' => 'HKHKG',
            'SINGAPORE' => 'SGSIN',
            '新加坡' => 'SGSIN',
            'JURONG' => isset($pelabuhanOpts['SGJUR']) ? 'SGJUR' : 'SGSIN',
            'PORT KLANG' => 'MYPKG',
            'PELABUHAN KLANG' => 'MYPKG',
            'TANJUNG PELEPAS' => 'MYTPP',
            'BUSAN' => 'KRPUS',
            'PUSAN' => 'KRPUS',
            '부산' => 'KRPUS',
            'INCHEON' => isset($pelabuhanOpts['KRINC']) ? 'KRINC' : 'KRPUS',
            '인천' => isset($pelabuhanOpts['KRINC']) ? 'KRINC' : 'KRPUS',
            'TOKYO' => 'JPTYO',
            '東京' => 'JPTYO',
            'YOKOHAMA' => 'JPYOK',
            '横浜' => 'JPYOK',
            'OSAKA' => 'JPOSA',
            '大阪' => 'JPOSA',
            'KOBE' => isset($pelabuhanOpts['JPKOB']) ? 'JPKOB' : 'JPUKB',
            '神戸' => isset($pelabuhanOpts['JPKOB']) ? 'JPKOB' : 'JPUKB',
            'NAGOYA' => isset($pelabuhanOpts['JPNGO']) ? 'JPNGO' : 'JPYOK',
            'KAOHSIUNG' => 'TWKHH',
            '高雄' => 'TWKHH',
            'KEELUNG' => isset($pelabuhanOpts['TWKEL']) ? 'TWKEL' : 'TWKHH',
            'TAICHUNG' => isset($pelabuhanOpts['TWTXG']) ? 'TWTXG' : 'TWKHH',
            'HO CHI MINH' => 'VNSGN',
            'CAT LAI' => 'VNSGN',
            'HAIPHONG' => isset($pelabuhanOpts['VNHPH']) ? 'VNHPH' : 'VNSGN',
            'LAEM CHABANG' => 'THLCH',
            'BANGKOK' => 'THBKK',
            'NHAVA SHEVA' => 'INNSA',
            'JNPT' => 'INNSA',
            'MUMBAI' => 'INNSA',
            'JEBEL ALI' => 'AEJEA',
            'DUBAI' => 'AEJEA',
            'ROTTERDAM' => 'NLRTM',
            'HAMBURG' => 'DEHAM',
            'ANTWERP' => 'BEANR',
            'FELIXSTOWE' => 'GBFXT',
            'LOS ANGELES' => 'USLAX',
            'LONG BEACH' => 'USLGB',
            'NEW YORK' => 'USNYC',
            'SYDNEY' => 'AUSYD',
            'MELBOURNE' => 'AUMEL',
            'TANJUNG PRIOK' => 'IDTPP',
            'JAKARTA' => 'IDTPP',
            'SOEKARNO-HATTA' => 'IDCGK',
            'TANJUNG PERAK' => 'IDSUB',
            'SURABAYA' => 'IDSUB',
            'TANJUNG EMAS' => 'IDSRG',
            'SEMARANG' => 'IDSRG',
            'BELAWAN' => 'IDBLW',
            'MEDAN' => 'IDBLW',
            'BATU AMPAR' => 'IDBTH',
            'BATAM' => 'IDBTH',
            'MAKASSAR' => 'IDMAK',
            'PANJANG' => 'IDPNJ',
            'BALIKPAPAN' => 'IDBPN',
            'BITUNG' => 'IDBIT',
        ];
    }

    /**
     * Resolusi pelabuhan ke UN/LOCODE 5-karakter standar CEISA dari tabel CeisaReference 'pelabuhan'.
     * Jika pelabuhan dari PDF belum ada di sistem, otomatis dibuatkan & disimpan ke CeisaReference.
     *
     * @return array{code:?string,name:?string}
     */
    protected function resolvePortFromReference(?string $rawText, ?bool $isLocalHint = null): array
    {
        $clean = trim((string) $rawText);
        if ($clean === '') {
            return ['code' => null, 'name' => null];
        }

        // Bersihkan prefiks nomor kotak B/L & label noise (mis. "(15) PORT OF LOADING: QINZHOU, CHINA")
        $clean = trim((string) preg_replace('/^(?:\(\d+\)\s*)+/', '', $clean));
        $clean = trim((string) preg_replace('/^(?:PORT\s+OF\s+(?:LOADING|DISCHARGE)|FINAL\s+DESTINATION|PLACE\s+OF\s+DELIVERY|PELABUHAN\s+(?:MUAT|BONGKAR|TUJUAN))[\s:：#\-]*/iu', '', $clean));
        $clean = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE|CY\/CY|FCL\/FCL|LCL\/LCL)\b/i', '', $clean));
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean), " \t\n\r\0\x0B,;:-");

        if ($clean === '') {
            return ['code' => null, 'name' => null];
        }

        $pelabuhanOpts = CeisaReference::options('pelabuhan');
        $upper = strtoupper($clean);

        $formatDisplayName = function (string $txt): string {
            $t = trim((string) preg_replace('/\s+/', ' ', $txt));
            $t = str_replace(',', ', ', $t);
            $t = trim((string) preg_replace('/\s*,\s*/', ', ', $t));
            return mb_convert_case(mb_strtolower($t, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        };

        $nonPortFiveLetterWords = [
            'CHINA', 'JAPAN', 'KOREA', 'INDIA', 'ITALY', 'SPAIN', 'QATAR', 'CHILE', 'EGYPT',
            'CARGO', 'TOTAL', 'PLACE', 'PORTS', 'GOODS', 'TRADE', 'OCEAN', 'LINES', 'TERMS',
            'ORDER', 'FINAL', 'BOARD', 'GROSS', 'WORLD', 'NORTH', 'SOUTH', 'SHANG', 'FIRST',
            'OTHER', 'SHALL', 'UNDER', 'LOCAL', 'WATER', 'STATE', 'TRANS', 'VESEL', 'EMPTY',
        ];

        // 1. Cek apakah ada UN/LOCODE 5 karakter yang SUDAH dikenal di database CeisaReference (misal CNCAN, IDTPP, CNFOC)
        if (preg_match_all('/\b([A-Z]{5})\b/', $upper, $codeMatches)) {
            foreach ($codeMatches[1] as $candCode) {
                if (isset($pelabuhanOpts[$candCode])) {
                    return ['code' => $candCode, 'name' => $pelabuhanOpts[$candCode]];
                }
            }
        }

        // 2. Prioritaskan pelabuhan laut Jakarta Tanjung Priok ('IDTPP') dibanding 'IDJKT' saat menyebut 'JAKARTA'
        if (str_contains($upper, 'JAKARTA') && !str_contains($upper, 'CGK') && !str_contains($upper, 'SOEKARNO')) {
            $name = $pelabuhanOpts['IDTPP'] ?? 'Tanjung Priok, Jakarta';
            CeisaReference::ensureExists('pelabuhan', 'IDTPP', $name);
            return ['code' => 'IDTPP', 'name' => $name];
        }

        // 3. Peta keyword pelabuhan global utama (tambahkan ke DB bila kode belum ada di ceisa_references)
        foreach ($this->getMajorPortKeywordMap() as $kw => $portCode) {
            if (str_contains($upper, $kw)) {
                $name = $pelabuhanOpts[$portCode] ?? $formatDisplayName($clean);
                CeisaReference::ensureExists('pelabuhan', $portCode, $name);
                return ['code' => $portCode, 'name' => $name];
            }
        }

        foreach ($pelabuhanOpts as $code => $portLabel) {
            $cleanLabel = strtoupper(preg_replace('/\s*\(.*?\)\s*/', '', (string) $portLabel));
            $parts = preg_split('/[,\/\-]+/', $cleanLabel) ?: [];
            foreach ($parts as $part) {
                $token = trim($part);
                if (strlen($token) >= 4 && !in_array($token, ['CHINA', 'JAPAN', 'INDONESIA', 'SINGAPORE', 'MALAYSIA', 'USA', 'THAILAND', 'VIETNAM', 'INDIA', 'PORT', 'CODE ALT'], true)) {
                    if (str_contains($upper, $token)) {
                        return ['code' => $code, 'name' => $portLabel];
                    }
                }
            }
        }

        // 4. Jika label eksplisit masih diawali UN/LOCODE 5 karakter baru (tidak diikuti koma nama negara seperti "TOKYO, JAPAN" / bukan kata alamat)
        $isAddressOrEntityNoise = (bool) preg_match('/\b(?:BUILDING|FLOOR|FLOORS|PLAZA|TOWER|JALAN|JL|STREET|ST|ROAD|RD|AVENUE|AVE|SUITE|ROOM|OFFICE|AGENCY|LIMITED|LTD|CORP|INC|COMPANY|PT|CV|NPWP|TEL|FAX|EMAIL|WWW|HTTP|BANK|BRANCH)\b/i', $upper);
        if (
            !$isAddressOrEntityNoise
            && preg_match('/^\s*([A-Z]{2}[A-Z0-9]{3})(?:\s+(?:[A-Z]|$)|$)/', $upper, $m)
            && !in_array($m[1], $nonPortFiveLetterWords, true)
            && !str_contains($upper, $m[1] . ',')
        ) {
            $prefix2 = substr($m[1], 0, 2);
            $negaraOpts = CeisaReference::options('negara');
            if (preg_match('/\d/', $m[1]) || isset($negaraOpts[$prefix2])) {
                $display = $formatDisplayName($clean);
                CeisaReference::ensureExists('pelabuhan', $m[1], $display);
                return ['code' => $m[1], 'name' => $display];
            }
        }

        // 5. Pelabuhan baru dari PDF yang belum terdaftar di database maupun kamus -> buat kode UN/LOCODE deterministik & daftarkan otomatis
        if (
            !$isAddressOrEntityNoise
            && strlen($clean) <= 75
            && preg_match('/[A-Z]{3,}/', $upper)
            && !preg_match('/[A-Z]{3}[UJZ]\s*\d{6}/', $upper)
            && !preg_match('/\b(?:TO\s+ORDER|AS\s+ARRANGED|SAME\s+AS|CONSIGNEE|SHIPPER|NOTIFY|UNKNOWN|TBN|NONE|VESSEL|VOYAGE|BILL\s+OF\s+LADING|PREPAID|COLLECT|FREIGHT|WEIGHT|MEASUREMENT|PACKAGES|CONTAINER|SEAL|MARKS|DESCRIPTION|JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC|KG|KGS|MT|USD|CNY|RMB|CBM|FOB|CIF|CFR)\b/i', $upper)
            && !preg_match('/^\d+/', $upper)
        ) {
            $countryIso = $this->resolveCountryFromText($clean);
            if ($countryIso === null && $isLocalHint === true) {
                $countryIso = 'ID';
            }
            $prefix = ($countryIso && preg_match('/^[A-Z]{2}$/', $countryIso)) ? $countryIso : 'ZZ';

            $cityPart = preg_split('/[,\/\(\)]+/', $upper)[0] ?? $upper;
            $cityPart = trim((string) preg_replace('/\b(?:PORT|SEAPORT|HARBOUR|HARBOR|AIRPORT|TERMINAL|PT|CITY|PELABUHAN|BANDARA)\b/i', '', $cityPart));
            $cityLetters = preg_replace('/[^A-Z]/', '', $cityPart) ?? '';
            if (strlen($cityLetters) >= 3) {
                $consonants = preg_replace('/[AEIOU]/', '', substr($cityLetters, 1)) ?? '';
                $city3 = strtoupper(substr($cityLetters[0] . $consonants . substr($cityLetters, 1), 0, 3));
                $candCode = $prefix . str_pad($city3, 3, 'X');
                if (isset($pelabuhanOpts[$candCode])) {
                    $alt3 = strtoupper(substr($cityLetters, 0, 3));
                    $candAlt = $prefix . str_pad($alt3, 3, 'X');
                    if (!isset($pelabuhanOpts[$candAlt])) {
                        $candCode = $candAlt;
                    } else {
                        for ($ch = ord('A'); $ch <= ord('Z'); $ch++) {
                            $try = $prefix . substr($city3, 0, 2) . chr($ch);
                            if (!isset($pelabuhanOpts[$try])) {
                                $candCode = $try;
                                break;
                            }
                        }
                    }
                }
                $display = $formatDisplayName($clean);
                CeisaReference::ensureExists('pelabuhan', $candCode, $display);
                return ['code' => $candCode, 'name' => $display];
            }
        }

        return ['code' => null, 'name' => $clean];
    }

    /**
     * Pemetaan dinamis Pelabuhan Indonesia ke Kantor Pabean DJBC 6-digit dari CeisaReference.
     */
    protected function resolveKantorByPort(?string $portCode): ?string
    {
        $port = strtoupper(trim((string) $portCode));
        if ($port === '' || !str_starts_with($port, 'ID')) {
            return null;
        }

        $kantorOpts = CeisaReference::options('kantor_pabean');
        $pelabuhanOpts = CeisaReference::options('pelabuhan');
        $portLabel = strtoupper((string) ($pelabuhanOpts[$port] ?? ''));

        $cityHints = [
            'IDTPP' => ['TANJUNG PRIOK', '040300'],
            'IDJKT' => ['TANJUNG PRIOK', '040300'],
            'IDCGK' => ['SOEKARNO-HATTA', '010700'],
            'IDSUB' => ['TANJUNG PERAK', '050100'],
            'IDSRG' => ['TANJUNG EMAS', '060100'],
            'IDTES' => ['TANJUNG EMAS', '060100'],
            'IDBLW' => ['BELAWAN', '020100'],
            'IDBTH' => ['BATAM', '020400'],
            'IDBPD' => ['BATAM', '020400'],
            'IDSAM' => ['SAMARINDA', '090300'],
            'IDBPN' => ['BALIKPAPAN', '090200'],
            'IDBDJ' => ['BANJARMASIN', '090100'],
            'IDMAK' => ['MAKASSAR', '100100'],
            'IDDPS' => ['NGURAH RAI', '070100'],
            'IDBEN' => ['NGURAH RAI', '070100'],
            'IDPNK' => ['PONTIANAK', '080100'],
            'IDPLM' => ['PALEMBANG', '030200'],
            'IDPNJ' => ['BANDAR LAMPUNG', '030300'],
            'IDDUM' => ['DUMAI', '020700'],
            'IDBIT' => ['BITUNG', '110100'],
        ];

        $hint = $cityHints[$port] ?? null;
        if ($hint) {
            if (!empty($kantorOpts)) {
                foreach ($kantorOpts as $kCode => $kName) {
                    if (str_contains(strtoupper((string) $kName), $hint[0])) {
                        return $kCode;
                    }
                }
            }
            return $hint[1];
        }

        if ($portLabel !== '' && !empty($kantorOpts)) {
            $cityToken = trim((string) strtok($portLabel, ','));
            if (strlen($cityToken) >= 4) {
                foreach ($kantorOpts as $kCode => $kName) {
                    if (str_contains(strtoupper((string) $kName), $cityToken)) {
                        return $kCode;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Deteksi Pelabuhan Muat, Bongkar, & Kantor Pabean standar UN/LOCODE CEISA.
     */
    protected function detectPorts(string $text, bool $isExport): array
    {
        $pol = null;
        $polCode = null;
        $pod = null;
        $podCode = null;
        $delivery = null;

        $isBoxNoise = fn (string $v): bool => (bool) preg_match(
            '/^(?:\(\d+\)|ONWARD\s+INLAND|PLACE\s+OF\s+DELIVERY|FINAL\s+DESTINATION|PRE\-?CARRIAGE|EXPORT\s+REFERENCES|FREIGHT\s*&?\s*CHARGES|PORT\s+OF\s+|MERCHANTS?\s+ENTIRELY|COPY|NON[\-\s]*NEGOTIABLE|MEGA\s+PLAZA|SHIPPING\s+AGENCY|BUILDING|JL\.?\s)/i',
            trim($v)
        );

        // Gunakan \bPOL\b / \bPOD\b agar tidak salah menangkap kata seperti POLICY / TRIPOD, dan periksa semua kemunculan
        if (preg_match_all('/(?:PORT\s+OF\s+LOADING|\bPOL\b|AIRPORT\s+OF\s+DEPARTURE|PELABUHAN\s+MUAT|PORT\s+D\'EMBARQUEMENT|PUERTO\s+DE\s+CARGA|VERLADEHAFEN|装运港|装货港|起运港|積出港|선적항)[ \t:：#\-]+([^\r\n]+)/iu', $text, $polMatches)) {
            foreach ($polMatches[1] as $rawCand) {
                $rawPol = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE)\b/i', '', $rawCand));
                if ($rawPol === '' || $isBoxNoise($rawPol)) {
                    continue;
                }
                $resolved = $this->resolvePortFromReference($rawPol, $isExport);
                if ($resolved['code']) {
                    $polCode = $resolved['code'];
                    $pol = $polCode;
                    break;
                } elseif (!$pol) {
                    $pol = Str::limit($rawPol, 50, '');
                }
            }
        }

        if (preg_match_all('/(?:PORT\s+OF\s+DISCHARGE|\bPOD\b|AIRPORT\s+OF\s+DESTINATION|FINAL\s+DESTINATION|PELABUHAN\s+(?:BONGKAR|TUJUAN)|PORT\s+DE\s+DÉCHARGEMENT|PUERTO\s+DE\s+DESCARGA|LÖSCHHAFEN|卸货港|目的港|到着港|揚地|양하항|도착항)[ \t:：#\-]+([^\r\n]+)/iu', $text, $podMatches)) {
            foreach ($podMatches[1] as $rawCand) {
                $rawPod = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE)\b/i', '', $rawCand));
                if ($rawPod === '' || $isBoxNoise($rawPod)) {
                    continue;
                }
                $resolved = $this->resolvePortFromReference($rawPod, !$isExport);
                if ($resolved['code']) {
                    $podCode = $resolved['code'];
                    $pod = $podCode;
                    break;
                } elseif (!$pod) {
                    $pod = Str::limit($rawPod, 50, '');
                }
            }
        }

        // Lookahead 1-2 baris di bawah label B/L box "(15) Port of Loading" atau "(16)/(17) Port of Discharge"
        if (!$polCode || !$podCode) {
            $lines = preg_split('/\r?\n/', $text) ?: [];
            $cnt = count($lines);
            for ($i = 0; $i < $cnt; $i++) {
                $cur = trim($lines[$i]);
                if (!$polCode && preg_match('/^(?:\(\d+\)\s*)?(?:PORT\s+OF\s+LOADING|PELABUHAN\s+MUAT|装运港|起运港|선적항)\b/iu', $cur)) {
                    for ($j = $i + 1; $j <= min($i + 2, $cnt - 1); $j++) {
                        $candLine = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE)\b/i', '', $lines[$j]));
                        if ($candLine === '' || $isBoxNoise($candLine)) {
                            continue;
                        }
                        $resolved = $this->resolvePortFromReference($candLine, $isExport);
                        if ($resolved['code']) {
                            $polCode = $resolved['code'];
                            $pol = $polCode;
                            break;
                        }
                    }
                }
                if (!$podCode && preg_match('/^(?:\(\d+\)\s*)?(?:PORT\s+OF\s+DISCHARGE|PELABUHAN\s+(?:BONGKAR|TUJUAN)|卸货港|目的港|양하항)\b/iu', $cur)) {
                    for ($j = $i + 1; $j <= min($i + 2, $cnt - 1); $j++) {
                        $candLine = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE)\b/i', '', $lines[$j]));
                        if ($candLine === '' || $isBoxNoise($candLine)) {
                            continue;
                        }
                        $resolved = $this->resolvePortFromReference($candLine, !$isExport);
                        if ($resolved['code']) {
                            $podCode = $resolved['code'];
                            $pod = $podCode;
                            break;
                        }
                    }
                }
            }
        }

        if (preg_match('/(?:PLACE\s+OF\s+DELIVERY|DELIVERY\s+PLACE|TEMPAT\s+PENYERAHAN|交货地|受渡地|인도지)[ \t:：#\-]+([^\r\n]+)/iu', $text, $m)) {
            $rawDel = trim($m[1]);
            if (!$isBoxNoise($rawDel)) {
                $delivery = Str::limit($rawDel, 100, '');
            }
        }

        // Cek pola rute eksplisit (misal Form E Box 3: "FROM NANSHA, CHINA TO JAKARTA, INDONESIA")
        if ((!$polCode || !$podCode) && preg_match('/\bFROM\s+([A-Z\s,\-\.]{3,45}?)\s+TO\s+([A-Z\s,\-\.]{3,45}?)(?:\s+BY\s+(?:SEA|AIR|VESSEL|TRUCK)|\r|\n|$)/i', $text, $routeM)) {
            if (!$polCode) {
                $rPol = $this->resolvePortFromReference($routeM[1], $isExport);
                if ($rPol['code']) {
                    $polCode = $rPol['code'];
                    $pol = $polCode;
                }
            }
            if (!$podCode) {
                $rPod = $this->resolvePortFromReference($routeM[2], !$isExport);
                if ($rPod['code']) {
                    $podCode = $rPod['code'];
                    $pod = $podCode;
                }
            }
        }

        // Jika header tidak menyebut POL/POD secara eksplisit, cocokkan dari kamus pelabuhan utama & CeisaReference (bersihkan baris Prepaid/Issue/Office agar tidak bocor)
        if (!$polCode || !$podCode) {
            $cleanedForPort = (string) preg_replace([
                '/(?:OCEAN\s+)?FREIGHT\s+PREPAID\s+AT[^\r\n]*/iu',
                '/\(\d+\)\s*PREPAID\s+AT\s*[\r\n]+[^\r\n]*/iu',
                '/PREPAID\s+AT[\s:]+[^\r\n]*/iu',
                '/PLACE\s+OF\s+B\(?S?\)?\/L\s+ISSUE[^\r\n]*/iu',
                '/SHIPPING\s+AGENCY[^\r\n]*/iu',
                '/MEGA\s+PLAZA\s+BUILDING[^\r\n]*/iu',
            ], ' ', $text);
            $upper = mb_strtoupper($cleanedForPort, 'UTF-8');
            foreach ($this->getMajorPortKeywordMap() as $kw => $portCode) {
                if (!str_contains($upper, $kw)) {
                    continue;
                }
                $isIdPort = str_starts_with($portCode, 'ID');
                if ($isExport) {
                    if ($isIdPort && !$polCode) {
                        $polCode = $portCode;
                        $pol = $portCode;
                        CeisaReference::ensureExists('pelabuhan', $portCode, ucwords(strtolower($kw)));
                    } elseif (!$isIdPort && !$podCode) {
                        $podCode = $portCode;
                        $pod = $portCode;
                        CeisaReference::ensureExists('pelabuhan', $portCode, ucwords(strtolower($kw)));
                    }
                } else {
                    if (!$isIdPort && !$polCode) {
                        $polCode = $portCode;
                        $pol = $portCode;
                        CeisaReference::ensureExists('pelabuhan', $portCode, ucwords(strtolower($kw)));
                    } elseif ($isIdPort && !$podCode) {
                        $podCode = $portCode;
                        $pod = $portCode;
                        CeisaReference::ensureExists('pelabuhan', $portCode, ucwords(strtolower($kw)));
                    }
                }
            }

            $pelabuhanOpts = CeisaReference::options('pelabuhan');
            foreach ($pelabuhanOpts as $code => $label) {
                $isIdPort = str_starts_with($code, 'ID');
                $matched = str_contains($upper, $code);
                if (!$matched) {
                    $primaryCity = strtoupper(trim((string) strtok(preg_replace('/\s*\(.*?\)\s*/', '', (string) $label), ',')));
                    if (strlen($primaryCity) >= 5 && str_contains($upper, $primaryCity)) {
                        $matched = true;
                    }
                }
                if (!$matched) {
                    continue;
                }

                if ($isExport) {
                    if ($isIdPort && !$polCode) {
                        $polCode = $code;
                        $pol = $code;
                    } elseif (!$isIdPort && !$podCode) {
                        $podCode = $code;
                        $pod = $code;
                    }
                } else {
                    if (!$isIdPort && !$polCode) {
                        $polCode = $code;
                        $pol = $code;
                    } elseif ($isIdPort && !$podCode) {
                        $podCode = $code;
                        $pod = $code;
                    }
                }
            }
        }

        $localIdPort = $isExport ? $polCode : $podCode;
        $kodeKantor = $this->resolveKantorByPort($localIdPort);

        return [
            'pol' => $pol,
            'pol_code' => $polCode,
            'pod' => $pod,
            'pod_code' => $podCode,
            'kode_kantor' => $kodeKantor,
            'pod_delivery' => $delivery,
        ];
    }

    /**
     * Deteksi Kode Cara Pengangkutan CEISA ('1' Laut, '4' Udara).
     */
    protected function detectTransportMode(string $text, array $fileNames, array $ports, ?string $blNumber): string
    {
        $upper = strtoupper($text . ' ' . implode(' ', $fileNames) . ' ' . ($blNumber ?? ''));
        $airPorts = ['IDCGK', 'IDDPS', 'SOEKARNO-HATTA', 'SOETTA', 'NGURAH RAI'];
        $pol = strtoupper((string) ($ports['pol_code'] ?? $ports['pol'] ?? ''));
        $pod = strtoupper((string) ($ports['pod_code'] ?? $ports['pod'] ?? ''));

        if (
            preg_match('/\b(MAWB|HAWB|AWB|AIR\s+WAYBILL|AIRFREIGHT|FLIGHT\s+NO)\b/i', $upper)
            || in_array($pol, $airPorts, true)
            || in_array($pod, $airPorts, true)
        ) {
            return '4';
        }

        return '1';
    }

    /**
     * Ekstrak detail kontainer terstruktur (nomor, ukuran, jenis, tipe) untuk BC 2.0 & BC 3.0.
     *
     * @param  array<int, string>  $containerNumbers
     * @return array<int, array<string, string>>
     */
    protected function buildContainerDetails(array $containerNumbers, string $text): array
    {
        $upper = strtoupper($text);
        $defaultSize = '40';
        $defaultType = '8'; // HC
        $defaultJenis = preg_match('/\b(?:LCL\/LCL|LCL|CFS\/CFS)\b/', $upper) ? 'L' : 'F';

        if (preg_match('/\b20\s*(?:FT|\'|GP|DC|DV|DRY)\b/', $upper)) {
            $defaultSize = '20';
            $defaultType = '1';
        } elseif (preg_match('/\b45\s*(?:FT|\'|HC|HQ|H)\b/', $upper)) {
            $defaultSize = '45';
            $defaultType = '8';
        } elseif (preg_match('/\b40\s*(?:FT|\'|GP|DC|DV|DRY)\b/', $upper) && !preg_match('/\b40\s*(?:H|HC|HQ|HIGH|HI-CUBE)\b/', $upper)) {
            $defaultSize = '40';
            $defaultType = '1';
        } elseif (preg_match('/\b40\s*(?:RF|RH|REEFER)\b/', $upper)) {
            $defaultSize = '40';
            $defaultType = '4';
        }

        $rows = [];
        foreach (array_values($containerNumbers) as $idx => $num) {
            $size = $defaultSize;
            $type = $defaultType;
            if (preg_match('/' . preg_quote($num, '/') . '[^\r\n]{0,40}?\b(20|40|45)\s*(?:\'?\s*(GP|DC|DV|HC|HQ|H|RF|RH|OT|FR|TK))?\b/i', $upper, $cm)) {
                $size = $cm[1];
                $suf = strtoupper((string) ($cm[2] ?? ''));
                $type = match (true) {
                    in_array($suf, ['H', 'HC', 'HQ'], true) => '8',
                    in_array($suf, ['RF', 'RH'], true) => '4',
                    $suf === 'OT' => '3',
                    $suf === 'FR' => '4',
                    $suf === 'TK' => '5',
                    default => '1',
                };
            }
            $rows[] = [
                'seri' => $idx + 1,
                'nomor' => $num,
                'ukuran' => $size,
                'jenis' => $defaultJenis,
                'tipe' => $type,
            ];
        }

        return $rows;
    }

    /**
     * Normalisasi kode jenis kemasan ke standar CEISA 2-huruf dari CeisaReference 'kemasan'.
     */
    public function normalizeKemasanCode(?string $raw): string
    {
        $val = strtoupper(trim((string) $raw));
        if ($val === '') {
            return 'PK';
        }

        $aliasMap = [
            'CTN' => 'CT',
            'CTNS' => 'CT',
            'CARTON' => 'CT',
            'CARTONS' => 'CT',
            'PKG' => 'PK',
            'PKGS' => 'PK',
            'PACKAGE' => 'PK',
            'PACKAGES' => 'PK',
            'PLT' => 'PX',
            'PALLET' => 'PX',
            'PALLETS' => 'PX',
            'BOX' => 'BX',
            'BOXES' => 'BX',
            'BAG' => 'BG',
            'BAGS' => 'BG',
            'DRUM' => 'DR',
            'DRUMS' => 'DR',
            'CASE' => 'CS',
            'CASES' => 'CS',
            'CRATE' => 'CR',
            'CRATES' => 'CR',
            'ROLL' => 'RL',
            'REEL' => 'RL',
            'PCS' => 'PK',
            'TANK' => 'TK',
            'TANKS' => 'TK',
            'CYLINDER' => 'CY',
            'CYLINDERS' => 'CY',
            'BUNDLE' => 'BE',
            'BUNDLES' => 'BE',
            'BALE' => 'BL',
            'BALES' => 'BL',
            'COIL' => 'CL',
            'COILS' => 'CL',
            'SHEET' => 'ST',
            'SHEETS' => 'ST',
            'SACK' => 'SK',
            'SACKS' => 'SK',
            'PAIL' => 'PL',
            'PAILS' => 'PL',
            'BUCKET' => 'PL',
            'TUBE' => 'TU',
            'TUBES' => 'TU',
            'SKID' => 'SI',
            'BULK' => 'VG',
            'PCE' => 'PK',
            'UNIT' => 'UN',
            'UNITS' => 'UN',
        ];

        $mapped = $aliasMap[$val] ?? $val;
        $code = strlen($mapped) === 2 ? $mapped : substr($mapped, 0, 2);
        if (!preg_match('/^[A-Z0-9]{2}$/', $code)) {
            return 'PK';
        }

        CeisaReference::ensureExists('kemasan', $code);
        return $code;
    }

    /**
     * Deteksi Tanggal Estimasi Kedatangan (ETA) multi-bahasa (EN, ID, ZH, JA, KO, DE, FR, ES).
     */
    protected function detectEtaDate(string $text, ?string $invoiceDate = null): ?Carbon
    {
        $datePattern = '([0-9]{4}[\-\/\.][0-9]{2}[\-\/\.][0-9]{2}|[0-9]{2}[\-\/\.][0-9]{2}[\-\/\.][0-9]{4}|[0-9]{1,2}[\s\-\.]+[A-Za-z]{3,9}[\s,]+[0-9]{4}|[A-Za-z]{3,9}[\s\.]+[0-9]{1,2}[\s,]+[0-9]{4})';
        if (preg_match('/\b(?:ETA|ESTIMATED\s+(?:TIME\s+OF\s+)?ARRIVAL|ARRIVAL\s+DATE|PERKIRAAN\s+TIBA|TANGGAL\s+TIBA|TGL\.?\s*TIBA|预计到港(?:日期)?|到着予定日|입항예정일|도착예정일|ANKUNFTSDATUM|DATE\s+D\'ARRIVÉE|FECHA\s+DE\s+LLEGADA)[\s:：#\-]+' . $datePattern . '/iu', $text, $matches)) {
            $parsed = $this->parseFlexibleDate($matches[1]);
            if ($parsed) {
                try {
                    return Carbon::parse($parsed);
                } catch (\Throwable) {
                }
            }
        }

        return null;
    }

    /**
     * Deteksi Data Kontainer dari Teks dan Nama Berkas (mendukung format ISO 6346 dengan spasi, strip, atau slash ukuran).
     */
    protected function detectContainers(string $text, array $fileNames, ?ShippingVendor $vendor): array
    {
        $allSource = strtoupper($text . ' ' . implode(' ', $fileNames));
        $numbers = [];

        // Prioritaskan ISO 6346 kategori resmi (U=freight container, J=detachable equipment, Z=trailer/chassis)
        // termasuk variasi dengan spasi/strip: EGSU-0469334, EGSU 046933 4, EGSU0469334/40H, EGSU046933440HC
        if (preg_match_all('/(?<![A-Z0-9])([A-Z]{3}[UJZ])[\s\-]?([0-9]{6})[\s\-]?([0-9])(?![0-9])/', $allSource, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $code = $m[1] . $m[2] . $m[3];
                $numbers[$code] = $code;
            }
        }

        if (empty($numbers) && preg_match_all('/(?<![A-Z0-9])([A-Z]{4})[\s\-]?([0-9]{7})(?![0-9])/', $allSource, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $code = $m[1] . $m[2];
                $numbers[$code] = $code;
            }
        }

        // Deteksi & perbaiki typo OCR pada nomor kontainer (mis. 'O'->'0', 'I'/'L'->'1', 'S'->'5', 'B'->'8') hanya bila lulus check digit ISO 6346
        if (preg_match_all('/(?<![A-Z0-9])([A-Z0-9]{3}[UJZ])[\s\-]?([0-9OQDISBZL]{6,7})(?![A-Z0-9])/', $allSource, $ocrContMatches, PREG_SET_ORDER)) {
            foreach ($ocrContMatches as $m) {
                $rawCode = $m[1] . $m[2];
                if (strlen($rawCode) !== 11 || preg_match('/^[A-Z]{4}\d{7}$/', $rawCode)) {
                    continue;
                }
                $prefix4 = strtr(substr($rawCode, 0, 4), ['0' => 'O', '1' => 'I', '5' => 'S', '8' => 'B', '2' => 'Z']);
                $digits7 = strtr(substr($rawCode, 4, 7), ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'B' => '8']);
                $repaired = $prefix4 . $digits7;
                if (preg_match('/^[A-Z]{3}[UJZ]\d{7}$/', $repaired) && $this->isValidIso6346Checksum($repaired)) {
                    $numbers[$repaired] = $repaired;
                }
            }
        }

        $uniqueNumbers = array_values($numbers);
        if (!empty($uniqueNumbers)) {
            return [
                'count' => count($uniqueNumbers),
                'numbers' => implode(', ', $uniqueNumbers),
            ];
        }

        return [
            'count' => 0,
            'numbers' => null,
        ];
    }

    /**
     * Parsing angka terlokalisasi (format US "17,540.000" maupun Eropa/ID "150.980,12" / "15328,00").
     */
    public function parseLocalizedNumber(string $raw): float
    {
        $s = (string) preg_replace('/[^0-9,\.\-]/', '', trim($raw));
        if ($s === '' || $s === '-' || $s === '.' || $s === ',') {
            return 0.0;
        }
        // Format Eropa/ID dengan pemisah ribuan titik & opsional koma desimal: 150.980,12 atau 4.500
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,4})?$/', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
            return (float) $s;
        }
        // Format koma desimal tanpa pemisah ribuan: 285,12 atau 15328,00 atau 67,020
        if (preg_match('/^\d+,\d{1,4}$/', $s)) {
            return (float) str_replace(',', '.', $s);
        }
        // Format US dengan pemisah ribuan koma: 17,540.000 atau 21,570.00
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            return (float) str_replace(',', '', $s);
        }

        return (float) str_replace(',', '', $s);
    }

    /**
     * Deteksi Kemasan, Merek Kemasan (Marks & Numbers), dan Berat (Gross / Netto) multi-bahasa.
     */
    protected function detectPackagingAndWeights(string $text): array
    {
        $kemasan = 0;
        $jenis = null;
        $merk = null;
        $bruto = 0.0;
        $netto = 0.0;

        // Pola tabel ringkasan Packing List 5 kolom: "TOTAL 1167 6648 67,020 15328,00 17540,00" atau "... 15328,00 17540,00TOTAL"
        if (preg_match('/(?:\bTOTAL\s+(\d+)\s+[0-9\.,]+\s+[0-9\.,]+|^\s*(\d+)\s+[0-9\.,]+\s+[0-9\.,]+)\s+([0-9\.,]+)\s+([0-9\.,]+)(?:\s*TOTAL\b|\b)/im', $text, $plTot)) {
            $kemasan = (int) ($plTot[1] !== '' ? $plTot[1] : $plTot[2]);
            $nwCand = $this->parseLocalizedNumber($plTot[3]);
            $gwCand = $this->parseLocalizedNumber($plTot[4]);
            if ($nwCand > 0 && $gwCand >= $nwCand) {
                $netto = $nwCand;
                $bruto = $gwCand;
            }
        }

        if ($kemasan === 0 && preg_match('/Total\s+[\d\.]+\s+(\d+)\s+([0-9\.]+)/i', $text, $totMatch)) {
            $kemasan = (int) $totMatch[1];
            $wtCombined = $totMatch[2];

            if (preg_match('/^(\d{5})(\d{5}\.\d{2})$/', $wtCombined, $wtM)) {
                $netto = (float) $wtM[1];
                $bruto = (float) $wtM[2];
            } elseif (preg_match('/^(\d{4,6})\s+(\d{4,6}\.\d{2})$/', $wtCombined, $wtM)) {
                $netto = (float) $wtM[1];
                $bruto = (float) $wtM[2];
            }
        }

        if (preg_match('/(?:TOTAL\s+(?:NO\.?\s*OF\s*)?(?:PACKAGES|CARTONS|KEMASAN|PALLETS)|NO\.?\s*OF\s+(?:PACKAGES|PKGS)|JUMLAH\s+KEMASAN|PACKAGES|KEMASAN|KOLI|总件数|总箱数|件数|箱数|総梱包数|총포장수|PACKSTÜCKE|COLIS|BULTOS)[ \t:：#\-]+([0-9][0-9,\.]*)(?!\s*KGS?\b)(?:[ \t]+([A-Z]{2,12}|箱|件|包|托))?/iu', $text, $pm)) {
            $candKemasan = (int) round($this->parseLocalizedNumber($pm[1]));
            if ($candKemasan > 0 && $candKemasan <= 500000) {
                $kemasan = $candKemasan;
            }
            if (!empty($pm[2])) {
                $jenis = $this->normalizeKemasanCode($pm[2]);
            }
        } elseif ($kemasan === 0 && preg_match('/\b(\d{1,6})\s*(PACKAGES|CARTONS|CTNS|PKGS|PACKS|PALLETS|BAGS|BOXES|DRUMS|CRATES|ROLLS|REELS|CASES|SACKS|SACK|BALES|BALE|COILS|COIL|SHEETS|SHEET|PAILS|PAIL|BUNDLES|BUNDLE|CYLINDERS|TUBES|SKIDS|KOLI|SAK|PETI|DUS|件|箱|包|托)(?=$|\s|[\p{P}])/iu', $text, $pm)) {
            $candKemasan = (int) $pm[1];
            if ($candKemasan > 0 && $candKemasan <= 500000) {
                $kemasan = $candKemasan;
                $jenis = $this->normalizeKemasanCode($pm[2]);
            }
        }

        // Deteksi Merek / Marks & Numbers (misal: "N/M", "NO MARK", "SHIPPING MARKS: ABC")
        if (preg_match('/(?:SHIPPING\s+MARKS?|MARKS?\s*(?:&|AND)?\s*(?:NUMBERS?|NO\.?S?)|MEREK\s+KEMASAN|MEREK|MERK|唛头|荷印|화인|MARQUES|MARKIERUNG)[\s:：#\-]+([^\r\n]{1,60})/iu', $text, $mkM)) {
            $candMk = trim($mkM[1]);
            if ($candMk !== '' && !preg_match('/^(?:\(\d+\)|QUANTITY|KIND|DESCRIPTION|WEIGHT|CONTAINER)/i', $candMk)) {
                $merk = mb_substr($candMk, 0, 50);
            }
        } elseif (preg_match('/(?:^|\n)\s*(N\/M|NO\s+MARKS?)\s*(?:$|\n)/im', $text, $nmM)) {
            $merk = strtoupper(trim($nmM[1])) === 'NO MARK' ? 'N/M' : strtoupper(trim($nmM[1]));
        }

        if (preg_match('/(?:GROSS\s*WEIGHT|G\.?W\.?|T\.?G\.?W\.?|BERAT\s+KOTOR|BRUTO|毛重|総重量|총중량|BRUTTOGEWICHT|POIDS\s+BRUT|PESO\s+BRUTO)[\s:：#\-]+([0-9][0-9\.,]{0,18})(?!\s*(?:CBM|M3|M³|CU\.?M)\b)/iu', $text, $matches)) {
            $brutoVal = $this->parseLocalizedNumber($matches[1]);
            if ($brutoVal > 0) {
                $bruto = $brutoVal;
            }
        } elseif ($bruto <= 0 && preg_match('/\b([0-9][0-9,\.]{2,15})\s*KGS?\b/i', $text, $matches)) {
            $brutoVal = $this->parseLocalizedNumber($matches[1]);
            if ($brutoVal > 0) {
                $bruto = $brutoVal;
            }
        }

        if (preg_match('/(?:NET\s*WEIGHT|N\.?W\.?|T\.?N\.?W\.?|BERAT\s+BERSIH|NETTO|净重|正味重量|순중량|NETTOGEWICHT|POIDS\s+NET|PESO\s+NETO)[\s:：#\-]+([0-9][0-9\.,]{0,18})/iu', $text, $matches)) {
            $nettoVal = $this->parseLocalizedNumber($matches[1]);
            if ($nettoVal > 0) {
                $netto = $nettoVal;
            }
        }

        return [
            'total_kemasan' => $kemasan,
            'jenis_kemasan' => $jenis ?? 'PK',
            'merk_kemasan' => $merk ?? 'N/M',
            'total_bruto' => $bruto,
            'total_netto' => $netto,
        ];
    }

    public function getKursService(): CeisaKursService
    {
        return $this->kursService;
    }

    /**
     * Deteksi Nilai Komersial, Incoterm, Asuransi, Freight & Valuta dari Dokumen (Invoice / Packing List)
     */
    public function detectCommercialValues(string $text, bool $isExport = false): array
    {
        $currency = null;
        $nonCurrencyWords = [
            'FOB', 'CIF', 'CFR', 'CNF', 'EXW', 'FCA', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP', 'FAS',
            'PCS', 'PCE', 'PKG', 'KGS', 'KGM', 'TNE', 'LTR', 'MTR', 'SET', 'DOZ', 'CTN', 'BOX',
            'BAG', 'PDF', 'QTY', 'TTL', 'TAX', 'VAT', 'INV', 'BLN', 'AWB', 'POD', 'POL', 'ETA',
            'ETD', 'NO', 'SUM', 'NET', 'GRO',
        ];

        if (preg_match('/(?:CURRENCY|VALUTA|MATA\s+UANG|币种|货币|通貨|통화|WÄHRUNG|DEVISE|MONEDA)[\s:：#\.\-]+([A-Z]{3})/iu', $text, $m)) {
            $cand = strtoupper($m[1]);
            if (!in_array($cand, $nonCurrencyWords, true)) {
                $currency = $cand;
            }
        } elseif (preg_match('/\b(?:TOTAL\s*AMOUNT|TOTAL\s*FOB|TOTAL\s*CIF|FOB|CIF)[\s\S]{0,40}?\(([A-Z]{3})\)/i', $text, $m)) {
            $cand = strtoupper($m[1]);
            if (!in_array($cand, $nonCurrencyWords, true)) {
                $currency = $cand;
            }
        } elseif (preg_match('/\(([A-Z]{3})\)\s*(?:FOB|CIF|TOTAL|AMOUNT)/i', $text, $m)) {
            $cand = strtoupper($m[1]);
            if (!in_array($cand, $nonCurrencyWords, true)) {
                $currency = $cand;
            }
        } elseif (preg_match('/(?:TOTAL\s*FOB|TOTAL\s*CIF|TOTAL\s*AMOUNT|INVOICE\s*TOTAL|TOTAL)[\s:#\-]+([A-Z]{3})\b/i', $text, $m)) {
            $cand = strtoupper($m[1]);
            if (!in_array($cand, $nonCurrencyWords, true)) {
                $currency = $cand;
            }
        }

        if (!$currency) {
            if (preg_match('/\b(CNY|RMB|YUAN)\b/i', $text) || str_contains($text, '¥')) {
                $currency = preg_match('/\b(JPY|JAPAN|TOKYO|OSAKA|YEN)\b/i', $text) ? 'JPY' : 'CNY';
            } elseif (preg_match('/\b(EUR|EURO)\b/i', $text) || str_contains($text, '€')) {
                $currency = 'EUR';
            } elseif (preg_match('/\b(SGD|SINGAPORE DOLLAR)\b/i', $text) || str_contains($text, 'S$')) {
                $currency = 'SGD';
            } elseif (preg_match('/\b(JPY|YEN)\b/i', $text)) {
                $currency = 'JPY';
            } elseif (preg_match('/\b(GBP|POUND)\b/i', $text) || str_contains($text, '£')) {
                $currency = 'GBP';
            } elseif (preg_match('/\b(AUD|AUSTRALIAN DOLLAR)\b/i', $text) || str_contains($text, 'A$')) {
                $currency = 'AUD';
            } elseif (preg_match('/\b(MYR|RINGGIT)\b/i', $text)) {
                $currency = 'MYR';
            } elseif (preg_match('/\b(THB|BAHT)\b/i', $text)) {
                $currency = 'THB';
            } elseif (preg_match('/\b(KRW|WON)\b/i', $text)) {
                $currency = 'KRW';
            } elseif (preg_match('/\b(TWD|NTD)\b/i', $text)) {
                $currency = 'TWD';
            } elseif (preg_match('/\b(HKD)\b/i', $text)) {
                $currency = 'HKD';
            } elseif (preg_match('/\b(VND)\b/i', $text)) {
                $currency = 'VND';
            } elseif (preg_match('/\b(IDR|RUPIAH)\b/i', $text) || str_contains($text, 'Rp')) {
                $currency = 'IDR';
            } else {
                $currency = 'USD';
            }
        }
        CeisaReference::ensureExists('valuta', $currency);

        // Deteksi Incoterm dari CeisaReference 'incoterm' + standar perdagangan internasional
        $incoterm = null;
        $incotermOpts = CeisaReference::options('incoterm');
        $allowedIncoterms = array_values(array_unique(array_merge(
            array_keys($incotermOpts),
            ['CIF', 'FOB', 'CFR', 'CNF', 'EXW', 'FCA', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP', 'FAS']
        )));
        if (preg_match('/(?:INCOTERM|TRADE\s+TERM|TERMS\s+OF\s+DELIVERY|TERM|SYARAT\s+PENYERAHAN|贸易术语|贸易条款|価格条件|인코텀즈)[\s:：#\-]+(' . implode('|', $allowedIncoterms) . ')\b/iu', $text, $im)) {
            $incoterm = strtoupper($im[1]);
            CeisaReference::ensureExists('incoterm', $incoterm);
        }

        $totalValue = 0.0;
        $totalFob = 0.0;
        $freight = 0.0;
        $insurance = 0.0;
        $matchedLabelIsFob = false;

        if (preg_match('/(?:TOTAL[ \t]*FOB|FOB[ \t]*VALUE|NILAI\s+FOB)[ \t:：#¥\$\€\£A-Za-z]*?([0-9][0-9\.,]{1,18})/iu', $text, $fobM)) {
            $totalFob = $this->parseLocalizedNumber($fobM[1]);
            $matchedLabelIsFob = true;
            if (!$incoterm) {
                $incoterm = 'FOB';
            }
        }

        if (preg_match('/(?:TOTAL[ \t]*(?:AMOUNT|CIF|VALUE|INVOICE)|INVOICE[ \t]*TOTAL|GRAND[ \t]*TOTAL|NILAI\s+(?:TOTAL|INVOICE|CIF)|HARGA\s+TOTAL|总金额|合计金额|合计|総額|합계|GESAMTBETRAG|MONTANT\s+TOTAL|IMPORTE\s+TOTAL)[ \t:：#¥\$\€\£A-Za-z]*?([0-9][0-9\.,]{1,18})/iu', $text, $totM)) {
            $totalValue = $this->parseLocalizedNumber($totM[1]);
        } elseif ($totalFob > 0) {
            $totalValue = $totalFob;
        } elseif (preg_match('/\bTOTAL\b[^\r\n]{0,40}?(?:¥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR)[ \t]*([0-9][0-9\.,]{1,18})/iu', $text, $totM)) {
            // Pola total tabel Invoice dengan simbol/kode valuta di depan angka: "TOTAL 1167 6.648 ¥ 150.980,12"
            $totalValue = $this->parseLocalizedNumber($totM[1]);
        } elseif (preg_match('/\bTOTAL\b[^\r\n]{0,40}?([0-9][0-9\.,]{1,18})[ \t]*(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR)/iu', $text, $totM)) {
            // Pola total tabel Invoice dengan simbol valuta di belakang angka: "TOTAL 1167 6.648 150.980,12 ¥"
            $totalValue = $this->parseLocalizedNumber($totM[1]);
        } elseif (preg_match_all('/([0-9][0-9\.,]{1,18})[ \t]*(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR)(?=[\s\S]{0,60}?\bTOTAL\b)/iu', $text, $allTotM) && !empty($allTotM[1])) {
            // Pola total PDF Smalot di mana angka total muncul 1-2 baris di atas kata "TOTAL" (ambil yang paling dekat sebelum TOTAL)
            $totalValue = $this->parseLocalizedNumber((string) end($allTotM[1]));
        } elseif (preg_match('/(?<!\w)TOTAL(?!\s*(?:PACKAGES|CARTONS|NET|GROSS|BRUTO|NETTO|WEIGHT|QTY|QUANTITY|KEMASAN|KONTAINER|CONTAINER|NUMBER))[ \t:#¥￥\$\€\£A-Za-z]{0,12}([0-9]{2,}[0-9\.,]*)/iu', $text, $totM)) {
            $totalValue = $this->parseLocalizedNumber($totM[1]);
        }

        if (preg_match('/(?:OCEAN\s*FREIGHT|AIR\s*FREIGHT|FREIGHT|ONGKOS\s+ANGKUT|BIAYA\s+ANGKUT|运费|運賃|운임|FRACHT|FRET|FLETE)[\s:：#Â¥¥\$\€\£A-Za-z]*?([0-9][0-9\.,]{0,18})/iu', $text, $frM)) {
            $freight = $this->parseLocalizedNumber($frM[1]);
        }

        if (preg_match('/(?:MARINE\s*INSURANCE|INSURANCE\s*(?:FEE|COST|AMOUNT|PREMIUM)?|ASURANSI|保险费|保険料|보험료|VERSICHERUNG|ASSURANCE|SEGURO)[\s:：#Â¥¥\$\€\£A-Za-z]*?([0-9][0-9\.,]{0,18})/iu', $text, $insM)) {
            $insurance = $this->parseLocalizedNumber($insM[1]);
        }

        if ($totalFob <= 0 && $totalValue > 0) {
            if ($incoterm === 'FOB' || $matchedLabelIsFob) {
                $totalFob = $totalValue;
            } elseif ($freight > 0 && $totalValue >= ($freight + $insurance)) {
                $totalFob = round($totalValue - $freight - $insurance, 2);
            } else {
                $totalFob = $totalValue;
            }
        }

        if ($totalValue <= 0 && $totalFob > 0) {
            $totalValue = round($totalFob + $freight + $insurance, 2);
        }

        if (!$incoterm) {
            $incoterm = ($freight > 0 && $insurance > 0) ? 'CIF' : ($freight > 0 ? 'CFR' : 'FOB');
        }

        // Dapatkan Kurs Pajak Resmi NDBM dari CeisaKursService
        $kurs = null;
        try {
            $kursInfo = $this->kursService->getActiveKurs($currency);
            $kurs = isset($kursInfo['nilai_kurs']) ? (float) $kursInfo['nilai_kurs'] : null;
        } catch (\Throwable) {
            $kurs = null;
        }
        $kurs = $kurs ?? ($currency === 'IDR' ? 1.0 : 0.0);

        return [
            'currency' => $currency,
            'incoterm' => $incoterm,
            'value' => $totalValue,
            'fob' => $totalFob,
            'freight' => $freight,
            'insurance' => $insurance,
            'kurs' => $kurs,
        ];
    }

    /**
     * Deteksi Rincian Seluruh Item Barang Kargo & Pos Tarif HS Code BTKI 2022
     * Secara default berjalan 100% tanpa AI (rule-based + BTKI database).
     */
    public function detectCargoItems(string $text, string $jenisLayanan, array $packages, array $commercial, ?string $aiModel = null, bool $useAi = false): array
    {
        // 0. Hanya panggil AI Gateway jika user mengaktifkan mode AI secara eksplisit
        if ($useAi) {
            try {
                /** @var \App\Services\Ai\OpenAiCustomsService $aiService */
                $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
                $aiMatch = $aiService->matchPackingList($text, $aiModel, $jenisLayanan);
                if ($aiMatch['success'] && !empty($aiMatch['items'])) {
                    return $aiMatch['items'];
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("AI matchPackingList fallback to rule-based: " . $e->getMessage());
            }
        }

        $rawLines = explode("\n", $text);
        $lines = $this->mergeWrappedItemLines($rawLines);
        $invoiceItems = [];
        $packingItems = [];
        $defaultPpnRate = TaxRule::activeRate('PPN_UMUM', null, 11.0);
        $isExport = ($jenisLayanan === 'EKSPORT_BC30');
        $defaultOriginCountry = $isExport ? 'ID' : strtoupper(trim((string) ($commercial['exporter_country'] ?? '')));
        $defaultPkgCode = $this->normalizeKemasanCode($packages['jenis_kemasan'] ?? 'PK');

        // 1. Ekstraksi Item dari Tabel Commercial Invoice (Mendapatkan Uraian, Qty, Satuan Asli, Harga Satuan, HS Code opsional, dan Total FOB)
        $currToken = '(?:[Â¥¥￥\$\€\£₩元円원]|US\$|S\$|A\$|RM|Rp|\b(?:CNY|RMB|USD|EUR|SGD|JPY|AUD|GBP|MYR|KRW|IDR)\b)';
        $hasInvoicePriceHeader = (bool) preg_match(
            '/(?:UNIT\s*PRICE|TOTAL\s*AMOUNT|HARGA\s*SATUAN|JUMLAH\s*HARGA|单价|單價|金额|總金額|总价|単価|金額|合計金額|단가|금액|EINZELPREIS|GESAMTPREIS|PRIX\s*UNITAIRE|MONTANT|PRECIO\s*UNITARIO|IMPORTE)/iu',
            $text
        );

        $lineCount = count($lines);
        foreach ($lines as $lineIdx => $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            // Abaikan baris ringkasan ocean freight / asuransi / total
            if (preg_match('/\b(OCEAN\s*FREIGHT|AIR\s*FREIGHT|FREIGHT|INSURANCE|TOTAL|SUBTOTAL|AMOUNT\s+DUE|GRAND\s+TOTAL)\b|总计|合計|합계/iu', $trimmed)) {
                continue;
            }

            $hasCurrencyMarker = strpos($trimmed, '¥') !== false
                || strpos($trimmed, '￥') !== false
                || strpos($trimmed, '$') !== false
                || strpos($trimmed, '€') !== false
                || strpos($trimmed, '£') !== false
                || strpos($trimmed, '₩') !== false
                || (bool) preg_match('/\b(CNY|RMB|USD|EUR|SGD|JPY|AUD|GBP|MYR|KRW|IDR|RM)\b|[元円원]/iu', $trimmed);

            // Jika baris memiliki simbol/kode mata uang, atau berada di bawah header harga Invoice (dan bukan baris 3-angka CBM/NW/GW Packing List)
            $isPackingThreeNumericTail = (bool) preg_match('/\s+\d+[,\.]\d{1,3}\s+\d+[,\.]\d{1,3}\s+\d+[,\.]\d{1,3}$/', $trimmed) && !$hasCurrencyMarker;

            if ($hasCurrencyMarker || ($hasInvoicePriceHeader && !$isPackingThreeNumericTail)) {
                // Dukung nomor urut "1 ", "1. ", "1) " serta simbol valuta sebelum/sesudah angka
                $rowRegex = '/^(\d{1,3})[\.\)]?\s+([\p{L}\p{N}].*?)\s+(?:' . $currToken . '\s*)?([0-9][0-9\.,]*)(?:\s*' . $currToken . ')?\s+(?:' . $currToken . '\s*)?([0-9][0-9\.,]*)(?:\s*' . $currToken . ')?$/iu';
                if (preg_match($rowRegex, $trimmed, $outer)) {
                    $no = (int) $outer[1];
                    if ($no >= 1 && $no <= 300) {
                        $content = trim($outer[2]);
                        $numA = $this->parseLocalizedNumber($outer[3]);
                        $numB = $this->parseLocalizedNumber($outer[4]);
                        $trailingCurrencyReversed = (bool) preg_match('/[Â¥¥￥\$\€\£₩元円원]\s*$/u', $trimmed);
                        $unitPrice = $trailingCurrencyReversed ? min($numA, $numB) : $numA;
                        $totalPrice = $trailingCurrencyReversed ? max($numA, $numB) : $numB;
                        $explicitHs = null;

                        if (preg_match('/(?:\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*)?([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $content, $hsM)) {
                            $explicitHs = $hsM[1];
                            $content = trim(str_replace($hsM[0], '', $content));
                        } elseif (preg_match('/\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*([0-9Oo]{4})[\.\s]+([0-9Oo]{2})[\.\s]+([0-9Oo]{2})\b/i', $content, $hsSpaced)) {
                            $d1 = str_ireplace(['O', 'o'], '0', $hsSpaced[1]);
                            $d2 = str_ireplace(['O', 'o'], '0', $hsSpaced[2]);
                            $d3 = str_ireplace(['O', 'o'], '0', $hsSpaced[3]);
                            $explicitHs = "{$d1}.{$d2}.{$d3}";
                            $content = trim(str_replace($hsSpaced[0], '', $content));
                        }
                        // Cek baris lanjutan tepat di bawah baris item (mis. HS CODE: 8412.21.00 atau SPEC/MODEL tanpa nomor urut)
                        if ($explicitHs === null && ($lineIdx + 1) < $lineCount) {
                            $nextLine = trim((string) $lines[$lineIdx + 1]);
                            if (
                                $nextLine !== ''
                                && !preg_match('/^\d{1,3}[\.\)]?\s+/', $nextLine)
                                && preg_match('/\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*([0-9Oo]{4})[\.\s]*([0-9Oo]{2})[\.\s]*([0-9Oo]{2})\b/i', $nextLine, $nextHs)
                            ) {
                                $d1 = str_ireplace(['O', 'o'], '0', $nextHs[1]);
                                $d2 = str_ireplace(['O', 'o'], '0', $nextHs[2]);
                                $d3 = str_ireplace(['O', 'o'], '0', $nextHs[3]);
                                $explicitHs = "{$d1}.{$d2}.{$d3}";
                            }
                        }
                        $content = trim((string) preg_replace('/\(\s*\)/', '', $content));

                        $parsedUnitQty = $this->extractInvoiceQuantityAndUnit($content, $unitPrice, $totalPrice);

                        $invoiceItems[$no] = [
                            'no' => $no,
                            'desc' => $parsedUnitQty['desc'],
                            'pkg' => $parsedUnitQty['pkg'],
                            'qty' => $parsedUnitQty['qty'],
                            'unit' => $parsedUnitQty['unit'],
                            'unit_price' => $unitPrice,
                            'fob_total' => $totalPrice,
                            'explicit_hs' => $explicitHs,
                        ];
                    }
                } elseif (
                    $hasCurrencyMarker
                    && preg_match('/^(\d{1,3})[\.\)]?\s+([\p{L}\p{N}].*?)\s+(?:(?:FOB|CIF|CNF|CFR)\s+)?' . $currToken . '\s*([0-9][0-9\.,]*)$/iu', $trimmed, $singleOuter)
                ) {
                    $no = (int) $singleOuter[1];
                    if ($no >= 1 && $no <= 300) {
                        $content = trim($singleOuter[2]);
                        $totalPrice = $this->parseLocalizedNumber($singleOuter[3]);
                        $explicitHs = null;
                        $inlineNw = null;
                        $inlineGw = null;

                        if (preg_match('/\bN\.?W\.?\s*[:\.]?\s*([0-9][0-9\.,]*)\s*(?:KGS?|MT)?/i', $content, $nwM)) {
                            $inlineNw = $this->parseLocalizedNumber($nwM[1]);
                            $content = trim(str_replace($nwM[0], ' ', $content));
                        }
                        if (preg_match('/\bG\.?W\.?\s*[:\.]?\s*([0-9][0-9\.,]*)\s*(?:KGS?|MT)?/i', $content, $gwM)) {
                            $inlineGw = $this->parseLocalizedNumber($gwM[1]);
                            $content = trim(str_replace($gwM[0], ' ', $content));
                        }
                        if (preg_match('/(?:\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*)?([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $content, $hsM)) {
                            $explicitHs = $hsM[1];
                            $content = trim(str_replace($hsM[0], ' ', $content));
                        }
                        $content = trim((string) preg_replace('/\b[0-9][0-9\.,]*\s*(?:KGS?|KG|CBM)\b/i', ' ', $content));
                        $content = trim((string) preg_replace('/\s+/', ' ', $content));

                        $parsedUnitQty = $this->extractInvoiceQuantityAndUnit($content, 0.0, $totalPrice);
                        $qty = max(1.0, (float) ($parsedUnitQty['qty'] ?? 1.0));
                        $invoiceItems[$no] = [
                            'no' => $no,
                            'desc' => $parsedUnitQty['desc'],
                            'pkg' => $parsedUnitQty['pkg'],
                            'qty' => $qty,
                            'unit' => $parsedUnitQty['unit'],
                            'unit_price' => $qty > 0 ? round($totalPrice / $qty, 4) : $totalPrice,
                            'fob_total' => $totalPrice,
                            'explicit_hs' => $explicitHs,
                        ];
                        if (($inlineNw !== null || $inlineGw !== null) && !isset($packingItems[$no])) {
                            $nwVal = (float) ($inlineNw ?? $inlineGw ?? 0.0);
                            $gwVal = max($nwVal, (float) ($inlineGw ?? $nwVal));
                            $packingItems[$no] = [
                                'desc' => $parsedUnitQty['desc'],
                                'nw' => $nwVal,
                                'gw' => $gwVal,
                            ];
                        }
                    }
                }
            }
        }

        // 1b. Fallback baris Invoice TANPA nomor urut (contoh: "HYDRAULIC BREAKER DYB800 4 SET USD 500.00 USD 2000.00")
        if (empty($invoiceItems)) {
            $invoiceItems = $this->extractUnnumberedInvoiceItems($lines, $currToken, $hasInvoicePriceHeader);
        }

        // 2. Ekstraksi Item dari Tabel Packing List (Mendapatkan Netto & Bruto per baris jika tersedia)
        $inPackingTotalFooter = false;
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (empty($trimmed)) continue;

            if (preg_match('/^(?:TOTAL\s+(?:PACKAGES|CARTONS|WEIGHT|GROSS|NET|\d)|GRAND\s+TOTAL)\b/i', $trimmed)) {
                $inPackingTotalFooter = true;
                continue;
            }
            if ($inPackingTotalFooter) {
                continue;
            }

            if (preg_match('/^(\d{1,3})[\.\)]?\s+([A-Za-z].*?)\s+(\d+)\s+([0-9\.,]+)\s+([A-Z]{1,6})\s+[0-9\.,]+\s+([0-9\.,]+)\s+([0-9\.,]+)$/i', $trimmed, $m)) {
                // Pola 7-kolom Packing List: "<no> <desc> <pkg> <qty> <unit> <cbm> <netto> <bruto>"
                $no = (int) $m[1];
                if ($no >= 1 && $no <= 300) {
                    $plDesc = trim($m[2]);
                    $plHs = null;
                    if (preg_match('/\b([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/', $plDesc, $hsM)) {
                        $plHs = $hsM[1];
                        $plDesc = trim(str_replace($hsM[0], '', $plDesc));
                    }
                    $nw = $this->parseLocalizedNumber($m[6]);
                    $gw = $this->parseLocalizedNumber($m[7]);
                    $packingItems[$no] = [
                        'desc' => $plDesc,
                        'pkg' => (int) $m[3],
                        'qty' => $this->parseLocalizedNumber($m[4]),
                        'unit' => strtoupper(trim($m[5])),
                        'nw' => $nw,
                        'gw' => max($nw, $gw),
                        'explicit_hs' => $plHs,
                    ];
                }
            } elseif (preg_match('/^(\d{1,3})[\.\)]?\s+([A-Za-z].*?)\s+([\d,\.]+)\s+([\d,\.]+)$/', $trimmed, $m)) {
                $no = (int) $m[1];
                if ($no >= 1 && $no <= 300) {
                    $nw = $this->parseLocalizedNumber($m[3]);
                    $gw = $this->parseLocalizedNumber($m[4]);
                    if ($gw > 0 || $nw > 0) {
                        $packingItems[$no] = [
                            'desc' => trim($m[2]),
                            'nw' => $nw,
                            'gw' => max($nw, $gw),
                        ];
                    }
                }
            }
        }

        // 2b. Fallback baris Packing List 7-kolom tanpa nomor urut
        if (empty($packingItems)) {
            $plNo = 1;
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || preg_match('/^(?:TOTAL|SUBTOTAL|GRAND\s+TOTAL)\b/i', $trimmed)) {
                    continue;
                }
                if (preg_match('/^([\p{L}][^\r\n]{2,120}?)\s+(\d+)\s+([0-9\.,]+)\s+([A-Z]{1,6})\s+[0-9\.,]+\s+([0-9\.,]+)\s+([0-9\.,]+)$/iu', $trimmed, $m)) {
                    $plDesc = trim($m[1]);
                    if (preg_match('/^(?:DESCRIPTION|ITEM|COMMODITY|MARKS|PORT|VESSEL|CONTAINER|DATE|INVOICE)\b/i', $plDesc)) {
                        continue;
                    }
                    $nw = $this->parseLocalizedNumber($m[5]);
                    $gw = $this->parseLocalizedNumber($m[6]);
                    $packingItems[$plNo++] = [
                        'desc' => $plDesc,
                        'pkg' => (int) $m[2],
                        'qty' => $this->parseLocalizedNumber($m[3]),
                        'unit' => strtoupper(trim($m[4])),
                        'nw' => $nw,
                        'gw' => max($nw, $gw),
                    ];
                    if ($plNo > 300) {
                        break;
                    }
                }
            }
        }

        // 3. Jika berhasil mengekstrak baris terstruktur (Invoice utama, atau fallback baris lengkap Packing List)
        if (!empty($invoiceItems)) {
            $detectedItems = [];
            ksort($invoiceItems);

            $totalInvFob = array_sum(array_map(fn ($r) => max(0.0, (float) $r['fob_total']), $invoiceItems));
            $headerNetto = max(0.0, (float) ($packages['total_netto'] ?? 0));
            $headerBruto = max(0.0, (float) ($packages['total_bruto'] ?? 0));
            $itemCount = max(1, count($invoiceItems));

            foreach ($invoiceItems as $no => $inv) {
                $desc = $inv['desc'];
                $qty = $inv['qty'];
                $fob = $inv['fob_total'];
                $share = $totalInvFob > 0 ? ($fob / $totalInvFob) : (1.0 / $itemCount);

                $plRow = $packingItems[$no] ?? $this->findMatchingPackingItem($desc, $packingItems);

                $nw = isset($plRow['nw'])
                    ? (float) $plRow['nw']
                    : ($headerNetto > 0 ? round($headerNetto * $share, 2) : 0.0);
                $gw = isset($plRow['gw'])
                    ? (float) $plRow['gw']
                    : ($headerBruto > 0 ? round($headerBruto * $share, 2) : ($nw > 0 ? $nw : 0.0));

                // Klasifikasi otomatis ke BTKI 2022 (prioritaskan HS eksplisit jika ada di dokumen atau di Packing List)
                $explicitHs = $inv['explicit_hs'] ?? ($plRow['explicit_hs'] ?? null);
                $classified = $explicitHs
                    ? $this->hsCodeService->getTariffAndLartas(preg_replace('/[^0-9]/', '', $explicitHs))
                    : $this->hsCodeService->classifyCommodity($desc, $jenisLayanan);

                $rawCiplUnit = trim((string) ($inv['unit'] ?? ($plRow['unit'] ?? '')));
                $satuanBarang = $this->normalizeSatuanCode(
                    $rawCiplUnit !== '' ? $rawCiplUnit : null,
                    (string) ($classified['satuan'] ?? 'PCE')
                );

                $detectedItems[] = [
                    'nomor_urut' => $no,
                    'uraian_barang' => strtoupper($desc),
                    'kode_hs' => mb_substr((string) ($explicitHs ?: ($classified['code'] ?? '')), 0, 20) ?: null,
                    'hs_confidence_score' => $classified['confidence_score'] ?? 0.98,
                    'hs_legal_basis' => mb_substr((string) ($classified['legal'] ?? 'Rule Engine BTKI 2022'), 0, 250),
                    'negara_asal' => mb_substr($defaultOriginCountry, 0, 10),
                    'jumlah_kemasan' => $plRow['pkg'] ?? $inv['pkg'] ?? max(1, (int) round($qty)),
                    'jumlah_satuan' => (float) $qty,
                    'jenis_kemasan' => $defaultPkgCode,
                    'satuan_barang' => $satuanBarang,
                    'satuan_cipl' => $rawCiplUnit !== '' ? mb_strtoupper($rawCiplUnit, 'UTF-8') : null,
                    'berat_netto' => $nw,
                    'berat_bruto' => $gw,
                    'nilai_fob' => $fob,
                    'tarif_bm_persen' => $classified['bm'] ?? 0.0,
                    'tarif_ppn_persen' => $classified['ppn'] ?? $defaultPpnRate,
                    'tarif_pph_persen' => $classified['pph'] ?? 2.5,
                    'has_lartas' => $classified['has_lartas'] ?? false,
                    'lartas_info' => $classified['lartas'] ?? 'Non-Lartas',
                    'required_documents' => $classified['required_documents'] ?? [],
                    'has_explicit_hs' => $explicitHs !== null,
                ];
            }

            return $detectedItems;
        }

        $packingItemsWithDesc = array_filter($packingItems, fn ($p) => !empty($p['desc']));
        if (!empty($packingItemsWithDesc)) {
            $detectedItems = [];
            ksort($packingItemsWithDesc);
            $totalNw = array_sum(array_map(fn ($r) => max(0.0, (float) ($r['nw'] ?? 0)), $packingItemsWithDesc));
            $headerFob = max(0.0, (float) ($commercial['value'] ?? 0));
            $itemCount = max(1, count($packingItemsWithDesc));

            foreach ($packingItemsWithDesc as $no => $pl) {
                $desc = $pl['desc'];
                $nw = (float) ($pl['nw'] ?? 0);
                $gw = (float) ($pl['gw'] ?? 0);
                $share = $totalNw > 0 ? ($nw / $totalNw) : (1.0 / $itemCount);
                $explicitHs = $pl['explicit_hs'] ?? null;
                $classified = $explicitHs
                    ? $this->hsCodeService->getTariffAndLartas(preg_replace('/[^0-9]/', '', $explicitHs))
                    : $this->hsCodeService->classifyCommodity($desc, $jenisLayanan);

                $rawPlUnit = trim((string) ($pl['unit'] ?? ''));
                $detectedItems[] = [
                    'nomor_urut' => $no,
                    'uraian_barang' => strtoupper($desc),
                    'kode_hs' => mb_substr((string) ($explicitHs ?: ($classified['code'] ?? '')), 0, 20) ?: null,
                    'hs_confidence_score' => $classified['confidence_score'] ?? 0.94,
                    'hs_legal_basis' => mb_substr((string) ($classified['legal'] ?? 'Rule Engine BTKI 2022'), 0, 250),
                    'negara_asal' => mb_substr($defaultOriginCountry, 0, 10),
                    'jumlah_kemasan' => (int) ($pl['pkg'] ?? 1),
                    'jumlah_satuan' => (float) ($pl['qty'] ?? $pl['pkg'] ?? 1),
                    'jenis_kemasan' => $defaultPkgCode,
                    'satuan_barang' => $this->normalizeSatuanCode($rawPlUnit !== '' ? $rawPlUnit : null, (string) ($classified['satuan'] ?? 'PCE')),
                    'satuan_cipl' => $rawPlUnit !== '' ? mb_strtoupper($rawPlUnit, 'UTF-8') : null,
                    'berat_netto' => $nw,
                    'berat_bruto' => $gw,
                    'nilai_fob' => $headerFob > 0 ? round($headerFob * $share, 2) : 0.0,
                    'tarif_bm_persen' => $classified['bm'] ?? 0.0,
                    'tarif_ppn_persen' => $classified['ppn'] ?? $defaultPpnRate,
                    'tarif_pph_persen' => $classified['pph'] ?? 2.5,
                    'has_lartas' => $classified['has_lartas'] ?? false,
                    'lartas_info' => $classified['lartas'] ?? 'Non-Lartas',
                    'required_documents' => $classified['required_documents'] ?? [],
                ];
            }

            return $detectedItems;
        }

        // 4. Parser tabel generik terstruktur (CSV/Excel/Tab-delimited/Pipe) tanpa AI
        $genericRows = $this->parseGenericStructuredRows($lines, $jenisLayanan, $packages, $commercial);
        if (!empty($genericRows)) {
            return $genericRows;
        }

        // 5. Tidak ada baris item terstruktur yang ditemukan — jangan fabrikasi item dummy
        return [];
    }

    /**
     * Ekstrak baris item Commercial Invoice yang tidak memiliki nomor urut di awal baris.
     *
     * @param  array<int, string>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function extractUnnumberedInvoiceItems(array $lines, string $currToken, bool $hasInvoicePriceHeader): array
    {
        $items = [];
        $seq = 1;
        $rowRegex = '/^([\p{L}][^\r\n]{2,140}?)\s+(?:' . $currToken . '\s*)?([0-9][0-9\.,]*)(?:\s*' . $currToken . ')?\s+(?:' . $currToken . '\s*)?([0-9][0-9\.,]*)(?:\s*' . $currToken . ')?$/iu';

        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '') {
                continue;
            }
            if (preg_match('/\b(OCEAN\s*FREIGHT|AIR\s*FREIGHT|FREIGHT|INSURANCE|TOTAL|SUBTOTAL|AMOUNT\s+DUE|GRAND\s+TOTAL|INVOICE\s*NO|BL\s*NO|B\/L|BILL\s+OF\s+LADING|VESSEL|VOYAGE|PORT\s+OF|SHIPPER|CONSIGNEE|IMPORTER|EXPORTER|BANK|SWIFT|ACCOUNT|TAX\s*ID|NPWP)\b|总计|合計|합계/iu', $trimmed)) {
                continue;
            }

            $hasCurrencyMarker = strpos($trimmed, '¥') !== false
                || strpos($trimmed, '￥') !== false
                || strpos($trimmed, '$') !== false
                || strpos($trimmed, '€') !== false
                || strpos($trimmed, '£') !== false
                || strpos($trimmed, '₩') !== false
                || (bool) preg_match('/\b(CNY|RMB|USD|EUR|SGD|JPY|AUD|GBP|MYR|KRW|IDR|RM)\b|[元円원]/iu', $trimmed);
            $isPackingThreeNumericTail = (bool) preg_match('/\s+\d+[,\.]\d{1,3}\s+\d+[,\.]\d{1,3}\s+\d+[,\.]\d{1,3}$/', $trimmed) && !$hasCurrencyMarker;

            if (!$hasCurrencyMarker && !($hasInvoicePriceHeader && !$isPackingThreeNumericTail)) {
                continue;
            }

            if (!preg_match($rowRegex, $trimmed, $m)) {
                $singleRowRegex = '/^([\p{L}\p{N}][^\r\n]{2,160}?)\s+(?:(?:FOB|CIF|CNF|CFR)\s+)?' . $currToken . '\s*([0-9][0-9\.,]*)$/iu';
                if (!$hasCurrencyMarker || !preg_match($singleRowRegex, $trimmed, $sm)) {
                    continue;
                }
                $m = [$sm[0], $sm[1], '0', $sm[2]];
            }

            $content = trim($m[1]);
            if (preg_match('/^\d{1,3}[\.\)]?\s/', $content) || (preg_match('/:/', $content) && !preg_match('/\bHS\s*CODE\b/i', $content))) {
                // Hindari salah tangkap baris metadata key:value (seperti "DATE: 2026-01-01 100 200")
                if (!preg_match('/\b(PCS|PC|SET|SETS|UNT|UNIT|KG|KGS|MT|ROLL|ROLLS|CTN|CTNS|PK|PKG|BOX|BAG|DRUM|LTR|MTR)\b/i', $content)) {
                    continue;
                }
            }

            $numA = $this->parseLocalizedNumber($m[2]);
            $numB = $this->parseLocalizedNumber($m[3]);
            $trailingCurrencyReversed = (bool) preg_match('/[Â¥¥￥\$\€\£₩元円원]\s*$/u', $trimmed);
            $unitPrice = $trailingCurrencyReversed ? min($numA, $numB) : $numA;
            $totalPrice = $trailingCurrencyReversed ? max($numA, $numB) : $numB;
            if ($totalPrice <= 0) {
                continue;
            }

            $explicitHs = null;
            if (preg_match('/(?:\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*)([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $content, $hsM)) {
                $explicitHs = $hsM[1];
                $content = trim(str_replace($hsM[0], ' ', $content));
            } elseif (preg_match('/\b([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $content, $hsM2)) {
                $explicitHs = $hsM2[1];
                $content = trim(str_replace($hsM2[0], ' ', $content));
            } elseif (preg_match('/\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*([0-9Oo]{4})[\.\s]+([0-9Oo]{2})[\.\s]+([0-9Oo]{2})\b/i', $content, $hsSpaced)) {
                $d1 = str_ireplace(['O', 'o'], '0', $hsSpaced[1]);
                $d2 = str_ireplace(['O', 'o'], '0', $hsSpaced[2]);
                $d3 = str_ireplace(['O', 'o'], '0', $hsSpaced[3]);
                $explicitHs = "{$d1}.{$d2}.{$d3}";
                $content = trim(str_replace($hsSpaced[0], ' ', $content));
            }
            $content = trim((string) preg_replace('/\b[0-9][0-9\.,]*\s*(?:KGS?|KG|CBM)\b|\b(?:NW|GW|N\.W\.|G\.W\.)\s*[:\.]?\s*[0-9][0-9\.,]*\b/i', ' ', $content));
            $content = trim((string) preg_replace('/\s+/', ' ', $content));

            $parsedUnitQty = $this->extractInvoiceQuantityAndUnit($content, $unitPrice, $totalPrice);
            // Untuk baris tanpa nomor urut, pastikan memiliki satuan / kuantitas yang masuk akal atau hitungan harga konsisten
            if ($parsedUnitQty['unit'] === null && $unitPrice > 0 && abs(($parsedUnitQty['qty'] * $unitPrice) - $totalPrice) > max(1.0, $totalPrice * 0.1)) {
                continue;
            }

            $items[$seq] = [
                'no' => $seq,
                'desc' => $parsedUnitQty['desc'],
                'pkg' => $parsedUnitQty['pkg'],
                'qty' => $parsedUnitQty['qty'],
                'unit' => $parsedUnitQty['unit'],
                'unit_price' => $unitPrice,
                'fob_total' => $totalPrice,
                'explicit_hs' => $explicitHs,
            ];
            $seq++;
            if ($seq > 200) {
                break;
            }
        }

        return $items;
    }

    /**
     * Parsing dan pencocokan Packing List dari UploadedFile, path berkas, atau teks mentah.
     *
     * @param \Illuminate\Http\UploadedFile|string $fileOrContent
     * @param string $direction
     * @param string|null $model
     * @param bool|string $useAi  true (strict AI), false (100% offline), 'auto' (AI jika tersedia, fallback offline)
     * @return array<string, mixed>
     */
    public function parsePackingListContent(UploadedFile|string $fileOrContent, string $direction = 'IMPORT_BC20', ?string $model = null, bool|string $useAi = true): array
    {
        $this->ensurePdfParserAutoloaded();
        $text = '';
        if ($fileOrContent instanceof UploadedFile) {
            $text = $this->extractTextFromFile($fileOrContent);
        } elseif (is_string($fileOrContent)) {
            if (file_exists($fileOrContent)) {
                $text = $this->extractTextFromFile($fileOrContent);
            } else {
                $text = $fileOrContent;
            }
        }

        return $this->parsePackingListText($text, $direction, $model, $useAi);
    }

    /**
     * Parsing teks mentah Packing List dan mencocokkan pos tarif HS Code BTKI 2022.
     *
     * @param string $rawText
     * @param string $direction
     * @param string|null $model
     * @param bool|string $useAi  true (fail-closed AI), false (100% offline), 'auto' (AI jika tersedia, fallback offline)
     * @return array<string, mixed>
     */
    public function parsePackingListText(string $rawText, string $direction = 'IMPORT_BC20', ?string $model = null, bool|string $useAi = true): array
    {
        if (empty(trim($rawText))) {
            return [
                'success' => false,
                'message' => 'Konten teks packing list kosong.',
            ];
        }

        $modeStr = is_bool($useAi) ? ($useAi ? 'true' : 'false') : strtolower(trim((string) $useAi));
        if ($modeStr === 'false' || $modeStr === '0' || $modeStr === 'off') {
            return $this->parsePackingListOffline($rawText, $direction);
        }

        if ($modeStr === 'auto') {
            if (!$this->isAiServiceAvailable()) {
                return $this->parsePackingListOffline($rawText, $direction);
            }
            try {
                /** @var \App\Services\Ai\OpenAiCustomsService $aiService */
                $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
                $result = $aiService->matchPackingList($rawText, $model, $direction);
                if (!empty($result['success'])) {
                    $result['extraction_mode'] = 'AI_HYBRID';
                    return $result;
                }
                $offline = $this->parsePackingListOffline($rawText, $direction);
                $offline['ai_warning'] = $result['error'] ?? $result['message'] ?? 'AI gagal memproses, dialihkan ke Rule Engine Tanpa-AI.';
                return $offline;
            } catch (\Throwable $e) {
                $offline = $this->parsePackingListOffline($rawText, $direction);
                $offline['ai_warning'] = 'AI error (' . $e->getMessage() . '), dialihkan ke Rule Engine Tanpa-AI.';
                return $offline;
            }
        }

        /** @var \App\Services\Ai\OpenAiCustomsService $aiService */
        $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
        $result = $aiService->matchPackingList($rawText, $model, $direction);

        if (empty($result['success'])) {
            return [
                'success' => false,
                'message' => $result['error'] ?? $result['message'] ?? 'Gateway AI gagal memproses packing list.',
                'error' => $result['error'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Ekstraksi & pencocokan HS Code BTKI 2022 Packing List 100% offline tanpa AI.
     *
     * @return array<string, mixed>
     */
    protected function parsePackingListOffline(string $rawText, string $direction = 'IMPORT_BC20'): array
    {
        $isExport = str_contains(strtoupper($direction), 'EXPORT') || str_contains(strtoupper($direction), 'EKSPORT') || str_contains(strtoupper($direction), '30');
        $jenisLayanan = $isExport ? 'EKSPORT_BC30' : 'IMPORT_BC20';

        $packages = $this->detectPackagingAndWeights($rawText);
        $commercial = $this->detectCommercialValues($rawText, $isExport);
        $exporter = $this->detectExporter($rawText, $isExport);
        $localClient = $this->detectLocalClientCandidate($rawText, $isExport);
        $commercial['exporter_country'] = $exporter['country'] ?? ($isExport ? 'ID' : null);

        $invHeader = $this->detectInvoiceHeader($rawText);
        $ports = $this->detectPorts($rawText, $isExport);
        $items = $this->detectCargoItems($rawText, $jenisLayanan, $packages, $commercial, null, false);

        $hasAnyLartas = false;
        $allDocs = [];
        foreach ($items as $it) {
            if (!empty($it['has_lartas'])) {
                $hasAnyLartas = true;
            }
            foreach (($it['required_documents'] ?? []) as $d) {
                $code = is_array($d) ? ($d['kode'] ?? $d['code'] ?? md5(json_encode($d))) : (string) $d;
                $allDocs[$code] = $d;
            }
        }

        $totalKemasan = collect($items)->sum(fn ($i) => (int) ($i['jumlah_kemasan'] ?? 0)) ?: (int) ($packages['total_kemasan'] ?? 0);
        $totalBruto = round((float) (collect($items)->sum(fn ($i) => (float) ($i['berat_bruto'] ?? 0)) ?: ($packages['total_bruto'] ?? 0)), 2);
        $totalNetto = round((float) (collect($items)->sum(fn ($i) => (float) ($i['berat_netto'] ?? 0)) ?: ($packages['total_netto'] ?? 0)), 2);
        $totalFob = round((float) (collect($items)->sum(fn ($i) => (float) ($i['nilai_fob'] ?? 0)) ?: ($commercial['fob'] ?? $commercial['value'] ?? 0)), 2);

        return [
            'success' => true,
            'extraction_mode' => 'RULE_ENGINE_NO_AI',
            'detected_type' => $isExport ? 'EXPORT' : 'IMPORT',
            'direction' => $jenisLayanan,
            'shipper_name' => $isExport ? ($localClient['name'] ?? null) : ($exporter['name'] ?? null),
            'consignee_name' => $isExport ? ($exporter['name'] ?? null) : ($localClient['name'] ?? null),
            'invoice_number' => $invHeader['number'] ?? null,
            'port_of_loading' => $ports['pol'] ?? $ports['pol_code'] ?? null,
            'port_of_discharge' => $ports['pod'] ?? $ports['pod_code'] ?? null,
            'analysis_summary' => 'Ekstraksi & klasifikasi BTKI 2022 dijalankan secara lokal menggunakan Rule Engine Offline (Tanpa AI).',
            'items_count' => count($items),
            'items' => $items,
            'totals' => [
                'total_kemasan' => $totalKemasan,
                'total_bruto' => $totalBruto,
                'total_netto' => $totalNetto,
                'total_fob' => $totalFob,
                'currency' => $commercial['currency'] ?? 'USD',
            ],
            'has_lartas' => $hasAnyLartas,
            'required_customs_documents' => array_values($allDocs),
        ];
    }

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
                            if (str_starts_with($norm, '__MACOSX/') || str_starts_with($baseName, '._') || str_starts_with($baseName, '.')) {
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
                            $classified = $this->classifyBundleFile($subName, $text, $key);
                            $isEmptyText = !empty($extractedRes['is_empty_text']);
                            $isImg = in_array($subExt, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true) || $isEmptyText;
                            if ($isEmptyText || (in_array($subExt, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true) && empty($extractedRes['ocr_used']))) {
                                $hasImageOnly = true;
                            }
                            $fileNames[] = $subName;
                            $combinedText .= "\n--- FILE: {$subName} ({$classified['doc_type']}) ---\n" . $text;
                            $pdfPageUrls = ($includeVisionImages && $subExt === 'pdf' && (!empty($extractedRes['needs_vision_render']) || $isEmptyText || !empty($extractedRes['ocr_used'])))
                                ? $this->renderPdfPagesAsDataUrls($extractedPath, 4)
                                : [];
                            $subImageUrl = in_array($subExt, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true)
                                ? $this->buildImageDataUrl($subMime, $bytes)
                                : ($pdfPageUrls[0] ?? null);
                            $filesData[] = [
                                'filename' => $subName,
                                'name' => $subName,
                                'mime_type' => $subMime,
                                'doc_type' => $classified['doc_type'],
                                'text' => $text,
                                'pages' => $extractedRes['pages'],
                                'ocr_used' => !empty($extractedRes['ocr_used']),
                                'image_data_url' => $subImageUrl,
                                'image_data_urls' => !empty($pdfPageUrls) ? $pdfPageUrls : ($subImageUrl ? [$subImageUrl] : []),
                            ];
                            $bundleFilesDetected[] = array_merge($classified, [
                                'filename' => $subName,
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
                    $extractedRes = $this->extractTextAndPages($file);
                    $text = $extractedRes['text'];
                    $pages = $extractedRes['pages'];
                    $filePath = $file->getRealPath() ?: $file->getPathname();
                } elseif (is_string($file) && file_exists($file)) {
                    $extractedRes = $this->extractTextAndPages($file);
                    $text = $extractedRes['text'];
                    $pages = $extractedRes['pages'];
                    $filePath = $file;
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
     * @return array{doc_type:string,doc_label:string,confidence:int}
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

        $rules = [
            'SPJM' => ['SPJM', 'JALUR MERAH', 'SURAT PEMBERITAHUAN JALUR MERAH'],
            'SPPB' => ['SPPB', 'SURAT PERSETUJUAN PENGELUARAN BARANG'],
            'NPD' => ['NPD', 'NOTA PERMINTAAN DOKUMEN'],
            'DNP' => ['DNP', 'DEKLARASI NILAI PABEAN'],
            'NHI' => ['NHI', 'NOTA HASIL INTELIJEN'],
            'BERITA_ACARA' => ['BERITA ACARA', 'BA PEMERIKSAAN', 'SLIM'],
            'DO' => ['DELIVERY ORDER', 'SURAT PENYERAHAN KONTAINER', '_DO_', ' DO ', 'DO.PDF'],
            'BL' => ['BILL OF LADING', 'B/L', 'OCEAN BILL', 'MASTER BL', 'HOUSE BL', 'SEA WAYBILL', 'AIR WAYBILL', 'AWB', 'HBL', 'MBL', 'SWB', 'SHIPPER', 'CONSIGNEE', 'OCEAN VESSEL', 'PORT OF LOADING', 'LADEN ON BOARD', 'KONOSEMEN', 'SURAT MUATAN', '提单', '海运提单', '提貨單', '船荷証券', '선하증권', 'CONNAISSEMENT', 'KONNOSSEMENT', 'CONOCIMIENTO DE EMBARQUE'],
            'INV' => ['COMMERCIAL INVOICE', 'PROFORMA INVOICE', 'TAX INVOICE', 'INVOICE NO', 'INV NO', 'INVOICE', 'INV_', '商业发票', '发票', 'FAKTUR', 'COMMERCIAL', 'RECHNUNG', 'FACTURE', 'FACTURA', '送り状', '송장'],
            'PL' => ['PACKING LIST', 'WEIGHT LIST', 'PKL', 'P/L', 'NET WEIGHT', 'GROSS WEIGHT', 'CBM', '装箱单', '装货单', 'パッキングリスト', '포장명세서', 'PACKLISTE'],
            'COO' => ['CERTIFICATE OF ORIGIN', 'FORM E', 'FORM_E', 'FORM-E', 'FORME', 'FORM D', 'FORM AK', 'FORM AI', 'ACFTA', 'ATIGA', 'ASEAN-CHINA FREE TRADE', 'SKA', 'COO', 'E-COO', 'E-CO'],
            'SC_PO' => ['SALES CONTRACT', 'PURCHASE ORDER', 'PO NO', 'S/C', 'CONTRACT NO'],
            'INS' => ['MARINE CARGO', 'INSURANCE POLICY', 'INSURANCE CERTIFICATE', 'POLIS ASURANSI', 'ASURANSI'],
            'BOOKING_RECEIPT' => ['BOOKING CONFIRMATION', 'SHIPPING INSTRUCTION', 'BOOKING RECEIPT', 'NPE', 'NOTA PELAYANAN EKSPOR'],
            'LARTAS' => ['LAPORAN SURVEYOR', 'PERSETUJUAN IMPOR', 'BPOM', 'KARANTINA', 'LARTAS', 'SNI'],
        ];

        $bestCode = 'ETC';
        $bestScore = 0;

        foreach ($rules as $code => $keywords) {
            $score = 0;
            foreach ($keywords as $idx => $kw) {
                if (str_contains($fname, $kw)) {
                    $score += ($idx === 0 ? 55 : 40);
                }
                if ($sample !== '' && str_contains($sample, $kw)) {
                    $score += ($idx === 0 ? 35 : 20);
                }
            }
            // Deteksi singkatan nama file dokumen standar PPJK (misal: "BL 1476...pdf", "FE E26...pdf", "INV ...pdf", "PL ...pdf")
            if ($code === 'BL' && preg_match('/(?:^|[^A-Z0-9])(BL|B_L|HBL|MBL|SWB|AWB|MAWB|HAWB)(?:[^A-Z0-9]|$)/', $fname)) {
                $score += 75;
            }
            if ($code === 'COO' && preg_match('/(?:^|[^A-Z0-9])(FE|FD|FORME|ACFTA|ATIGA)(?:[^A-Z0-9]|$)/', $fname)) {
                $score += 75;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCode = $code;
            }
        }

        // Khusus jika satu file merupakan gabungan INV + PL (sangat umum di impor China)
        if ($bestCode === 'INV' && str_contains($sample, 'PACKING LIST') && str_contains($sample, 'NET WEIGHT')) {
            $bestScore = min(99, max($bestScore, 90));
        }

        $confidence = $bestScore > 0 ? min(99, max(65, $bestScore)) : 50;

        return [
            'doc_type' => $bestCode,
            'doc_label' => $labels[$bestCode] ?? $bestCode,
            'confidence' => $confidence,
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
            'detail' => !empty($extracted['bl_number']) ? $extracted['bl_number'] : 'Belum terbaca dari dokumen — periksa atau isi manual',
        ];
        $checks[] = [
            'label' => 'Commercial Invoice & Nilai',
            'status' => (!empty($extracted['invoice_number']) && ($extracted['total_cif'] ?? 0) > 0) ? 'ok' : 'warn',
            'detail' => ($extracted['invoice_number'] ?? 'Tanpa No Invoice') . ' · ' . ($extracted['currency'] ?? 'USD') . ' ' . number_format((float) ($extracted['total_cif'] ?? 0), 2),
        ];
        $checks[] = [
            'label' => 'Identitas Importir / Eksportir (NPWP)',
            'status' => !empty($extracted['client_npwp']) ? 'ok' : 'warn',
            'detail' => ($extracted['client_name'] ?? '-') . (!empty($extracted['client_npwp']) ? ' (NPWP ' . $extracted['client_npwp'] . ')' : ' — NPWP belum terisi'),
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
                ? 'Ada barang terindikasi Lartas — pastikan dokumen LS/PI/SNI dilampirkan'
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
     * Gabungkan baris item tabel Invoice/Packing List yang terbungkus 2 hingga 4 baris saat parsing PDF/OCR.
     *
     * @param  array<int, string>  $rawLines
     * @return array<int, string>
     */
    protected function mergeWrappedItemLines(array $rawLines): array
    {
        $merged = [];
        $count = count($rawLines);
        $i = 0;

        while ($i < $count) {
            $cur = trim((string) $rawLines[$i]);
            if ($cur === '') {
                $merged[] = $rawLines[$i];
                $i++;
                continue;
            }

            if (
                preg_match('/^\d{1,3}[\.\)]?\s+[\p{L}]/u', $cur)
                && !preg_match('/\s+[0-9][0-9\.,]*\s+[0-9][0-9\.,]*$/', $cur)
            ) {
                $combined = $cur;
                $consumed = 1;
                while (($i + $consumed) < $count && $consumed <= 3) {
                    $next = trim((string) $rawLines[$i + $consumed]);
                    if (
                        $next === ''
                        || preg_match('/^\d{1,3}[\.\)]?\s+[\p{L}]/u', $next)
                        || preg_match('/^(?:TOTAL|SUBTOTAL|GRAND\s+TOTAL|COMMERCIAL\s+INVOICE|PACKING\s+LIST|BILL\s+OF\s+LADING|CONSIGNEE|SHIPPER|EXPORTER|IMPORTER)\b/iu', $next)
                    ) {
                        break;
                    }
                    $combined .= ' ' . $next;
                    $consumed++;
                    if (preg_match('/[0-9][0-9\.,]*\s*(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR|KGS?|PCS|MT|CTN|PK)$/iu', $next)
                        || preg_match('/\s+[0-9][0-9\.,]*\s+[0-9][0-9\.,]*$/', $combined)) {
                        break;
                    }
                }
                if ($consumed > 1 && preg_match('/[0-9][0-9\.,]*\s*(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR|KGS?|PCS|MT|CTN|PK)/iu', $combined)) {
                    $merged[] = $combined;
                    $i += $consumed;
                    continue;
                }
            }

            // Juga dukung baris item tanpa nomor urut yang terpecah menjadi 2-4 baris sebelum baris HS CODE / harga
            if (
                preg_match('/^[\p{L}][\p{L}0-9\s\-\/\(\),\.]{3,90}$/u', $cur)
                && !str_contains($cur, ':')
                && !preg_match('/^(?:BILL\s+OF\s+LADING|COMMERCIAL\s+INVOICE|PACKING\s+LIST|TOTAL|SUBTOTAL|GRAND\s+TOTAL|CONSIGNEE|SHIPPER|EXPORTER|IMPORTER|NOTIFY|PORT|VESSEL|VOYAGE|CONTAINER|DATE|UNIT\s+PRICE|DESCRIPTION|COMMODITY)\b/iu', $cur)
                && !preg_match('/(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR|[0-9][0-9\.,]*\s+[0-9][0-9\.,]*$)/iu', $cur)
            ) {
                $combined = $cur;
                $consumed = 1;
                $foundPriceTail = false;
                while (($i + $consumed) < $count && $consumed <= 3) {
                    $next = trim((string) $rawLines[$i + $consumed]);
                    if (
                        $next === ''
                        || preg_match('/^\d{1,3}[\.\)]?\s+[\p{L}]/u', $next)
                        || preg_match('/^(?:TOTAL|SUBTOTAL|GRAND\s+TOTAL|COMMERCIAL\s+INVOICE|PACKING\s+LIST|BILL\s+OF\s+LADING|CONSIGNEE|SHIPPER|EXPORTER|IMPORTER|DATE|PORT\s+OF)\b/iu', $next)
                        || (str_contains($next, ':') && !preg_match('/\bHS\s*CODE\b/i', $next))
                    ) {
                        break;
                    }
                    $combined .= ' ' . $next;
                    $consumed++;
                    if (preg_match('/(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR).*[0-9]/iu', $next)
                        || preg_match('/\s+[0-9][0-9\.,]*\s+[0-9][0-9\.,]*$/', $next)) {
                        $foundPriceTail = true;
                        break;
                    }
                }
                if ($foundPriceTail && $consumed > 1) {
                    $merged[] = $combined;
                    $i += $consumed;
                    continue;
                }
            }

            $merged[] = $rawLines[$i];
            $i++;
        }

        return $merged;
    }

    /**
     * Pencocokan fuzzy baris Packing List berdasarkan token uraian barang saat nomor baris berbeda dari Invoice.
     *
     * @param  array<int, array<string, mixed>>  $packingItems
     * @return array<string, mixed>|null
     */
    protected function findMatchingPackingItem(string $invoiceDesc, array $packingItems): ?array
    {
        $tokens = array_values(array_filter(preg_split('/[^A-Z0-9]+/', strtoupper($invoiceDesc)) ?: [], fn ($t) => strlen($t) >= 2));
        if (empty($tokens)) {
            return null;
        }

        $best = null;
        $bestScore = 0;
        foreach ($packingItems as $pl) {
            $plDesc = strtoupper(trim((string) ($pl['desc'] ?? '')));
            if ($plDesc === '') {
                continue;
            }
            $matches = 0;
            foreach ($tokens as $tok) {
                if (str_contains($plDesc, $tok)) {
                    $matches++;
                }
            }
            $score = (int) round(($matches / count($tokens)) * 100);
            if ($score >= 60 && $score > $bestScore) {
                $bestScore = $score;
                $best = $pl;
            }
        }

        return $best;
    }

    /**
     * Terapkan Kamus HS Code per Klien (client_hs_codes) untuk komoditas rutin yang belum memiliki HS eksplisit dari dokumen.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function applyClientHsDictionary(array $items, string $clientId, bool $isExport): array
    {
        try {
            $clientHsList = ClientHsCode::with('hsCode')
                ->where('client_id', $clientId)
                ->get();
        } catch (\Throwable) {
            return $items;
        }

        if ($clientHsList->isEmpty()) {
            return $items;
        }

        foreach ($items as &$item) {
            if (!empty($item['has_explicit_hs'])) {
                continue;
            }
            $desc = mb_strtolower(trim((string) ($item['uraian_barang'] ?? '')), 'UTF-8');
            if ($desc === '') {
                continue;
            }
            foreach ($clientHsList as $ch) {
                $clientDesc = mb_strtolower(trim((string) ($ch->uraian_barang_client ?? '')), 'UTF-8');
                if ($clientDesc !== '' && ($desc === $clientDesc || str_contains($desc, $clientDesc) || str_contains($clientDesc, $desc))) {
                    if ($ch->hsCode?->code) {
                        $item['kode_hs'] = $ch->hsCode->code;
                        $item['hs_confidence_score'] = 1.0;
                        $item['hs_legal_basis'] = 'Kamus HS Code Klien (BTKI 2022)';
                        if (!empty($ch->negara_asal_default) && !$isExport && empty($item['negara_asal'])) {
                            $item['negara_asal'] = strtoupper((string) $ch->negara_asal_default);
                        }
                        $item['tarif_bm_persen'] = (float) ($ch->tarif_bm_persen ?? $ch->hsCode->duty_bm ?? $item['tarif_bm_persen'] ?? 0.0);
                        $item['tarif_ppn_persen'] = (float) ($ch->tarif_ppn_persen ?? $ch->hsCode->duty_ppn ?? $item['tarif_ppn_persen'] ?? 11.0);
                        $item['tarif_pph_persen'] = (float) ($ch->tarif_pph_persen ?? $ch->hsCode->duty_pph ?? $item['tarif_pph_persen'] ?? 2.5);
                        if ($ch->hsCode->has_lartas !== null) {
                            $item['has_lartas'] = (bool) $ch->hsCode->has_lartas;
                            $item['lartas_info'] = $ch->hsCode->lartas_desc ?: ($item['has_lartas'] ? 'Lartas Terdaftar' : 'Non-Lartas');
                        }
                    }
                    break;
                }
            }
        }
        unset($item);

        return $items;
    }

    /**
     * Normalisasi, deduplikasi, perbaikan typo OCR, dan validasi format + checksum ISO 6346 nomor kontainer.
     */
    protected function normalizeAndValidateContainers(string $rawNumbers): array
    {
        $stripped = (string) preg_replace('/\([^)]*\)/', ' ', strtoupper(trim($rawNumbers)));
        $tokens = preg_split('/[\s,;|\/]+/', $stripped) ?: [];
        $unique = [];
        $invalid = [];
        $checksumValid = [];
        $checksumInvalid = [];

        foreach ($tokens as $token) {
            $clean = preg_replace('/[^A-Z0-9]/', '', $token) ?? '';
            if ($clean === '' || strlen($clean) < 10) {
                continue;
            }
            if (strlen($clean) === 11 && !preg_match('/^[A-Z]{4}\d{7}$/', $clean)) {
                $prefix4 = strtr(substr($clean, 0, 4), ['0' => 'O', '1' => 'I', '5' => 'S', '8' => 'B', '2' => 'Z']);
                $digits7 = strtr(substr($clean, 4, 7), ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'B' => '8']);
                $repaired = $prefix4 . $digits7;
                if (preg_match('/^[A-Z]{3}[UJZ]\d{7}$/', $repaired) && $this->isValidIso6346Checksum($repaired)) {
                    $clean = $repaired;
                }
            }

            if (preg_match('/^[A-Z]{4}\d{7}$/', $clean)) {
                $unique[$clean] = $clean;
                if ($this->isValidIso6346Checksum($clean)) {
                    $checksumValid[$clean] = $clean;
                } else {
                    $checksumInvalid[$clean] = $clean;
                }
            } else {
                $invalid[$clean] = $clean;
            }
        }

        return [
            'valid_numbers' => array_values($unique),
            'invalid_numbers' => array_values($invalid),
            'checksum_valid_numbers' => array_values($checksumValid),
            'checksum_invalid_numbers' => array_values($checksumInvalid),
        ];
    }

    /**
     * Verifikasi check digit ISO 6346 (digit ke-11) untuk nomor peti kemas 11 karakter.
     */
    protected function isValidIso6346Checksum(string $containerNo): bool
    {
        if (!preg_match('/^[A-Z]{4}\d{7}$/', $containerNo)) {
            return false;
        }
        $letterValues = [
            'A' => 10, 'B' => 12, 'C' => 13, 'D' => 14, 'E' => 15, 'F' => 16, 'G' => 17,
            'H' => 18, 'I' => 19, 'J' => 20, 'K' => 21, 'L' => 23, 'M' => 24, 'N' => 25,
            'O' => 26, 'P' => 27, 'Q' => 28, 'R' => 29, 'S' => 30, 'T' => 31, 'U' => 32,
            'V' => 34, 'W' => 35, 'X' => 36, 'Y' => 37, 'Z' => 38,
        ];
        $weightedSum = 0;
        for ($i = 0; $i < 10; $i++) {
            $ch = $containerNo[$i];
            $val = $i < 4 ? ($letterValues[$ch] ?? 0) : (int) $ch;
            $weightedSum += $val * (1 << $i);
        }
        $expected = ($weightedSum % 11) % 10;

        return $expected === (int) $containerNo[10];
    }

    /**
     * Peta kamus multi-bahasa (EN, ID, ZH, JA, KO, DE, FR, ES, IT) satuan barang ke kode CEISA.
     *
     * @return array<string, string>
     */
    protected function getInvoiceUnitMap(): array
    {
        return [
            'MT' => 'TNE', 'M/T' => 'TNE', 'METRIC TON' => 'TNE', 'METRIC TONS' => 'TNE',
            'TON' => 'TNE', 'TONS' => 'TNE', 'TONNE' => 'TNE', 'TONNEN' => 'TNE', 'TNE' => 'TNE',
            '吨' => 'TNE', '噸' => 'TNE', 'トン' => 'TNE', '톤' => 'TNE',
            'KG' => 'KGM', 'KGS' => 'KGM', 'KGM' => 'KGM', 'KILO' => 'KGM', 'KILOS' => 'KGM',
            'KILOGRAM' => 'KGM', 'KILOGRAMS' => 'KGM', '千克' => 'KGM', '公斤' => 'KGM', 'キロ' => 'KGM', '킬로그램' => 'KGM',
            'GR' => 'GRM', 'GRM' => 'GRM', 'GRAM' => 'GRM', 'GRAMS' => 'GRM', '克' => 'GRM', 'グラム' => 'GRM', '그램' => 'GRM',
            'LB' => 'LBR', 'LBS' => 'LBR', 'POUND' => 'LBR', 'POUNDS' => 'LBR', 'LBR' => 'LBR', '磅' => 'LBR',
            'PCS' => 'PCE', 'PC' => 'PCE', 'PCE' => 'PCE', 'PIECE' => 'PCE', 'PIECES' => 'PCE',
            'UNIT' => 'PCE', 'UNITS' => 'PCE', 'UNT' => 'PCE', 'EA' => 'PCE', 'EACH' => 'PCE',
            'NMB' => 'PCE', 'NOS' => 'PCE', 'C62' => 'PCE', 'BUAH' => 'PCE', 'BIJI' => 'PCE',
            'LEMBAR' => 'PCE', 'BATANG' => 'PCE', 'BTG' => 'PCE', 'KEPING' => 'PCE', 'POTONG' => 'PCE',
            'HELAI' => 'PCE', 'EKOR' => 'PCE', '个' => 'PCE', '個' => 'PCE', '件' => 'PCE', '枚' => 'PCE',
            '本' => 'PCE', '台' => 'PCE', '部' => 'PCE', '支' => 'PCE', '条' => 'PCE', '张' => 'PCE',
            '顆' => 'PCE', '粒' => 'PCE', '개' => 'PCE', '개입' => 'PCE', 'STCK' => 'PCE', 'STK' => 'PCE',
            'STÜCK' => 'PCE', 'STUCK' => 'PCE', 'PIÈCE' => 'PCE', 'PIÈCES' => 'PCE', 'PZA' => 'PCE',
            'PZ' => 'PCE', 'PEZZO' => 'PCE', 'PEZZI' => 'PCE', 'UND' => 'PCE', 'UNID' => 'PCE',
            'PACK' => 'PK', 'PACKS' => 'PK', 'PK' => 'PK', 'PKG' => 'PK', 'PKGS' => 'PK',
            'PACKAGE' => 'PK', 'PACKAGES' => 'PK', 'PAK' => 'PK', 'PAKS' => 'PK', 'PAKET' => 'PK',
            'PAQUET' => 'PK', 'PAQUETE' => 'PK', 'PACCO' => 'PK', '包' => 'PK', 'パック' => 'PK', '팩' => 'PK',
            'CTN' => 'CT', 'CTNS' => 'CT', 'CARTON' => 'CT', 'CARTONS' => 'CT', 'CT' => 'CT',
            'KARTON' => 'CT', 'DUS' => 'CT', 'DOS' => 'CT', 'KOLI' => 'CT', '箱' => 'CT',
            'カートン' => 'CT', '박스' => 'CT', '상자' => 'CT', 'CAJA' => 'CT', 'CAJAS' => 'CT', 'CARTONE' => 'CT',
            'BOX' => 'BX', 'BOXES' => 'BX', 'BX' => 'BX', 'KOTAK' => 'BX', 'PETI' => 'BX', '盒' => 'BX', 'ボックス' => 'BX',
            'BAG' => 'BG', 'BAGS' => 'BG', 'BG' => 'BG', 'KARUNG' => 'BG', 'SAK' => 'BG', 'KANTONG' => 'BG',
            '袋' => 'BG', 'バッグ' => 'BG', '포대' => 'BG',
            'SET' => 'SET', 'SETS' => 'SET', 'STEL' => 'SET', 'SETEL' => 'SET', '套' => 'SET',
            '組' => 'SET', 'セット' => 'SET', '세트' => 'SET', 'JUEGO' => 'SET', 'SATZ' => 'SET',
            'LTR' => 'LTR', 'LT' => 'LTR', 'LITER' => 'LTR', 'LITERS' => 'LTR', 'LITRE' => 'LTR', 'LITRES' => 'LTR',
            '升' => 'LTR', 'リットル' => 'LTR', '리터' => 'LTR',
            'ML' => 'MLT', 'MLT' => 'MLT', 'MILLILITER' => 'MLT', '毫升' => 'MLT',
            'MTR' => 'MTR', 'METER' => 'MTR', 'METERS' => 'MTR', 'METRE' => 'MTR', 'METRES' => 'MTR',
            '米' => 'MTR', 'メートル' => 'MTR', '미터' => 'MTR',
            'CM' => 'CMT', 'CMT' => 'CMT',
            'YD' => 'YRD', 'YDS' => 'YRD', 'YARD' => 'YRD', 'YARDS' => 'YRD', 'YRD' => 'YRD', '码' => 'YRD', 'ヤード' => 'YRD',
            'FT' => 'FOT', 'FOT' => 'FOT', 'FEET' => 'FOT', 'FOOT' => 'FOT', '英尺' => 'FOT',
            'CBM' => 'MTQ', 'M3' => 'MTQ', 'MTQ' => 'MTQ', 'CUBIC METER' => 'MTQ', '立方米' => 'MTQ', '立米' => 'MTQ',
            'SQM' => 'MTK', 'M2' => 'MTK', 'MTK' => 'MTK', 'SQUARE METER' => 'MTK', '平方米' => 'MTK', '平米' => 'MTK',
            'ROLL' => 'RO', 'ROLLS' => 'RO', 'RL' => 'RO', 'RO' => 'RO', 'ROL' => 'RO', 'GULUNG' => 'RO', 'GULUNGAN' => 'RO',
            '卷' => 'RO', '巻' => 'RO', '롤' => 'RO',
            'DRUM' => 'DR', 'DRUMS' => 'DR', 'DR' => 'DR', 'TONG' => 'DR', 'KALENG' => 'DR', 'TIN' => 'DR', 'TINS' => 'DR',
            'CAN' => 'DR', 'CANS' => 'DR', '桶' => 'DR', 'ドラム' => 'DR', '드럼' => 'DR',
            'BOTTLE' => 'BO', 'BOTTLES' => 'BO', 'BTL' => 'BO', 'BOTOL' => 'BO', '瓶' => 'BO',
            'PALLET' => 'PX', 'PALLETS' => 'PX', 'PLT' => 'PX', 'PAL' => 'PX', 'PX' => 'PX', 'PALET' => 'PX',
            'DOZ' => 'DZN', 'DZ' => 'DZN', 'DZN' => 'DZN', 'DOZEN' => 'DZN', 'DOZENS' => 'DZN', 'LUSIN' => 'DZN', 'LSN' => 'DZN',
            '打' => 'DZN', 'ダース' => 'DZN', '다스' => 'DZN',
            'PRS' => 'NPR', 'PR' => 'NPR', 'PAIR' => 'NPR', 'PAIRS' => 'NPR', 'NPR' => 'NPR', 'PASANG' => 'NPR', 'PSG' => 'NPR',
            '双' => 'NPR', '雙' => 'NPR', '足' => 'NPR', '켤레' => 'NPR', 'PAAR' => 'NPR', 'PAR' => 'NPR',
        ];
    }

    /**
     * Ekstrak Uraian, Kemasan, Qty, dan Satuan Asli dari segmen tengah baris item Invoice multi-bahasa.
     *
     * @return array{desc: string, pkg: ?int, qty: float, unit: ?string}
     */
    protected function extractInvoiceQuantityAndUnit(string $content, float $unitPrice = 0.0, float $totalPrice = 0.0): array
    {
        $unitKeys = array_keys($this->getInvoiceUnitMap());
        usort($unitKeys, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $unitAlt = implode('|', array_map(fn (string $k) => preg_quote($k, '/'), $unitKeys));

        // 1. "<desc> <packages> <qty> <unit>" (contoh: "JOSS PAPER 317 7,920 MT" / "PARAFFIN OIL 750 4.500 PCS" / "BARANG 20 100件")
        if (preg_match('/^(.*?)\s+(\d+)\s+([0-9][0-9\.,]*)\s*(' . $unitAlt . ')(?=$|\s|[\p{P}])/iu', $content, $m)) {
            return [
                'desc' => trim($m[1]),
                'pkg' => (int) $m[2],
                'qty' => $this->resolveInvoiceQtyWithPriceCheck($m[3], $unitPrice, $totalPrice),
                'unit' => strtoupper(trim($m[4])),
            ];
        }

        // 2. "<desc> <qty> <unit> <packages>" (jika Qty & Unit berada di depan jumlah kemasan)
        if (preg_match('/^(.*?)\s+([0-9][0-9\.,]*)\s*(' . $unitAlt . ')\s+(\d+)$/iu', $content, $m)) {
            return [
                'desc' => trim($m[1]),
                'pkg' => (int) $m[4],
                'qty' => $this->resolveInvoiceQtyWithPriceCheck($m[2], $unitPrice, $totalPrice),
                'unit' => strtoupper(trim($m[3])),
            ];
        }

        // 3. "<desc> <qty> <unit>" (tanpa kolom packages terpisah)
        if (preg_match('/^(.*?)\s+([0-9][0-9\.,]*)\s*(' . $unitAlt . ')(?=$|\s|[\p{P}])/iu', $content, $m)) {
            return [
                'desc' => trim($m[1]),
                'pkg' => null,
                'qty' => $this->resolveInvoiceQtyWithPriceCheck($m[2], $unitPrice, $totalPrice),
                'unit' => strtoupper(trim($m[3])),
            ];
        }

        // 4. Fallback: hanya angka Qty di akhir segmen tengah
        if (preg_match('/^(.*?)(?:[\t\s]+)(\d+(?:[.,]\d+)?)$/', $content, $qm)) {
            return [
                'desc' => trim($qm[1]),
                'pkg' => null,
                'qty' => $this->resolveInvoiceQtyWithPriceCheck($qm[2], $unitPrice, $totalPrice),
                'unit' => null,
            ];
        }

        return [
            'desc' => trim($content),
            'pkg' => null,
            'qty' => 1.0,
            'unit' => null,
        ];
    }

    /**
     * Disambiguasi angka 3-digit berpemisah koma/titik (misal "1,500" = 1500 US vs 1.500 EU, "7,920" = 7.92 MT)
     * menggunakan verifikasi silang Harga Satuan × Qty ≈ Total Amount apabila tersedia.
     */
    protected function resolveInvoiceQtyWithPriceCheck(string $rawQty, float $unitPrice, float $totalPrice): float
    {
        $parsed = $this->parseLocalizedNumber($rawQty);
        $clean = trim($rawQty);

        if ($unitPrice > 0.0 && $totalPrice > 0.0 && preg_match('/^\d{1,3}([,\.])\d{3}$/', $clean, $m)) {
            $sep = $m[1];
            $altVal = $sep === ','
                ? (float) str_replace(',', '', $clean)
                : (float) $clean;

            if ($altVal > 0.0 && abs($altVal - $parsed) > 1e-6) {
                $errParsed = abs(($parsed * $unitPrice) - $totalPrice) / max(1.0, $totalPrice);
                $errAlt = abs(($altVal * $unitPrice) - $totalPrice) / max(1.0, $totalPrice);
                if ($errAlt <= 0.02 && $errParsed > 0.15) {
                    return $altVal;
                }
            }
        }

        return $parsed;
    }

    /**
     * Normalisasi satuan barang ke kode standar CEISA (TNE, KGM, PCE, PK, CT, SET, LTR, MTR, dll.).
     */
    protected function normalizeSatuanCode(?string $rawUnit, string $fallback = 'PCE'): string
    {
        $u = mb_strtoupper(trim((string) ($rawUnit ?? '')), 'UTF-8');
        if ($u === '') {
            $res = mb_strtoupper(trim($fallback), 'UTF-8') ?: 'PCE';
            CeisaReference::ensureExists('satuan', $res);
            return $res;
        }

        $map = $this->getInvoiceUnitMap();
        $res = $map[$u] ?? mb_substr($u, 0, 5);
        if (preg_match('/^[A-Z0-9]{2,5}$/', $res)) {
            CeisaReference::ensureExists('satuan', $res);
        }

        return $res;
    }

    /**
     * Deduplikasi item kargo lintas dokumen (Invoice + Packing List + COO) agar tidak tumpang tindih,
     * sambil menjaga urutan asli Invoice.
     */
    protected function deduplicateCargoItems(array $items): array
    {
        if (count($items) <= 1) {
            return ['items' => array_values($items), 'duplicates_removed' => 0];
        }

        $merged = [];
        $duplicatesRemoved = 0;

        foreach ($items as $item) {
            $descKey = preg_replace('/\s+/', ' ', strtoupper(trim((string) ($item['uraian_barang'] ?? ''))));
            $hsKey = preg_replace('/[^0-9]/', '', (string) ($item['kode_hs'] ?? ''));
            $fobKey = number_format((float) ($item['nilai_fob'] ?? 0), 2, '.', '');
            $signature = md5("{$hsKey}|{$descKey}|{$fobKey}");

            if (isset($merged[$signature])) {
                $duplicatesRemoved++;
                // Lengkapi field yang masih kosong dari duplikat
                if ((float) ($merged[$signature]['berat_netto'] ?? 0) <= 0 && (float) ($item['berat_netto'] ?? 0) > 0) {
                    $merged[$signature]['berat_netto'] = (float) $item['berat_netto'];
                }
                if ((float) ($merged[$signature]['berat_bruto'] ?? 0) <= 0 && (float) ($item['berat_bruto'] ?? 0) > 0) {
                    $merged[$signature]['berat_bruto'] = (float) $item['berat_bruto'];
                }
                continue;
            }

            $merged[$signature] = $item;
        }

        $reindexed = [];
        $idx = 1;
        foreach ($merged as $m) {
            $m['nomor_urut'] = $idx++;
            $reindexed[] = $m;
        }

        return ['items' => $reindexed, 'duplicates_removed' => $duplicatesRemoved];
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

    /**
     * Parser tabel item generik dari CSV, Excel (tab/comma separated), atau teks PDF multi-kolom tanpa AI.
     *
     * @return array<int,array<string,mixed>>
     */
    protected function parseGenericStructuredRows(array $lines, string $jenisLayanan, array $packages, array $commercial): array
    {
        $items = [];
        $idx = 1;
        $headerMap = [];
        $unitMap = $this->getInvoiceUnitMap();

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || preg_match('/^(?:TOTAL|SUBTOTAL|GRAND|---)/i', $trimmed)) {
                continue;
            }
            // Abaikan baris alamat / header kotak B/L agar tidak dianggap item kargo saat B/L diproses terpisah
            if (preg_match('/\b(?:STREET|ROAD|DISTRICT|PROVINCE|PROVINSI|DESA|KELURAHAN|KECAMATAN|KODE\s+POS|JALAN|RAYA|AVENUE|EVERGREEN\s+SHIPPING|SHIPPING\s+AGENCY|BILL\s+OF\s+LADING|OCEAN\s+VESSEL|PORT\s+OF|ATTACHED\s+LIST|TERMS\s+OF\s+BILL)\b/iu', $trimmed)) {
                continue;
            }

            // Deteksi pemisah CSV / Pipe / Tab / Multi-Space (pdftotext -layout & WinRT spatial OCR)
            $cols = [];
            if (substr_count($trimmed, "\t") >= 2) {
                $cols = array_map('trim', explode("\t", $trimmed));
            } elseif (substr_count($trimmed, '|') >= 2) {
                $cols = array_map('trim', explode('|', $trimmed));
            } elseif (substr_count($trimmed, ';') >= 2) {
                $cols = array_map('trim', explode(';', $trimmed));
            } elseif (preg_match_all('/,(?!\d{2,3}(?:\s|$))/', $trimmed) >= 2) {
                $cols = array_map('trim', str_getcsv($trimmed));
            } else {
                if (preg_match('/^(?:INVOICE|BL|B\/L|DATE|ETA|ETD|PORT|VESSEL|VOYAGE|SHIPPER|CONSIGNEE|IMPORTER|EXPORTER|NOTIFY|PAGE)\b\s*[:#]/iu', $trimmed)) {
                    continue;
                }
                $spaceCols = preg_split('/\s{2,}/u', $trimmed) ?: [];
                $isTableHeader = (bool) preg_match('/^(?:NO\.?|ITEM|POS|SEQ|DESCRIPTION|URAIAN|COMMODITY|GOODS|品名|品目|품명)\b/iu', $trimmed);
                if (count($spaceCols) >= 3 && ($isTableHeader || !empty($headerMap) || preg_match('/\d/', (string) end($spaceCols)))) {
                    $cols = array_map('trim', $spaceCols);
                }
            }

            if (count($cols) < 3) {
                continue;
            }

            // Deteksi baris header multi-bahasa untuk pemetaan kolom QTY, UNIT/SATUAN, DESCRIPTION, AMOUNT
            if (preg_match('/^(?:NO\.?|ITEM|POS|序号|番号|번호|DESCRIPTION|URAIAN|品名|品目|품명)/iu', $trimmed)) {
                foreach ($cols as $cIdx => $hRaw) {
                    $h = mb_strtolower(trim($hRaw), 'UTF-8');
                    if (preg_match('/^(?:desc|uraian|goods|commodity|nama\s*barang|品名|货物|品目|품명|waren|désignation|descrip)/u', $h)) {
                        $headerMap['desc'] = $cIdx;
                    } elseif (preg_match('/^(?:qty|quantity|jumlah(?!\s*(?:kemasan|harga))|kuantitas|数量|數量|수량|menge|quantit|cantidad)/u', $h)) {
                        $headerMap['qty'] = $cIdx;
                    } elseif (preg_match('/^(?:unit|uom|satuan|单位|單位|単位|단위|einheit|unit[ée]|unidad)/u', $h)) {
                        $headerMap['unit'] = $cIdx;
                    } elseif (preg_match('/^(?:pkg|pack|packages|kemasan|ctn|ctns|件数|箱数|梱包|포장)/u', $h)) {
                        $headerMap['pkg'] = $cIdx;
                    } elseif (preg_match('/^(?:total|amount|total\s*amount|total\s*price|nilai|harga\s*total|金额|总价|金額|금액|betrag|montant|importe)/u', $h)) {
                        $headerMap['amount'] = $cIdx;
                    }
                }
                continue;
            }

            // Jika kolom terpetakan dari header, baca langsung dari kolom QTY & SATUAN Invoice
            $desc = isset($headerMap['desc'], $cols[$headerMap['desc']]) ? trim($cols[$headerMap['desc']]) : null;
            $explicitHs = null;
            $detectedUnit = isset($headerMap['unit'], $cols[$headerMap['unit']]) ? trim($cols[$headerMap['unit']]) : null;
            $explicitQty = isset($headerMap['qty'], $cols[$headerMap['qty']]) ? $this->parseLocalizedNumber($cols[$headerMap['qty']]) : null;
            $explicitPkg = isset($headerMap['pkg'], $cols[$headerMap['pkg']]) ? (int) round($this->parseLocalizedNumber($cols[$headerMap['pkg']])) : null;
            $explicitAmount = isset($headerMap['amount'], $cols[$headerMap['amount']]) ? $this->parseLocalizedNumber($cols[$headerMap['amount']]) : null;

            $numbers = [];
            foreach ($cols as $cIdx => $col) {
                $trimmedCol = trim($col);
                if (!$explicitHs && preg_match('/^([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})$/', $trimmedCol, $hm)) {
                    $explicitHs = $hm[1];
                    continue;
                }
                $upperCol = mb_strtoupper($trimmedCol, 'UTF-8');
                if (!$detectedUnit && isset($unitMap[$upperCol])) {
                    $detectedUnit = $upperCol;
                    continue;
                }
                if (!$detectedUnit && preg_match('/^([0-9][0-9\.,]*)\s*([^\d\s,\.]{1,12})$/u', $trimmedCol, $qum)) {
                    $candUnit = mb_strtoupper(trim($qum[2]), 'UTF-8');
                    if (isset($unitMap[$candUnit])) {
                        $detectedUnit = $candUnit;
                        if ($explicitQty === null) {
                            $explicitQty = $this->parseLocalizedNumber($qum[1]);
                        }
                        continue;
                    }
                }
                $cleanNum = preg_replace('/[^\d,\.\-]/', '', $trimmedCol) ?? '';
                if ($cleanNum !== '' && preg_match('/\d/', $cleanNum)) {
                    $numbers[] = $this->parseLocalizedNumber($cleanNum);
                } elseif (!$desc && preg_match('/[\p{L}]{2,}/u', $trimmedCol) && !preg_match('/^\d+$/', $trimmedCol)) {
                    $desc = $trimmedCol;
                }
            }

            if (!$desc || (empty($numbers) && $explicitQty === null)) {
                continue;
            }

            // Jika kolom pertama adalah nomor urut item dan ada >= 2 angka, angka pertama adalah nomor urut
            if (is_numeric($cols[0]) && count($numbers) >= 2 && (int) $cols[0] === $idx) {
                array_shift($numbers);
            }

            $qty = ($explicitQty !== null && $explicitQty > 0) ? $explicitQty : max(1.0, (float) ($numbers[0] ?? 1));
            $fob = ($explicitAmount !== null && $explicitAmount > 0)
                ? $explicitAmount
                : (count($numbers) >= 2 ? (float) end($numbers) : round(($commercial['value'] ?? 0) / max(1, count($lines)), 2));
            $nw = count($numbers) >= 3 ? (float) $numbers[1] : round(max(0, ($packages['total_netto'] ?? 0) / 10), 2);
            $gw = max($nw, count($numbers) >= 4 ? (float) $numbers[2] : round($nw * 1.05, 2));

            $classified = $explicitHs
                ? $this->hsCodeService->getTariffAndLartas(preg_replace('/[^0-9]/', '', $explicitHs))
                : $this->hsCodeService->classifyCommodity($desc, $jenisLayanan);
            $defaultPpnRate = TaxRule::activeRate('PPN_UMUM', null, 11.0);
            $originCountry = ($jenisLayanan === 'EKSPORT_BC30')
                ? 'ID'
                : strtoupper(trim((string) ($commercial['exporter_country'] ?? '')));

            $items[] = [
                'nomor_urut' => $idx++,
                'uraian_barang' => strtoupper($desc),
                'kode_hs' => mb_substr((string) ($explicitHs ?: ($classified['code'] ?? '')), 0, 20) ?: null,
                'hs_confidence_score' => $classified['confidence_score'] ?? 0.90,
                'hs_legal_basis' => mb_substr((string) ($classified['legal'] ?? 'Rule Engine BTKI 2022'), 0, 250),
                'negara_asal' => mb_substr($originCountry, 0, 10),
                'jumlah_kemasan' => $explicitPkg ?: max(1, (int) round($qty)),
                'jumlah_satuan' => (float) $qty,
                'jenis_kemasan' => $this->normalizeKemasanCode($packages['jenis_kemasan'] ?? 'PK'),
                'satuan_barang' => $this->normalizeSatuanCode($detectedUnit, (string) ($classified['satuan'] ?? 'PCE')),
                'satuan_cipl' => ($detectedUnit !== null && trim((string) $detectedUnit) !== '') ? mb_strtoupper(trim((string) $detectedUnit), 'UTF-8') : null,
                'berat_netto' => $nw,
                'berat_bruto' => $gw,
                'nilai_fob' => $fob,
                'tarif_bm_persen' => $classified['bm'] ?? 0.0,
                'tarif_ppn_persen' => $classified['ppn'] ?? $defaultPpnRate,
                'tarif_pph_persen' => $classified['pph'] ?? 2.5,
                'has_lartas' => $classified['has_lartas'] ?? false,
                'lartas_info' => $classified['lartas'] ?? 'Non-Lartas',
                'required_documents' => $classified['required_documents'] ?? [],
            ];

            if ($idx > 200) {
                break;
            }
        }

        return $items;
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
