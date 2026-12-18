<?php

namespace App\Services\Ceisa;

use App\Models\CeisaReference;
use Carbon\Carbon;

class CustomsDocumentClassifierService
{
    /**
     * Seluruh kode dokumen SKA / Certificate of Origin CEISA 4.0.
     *
     * @var array<int, string>
     */
    public const SKA_CODES = ['860', '861', '863', '864', '865'];

    /**
     * Seluruh kode perizinan Lartas / instansi teknis K/L CEISA 4.0.
     *
     * @var array<int, string>
     */
    public const LARTAS_CODES = [
        '810', '814', '820', '831', '852', '853', '854', '856', '857', '858',
        '862', '872', '880', '882', '885', '888', '943', '944', '951', '952',
        '956', '958', '959',
    ];

    /**
     * Seluruh kode dokumen fasilitas / SKEP kepabeanan & perpajakan CEISA 4.0.
     *
     * @var array<int, string>
     */
    public const FACILITY_CODES = ['911', '912', '913', '914', '915', '916'];

    /**
     * Seluruh kode dokumen mutu, COA, & spesifikasi barang CEISA 4.0.
     *
     * @var array<int, string>
     */
    public const TECHNICAL_SPEC_CODES = [
        '800', '801', '802', '803', '804', '805', '806', '807', '808', '809', '815',
    ];

    /**
     * Peta lengkap penempatan terintegrasi seluruh 72 jenis dokumen pelengkap CEISA 4.0 ke PIB (BC 2.0) & PEB (BC 3.0).
     *
     * @return array<string, array{
     *     kode: string,
     *     label: string,
     *     group: string,
     *     pib_section: string,
     *     peb_section: string,
     *     pib_fields: array<int, string>,
     *     peb_fields: array<int, string>,
     *     auto_link_barang: bool,
     *     is_lartas: bool,
     *     is_facility: bool,
     *     is_ska: bool,
     *     badge_color: string
     * }>
     */
    public static function placementMap(): array
    {
        $catalog = CeisaReference::groupedDokumenCatalog();
        $map = [];

        foreach ($catalog as $groupName => $items) {
            foreach ($items as $rawKode => $label) {
                $kode = (string) $rawKode;
                $map[$kode] = self::buildPlacementEntry($kode, (string) $label, (string) $groupName);
            }
        }

        return $map;
    }

    /**
     * Ambil ringkasan katalog resmi untuk satu kode dokumen CEISA 4.0 (null jika kode tidak dikenal).
     *
     * @return array{kode:string,label:string,category:string,slot:string}|null
     */
    public static function catalog(string $kode): ?array
    {
        $clean = trim($kode);
        if ($clean === '') {
            return null;
        }
        $names = CeisaReference::dokumenNameMap();
        if (!isset($names[$clean])) {
            return null;
        }

        return [
            'kode' => $clean,
            'label' => (string) $names[$clean],
            'category' => CeisaReference::dokumenCategoryLabel($clean),
            'slot' => self::mapKodeToShipmentSlot($clean),
        ];
    }

    /**
     * Resolusi kode fasilitas tarif preferensi resmi CEISA 4.0 / INSW (dokumen[].kodeFasilitas)
     * berdasarkan jenis skema FTA / Form SKA (PMK 35/2023 & Portal INSW).
     */
    public function resolveFacilityCodeFromFormType(?string $formType, ?string $refNo = null, string $text = '', string $fileName = ''): ?string
    {
        $haystack = strtoupper(trim("{$fileName} {$formType} {$refNo} " . mb_substr($text, 0, 2500)));
        if ($haystack === '') {
            return null;
        }

        if (preg_match('/\b(FORM[\s_\-]*E|FORME|ACFTA|ASEAN[\-\s]*CHINA)\b/i', $haystack)
            || ($refNo !== null && preg_match('/^E\d{2}[A-Z0-9]{8,20}$/i', trim($refNo)))) {
            return '54'; // ACFTA (ASEAN-China)
        }
        if (preg_match('/\b(FORM[\s_\-]*D|ATIGA|ASEAN\s+TRADE\s+IN\s+GOODS)\b/i', $haystack)) {
            return '06'; // ATIGA (ASEAN)
        }
        if (preg_match('/\b(IK[\-\s]*CEPA|IKCEPA|INDONESIA[\-\s]*KOREA\s+CEPA)\b/i', $haystack)) {
            return '72'; // IK-CEPA
        }
        if (preg_match('/\b(FORM[\s_\-]*AK|AKFTA|ASEAN[\-\s]*KOREA)\b/i', $haystack)) {
            return '55'; // AKFTA
        }
        if (preg_match('/\b(FORM[\s_\-]*IJ|IJEPA|INDONESIA[\-\s]*JAPAN)\b/i', $haystack)) {
            return '56'; // IJEPA
        }
        if (preg_match('/\b(FORM[\s_\-]*AI|AIFTA|ASEAN[\-\s]*INDIA)\b/i', $haystack)) {
            return '57'; // AIFTA
        }
        if (preg_match('/\b(FORM[\s_\-]*AANZ|AANZFTA|ASEAN[\-\s]*AUSTRALIA)\b/i', $haystack)) {
            return '58'; // AANZFTA
        }
        if (preg_match('/\b(IP[\-\s]*PTA|IPPTA|INDONESIA[\-\s]*PAKISTAN)\b/i', $haystack)) {
            return '59'; // IP-PTA
        }
        if (preg_match('/\b(IA[\-\s]*CEPA|IACEPA|INDONESIA[\-\s]*AUSTRALIA)\b/i', $haystack)) {
            return '65'; // IA-CEPA
        }
        if (preg_match('/\b(IM[\-\s]*PTA|IMPTA|MOZAMBIQUE)\b/i', $haystack)) {
            return '66'; // IM-PTA
        }
        if (preg_match('/\b(RCEP|REGIONAL\s+COMPREHENSIVE\s+ECONOMIC)\b/i', $haystack)) {
            return '69'; // RCEP
        }
        if (preg_match('/\b(FORM[\s_\-]*AJ|AJCEP)\b/i', $haystack)) {
            return '53'; // AJCEP
        }

        return null;
    }

    /**
     * Tentukan kode SKA resmi CEISA 4.0 & INSW:
     * - 860 = Electronic Certificate of Origin (e-COO / e-Form E China / e-Form D / e-Form AK / e-SKA INSW)
     * - 861 = Certificate of Origin (COO / SKA Manual / Hardcopy non-elektronik)
     *
     * Sesuai regulasi DJBC CEISA 4.0, INSW Tracking e-COO, & PMK 35/2023:
     * Form E China (ACFTA / GACC / CCPIT, format ref E26...) wajib menggunakan kode 860 (e-COO) + kodeFasilitas 54,
     * sedangkan COO manual/umum non-elektronik wajib 861 agar tidak ditolak validasi INSW.
     */
    public function resolveCooCodeFromMetadata(?string $formType, ?string $refNo = null, string $text = '', string $fileName = ''): string
    {
        $haystack = strtoupper(trim("{$fileName} {$formType} {$refNo} " . mb_substr($text, 0, 5000)));
        if ($haystack === '') {
            return '861';
        }

        $explicitElectronic = (bool) preg_match(
            '/\b(E[\-]?COO|ECOO|ELECTRONIC\s+CERTIFICATE\s+OF\s+ORIGIN|E[\-]?FORM\s*[EDAK]?|EFORM|E[\-]?SKA|ESKA|INATRADE\s+SKA|INSW\s+E[\-]?COO|ASW\s+E[\-]?FORM|E[\-]CO\s+ASEAN|ISSUED\s+ELECTRONICALLY|ELECTRONICALLY\s+SIGNED|QR\s*CODE\s+VERIF|ORIGIN\.CUSTOMS\.GOV\.CN|CHECK\.ECIQ\.CN|SWAPP\.SINGLEWINDOW\.CN|CCPIT\.ORG|E\-SKA\.KEMENDAG\.GO\.ID)\b/i',
            $haystack
        );

        $explicitManual = (bool) preg_match(
            '/\b(MANUAL[\s_\-]*(?:COO|SKA|FORM)|HARDCOPY|HARD\s+COPY|PAPER[\s_\-]*(?:COO|BASED)|NON[\-\s]*ELECTRONIC|PHYSICAL\s+COO|ORIGINAL\s+BLUE\s+PAPER)\b/i',
            $haystack
        );

        if ($explicitManual && !$explicitElectronic) {
            return '861';
        }

        if ($explicitElectronic) {
            return '860';
        }

        // Form E / ACFTA (China–Indonesia): di CEISA 4.0 & INSW pertukaran e-Form E (GACC/CCPIT, prefix FE / ref E26...) berstatus 860 (e-COO)
        $isChinaFormE = (bool) preg_match('/\b(FORM[\s_\-]*E|FORME|FE|ACFTA|ASEAN[\-\s]*CHINA\s+FREE\s+TRADE|GENERAL\s+ADMINISTRATION\s+OF\s+CUSTOMS|CHINA\s+COUNCIL\s+FOR\s+THE\s+PROMOTION|E\d{2}[A-Z0-9]{8,20})\b/i', $haystack)
            || ($refNo !== null && preg_match('/^E\d{2}[A-Z0-9]{8,20}$/i', trim($refNo)));
        if ($isChinaFormE) {
            return '860';
        }

        // Default untuk COO umum / Chamber of Commerce / Form AI / Form IJ manual / Form D/AK non-elektronik
        return '861';
    }

    /**
     * Ambil informasi penempatan PIB & PEB untuk satu kode dokumen.
     *
     * @return array{
     *     kode: string,
     *     label: string,
     *     group: string,
     *     pib_section: string,
     *     peb_section: string,
     *     pib_fields: array<int, string>,
     *     peb_fields: array<int, string>,
     *     auto_link_barang: bool,
     *     is_lartas: bool,
     *     is_facility: bool,
     *     is_ska: bool,
     *     badge_color: string
     * }
     */
    public static function placementFor(string $kode): array
    {
        $clean = trim($kode);
        $map = self::placementMap();
        if (isset($map[$clean])) {
            return $map[$clean];
        }

        return self::buildPlacementEntry(
            $clean ?: '999',
            CeisaReference::dokumenNameMap()[$clean] ?? 'Dokumen Pelengkap Pabean Lainnya',
            'Legalitas & Dokumen Pendukung Lainnya'
        );
    }

