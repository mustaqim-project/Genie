<?php

namespace Tests\Unit;

use App\Models\CeisaReference;
use App\Services\Ceisa\CustomsDocumentClassifierService;
use Tests\TestCase;

class CustomsDocumentClassifierServiceTest extends TestCase
{
    public function test_placement_map_covers_all_official_ceisa_document_codes(): void
    {
        $catalog = CeisaReference::defaultDokumenCatalog();
        $placementMap = CustomsDocumentClassifierService::placementMap();

        $this->assertGreaterThanOrEqual(72, count($catalog));

        foreach (array_keys($catalog) as $kode) {
            $kodeStr = (string) $kode;
            $this->assertArrayHasKey($kodeStr, $placementMap, "Kode {$kodeStr} belum memiliki metadata penempatan PIB/PEB.");
            $entry = $placementMap[$kodeStr];
            $this->assertNotEmpty($entry['pib_section']);
            $this->assertNotEmpty($entry['peb_section']);
            $this->assertNotEmpty($entry['pib_fields']);
            $this->assertNotEmpty($entry['peb_fields']);
        }
    }

    public function test_deterministic_auto_detection_for_all_72_document_types(): void
    {
        $classifier = new CustomsDocumentClassifierService();

        $cases = [
            // Dokumen Utama & Komersial
            ['380', 'INV_2026_001.txt', "COMMERCIAL INVOICE\nInvoice No: INV-2026-001\nDate: 2026-08-10", false],
            ['217', 'PL_2026_001.txt', "PACKING LIST\nPacking List No: PL-2026-001\nGross Weight: 1200 KG", false],
            ['315', 'Sales_Contract_SC88.txt', "SALES CONTRACT\nContract No: SC-2026-88\nBuyer & Seller agree", false],
            ['325', 'Proforma_Invoice_PI99.txt', "PROFORMA INVOICE\nProforma No: PI-2026-99", false],
            ['331', 'Purchase_Order_PO77.txt', "PURCHASE ORDER\nP/O No: PO-2026-77", false],
            ['383', 'Debit_Note_DN12.txt', "DEBIT NOTE\nDocument No: DN-2026-12", false],
            ['384', 'Credit_Note_CN34.txt', "CREDIT NOTE\nDocument No: CN-2026-34", false],
            ['388', 'Faktur_Pajak_010.txt', "FAKTUR PAJAK\nE-FAKTUR\nNSFP: 010.000-26.00000012", false],
            ['410', 'Promissory_Note_PN1.txt', "PROMISSORY NOTE\nSurat Sanggup Bayar No: PN-001", false],
            ['430', 'Polis_Asuransi_Marine.txt', "MARINE CARGO INSURANCE POLICY\nPolicy No: POL-889900\nPremium: USD 245.50", false],
            ['454', 'Bukti_Transfer_TT_MT103.txt', "SWIFT MT103 TELEGRAPHIC TRANSFER REMITTANCE\nRef: TT-2026-55", true],
            ['465', 'LC_DocCredit_700.txt', "IRREVOCABLE DOCUMENTARY CREDIT\nL/C No: LC-2026-7788\nMT700", true],
            ['111', 'DHE_Bank_Mandiri.txt', "LAPORAN DEVISA HASIL EKSPOR (DHE)\nBank Devisa: PT Bank Mandiri\nRef DHE: DHE-9901", true],

            // Pengangkutan, Manifes & Penimbunan
            ['704', 'MBL_COSCO_9911.txt', "MASTER BILL OF LADING\nMBL No: MBL-COS-991122\nPort of Loading: CNSHA", false],
            ['705', 'HBL_FORWARDER_1122.txt', "HOUSE BILL OF LADING\nB/L No: HBL-112233\nPort of Loading: CNNGB", false],
            ['706', 'SWB_EVERGREEN_445.txt', "SEA WAYBILL / NON-NEGOTIABLE BILL OF LADING\nDocument No: SWB-445566", false],
            ['707', 'Inward_Manifest_BC11.txt', "INWARD MANIFEST BC 1.1\nNo. BC 1.1: 001234\nTgl BC 1.1: 2026-08-15\nPos: 0012 / Sub Pos: 0003\nKode TPS: NPCT1", false],
            ['714', 'House_Manifest_PosBC11.txt', "HOUSE MANIFEST CONSOLIDATION\nPos Master BC 1.1: 0021\nNo. BC 1.1: 004567", false],
            ['740', 'HAWB_DHL_5566.txt', "HOUSE AIR WAYBILL\nHAWB No: HAWB-556677", false],
            ['741', 'MAWB_SQ_176_8899.txt', "MASTER AIR WAYBILL\nMAWB No: 618-12345675", false],
            ['743', 'Booking_Confirmation_OOCL.txt', "BOOKING CONFIRMATION\nBooking No: BKG-OOCL-7711\nETD: 2026-08-22", true],
            ['640', 'Delivery_Order_DO_JICT.txt', "DELIVERY ORDER (DO)\nDO No: DO-JICT-9988\nTerminal: JICT\nETA: 2026-08-18", false],
            ['750', 'Notice_Of_Arrival_NOA.txt', "NOTICE OF ARRIVAL\nNOA No: NOA-2026-321\nKode TPS: KOJA\nETA: 2026-08-19", false],
            ['760', 'CLP_Container_List.txt', "CONTAINER LOAD PLAN\nDocument No: CLP-2026-10\nMSKU1234567 TEMU7654321", true],
            ['785', 'Cargo_Manifest_Vessel.txt', "CARGO MANIFEST / DAFTAR MUATAN KAPAL\nManifest No: CM-2026-09", false],
            ['666', 'Surat_Jalan_Tally_Sheet.txt', "TALLY SHEET / SURAT JALAN\nDocument No: TLY-2026-01\nGross Weight: 4500 KG\nNet Weight: 4200 KG", false],

            // Sertifikat Mutu, COA & Spesifikasi Barang
            ['800', 'COA_Polymer_Batch88.txt', "CERTIFICATE OF ANALYSIS\nCOA No: COA-2026-880\nInvoice No Reference: INV-OLD-01\nBatch No: B880\nPurity: 99.5%", false],
            ['801', 'Spesifikasi_Barang_Pump.txt', "SPESIFIKASI BARANG / TECHNICAL SPECIFICATION\nSpec No: SPEC-PMP-2026\nModel: Centrifugal 15KW 380V", false],
            ['802', 'Brosur_Mesin_2026.txt', "PRODUCT BROCHURE / KATALOG PRODUK\nDocument No: CAT-2026-02", false],
            ['803', 'MSDS_Polycarboxylate.txt', "MATERIAL SAFETY DATA SHEET (SDS)\nMSDS No: MSDS-PCE-09\nCAS No: 25322-68-3\nHazard Identification", false],
            ['804', 'Certificate_of_Weight_COW.txt', "CERTIFICATE OF WEIGHT\nWeight List No: COW-2026-04\nGross Weight: 18500.50 KG\nNet Weight: 18000.00 KG", false],
            ['805', 'Inspection_COQ_SGS.txt', "CERTIFICATE OF QUALITY / PRE-SHIPMENT INSPECTION\nCert No: COQ-2026-77", false],
            ['806', 'Mill_Test_Certificate_MTC.txt', "MILL TEST CERTIFICATE EN 10204\nMTC No: MTC-STEEL-901\nHeat Number: H9981", false],
            ['807', 'Fumigation_Certificate_01.txt', "FUMIGATION CERTIFICATE\nCertificate No: FUM-2026-441\nMethyl Bromide", false],
            ['808', 'ISPM15_Non_Wood_Decl.txt', "ISPM-15 NON-WOOD PACKING DECLARATION\nDocument No: ISPM-2026-11", false],
            ['809', 'CFS_GMP_Certificate.txt', "CERTIFICATE OF FREE SALE (CFS) / GMP\nCertificate No: CFS-2026-66", false],
            ['815', 'Test_Report_Conformity.txt', "CERTIFICATE OF CONFORMITY / LAB TEST REPORT\nReport No: TR-2026-815", false],

            // SKA / COO & Preferensi (CEISA 4.0 & INSW: 860 = e-COO / e-Form E China, 861 = COO Manual)
            ['860', 'eCOO_Inatrade_860.txt', "ELECTRONIC CERTIFICATE OF ORIGIN (E-COO)\nE-COO No: ID-2026-E860123", true],
            ['860', 'Form_E_ACFTA_2026.txt', "CERTIFICATE OF ORIGIN FORM E ASEAN-CHINA (ACFTA)\nReference No: E263201009911", false],
            ['861', 'COO_Manual_Form_AI_2026.txt', "CERTIFICATE OF ORIGIN FORM AI ASEAN-INDIA\nHardcopy Manual COO No: IN-2026-861001", false],
            ['863', 'SKA_Non_Preferensi_01.txt', "NON-PREFERENTIAL CERTIFICATE OF ORIGIN\nReference No: NP-2026-863", false],
            ['864', 'Origin_Declaration_RCEP.txt', "INVOICE DECLARATION / ORIGIN DECLARATION\nCertified Exporter Declaration Ref: OD-2026-864", false],
            ['865', 'Back_To_Back_COO_SG.txt', "BACK-TO-BACK CERTIFICATE OF ORIGIN\nReference No: B2B-SG-2026-865", false],

            // Perizinan Lartas K/L (19 Kode)
            ['810', 'PI_Kemendag_Baja.txt', "PERSETUJUAN IMPOR KEMENDAG\nNomor Izin: 04.PI-12.26.0001", false],
            ['814', 'Laporan_Surveyor_LS.txt', "LAPORAN SURVEYOR KSO SCISI\nNo. LS: LS-2026-81400", false],
            ['831', 'Karantina_Barantan_01.txt', "SERTIFIKAT KARANTINA BADAN KARANTINA INDONESIA\nNomor: KAR-2026-831", false],
            ['852', 'SKI_BPOM_Obat.txt', "SURAT KETERANGAN IMPOR (SKI BPOM)\nNomor: SKI-BPOM-2026-852", false],
            ['853', 'Sertifikat_SDPPI_Postel.txt', "SERTIFIKAT ALAT TELEKOMUNIKASI SDPPI POSTEL KOMINFO\nNomor: SDPPI-2026-853", false],
            ['854', 'VLegal_SVLK_Kayu.txt', "DOKUMEN V-LEGAL / FLEGT\nNomor V-Legal: 26.00123-0001.VL.ID", true],
            ['856', 'Karantina_Ikan_KKP.txt', "SERTIFIKAT KARANTINA IKAN KKP BKIPM\nNomor: KIPM-2026-856", false],
            ['857', 'SPPT_SNI_LSPro.txt', "SERTIFIKAT STANDAR NASIONAL INDONESIA (SPPT SNI)\nNo. SPPT: SNI-2026-857", false],
            ['858', 'Pertek_Kemenperin_Steel.txt', "PERTIMBANGAN TEKNIS KEMENPERIN (PERTEK)\nNomor: PERTEK-2026-858", false],
            ['862', 'Phytosanitary_Cert.txt', "PHYTOSANITARY CERTIFICATE KARANTINA TUMBUHAN\nCertificate No: PHY-2026-862", false],
            ['872', 'Izin_ESDM_Migas.txt', "REKOMENDASI ESDM DITJEN MIGAS\nNomor: ESDM-2026-872", true],
            ['880', 'LS_Ekspor_Minerba.txt', "LAPORAN SURVEYOR EKSPOR (LS EKSPOR)\nNo. LS: LSE-2026-880", true],
            ['882', 'Izin_Limbah_NonB3_KLHK.txt', "REKOMENDASI IMPOR LIMBAH NON-B3 KLHK\nNomor: KLHK-B3-882", false],
            ['885', 'Izin_Polri_Handak.txt', "REKOMENDASI MABES POLRI BAHAN PELEDAK\nNomor: POLRI-885", false],
            ['888', 'Izin_Bapeten_Radioaktif.txt', "IZIN BAPETEN ZAT RADIOAKTIF\nNomor: BAPETEN-888", false],
            ['943', 'KH5_Karantina_Hewan.txt', "KH-5 SERTIFIKAT KESEHATAN HEWAN KARANTINA\nNomor: KH5-2026-943", false],
            ['944', 'KH7_Izin_Hewan.txt', "KH-7 PERSETUJUAN PEMASUKAN HEWAN\nNomor: KH7-2026-944", false],
            ['951', 'Health_Certificate_HC.txt', "HEALTH CERTIFICATE / VETERINARY CERTIFICATE\nCertificate No: HC-2026-951", false],
            ['952', 'Sertifikat_Halal_BPJPH.txt', "SERTIFIKAT HALAL BPJPH SIHALAL\nNomor: ID3111000012345", false],
            ['820', 'PE_Kemendag_Hewan.txt', "IZIN EKSPOR KEMENDAG\nNomor Izin: PE-2026-820", true],
            ['956', 'IT_Kemendag_HKT.txt', "IMPORTIR TERDAFTAR IT TELEPON SELULER\nNomor Izin: IT-2026-956", false],
            ['958', 'LS_Impor_BMTB.txt', "LS IMPOR LAPORAN SURVEYOR IMPOR\nNomor Izin: LS-2026-958", false],
            ['959', 'PI_Impor_Hewan.txt', "PI HEWAN / PI BARANG MODAL\nNomor Izin: PI-2026-959", false],

            // Fasilitas Kepabeanan / SKEP (6 Kode)
            ['911', 'SKEP_Pembebasan_PMK.txt', "SURAT KEPUTUSAN PEMBEBASAN BEA MASUK\nNomor SKEP: KEP-911/WBC/2026", false],
            ['912', 'SKEP_Masterlist_BKPM.txt', "SKEP MASTERLIST BKPM INVESTASI\nNomor SKEP: KEP-912/BKPM/2026", false],
            ['913', 'SKEP_KITE_Pembebasan.txt', "SKEP KITE PEMBEBASAN NIPER\nNomor SKEP: KEP-913/KM.4/2026", false],
            ['914', 'SKEP_Kawasan_Berikat.txt', "SKEP KAWASAN BERIKAT TPB PDKB\nNomor SKEP: KEP-914/WBC/2026", false],
            ['915', 'SKB_PPN_PPh22_DJP.txt', "SURAT KETERANGAN BEBAS PPN SKB PPH PASAL 22\nNomor: SKB-915/DJP/2026", false],
            ['916', 'PKSI_Penetapan_Klasifikasi.txt', "PKSI PENETAPAN KLASIFIKASI SEBELUM IMPOR\nNomor: PKSI-916/2026", false],

            // Legalitas & Custom
            ['920', 'NIB_OSS_Perusahaan.txt', "NOMOR INDUK BERUSAHA (NIB OSS RBA)\nNIB: 8120101980731\nAPI-U", false],
            ['921', 'Surat_Kuasa_PPJK.txt', "SURAT KUASA KEPABEANAN PPJK\nNomor: SK-PPJK-2026-921", false],
            ['922', 'Surat_Pernyataan_Importir.txt', "SURAT PERNYATAAN IMPORTIR\nNomor: SP-2026-922", false],
            ['923', 'Surat_Tugas_Lapangan.txt', "SURAT TUGAS PENGAMBILAN DO\nNomor: ST-2026-923", false],
            ['999', 'Lampiran_Foto_Kondisi_Muatan.txt', "FOTO KONDISI KONTAINER DI GUDANG\nNomor: IMG-999", false],
        ];

        $coveredCodes = [];
        foreach ($cases as [$expectedKode, $fileName, $sampleText, $isExport]) {
            $coveredCodes[] = $expectedKode;
            $result = $classifier->classify($fileName, $sampleText, $isExport);
            $this->assertSame(
                $expectedKode,
                $result['kode_dokumen'],
                "Gagal mendeteksi {$fileName}: dapat {$result['kode_dokumen']} ({$result['label']}) alih-alih {$expectedKode}"
            );
            $this->assertNotEmpty($result['nomor_dokumen']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $result['tanggal_dokumen']);
            $this->assertSame($expectedKode, $result['placement']['kode']);
        }

        // Pastikan seluruh 72 kode pada katalog resmi CEISA benar-benar diuji
        $catalogCodes = array_map('strval', array_keys(CeisaReference::defaultDokumenCatalog()));
        $missingTests = array_diff($catalogCodes, array_unique($coveredCodes));
        $this->assertSame([], $missingTests, 'Ada kode dokumen katalog CEISA yang belum diuji: ' . implode(', ', $missingTests));
    }

