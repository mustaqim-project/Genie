<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\CeisaReference;
use App\Models\Client;
use App\Models\ClientHsCode;
use App\Models\HsCode;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ShippingVendor;
use App\Models\User;
use App\Services\Ai\OpenAiCustomsService;
use App\Services\Shipment\BatchImportService;
use App\Services\Shipment\CrossDocumentValidationService;
use App\Services\Shipment\DocumentExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class OcrPibPebOptimizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_wrapped_invoice_lines_dot_prefix_ocr_spaced_hs_and_fuzzy_packing_match(): void
    {
        HsCode::updateOrCreate(['code' => '8452.29.00'], [
            'description' => 'Industrial sewing machines other',
            'duty_bm' => 5.0,
            'duty_ppn' => 11.0,
            'duty_pph' => 2.5,
            'satuan' => 'SET',
            'is_active' => true,
        ]);

        $text = implode("\n", [
            'BILL OF LADING',
            'B/L NO: MAEU55667788',
            'PORT OF LOADING: CNSHA',
            'PORT OF DISCHARGE: IDTPP',
            'COMMERCIAL INVOICE',
            'INVOICE NO: INV-WRAP-01',
            'DATE: 2026-11-20',
            'Unit Price Total Amount',
            '1. INDUSTRIAL SEWING MACHINE MODEL DDL8700',
            '   HS CODE: 8452. 29. 00 20 100 PCS USD 80.00 USD 8,000.00',
            '2) PRECISION NEEDLE ASSEMBLY 10 500 PCS USD 2.00 USD 1,000.00',
            'TOTAL AMOUNT: USD 9,000.00',
            'PACKING LIST',
            '10 INDUSTRIAL SEWING MACHINE MODEL DDL8700 20 100 PCS 2.50 1100.00 1250.00',
            '20 PRECISION NEEDLE ASSEMBLY 10 500 PCS 0.50 120.00 140.00',
            'TOTAL PACKAGES: 30 CTN',
            'GROSS WEIGHT: 1,390.00 KGS',
            'NET WEIGHT: 1,220.00 KGS',
        ]);

        $file = UploadedFile::fake()->createWithContent('wrapped_bundle.txt', $text);
        $service = app(DocumentExtractionService::class);
        $res = $service->extractFromDocuments([$file], null, null, false, 'IMPORT');

        $this->assertCount(2, $res['items']);
        $this->assertSame('8452.29.00', $res['items'][0]['kode_hs']);
        $this->assertEquals(100.0, (float) $res['items'][0]['jumlah_satuan']);
        $this->assertEquals(8000.0, (float) $res['items'][0]['nilai_fob']);
        // Fuzzy Packing List match ketika nomor baris PL (10, 20) berbeda dari Invoice (1, 2)
        $this->assertEquals(1100.0, (float) $res['items'][0]['berat_netto']);
        $this->assertEquals(1250.0, (float) $res['items'][0]['berat_bruto']);
        $this->assertEquals(120.0, (float) $res['items'][1]['berat_netto']);
        $this->assertEquals(140.0, (float) $res['items'][1]['berat_bruto']);
        $this->assertGreaterThan(0, (int) ($res['accuracy_scores']['overall_accuracy'] ?? 0));
    }

    public function test_multi_sheet_excel_workbook_extracts_all_sheets_and_calculated_formulas(): void
    {
        $spreadsheet = new Spreadsheet();
        $invSheet = $spreadsheet->getActiveSheet();
        $invSheet->setTitle('Commercial Invoice');
        $invSheet->fromArray([
            ['COMMERCIAL INVOICE'],
            ['INVOICE NO', 'XLSX-2026-001'],
            ['DATE', '2026-11-22'],
            ['PORT OF LOADING', 'CNSHA'],
            ['PORT OF DISCHARGE', 'IDTPP'],
            ['CURRENCY', 'USD'],
            ['NO', 'DESCRIPTION', 'QTY', 'UNIT', 'TOTAL AMOUNT'],
            ['1', 'HYDRAULIC PUMP UNIT', 10, 'PCS', '=500*10'],
        ]);

        $plSheet = $spreadsheet->createSheet();
        $plSheet->setTitle('Packing List');
        $plSheet->fromArray([
            ['PACKING LIST'],
            ['TOTAL PACKAGES', '10 CTN'],
            ['GROSS WEIGHT', '850.50'],
            ['NET WEIGHT', '800.00'],
        ]);

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'genie_xlsx_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpXlsx);

        try {
            $service = app(DocumentExtractionService::class);
            $res = $service->extractFromDocuments([$tmpXlsx], null, null, false, 'IMPORT');

            $this->assertSame('XLSX-2026-001', $res['invoice_number']);
            $this->assertSame('CNSHA', $res['port_of_loading_code']);
            $this->assertSame('IDTPP', $res['port_of_discharge_code']);
            $this->assertEquals(850.5, (float) $res['total_bruto']);
            $this->assertEquals(800.0, (float) $res['total_netto']);
            $this->assertNotEmpty($res['items']);
            $this->assertEquals(5000.0, (float) $res['items'][0]['nilai_fob']);
        } finally {
            @unlink($tmpXlsx);
        }
    }

    public function test_client_hs_code_dictionary_is_applied_in_document_extraction(): void
    {
        $client = Client::create([
            'code' => 'CLI-HS-DICT',
            'name' => 'PT KAMUS TARIF PRIMA',
            'npwp' => '01.555.666.7-888.000',
            'is_active' => true,
        ]);

        $hs = HsCode::updateOrCreate(['code' => '8479.89.39'], [
            'description' => 'Machines and mechanical appliances having individual functions',
            'duty_bm' => 7.5,
            'duty_ppn' => 11.0,
            'duty_pph' => 2.5,
            'satuan' => 'SET',
            'has_lartas' => true,
            'lartas_desc' => 'PI Kemendag',
            'is_active' => true,
        ]);

        ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'CUSTOM INDUSTRIAL WIDGET X9',
            'negara_asal_default' => 'JP',
            'tarif_bm_persen' => 7.5,
            'tarif_ppn_persen' => 11.0,
            'tarif_pph_persen' => 2.5,
        ]);

        $invFile = UploadedFile::fake()->createWithContent(
            'inv_dict.txt',
            "COMMERCIAL INVOICE\nINVOICE NO: INV-DICT-01\nUnit Price Total Amount\n1 CUSTOM INDUSTRIAL WIDGET X9 5 5 SET USD 1000.00 USD 5000.00\n"
        );

        $res = app(DocumentExtractionService::class)->extractFromDocuments([$invFile], $client->id, null, false, 'IMPORT');

        $this->assertCount(1, $res['items']);
        $this->assertSame('8479.89.39', $res['items'][0]['kode_hs']);
        $this->assertEquals(1.0, (float) $res['items'][0]['hs_confidence_score']);
        $this->assertSame('Kamus HS Code Klien (BTKI 2022)', $res['items'][0]['hs_legal_basis']);
        $this->assertSame('JP', $res['items'][0]['negara_asal']);
        $this->assertEquals(7.5, (float) $res['items'][0]['tarif_bm_persen']);
        $this->assertTrue((bool) $res['items'][0]['has_lartas']);
    }

    public function test_iso6346_ocr_typo_repair_and_multi_container_validation(): void
    {
        // Hitung check digit ISO 6346 valid untuk MSKU123456? -> MSKU1234565
        $valid1 = $this->makeValidIso6346('MSKU123456');
        $valid2 = $this->makeValidIso6346('EGSU046933');

        // Simulasikan OCR salah baca digit '0' -> 'O' pada digit ke-5
        $corrupted = substr($valid2, 0, 4) . 'O' . substr($valid2, 5);
        $blFile = UploadedFile::fake()->createWithContent(
            'bl_cont.txt',
            "BILL OF LADING\nB/L NO: EGLV00112233\nCONTAINER: {$valid1}, {$corrupted}\n"
        );

        $res = app(DocumentExtractionService::class)->extractFromDocuments([$blFile], null, null, false, 'IMPORT');
        $validList = $res['container_validation']['valid_numbers'] ?? [];
        $this->assertContains($valid1, $validList);
        $this->assertContains($valid2, $validList);
        $this->assertContains($valid1, $res['container_validation']['checksum_valid_numbers'] ?? []);
        $this->assertContains($valid2, $res['container_validation']['checksum_valid_numbers'] ?? []);

        // Uji ruleV04ContainerChecksum pada ImportDocument multi-kontainer + ruleV06CurrencyAndKmk dengan TWD/KRW
        $batch = ImportBatch::create([
            'batch_no' => 'BAT-OPT-V04-' . time(),
            'uploaded_by_id' => $this->admin->id,
            'type' => 'IMPORT',
            'status' => 'PROCESSING',
            'total_files' => 1,
        ]);
        $impFile = \App\Models\ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => 'bl_cont.txt',
            'file_path' => 'import_batches/' . $batch->id . '/bl_cont.txt',
            'file_size_kb' => 1,
            'file_hash' => sha1('bl_cont'),
            'mime_type' => 'text/plain',
            'status' => 'EXTRACTED',
        ]);
        $doc = ImportDocument::create([
            'file_id' => $impFile->id,
            'batch_id' => $batch->id,
            'document_type' => 'BL_AWB',
            'review_status' => 'PENDING',
        ]);
        ImportField::create([
            'document_id' => $doc->id,
            'field_key' => 'nomor_kontainer',
            'field_label' => 'Container',
            'original_value' => "{$valid1}, {$valid2}",
            'status' => 'DETECTED',
        ]);
        ImportField::create([
            'document_id' => $doc->id,
            'field_key' => 'kode_valuta',
            'field_label' => 'Currency',
            'original_value' => 'TWD',
            'status' => 'DETECTED',
        ]);

        $validations = collect(app(CrossDocumentValidationService::class)->validateDocument($doc))->keyBy('rule_code');
        $this->assertSame('PASSED', $validations->get('V04')['status']);
        $this->assertSame('PASSED', $validations->get('V06')['status']);
    }

    public function test_ai_match_packing_list_preserves_qty_unit_price_and_bundle_enrichments(): void
    {
        config([
            'ai.endpoint' => 'https://api.openai.com/v1',
            'ai.api_key' => 'test-key-opt',
            'ai.default_model' => 'gpt-4o',
        ]);

        ShippingVendor::firstOrCreate(
            ['code' => 'MAERSK'],
            ['name' => 'Maersk Line', 'is_active' => true]
        );

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'gpt-4o',
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'recommendation' => 'PIB',
                                'detected_type' => 'IMPORT',
                                'direction' => 'IMPORT_BC20',
                                'items' => [[
                                    'nomor_urut' => 1,
                                    'uraian_barang' => 'JOSS PAPER SHEETS',
                                    'kode_hs' => '4823.90.92',
                                    'negara_asal' => 'CN',
                                    'jumlah_kemasan' => 317,
                                    'jenis_kemasan' => 'PK',
                                    'jumlah_satuan' => 7.92,
                                    'satuan_cipl' => 'MT',
                                    'satuan_barang' => 'TNE',
                                    'unit_price' => 36.0,
                                    'berat_bruto' => 7920.0,
                                    'berat_netto' => 6815.0,
                                    'nilai_fob' => 285.12,
                                    'kode_valuta' => 'CNY',
                                ]],
                            ]),
                        ],
                    ]],
                ], 200)
                ->push([
                    'model' => 'gpt-4o',
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'type' => 'IMPORT',
                                'shipping_line' => 'MAERSK',
                                'bl_number' => 'MAEU99001122',
                                'bl_date' => '2026-11-28',
                                'invoice_number' => 'INV-AI-99',
                                'invoice_date' => '2026-11-20',
                                'port_of_loading' => 'CNSHA',
                                'port_of_discharge' => 'IDTPP',
                                'place_of_delivery' => 'CIKARANG DRY PORT',
                                'transport_mode' => '1',
                                'sc_po_number' => 'PO-2026-88',
                                'merk_kemasan' => 'HILONGWEI-MARKS',
                                'ukuran_kontainer' => '20GP',
                                'nomor_kontainer' => 'MSKU1234565',
                                'total_kemasan' => 10,
                                'jenis_kemasan' => 'CTN',
                                'total_bruto' => 500.0,
                                'total_netto' => 450.0,
                                'currency' => 'USD',
                                'total_fob' => 2500.0,
                                'total_cif' => 2500.0,
                                'items' => [[
                                    'nomor_urut' => 1,
                                    'uraian_barang' => 'INDUSTRIAL VALVE',
                                    'kode_hs' => '8481.80.99',
                                    'jumlah_kemasan' => 10,
                                    'jumlah_satuan' => 50,
                                    'satuan_cipl' => 'PCS',
                                    'unit_price' => 50,
                                    'nilai_fob' => 2500,
                                ]],
                            ]),
                        ],
                    ]],
                ], 200),
        ]);

        /** @var OpenAiCustomsService $ai */
        $ai = app(OpenAiCustomsService::class);
        $plRes = $ai->matchPackingList('1 JOSS PAPER SHEETS 317 7,920 MT 36,00 285,12');
        $this->assertTrue($plRes['success']);
        $this->assertEquals(7.92, (float) $plRes['items'][0]['jumlah_satuan']);
        $this->assertSame('TNE', $plRes['items'][0]['satuan_barang']);
        $this->assertSame('MT', $plRes['items'][0]['satuan_cipl']);
        $this->assertEquals(36.0, (float) $plRes['items'][0]['unit_price']);
        $this->assertSame('CN', $plRes['items'][0]['negara_asal']);

        // Uji AI bundle merge (bl_date, shipping_vendor, place_of_delivery, sc_po_number, merk_kemasan, ukuran_kontainer)
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $img = UploadedFile::fake()->createWithContent('scan_bl.png', $pngBytes);
        $extRes = app(DocumentExtractionService::class)->extractFromDocuments([$img], null, 'gpt-4o', true, 'IMPORT');

        $this->assertSame('2026-11-28', $extRes['tgl_bl']);
        $this->assertSame('CIKARANG DRY PORT', $extRes['place_of_delivery']);
        $this->assertSame('PO-2026-88', $extRes['sc_po_number']);
        $this->assertSame('HILONGWEI-MARKS', $extRes['merk_kemasan']);
        $this->assertNotEmpty($extRes['shipping_vendor_id']);
        $this->assertSame('20', $extRes['container_details'][0]['ukuran'] ?? null);
    }

    public function test_batch_import_parses_european_decimals_and_bc20_bc30_create_views_send_type(): void
    {
        Storage::fake('private');

        $client = Client::create([
            'code' => 'CLI-EU-01',
            'name' => 'PT EROPA DESIMAL',
            'npwp' => '01.888.999.0-111.000',
            'is_active' => true,
        ]);

        $invFile = UploadedFile::fake()->createWithContent(
            'invoice_eu.txt',
            "COMMERCIAL INVOICE\nINVOICE NO: EU-2026-77\nTOTAL AMOUNT: CNY 150.980,12\nGROSS WEIGHT: 17.540,50\nNET WEIGHT: 15.328,25\n"
        );

        $this->actingAs($this->admin);
        $batch = app(BatchImportService::class)->createBatch([$invFile], $client->id, null, 'IMPORT', false);
        $doc = ImportDocument::where('batch_id', $batch->id)->firstOrFail();
        $fields = $doc->fields()->get()->keyBy('field_key');

        $this->assertEquals(150980.12, (float) $fields['total_nilai_valuta']->original_value);
        $this->assertEquals(17540.5, (float) $fields['gross_weight']->original_value);
        $this->assertEquals(15328.25, (float) $fields['net_weight']->original_value);

        // Pastikan halaman bc20.create, bc30.create, dan bc30.edit memuat perbaikan payload JS
        $this->actingAs($this->admin)->get(route('bc20.create'))
            ->assertOk()
            ->assertSee("formData.append('type', 'IMPORT')", false)
            ->assertSee('d.supplier_nama || d.exporter_name', false);

        $this->actingAs($this->admin)->get(route('bc30.create'))
            ->assertOk()
            ->assertSee("formData.append('type', 'EXPORT')", false)
            ->assertSee('d.buyer_nama || d.exporter_name', false);

        $bc30 = CeisaDocument::create([
            'nomor_aju' => '000030-010203-20261205-000777',
            'jenis_dokumen' => '30',
            'status' => 'DRAFT',
            'client_id' => $client->id,
        ]);
        $this->actingAs($this->admin)->get(route('bc30.edit', $bc30->id))
            ->assertOk()
            ->assertSee('const orderedItems = [...sd.items].sort', false)
            ->assertSee('this.w.barang = uniqueItems.map', false);
    }

    private function makeValidIso6346(string $tenChars): string
    {
        $letterValues = [
            'A' => 10, 'B' => 12, 'C' => 13, 'D' => 14, 'E' => 15, 'F' => 16, 'G' => 17,
            'H' => 18, 'I' => 19, 'J' => 20, 'K' => 21, 'L' => 23, 'M' => 24, 'N' => 25,
            'O' => 26, 'P' => 27, 'Q' => 28, 'R' => 29, 'S' => 30, 'T' => 31, 'U' => 32,
            'V' => 34, 'W' => 35, 'X' => 36, 'Y' => 37, 'Z' => 38,
        ];
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $ch = $tenChars[$i];
            $val = $i < 4 ? $letterValues[$ch] : (int) $ch;
            $sum += $val * (1 << $i);
        }
        return $tenChars . (($sum % 11) % 10);
    }
}