    /**
     * Klasifikasi deterministik 1 berkas dokumen ke salah satu dari 72 jenis dokumen CEISA 4.0,
     * lengkap dengan ekstraksi nomor, tanggal, slot penyimpanan, metadata penempatan PIB/PEB, & field terstruktur.
     *
     * @return array{
     *     kode_dokumen: string,
     *     label: string,
     *     category: string,
     *     slot: string,
     *     bundle_doc_type: string,
     *     nomor_dokumen: string,
     *     tanggal_dokumen: string,
     *     confidence: int,
     *     placement: array<string, mixed>,
     *     extracted_fields: array<string, mixed>
     * }
     */
    public function classify(string $fileName, string $text = '', bool $isExport = false): array
    {
        $upperFile = strtoupper($fileName);
        $baseStem = pathinfo($fileName, PATHINFO_FILENAME);
        $cleanStem = strtoupper(trim((string) preg_replace('/[_\-.]+/', ' ', $baseStem)));
        $upperText = strtoupper(mb_substr($text, 0, 12000));
        $headText = strtoupper(mb_substr($text, 0, 1500));
        $titleText = strtoupper(mb_substr(trim($text), 0, 450));

        $scores = [];
        foreach (self::detectionDefinitions($isExport) as $kode => $def) {
            $score = 0;

            foreach ($def['file_phrases'] as [$pattern, $weight]) {
                if (@preg_match($pattern, $cleanStem) === 1 || @preg_match($pattern, $upperFile) === 1) {
                    $score += $weight;
                }
            }

            if ($upperText !== '') {
                foreach ($def['text_phrases'] as [$pattern, $weight]) {
                    if (@preg_match($pattern, $titleText) === 1) {
                        $score += $weight + 25; // Judul utama dokumen di 450 karakter pertama punya prioritas tertinggi
                    } elseif (@preg_match($pattern, $headText) === 1) {
                        $score += $weight + 15; // Header dokumen punya bobot lebih kuat daripada referensi kaki halaman
                    } elseif (@preg_match($pattern, $upperText) === 1) {
                        $score += $weight;
                    }
                }
            }

            if ($score > 0) {
                $scores[$kode] = $score;
            }
        }

        // Terapkan aturan disambiguasi khusus agar sub-jenis lebih spesifik & judul dokumen utama menang atas referensi silang di isi teks
        $combined = trim($cleanStem . ' ' . $headText);
        $titleZone = trim($cleanStem . ' ' . $titleText);
        $allCombined = trim($cleanStem . ' ' . $upperText);

        // 0. Proteksi Judul Dokumen Utama (Title-Zone Guard) agar referensi "Invoice No:", "P/O No:", "NIB:", "T/T" di kotak consignee/payment tidak membajak klasifikasi
        $titleIsPackingList = (bool) preg_match('/\b(PACKING\s+LIST|PACKING\s*&\s*WEIGHT\s+LIST|装箱单|装货单|パッキングリスト)\b/i', $titleZone)
            && !preg_match('/\b(COMMERCIAL\s+INVOICE\s*(?:&|AND|\/)\s*PACKING\s+LIST)\b/i', $titleZone);
        $titleIsCommercialInvoice = (bool) preg_match('/\b(COMMERCIAL\s+INVOICE|商业发票)\b/i', $titleZone)
            && !$titleIsPackingList
            && !preg_match('/\b(PROFORMA\s+INVOICE|DEBIT\s+NOTE|CREDIT\s+NOTE|FAKTUR\s+PAJAK)\b/i', $titleZone);
        $titleIsBillOfLading = (bool) preg_match('/\b(BILL\s+OF\s+LADING|OCEAN\s+BILL\s+OF\s+LADING|HOUSE\s+BILL\s+OF\s+LADING|MASTER\s+BILL\s+OF\s+LADING|KONOSEMEN)\b/i', $titleZone);
        $titleIsCoo = (bool) preg_match('/\b(CERTIFICATE\s+OF\s+ORIGIN|ELECTRONIC\s+CERTIFICATE\s+OF\s+ORIGIN|FORM[\s_\-]*E|FORME|ACFTA|ATIGA|FORM[\s_\-]*D|FORM[\s_\-]*AK|FORM[\s_\-]*AI|FORM[\s_\-]*IJ|E[\-]?COO|ECOO)\b/i', $titleZone);

        if ($titleIsPackingList) {
            $scores['217'] = ($scores['217'] ?? 0) + 95;
            // Referensi "Commercial Invoice No: ..." di dalam header Packing List bukan berarti berkas ini adalah Invoice 380
            if (isset($scores['380']) && !preg_match('/\b(INV|INVOICE)\b/i', $cleanStem)) {
                $scores['380'] = max(0, $scores['380'] - 80);
            }
        }
        if ($titleIsCommercialInvoice) {
            $scores['380'] = ($scores['380'] ?? 0) + 90;
            // Referensi P/O No, NIB/API Importir, Payment T/T atau L/C di badan Invoice tidak boleh membajak 380
            foreach (['331', '454', '465', '920', '383', '384'] as $incidentalCode) {
                if (isset($scores[$incidentalCode]) && !preg_match('/\b(PURCHASE[_\s-]*ORDER|TELEGRAPHIC|MT103|LETTER[_\s-]*OF[_\s-]*CREDIT|NIB|OSS|DEBIT[_\s-]*NOTE|CREDIT[_\s-]*NOTE)\b/i', $cleanStem)) {
                    $scores[$incidentalCode] = max(0, $scores[$incidentalCode] - 90);
                }
            }
        }
        if ($titleIsBillOfLading || $titleIsPackingList || $titleIsCoo) {
            // Referensi NIB/API Importir atau P/O No di kotak Consignee B/L, PL, atau Form E bukan dokumen NIB (920) atau PO (331)
            foreach (['920', '331', '454', '465'] as $incidentalCode) {
                if (isset($scores[$incidentalCode]) && !preg_match('/\b(NIB|OSS|PURCHASE[_\s-]*ORDER|TELEGRAPHIC|LETTER[_\s-]*OF[_\s-]*CREDIT)\b/i', $cleanStem)) {
                    $scores[$incidentalCode] = max(0, $scores[$incidentalCode] - 90);
                }
            }
        }

        // 1. Proforma Invoice (325), Debit Note (383), Credit Note (384), Faktur Pajak (388) vs Commercial Invoice (380)
        if (isset($scores['325']) && preg_match('/\b(PROFORMA\s+INVOICE|PRO\s*FORMA|P\/I)\b/i', $combined)) {
            $scores['325'] += 80;
        }
        if (isset($scores['383']) && preg_match('/\b(DEBIT\s+NOTE|NOTA\s+DEBET)\b/i', $titleZone)) {
            $scores['383'] += 80;
        }
        if (isset($scores['384']) && preg_match('/\b(CREDIT\s+NOTE|NOTA\s+KREDIT)\b/i', $titleZone)) {
            $scores['384'] += 80;
        }
        if (isset($scores['388']) && preg_match('/\b(FAKTUR\s+PAJAK|E\-?FAKTUR|NSFP|PPN\s+TERUTANG)\b/i', $combined)) {
            $scores['388'] += 80;
        }

        // 2. Dokumen Pengangkutan & Manifes: Master vs House vs Sea Waybill vs Manifest vs NOA vs DO vs Booking vs CLP
        if (isset($scores['704']) && preg_match('/\b(MASTER\s+BILL\s+OF\s+LADING|MASTER\s+B\/L|MASTER\s+BL|MBL)\b/i', $allCombined)) {
            $scores['704'] += 75;
        }
        if (isset($scores['741']) && preg_match('/\b(MASTER\s+AIR\s+WAYBILL|MASTER\s+AWB|MAWB)\b/i', $allCombined)) {
            $scores['741'] += 75;
        }
        // Sea Waybill (706): hanya menang jika benar-benar Sea Waybill / SWB / Express Release (bukan sekadar cap "COPY NON-NEGOTIABLE" pada B/L biasa)
        if (isset($scores['706']) && preg_match('/\b(SEA\s+WAYBILL|SEAWAY\s*BILL|SWB|EXPRESS\s+RELEASE\s+(?:B\/L|BILL)|NON[\-\s]*NEGOTIABLE\s+SEA\s+WAYBILL)\b/i', $allCombined)) {
            $scores['706'] += 75;
        } elseif (isset($scores['706']) && $titleIsBillOfLading && !preg_match('/\b(SEA\s+WAYBILL|SEAWAY\s*BILL|SWB|EXPRESS\s+RELEASE)\b/i', $allCombined)) {
            $scores['706'] = max(0, $scores['706'] - 80);
        }
        $isHouseManifest = (bool) preg_match('/\b(HOUSE\s+MANIFEST|CONSOLIDATION\s+MANIFEST|BREAKBULK\s+MANIFEST|POS\s+MASTER\s+BC\s*1\.?1|POS[\s_]*BC[\s\._]*1\.?1)\b/i', $allCombined);
        if (isset($scores['714']) && $isHouseManifest) {
            $scores['714'] += 120;
        }
        if (isset($scores['785']) && preg_match('/\b(CARGO\s+MANIFEST|DAFTAR\s+MUATAN\s+KAPAL)\b/i', $allCombined) && !preg_match('/\b(BC\s*1\.?1|INWARD\s+MANIFEST|OUTWARD\s+MANIFEST)\b/i', $allCombined)) {
            $scores['785'] += 45;
        }
        if (isset($scores['707']) && !$isHouseManifest && preg_match('/\b(INWARD\s+MANIFEST|OUTWARD\s+MANIFEST|BC\s*1\.?1|BC11)\b/i', $allCombined)) {
            $scores['707'] += 70;
        }

        // 3. Weight List / Cert of Weight (804) vs Packing List (217)
        if (isset($scores['804']) && preg_match('/\b(CERTIFICATE\s+OF\s+WEIGHT|WEIGHT\s+CERTIFICATE|SURAT\s+KETERANGAN\s+TIMBANG)\b/i', $combined)) {
            $scores['804'] += 65;
        }

        // 4. Karantina spesifik (862 Phyto, 856 Ikan/KKP, 943 KH-5, 944 KH-7, 951 HC) menang atas 831 umum
        foreach (['862', '856', '943', '944', '951'] as $specQuarCode) {
            if (isset($scores[$specQuarCode])) {
                $scores[$specQuarCode] += 55;
            }
        }

        // 5. LS Ekspor (880) vs LS Impor (814 / 958) & V-Legal (854)
        if ($isExport && isset($scores['814']) && !isset($scores['880'])) {
            $scores['880'] = $scores['814'] + 25;
        }
        if ($isExport && isset($scores['880']) && preg_match('/\b(LAPORAN\s+SURVEYOR|SURVEYOR\s+REPORT|LS\s+EKSPOR)\b/i', $allCombined)) {
            $scores['880'] += 40;
        }
        if (isset($scores['854']) && preg_match('/\b(V[\-\s]*LEGAL|SVLK|FLEGT)\b/i', $allCombined)) {
            $scores['854'] += 60;
        }

        // 6. SKEP spesifik (912 Masterlist, 913 KITE, 914 KB/KEK/TPB, 915 SKB, 916 PKSI) menang atas 911 umum
        foreach (['912', '913', '914', '915', '916'] as $specSkepCode) {
            if (isset($scores[$specSkepCode])) {
                $scores[$specSkepCode] += 55;
            }
        }

        // 7. SKA / COO disambiguasi CEISA 4.0 & INSW:
        //    - 864 Origin Declaration, 865 Back-to-Back, 863 Non-Pref menang atas 860/861 jika eksplisit
        //    - Antara 860 (e-COO / e-Form E) vs 861 (COO Manual): tentukan secara deterministik melalui resolveCooCodeFromMetadata()
        if (isset($scores['864']) && preg_match('/\b(INVOICE\s+DECLARATION|ORIGIN\s+DECLARATION|SELF[\-\s]*CERTIFICATION)\b/i', $allCombined)) {
            $scores['864'] += 75;
        }
        if (isset($scores['865']) && preg_match('/\b(BACK[\-\s]*TO[\-\s]*BACK|MOVEMENT\s+CERTIFICATE|EUR\.?1)\b/i', $allCombined)) {
            $scores['865'] += 75;
        }
        if (isset($scores['863']) && preg_match('/\b(NON[\-\s]*PREFEREN|SKA\s+UMUM|CERTIFICATE\s+OF\s+ORIGIN\s+NON)\b/i', $allCombined)) {
            $scores['863'] += 75;
        }
        $hasSpecificSkaSubType = (bool) (
            (isset($scores['864']) && preg_match('/\b(INVOICE\s+DECLARATION|ORIGIN\s+DECLARATION|SELF[\-\s]*CERTIFICATION|ORIGIN[_\s-]*DECL|INVOICE[_\s-]*DECL)\b/i', $allCombined))
            || (isset($scores['865']) && preg_match('/\b(BACK[\-\s]*TO[\-\s]*BACK|MOVEMENT\s+CERTIFICATE|EUR\.?1|BACK[_\s-]*TO[_\s-]*BACK|MOVEMENT[_\s-]*CERT)\b/i', $allCombined))
            || (isset($scores['863']) && preg_match('/\b(NON[\-\s]*PREFEREN|SKA\s+UMUM|CERTIFICATE\s+OF\s+ORIGIN\s+NON|SKA[_\s-]*NON|NON[_\s-]*PREF)\b/i', $allCombined))
        );
        if (!$hasSpecificSkaSubType && (isset($scores['860']) || isset($scores['861']))) {
            $skaBaseScore = max((int) ($scores['860'] ?? 0), (int) ($scores['861'] ?? 0));
            $refCand = null;
            if (preg_match('/\b(E\d{2}[A-Z0-9]{8,20})\b/i', $allCombined, $refM)) {
                $refCand = strtoupper($refM[1]);
            }
            $resolvedSka = $this->resolveCooCodeFromMetadata(null, $refCand, $text, $fileName);
            if ($resolvedSka === '860') {
                $scores['860'] = $skaBaseScore + 35;
                if (isset($scores['861'])) {
                    $scores['861'] = max(0, $skaBaseScore - 10);
                }
            } else {
                $scores['861'] = $skaBaseScore + 35;
                if (isset($scores['860'])) {
                    $scores['860'] = max(0, $skaBaseScore - 10);
                }
            }
        }

        // 8. Lindungi dokumen spesialis (COA 800, Spec 801, Brosur 802, MSDS 803, MTC 806, Manifest 707, DO 640, NOA 750, SKEP, Lartas, NIB 920)
        //    dari penyebutan referensi "Invoice No" / "B/L No" di dalam teks isi dokumen
        $specializedHighCodes = [
            '800', '801', '802', '803', '804', '805', '806', '807', '808', '809', '815',
            '707', '714', '785', '640', '750', '760', '743', '666', '430', '465', '454', '410', '111',
            '315', '325', '331', '383', '384', '388',
            '810', '814', '820', '831', '852', '853', '854', '856', '857', '858', '862', '872', '880', '882', '885', '888', '943', '944', '951', '952', '956', '958', '959',
            '911', '912', '913', '914', '915', '916',
            '920', '921', '922', '923',
        ];
        foreach ($specializedHighCodes as $sc) {
            if (isset($scores[$sc]) && $scores[$sc] >= 80) {
                if (isset($scores['380']) && !$titleIsCommercialInvoice && !preg_match('/\b(COMMERCIAL\s+INVOICE)\b/i', $cleanStem . ' ' . mb_substr($headText, 0, 200))) {
                    $scores['380'] = max(0, $scores['380'] - 45);
                }
                if (isset($scores['705']) && !$titleIsBillOfLading && !preg_match('/\b(BILL\s+OF\s+LADING|HOUSE\s+B\/L|HBL)\b/i', $cleanStem . ' ' . mb_substr($headText, 0, 200))) {
                    $scores['705'] = max(0, $scores['705'] - 45);
                }
            }
        }

        // Pilih skor tertinggi dengan tie-breaker urutan prioritas definisi
        $bestKode = '999';
        $bestScore = 0;
        foreach ($scores as $kode => $sc) {
            if ($sc > $bestScore) {
                $bestScore = $sc;
                $bestKode = (string) $kode;
            }
        }

        $catalogNames = CeisaReference::dokumenNameMap();
        $label = $catalogNames[$bestKode] ?? ($isExport ? 'Dokumen Pelengkap Ekspor' : 'Dokumen Pelengkap Pabean');
        $placement = self::placementFor($bestKode);

        $nomor = $this->extractDocumentNumber($bestKode, $fileName, $text);
        $tanggal = $this->extractDocumentDate($bestKode, $fileName, $text);
        $extractedFields = $this->extractStructuredFields($bestKode, $text, $fileName, $isExport);
        if (!empty($extractedFields['override_nomor'])) {
            $nomor = (string) $extractedFields['override_nomor'];
        }
        if (!empty($extractedFields['override_tanggal'])) {
            $tanggal = (string) $extractedFields['override_tanggal'];
        }
        unset($extractedFields['override_nomor'], $extractedFields['override_tanggal']);

        $confidence = $bestKode === '999'
            ? 45
            : min(99, max(65, (int) round(60 + min(39, $bestScore / 3.5))));

        return [
            'kode_dokumen' => $bestKode,
            'label' => $label,
            'category' => CeisaReference::dokumenCategoryLabel($bestKode),
            'slot' => self::mapKodeToShipmentSlot($bestKode),
            'bundle_doc_type' => self::mapKodeToBundleDocType($bestKode),
            'nomor_dokumen' => $nomor,
            'tanggal_dokumen' => $tanggal,
            'confidence' => $confidence,
            'placement' => $placement,
            'extracted_fields' => $extractedFields,
        ];
    }