    public function test_extract_structured_fields_captures_bc11_tps_insurance_weight_spec_dhe_and_nib(): void
    {
        $classifier = new CustomsDocumentClassifierService();

        $manifest = $classifier->classify(
            'Manifest_BC11.txt',
            "INWARD MANIFEST\nNo. BC 1.1: 004321\nTgl BC 1.1: 2026-09-01\nPos: 12 / Sub Pos: 5\nTerminal: NPCT1\nETA: 2026-09-02",
            false
        );
        $this->assertSame('707', $manifest['kode_dokumen']);
        $this->assertSame('004321', $manifest['extracted_fields']['nomor_bc11']);
        $this->assertSame('2026-09-01', $manifest['extracted_fields']['tanggal_bc11']);
        $this->assertSame('0012', $manifest['extracted_fields']['pos_bc11']);
        $this->assertSame('0005', $manifest['extracted_fields']['subpos_bc11']);
        $this->assertSame('NPCT1', $manifest['extracted_fields']['kode_tps']);
        $this->assertSame('2026-09-02', $manifest['extracted_fields']['tanggal_tiba']);

        $insDn = $classifier->classify(
            'Polis_Asuransi_Jasindo.txt',
            "POLIS ASURANSI KARGO\nPT Asuransi Jasa Indonesia\nPolis No: POL-DN-01\nPremium: USD 185.75",
            false
        );
        $this->assertSame('430', $insDn['kode_dokumen']);
        $this->assertSame('DN', $insDn['extracted_fields']['kode_asuransi']);
        $this->assertSame(185.75, $insDn['extracted_fields']['asuransi']);

        $coa = $classifier->classify(
            'COA_Chemical.txt',
            "CERTIFICATE OF ANALYSIS\nCOA No: COA-901\nBatch No: LOT-8821A\nCAS No: 7732-18-5\nPurity: 99.8% Min",
            false
        );
        $this->assertSame('800', $coa['kode_dokumen']);
        $this->assertTrue($coa['extracted_fields']['auto_link_barang']);
        $this->assertStringContainsString('LOT-8821A', $coa['extracted_fields']['spesifikasi_ringkas']);
        $this->assertStringContainsString('7732-18-5', $coa['extracted_fields']['spesifikasi_ringkas']);

        $dhe = $classifier->classify(
            'DHE_Mandiri.txt',
            "BANK DEVISA HASIL EKSPOR (DHE)\nPT BANK MANDIRI (PERSERO) TBK\nRef DHE: DHE-BMRI-01",
            true
        );
        $this->assertSame('111', $dhe['kode_dokumen']);
        $this->assertSame('BMRI', $dhe['extracted_fields']['bank_kode']);

        $nib = $classifier->classify(
            'NIB_Perusahaan.txt',
            "NOMOR INDUK BERUSAHA (NIB)\nNIB: 9120009876543\nAPI-P",
            false
        );
        $this->assertSame('920', $nib['kode_dokumen']);
        $this->assertSame('9120009876543', $nib['extracted_fields']['nib']);
        $this->assertSame('02', $nib['extracted_fields']['api_type']);
    }

