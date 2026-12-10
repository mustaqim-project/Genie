<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use App\Services\Shipment\DocumentExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PpjkMultiSchemaCaseStudiesTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;
    protected Client $importerClient;
    protected Client $exporterClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        Storage::fake('public');
        Storage::fake('private');

        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
        ]);

        $permCodes = [
            'document.view',
            'document.create',
            'document.edit',
            'document.edit_after_ceisa',
            'ceisa.submit',
            'ceisa.view',
        ];
        $permIds = [];
        foreach ($permCodes as $code) {
            $permIds[] = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'core'])->id;
        }

        $role = Role::firstOrCreate(['code' => 'R-PPJK-CASESTUDY'], ['name' => 'Senior PPJK Case Study']);
        $role->permissions()->syncWithoutDetaching($permIds);

        $this->staff = User::factory()->create(['name' => 'Staff PPJK Senior', 'is_active' => true]);
        $this->staff->roles()->sync([$role->id]);

        $this->importerClient = Client::firstOrCreate(
            ['code' => 'CLI-CASE-IMP'],
            [
                'name' => 'PT IMPORTIR NUSANTARA JAYA',
                'npwp' => '012345678901234',
                'nib' => '9120001112223',
                'address' => 'Jl. Yos Sudarso No. 88, Tanjung Priok, Jakarta Utara',
                'client_type' => 'IMPORTIR_UMUM',
                'is_active' => true,
            ]
        );

        $this->exporterClient = Client::firstOrCreate(
            ['code' => 'CLI-CASE-EXP'],
            [
                'name' => 'PT EKSPORTIR MANDIRI SENTOSA',
                'npwp' => '023456789012345',
                'nib' => '9120004445556',
                'address' => 'Kawasan Industri Jababeka Blok K-12, Bekasi',
                'client_type' => 'EKSPORTIR',
                'is_active' => true,
            ]
        );
    }

    /**
     * Helper verifikasi lengkap skema BC 2.0 (PIB):
     * compliance, serialize + JSON Schema v.0.5.7.23, PDF preview HTML + binary download.
     */
    protected function assertBc20SchemaComplianceAndPdf(CeisaDocument $doc, array $expectedHtmlStrings = []): void
    {
        $doc->refresh();
        $payload = $doc->raw_payload;

        $compliance = DocumentBC20Service::validateCompliance($payload);
        $this->assertTrue($compliance['valid'], 'Compliance BC 2.0 gagal: ' . json_encode($compliance['errors']));

        $serialized = CeisaPayloadSerializer::serialize($payload, '20');
        $official = CeisaPayloadSerializer::validateOfficialSchema($serialized, '20');
        $this->assertSame(CeisaPayloadSerializer::BC20_SCHEMA_VERSION, $official['schema_version']);
        $this->assertTrue($official['valid'], 'Official Schema BC 2.0 gagal: ' . json_encode($official['errors']));

        $shipment = $doc->ensureShipment();

        $previewRes = $this->actingAs($this->staff)->get(route('pdf.pib', ['id' => $shipment->id]));
        $previewRes->assertOk();
        foreach ($expectedHtmlStrings as $needle) {
            $previewRes->assertSee($needle, false);
        }

        $pdfDownload = $this->actingAs($this->staff)->get(route('pdf.pib', ['id' => $shipment->id, 'download' => 1]));
        $pdfDownload->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfDownload->headers->get('content-type'));
    }

    /**
     * Helper verifikasi lengkap skema BC 3.0 (PEB):
     * compliance, serialize + JSON Schema v.0.5.29, PDF preview HTML + binary download.
     */
    protected function assertBc30SchemaComplianceAndPdf(CeisaDocument $doc, array $expectedHtmlStrings = []): void
    {
        $doc->refresh();
        $payload = $doc->raw_payload;

        $compliance = DocumentBC30Service::validateCompliance($payload);
        $this->assertTrue($compliance['valid'], 'Compliance BC 3.0 gagal: ' . json_encode($compliance['errors']));

        $serialized = CeisaPayloadSerializer::serialize($payload, '30');
        $official = CeisaPayloadSerializer::validateOfficialSchema($serialized, '30');
        $this->assertSame(CeisaPayloadSerializer::BC30_SCHEMA_VERSION, $official['schema_version']);
        $this->assertTrue($official['valid'], 'Official Schema BC 3.0 gagal: ' . json_encode($official['errors']));

        $shipment = $doc->ensureShipment();

        $previewRes = $this->actingAs($this->staff)->get(route('pdf.peb', ['id' => $shipment->id]));
        $previewRes->assertOk();
        foreach ($expectedHtmlStrings as $needle) {
            $previewRes->assertSee($needle, false);
        }

        $pdfDownload = $this->actingAs($this->staff)->get(route('pdf.peb', ['id' => $shipment->id, 'download' => 1]));
        $pdfDownload->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfDownload->headers->get('content-type'));
    }

    protected function extractWizardStateFromBc20Edit(CeisaDocument $doc): array
    {
        $html = $this->actingAs($this->staff)->get(route('bc20.edit', $doc->id))->assertOk()->getContent();
        $this->assertSame(
            1,
            preg_match('/const\s+initialWizard\s*=\s*(\{.*?\});\s*\r?\n\s*const\s+initialFiles/s', $html, $m),
            'const initialWizard tidak ditemukan di edit BC 2.0.'
        );
        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    protected function extractWizardStateFromBc30Edit(CeisaDocument $doc): array
    {
        $html = $this->actingAs($this->staff)->get(route('bc30.edit', $doc->id))->assertOk()->getContent();
        $this->assertSame(
            1,
            preg_match('/const\s+initialWizard\s*=\s*(\{.*?\});\s*\r?\n\s*const\s+initialFiles/s', $html, $m),
            'const initialWizard tidak ditemukan di edit BC 3.0.'
        );
        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_case_01_pib_impor_umum_mfn_fcl_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'kode_jenis_impor' => '1',
            'kode_jenis_prosedur' => '1',
            'kode_cara_bayar' => '1',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 100,
            'bruto' => 3200,
            'netto' => 3000,
            'importir_nama' => $this->importerClient->name,
            'importir_npwp' => $this->importerClient->npwp,
            'importir_api' => '01',
            'supplier_nama' => 'YOKOHAMA PRECISION CORP',
            'supplier_negara' => 'JP',
            'supplier_alamat' => 'Yokohama Port Zone 3',
            'invoice_no' => 'INV-MFN-01',
            'invoice_date' => '2026-12-01',
            'bl_no' => 'OOLU2026MFN01',
            'bl_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV OOCL INDONESIA',
            'nomor_voyage' => '042S',
            'pelabuhan_muat' => 'JPYOK',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '004120',
            'tanggal_bc11' => '2026-12-03',
            'pos_bc11' => '0015',
            'kode_tps' => 'KOJA',
            'tanggal_tiba' => '2026-12-04',
            'nomor_kontainer' => 'OOLU9876543',
            'ukuran_kontainer' => '40',
            'jumlah_kemasan' => 25,
            'kode_kemasan' => 'CR',
            'barang' => [
                [
                    'hs_code' => '84834090',
                    'uraian' => 'INDUSTRIAL GEARBOX TRANSMISSION UNIT',
                    'merk' => 'NABTESCO',
                    'tipe' => 'RV-80E',
                    'jumlah_satuan' => 25,
                    'kode_satuan' => 'NMB',
                    'fob' => 10000,
                    'netto' => 3000,
                    'bruto' => 3200,
                    'tarif_bm' => 10,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc20.show', $doc->id));

        // CIF = 10,600 * 16,000 = 169,600,000; BM 10% = 16,960,000; PPN 11% = 20,521,600; PPh 2.5% = 4,664,000
        $pungutan = $doc->raw_payload['pungutan'];
        $this->assertEquals(16960000.0, (float) $pungutan['BM']['dibayar']);
        $this->assertEquals(20521600.0, (float) $pungutan['PPN']['dibayar']);
        $this->assertEquals(4664000.0, (float) $pungutan['PPH']['dibayar']);

        $w = $this->extractWizardStateFromBc20Edit($doc);
        $w['pengangkut']['nomor_voyage'] = '043S';
        $this->putJson(route('bc20.update', $doc->id), ['wizard_payload' => json_encode($w)])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertBc20SchemaComplianceAndPdf($doc, [
            'PEMBERITAHUAN IMPOR BARANG (PIB)',
            'OOLU9876543',
            'INDUSTRIAL GEARBOX TRANSMISSION UNIT',
            'API-U',
            'BYR',
        ]);
    }

    public function test_case_02_pib_fta_acfta_form_e_ocr_bundle_to_pdf_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $invFile = UploadedFile::fake()->createWithContent('INV_ACFTA.txt', implode("\n", [
            'COMMERCIAL INVOICE',
            'INVOICE NO: INV-ACFTA-2026',
            'DATE: 2026-12-01',
            'CURRENCY: USD',
            'PORT OF LOADING: CNSHA',
            'PORT OF DISCHARGE: IDTPP',
            '1 CNC MILLING SPINDLE MOTOR 10 PCS USD 500.00 USD 5,000.00',
            'TOTAL AMOUNT: USD 5,000.00',
        ]));
        $blFile = UploadedFile::fake()->createWithContent('HBL_ACFTA.txt', implode("\n", [
            'HOUSE BILL OF LADING',
            'B/L NO: COSU99887766',
            'VESSEL: MV COSCO ASIA',
            'VOYAGE NO: 118S',
            'PORT OF LOADING: CNSHA',
            'PORT OF DISCHARGE: IDTPP',
            'BC 1.1: 003110 POS 0009',
        ]));
        $formEFile = UploadedFile::fake()->createWithContent('FORM_E_ACFTA.txt', implode("\n", [
            'CERTIFICATE OF ORIGIN FORM E',
            'ACFTA PREFERENTIAL TARIFF',
            'REFERENCE NO: E263100998811',
            'DATE: 2026-12-01',
            'ORIGIN: CHINA',
        ]));

        $extracted = app(DocumentExtractionService::class)->extractFromDocuments(
            [$invFile, $blFile, $formEFile],
            $this->importerClient->id,
            null,
            false,
            'IMPORT'
        );

        $this->assertContains('861', collect($extracted['detected_supporting_docs'])->pluck('kode_dokumen')->all());

        $payload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 5000,
            'freight' => 300,
            'asuransi' => 50,
            'bruto' => 600,
            'netto' => 540,
            'importir_nama' => $this->importerClient->name,
            'importir_npwp' => $this->importerClient->npwp,
            'supplier_nama' => 'SHANGHAI SPINDLE CO LTD',
            'supplier_negara' => 'CN',
            'nama_sarana_pengangkut' => 'MV COSCO ASIA',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '003110',
            'pos_bc11' => '0009',
            // sengaja letakkan 861 di seriDokumen 1 sebelum 380 & 705 untuk uji remapping serializer
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '861', 'nomorDokumen' => 'E263100998811', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-ACFTA-2026', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '705', 'nomorDokumen' => 'COSU99887766', 'tanggalDokumen' => '2026-12-01'],
            ],
            'barang' => [
                [
                    'hs_code' => '84669390',
                    'uraian' => $extracted['items'][0]['uraian_barang'] ?? 'CNC MILLING SPINDLE MOTOR',
                    'merk' => 'FANUC',
                    'tipe' => 'SP-500',
                    'jumlah_satuan' => 10,
                    'kode_satuan' => 'NMB',
                    'fob' => 5000,
                    'netto' => 540,
                    'bruto' => 600,
                    'tarif_bm' => 0,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'keterangan_fasilitas' => 'PREFERENSI TARIF ACFTA - FORM E NO. E263100998811',
                    'barangDokumen' => [['seriDokumen' => 1]],
                ],
            ],
        ]);

        $doc = CeisaDocument::create([
            'nomor_aju' => $payload['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => $payload['cif'],
            'total_nilai_idr' => $payload['header']['cifRupiah'],
            'total_bruto' => 600,
            'total_netto' => 540,
            'nama_perusahaan_lokal' => $this->importerClient->name,
            'npwp_perusahaan_lokal' => $this->importerClient->npwp,
            'nama_mitra_luar_negeri' => 'SHANGHAI SPINDLE CO LTD',
            'negara_mitra_luar_negeri' => 'CN',
            'raw_payload' => $payload,
        ]);

        // Verifikasi seriDokumen Form E remapped dari 1 -> 3 setelah normalisasi (380=1, 705=2, 861=3)
        $serialized = CeisaPayloadSerializer::serialize($doc->raw_payload, '20');
        $this->assertSame('3', $serialized['barang'][0]['barangDokumen'][0]['seriDokumen']);

        $this->assertBc20SchemaComplianceAndPdf($doc, [
            'ACFTA',
            'E263100998811',
            '84669390',
        ]);
    }

    public function test_case_03_pib_multi_fta_atiga_ijepa_iacepa_rcep_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 12000,
            'freight' => 600,
            'asuransi' => 120,
            'bruto' => 1800,
            'netto' => 1600,
            'importir_nama' => $this->importerClient->name,
            'importir_npwp' => $this->importerClient->npwp,
            'supplier_nama' => 'ASIA PACIFIC TRADING HUB PTE LTD',
            'supplier_negara' => 'SG',
            'invoice_no' => 'INV-MULTIFTA-03',
            'invoice_date' => '2026-12-01',
            'bl_no' => 'SGP2026FTA03',
            'bl_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV REGIONAL EXPRESS',
            'pelabuhan_muat' => 'SGSIN',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '005200',
            'pos_bc11' => '0020',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-MULTIFTA-03', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => 'SGP2026FTA03', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '861', 'nomorDokumen' => 'TH-ATIGA-001', 'namaDokumen' => 'SKA FORM D ATIGA', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 4, 'kodeDokumen' => '861', 'nomorDokumen' => 'JP-IJEPA-002', 'namaDokumen' => 'SKA IJEPA JAPAN', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 5, 'kodeDokumen' => '860', 'nomorDokumen' => 'AU-IACEPA-003', 'namaDokumen' => 'E-COO IA-CEPA AUSTRALIA', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 6, 'kodeDokumen' => '861', 'nomorDokumen' => 'KR-RCEP-004', 'namaDokumen' => 'SKA RCEP KOREA', 'tanggalDokumen' => '2026-12-01'],
            ],
            'barang' => [
                [
                    'hs_code' => '39011092',
                    'uraian' => 'POLYETHYLENE RESIN GRADE A',
                    'merk' => 'SCG',
                    'tipe' => 'PE-100',
                    'negara_asal' => 'TH',
                    'jumlah_satuan' => 500,
                    'kode_satuan' => 'KGM',
                    'fob' => 3000,
                    'netto' => 500,
                    'tarif_bm' => 0,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'barangDokumen' => [['seriDokumen' => 3]],
                ],
                [
                    'hs_code' => '84821000',
                    'uraian' => 'BALL BEARINGS PRECISION JAPAN',
                    'merk' => 'NSK',
                    'tipe' => '6205ZZ',
                    'negara_asal' => 'JP',
                    'jumlah_satuan' => 400,
                    'kode_satuan' => 'NMB',
                    'fob' => 4000,
                    'netto' => 400,
                    'tarif_bm' => 0,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'barangDokumen' => [['seriDokumen' => 4]],
                ],
                [
                    'hs_code' => '72083990',
                    'uraian' => 'HOT ROLLED STEEL COIL AUSTRALIA',
                    'merk' => 'BLUESCOPE',
                    'tipe' => 'HRC-2MM',
                    'negara_asal' => 'AU',
                    'jumlah_satuan' => 400,
                    'kode_satuan' => 'KGM',
                    'fob' => 3000,
                    'netto' => 400,
                    'tarif_bm' => 0,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'barangDokumen' => [['seriDokumen' => 5]],
                ],
                [
                    'hs_code' => '85076090',
                    'uraian' => 'LITHIUM ION CELL MODULE KOREA',
                    'merk' => 'SAMSUNG',
                    'tipe' => 'INR21700',
                    'negara_asal' => 'KR',
                    'jumlah_satuan' => 300,
                    'kode_satuan' => 'NMB',
                    'fob' => 2000,
                    'netto' => 300,
                    'tarif_bm' => 0,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'barangDokumen' => [['seriDokumen' => 6]],
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc20.show', $doc->id));

        $ket33Item1 = $doc->raw_payload['barang'][0]['keteranganFasilitas'] ?? '';
        $ket33Item2 = $doc->raw_payload['barang'][1]['keteranganFasilitas'] ?? '';
        $ket33Item3 = $doc->raw_payload['barang'][2]['keteranganFasilitas'] ?? '';
        $ket33Item4 = $doc->raw_payload['barang'][3]['keteranganFasilitas'] ?? '';

        $this->assertStringContainsString('ATIGA', strtoupper($ket33Item1));
        $this->assertStringContainsString('IJEPA', strtoupper($ket33Item2));
        $this->assertStringContainsString('IA-CEPA', strtoupper($ket33Item3));
        $this->assertStringContainsString('RCEP', strtoupper($ket33Item4));

        $this->assertBc20SchemaComplianceAndPdf($doc, [
            'TH-ATIGA-001',
            'JP-IJEPA-002',
            'AU-IACEPA-003',
            'KR-RCEP-004',
            'LEMBAR LANJUTAN',
        ]);
    }

    public function test_case_04_pib_kite_pembebasan_913_facility_matrix_and_pdf_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 2200,
            'netto' => 2000,
            'importir_nama' => $this->importerClient->name,
            'importir_npwp' => $this->importerClient->npwp,
            'importir_api' => '02', // API-P produsen
            'supplier_nama' => 'TAIWAN TEXTILE YARN CO',
            'supplier_negara' => 'TW',
            'invoice_no' => 'INV-KITE-04',
            'invoice_date' => '2026-12-01',
            'bl_no' => 'EMC2026KITE04',
            'bl_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV EVER LOGIC',
            'pelabuhan_muat' => 'TWKHH',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '006100',
            'pos_bc11' => '0003',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-KITE-04', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => 'EMC2026KITE04', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '913', 'nomorDokumen' => 'KM-KITE-913/2026', 'tanggalDokumen' => '2026-11-01'],
            ],
            'barang' => [
                [
                    'hs_code' => '54023300',
                    'uraian' => 'POLYESTER TEXTURED YARN FOR KITE PRODUCTION',
                    'merk' => 'NAN YA',
                    'tipe' => 'DTY 150D',
                    'jumlah_satuan' => 2000,
                    'kode_satuan' => 'KGM',
                    'fob' => 10000,
                    'netto' => 2000,
                    'tarif_bm' => 10,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'kode_fasilitas_bm' => '6',  // Dibebaskan
                    'kode_fasilitas_ppn' => '5', // Tidak Dipungut
                    'kode_fasilitas_pph' => '6', // Dibebaskan
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc20.show', $doc->id));

        $p = $doc->raw_payload['pungutan'];
        $this->assertEquals(0.0, (float) $p['TOTAL']['dibayar']);
        $this->assertGreaterThan(0.0, (float) $p['BM_KITE']['dibebaskan']);
        $this->assertGreaterThan(0.0, (float) $p['PPN']['tidak_dipungut']);
        $this->assertGreaterThan(0.0, (float) $p['PPH']['dibebaskan']);

        // Auto-link SKEP 913 ke barangDokumen
        $linkedSeris = collect($doc->raw_payload['barang'][0]['barangDokumen'])->pluck('seriDokumen')->map(fn ($v) => (int) $v)->all();
        $this->assertContains(3, $linkedSeris);

        $this->assertBc20SchemaComplianceAndPdf($doc, [
            'API-P',
            'KM-KITE-913/2026',
            'BBS',
            'TDK',
        ]);
    }

    public function test_case_05_pib_masterlist_bkpm_bmdtp_912_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 25000,
            'freight' => 1200,
            'asuransi' => 150,
            'bruto' => 6200,
            'netto' => 6000,
            'importir_nama' => $this->importerClient->name,
            'importir_npwp' => $this->importerClient->npwp,
            'importir_api' => '02',
            'supplier_nama' => 'SIEMENS MANUFACTURING GMBH',
            'supplier_negara' => 'DE',
            'invoice_no' => 'INV-BKPM-05',
            'invoice_date' => '2026-12-01',
            'bl_no' => 'HLXU2026ML05',
            'bl_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV HAMBURG EXPRESS',
            'pelabuhan_muat' => 'DEHAM',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '007700',
            'pos_bc11' => '0011',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-BKPM-05', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => 'HLXU2026ML05', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '912', 'nomorDokumen' => 'SKEP-BKPM-ML/2026/05', 'tanggalDokumen' => '2026-11-15'],
            ],
            'barang' => [
                [
                    'hs_code' => '84198919',
                    'uraian' => 'INDUSTRIAL THERMAL REACTOR CAPITAL MACHINE',
                    'merk' => 'SIEMENS',
                    'tipe' => 'TR-9000',
                    'jumlah_satuan' => 1,
                    'kode_satuan' => 'NMB',
                    'fob' => 25000,
                    'netto' => 6000,
                    'tarif_bm' => 5,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'kode_fasilitas_bm' => '2',  // DTP (Ditanggung Pemerintah / BMDTP)
                    'kode_fasilitas_ppn' => '5', // TDK (Tidak Dipungut)
                    'kode_fasilitas_pph' => '1', // BYR (Dibayar)
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc20.show', $doc->id));

        $w = $this->extractWizardStateFromBc20Edit($doc);
        $this->assertSame('2', $w['barang'][0]['kode_fasilitas_bm']);
        $this->assertSame('5', $w['barang'][0]['kode_fasilitas_ppn']);

        $this->putJson(route('bc20.update', $doc->id), ['wizard_payload' => json_encode($w)])
            ->assertOk()
            ->assertJsonPath('success', true);

        $doc->refresh();
        $p = $doc->raw_payload['pungutan'];
        $this->assertGreaterThan(0.0, (float) $p['BM']['ditanggung_pemerintah']);
        $this->assertGreaterThan(0.0, (float) $p['PPN']['tidak_dipungut']);
        $this->assertGreaterThan(0.0, (float) $p['PPH']['dibayar']);

        $this->assertBc20SchemaComplianceAndPdf($doc, [
            'SKEP-BKPM-ML/2026/05',
            'DTP',
            'TDK',
        ]);
    }

    public function test_case_06_pib_impor_sementara_jaminan_and_reimpor_end_to_end(): void
    {
        $this->actingAs($this->staff);

        // 6A: Impor Sementara (kodeJenisImpor = 2) dengan Jaminan (kodeCaraBayar = 3)
        $this->post(route('bc20.store'), [
            'kode_kantor' => '010700',
            'kode_jenis_impor' => '2',
            'kode_cara_bayar' => '3',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 8000,
            'freight' => 400,
            'asuransi' => 50,
            'bruto' => 300,
            'netto' => 280,
            'cara_angkut' => '4',
            'supplier_nama' => 'SINGAPORE BROADCAST RENTAL PTE LTD',
            'supplier_negara' => 'SG',
            'invoice_no' => 'INV-TEMP-06A',
            'invoice_date' => '2026-12-01',
            'bl_no' => 'SQ2026AWB06A',
            'bl_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'SINGAPORE AIRLINES SQ950',
            'pelabuhan_muat' => 'SGSIN',
            'pelabuhan_bongkar' => 'IDCGK',
            'nomor_bc11' => '008200',
            'pos_bc11' => '0004',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-TEMP-06A', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '740', 'nomorDokumen' => 'SQ2026AWB06A', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '911', 'nomorDokumen' => 'SKEP-IMP-SEMENTARA-06A', 'tanggalDokumen' => '2026-11-28'],
            ],
            'barang' => [
                [
                    'hs_code' => '90308990',
                    'uraian' => 'TEMPORARY IMPORT LASER CALIBRATION ANALYZER',
                    'merk' => 'KEYSIGHT',
                    'tipe' => 'N9020B',
                    'jumlah_satuan' => 1,
                    'kode_satuan' => 'NMB',
                    'fob' => 8000,
                    'netto' => 280,
                    'tarif_bm' => 10,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'kode_fasilitas_bm' => '4', // Ditunda / Dijaminkan
                    'kode_fasilitas_ppn' => '6',
                    'kode_fasilitas_pph' => '6',
                    'keterangan_fasilitas' => 'IMPOR SEMENTARA DENGAN JAMINAN',
                ],
            ],
        ])->assertRedirect();

        $tempDoc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $this->assertGreaterThan(0.0, (float) $tempDoc->raw_payload['pungutan']['BM']['ditunda']);
        $this->assertBc20SchemaComplianceAndPdf($tempDoc, ['SKEP-IMP-SEMENTARA-06A', 'TND']);

        // 6B: Re-Impor (kodeJenisImpor = 6) barang perbaikan/pameran eks ekspor
        $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'kode_jenis_impor' => '6',
            'kode_cara_bayar' => '1',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 4500,
            'freight' => 200,
            'asuransi' => 20,
            'bruto' => 450,
            'netto' => 420,
            'supplier_nama' => 'REPAIR WORKSHOP JAPAN CO',
            'supplier_negara' => 'JP',
            'invoice_no' => 'INV-REIMP-06B',
            'invoice_date' => '2026-12-02',
            'bl_no' => 'NYK2026REIMP06B',
            'bl_date' => '2026-12-02',
            'nama_sarana_pengangkut' => 'MV NYK VEGA',
            'pelabuhan_muat' => 'JPOSA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '008300',
            'pos_bc11' => '0005',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-REIMP-06B', 'tanggalDokumen' => '2026-12-02'],
                ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => 'NYK2026REIMP06B', 'tanggalDokumen' => '2026-12-02'],
                ['seriDokumen' => 3, 'kodeDokumen' => '911', 'nomorDokumen' => 'SKEP-REIMPOR-06B', 'tanggalDokumen' => '2026-11-30'],
            ],
            'barang' => [
                [
                    'hs_code' => '84137099',
                    'uraian' => 'RE-IMPORTED CENTRIFUGAL TURBINE PUMP',
                    'merk' => 'EBARA',
                    'tipe' => 'FSS-100',
                    'jumlah_satuan' => 2,
                    'kode_satuan' => 'NMB',
                    'fob' => 4500,
                    'netto' => 420,
                    'tarif_bm' => 0,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                    'kode_fasilitas_bm' => '6',
                    'kode_fasilitas_ppn' => '5',
                    'kode_fasilitas_pph' => '6',
                    'keterangan_fasilitas' => 'RE-IMPOR EKS EKSPOR SEMENTARA EX PEB NO 001122',
                ],
            ],
        ])->assertRedirect();

        $reImpDoc = CeisaDocument::where('jenis_dokumen', '20')->where('id', '!=', $tempDoc->id)->latest('created_at')->firstOrFail();
        $this->assertBc20SchemaComplianceAndPdf($reImpDoc, ['SKEP-REIMPOR-06B', 'RE-IMPOR']);
    }

    public function test_case_07_pib_lartas_ketat_multi_instansi_ocr_to_pdf_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $inv = UploadedFile::fake()->createWithContent('INV_LARTAS.txt', "COMMERCIAL INVOICE\nINVOICE NO: INV-LRT-07\nDATE: 2026-12-01\nCURRENCY: USD\n1 FOOD GRADE FLAVORING EXTRACT 100 KGM USD 20.00 USD 2,000.00");
        $pi = UploadedFile::fake()->createWithContent('PI_KEMENDAG.txt', "PERSETUJUAN IMPOR KEMENDAG INATRADE\nNOMOR: PI-04.IT-2026-771\nTANGGAL: 2026-11-10");
        $ls = UploadedFile::fake()->createWithContent('LS_SURVEYOR.txt', "LAPORAN SURVEYOR KSO SCISI\nNO. LS: LS-2026-8891\nTANGGAL: 2026-11-25");
        $bpom = UploadedFile::fake()->createWithContent('SKI_BPOM.txt', "SURAT KETERANGAN IMPOR BPOM\nNOMOR: SKI-BPOM-2026-331\nTANGGAL: 2026-11-26");
        $sdppi = UploadedFile::fake()->createWithContent('SDPPI_POSTEL.txt', "SERTIFIKAT STANDAR SDPPI POSTEL KOMINFO\nNOMOR: SDPPI-2026-9901\nTANGGAL: 2026-11-26");
        $karantina = UploadedFile::fake()->createWithContent('KARANTINA_PHYTO.txt', "PHYTOSANITARY CERTIFICATE BADAN KARANTINA\nCERT NO: PHY-ID-2026-445\nTANGGAL: 2026-11-27");

        $extracted = app(DocumentExtractionService::class)->extractFromDocuments(
            [$inv, $pi, $ls, $bpom, $sdppi, $karantina],
            $this->importerClient->id,
            null,
            false,
            'IMPORT'
        );

        $detectedCodes = collect($extracted['detected_supporting_docs'])->pluck('kode_dokumen')->all();
        $this->assertContains('810', $detectedCodes);
        $this->assertContains('814', $detectedCodes);
        $this->assertContains('852', $detectedCodes);
        $this->assertContains('853', $detectedCodes);
        $this->assertContains('862', $detectedCodes);

        $res = $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 2000,
            'freight' => 150,
            'asuransi' => 20,
            'bruto' => 120,
            'netto' => 100,
            'supplier_nama' => 'GLOBAL FLAVOR INGREDIENTS LTD',
            'supplier_negara' => 'MY',
            'invoice_no' => 'INV-LRT-07',
            'invoice_date' => '2026-12-01',
            'bl_no' => 'BL-LRT-07',
            'bl_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV STRAIT FEEDER',
            'pelabuhan_muat' => 'MYPKG',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '009100',
            'pos_bc11' => '0006',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '810', 'nomorDokumen' => 'PI-04.IT-2026-771', 'tanggalDokumen' => '2026-11-10'],
                ['seriDokumen' => 2, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-LRT-07', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '705', 'nomorDokumen' => 'BL-LRT-07', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 4, 'kodeDokumen' => '814', 'nomorDokumen' => 'LS-2026-8891', 'tanggalDokumen' => '2026-11-25'],
                ['seriDokumen' => 5, 'kodeDokumen' => '852', 'nomorDokumen' => 'SKI-BPOM-2026-331', 'tanggalDokumen' => '2026-11-26'],
                ['seriDokumen' => 6, 'kodeDokumen' => '853', 'nomorDokumen' => 'SDPPI-2026-9901', 'tanggalDokumen' => '2026-11-26'],
                ['seriDokumen' => 7, 'kodeDokumen' => '862', 'nomorDokumen' => 'PHY-ID-2026-445', 'tanggalDokumen' => '2026-11-27'],
            ],
            'barang' => [
                [
                    'hs_code' => '33021090',
                    'uraian' => 'FOOD GRADE FLAVORING EXTRACT',
                    'merk' => 'SYMRISE',
                    'tipe' => 'FG-100',
                    'pernyataan_lartas' => 'Y',
                    'jumlah_satuan' => 100,
                    'kode_satuan' => 'KGM',
                    'fob' => 2000,
                    'netto' => 100,
                    'tarif_bm' => 5,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc20.show', $doc->id));

        // Seluruh 5 izin Lartas (810, 814, 852, 853, 862) wajib tertaut sekaligus ke barangDokumen item
        $serialized = CeisaPayloadSerializer::serialize($doc->raw_payload, '20');
        $docsByCode = collect($serialized['dokumen'])->keyBy('kodeDokumen');
        $linkedSeris = collect($serialized['barang'][0]['barangDokumen'])->pluck('seriDokumen')->map(fn ($s) => (int) $s)->all();
        foreach (['810', '814', '852', '853', '862'] as $lartasCode) {
            $this->assertContains((int) $docsByCode[$lartasCode]['seriDokumen'], $linkedSeris);
        }

        $this->assertBc20SchemaComplianceAndPdf($doc, [
            'PI-04.IT-2026-771',
            'LS-2026-8891',
            'SKI-BPOM-2026-331',
            'SDPPI-2026-9901',
            'PHY-ID-2026-445',
        ]);
    }

    public function test_case_08_pib_non_api_pph_7_5_non_usd_cny_air_lcl_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $this->post(route('bc20.store'), [
            'kode_kantor' => '010700',
            'ndbm_kurs' => 2250,
            'kode_valuta' => 'CNY',
            'fob' => 50000,
            'freight' => 3000,
            'asuransi' => 200,
            'bruto' => 180,
            'netto' => 150,
            'cara_angkut' => '4', // Udara (AWB)
            'importir_nama' => 'CV NON API LOGISTIK',
            'importir_npwp' => '031112223334000',
            'importir_api' => '00', // NON-API => PPh 7.5%
            'supplier_nama' => 'GUANGZHOU AIR EXPRESS HARDWARE',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-CNY-08',
            'invoice_date' => '2026-12-01',
            'bl_no' => '160-77889900',
            'bl_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'CATHAY PACIFIC CX777',
            'pelabuhan_muat' => 'CNCAN',
            'pelabuhan_bongkar' => 'IDCGK',
            'nomor_bc11' => '009500',
            'pos_bc11' => '0008',
            'jumlah_kemasan' => 6,
            'kode_kemasan' => 'PK',
            'barang' => [
                [
                    'hs_code' => '85176299',
                    'uraian' => 'NETWORK OPTICAL TRANSCEIVER MODULE',
                    'merk' => 'HUAWEI',
                    'tipe' => 'SFP-10G',
                    'jumlah_satuan' => 60,
                    'kode_satuan' => 'NMB',
                    'fob' => 50000,
                    'netto' => 150,
                    'tarif_bm' => 0,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 7.5, // Non-API tarif PPh 22
                ],
            ],
        ])->assertRedirect();

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $serialized = CeisaPayloadSerializer::serialize($doc->raw_payload, '20');
        $this->assertSame('00', $serialized['entitas'][0]['kodeJenisApi']);
        $this->assertSame(0, $serialized['jumlahKontainer']);

        // CIF CNY = 53,200 * 2,250 = 119,700,000; PPh 7.5% = 8,977,500
        $this->assertEquals(8977500.0, (float) $doc->raw_payload['pungutan']['PPH']['dibayar']);

        $this->assertBc20SchemaComplianceAndPdf($doc, [
            'NON-API',
            'YUAN RENMINBI',
            '7.50%',
        ]);
    }

    public function test_case_09_peb_ekspor_umum_multi_item_dhe_pkb_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc30.store'), [
            'kode_kantor' => '040300',
            'kode_jenis_ekspor' => '1',
            'kode_kategori_ekspor' => '1',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 15000,
            'bruto' => 4500,
            'netto' => 4200,
            'eksportir_nama' => $this->exporterClient->name,
            'eksportir_npwp' => $this->exporterClient->npwp,
            'buyer_nama' => 'ROTTERDAM FURNITURE IMPORTS BV',
            'buyer_negara' => 'NL',
            'buyer_alamat' => 'Waalhaven Noordzijde 48, Rotterdam',
            'invoice_no' => 'INV-PEB-09',
            'invoice_date' => '2026-12-05',
            'nama_sarana_pengangkut' => 'MV MAERSK SEMAKAU',
            'nomor_voyage' => '451W',
            'bendera_kapal' => 'SG',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'NLRTM',
            'bank_kode' => 'BBCA',
            'bank_nama' => 'PT BANK CENTRAL ASIA TBK',
            'pic_pembuat' => 'ANDI WIJAYA',
            'telepon_pembuat' => '081299001122',
            'lokasi_siap_periksa' => 'GUDANG KAWASAN MARUNDA',
            'tanggal_periksa' => '2026-12-05',
            'barang' => [
                [
                    'hs_code' => '94036090',
                    'uraian' => 'TEAK WOOD DINING TABLE SOLID',
                    'merk' => 'JEPARA CRAFT',
                    'tipe' => 'TW-200',
                    'jumlah_satuan' => 40,
                    'kode_satuan' => 'NMB',
                    'netto' => 2500,
                    'fob' => 9000,
                ],
                [
                    'hs_code' => '94016100',
                    'uraian' => 'UPHOLSTERED RATTAN ARMCHAIR',
                    'merk' => 'JEPARA CRAFT',
                    'tipe' => 'RC-88',
                    'jumlah_satuan' => 80,
                    'kode_satuan' => 'NMB',
                    'netto' => 1700,
                    'fob' => 6000,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc30.edit', $doc->id));

        $w = $this->extractWizardStateFromBc30Edit($doc);
        $w['transaksi']['fob'] = 15500;
        $w['barang'][0]['fob'] = 9500;
        $this->putJson(route('bc30.update', $doc->id), ['wizard_payload' => json_encode($w)])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertBc30SchemaComplianceAndPdf($doc, [
            '1 - Ekspor Biasa',
            'PT BANK CENTRAL ASIA TBK',
            'LEMBAR LANJUTAN DATA BARANG EKSPOR',
        ]);
    }

    public function test_case_10_peb_bea_keluar_dan_dana_sawit_cpo_ls_ekspor_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc30.store'), [
            'kode_kantor' => '020100', // Belawan (diperbaiki di P1)
            'kode_jenis_ekspor' => '4',
            'kode_kategori_ekspor' => '21',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 85000,
            'bruto' => 100000,
            'netto' => 100000,
            'eksportir_nama' => 'PT AGRO SAWIT SUMATERA',
            'eksportir_npwp' => '019998887776000',
            'buyer_nama' => 'MUMBAI EDIBLE OILS PVT LTD',
            'buyer_negara' => 'IN',
            'invoice_no' => 'INV-CPO-10',
            'invoice_date' => '2026-12-05',
            'nama_sarana_pengangkut' => 'MT BELAWAN STAR',
            'nomor_voyage' => '210E',
            'bendera_kapal' => 'ID',
            'pelabuhan_muat' => 'IDBLW',
            'pelabuhan_bongkar' => 'INBOM',
            'bank_kode' => 'BMRI',
            'bank_nama' => 'PT BANK MANDIRI (PERSERO) TBK',
            'pic_pembuat' => 'BUDI SANTOSO',
            'telepon_pembuat' => '081266778899',
            'lokasi_siap_periksa' => 'TERMINAL CURAH CAIR BELAWAN',
            'tanggal_periksa' => '2026-12-06',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-CPO-10', 'tanggalDokumen' => '2026-12-05'],
                ['seriDokumen' => 2, 'kodeDokumen' => '880', 'nomorDokumen' => 'LS-CPO-2026-10', 'tanggalDokumen' => '2026-12-04'],
            ],
            'barang' => [
                [
                    'hs_code' => '15111000',
                    'uraian' => 'CRUDE PALM OIL (CPO) BULK GRADE A',
                    'merk' => 'AGRO PRIMA',
                    'tipe' => 'CPO-FF5',
                    'pernyataan_lartas' => 'Y',
                    'jumlah_satuan' => 100,
                    'kode_satuan' => 'TNE',
                    'netto' => 100000,
                    'fob' => 85000,
                    'tarif_bk' => 5,
                    'nilai_dana_sawit' => 12500000,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc30.edit', $doc->id));

        // FOB IDR = 85,000 * 16,000 = 1,360,000,000; BK 5% = 68,000,000; Dana Sawit = 12,500,000; Total = 80,500,000
        $pungutan = collect($doc->raw_payload['pungutan'])->keyBy('kodeJenisPungutan');
        $this->assertEquals(68000000.0, (float) $pungutan['BK']['dibayar']);
        $this->assertEquals(12500000.0, (float) $pungutan['DANA_SAWIT']['dibayar']);
        $this->assertEquals(80500000.0, (float) $pungutan['TOTAL']['dibayar']);

        $this->assertBc30SchemaComplianceAndPdf($doc, [
            'KPPBC TMP Belawan',
            '68.000.000',
            '12.500.000',
            '80.500.000',
            'LS-CPO-2026-10',
        ]);
    }

    public function test_case_11_peb_fasilitas_kite_913_bk_dibebaskan_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc30.store'), [
            'kode_kantor' => '040300',
            'kode_jenis_ekspor' => '2', // Ekspor Fasilitas KITE
            'kode_kategori_ekspor' => '31',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 30000,
            'bruto' => 5200,
            'netto' => 5000,
            'eksportir_nama' => $this->exporterClient->name,
            'eksportir_npwp' => $this->exporterClient->npwp,
            'buyer_nama' => 'USA GARMENT DISTRIBUTION INC',
            'buyer_negara' => 'US',
            'invoice_no' => 'INV-KITE-EXP-11',
            'invoice_date' => '2026-12-05',
            'nama_sarana_pengangkut' => 'MV CMA CGM LIBERTY',
            'nomor_voyage' => '881E',
            'bendera_kapal' => 'FR',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'USLAX',
            'pic_pembuat' => 'CITRA LESTARI',
            'telepon_pembuat' => '081344556677',
            'lokasi_siap_periksa' => 'PABRIK KITE BEKASI',
            'tanggal_periksa' => '2026-12-06',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '913', 'nomorDokumen' => 'SKEP-KITE-EXP-11', 'tanggalDokumen' => '2026-10-10'],
                ['seriDokumen' => 2, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-KITE-EXP-11', 'tanggalDokumen' => '2026-12-05'],
            ],
            'barang' => [
                [
                    'hs_code' => '62052090',
                    'uraian' => 'FINISHED COTTON SHIRTS EX KITE FACILITY',
                    'merk' => 'KITE APPAREL',
                    'tipe' => 'SHIRT-M',
                    'jumlah_satuan' => 5000,
                    'kode_satuan' => 'NMB',
                    'netto' => 5000,
                    'fob' => 30000,
                    'tarif_bk' => 2.5,
                    'kode_fasilitas_tarif' => '6', // Dibebaskan
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc30.edit', $doc->id));

        $p = collect($doc->raw_payload['pungutan'])->keyBy('kodeJenisPungutan');
        $this->assertEquals(0.0, (float) $p['BK']['dibayar']);
        $this->assertEquals(12000000.0, (float) $p['BK']['dibebaskan']);

        // Wizard roundtrip mempertahankan fasilitas tarif '6' & SKEP KITE '913' tertaut
        $w = $this->extractWizardStateFromBc30Edit($doc);
        $this->assertSame('6', $w['barang'][0]['kode_fasilitas_tarif']);
        $this->putJson(route('bc30.update', $doc->id), ['wizard_payload' => json_encode($w)])
            ->assertOk()
            ->assertJsonPath('success', true);

        $doc->refresh();
        $pAfter = collect($doc->raw_payload['pungutan'])->keyBy('kodeJenisPungutan');
        $this->assertEquals(12000000.0, (float) $pAfter['BK']['dibebaskan']);
        $this->assertBc30SchemaComplianceAndPdf($doc, [
            '2 - Ekspor Terikat Fasilitas (KITE/KB)',
            'Bea Keluar Dibebaskan:',
            '12.000.000',
            'SKEP-KITE-EXP-11',
        ]);
    }

    public function test_case_12_peb_re_ekspor_foreign_origin_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc30.store'), [
            'kode_kantor' => '040300',
            'kode_jenis_ekspor' => '3', // Re-Ekspor
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 18000,
            'bruto' => 950,
            'netto' => 900,
            'eksportir_nama' => $this->exporterClient->name,
            'eksportir_npwp' => $this->exporterClient->npwp,
            'buyer_nama' => 'MUNICH TURBINE WORKS GMBH',
            'buyer_negara' => 'DE',
            'invoice_no' => 'INV-REEXP-12',
            'invoice_date' => '2026-12-06',
            'nama_sarana_pengangkut' => 'MV HAPAG ANTWERP',
            'nomor_voyage' => '512W',
            'bendera_kapal' => 'DE',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'DEHAM',
            'pic_pembuat' => 'DEDI KURNIAWAN',
            'telepon_pembuat' => '081288990011',
            'lokasi_siap_periksa' => 'TPS PELABUHAN TANJUNG PRIOK',
            'tanggal_periksa' => '2026-12-06',
            'barang' => [
                [
                    'hs_code' => '84818099',
                    'uraian' => 'GERMAN CONTROL VALVE RE-EXPORT FOR REPAIR',
                    'merk' => 'SAMSON',
                    'tipe' => 'V2001',
                    'kode_negara_asal' => 'DE',
                    'jumlah_satuan' => 4,
                    'kode_satuan' => 'NMB',
                    'netto' => 500,
                    'fob' => 12000,
                ],
                [
                    'hs_code' => '90328990',
                    'uraian' => 'JAPANESE SERVO CONTROLLER RETURN',
                    'merk' => 'YASKAWA',
                    'tipe' => 'SGD7S',
                    'kode_negara_asal' => 'JP',
                    'jumlah_satuan' => 6,
                    'kode_satuan' => 'NMB',
                    'netto' => 400,
                    'fob' => 6000,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc30.edit', $doc->id));

        $w = $this->extractWizardStateFromBc30Edit($doc);
        $this->assertSame('DE', $w['barang'][0]['kode_negara_asal']);
        $this->assertSame('JP', $w['barang'][1]['kode_negara_asal']);
        $this->putJson(route('bc30.update', $doc->id), ['wizard_payload' => json_encode($w)])->assertOk();

        $doc->refresh();
        $serialized = CeisaPayloadSerializer::serialize($doc->raw_payload, '30');
        $this->assertSame('DE', $serialized['barang'][0]['kodeNegaraAsal']);
        $this->assertSame('JP', $serialized['barang'][1]['kodeNegaraAsal']);

        $this->assertBc30SchemaComplianceAndPdf($doc, [
            '3 - Ekspor Kembali (Re-Ekspor)',
            'Negara: <strong>DE</strong>',
            'Negara: <strong>JP</strong>',
        ]);
    }

    public function test_case_13_peb_ekspor_sementara_reimpor_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc30.store'), [
            'kode_kantor' => '010700',
            'kode_jenis_ekspor' => '5', // Ekspor Sementara (akan diimpor kembali)
            'cara_angkut' => '4',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 22000,
            'bruto' => 350,
            'netto' => 310,
            'eksportir_nama' => $this->exporterClient->name,
            'eksportir_npwp' => $this->exporterClient->npwp,
            'buyer_nama' => 'SINGAPORE AEROSPACE MRO PTE LTD',
            'buyer_negara' => 'SG',
            'invoice_no' => 'INV-TEMP-EXP-13',
            'invoice_date' => '2026-12-07',
            'nama_sarana_pengangkut' => 'GARUDA INDONESIA GA832',
            'nomor_voyage' => 'GA832',
            'bendera_kapal' => 'ID',
            'pelabuhan_muat' => 'IDCGK',
            'pelabuhan_bongkar' => 'SGSIN',
            'pic_pembuat' => 'EKO PRASETYO',
            'telepon_pembuat' => '081122334455',
            'lokasi_siap_periksa' => 'GUDANG KARGO SOEKARNO HATTA',
            'tanggal_periksa' => '2026-12-07',
            'barang' => [
                [
                    'hs_code' => '90158090',
                    'uraian' => 'GEOPHYSICAL SEISMIC SENSOR FOR CALIBRATION ABROAD',
                    'merk' => 'SERCEL',
                    'tipe' => '428XL',
                    'jumlah_satuan' => 3,
                    'kode_satuan' => 'NMB',
                    'netto' => 310,
                    'fob' => 22000,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc30.edit', $doc->id));

        $this->assertBc30SchemaComplianceAndPdf($doc, [
            '5 - Ekspor Sementara (Re-Impor)',
            'GEOPHYSICAL SEISMIC SENSOR',
        ]);
    }

    public function test_case_14_peb_lartas_ekspor_vlegal_phyto_pe_ls_ocr_to_pdf_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $inv = UploadedFile::fake()->createWithContent('INV_EXP_WOOD.txt', "COMMERCIAL INVOICE\nINVOICE NO: INV-TIMBER-14\nDATE: 2026-12-01\nCURRENCY: USD\n1 KILN DRIED MERANTI TIMBER FLOORING 20 M3 USD 600.00 USD 12,000.00");
        $vlegal = UploadedFile::fake()->createWithContent('VLEGAL_SVLK.txt', "DOKUMEN V-LEGAL SVLK FLEGT\nNOMOR: 26.00014-00112-001-ID-EU\nTANGGAL: 2026-11-28");
        $phyto = UploadedFile::fake()->createWithContent('PHYTO_CERT.txt', "PHYTOSANITARY CERTIFICATE KARANTINA TUMBUHAN\nCERT NO: PHY-EXP-2026-14\nTANGGAL: 2026-11-29");
        $pe = UploadedFile::fake()->createWithContent('PE_KEMENDAG.txt', "PERSETUJUAN EKSPOR KEMENDAG\nNOMOR: PE-04.EK-2026-14\nTANGGAL: 2026-11-20");
        $ls = UploadedFile::fake()->createWithContent('LS_EKSPOR.txt', "LAPORAN SURVEYOR EKSPOR LS EKSPOR\nNO: LS-EXP-2026-14\nTANGGAL: 2026-11-30");

        $extracted = app(DocumentExtractionService::class)->extractFromDocuments(
            [$inv, $vlegal, $phyto, $pe, $ls],
            $this->exporterClient->id,
            null,
            false,
            'EXPORT'
        );
        $detectedCodes = collect($extracted['detected_supporting_docs'])->pluck('kode_dokumen')->all();
        $this->assertContains('854', $detectedCodes);
        $this->assertContains('862', $detectedCodes);
        $this->assertContains('810', $detectedCodes);
        $this->assertContains('880', $detectedCodes);

        $res = $this->post(route('bc30.store'), [
            'kode_kantor' => '050100',
            'kode_jenis_ekspor' => '1',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 12000,
            'bruto' => 14500,
            'netto' => 14000,
            'eksportir_nama' => $this->exporterClient->name,
            'eksportir_npwp' => $this->exporterClient->npwp,
            'buyer_nama' => 'ANTWERP TIMBER DISTRIBUTION NV',
            'buyer_negara' => 'BE',
            'invoice_no' => 'INV-TIMBER-14',
            'invoice_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV MSC KALINA',
            'nomor_voyage' => '903W',
            'bendera_kapal' => 'LR',
            'pelabuhan_muat' => 'IDSUB',
            'pelabuhan_bongkar' => 'BEANR',
            'pic_pembuat' => 'FIRMANSYAH',
            'telepon_pembuat' => '081355667788',
            'lokasi_siap_periksa' => 'DEPO TANJUNG PERAK',
            'tanggal_periksa' => '2026-12-07',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '854', 'nomorDokumen' => '26.00014-00112-001-ID-EU', 'tanggalDokumen' => '2026-11-28'],
                ['seriDokumen' => 2, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-TIMBER-14', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '862', 'nomorDokumen' => 'PHY-EXP-2026-14', 'tanggalDokumen' => '2026-11-29'],
                ['seriDokumen' => 4, 'kodeDokumen' => '810', 'nomorDokumen' => 'PE-04.EK-2026-14', 'tanggalDokumen' => '2026-11-20'],
                ['seriDokumen' => 5, 'kodeDokumen' => '880', 'nomorDokumen' => 'LS-EXP-2026-14', 'tanggalDokumen' => '2026-11-30'],
            ],
            'barang' => [
                [
                    'hs_code' => '44092990',
                    'uraian' => 'KILN DRIED MERANTI TIMBER FLOORING',
                    'merk' => 'BORNEO TIMBER',
                    'tipe' => 'KD-18',
                    'pernyataan_lartas' => 'Y',
                    'jumlah_satuan' => 20,
                    'kode_satuan' => 'MTQ',
                    'netto' => 14000,
                    'fob' => 12000,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc30.edit', $doc->id));

        $serialized = CeisaPayloadSerializer::serialize($doc->raw_payload, '30');
        $docsByCode = collect($serialized['dokumen'])->keyBy('kodeDokumen');
        $linkedSeris = collect($serialized['barang'][0]['barangDokumen'])->pluck('seriDokumen')->map(fn ($v) => (int) $v)->all();
        foreach (['854', '862', '810', '880'] as $expCode) {
            $this->assertContains((int) $docsByCode[$expCode]['seriDokumen'], $linkedSeris);
        }

        $this->assertBc30SchemaComplianceAndPdf($doc, [
            '26.00014-00112-001-ID-EU',
            'PHY-EXP-2026-14',
            'PE-04.EK-2026-14',
            'LS-EXP-2026-14',
        ]);
    }

    public function test_case_15_peb_curah_migas_dan_cara_bayar_khusus_9_end_to_end(): void
    {
        $this->actingAs($this->staff);

        $res = $this->post(route('bc30.store'), [
            'kode_kantor' => '040300',
            'kode_jenis_ekspor' => '4',
            'kode_kategori_ekspor' => '3', // Migas
            'kode_cara_bayar' => '9',      // Lainnya => mewajibkan kodePembayar di v.0.5.29
            'kode_pembayar' => '2',
            'flag_curah' => '1',           // Curah Ya
            'flag_migas' => '1',           // Migas Ya
            'flag_barkir' => 'T',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 120000,
            'bruto' => 250000,
            'netto' => 250000,
            'eksportir_nama' => 'PT ENERGI MIGAS NUSANTARA',
            'eksportir_npwp' => '015556667778000',
            'buyer_nama' => 'JERA FUEL TRADING TOKYO',
            'buyer_negara' => 'JP',
            'invoice_no' => 'INV-LNG-15',
            'invoice_date' => '2026-12-08',
            'nama_sarana_pengangkut' => 'MT LNG NUSANTARA 1',
            'nomor_voyage' => 'LNG-19',
            'bendera_kapal' => 'ID',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'JPYOK',
            'pic_pembuat' => 'GITA PERMANA',
            'telepon_pembuat' => '081900112233',
            'lokasi_siap_periksa' => 'DERMAGA KHUSUS MIGAS',
            'tanggal_periksa' => '2026-12-08',
            'barang' => [
                [
                    'hs_code' => '27111100',
                    'uraian' => 'LIQUEFIED NATURAL GAS (LNG) BULK CARGO',
                    'merk' => 'LNG-ID',
                    'tipe' => 'GRADE-1',
                    'jumlah_satuan' => 250,
                    'kode_satuan' => 'TNE',
                    'netto' => 250000,
                    'fob' => 120000,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc30.edit', $doc->id));

        $w = $this->extractWizardStateFromBc30Edit($doc);
        $this->assertSame('9', $w['header']['kode_cara_bayar']);
        $this->assertSame('2', $w['header']['kode_pembayar']);
        $this->putJson(route('bc30.update', $doc->id), ['wizard_payload' => json_encode($w)])
            ->assertOk()
            ->assertJsonPath('success', true);

        $doc->refresh();
        $serialized = CeisaPayloadSerializer::serialize($doc->raw_payload, '30');
        $this->assertSame('9', $serialized['kodeCaraBayar']);
        $this->assertSame('2', $serialized['kodePembayar'] ?? null);
        $this->assertSame('1', $serialized['flagCurah']);
        $this->assertSame('1', $serialized['flagMigas']);

        $this->assertBc30SchemaComplianceAndPdf($doc, [
            '1 - Ya (Curah)',
            '1 - Ya (Migas)',
            '9 - Lainnya',
            'G. PERNYATAAN EKSPORTIR / PPJK',
        ]);
    }
}