    /**
     * Ekstrak field pabean terstruktur sesuai karakter dokumen agar otomatis terintegrasi ke PIB/PEB.
     *
     * @return array<string, mixed>
     */
    public function extractStructuredFields(string $kode, string $text, string $fileName = '', bool $isExport = false): array
    {
        $fields = [];
        $placement = self::placementFor($kode);
        $fields['auto_link_barang'] = $placement['auto_link_barang'];

        // 1. Kelompok Manifes / BC 1.1 / DO / NOA / CLP / TPS (707, 714, 785, 750, 640, 760, 743, 666)
        if (in_array($kode, ['707', '714', '785', '750', '640', '760', '743', '666'], true)) {
            if (preg_match('/\b(?:NO\.?\s*BC[\s\.]*1\.?1|BC[\s\.]*1\.?1\s*(?:NO\.?|NOMOR)|INWARD\s+MANIFEST\s*(?:NO\.?)?|OUTWARD\s+MANIFEST\s*(?:NO\.?)?)[:\s#\-]*([A-Z0-9\-\/]{4,20})/i', $text, $m)) {
                $candBc11 = strtoupper(trim($m[1]));
                if (preg_match('/\d/', $candBc11) && !preg_match('/^(?:DATE|TANGGAL|POS|NO)$/i', $candBc11)) {
                    $fields['nomor_bc11'] = $candBc11;
                }
            }
            if (preg_match('/\b(?:TGL\.?\s*BC[\s\.]*1\.?1|TANGGAL\s+BC[\s\.]*1\.?1|BC[\s\.]*1\.?1\s*(?:TGL|DATE))[:\s\-]*([0-9]{4}[-\/][0-9]{1,2}[-\/][0-9]{1,2}|[0-9]{1,2}[-\/][0-9]{1,2}[-\/][0-9]{2,4})/i', $text, $m)) {
                $parsed = $this->parseDateString($m[1]);
                if ($parsed) {
                    $fields['tanggal_bc11'] = $parsed;
                }
            }
            if (preg_match('/\bPOS\s*(?:BC[\s\.]*1\.?1)?\s*(?:NO\.?|NOMOR)?[:\s#\-]*(\d{1,6})(?:\s*\/\s*SUB\s*POS[:\s#\-]*(\d{1,6}))?/i', $text, $m)) {
                $fields['pos_bc11'] = str_pad($m[1], 4, '0', STR_PAD_LEFT);
                if (!empty($m[2])) {
                    $fields['subpos_bc11'] = str_pad($m[2], 4, '0', STR_PAD_LEFT);
                }
            }
            if (empty($fields['subpos_bc11']) && preg_match('/\bSUB\s*POS\s*(?:NO\.?|NOMOR)?[:\s#\-]*(\d{1,6})/i', $text, $m)) {
                $fields['subpos_bc11'] = str_pad($m[1], 4, '0', STR_PAD_LEFT);
            }
            $tps = $this->detectTpsCode($text);
            if ($tps !== null) {
                $fields['kode_tps'] = $tps;
            }
            if ($kode === '640' && preg_match('/\b(?:DO\s*NO\.?|D\/O\s*NO\.?|DELIVERY\s+ORDER\s*(?:NO\.?)?)[:\s#\-]*([A-Z0-9\-\/]{4,30})/i', $text, $m)) {
                $fields['nomor_do'] = strtoupper(trim($m[1]));
            }
            if (in_array($kode, ['750', '640', '707', '714'], true)) {
                if (preg_match('/\b(?:ETA|ESTIMATED\s+TIME\s+OF\s+ARRIVAL|TANGGAL\s+TIBA|ARRIVAL\s+DATE)[:\s\-]*([0-9]{4}[-\/][0-9]{1,2}[-\/][0-9]{1,2}|[0-9]{1,2}[-\/][0-9]{1,2}[-\/][0-9]{2,4}|[0-9]{1,2}\s+[A-Za-z]{3,9}\s+[0-9]{4})/i', $text, $m)) {
                    $parsedEta = $this->parseDateString($m[1]);
                    if ($parsedEta) {
                        $fields['tanggal_tiba'] = $parsedEta;
                    }
                }
            }
            if ($kode === '743') {
                if (preg_match('/\b(?:ETD|ESTIMATED\s+TIME\s+OF\s+DEPARTURE|CLOSING\s+DATE|SAILING\s+DATE)[:\s\-]*([0-9]{4}[-\/][0-9]{1,2}[-\/][0-9]{1,2}|[0-9]{1,2}[-\/][0-9]{1,2}[-\/][0-9]{2,4}|[0-9]{1,2}\s+[A-Za-z]{3,9}\s+[0-9]{4})/i', $text, $m)) {
                    $parsedEtd = $this->parseDateString($m[1]);
                    if ($parsedEtd) {
                        $fields['tanggal_ekspor'] = $parsedEtd;
                    }
                }
            }
            if (in_array($kode, ['760', '640', '707', '714'], true)) {
                if (preg_match_all('/\b([A-Z]{4}\s?\d{7})\b/i', strtoupper($text), $cm)) {
                    $containers = array_values(array_unique(array_map(
                        fn ($c) => strtoupper(preg_replace('/\s+/', '', $c)),
                        $cm[1]
                    )));
                    if ($containers !== []) {
                        $fields['nomor_kontainer'] = implode(', ', $containers);
                    }
                }
            }
        }

        // 2. Master / House B/L & AWB (704, 705, 706, 740, 741)
        if (in_array($kode, ['704', '741'], true)) {
            $fields['master_bl_number'] = $this->extractDocumentNumber($kode, $fileName, $text);
            $fields['master_bl_date'] = $this->extractDocumentDate($kode, $fileName, $text);
            $fields['cara_angkut'] = $kode === '741' ? '4' : '1';
        } elseif (in_array($kode, ['740', '705', '706'], true)) {
            $fields['cara_angkut'] = $kode === '740' ? '4' : '1';
        }

        // 3. Polis Asuransi Kargo (430)
        if ($kode === '430') {
            $upperAll = strtoupper($text . ' ' . $fileName);
            $fields['kode_asuransi'] = (
                preg_match('/\b(ASURANSI\s+DALAM\s+NEGERI|JASA\s+RAHARJA|JASINDO|SINAR\s*MAS|TUGU\s+PRATAMA|ACA|ASTRA\s+BUANA|PT\.?\s*ASURANSI|DOMESTIC\s+INSURANCE|INDONESIA)\b/i', $upperAll)
                && !preg_match('/\b(OVERSEAS|LUAR\s+NEGERI|MARINE\s+CARGO\s+INSURANCE\s+CHINA|PING\s+AN|PICC|ALLIANZ\s+GLOBAL)\b/i', $upperAll)
            ) ? 'DN' : 'LN';

            if (preg_match('/\b(?:PREMIUM|TOTAL\s+PREMIUM|PREMI\s+ASURANSI|INSURANCE\s+PREMIUM|NET\s+PREMIUM)[:\s]*(?:USD|EUR|SGD|CNY|IDR|US\$)?\s*([0-9][0-9,\.]*[0-9])\b/i', $text, $m)) {
                $prem = $this->parseNumericAmount($m[1]);
                if ($prem > 0) {
                    $fields['asuransi'] = $prem;
                }
            }
        }

        // 4. L/C (465), Telegraphic Transfer (454), Bank Devisa Hasil Ekspor (111)
        if ($kode === '465') {
            $fields['kode_cara_bayar'] = '2'; // BC 3.0 L/C
        } elseif ($kode === '454' && $isExport) {
            $fields['kode_cara_bayar'] = '3'; // BC 3.0 Advance Payment / T/T
        }
        if ($kode === '111') {
            $bank = $this->detectBankDevisa($text . ' ' . $fileName);
            if ($bank !== null) {
                $fields['bank_kode'] = $bank['kode'];
                $fields['bank_nama'] = $bank['nama'];
            }
        }

        // 5. Weight List / Certificate of Weight / Tally (804, 666)
        if (in_array($kode, ['804', '666'], true)) {
            if (preg_match('/\b(?:GROSS\s*WEIGHT|BERAT\s*KOTOR|BRUTO|G\.?W\.?)[:\s]*([0-9][0-9,\.]*)\s*(?:KG|KGS|KGM|MT|TNE)?/i', $text, $m)) {
                $gw = $this->parseNumericAmount($m[1]);
                if ($gw > 0) {
                    $fields['bruto'] = $gw;
                }
            }
            if (preg_match('/\b(?:NET\s*WEIGHT|BERAT\s*BERSIH|NETTO|N\.?W\.?)[:\s]*([0-9][0-9,\.]*)\s*(?:KG|KGS|KGM|MT|TNE)?/i', $text, $m)) {
                $nw = $this->parseNumericAmount($m[1]);
                if ($nw > 0) {
                    $fields['netto'] = $nw;
                }
            }
        }

        // 6. Sertifikat Mutu, COA, Spesifikasi, MSDS, MTC (800-809, 815)
        if (in_array($kode, self::TECHNICAL_SPEC_CODES, true) && $kode !== '804') {
            $specParts = [];
            if (preg_match('/\b(?:BATCH|LOT|HEAT)\s*(?:NO\.?|NUMBER|#)?[:\s#\-]*([A-Z0-9\-\/]{3,25})/i', $text, $m)) {
                $specParts[] = 'Batch/Lot ' . strtoupper(trim($m[1]));
            }
            if (preg_match('/\b(?:CAS\s*(?:NO\.?|NUMBER)?|FORMULA)[:\s#\-]*([0-9]{2,7}\-[0-9]{2}\-[0-9])/i', $text, $m)) {
                $specParts[] = 'CAS ' . trim($m[1]);
            }
            if (preg_match('/\b(?:GRADE|STANDARD|SPECIFICATION|PURITY|COMPOSITION|MODEL)[ \t]*[:\-][ \t]*([^\r\n]{3,60})/i', $text, $m)) {
                $val = trim((string) preg_replace('/\s+/', ' ', $m[1]));
                if ($val !== '') {
                    $specParts[] = $val;
                }
            }
            if ($specParts === []) {
                $shortDocName = match ($kode) {
                    '800' => 'COA',
                    '801' => 'Spesifikasi Teknis',
                    '802' => 'Katalog/Brosur',
                    '803' => 'MSDS',
                    '805' => 'COQ/Inspection',
                    '806' => 'Mill Test Cert',
                    '807' => 'Fumigasi',
                    '808' => 'ISPM-15',
                    '809' => 'CFS/GMP',
                    '815' => 'Test Report',
                    default => 'Dokumen Teknis',
                };
                $no = $this->extractDocumentNumber($kode, $fileName, $text);
                $specParts[] = "{$shortDocName} ({$no})";
            }
            $fields['spesifikasi_ringkas'] = mb_substr(implode(' | ', array_slice($specParts, 0, 3)), 0, 120);
        }

        // 7. SKA / COO (860, 861, 863, 864, 865) + kodeFasilitas resmi CEISA 4.0 / INSW
        if (in_array($kode, self::SKA_CODES, true)) {
            $docNo = $this->extractDocumentNumber($kode, $fileName, $text);
            $docSample = ['kodeDokumen' => $kode, 'nomorDokumen' => $docNo, 'namaDokumen' => $fileName . ' ' . mb_substr($text, 0, 400)];
            $scheme = $kode === '863' ? 'SKA_UMUM' : DocumentBC20Service::detectColumn33Scheme($docSample, '', []);
            $fields['coo_scheme'] = $scheme;
            $fields['kode_fasilitas'] = $kode === '863' ? '' : ($this->resolveFacilityCodeFromFormType($scheme, $docNo, $text, $fileName) ?? '');
            $fields['is_electronic_coo'] = ($kode === '860');
            $fields['ecoo_status'] = in_array($kode, ['860', '861', '864', '865'], true) ? 'Valid / Linked' : '-';
        }

        // 8. Perizinan Lartas K/L (19 kode)
        if (in_array($kode, self::LARTAS_CODES, true)) {
            $fields['is_lartas'] = true;
            $fields['pernyataan_lartas'] = 'Y';
            if ($kode === '872' && $isExport) {
                $fields['flag_migas'] = '1';
            }
        }

        // 9. Fasilitas Kepabeanan / SKEP (911-916)
        if (in_array($kode, self::FACILITY_CODES, true)) {
            $fields['is_facility'] = true;
            $fields['facility_scheme'] = match ($kode) {
                '912' => 'MASTERLIST',
                '913' => 'KITE',
                '914' => 'TPB_KB',
                '915' => 'SKB_PAJAK',
                '916' => 'PKSI',
                default => 'SK_911',
            };
            if (in_array($kode, ['911', '912', '913'], true)) {
                $fields['kode_fasilitas_bm'] = '6'; // Dibebaskan
            } elseif ($kode === '914') {
                $fields['kode_fasilitas_bm'] = '5'; // Tidak dipungut (KB/TPB)
                $fields['kode_fasilitas_ppn'] = '5';
                $fields['kode_fasilitas_pph'] = '5';
            } elseif ($kode === '915') {
                $fields['kode_fasilitas_ppn'] = '6';
                $fields['kode_fasilitas_pph'] = '6';
            }
            if ($isExport && in_array($kode, ['913', '914'], true)) {
                $fields['kode_jenis_ekspor'] = '2'; // Ekspor Terikat Fasilitas KITE / KB
            }
        }

        // 10. Legalitas NIB / API (920)
        if ($kode === '920') {
            if (preg_match('/\bNIB[:\s#\-]*(\d{13})\b/i', $text, $m)) {
                $fields['nib'] = $m[1];
            } elseif (preg_match('/\b(\d{13})\b/', $text, $m)) {
                $fields['nib'] = $m[1];
            }
            if (preg_match('/\bAPI[\-\s]*P\b/i', $text . ' ' . $fileName)) {
                $fields['api_type'] = '02';
            } elseif (preg_match('/\bAPI[\-\s]*U\b/i', $text . ' ' . $fileName)) {
                $fields['api_type'] = '01';
            }
        }

        return $fields;
    }

    public static function mapKodeToShipmentSlot(string $kode): string
    {
        return match ($kode) {
            '380', '315', '325', '331', '383', '384', '388' => 'INVOICE',
            '217', '804' => 'PACKING_LIST',
            '704', '705', '706', '707', '714', '740', '741', '743', '750', '760', '785' => 'BL_AWB',
            '640', '666' => 'DO',
            '860', '861', '863', '864', '865' => 'COO_FORME',
            '430' => 'INSURANCE',
            '921' => 'SURAT_KUASA',
            default => in_array($kode, self::LARTAS_CODES, true) || in_array($kode, self::FACILITY_CODES, true)
                ? 'PERIJINAN_LARTAS'
                : 'ETC',
        };
    }

    public static function mapKodeToBundleDocType(string $kode): string
    {
        return match ($kode) {
            '380', '325', '383', '384', '388' => 'INV',
            '217', '804' => 'PL',
            '315', '331' => 'SC_PO',
            '704', '705', '706', '707', '714', '740', '741', '750', '760', '785' => 'BL',
            '743' => 'BOOKING_RECEIPT',
            '640' => 'DO',
            '860', '861', '863', '864', '865' => 'COO',
            '430' => 'INS',
            default => in_array($kode, self::LARTAS_CODES, true) ? 'LARTAS' : 'ETC',
        };
    }