    public function test_detect_declaration_schema_covers_all_pib_and_peb_schemes(): void
    {
        $classifier = new CustomsDocumentClassifierService();

        // 1. PIB Skema Umum / MFN
        $pibUmum = $classifier->detectDeclarationSchema([], "COMMERCIAL INVOICE\nPayment Terms: T/T In Advance", false);
        $this->assertSame('1', $pibUmum['kode_jenis_prosedur']);
        $this->assertSame('1', $pibUmum['kode_jenis_impor']);
        $this->assertSame('1', $pibUmum['kode_cara_bayar']);
        $this->assertSame('11', $pibUmum['kode_tutup_pu']);
        $this->assertSame('NTR', $pibUmum['kode_jenis_nilai']);
        $this->assertSame('MFN_UMUM', $pibUmum['tariff_scheme']);

        // 2. PIB FTA Preferensi (IA-CEPA / IK-CEPA / IE-CEPA / ACFTA)
        $iaCepa = $classifier->detectDeclarationSchema([['kode_dokumen' => '861', 'nomor_dokumen' => 'IA-CEPA-2026']], 'INDONESIA AUSTRALIA IA-CEPA CERTIFICATE OF ORIGIN', false);
        $this->assertSame('IACEPA', $iaCepa['tariff_scheme']);
        $this->assertSame('4', $iaCepa['recommended_fasilitas_bm']);

        $ikCepa = $classifier->detectDeclarationSchema([['kode_dokumen' => '861', 'nomor_dokumen' => 'IK-CEPA-99']], 'INDONESIA KOREA IK-CEPA ORIGIN', false);
        $this->assertSame('IKCEPA', $ikCepa['tariff_scheme']);

        $ieCepa = $classifier->detectDeclarationSchema([['kode_dokumen' => '864', 'nomor_dokumen' => 'EFTA-01']], 'IE-CEPA EFTA ORIGIN DECLARATION', false);
        $this->assertSame('IECEPA', $ieCepa['tariff_scheme']);

        // 3. PIB Fasilitas Fiskal (KITE, Masterlist, Kawasan Berikat, BMDTP)
        $kitePib = $classifier->detectDeclarationSchema([['kode_dokumen' => '913', 'nomor_dokumen' => 'KEP-913']], 'KITE PEMBEBASAN NIPER', false);
        $this->assertSame('KITE', $kitePib['tariff_scheme']);
        $this->assertSame('6', $kitePib['recommended_fasilitas_bm']);

        $bmdtp = $classifier->detectDeclarationSchema([], 'FASILITAS BMDTP BEA MASUK DITANGGUNG PEMERINTAH', false);
        $this->assertSame('BMDTP', $bmdtp['tariff_scheme']);
        $this->assertSame('2', $bmdtp['recommended_fasilitas_bm']);

        // 4. PIB Prosedur Khusus: Impor Sementara + Jaminan, Vooruitslag, Pelayanan Segera, PIB Berkala + BC 1.2 + KMD + VD
        $impSementara = $classifier->detectDeclarationSchema([], 'IMPOR SEMENTARA ATA CARNET DENGAN JAMINAN BANK GARANSI', false);
        $this->assertSame('2', $impSementara['kode_jenis_impor']);
        $this->assertSame('3', $impSementara['kode_cara_bayar']);
        $this->assertSame('IMPOR_SEMENTARA', $impSementara['tariff_scheme']);

        $vooruit = $classifier->detectDeclarationSchema([], 'VOORUITSLAG PENGELUARAN DENGAN JAMINAN', false);
        $this->assertSame('6', $vooruit['kode_jenis_impor']);
        $this->assertSame('3', $vooruit['kode_cara_bayar']);

        $rush = $classifier->detectDeclarationSchema([], 'PELAYANAN SEGERA RUSH HANDLING PERISHABLE CARGO', false);
        $this->assertSame('5', $rush['kode_jenis_impor']);

        $berkala = $classifier->detectDeclarationSchema([], "PIB BERKALA\nBC 1.2\nPAYMENT TERMS: OPEN ACCOUNT NET 60\nVOLUNTARY DECLARATION ROYALTY", false);
        $this->assertSame('2', $berkala['kode_jenis_prosedur']);
        $this->assertSame('2', $berkala['kode_cara_bayar']);
        $this->assertSame('12', $berkala['kode_tutup_pu']);
        $this->assertSame('KMD', $berkala['kode_jenis_nilai']);
        $this->assertSame('Y', $berkala['flag_vd']);

        // 5. PEB Skema Lengkap (KITE/KB, Re-Ekspor, Curah, Migas, Perikanan, Barang Kiriman, Maklon, L/C)
        $pebCurah = $classifier->detectDeclarationSchema([['kode_dokumen' => '880', 'nomor_dokumen' => 'LS-880']], "BULK CARGO CURAH\nBEA KELUAR\nLETTER OF CREDIT L/C NO LC-01", true, ['jenis_kemasan' => 'VQ']);
        $this->assertSame('4', $pebCurah['kode_jenis_ekspor']);
        $this->assertSame('2', $pebCurah['kode_kategori_ekspor']);
        $this->assertSame('2', $pebCurah['kode_cara_bayar']);
        $this->assertSame('1', $pebCurah['flag_curah']);
        $this->assertSame('2', $pebCurah['flag_migas']);
        $this->assertSame('T', $pebCurah['flag_barkir']);

        $pebMigas = $classifier->detectDeclarationSchema([['kode_dokumen' => '872', 'nomor_dokumen' => 'ESDM-01']], 'CRUDE OIL LNG MIGAS EXPORT', true);
        $this->assertSame('3', $pebMigas['kode_kategori_ekspor']);
        $this->assertSame('1', $pebMigas['flag_migas']);

        $pebReEks = $classifier->detectDeclarationSchema([], 'RE-EKSPOR RETURN TO SHIPPER TOLL MANUFACTURING MAKLON ADVANCE PAYMENT', true);
        $this->assertSame('3', $pebReEks['kode_jenis_ekspor']);
        $this->assertSame('4', $pebReEks['kode_cara_dagang']);
        $this->assertSame('3', $pebReEks['kode_cara_bayar']);

        $pebBarkir = $classifier->detectDeclarationSchema([], 'BARANG KIRIMAN DHL EXPRESS PARCEL', true, ['cara_angkut' => '4']);
        $this->assertSame('Y', $pebBarkir['flag_barkir']);
    }
}