    /**
     * Ekstrak nomor dokumen yang paling relevan dari teks atau fallback nama berkas.
     */
    public function extractDocumentNumber(string $kode, string $fileName, string $text): string
    {
        $upperText = strtoupper(mb_substr($text, 0, 8000));

        $specificPattern = match (true) {
            in_array($kode, self::SKA_CODES, true) => '/\b(?:REFERENCE\s+NO\.?|REF\.?\s*NO\.?|CERTIFICATE\s+NO\.?|COO\s+NO\.?|SKA\s+NO\.?|FORM\s+[A-Z]{1,4}\s+(?:NO\.?|REF\.?)|E\-?COO\s+NO\.?)[:\s#\-]*([A-Z0-9\-\/]{5,32})/i',
            in_array($kode, ['707', '714', '785'], true) => '/\b(?:NO\.?\s*BC[\s\.]*1\.?1|BC[\s\.]*1\.?1\s*(?:NO\.?|NOMOR)|MANIFEST\s*(?:NO\.?|NUMBER))[:\s#\-]*([A-Z0-9\-\/]{4,30})/i',
            in_array($kode, ['640', '750'], true) => '/\b(?:D\/O\s*NO\.?|DO\s*NO\.?|NOA\s*NO\.?|ARRIVAL\s+NOTICE\s*NO\.?|B\/?L\s*NO\.?)[:\s#\-]*([A-Z0-9\-\/]{4,30})/i',
            in_array($kode, ['800', '801', '803', '805', '806', '807', '808', '809', '815'], true) => '/\b(?:COA\s*NO\.?|REPORT\s*NO\.?|SPEC(?:IFICATION)?\s*NO\.?|MSDS\s*NO\.?|SDS\s*NO\.?|MTC\s*NO\.?|CERTIFICATE\s*NO\.?|CERT\.?\s*NO\.?|BATCH\s*NO\.?|DOC(?:UMENT)?\s*NO\.?|NO\.?\s*SURAT)[:\s#\-]*([A-Z0-9\-\/]{4,32})/i',
            in_array($kode, self::LARTAS_CODES, true) || in_array($kode, self::FACILITY_CODES, true) => '/\b(?:NOMOR\s*(?:IZIN|PERSETUJUAN|SKEP|KEPUTUSAN|LS|PI|PE|V[\-\s]*LEGAL|SERTIFIKAT|SURAT)?|NO\.?\s*(?:LS|PI|PE|SKEP|SKI|SPPT|V[\-\s]*LEGAL|REG(?:ISTRASI)?)|PERMIT\s*NO\.?|CERTIFICATE\s*NO\.?)\s*[:#\-]+\s*([A-Z0-9\-\/\.]{4,36})/i',
            $kode === '920' => '/\b(?:NIB|API[\-\s]*[UP]\s*(?:NO\.?)?)[:\s#\-]*([A-Z0-9\-\/]{6,25})/i',
            $kode === '465' => '/\b(?:L\/C\s*NO\.?|LC\s*NO\.?|DOCUMENTARY\s+CREDIT\s*NO\.?|CREDIT\s*NO\.?)[:\s#\-]*([A-Z0-9\-\/]{4,30})/i',
            $kode === '430' => '/\b(?:POLICY\s*NO\.?|POLIS\s*NO\.?|CERTIFICATE\s*NO\.?|INSURANCE\s*NO\.?)[:\s#\-]*([A-Z0-9\-\/]{4,30})/i',
            $kode === '111' => '/\b(?:REF\.?\s*DHE|DHE\s*NO\.?|SWIFT\s*REF|REFERENCE\s*NO\.?|NOMOR\s*PPE)[:\s#\-]*([A-Z0-9\-\/]{4,30})/i',
            default => null,
        };

        if ($specificPattern !== null && preg_match($specificPattern, $upperText, $m)) {
            $cand = $this->sanitizeDocNumberCandidate($m[1]);
            if ($cand !== null) {
                return $cand;
            }
        }

        if (preg_match('/(?:INVOICE\s*NO\.?|INV\s*NO\.?|COMMERCIAL\s+INVOICE\s*NO\.?|PROFORMA\s*NO\.?|PACKING\s*LIST\s*NO\.?|P\/?L\s*NO\.?|B\/?L\s*NO\.?|MBL\s*NO\.?|HBL\s*NO\.?|AWB\s*NO\.?|MAWB\s*NO\.?|HAWB\s*NO\.?|BKG\s*NO\.?|BOOKING\s*NO\.?|CONTRACT\s*NO\.?|PO\s*NO\.?|DOCUMENT\s*NO\.?|CERTIFICATE\s+NO\.?|REFERENCE\s+NO\.?|REF\.?\s*NO\.?)[:\s#\-]+([A-Z0-9\-\/\.]{4,32})/i', $upperText, $m)) {
            $cand = $this->sanitizeDocNumberCandidate($m[1]);
            if ($cand !== null) {
                return $cand;
            }
        }

        if (preg_match('/(?:^|\n)\s*NOMOR(?:\s+DOKUMEN|\s+SURAT)?[:\s#\-]+([A-Z0-9\-\/\.]{4,35})/i', $upperText, $m)) {
            $cand = $this->sanitizeDocNumberCandidate($m[1]);
            if ($cand !== null) {
                return $cand;
            }
        }

        $baseName = pathinfo($fileName, PATHINFO_FILENAME);
        $cleanName = preg_replace(
            '/^(EXP_INV|EXP_PL|INVOICE|PROFORMA|INV|PACKING_LIST|PACKING|PKL|PL|MBL|HBL|MAWB|HAWB|SWB|BL|AWB|MANIFEST|BC11|NOA|DO|COA|MSDS|SDS|MTC|SPEC|SPESIFIKASI|BROSUR|CATALOG|COO|ECOO|FORME|SKA|FE|FD|INSURANCE|POLIS|LS|PI|PE|SNI|BPOM|HALAL|VLEGAL|SKEP|KITE|NIB|KUASA|DHE|LC|PO|SC|DOC)[_\-\s]*/i',
            '',
            $baseName
        );
        $fallback = (!empty($cleanName) && strlen($cleanName) >= 3) ? strtoupper($cleanName) : strtoupper($baseName);

        return mb_substr(trim((string) preg_replace('/\s+/', '-', $fallback)), 0, 50) ?: ('DOC-' . date('Ymd'));
    }

    public function extractDocumentDate(string $kode, string $fileName, string $text): string
    {
        $combined = strtoupper(pathinfo($fileName, PATHINFO_FILENAME) . ' ' . mb_substr($text, 0, 6000));

        if (in_array($kode, self::SKA_CODES, true) && preg_match('/\b(?:DATE\s+OF\s+ISSUE|ISSUED\s+ON|CERTIFIED\s+ON|TANGGAL\s+TERBIT)[:\s\-]*([0-9]{4}[-\/][0-9]{1,2}[-\/][0-9]{1,2}|[0-9]{1,2}[-\/][0-9]{1,2}[-\/][0-9]{2,4}|[0-9]{1,2}\s+[A-Za-z]{3,9}\s+[0-9]{4})/i', $combined, $m)) {
            $parsed = $this->parseDateString($m[1]);
            if ($parsed) {
                return $parsed;
            }
        }

        if (preg_match('/\b((?:19|20)[0-9]{2})[-_\.\/](0[1-9]|1[0-2])[-_\.\/](0[1-9]|[12][0-9]|3[01])\b/', $combined, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }
        if (preg_match('/\b(0[1-9]|[12][0-9]|3[01])[-_\.\/](0[1-9]|1[0-2])[-_\.\/]((?:19|20)[0-9]{2})\b/', $combined, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        if (preg_match('/\b(\d{1,2}\s+(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s+(?:19|20)[0-9]{2}|(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s+\d{1,2},?\s*(?:19|20)[0-9]{2})\b/i', $combined, $m)) {
            $parsed = $this->parseDateString($m[1]);
            if ($parsed) {
                return $parsed;
            }
        }

        return date('Y-m-d');
    }

    /**
     * Definisi aturan auto-deteksi deterministik untuk seluruh 72 jenis dokumen CEISA 4.0.
     *
     * @return array<string, array{file_phrases: array<int, array{0:string,1:int}>, text_phrases: array<int, array{0:string,1:int}>}>
     */
    protected static function detectionDefinitions(bool $isExport): array
    {
        return [
            // === Sertifikat Mutu, COA & Spesifikasi Barang ===
            '800' => [
                'file_phrases' => [['/\bCOA\b/i', 95], ['/CERTIFICATE[_\s-]*OF[_\s-]*ANALYSIS/i', 100]],
                'text_phrases' => [['/\b(CERTIFICATE\s+OF\s+ANALYSIS|ANALYSIS\s+CERTIFICATE|CERT\.?\s+OF\s+ANALYSIS|TEST\s+RESULT\s+OF\s+ANALYSIS)\b/i', 95], ['/\b(BATCH\s+NO|ASSAY|IMPURITIES|SPECIFICATION\s+VS\s+RESULT)\b/i', 25]],
            ],
            '801' => [
                'file_phrases' => [['/\b(SPESIFIKASI|SPEK|SPEC|DATASHEET)\b/i', 95], ['/TECHNICAL[_\s-]*SPEC/i', 100]],
                'text_phrases' => [['/\b(SPESIFIKASI\s+BARANG|TECHNICAL\s+SPECIFICATION|PRODUCT\s+SPECIFICATION|DATA\s*SHEET|DATASHEET)\b/i', 95], ['/\b(TECHNICAL\s+DATA|OPERATING\s+VOLTAGE|DIMENSIONS|SPECIFICATIONS)\b/i', 30]],
            ],
            '802' => [
                'file_phrases' => [['/\b(BROSUR|BROCHURE|CATALOG|CATALOGUE|KATALOG)\b/i', 95]],
                'text_phrases' => [['/\b(PRODUCT\s+CATALOGUE|PRODUCT\s+CATALOG|BROCHURE|KATALOG\s+PRODUK|BROSUR\s+PRODUK)\b/i', 95]],
            ],
            '803' => [
                'file_phrases' => [['/\b(MSDS|SDS)\b/i', 100]],
                'text_phrases' => [['/\b(MATERIAL\s+SAFETY\s+DATA\s+SHEET|SAFETY\s+DATA\s+SHEET|GHS\s+CLASSIFICATION|HAZARD\s+IDENTIFICATION|FIRST[\-\s]*AID\s+MEASURES)\b/i', 95]],
            ],
            '804' => [
                'file_phrases' => [['/\b(WEIGHT[_\s-]*LIST|COW|TIMBANG|CERT[_\s-]*WEIGHT)\b/i', 95]],
                'text_phrases' => [['/\b(CERTIFICATE\s+OF\s+WEIGHT|WEIGHT\s+CERTIFICATE|WEIGHT\s+LIST|WEIGHBRIDGE\s+TICKET)\b/i', 95]],
            ],
            '805' => [
                'file_phrases' => [['/\b(COQ|COI|QUALITY)\b/i', 90]],
                'text_phrases' => [['/\b(CERTIFICATE\s+OF\s+QUALITY|INSPECTION\s+CERTIFICATE|CERTIFICATE\s+OF\s+INSPECTION|PRE[\-\s]*SHIPMENT\s+INSPECTION)\b/i', 95]],
            ],
            '806' => [
                'file_phrases' => [['/\b(MTC|MILL[_\s-]*TEST)\b/i', 95]],
                'text_phrases' => [['/\b(MILL\s+TEST\s+CERTIFICATE|MILL\s+CERTIFICATE|EN\s*10204|HEAT\s+NUMBER)\b/i', 95]],
            ],
            '807' => [
                'file_phrases' => [['/\b(FUMIGATION|FUMIGASI|FUMIG)\b/i', 95]],
                'text_phrases' => [['/\b(FUMIGATION\s+CERTIFICATE|CERTIFICATE\s+OF\s+FUMIGATION|SERTIFIKAT\s+FUMIGASI|METHYL\s+BROMIDE|PHOSPHINE)\b/i', 95]],
            ],
            '808' => [
                'file_phrases' => [['/\b(ISPM[\s_-]*15|NON[\s_-]*WOOD)\b/i', 95]],
                'text_phrases' => [['/\b(ISPM[\s\-]*15|NON[\-\s]*WOOD\s+PACKING|HEAT\s+TREATMENT\s+PACKAGING|DECLARATION\s+OF\s+NON[\-\s]*WOOD)\b/i', 95]],
            ],
            '809' => [
                'file_phrases' => [['/\b(CFS|FREE[_\s-]*SALE|GMP)\b/i', 95]],
                'text_phrases' => [['/\b(CERTIFICATE\s+OF\s+FREE\s+SALE|FREE\s+SALE\s+CERTIFICATE|GOOD\s+MANUFACTURING\s+PRACTICE|GMP\s+CERTIFICATE)\b/i', 95]],
            ],
            '815' => [
                'file_phrases' => [['/\b(COC|CONFORMITY|TEST[_\s-]*REPORT)\b/i', 90]],
                'text_phrases' => [['/\b(CERTIFICATE\s+OF\s+CONFORMITY|TEST\s+REPORT|DECLARATION\s+OF\s+CONFORMITY|LAB\s+TEST\s+REPORT)\b/i', 95]],
            ],

            // === Pengangkutan, Manifes & Penimbunan ===
            '707' => [
                'file_phrases' => [['/\b(MANIFEST|BC[\s_-]*11|BC[\s_-]*1\.?1|INWARD|OUTWARD)\b/i', 95]],
                'text_phrases' => [['/\b(INWARD\s+MANIFEST|OUTWARD\s+MANIFEST|PEMBERITAHUAN\s+PABEAN\s+BC\s*1\.?1|BC[\s\.]*1\.?1|POS\s+BC\s*1\.?1)\b/i', 95]],
            ],
            '714' => [
                'file_phrases' => [['/\b(HOUSE[_\s-]*MANIFEST|POS[_\s-]*BC11)\b/i', 100]],
                'text_phrases' => [['/\b(HOUSE\s+MANIFEST|CONSOLIDATION\s+MANIFEST|POS\s+MASTER\s+BC\s*1\.?1|BREAKBULK\s+MANIFEST)\b/i', 95]],
            ],
            '785' => [
                'file_phrases' => [['/\b(CARGO[_\s-]*MANIFEST|DAFTAR[_\s-]*MUATAN)\b/i', 95]],
                'text_phrases' => [['/\b(CARGO\s+MANIFEST|DAFTAR\s+MUATAN\s+KAPAL|VESSEL\s+CARGO\s+LIST)\b/i', 95]],
            ],
            '750' => [
                'file_phrases' => [['/\b(NOA|ARRIVAL)\b/i', 95]],
                'text_phrases' => [['/\b(NOTICE\s+OF\s+ARRIVAL|SURAT\s+PEMBERITAHUAN\s+KEDATANGAN\s+KAPAL)\b/i', 95]],
            ],
            '640' => [
                'file_phrases' => [['/(?:^DO[\s_\-]*[A-Z0-9]|[\s_\-]DO[\s_\-]*[A-Z0-9]+|\bDELIVERY[_\s-]*ORDER\b|\bD\/O\b)/i', 90]],
                'text_phrases' => [['/\b(DELIVERY\s+ORDER|SURAT\s+PENYERAHAN\s+KONTAINER|SP2|GATE\s+PASS\s+IMPORT)\b/i', 95]],
            ],
            '760' => [
                'file_phrases' => [['/\b(CLP|LOAD[_\s-]*PLAN|CONTAINER[_\s-]*LIST)\b/i', 95]],
                'text_phrases' => [['/\b(CONTAINER\s+LOAD\s+PLAN|CONTAINER\s+STUFFING\s+LIST|DAFTAR\s+KONTAINER|EIR|EQUIPMENT\s+INTERCHANGE)\b/i', 95]],
            ],
            '666' => [
                'file_phrases' => [['/\b(SURAT[_\s-]*JALAN|TALLY|TIMBANG)\b/i', 95]],
                'text_phrases' => [['/\b(SURAT\s+JALAN|TALLY\s+SHEET|BUKTI\s+TIMBANG|DELIVERY\s+NOTE|GATE\s+OUT\s+SLIP)\b/i', 95]],
            ],
            '743' => [
                'file_phrases' => [['/\b(BOOKING|BKG|SHIPPING[_\s-]*ORDER)\b/i', 95]],
                'text_phrases' => [['/\b(BOOKING\s+CONFIRMATION|BOOKING\s+RECEIPT|SHIPPING\s+ORDER|BOOKING\s+NOTE)\b/i', 95]],
            ],
            '704' => [
                'file_phrases' => [['/\b(MBL|MASTER[_\s-]*BL|MASTER[_\s-]*BILL)\b/i', 95]],
                'text_phrases' => [['/\b(MASTER\s+BILL\s+OF\s+LADING|MASTER\s+B\/L|MASTER\s+OCEAN\s+BILL)\b/i', 95]],
            ],
            '741' => [
                'file_phrases' => [['/\b(MAWB|MASTER[_\s-]*AWB)\b/i', 95]],
                'text_phrases' => [['/\b(MASTER\s+AIR\s+WAYBILL|MASTER\s+AWB)\b/i', 95]],
            ],
            '706' => [
                'file_phrases' => [['/\b(SWB|SEAWAYBILL|SEA[_\s-]*WAYBILL)\b/i', 95]],
                'text_phrases' => [['/\b(SEA\s+WAYBILL|SEAWAYBILL|NON[\-\s]*NEGOTIABLE\s+SEA\s+WAYBILL|EXPRESS\s+RELEASE\s+(?:B\/L|BILL))\b/i', 95]],
            ],
            '740' => [
                'file_phrases' => [['/(?:\b(?:AWB|HAWB|SHIPPING[_\s-]*INSTRUCTION)\b|^SI[\s_\-]*\d+)/i', 90]],
                'text_phrases' => [['/\b(AIR\s+WAYBILL|HOUSE\s+AIR\s+WAYBILL|HAWB|SHIPPING\s+INSTRUCTION)\b/i', 90]],
            ],
            '705' => [
                'file_phrases' => [['/\b(BL|HBL|B_L|KONOSEMEN)\b/i', 85]],
                'text_phrases' => [
                    ['/\b(BILL\s+OF\s+LADING|OCEAN\s+BILL\s+OF\s+LADING|HOUSE\s+BILL\s+OF\s+LADING|B\/L\s+NO|LADEN\s+ON\s+BOARD|KONOSEMEN)\b/i', 85],
                    ['/\b(PORT\s+OF\s+LOADING)\b/i', 35],
                ],
            ],

            // === Dokumen Utama & Komersial ===
            '325' => [
                'file_phrases' => [['/\b(PROFORMA|PI[_\s-]*INV)\b/i', 95]],
                'text_phrases' => [['/\b(PROFORMA\s+INVOICE|PRO\s*FORMA\s+INVOICE)\b/i', 100]],
            ],
            '383' => [
                'file_phrases' => [['/(?:\bDEBIT[_\s-]*NOTE\b|^DN[\s_\-]*\d+|\bDN\d{2,}\b)/i', 90]],
                'text_phrases' => [['/\b(DEBIT\s+NOTE|NOTA\s+DEBET)\b/i', 100]],
            ],
            '384' => [
                'file_phrases' => [['/(?:\bCREDIT[_\s-]*NOTE\b|^CN[\s_\-]*\d+|\bCN\d{2,}\b)/i', 90]],
                'text_phrases' => [['/\b(CREDIT\s+NOTE|NOTA\s+KREDIT)\b/i', 100]],
            ],
            '388' => [
                'file_phrases' => [['/\b(FAKTUR[_\s-]*PAJAK|EFAKTUR|EFK)\b/i', 95]],
                'text_phrases' => [['/\b(FAKTUR\s+PAJAK|E[\-\s]*FAKTUR|DASAR\s+PENGENAAN\s+PAJAK|PPN\s+11%|NSFP)\b/i', 100]],
            ],
            '315' => [
                'file_phrases' => [['/\b(CONTRACT|SALES[_\s-]*CONTRACT|SC)\b/i', 90]],
                'text_phrases' => [['/\b(SALES\s+CONTRACT|KONTRAK\s+JUAL\s+BELI|PURCHASE\s+AGREEMENT)\b/i', 95]],
            ],
            '331' => [
                'file_phrases' => [['/\b(PO|PURCHASE[_\s-]*ORDER)\b/i', 90]],
                'text_phrases' => [['/\b(PURCHASE\s+ORDER|ORDER\s+PEMBELIAN)\b/i', 95]],
            ],
            '410' => [
                'file_phrases' => [['/\b(PROMISSORY|SANGGUP)\b/i', 95]],
                'text_phrases' => [['/\b(PROMISSORY\s+NOTE|SURAT\s+SANGGUP\s+BAYAR|WESEL\s+BAYAR)\b/i', 100]],
            ],
            '454' => [
                'file_phrases' => [['/\b(TT|TELEGRAPHIC|SWIFT|MT103|BUKTI[_\s-]*TRANSFER|PAYMENT)\b/i', 90]],
                'text_phrases' => [['/\b(TELEGRAPHIC\s+TRANSFER\s+REMITTANCE|T\/T\s+REMITTANCE|SWIFT\s+MT\s*103|BUKTI\s+TRANSFER|PAYMENT\s+SLIP)\b/i', 95]],
            ],
            '465' => [
                'file_phrases' => [['/\b(LC|L_C|LETTER[_\s-]*OF[_\s-]*CREDIT)\b/i', 95]],
                'text_phrases' => [['/\b(IRREVOCABLE\s+DOCUMENTARY\s+CREDIT|LETTER\s+OF\s+CREDIT\s+ADVICE|MT\s*700)\b/i', 95]],
            ],
            '111' => [
                'file_phrases' => [['/\b(DHE|BANK[_\s-]*DEVISA|REKSUS)\b/i', 95]],
                'text_phrases' => [['/\b(DEVISA\s+HASIL\s+EKSPOR|BANK\s+DEVISA|DHE\s+SDA|REKENING\s+KHUSUS\s+DHE)\b/i', 95]],
            ],
            '430' => [
                'file_phrases' => [['/\b(INSURANCE|INS|ASURANSI|POLIS)\b/i', 95]],
                'text_phrases' => [['/\b(MARINE\s+CARGO\s+INSURANCE|INSURANCE\s+POLICY|INSURANCE\s+CERTIFICATE|POLIS\s+ASURANSI|INSTITUTE\s+CARGO\s+CLAUSES)\b/i', 95]],
            ],
            '217' => [
                'file_phrases' => [['/\b(PL|PKL|PACKING[_\s-]*LIST)\b/i', 85], ['/\bPACKING\b/i', 65]],
                'text_phrases' => [['/\b(PACKING\s+LIST|PACKING\s*&\s*WEIGHT\s*LIST|装箱单|装货单|포장명세서|パッキングリスト)\b/i', 85]],
            ],
            '380' => [
                'file_phrases' => [['/\b(INV|INVOICE|EXP_INV|FAKTUR)\b/i', 80]],
                'text_phrases' => [
                    ['/\b(COMMERCIAL\s+INVOICE|商业发票)\b/i', 90],
                    ['/\b(TAX\s+INVOICE|INVOICE\s+NO|发票)\b/i', 80],
                ],
            ],

            // === SKA / COO & Preferensi Tarif (CEISA 4.0 & INSW: 860 = e-COO / e-Form E, 861 = COO Manual) ===
            '860' => [
                'file_phrases' => [['/\b(ECOO|E[\s_-]*COO|E[\s_-]*FORM|E[\s_-]*SKA|FORME|FORM[_\s-]*E|FE|ACFTA|E\d{2}[A-Z0-9]{8,20})\b/i', 95]],
                'text_phrases' => [['/\b(ELECTRONIC\s+CERTIFICATE\s+OF\s+ORIGIN|E[\-]?COO|E[\-]?FORM\s*[EDAK]?|E[\-]?CO\s+ASEAN|INATRADE\s+SKA|ASEAN[\-\s]*CHINA\s+FREE\s+TRADE|FORM\s+E|ACFTA|ORIGIN\.CUSTOMS\.GOV\.CN|CHECK\.ECIQ\.CN|SWAPP\.SINGLEWINDOW\.CN)\b/i', 95]],
            ],
            '864' => [
                'file_phrases' => [['/\b(ORIGIN[_\s-]*DECL|INVOICE[_\s-]*DECL)\b/i', 95]],
                'text_phrases' => [['/\b(INVOICE\s+DECLARATION|ORIGIN\s+DECLARATION|CERTIFIED\s+EXPORTER\s+DECLARATION)\b/i', 95]],
            ],
            '865' => [
                'file_phrases' => [['/\b(BACK[_\s-]*TO[_\s-]*BACK|MOVEMENT[_\s-]*CERT)\b/i', 95]],
                'text_phrases' => [['/\b(BACK[\-\s]*TO[\-\s]*BACK\s+CERTIFICATE\s+OF\s+ORIGIN|MOVEMENT\s+CERTIFICATE|EUR\.?1)\b/i', 95]],
            ],
            '863' => [
                'file_phrases' => [['/\b(SKA[_\s-]*NON|NON[_\s-]*PREF)\b/i', 95]],
                'text_phrases' => [['/\b(NON[\-\s]*PREFERENTIAL\s+CERTIFICATE\s+OF\s+ORIGIN|SKA\s+NON[\-\s]*PREFERENSI)\b/i', 95]],
            ],
            '861' => [
                'file_phrases' => [['/\b(COO|SKA|FORM[_\s-]*D|FORM[_\s-]*AK|FORM[_\s-]*AI|FORM[_\s-]*AJ|FORM[_\s-]*IJ|FD|ATIGA|AKFTA|IJEPA|AIFTA|AANZFTA|RCEP)\b/i', 90]],
                'text_phrases' => [['/\b(CERTIFICATE\s+OF\s+ORIGIN|FORM\s+D|FORM\s+AK|FORM\s+AJ|FORM\s+AI|FORM\s+IJ|IJEPA|ATIGA|AKFTA|AIFTA|AANZFTA|RCEP|CHAMBER\s+OF\s+COMMERCE)\b/i', 90]],
            ],

            // === Perizinan Lartas & Instansi Teknis K/L (19 Kode) ===
            '810' => [
                'file_phrases' => [['/\b(PERSETUJUAN[_\s-]*IMPOR|PERSETUJUAN[_\s-]*EKSPOR|PI[_\s-]*(?:KEMENDAG|BAJA|BESI|TEKSTIL|BMTB|810)|PE[_\s-]*(?:KEMENDAG|810))\b/i', 90]],
                'text_phrases' => [['/\b(PERSETUJUAN\s+IMPOR\s+KEMENDAG|PERSETUJUAN\s+EKSPOR\s+KEMENDAG|04\.PI\-[0-9]|INATRADE\s+KEMENDAG)\b/i', 90]],
            ],
            '814' => [
                'file_phrases' => [['/\b(LS|LAPORAN[_\s-]*SURVEYOR|SURVEYOR)\b/i', 90]],
                'text_phrases' => [['/\b(LAPORAN\s+SURVEYOR|SURVEYOR\s+REPORT|KSO\s+SCISI|SUCOFINDO|SURVEYOR\s+INDONESIA)\b/i', 90]],
            ],
            '880' => [
                'file_phrases' => [['/\b(LS[_\s-]*EKSPOR|LSE)\b/i', 95]],
                'text_phrases' => [['/\b(LAPORAN\s+SURVEYOR\s+EKSPOR|LS\s+EKSPOR)\b/i', 95]],
            ],
            '831' => [
                'file_phrases' => [['/\b(KARANTINA|BARANTAN|QUARANTINE)\b/i', 85]],
                'text_phrases' => [['/\b(SERTIFIKAT\s+KARANTINA|BADAN\s+KARANTINA\s+INDONESIA|BARANTAN|QUARANTINE\s+CERTIFICATE)\b/i', 85]],
            ],
            '852' => [
                'file_phrases' => [['/\b(BPOM|SKI|SKE[_\s-]*BPOM)\b/i', 95]],
                'text_phrases' => [['/\b(BPOM|SURAT\s+KETERANGAN\s+IMPOR|SURAT\s+KETERANGAN\s+EKSPOR|BADAN\s+PENGAWAS\s+OBAT\s+DAN\s+MAKANAN|E[\-\s]*BPOM)\b/i', 95]],
            ],
            '853' => [
                'file_phrases' => [['/\b(SDPPI|POSTEL|KOMINFO|KEMENKES|ALKES)\b/i', 95]],
                'text_phrases' => [['/\b(SDPPI|POSTEL|KOMINFO|DIREKTORAT\s+JENDERAL\s+SDPPI|IZIN\s+EDAR\s+KEMENKES|ALAT\s+KESEHATAN)\b/i', 95]],
            ],
            '854' => [
                'file_phrases' => [['/\b(VLEGAL|V[\s_-]*LEGAL|SVLK|FLEGT)\b/i', 95]],
                'text_phrases' => [['/\b(DOKUMEN\s+V[\-\s]*LEGAL|V[\-\s]*LEGAL|SVLK|FLEGT|SISTEM\s+VERIFIKASI\s+LEGALITAS\s+KAYU)\b/i', 95]],
            ],
            '856' => [
                'file_phrases' => [['/\b(KKP|KARANTINA[_\s-]*IKAN|BKIPM|KIPM)\b/i', 95]],
                'text_phrases' => [['/\b(KARANTINA\s+IKAN|BKIPM|KIPM|KEMENTERIAN\s+KELAUTAN\s+DAN\s+PERIKANAN|FISH\s+QUARANTINE)\b/i', 95]],
            ],
            '857' => [
                'file_phrases' => [['/\b(SNI|SPPT|LSPRO)\b/i', 95]],
                'text_phrases' => [['/\b(SPPT\s+SNI|LSPRO|STANDAR\s+NASIONAL\s+INDONESIA|SERTIFIKAT\s+PRODUK\s+PENGGUNAAN\s+TANDA\s+SNI)\b/i', 95]],
            ],
            '858' => [
                'file_phrases' => [['/\b(PERTEK|KEMENPERIN|PERTIMBANGAN[_\s-]*TEKNIS)\b/i', 95]],
                'text_phrases' => [['/\b(PERTIMBANGAN\s+TEKNIS|PERTEK\s+KEMENPERIN|SIINas|KEMENTERIAN\s+PERINDUSTRIAN)\b/i', 95]],
            ],
            '862' => [
                'file_phrases' => [['/\b(PHYTO|PHYTOSANITARY)\b/i', 95]],
                'text_phrases' => [['/\b(PHYTOSANITARY\s+CERTIFICATE|KARANTINA\s+TUMBUHAN|KT[\-\s]*10|KT[\-\s]*12)\b/i', 95]],
            ],
            '872' => [
                'file_phrases' => [['/\b(MIGAS|ESDM|SKK[_\s-]*MIGAS)\b/i', 95]],
                'text_phrases' => [['/\b(REKOMENDASI\s+ESDM|DITJEN\s+MIGAS|MINYAK\s+DAN\s+GAS\s+BUMI|KEMENTERIAN\s+ESDM|SURAT\s+IZIN\s+MINERBA)\b/i', 95]],
            ],
            '882' => [
                'file_phrases' => [['/\b(B3|LIMBAH|KLHK)\b/i', 95]],
                'text_phrases' => [['/\b(LIMBAH\s+NON[\-\s]*B3|BAHAN\s+BERBAHAYA\s+DAN\s+BERACUN|NOTIFIKASI\s+B3|KLHK)\b/i', 95]],
            ],
            '885' => [
                'file_phrases' => [['/\b(POLRI|HANDAK|KEPOLISIAN)\b/i', 95]],
                'text_phrases' => [['/\b(BAHAN\s+PELEDAK|MABES\s+POLRI|INTELKAM\s+POLRI|REKOMENDASI\s+KEPOLISIAN)\b/i', 95]],
            ],
            '888' => [
                'file_phrases' => [['/\b(BAPETEN|RADIOAKTIF)\b/i', 95]],
                'text_phrases' => [['/\b(BAPETEN|BADAN\s+PENGAWAS\s+TENAGA\s+NUKLIR|ZAT\s+RADIOAKTIF)\b/i', 95]],
            ],
            '943' => [
                'file_phrases' => [['/\b(KH[\s_-]*5|KH5)\b/i', 95]],
                'text_phrases' => [['/\b(KH[\-\s]*5|SERTIFIKAT\s+KESEHATAN\s+HEWAN|KARANTINA\s+HEWAN)\b/i', 95]],
            ],
            '944' => [
                'file_phrases' => [['/\b(KH[\s_-]*7|KH7)\b/i', 95]],
                'text_phrases' => [['/\b(KH[\-\s]*7|PERSETUJUAN\s+PEMASUKAN\s+HEWAN|IZIN\s+KARANTINA\s+HEWAN)\b/i', 95]],
            ],
            '951' => [
                'file_phrases' => [['/\b(HC|HEALTH[_\s-]*CERT|VETERINARY)\b/i', 95]],
                'text_phrases' => [['/\b(HEALTH\s+CERTIFICATE|VETERINARY\s+CERTIFICATE|SANITARY\s+CERTIFICATE)\b/i', 95]],
            ],
            '952' => [
                'file_phrases' => [['/\b(HALAL|BPJPH|MUI)\b/i', 95]],
                'text_phrases' => [['/\b(HALAL\s+CERTIFICATE|SERTIFIKAT\s+HALAL|BPJPH|SIHALAL)\b/i', 95]],
            ],
            '820' => [
                'file_phrases' => [['/\b(PE[_\s-]*KEMENDAG|PERSETUJUAN[_\s-]*EKSPOR)\b/i', 95]],
                'text_phrases' => [['/\b(PERSETUJUAN\s+EKSPOR|IZIN\s+EKSPOR\s+KEMENDAG)\b/i', 95]],
            ],
            '956' => [
                'file_phrases' => [['/\b(IT[_\s-]*KEMENDAG|IMPORTIR[_\s-]*TERDAFTAR)\b/i', 95]],
                'text_phrases' => [['/\b(IMPORTIR\s+TERDAFTAR|IT\s+TELEPON\s+SELULER)\b/i', 95]],
            ],
            '958' => [
                'file_phrases' => [['/\b(LS[_\s-]*IMPOR|LAPORAN[_\s-]*SURVEYOR[_\s-]*IMPOR)\b/i', 95]],
                'text_phrases' => [['/\b(LS\s+IMPOR|LAPORAN\s+SURVEYOR\s+IMPOR)\b/i', 95]],
            ],
            '959' => [
                'file_phrases' => [['/\b(PI[_\s-]*IMPOR|PERSETUJUAN[_\s-]*IMPOR)\b/i', 95]],
                'text_phrases' => [['/\b(PERSETUJUAN\s+IMPOR|PI\s+BARANG\s+MODAL|PI\s+HEWAN|PI\s+TELEPON)\b/i', 95]],
            ],

            // === Fasilitas Kepabeanan, SKEP & Perpajakan ===
            '911' => [
                'file_phrases' => [['/\b(SKEP|FASILITAS|PEMBEBASAN)\b/i', 85]],
                'text_phrases' => [['/\b(SURAT\s+KEPUTUSAN\s+PEMBEBASAN|SKEP\s+FASILITAS|KEPUTUSAN\s+MENTERI\s+KEUANGAN)\b/i', 90]],
            ],
            '912' => [
                'file_phrases' => [['/\b(MASTERLIST|BKPM)\b/i', 95]],
                'text_phrases' => [['/\b(MASTERLIST|SKEP\s+BKPM|FASILITAS\s+PENANAMAN\s+MODAL|PMDN|PMA\s+MASTERLIST)\b/i', 95]],
            ],
            '913' => [
                'file_phrases' => [['/\b(KITE|NIPER)\b/i', 95]],
                'text_phrases' => [['/\b(KITE\s+PEMBEBASAN|KITE\s+PENGEMBALIAN|KEMUDAHAN\s+IMPOR\s+TUJUAN\s+EKSPOR|NIPER)\b/i', 95]],
            ],
            '914' => [
                'file_phrases' => [['/\b(TPB|SKEP[_\s-]*KB|KEK|KAWASAN[_\s-]*BERIKAT|BONDED[_\s-]*ZONE)\b/i', 95]],
                'text_phrases' => [['/\b(KAWASAN\s+BERIKAT|TEMPAT\s+PENIMBUNAN\s+BERIKAT|KAWASAN\s+EKONOMI\s+KHUSUS|PDKB)\b/i', 95]],
            ],
            '915' => [
                'file_phrases' => [['/\b(SKB|SKB[_\s-]*PPN|SKB[_\s-]*PPH)\b/i', 95]],
                'text_phrases' => [['/\b(SURAT\s+KETERANGAN\s+BEBAS|SKB\s+PPN|SKB\s+PPH\s+PASAL\s*22|SKTD)\b/i', 95]],
            ],
            '916' => [
                'file_phrases' => [['/\b(PKSI|PENETAPAN[_\s-]*TARIF)\b/i', 95]],
                'text_phrases' => [['/\b(PKSI|PENETAPAN\s+KLASIFIKASI\s+SEBELUM\s+IMPOR|PENETAPAN\s+NILAI\s+PABEAN)\b/i', 95]],
            ],

            // === Legalitas & Dokumen Pendukung Lainnya ===
            '920' => [
                'file_phrases' => [['/\b(NIB|API[_\s-]*[UP]|OSS)\b/i', 95]],
                'text_phrases' => [['/\b(NOMOR\s+INDUK\s+BERUSAHA|ANGKA\s+PENGENAL\s+IMPORTIR|OSS\s+RBA|PERIZINAN\s+BERUSAHA\s+BERBASIS\s+RISIKO)\b/i', 95]],
            ],
            '921' => [
                'file_phrases' => [['/\b(KUASA|POA|SURAT[_\s-]*KUASA)\b/i', 95]],
                'text_phrases' => [['/\b(SURAT\s+KUASA|POWER\s+OF\s+ATTORNEY|KUASA\s+KEPABEANAN|KUASA\s+PPJK)\b/i', 95]],
            ],
            '922' => [
                'file_phrases' => [['/\b(PERNYATAAN|SURAT[_\s-]*PERNYATAAN|STATEMENT)\b/i', 90]],
                'text_phrases' => [['/\b(SURAT\s+PERNYATAAN|STATEMENT\s+LETTER|YANG\s+BERTANDA\s+TANGAN\s+DI\s+BAWAH\s+INI\s+MENYATAKAN)\b/i', 90]],
            ],
            '923' => [
                'file_phrases' => [['/\b(SURAT[_\s-]*TUGAS|PENGANTAR)\b/i', 90]],
                'text_phrases' => [['/\b(SURAT\s+TUGAS|SURAT\s+PENGANTAR|ASSIGNMENT\s+LETTER)\b/i', 90]],
            ],
        ];
    }

    /**
     * Bangun metadata penempatan resmi PIB (BC 2.0) & PEB (BC 3.0) per kode dokumen.
     *
     * @return array<string, mixed>
     */
    protected static function buildPlacementEntry(string $kode, string $label, string $groupName): array
    {
        $isSka = in_array($kode, self::SKA_CODES, true);
        $isLartas = in_array($kode, self::LARTAS_CODES, true);
        $isFacility = in_array($kode, self::FACILITY_CODES, true);
        $isTechSpec = in_array($kode, self::TECHNICAL_SPEC_CODES, true) && $kode !== '804';
        $autoLinkBarang = $isSka || $isLartas || $isFacility || $isTechSpec;

        [$pibSection, $pebSection, $pibFields, $pebFields, $badgeColor] = match (true) {
            $kode === '380' => [
                'Kolom 16 (Invoice) + Kolom 23-26 (Nilai) + Barang',
                'Bagian C (Invoice) + Bagian D (FOB) + Barang',
                ['dokumen.380', 'transaksi.fob', 'transaksi.kode_valuta', 'barang'],
                ['dokumen.380', 'transaksi.fob', 'transaksi.kode_valuta', 'barang'],
                'blue',
            ],
            $kode === '217' => [
                'Kolom 19 (Dokumen) + Kolom 28-30 (Kemasan & Berat)',
                'Bagian C (Packing List) + Bagian B (Kemasan & Berat)',
                ['dokumen.217', 'kemasan', 'transaksi.bruto', 'transaksi.netto'],
                ['dokumen.217', 'kemasan', 'transaksi.bruto', 'transaksi.netto'],
                'blue',
            ],
            in_array($kode, ['704', '741'], true) => [
                'Kolom 17 (Master B/L-AWB) + Pengangkut',
                'Bagian B (Pengangkut Utama) + Bagian C (Dokumen)',
                ['dokumen.' . $kode, 'pengangkut.cara_angkut', 'dokumen_master_bl'],
                ['dokumen.' . $kode, 'pengangkut.cara_angkut'],
                'indigo',
            ],
            in_array($kode, ['705', '706', '740'], true) => [
                'Kolom 17 (House B/L-AWB) + Pengangkut',
                'Bagian B (Pengangkut / B/L-AWB) + Bagian C (Dokumen)',
                ['dokumen.' . $kode, 'pengangkut.cara_angkut', 'pengangkut.nama_sarana_pengangkut'],
                ['dokumen.' . $kode, 'pengangkut.cara_angkut', 'pengangkut.nama_sarana_pengangkut'],
                'indigo',
            ],
            in_array($kode, ['707', '714', '785'], true) => [
                'Kolom 18 (BC 1.1 / Pos / Subpos) + Kolom 20 (TPS)',
                'Bagian B (Manifes Outward) + TPS + Bagian C',
                ['pengangkut.nomor_bc11', 'pengangkut.tanggal_bc11', 'pengangkut.pos_bc11', 'pengangkut.subpos_bc11', 'pengangkut.kode_tps'],
                ['pengangkut.kode_tps', 'dokumen.' . $kode],
                'indigo',
            ],
            in_array($kode, ['640', '750'], true) => [
                'Kolom 18 (BC 1.1) + Kolom 20 (TPS) + ETA',
                'Bagian B (Pengangkut / TPS) + Bagian C',
                ['pengangkut.kode_tps', 'pengangkut.tanggal_tiba', 'pengangkut.nomor_bc11', 'pengangkut.pos_bc11'],
                ['pengangkut.kode_tps', 'dokumen.' . $kode],
                'indigo',
            ],
            in_array($kode, ['743', '760', '666'], true) => [
                'Kolom 19 (Dokumen) + Kontainer / Timbang',
                'Bagian B (Booking / Kontainer / ETD) + Bagian C',
                ['kontainer', 'transaksi.bruto', 'dokumen.' . $kode],
                ['pengangkut.tanggal_ekspor', 'kemasan.kontainer_rows', 'dokumen.' . $kode],
                'indigo',
            ],
            $kode === '430' => [
                'Kolom 25 (Asuransi LN/DN) + Kolom 19 (Dokumen)',
                'Bagian D (Asuransi) + Bagian C (Dokumen)',
                ['transaksi.asuransi', 'transaksi.kode_asuransi', 'dokumen.430'],
                ['transaksi.asuransi', 'transaksi.kode_asuransi', 'dokumen.430'],
                'blue',
            ],
            $kode === '111' => [
                'Kolom 19 (Dokumen) + Referensi Bank',
                'Bagian D (Bank Devisa DHE) + Bagian C',
                ['dokumen.111'],
                ['transaksi.bank_kode', 'transaksi.bank_nama', 'dokumen.111'],
                'emerald',
            ],
            in_array($kode, ['465', '454', '410', '315', '325', '331', '383', '384', '388'], true) => [
                'Kolom 19 (Dokumen) + Referensi Transaksi / Bayar',
                'Bagian A (Cara Bayar) + Bagian C (Dokumen)',
                ['dokumen.' . $kode, 'transaksi'],
                ['header.kode_cara_bayar', 'dokumen.' . $kode],
                'blue',
            ],
            $kode === '804' => [
                'Kolom 29-30 (Bruto & Netto) + Kolom 19 (Dokumen)',
                'Bagian B (Bruto & Netto) + Bagian C (Dokumen)',
                ['transaksi.bruto', 'transaksi.netto', 'dokumen.804'],
                ['kemasan.bruto', 'kemasan.netto', 'dokumen.804'],
                'purple',
            ],
            $isTechSpec => [
                'Kolom 32 (Spek Barang) + Barang Dokumen + Kolom 19',
                'Bagian E (Spek Barang) + Lampiran Barang',
                ['barang.spesifikasi', 'barang.barang_dokumen', 'dokumen.' . $kode],
                ['barang.spesifikasi', 'barang.barang_dokumen', 'dokumen.' . $kode],
                'purple',
            ],
            $isSka => [
                'Kolom 19 (SKA/COO) + Kolom 33 (Preferensi Tarif) + Barang',
                'Bagian C (SKA/COO) + Lampiran Barang',
                ['dokumen.' . $kode, 'barang.barang_dokumen', 'barang.keterangan_fasilitas'],
                ['dokumen.' . $kode, 'barang.barang_dokumen'],
                'emerald',
            ],
            $isLartas => [
                'Kolom 19 (Izin K/L) + Kolom 33 (Lartas) + Barang',
                $kode === '872'
                    ? 'Bagian A (Flag Migas) + Bagian C (Izin ESDM) + Bagian E (Lartas Barang)'
                    : 'Bagian C (Izin K/L) + Bagian E (Lartas Barang)',
                ['dokumen.' . $kode, 'barang.pernyataan_lartas', 'barang.barang_dokumen', 'barang.keterangan_fasilitas'],
                $kode === '872'
                    ? ['header.flag_migas', 'dokumen.872', 'barang.pernyataan_lartas', 'barang.barang_dokumen']
                    : ['dokumen.' . $kode, 'barang.pernyataan_lartas', 'barang.barang_dokumen'],
                'rose',
            ],
            $isFacility => [
                'Kolom 19 (SKEP) + Kolom 33 (Fasilitas BM/Pajak) + Barang',
                'Bagian A (Jenis Ekspor KITE/KB) + Bagian C + Barang',
                ['dokumen.' . $kode, 'barang.kode_fasilitas_bm', 'barang.barang_dokumen', 'barang.keterangan_fasilitas'],
                ['header.kode_jenis_ekspor', 'dokumen.' . $kode, 'barang.barang_dokumen'],
                'amber',
            ],
            $kode === '920' => [
                'Kolom 2 (NIB/API Importir) + Kolom 19',
                'Bagian A (NIB Eksportir) + Bagian C',
                ['entitas.importir_nib', 'entitas.importir_api', 'dokumen.920'],
                ['entitas.eksportir_nib', 'dokumen.920'],
                'slate',
            ],
            $kode === '921' => [
                'Kolom 5 (PPJK) + Kolom 19 (Surat Kuasa)',
                'Bagian A (PPJK) + Bagian C (Surat Kuasa)',
                ['entitas.ppjk', 'dokumen.921'],
                ['entitas.ppjk', 'dokumen.921'],
                'slate',
            ],
            default => [
                'Kolom 19 (Dokumen) + Lembar Lanjutan Dokumen',
                'Bagian C (Dokumen) + Lembar Lanjutan Dokumen',
                ['dokumen.' . $kode],
                ['dokumen.' . $kode],
                'slate',
            ],
        };

        return [
            'kode' => $kode,
            'label' => $label,
            'group' => $groupName,
            'pib_section' => $pibSection,
            'peb_section' => $pebSection,
            'pib_fields' => $pibFields,
            'peb_fields' => $pebFields,
            'auto_link_barang' => $autoLinkBarang,
            'is_lartas' => $isLartas,
            'is_facility' => $isFacility,
            'is_ska' => $isSka,
            'badge_color' => $badgeColor,
        ];
    }

    /**
     * Auto-deteksi komprehensif seluruh skema PIB (BC 2.0) dan PEB (BC 3.0) dari teks OCR,
     * daftar dokumen terklasifikasi (72 kode CEISA 4.0), dan konteks shipment/barang.
     * Semua nilai hasil deteksi bersifat rekomendasi otomatis yang tetap dapat diedit staff.
     *
     * @param  array<int, array<string, mixed>>  $detectedDocs
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function detectDeclarationSchema(
        array $detectedDocs,
        string $combinedText,
        bool $isExport,
        array $context = []
    ): array {
        $upper = strtoupper($combinedText);
        $docCodes = [];
        $docHints = [];
        foreach ($detectedDocs as $d) {
            if (!is_array($d)) {
                continue;
            }
            $k = trim((string) ($d['kode_dokumen'] ?? ($d['kodeDokumen'] ?? '')));
            if ($k !== '') {
                $docCodes[] = $k;
            }
            $docHints[] = strtoupper(trim(
                (string) ($d['nomor_dokumen'] ?? ($d['nomorDokumen'] ?? '')) . ' ' .
                (string) ($d['nama_dokumen'] ?? ($d['namaDokumen'] ?? '')) . ' ' .
                (string) ($d['filename'] ?? '')
            ));
        }
        $docCodes = array_values(array_unique($docCodes));
        $docHintText = implode(' ', $docHints);
        $fullHint = trim($upper . ' ' . $docHintText);

        $existing = is_array($context['existing_fields'] ?? null) ? $context['existing_fields'] : [];
        $items = is_array($context['items'] ?? null) ? $context['items'] : [];
        $caraAngkut = (string) ($context['cara_angkut'] ?? '1');
        $jenisKemasan = strtoupper(trim((string) ($context['jenis_kemasan'] ?? '')));
        $originCountry = strtoupper(trim((string) ($context['origin_country'] ?? '')));

        $hsList = [];
        foreach ($items as $it) {
            $hs = preg_replace('/[^0-9]/', '', (string) ($it['kode_hs'] ?? ($it['pos_tarif'] ?? ($it['hs_code'] ?? ''))));
            if ($hs !== '') {
                $hsList[] = $hs;
            }
        }

        if ($isExport) {
            // === SKEMA PEB (BC 3.0) ===
            $kodeJenisEkspor = (string) ($existing['kode_jenis_ekspor'] ?? '');
            if ($kodeJenisEkspor === '') {
                if (preg_match('/\b(RE[\-\s]?EKSPOR|RE[\-\s]?EXPORT|REEXPORT|RETURN\s+TO\s+SHIPPER|EX[\-\s]?IMPORT|KEMBALI\s+KE\s+LUAR\s+NEGERI)\b/i', $fullHint)) {
                    $kodeJenisEkspor = '3';
                } elseif (!empty(array_intersect($docCodes, ['912', '913', '914']))
                    || preg_match('/\b(KITE\s+PEMBEBASAN|KITE\s+PENGEMBALIAN|KAWASAN\s+BERIKAT|BONDED\s+ZONE|TPB|BC\s*2\.3|IMPOR\s+FASILITAS|EKSPOR\s+TERIKAT)\b/i', $fullHint)) {
                    $kodeJenisEkspor = '2';
                } elseif (!empty(array_intersect($docCodes, ['872', '943']))
                    || preg_match('/\b(EKSPOR\s+KHUSUS|BEA\s+KELUAR|MINERAL\s+MENTAH|KONCENTRAT|BATUBARA|COAL\s+EXPORT|CRUDE\s+PALM\s+OIL|CPO\s+EXPORT|MIGAS)\b/i', $fullHint)) {
                    $kodeJenisEkspor = '4';
                } else {
                    $kodeJenisEkspor = '1';
                }
            }

            $isMigasHs = collect($hsList)->contains(fn (string $hs) => str_starts_with($hs, '2709') || str_starts_with($hs, '2710') || str_starts_with($hs, '2711'));
            $isAgriFishHs = collect($hsList)->contains(function (string $hs): bool {
                $ch = (int) substr($hs, 0, 2);
                return $ch >= 1 && $ch <= 24;
            });

            $kodeKategoriEkspor = '1';
            if (in_array('872', $docCodes, true) || $isMigasHs
                || preg_match('/\b(MIGAS|CRUDE\s+OIL|LIQUEFIED\s+NATURAL\s+GAS|LNG|LPG|CONDENSATE|MINYAK\s+BUMI|GAS\s+ALAM|PETROLEUM)\b/i', $fullHint)) {
                $kodeKategoriEkspor = '3';
            } elseif (in_array($jenisKemasan, ['VG', 'VL', 'VQ', 'VR', 'VY', 'VO'], true)
                || preg_match('/\b(BULK\s+CARGO|IN\s+BULK|CURAH|BARGE|TONGKANG|MOTHER\s+VESSEL|DANA\s+SAWIT|BPDPKS|BEA\s+KELUAR|CPO)\b/i', $fullHint)) {
                $kodeKategoriEkspor = '2';
            } elseif (!empty(array_intersect($docCodes, ['853', '854', '856', '857', '858'])) || $isAgriFishHs
                || preg_match('/\b(PHYTOSANITARY|HEALTH\s+CERTIFICATE|PERIKANAN|PERTANIAN|FISHERY|KKP|KARANTINA\s+IKAN|KARANTINA\s+TUMBUHAN)\b/i', $fullHint)) {
                $kodeKategoriEkspor = '4';
            }

            $kodeCaraDagang = '1';
            if (preg_match('/\b(BARTER|IMBAL\s+DAGANG|COUNTER\s+TRADE)\b/i', $fullHint)) {
                $kodeCaraDagang = '2';
            } elseif (preg_match('/\b(CONSIGNMENT|KONSINYASI)\b/i', $fullHint)) {
                $kodeCaraDagang = '3';
            } elseif (preg_match('/\b(MAKLON|TOLL\s+MANUFACTURING|SUBCONTRACT|CUT[\s\-]?MAKE[\s\-]?TRIM|CMT\s+FEE)\b/i', $fullHint)) {
                $kodeCaraDagang = '4';
            }

            $kodeCaraBayar = (string) ($existing['kode_cara_bayar'] ?? '');
            if ($kodeCaraBayar === '') {
                if (in_array('465', $docCodes, true) || preg_match('/\b(LETTER\s+OF\s+CREDIT|IRREVOCABLE\s+L\/C|L\/C\s*NO|DOCUMENTARY\s+CREDIT)\b/i', $fullHint)) {
                    $kodeCaraBayar = '2';
                } elseif (in_array('454', $docCodes, true) || preg_match('/\b(ADVANCE\s+PAYMENT|TELEGRAPHIC\s+TRANSFER|T\/T\s+IN\s+ADVANCE|PREPAID|UANG\s+MUKA)\b/i', $fullHint)) {
                    $kodeCaraBayar = '3';
                } elseif (preg_match('/\b(DOCUMENTARY\s+COLLECTION|CASH\s+AGAINST\s+DOCUMENTS|\bCAD\b|\bD\/P\b|\bD\/A\b)\b/i', $fullHint)) {
                    $kodeCaraBayar = '4';
                } elseif (preg_match('/\b(FREE\s+OF\s+CHARGE|NO\s+COMMERCIAL\s+VALUE|SAMPLE\s+ONLY|FOC)\b/i', $fullHint)) {
                    $kodeCaraBayar = '9';
                } else {
                    $kodeCaraBayar = '1';
                }
            }

            $flagCurah = (
                $kodeKategoriEkspor === '2'
                || in_array($jenisKemasan, ['VG', 'VL', 'VQ', 'VR', 'VY', 'VO'], true)
                || preg_match('/\b(BULK\s+CARGO|IN\s+BULK|CARGO\s+CURAH|BARGE|DRY\s+BULK|LIQUID\s+BULK)\b/i', $fullHint)
            ) ? '1' : '2';

            $flagMigas = (string) ($existing['flag_migas'] ?? '');
            if ($flagMigas === '') {
                $flagMigas = ($kodeKategoriEkspor === '3' || in_array('872', $docCodes, true) || $isMigasHs) ? '1' : '2';
            }

            $flagBarkir = (
                preg_match('/\b(BARANG\s+KIRIMAN|COURIER|EXPRESS\s+PARCEL|DHL\s+EXPRESS|FEDEX|UPS\s+EXPRESS|TNT\s+EXPRESS|EMS\s+POST)\b/i', $fullHint)
                || ($caraAngkut === '4' && preg_match('/\b(AWB|AIR\s+WAYBILL)\b/i', $fullHint) && preg_match('/\b(DHL|FEDEX|UPS|TNT)\b/i', $fullHint))
            ) ? 'Y' : 'T';

            $jenisLabels = [
                '1' => 'Ekspor Biasa',
                '2' => 'Ekspor Terikat (KITE/KB)',
                '3' => 'Re-Ekspor (Ekspor Kembali)',
                '4' => 'Ekspor Komoditas Khusus',
            ];
            $kategoriLabels = [
                '1' => 'Umum',
                '2' => 'Curah / Bea Keluar',
                '3' => 'Minyak & Gas',
                '4' => 'Perikanan & Pertanian',
            ];
            $dagangLabels = [
                '1' => 'Biasa',
                '2' => 'Barter / Imbal Dagang',
                '3' => 'Konsinyasi',
                '4' => 'Maklon / Subkontrak',
                '9' => 'Lainnya',
            ];
            $bayarLabels = [
                '1' => 'Open Account',
                '2' => 'L/C',
                '3' => 'Advance Payment (T/T)',
                '4' => 'Collection (D/P - D/A)',
                '9' => 'Lainnya',
            ];

            $badges = [
                'BC 3.0 PEB',
                $jenisLabels[$kodeJenisEkspor] ?? 'Ekspor Biasa',
                'Kategori: ' . ($kategoriLabels[$kodeKategoriEkspor] ?? 'Umum'),
                'Dagang: ' . ($dagangLabels[$kodeCaraDagang] ?? 'Biasa'),
                'Bayar: ' . ($bayarLabels[$kodeCaraBayar] ?? 'Open Account'),
            ];
            if ($flagCurah === '1') {
                $badges[] = 'Curah (Ya)';
            }
            if ($flagMigas === '1') {
                $badges[] = 'Migas (Ya)';
            }
            if ($flagBarkir === 'Y') {
                $badges[] = 'Barang Kiriman (Ya)';
            }

            return [
                'type' => 'PEB_BC30',
                'kode_jenis_ekspor' => $kodeJenisEkspor,
                'kode_kategori_ekspor' => $kodeKategoriEkspor,
                'kode_cara_dagang' => $kodeCaraDagang,
                'kode_cara_bayar' => $kodeCaraBayar,
                'flag_curah' => $flagCurah,
                'flag_migas' => $flagMigas,
                'flag_barkir' => $flagBarkir,
                'schema_label' => implode(' • ', $badges),
                'schema_badges' => $badges,
            ];
        }

        // === SKEMA PIB (BC 2.0) ===
        $kodeJenisProsedur = preg_match('/\b(PIB\s+BERKALA|IMPOR\s+BERKALA|PERIODIC\s+DECLARATION)\b/i', $fullHint) ? '2' : '1';

        $kodeJenisImpor = '1';
        if (preg_match('/\b(IMPOR\s+SEMENTARA|TEMPORARY\s+IMPORT|ATA\s+CARNET|CPD\s+CARNET|EXHIBITION\s+GOODS|RE[\-\s]?EXPORT\s+AFTER)\b/i', $fullHint)) {
            $kodeJenisImpor = '2';
        } elseif (preg_match('/\b(PELAYANAN\s+SEGERA|RUSH\s+HANDLING|PERISHABLE\s+CARGO|LIVE\s+ANIMAL|JENAZAH|ORGAN\s+MANUSIA)\b/i', $fullHint)) {
            $kodeJenisImpor = '5';
        } elseif (preg_match('/\b(VOORUITSLAG|PENGELUARAN\s+DENGAN\s+JAMINAN\s+SEBELUM)\b/i', $fullHint)) {
            $kodeJenisImpor = '6';
        } elseif (preg_match('/\b(PIB\s+GABUNGAN|CONSOLIDATED\s+PIB)\b/i', $fullHint)) {
            $kodeJenisImpor = '9';
        }

        $kodeCaraBayar = '1';
        if ($kodeJenisProsedur === '2' || preg_match('/\b(PEMBAYARAN\s+BERKALA|BILLING\s+BERKALA)\b/i', $fullHint)) {
            $kodeCaraBayar = '2';
        } elseif (in_array($kodeJenisImpor, ['2', '6'], true)
            || preg_match('/\b(BANK\s+GARANSI|CUSTOMS\s+BOND|JAMINAN\s+TERTULIS|JAMINAN\s+TUNAI|SURETY\s+BOND|DENGAN\s+JAMINAN)\b/i', $fullHint)) {
            $kodeCaraBayar = '3';
        }

        $kodeTutupPu = '11';
        if (preg_match('/\bBC[\s\.\-]*1\.2\b/i', $fullHint)) {
            $kodeTutupPu = '12';
        } elseif (preg_match('/\bBC[\s\.\-]*1\.4\b/i', $fullHint)) {
            $kodeTutupPu = '14';
        }

        $kodeJenisNilai = 'NTR';
        if (preg_match('/\b(BARTER|IMBAL\s+DAGANG|COUNTER\s+TRADE)\b/i', $fullHint)) {
            $kodeJenisNilai = 'BTR';
        } elseif (preg_match('/\b(CONSIGNMENT|KONSINYASI)\b/i', $fullHint)) {
            $kodeJenisNilai = 'KNS';
        } elseif (preg_match('/\b(MAKLON|TOLL\s+MANUFACTURING|SUBCONTRACT|FREE\s+OF\s+CHARGE|NO\s+COMMERCIAL\s+VALUE)\b/i', $fullHint)) {
            $kodeJenisNilai = 'MKL';
        } elseif (preg_match('/\b(OPEN\s+ACCOUNT|NET\s*(?:30|45|60|90|120)\b|DEFERRED\s+PAYMENT|USANCE|PEMBAYARAN\s+KEMUDIAN)\b/i', $fullHint)) {
            $kodeJenisNilai = 'KMD';
        }

        $flagVd = preg_match('/\b(VOLUNTARY\s+DECLARATION|ROYALTY|ROYALTI|LICENSE\s+FEE|ASSIST\s+COST|SUBSEQUENT\s+PROCEEDS)\b/i', $fullHint) ? 'Y' : 'T';

        // Skema Tarif & Fasilitas Impor (Kolom 33 & Pungutan)
        $tariffScheme = 'MFN_UMUM';
        $recommendedFasBm = '1';
        $hasSkaDoc = !empty(array_intersect($docCodes, self::SKA_CODES));

        if (preg_match('/\b(BMDTP|BEA\s+MASUK\s+DITANGGUNG\s+PEMERINTAH)\b/i', $fullHint)) {
            $tariffScheme = 'BMDTP';
            $recommendedFasBm = '2';
        } elseif (in_array('913', $docCodes, true) || preg_match('/\b(KITE\s+PEMBEBASAN|KITE\s+PENGEMBALIAN|NIPER)\b/i', $fullHint)) {
            $tariffScheme = 'KITE';
            $recommendedFasBm = '6';
        } elseif (in_array('912', $docCodes, true) || preg_match('/\b(MASTERLIST|BKPM|OSS\s+FASILITAS\s+MESIN)\b/i', $fullHint)) {
            $tariffScheme = 'MASTERLIST';
            $recommendedFasBm = '6';
        } elseif (in_array('914', $docCodes, true) || preg_match('/\b(KAWASAN\s+BERIKAT|BONDED\s+ZONE|KEK|TPB|KAWASAN\s+EKONOMI\s+KHUSUS)\b/i', $fullHint)) {
            $tariffScheme = 'TPB_KB';
            $recommendedFasBm = '5';
        } elseif (in_array('915', $docCodes, true) || preg_match('/\b(SKB\s+PPN|SKB\s+PPH|SURAT\s+KETERANGAN\s+BEBAS)\b/i', $fullHint)) {
            $tariffScheme = 'SKB_PAJAK';
            $recommendedFasBm = '1';
        } elseif (in_array('911', $docCodes, true)) {
            $tariffScheme = 'SK_911';
            $recommendedFasBm = '6';
        } elseif (in_array('916', $docCodes, true)) {
            $tariffScheme = 'PKSI';
            $recommendedFasBm = '1';
        } elseif ($kodeJenisImpor === '2') {
            $tariffScheme = 'IMPOR_SEMENTARA';
            $recommendedFasBm = '6';
        } elseif (preg_match('/\b(RE[\-\s]?IMPOR|REIMPOR|RE[\-\s]?IMPORT|BARANG\s+DIIMPOR\s+KEMBALI)\b/i', $fullHint)) {
            $tariffScheme = 'RE_IMPOR';
            $recommendedFasBm = '6';
        } elseif ($hasSkaDoc || preg_match('/\b(FORM\s+E\b|FORM\s+D\b|FORM\s+AK\b|ACFTA|ATIGA|AKFTA|IJEPA|AJCEP|AANZFTA|AIFTA|RCEP|IA[\-\s]?CEPA|IK[\-\s]?CEPA|IE[\-\s]?CEPA|IUAE[\-\s]?CEPA|IP[\-\s]?PTA|IC[\-\s]?CEPA|D[\-\s]?8\s+PTA)\b/i', $fullHint)) {
            $recommendedFasBm = '4';
            if (preg_match('/\b(IA[\-\s]?CEPA|IACEPA)\b/i', $fullHint)) {
                $tariffScheme = 'IACEPA';
            } elseif (preg_match('/\b(IK[\-\s]?CEPA|IKCEPA)\b/i', $fullHint)) {
                $tariffScheme = 'IKCEPA';
            } elseif (preg_match('/\b(IE[\-\s]?CEPA|IECEPA|EFTA\s+CEPA)\b/i', $fullHint)) {
                $tariffScheme = 'IECEPA';
            } elseif (preg_match('/\b(IUAE[\-\s]?CEPA|IUAECEPA)\b/i', $fullHint)) {
                $tariffScheme = 'IUAECEPA';
            } elseif (preg_match('/\b(IP[\-\s]?PTA|IPPTA)\b/i', $fullHint)) {
                $tariffScheme = 'IPPTA';
            } elseif (preg_match('/\b(IC[\-\s]?CEPA|ICCEPA)\b/i', $fullHint)) {
                $tariffScheme = 'ICCEPA';
            } elseif (preg_match('/\b(D[\-\s]?8\s*PTA|D8PTA)\b/i', $fullHint)) {
                $tariffScheme = 'D8PTA';
            } elseif (str_contains($fullHint, 'RCEP')) {
                $tariffScheme = 'RCEP';
            } elseif (str_contains($fullHint, 'FORM D') || str_contains($fullHint, 'ATIGA')) {
                $tariffScheme = 'ATIGA';
            } elseif (str_contains($fullHint, 'FORM E') || str_contains($fullHint, 'ACFTA')) {
                $tariffScheme = 'ACFTA';
            } elseif (str_contains($fullHint, 'FORM AK') || str_contains($fullHint, 'AKFTA')) {
                $tariffScheme = 'AKFTA';
            } elseif (str_contains($fullHint, 'IJEPA') || str_contains($fullHint, 'JIEPA')) {
                $tariffScheme = 'IJEPA';
            } elseif (str_contains($fullHint, 'AJCEP') || str_contains($fullHint, 'FORM AJ')) {
                $tariffScheme = 'AJCEP';
            } elseif (str_contains($fullHint, 'AANZ')) {
                $tariffScheme = 'AANZFTA';
            } elseif (str_contains($fullHint, 'AIFTA') || str_contains($fullHint, 'FORM AI')) {
                $tariffScheme = 'AIFTA';
            } elseif ($originCountry === 'CN') {
                $tariffScheme = 'ACFTA';
            } elseif ($originCountry === 'KR') {
                $tariffScheme = 'AKFTA';
            } elseif ($originCountry === 'JP') {
                $tariffScheme = 'IJEPA';
            } elseif (in_array($originCountry, ['AU', 'NZ'], true)) {
                $tariffScheme = 'AANZFTA';
            } elseif ($originCountry === 'IN') {
                $tariffScheme = 'AIFTA';
            } elseif (in_array($originCountry, ['SG', 'MY', 'TH', 'VN', 'PH', 'BN', 'LA', 'KH', 'MM'], true)) {
                $tariffScheme = 'ATIGA';
            } else {
                $tariffScheme = 'SKA_UMUM';
            }
        }

        $prosedurLabels = ['1' => 'PIB Biasa', '2' => 'PIB Berkala'];
        $imporLabels = [
            '1' => 'Untuk Dipakai',
            '2' => 'Impor Sementara',
            '5' => 'Pelayanan Segera',
            '6' => 'Vooruitslag',
            '9' => 'PIB Gabungan',
        ];
        $bayarPibLabels = [
            '1' => 'Tunai/Biasa',
            '2' => 'Berkala',
            '3' => 'Dengan Jaminan',
            '9' => 'Lainnya',
        ];
        $tutupLabels = ['11' => 'BC 1.1', '12' => 'BC 1.2', '14' => 'BC 1.4'];

        $badges = [
            $prosedurLabels[$kodeJenisProsedur] ?? 'PIB Biasa',
            $imporLabels[$kodeJenisImpor] ?? 'Untuk Dipakai',
            'Bayar: ' . ($bayarPibLabels[$kodeCaraBayar] ?? 'Tunai'),
            $tutupLabels[$kodeTutupPu] ?? 'BC 1.1',
            'Nilai: ' . $kodeJenisNilai,
            'Tarif/Fasilitas: ' . $tariffScheme,
        ];
        if ($flagVd === 'Y') {
            $badges[] = 'Voluntary Declaration (Ya)';
        }
        if (!empty(array_intersect($docCodes, self::LARTAS_CODES))) {
            $badges[] = 'Wajib Lartas';
        }

        return [
            'type' => 'PIB_BC20',
            'kode_jenis_prosedur' => $kodeJenisProsedur,
            'kode_jenis_impor' => $kodeJenisImpor,
            'kode_cara_bayar' => $kodeCaraBayar,
            'kode_tutup_pu' => $kodeTutupPu,
            'kode_jenis_nilai' => $kodeJenisNilai,
            'flag_vd' => $flagVd,
            'tariff_scheme' => $tariffScheme,
            'recommended_fasilitas_bm' => $recommendedFasBm,
            'schema_label' => implode(' • ', $badges),
            'schema_badges' => $badges,
        ];
    }

    protected function sanitizeDocNumberCandidate(string $raw): ?string
    {
        $cand = strtoupper(trim($raw, " \t\n\r\0\x0B.:;-"));
        if (strlen($cand) < 3) {
            return null;
        }
        if (preg_match('/^(?:DATE|TANGGAL|OF|ISSUED|NUMBER|NO|NOMOR|IS|THE|INDONESIA|CHINA|PAGE)$/i', $cand)) {
            return null;
        }
        if (!preg_match('/[A-Z0-9]/', $cand)) {
            return null;
        }

        return $cand;
    }

    protected function parseDateString(string $raw): ?string
    {
        $clean = str_replace(['/', '.'], '-', trim($raw));
        try {
            return Carbon::parse($clean)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function detectTpsCode(string $text): ?string
    {
        $upper = strtoupper($text);
        if (preg_match('/\b(?:KODE\s*TPS|GUDANG\s*TPS|TERMINAL\s*TPS|TPS\s*LOKASI)[:\s#\-]*([A-Z0-9]{3,8})\b/i', $upper, $m)) {
            $cand = strtoupper(trim($m[1]));
            if (!in_array($cand, ['GUDANG', 'TPS', 'KODE', 'YA', 'TIDAK'], true)) {
                return $cand;
            }
        }

        $aliases = [
            'NPCT1' => ['NPCT1', 'NPCT 1', 'NEW PRIOK'],
            'JICT' => ['JICT', 'JAKARTA INTERNATIONAL CONTAINER'],
            'KOJA' => ['KOJA', 'TPK KOJA'],
            'MAL0' => ['MAL0', 'MUSTIKA ALAM LESTARI', 'TERMINAL 3'],
            'MTI1' => ['MTI1', 'MULTI TERMINAL INDONESIA', 'IPC LOGISTICS'],
            'GRAHA' => ['GRAHA SEGARA', 'GRAHA'],
            'MBP1' => ['MBP1', 'MITRA BINA PERSADA'],
            'TPKS' => ['TPKS', 'TANJUNG EMAS'],
            'TPSB' => ['TPSB', 'TANJUNG PERAK', 'TERMINAL PETIKEMAS SURABAYA'],
            'BLW1' => ['BLW1', 'BELAWAN'],
            'CGK1' => ['CGK1', 'SOEKARNO-HATTA', 'LINI 1 BANDARA'],
        ];
        foreach ($aliases as $code => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($upper, $kw)) {
                    return $code;
                }
            }
        }

        return null;
    }

    /**
     * @return array{kode:string,nama:string}|null
     */
    protected function detectBankDevisa(string $text): ?array
    {
        $upper = strtoupper($text);
        $banks = [
            'BMRI' => ['BMRI', 'BANK MANDIRI', 'MANDIRI'],
            'BBCA' => ['BBCA', 'BANK CENTRAL ASIA', 'BCA'],
            'BBNI' => ['BBNI', 'BANK NEGARA INDONESIA', 'BNI'],
            'BBRI' => ['BBRI', 'BANK RAKYAT INDONESIA', 'BRI'],
            'BNGA' => ['BNGA', 'CIMB NIAGA'],
            'BDMN' => ['BDMN', 'BANK DANAMON', 'DANAMON'],
            'BRIS' => ['BRIS', 'BANK SYARIAH INDONESIA', 'BSI'],
            'BBBA' => ['BBBA', 'BANK PERMATA', 'PERMATA'],
        ];

        foreach ($banks as $kode => $keywords) {
            foreach ($keywords as $kw) {
                if (preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $upper)) {
                    $defaultNames = [
                        'BMRI' => 'PT BANK MANDIRI (PERSERO) TBK',
                        'BBCA' => 'PT BANK CENTRAL ASIA TBK',
                        'BBNI' => 'PT BANK NEGARA INDONESIA (PERSERO) TBK',
                        'BBRI' => 'PT BANK RAKYAT INDONESIA (PERSERO) TBK',
                        'BNGA' => 'PT BANK CIMB NIAGA TBK',
                        'BDMN' => 'PT BANK DANAMON INDONESIA TBK',
                        'BRIS' => 'PT BANK SYARIAH INDONESIA TBK',
                        'BBBA' => 'PT BANK PERMATA TBK',
                    ];
                    return ['kode' => $kode, 'nama' => $defaultNames[$kode]];
                }
            }
        }

        return null;
    }

    protected function parseNumericAmount(string $raw): float
    {
        $s = preg_replace('/[^0-9,\.]/', '', $raw) ?? '';
        if ($s === '') {
            return 0.0;
        }
        if (str_contains($s, ',') && str_contains($s, '.')) {
            if (strrpos($s, ',') > strrpos($s, '.')) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {
                $s = str_replace(',', '', $s);
            }
        } elseif (str_contains($s, ',')) {
            $parts = explode(',', $s);
            $s = strlen(end($parts)) === 3 ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        }

        return round((float) $s, 2);
    }
}
