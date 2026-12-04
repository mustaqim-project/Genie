<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipment\DocumentExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EnterpriseCoreExtractionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_document_extraction_deduplicates_containers_and_items_across_bundle(): void
    {
        $client = Client::create([
            'code' => 'CLI-CORE-01',
            'name' => 'PT Mandiri Ekspor Impor',
            'npwp' => '01.111.222.3-444.000',
            'is_active' => true,
        ]);

        // Invoice & Packing List berisi item & kontainer yang tumpang tindih
        $invText = "COMMERCIAL INVOICE\nINVOICE NO: INV-2026-889\nCONSIGNEE: PT Mandiri Ekspor Impor\n"
            . "B/L NO: MAEU99887766\nCONTAINER: MSKU1234567, MSKU1234567, INVALID12\n"
            . "1 | INDUSTRIAL CENTRIFUGAL PUMP | 8413.70.99 | 10 | 500 | 550 | 12000\n"
            . "TOTAL FOB: USD 12,000.00\n";

        $plText = "PACKING LIST\nB/L NO: MAEU99887766\nCONTAINER: MSKU1234567\n"
            . "1 | INDUSTRIAL CENTRIFUGAL PUMP | 8413.70.99 | 10 | 500 | 550 | 12000\n"
            . "2 | STAINLESS STEEL VALVE | 8481.80.99 | 20 | 200 | 220 | 3000\n";

        $invFile = UploadedFile::fake()->createWithContent('invoice.txt', $invText);
        $plFile = UploadedFile::fake()->createWithContent('packing_list.txt', $plText);

        $service = app(DocumentExtractionService::class);
        $result = $service->extractFromDocuments(
            ['invoice_file' => $invFile, 'packing_list_file' => $plFile],
            $client->id,
            null,
            false,
            'IMPORT'
        );

        // Kontainer ter-deduplikasi & hanya ISO 6346 valid yang diambil
        $this->assertEquals('MSKU1234567', $result['nomor_kontainer']);
        $this->assertContains('MSKU1234567', $result['container_validation']['valid_numbers']);

        // Item duplikat antar Invoice & PL ter-deduplikasi (tidak dihitung 2x)
        $this->assertGreaterThanOrEqual(1, $result['duplicate_items_removed']);
        $this->assertCount(2, $result['items']);
        $this->assertNull($result['duplicate_shipment']);
    }

    public function test_document_extraction_detects_duplicate_bl_in_existing_shipment(): void
    {
        $client = Client::create([
            'code' => 'CLI-CORE-02',
            'name' => 'PT Nusantara Utama',
            'is_active' => true,
        ]);

        Shipment::create([
            'project_no' => 'SHP-2026-DUP-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'COSU77665544',
            'status_tahap' => 'P01_INTAKE',
        ]);

        $blFile = UploadedFile::fake()->createWithContent(
            'bl.txt',
            "BILL OF LADING\nB/L NO: COSU77665544\nCONSIGNEE: PT Nusantara Utama\n"
        );

        $response = $this->actingAs($this->admin)->postJson(route('core.document.parse-documents'), [
            'type' => 'IMPORT',
            'client_id' => $client->id,
            'bl_file' => $blFile,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.duplicate_shipment.shipment_number', 'SHP-2026-DUP-001')
            ->assertJsonPath('data.cross_validation.is_ready', false);
    }

    public function test_bc20_zip_bundle_with_pdfs_populates_accurate_ceisa_pib_data(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $client = Client::create([
            'code' => 'CLI-BC20-ZIP',
            'name' => 'PT Nusantara Industri Presisi',
            'npwp' => '01.222.333.4-555.000',
            'address' => 'Jl. Raya Industri No. 10, Surabaya',
            'is_active' => true,
        ]);

        $bc20 = CeisaDocument::create([
            'nomor_aju' => '000020-010203-20261203-000001',
            'jenis_dokumen' => '20',
            'status' => 'DRAFT',
            'client_id' => $client->id,
        ]);

        $invPdf = $this->buildSimplePdf([
            'COMMERCIAL INVOICE',
            'INVOICE NO: INV-JP-2026-099',
            'INVOICE DATE: 2026-11-10',
            'EXPORTER: TOKYO PRECISION MACHINERY CO LTD',
            'MINATO-KU TOKYO JAPAN',
            'IMPORTER: PT Nusantara Industri Presisi',
            'VESSEL: EVER DIAMOND V.221N',
            'PORT OF LOADING: JPYOK',
            'PORT OF DISCHARGE: IDSUB',
            'INCOTERM: CIF',
            'CURRENCY: USD',
            'TOTAL FOB: USD 20,000.00',
            'OCEAN FREIGHT: USD 1,450.00',
            'INSURANCE: USD 120.00',
            'TOTAL CIF: USD 21,570.00',
            'SHIPPING MARK NO DETAILS',
        ]);

        $blPdf = $this->buildSimplePdf([
            'BILL OF LADING',
            'B/L NO: EGLV4455667788',
            'DATE OF ISSUE: 2026-11-12',
            'CONTAINER: MSKU7654321 40HC',
            'PORT OF LOADING: JPYOK',
            'PORT OF DISCHARGE: IDSUB',
            'ETA: 2026-11-28',
        ]);

        $plCsv = "NO,DESCRIPTION,HS CODE,QTY,NET WEIGHT,GROSS WEIGHT,TOTAL FOB\n"
            . "1,INDUSTRIAL PRECISION PUMP 84137099,8413.70.99,25,1700,1850.50,20000.00\n"
            . "TOTAL PACKAGES: 25 CT\nGROSS WEIGHT: 1850.50 KG\nNET WEIGHT: 1700.00 KG\n";

        $cooPdf = $this->buildSimplePdf([
            'CERTIFICATE OF ORIGIN FORM E',
            'COO NO: COO-JP-889911',
            'DATE: 2026-11-11',
        ]);

        $zipPath = tempnam(sys_get_temp_dir(), 'bc20_bundle_') . '.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('commercial_invoice_099.pdf', $invPdf);
        $zip->addFromString('shipping_bill_of_lading.pdf', $blPdf);
        $zip->addFromString('packing_list_details.csv', $plCsv);
        $zip->addFromString('coo_tokyo.pdf', $cooPdf);
        $zip->close();

        try {
            $zipUpload = new UploadedFile($zipPath, 'import_bundle.zip', 'application/zip', null, true);

            $res = $this->actingAs($this->admin)->postJson(route('bc20.upload-wizard-bundle', $bc20->id), [
                'bundle_files' => [$zipUpload],
                'current_dokumen' => '[]',
            ]);

            $res->assertOk()->assertJsonPath('success', true);

            // Pastikan 4 berkas termasuk CSV dari dalam ZIP berhasil diproses dan terklasifikasi tanpa false positive PI/LS
            $this->assertSame(4, $res->json('detected_count'));
            $dokCodes = collect($res->json('dokumen'))->pluck('kodeDokumen')->all();
            $this->assertContains('380', $dokCodes);
            $this->assertContains('705', $dokCodes);
            $this->assertContains('217', $dokCodes);
            $this->assertContains('861', $dokCodes);
            $this->assertNotContains('810', $dokCodes);
            $this->assertNotContains('814', $dokCodes);

            // Pastikan sync_data PIB langsung terisi akurat tanpa hardcoded fallback CN/15850/PT DANWIN
            $res->assertJsonPath('sync_data.header.kode_kantor', '050100')
                ->assertJsonPath('sync_data.header.pelabuhan_bongkar', 'IDSUB')
                ->assertJsonPath('sync_data.entitas.supplier_negara', 'JP')
                ->assertJsonPath('sync_data.pengangkut.pelabuhan_muat', 'JPYOK')
                ->assertJsonPath('sync_data.pengangkut.pelabuhan_bongkar', 'IDSUB')
                ->assertJsonPath('sync_data.pengangkut.cara_angkut', '1')
                ->assertJsonPath('sync_data.transaksi.kode_valuta', 'USD')
                ->assertJsonPath('sync_data.transaksi.kode_incoterm', 'CIF')
                ->assertJsonPath('sync_data.kemasan.jenis_kemasan', 'CT')
                ->assertJsonPath('sync_data.dokumen_nomor.invoice', 'INV-JP-2026-099')
                ->assertJsonPath('sync_data.dokumen_nomor.bl', 'EGLV4455667788')
                ->assertJsonPath('sync_data.dokumen_nomor.tgl_bl', '2026-11-12');

            $this->assertEquals(20000.0, (float) $res->json('sync_data.transaksi.fob'));
            $this->assertEquals(1450.0, (float) $res->json('sync_data.transaksi.freight'));
            $this->assertEquals(120.0, (float) $res->json('sync_data.transaksi.asuransi'));
            $this->assertEquals(1850.5, (float) $res->json('sync_data.transaksi.bruto'));
            $this->assertEquals(1700.0, (float) $res->json('sync_data.transaksi.netto'));

            $items = $res->json('sync_data.items');
            $this->assertNotEmpty($items);
            $this->assertSame('JP', $items[0]['negara_asal']);
            $this->assertSame('CT', $items[0]['jenis_kemasan']);

            // Pastikan endpoint resync-extraction mengembalikan struktur yang konsisten
            $resync = $this->actingAs($this->admin)->postJson(route('bc20.resync-extraction', $bc20->id));
            $resync->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('sync_data.header.kode_kantor', '050100')
                ->assertJsonPath('sync_data.entitas.supplier_negara', 'JP')
                ->assertJsonPath('sync_data.dokumen_nomor.invoice', 'INV-JP-2026-099');
        } finally {
            @unlink($zipPath);
        }
    }

    public function test_bc30_zip_and_pdf_bundle_upload_populates_accurate_ceisa_peb_data(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $client = Client::create([
            'code' => 'CLI-BC30-ZIP',
            'name' => 'PT Kayu Ekspor Nusantara',
            'npwp' => '02.333.444.5-666.000',
            'address' => 'Jl. Pelabuhan Nusantara No. 5, Jakarta Utara',
            'is_active' => true,
        ]);

        $bc30 = CeisaDocument::create([
            'nomor_aju' => '000030-010203-20261203-000002',
            'jenis_dokumen' => '30',
            'status' => 'DRAFT',
            'client_id' => $client->id,
        ]);

        $invPdf = $this->buildSimplePdf([
            'COMMERCIAL INVOICE',
            'INVOICE NO: EXP-2026-778',
            'INVOICE DATE: 2026-11-25',
            'CONSIGNEE: HAMBURG TIMBER HANDEL GMBH',
            'ELBCHAUSSEE 120 HAMBURG GERMANY',
            'VESSEL: MAERSK SINGAPORE V.402E',
            'ETD: 2026-12-05',
            'PORT OF LOADING: IDTPP',
            'PORT OF DISCHARGE: DEHAM',
            'INCOTERM: FOB',
            'TOTAL FOB: USD 45,000.00',
            'CONTAINER: TEMU1234567 40HC',
        ]);

        $plCsv = "NO,DESCRIPTION,HS CODE,QTY,NET WEIGHT,GROSS WEIGHT,TOTAL FOB\n"
            . "1,KILN DRIED MERANTI WOOD,4407.29.99,40,11800,12500,45000.00\n"
            . "TOTAL PACKAGES: 40 PX\nGROSS WEIGHT: 12500.00 KG\nNET WEIGHT: 11800.00 KG\n";

        $vlegalPdf = $this->buildSimplePdf([
            'V-LEGAL FLEGT LICENSE',
            'NOMOR: VL-ID-2026-554',
            'DATE: 2026-11-24',
        ]);

        $zipPath = tempnam(sys_get_temp_dir(), 'bc30_bundle_') . '.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('export_invoice.pdf', $invPdf);
        $zip->addFromString('export_packing_list.csv', $plCsv);
        $zip->addFromString('vlegal_flegt.pdf', $vlegalPdf);
        $zip->close();

        try {
            $zipUpload = new UploadedFile($zipPath, 'export_peb_bundle.zip', 'application/zip', null, true);

            $res = $this->actingAs($this->admin)->postJson(route('bc30.upload-wizard-bundle', $bc30->id), [
                'bundle_files' => [$zipUpload],
                'current_dokumen' => '[]',
            ]);

            $res->assertOk()->assertJsonPath('success', true);
            $this->assertSame(3, $res->json('detected_count'));

            $dokCodes = collect($res->json('dokumen'))->pluck('kodeDokumen')->all();
            $this->assertContains('380', $dokCodes);
            $this->assertContains('217', $dokCodes);
            $this->assertContains('854', $dokCodes);

            $res->assertJsonPath('sync_data.header.kode_kantor', '040300')
                ->assertJsonPath('sync_data.header.pelabuhan_muat', 'IDTPP')
                ->assertJsonPath('sync_data.header.pelabuhan_ekspor', 'IDTPP')
                ->assertJsonPath('sync_data.header.pelabuhan_bongkar', 'DEHAM')
                ->assertJsonPath('sync_data.entitas.buyer_negara', 'DE')
                ->assertJsonPath('sync_data.pengangkut.tanggal_ekspor', '2026-12-05')
                ->assertJsonPath('sync_data.transaksi.kode_valuta', 'USD')
                ->assertJsonPath('sync_data.transaksi.kode_incoterm', 'FOB')
                ->assertJsonPath('sync_data.kemasan.jenis_kemasan', 'PX')
                ->assertJsonPath('sync_data.dokumen_nomor.invoice', 'EXP-2026-778');

            $this->assertEquals(45000.0, (float) $res->json('sync_data.transaksi.fob'));
            $this->assertEquals(12500.0, (float) $res->json('sync_data.transaksi.bruto'));
            $this->assertEquals(11800.0, (float) $res->json('sync_data.transaksi.netto'));

            $details = $res->json('sync_data.kemasan.details');
            $this->assertNotEmpty($details);
            $this->assertSame('TEMU1234567', $details[0]['nomor']);
            $this->assertSame('40', $details[0]['ukuran']);
            $this->assertSame('8', $details[0]['tipe']);

            $resync = $this->actingAs($this->admin)->postJson(route('bc30.resync-extraction', $bc30->id));
            $resync->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('sync_data.header.kode_kantor', '040300')
                ->assertJsonPath('sync_data.entitas.buyer_negara', 'DE');
        } finally {
            @unlink($zipPath);
        }
    }

    public function test_bc20_and_bc30_resync_ai_vision_toggle_handles_unconfigured_and_image_scan_ocr(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $client = Client::create([
            'code' => 'CLI-VISION-01',
            'name' => 'PT Maju Bersama Impor',
            'npwp' => '03.444.555.6-777.000',
            'is_active' => true,
        ]);

        $bc20 = CeisaDocument::create([
            'nomor_aju' => '000020-010203-20261203-000099',
            'jenis_dokumen' => '20',
            'status' => 'DRAFT',
            'client_id' => $client->id,
        ]);

        // 1x1 PNG valid untuk simulasi dokumen scan gambar tanpa text layer
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $scanFile = UploadedFile::fake()->createWithContent('scan_invoice_kobe.png', $pngBytes);

        // Upload scan ke wizard (tanpa AI aktif terlebih dahulu -> fallback aman, ada AI toggle di halaman edit)
        $this->actingAs($this->admin)->get(route('bc20.edit', $bc20->id))
            ->assertOk()
            ->assertSee('toggleAiExtraction')
            ->assertSee('AI Vision:');

        config(['ai.endpoint' => '', 'ai.api_key' => '']);

        $uploadRes = $this->actingAs($this->admin)->postJson(route('bc20.upload-wizard-bundle', $bc20->id), [
            'bundle_files' => [$scanFile],
            'current_dokumen' => '[]',
            'use_ai' => '1',
        ]);
        $uploadRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('ai_used', false);
        $this->assertNotEmpty($uploadRes->json('ai_warning'));

        // Mode AI pada resync harus fail-closed 422 bila API Key/Endpoint belum dikonfigurasi
        $this->actingAs($this->admin)->postJson(route('bc20.resync-extraction', $bc20->id), [
            'use_ai' => true,
        ])->assertStatus(422)
            ->assertJsonPath('success', false);

        // Sekarang konfigurasi endpoint & API key AI + fake Vision response
        config([
            'ai.endpoint' => 'https://api.openai.com/v1',
            'ai.api_key' => 'test-ai-vision-key',
            'ai.default_model' => 'ag/gemini-3.8-flash-high',
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'ag/gemini-3.8-flash-high',
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'type' => 'IMPORT',
                            'client_name' => 'PT Maju Bersama Impor',
                            'partner_name' => 'KOBE STEEL WORKS LTD',
                            'partner_country' => 'JP',
                            'partner_address' => 'KOBE, HYOGO, JAPAN',
                            'bl_number' => 'ONEJ99887766',
                            'bl_date' => '2026-11-18',
                            'invoice_number' => 'KOBE-INV-2026-08',
                            'invoice_date' => '2026-11-17',
                            'vessel_name' => 'ONE APUS',
                            'voyage_number' => 'V.015W',
                            'port_of_loading' => 'JPYOK',
                            'port_of_discharge' => 'IDTPP',
                            'eta' => '2026-12-01',
                            'currency' => 'JPY',
                            'incoterm' => 'CIF',
                            'total_fob' => 1500000,
                            'freight' => 120000,
                            'insurance' => 15000,
                            'total_cif' => 1635000,
                            'total_kemasan' => 12,
                            'jenis_kemasan' => 'CR',
                            'total_bruto' => 3400.0,
                            'total_netto' => 3150.0,
                            'items' => [[
                                'nomor_urut' => 1,
                                'uraian_barang' => 'PRECISION STEEL SHAFT',
                                'kode_hs' => '7326.90.99',
                                'negara_asal' => 'JP',
                                'jumlah_kemasan' => 12,
                                'jenis_kemasan' => 'CR',
                                'berat_netto' => 3150.0,
                                'berat_bruto' => 3400.0,
                                'nilai_fob' => 1500000,
                            ]],
                        ]),
                    ],
                ]],
            ], 200),
        ]);

        $visionRes = $this->actingAs($this->admin)->postJson(route('bc20.resync-extraction', $bc20->id), [
            'use_ai' => true,
            'ai_model' => 'ag/gemini-3.8-flash-high',
        ]);

        $visionRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('ai_used', true)
            ->assertJsonPath('extraction_mode', 'AI_HYBRID')
            ->assertJsonPath('has_image_only_files', true)
            ->assertJsonPath('sync_data.header.kode_kantor', '040300')
            ->assertJsonPath('sync_data.entitas.supplier_nama', 'KOBE STEEL WORKS LTD')
            ->assertJsonPath('sync_data.entitas.supplier_negara', 'JP')
            ->assertJsonPath('sync_data.pengangkut.pelabuhan_muat', 'JPYOK')
            ->assertJsonPath('sync_data.pengangkut.pelabuhan_bongkar', 'IDTPP')
            ->assertJsonPath('sync_data.transaksi.kode_valuta', 'JPY')
            ->assertJsonPath('sync_data.kemasan.jenis_kemasan', 'CR')
            ->assertJsonPath('sync_data.dokumen_nomor.invoice', 'KOBE-INV-2026-08');

        Http::assertSent(function ($request) {
            $content = $request['messages'][1]['content'] ?? [];
            if (!is_array($content)) {
                return false;
            }
            foreach ($content as $part) {
                if (($part['type'] ?? '') === 'image_url' && str_starts_with((string) ($part['image_url']['url'] ?? ''), 'data:image/')) {
                    return true;
                }
            }
            return false;
        });

        // Pastikan toggle juga dirender di wizard BC 3.0
        $bc30 = CeisaDocument::create([
            'nomor_aju' => '000030-010203-20261203-000099',
            'jenis_dokumen' => '30',
            'status' => 'DRAFT',
            'client_id' => $client->id,
        ]);
        $this->actingAs($this->admin)->get(route('bc30.edit', $bc30->id))
            ->assertOk()
            ->assertSee('toggleAiExtraction')
            ->assertSee('AI Vision:');
    }

    public function test_parse_documents_exposes_unregistered_client_candidate_and_store_accepts_manual_client_id(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $invFile = UploadedFile::fake()->createWithContent(
            'invoice_unregistered.txt',
            "COMMERCIAL INVOICE\nINVOICE NO: INV-NEW-001\nCONSIGNEE: PT KARYA BARU ABADI\nNPWP: 01.999.888.7-123.000\nTOTAL FOB: USD 5,000.00\n"
        );

        $parseRes = $this->actingAs($this->admin)->postJson(route('core.document.parse-documents'), [
            'type' => 'IMPORT',
            'bundle_files' => [$invFile],
        ]);

        $parseRes->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.client_id', null)
            ->assertJsonPath('data.client_name', 'PT KARYA BARU ABADI')
            ->assertJsonPath('data.client_npwp', '019998887123000');

        // Verifikasi modal create BC 2.0 merender guard & quick client prefill
        $this->actingAs($this->admin)->get(route('bc20.index'))
            ->assertOk()
            ->assertSee('validateBeforeSubmit');

        // Verifikasi core.document.store mendukung client_id_manual saat tab manual dipakai
        $manualClient = Client::create([
            'code' => 'CLI-MAN-01',
            'name' => 'PT KARYA BARU ABADI',
            'npwp' => '01.999.888.7-123.000',
            'surat_kuasa_expired_at' => now()->addMonths(6),
            'is_active' => true,
        ]);

        $vendor = \App\Models\ShippingVendor::where('is_active', true)->first();

        $storeRes = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id_manual' => $manualClient->id,
            'type_manual' => 'IMPORT',
            'shipping_vendor_id' => $vendor?->id,
            'bl_number' => 'BL-MANUAL-001',
            'vessel_name' => 'MV MANUAL TEST',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDTPP',
            'total_kontainer' => 1,
            'nomor_kontainer' => 'MSKU1234567',
            'total_kemasan' => 10,
            'jenis_kemasan' => 'CT',
            'total_bruto' => 1000,
            'total_netto' => 900,
            'total_cif' => 5000,
            'currency' => 'USD',
            'ndbm_kurs' => 16000,
            'after_action' => 'fill_bc_form',
        ]);
        $storeRes->assertRedirect();
        $storeRes->assertSessionMissing('error');

        $this->assertDatabaseHas('shipments', [
            'client_id' => $manualClient->id,
            'nomor_bl_awb' => 'BL-MANUAL-001',
        ]);
    }

    public function test_real_evergreen_pdf_bundle_detects_kilahuma_tax_id_european_rmb_and_all_nine_items(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $realPdfText = <<<'TXT'
BILL OF LADING
(2) Shipper / Exporter (5) Document No.
(14) Ocean Vessel/Voy. No. (15) Port of Loading (10) Onward Inland Routing/Export Instructions (which are contracted separately by
(16) Port of Discharge (17) Place of Delivery
(20)Description of Goods
MEGA PLAZA BUILDING, 9TH FLOORS JL. H.R.
TOTAL NUMBER OF ATTACHED 1 PAGE
HANGZHOU HILONGWEI TRADING CO., LTD
ROOM 368, NO. 40, GAOJI STREET,
XIHU DISTRICT, HANGZHOU, CHINA
PT KILAHUMA SEMESTA ABADI
GRAHA 25 JALAN MARGONDA RAYA NOMOR
25 A, DESA/KELURAHAN DEPOK,
KEC. PANCORAN MAS, KOTA DEPOK
PROVINSI JAWA BARAT, KODE POS :
16431 INDONESIA *
SAME AS CONSIGNEE
147601906067
NANSHA,CHINA
EVER BEFIT 1219-083A NANSHA,CHINA
JAKARTA.INDONESIA JAKARTA.INDONESIA
67.0200 CBM
17,540.000 KGS
1167 PACKAGES
EGLV
147601906067
FCL/FCL O/O
GUANGZHOU, GUANGDONG NOV.28,2026
EGSU0469334/40H/EMCGUD3135/1167 PACKAGES (HI-CUBE)
CANDLES
HSCODE:340600
* TAX ID : 0076 2299 7044 8000
EMAIL :
ADM.KILAHUMASEMESTAABADI@GMAIL.COM
PIC : WILSAN +62 895-1085-0982
PT. EVERGREEN SHIPPING AGENCY INDONESIA
(JAKARTA OFFICE)
M.V. EVER BEFIT 1219-083A B/L NO. EGLV147601906067 ATTACHED LIST PAGE :1/1

COMMERCIAL INVOICE
CONSIGNEE : INVOICE NO : AC20261107
DATE : NOV. 07, 2026
PT KILAHUMA SEMESTA ABADI
GRAHA 25 JALAN MARGONDA RAYA NOMOR 25 A, DESA/KELURAHAN
DEPOK, KEC. PANCORAN MAS, KOTA DEPOK PROVINSI JAWA BARAT,
KODE POS : 16431 INDONESIA
TAX ID : 0076 2299 7044 8000
EMAIL : ADM.KILAHUMASEMESTAABADI@GMAIL.COM
PIC : WILSAN +62 895-1085-0982
1 JOSS PAPER 317 7,920 MT ¥ 285,12 36,00 ¥
2 PARAFFIN OIL 750 4.500 PCS ¥ 148.500,00 33,00 ¥
3 CANDLES 1 DAY 20 960 PACK ¥ 380,00 19,00 ¥
4 CANDLES 3 DAYS 20 560 PACK ¥ 380,00 19,00 ¥
5 CANDLES 5 DAYS 10 160 PACK ¥ 190,00 19,00 ¥
6 CANDLES 7 DAYS 25 300 PACK ¥ 575,00 23,00 ¥
7 CANDLES 15 DAYS 10 60 PACK ¥ 260,00 26,00 ¥
8 CANDLES 30 DAYS 10 20 PACK ¥ 290,00 29,00 ¥
9 CANDLES 4 HOUR 5 80 PACK ¥ 120,00 24,00 ¥
TOTAL 1167 6.648 ¥ 150.980,12

PACKING LIST
CONSIGNEE : INVOICE NO : AC20261107
DATE : NOV. 07, 2026
PT KILAHUMA SEMESTA ABADI
1 JOSS PAPER 317 7,920 MT 44,93 6815,00 7920,00
2 PARAFFIN OIL 750 4500 PCS 17,70 7818,00 8850,00
3 CANDLES 1 DAY 20 960 PACK 0,88 136,00 150,00
4 CANDLES 3 DAYS 20 560 PACK 0,88 136,00 150,00
5 CANDLES 5 DAYS 10 160 PACK 0,44 68,00 76,00
6 CANDLES 7 DAYS 25 300 PACK 1,10 181,00 200,00
7 CANDLES 15 DAYS 10 60 PACK 0,44 68,00 76,00
8 CANDLES 30 DAYS 10 20 PACK 0,44 68,00 76,00
9 CANDLES 4 HOUR 5 80 PACK 0,22 38,00 42,00
TOTAL 1167 6648 67,020 15328,00 17540,00
TXT;

        $pdfFile = UploadedFile::fake()->createWithContent('evergreen_hilongwei_bundle.pdf', $this->buildSimplePdf(explode("\n", $realPdfText)));

        // 1. Saat Master Client belum punya PT KILAHUMA SEMESTA ABADI, kandidat lengkap tetap terbaca untuk auto-register UI
        $resBefore = $this->actingAs($this->admin)->postJson(route('core.document.parse-documents'), [
            'type' => 'IMPORT',
            'bundle_files' => [$pdfFile],
        ]);

        $resBefore->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.client_id', null)
            ->assertJsonPath('data.client_name', 'PT KILAHUMA SEMESTA ABADI')
            ->assertJsonPath('data.client_npwp', '0076229970448000')
            ->assertJsonPath('data.client_email', 'adm.kilahumasemestaabadi@gmail.com')
            ->assertJsonPath('data.exporter_name', 'HANGZHOU HILONGWEI TRADING CO., LTD')
            ->assertJsonPath('data.exporter_country', 'CN')
            ->assertJsonPath('data.bl_number', 'EGLV147601906067')
            ->assertJsonPath('data.tgl_bl', '2026-11-28')
            ->assertJsonPath('data.invoice_number', 'AC20261107')
            ->assertJsonPath('data.invoice_date', '2026-11-07')
            ->assertJsonPath('data.vessel_name', 'EVER BEFIT')
            ->assertJsonPath('data.voyage_number', '1219-083A')
            ->assertJsonPath('data.port_of_loading_code', 'CNNSH')
            ->assertJsonPath('data.port_of_discharge_code', 'IDTPP')
            ->assertJsonPath('data.kode_kantor', '040300')
            ->assertJsonPath('data.nomor_kontainer', 'EGSU0469334')
            ->assertJsonPath('data.currency', 'CNY')
            ->assertJsonPath('data.total_kemasan', 1167);

        $this->assertEquals(150980.12, (float) $resBefore->json('data.total_cif'));
        $this->assertEquals(15328.0, (float) $resBefore->json('data.total_netto'));
        $this->assertEquals(17540.0, (float) $resBefore->json('data.total_bruto'));
        $this->assertSame('40', $resBefore->json('data.container_details.0.ukuran'));
        $this->assertSame('8', $resBefore->json('data.container_details.0.tipe'));
        $this->assertCount(9, $resBefore->json('data.items'));
        $this->assertEquals(6815.0, (float) $resBefore->json('data.items.0.berat_netto'));
        $this->assertEquals(7920.0, (float) $resBefore->json('data.items.0.berat_bruto'));

        // 2. Saat PT KILAHUMA SEMESTA ABADI terdaftar, deteksi otomatis langsung mencocokkan client_id-nya
        $kilahuma = Client::create([
            'code' => 'CLI-KILA-01',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076 2299 7044 8000',
            'surat_kuasa_expired_at' => now()->addMonths(12),
            'is_active' => true,
        ]);

        $resAfter = $this->actingAs($this->admin)->postJson(route('core.document.parse-documents'), [
            'type' => 'IMPORT',
            'bundle_files' => [UploadedFile::fake()->createWithContent('evergreen_hilongwei_bundle.pdf', $this->buildSimplePdf(explode("\n", $realPdfText)))],
        ]);
        $resAfter->assertOk()->assertJsonPath('data.client_id', $kilahuma->id);

        // Pastikan commodity_summary tidak mengambil alamat kantor pelayaran MEGA PLAZA
        $this->assertStringNotContainsString('MEGA PLAZA', (string) $resAfter->json('data.commodity_summary'));

        // Simpan draft nyata dari file Evergreen tersebut ke DB (pastikan tidak ada SQL 1406 truncation)
        $storePdf = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id' => $kilahuma->id,
            'type' => 'IMPORT',
            'after_action' => 'fill_bc_form',
            'bundle_files' => [UploadedFile::fake()->createWithContent('FINAL DOC EGLV147601906067.pdf', $this->buildSimplePdf(explode("\n", $realPdfText)))],
        ]);
        $storePdf->assertRedirect();
        $storePdf->assertSessionMissing('error');
        $this->assertDatabaseHas('shipments', [
            'client_id' => $kilahuma->id,
            'nomor_bl_awb' => 'EGLV147601906067',
            'pelabuhan_muat' => 'CNNSH',
            'pelabuhan_bongkar' => 'IDTPP',
        ]);

        // 3. Klien aktif dengan surat_kuasa_expired_at NULL tetap LOLOS saat simpan DRAFT via upload bundle PDF
        $clientNoSk = Client::create([
            'code' => 'CLI-NOSK-DRAFT',
            'name' => 'PT Klien Baru Tanpa SK',
            'npwp' => '0988776655443322',
            'surat_kuasa_expired_at' => null,
            'is_active' => true,
        ]);

        $draftStoreRes = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id' => $clientNoSk->id,
            'type' => 'IMPORT',
            'after_action' => 'fill_bc_form',
            'bundle_files' => [UploadedFile::fake()->createWithContent(
                'no_sk_draft.pdf',
                $this->buildSimplePdf([
                    'BILL OF LADING',
                    'B/L NO: NOSKDRAFT001',
                    'CONSIGNEE: PT Klien Baru Tanpa SK',
                    'NPWP: 0988776655443322',
                    'PORT OF LOADING: CNSHA',
                    'PORT OF DISCHARGE: IDTPP',
                    'TOTAL FOB: USD 5,000.00',
                    'GROSS WEIGHT: 500 KG',
                    'NET WEIGHT: 450 KG',
                ])
            )],
        ]);
        $draftStoreRes->assertRedirect();
        $draftStoreRes->assertSessionMissing('error');
        $draftStoreRes->assertSessionHas('warning');

        $this->assertDatabaseHas('shipments', [
            'client_id' => $clientNoSk->id,
            'nomor_bl_awb' => 'NOSKDRAFT001',
        ]);
    }

    public function test_long_hs_legal_basis_is_clamped_and_european_decimal_packing_list_not_split_as_csv(): void
    {
        $client = Client::create([
            'code' => 'CLI-PACK-01',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076229970448000',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        // Seed atau pastikan CeisaReference hs_code punya deskripsi BTKI panjang (>300 karakter) untuk 2712.90.10
        $longBtkiDesc = str_repeat('Jeli petroleum; malam parafin, malam petroleum mikrokristalin, slack wax, ozokerit, malam lignit, malam gambut, malam mineral lainnya, dan produk semacam itu yang diperoleh melalui sintesa atau proses lainnya, diwarnai maupun tidak. ', 2);
        \App\Models\CeisaReference::updateOrCreate(
            ['category' => 'hs_code', 'code' => '27129010'],
            [
                'name' => $longBtkiDesc,
                'meta' => ['bm' => 0, 'ppn' => 11, 'pph' => 2.5, 'satuan' => 'KGM'],
                'is_active' => true,
            ]
        );

        // Simulasikan PDF Packing List 7-kolom dengan desimal koma Eropa tanpa baris Invoice ber-mata-uang ¥/$
        $packingOnlyText = implode("\n", [
            'PACKING LIST',
            'B/L NO: EGLV147601906067',
            'CONSIGNEE: PT KILAHUMA SEMESTA ABADI',
            'SHIPPER: HANGZHOU LONGWEI TECHNOLOGY CO., LTD CHINA',
            'PORT OF LOADING: NANSHA, GUANGZHOU',
            'PORT OF DISCHARGE: JAKARTA',
            'TOTAL AMOUNT: CNY 150.980,12',
            'NO DESCRIPTION PACKAGES QTY UNIT CBM NET WEIGHT GROSS WEIGHT',
            '1 SOY WAX 150 3000 PCS 5,10 2910,00 3150,00',
            '2 PARAFFIN OIL 750 4500 PCS 17,70 7818,00 8850,00',
        ]);

        /** @var \App\Services\Shipment\DocumentExtractionService $extractor */
        $extractor = app(\App\Services\Shipment\DocumentExtractionService::class);
        $items = $extractor->detectCargoItems(
            $packingOnlyText,
            'IMPORT_BC20',
            ['total_kemasan' => 900, 'jenis_kemasan' => 'PK', 'total_netto' => 10728, 'total_bruto' => 12000],
            ['currency' => 'CNY', 'value' => 150980.12, 'exporter_country' => 'CN'],
            'gemini-2.5-flash',
            false
        );

        $this->assertCount(2, $items);
        $this->assertSame('PARAFFIN OIL', $items[1]['uraian_barang']);
        $this->assertSame(750, $items[1]['jumlah_kemasan']);
        $this->assertEquals(7818.0, $items[1]['berat_netto']);
        $this->assertEquals(8850.0, $items[1]['berat_bruto']);
        $this->assertSame('CN', $items[1]['negara_asal']);
        $this->assertLessThanOrEqual(255, mb_strlen((string) $items[1]['hs_legal_basis']));

        // Simpan ke ShipmentItem dan pastikan mutator juga menjaga panjang kolom <= VARCHAR(255)
        $shipment = \App\Models\Shipment::create([
            'project_no' => 'SHP-CLAMP-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'EGLV147601906067',
            'pelabuhan_muat' => 'CNCAN',
            'pelabuhan_bongkar' => 'IDTPP',
            'eta_date' => now()->addDays(3),
            'kode_valuta' => 'CNY',
            'total_nilai_valuta' => 150980.12,
            'ndbm_kurs' => 2200,
            'total_nilai_idr' => 150980.12 * 2200,
            'status_tahap' => 'DOC_COLLECTING',
            'status_do' => 'PENDING_REQUEST',
        ]);

        $savedItem = \App\Models\ShipmentItem::create([
            ...$items[1],
            'shipment_id' => $shipment->id,
            'hs_legal_basis' => $longBtkiDesc,
        ]);

        $this->assertLessThanOrEqual(255, mb_strlen((string) $savedItem->hs_legal_basis));
        $this->assertDatabaseHas('shipment_items', [
            'id' => $savedItem->id,
            'uraian_barang' => 'PARAFFIN OIL',
            'jumlah_kemasan' => 750,
        ]);
    }

    public function test_multilingual_shipper_exporter_detection_and_ceisa_draft_wiring(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        /** @var \App\Services\Shipment\DocumentExtractionService $extractor */
        $extractor = app(\App\Services\Shipment\DocumentExtractionService::class);
        $detectExporter = new \ReflectionMethod($extractor, 'detectExporter');
        $detectExporter->setAccessible(true);

        // 1. Bahasa Mandarin (发货人 / 中国)
        $zh = $detectExporter->invoke($extractor, "提单 BILL OF LADING\n发货人：深圳华强科技有限公司\n广东省深圳市福田区华强北路100号 中国\n收货人：PT INDONESIA MAJU", false);
        $this->assertSame('深圳华强科技有限公司', $zh['name']);
        $this->assertSame('CN', $zh['country']);

        // 2. Bahasa Jepang (荷送人 / 日本)
        $ja = $detectExporter->invoke($extractor, "船荷証券\n荷送人：株式会社東京精密機械\n東京都大田区蒲田5-1-1 日本\n荷受人：PT NUSANTARA", false);
        $this->assertSame('株式会社東京精密機械', $ja['name']);
        $this->assertSame('JP', $ja['country']);

        // 3. Bahasa Korea (송하인 / 대한민국)
        $ko = $detectExporter->invoke($extractor, "선하증권\n송하인: 주식회사 삼성무역\n서울특별시 강남구 테헤란로 123 대한민국\n수하인: PT NUSANTARA", false);
        $this->assertSame('주식회사 삼성무역', $ko['name']);
        $this->assertSame('KR', $ko['country']);

        // 4. Bahasa Indonesia & Jerman (PENGIRIM / VERSENDER + nama negara Indonesia)
        $idText = $detectExporter->invoke($extractor, "DOKUMEN EKSPOR\nPENGIRIM : SHANGHAI DRAGON INDUSTRIAL CO., LTD\nNO. 88 PUDONG ROAD, TIONGKOK\nPENERIMA : PT KILAHUMA SEMESTA ABADI", false);
        $this->assertSame('SHANGHAI DRAGON INDUSTRIAL CO., LTD', $idText['name']);
        $this->assertSame('CN', $idText['country']);

        $de = $detectExporter->invoke($extractor, "HANDELSRECHNUNG\nVERSENDER: SIEMENS INDUSTRIAL GMBH\nWERNER-VON-SIEMENS-STR. 1, MUNCHEN, DEUTSCHLAND", false);
        $this->assertSame('SIEMENS INDUSTRIAL GMBH', $de['name']);
        $this->assertSame('DE', $de['country']);

        // 5. Evergreen B/L layout terpisah (label box duluan, nama shipper+alamat di bawah, ada PREPAID AT HONG KONG -> wajib deteksi HANGZHOU HILONGWEI & CN)
        $evergreenText = implode("\n", [
            '(2) Shipper / Exporter',
            '(5) Document No.',
            '(6) Export References',
            '(3) Consignee(complete name and address)',
            '(29) Prepaid at',
            'HONG KONG',
            '"OCEAN FREIGHT PREPAID AT HONG KONG"',
            'HANGZHOU HILONGWEI TRADING CO., LTD',
            'ROOM 368, NO. 40, GAOJI STREET,',
            'XIHU DISTRICT, HANGZHOU, CHINA',
            'PT KILAHUMA SEMESTA ABADI',
            'B/L NO: EGLV147601906067',
            'PORT OF LOADING: NANSHA, CHINA',
            'PORT OF DISCHARGE: JAKARTA, INDONESIA',
            'TOTAL AMOUNT: CNY 150.980,12',
            'INVOICE NO : AC20261107',
            'DATE : NOV. 07, 2026',
            '1 JOSS PAPER 317 7,920 MT ¥ 36,00 ¥ 285,12',
        ]);

        $kilahuma = Client::create([
            'code' => 'CLI-KILA-SHIPPER',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076 2299 7044 8000',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        $res = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id' => $kilahuma->id,
            'type' => 'IMPORT',
            'after_action' => 'fill_bc_form',
            'bundle_files' => [UploadedFile::fake()->createWithContent('evergreen_shipper.pdf', $this->buildSimplePdf(explode("\n", $evergreenText)))],
        ]);
        $res->assertRedirect();
        $res->assertSessionMissing('error');

        $ceisaDoc = \App\Models\CeisaDocument::latest('created_at')->firstOrFail();
        $this->assertSame('HANGZHOU HILONGWEI TRADING CO., LTD', $ceisaDoc->nama_mitra_luar_negeri);
        $this->assertSame('CN', $ceisaDoc->negara_mitra_luar_negeri);
        $this->assertStringNotContainsString('OVERSEAS SUPPLIER', (string) $ceisaDoc->nama_mitra_luar_negeri);
        $this->assertStringContainsString(
            'ROOM 368, NO. 40, GAOJI STREET',
            (string) data_get($ceisaDoc->raw_payload, 'entitas.2.alamatEntitas', '')
        );

        // Resync di Wizard BC 2.0 juga mengembalikan Shipper/Supplier & Seller asli
        $resync = $this->actingAs($this->admin)->postJson(route('bc20.resync-extraction', $ceisaDoc->id));
        $resync->assertOk()
            ->assertJsonPath('sync_data.entitas.supplier_nama', 'HANGZHOU HILONGWEI TRADING CO., LTD')
            ->assertJsonPath('sync_data.entitas.supplier_negara', 'CN')
            ->assertJsonPath('sync_data.entitas.seller_nama', 'HANGZHOU HILONGWEI TRADING CO., LTD');
    }

    public function test_transport_data_prioritizes_bl_and_pib_data_prioritizes_invoice(): void
    {
        $client = Client::create([
            'code' => 'CLI-SPLIT-SRC',
            'name' => 'PT SUMBER PANGAN MAKMUR',
            'npwp' => '0123456789012345',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        // B/L berisi pengangkut otoritatif (BL No, Vessel, Voyage, Container, POL CNCAN, POD IDTPP)
        $blPdf = UploadedFile::fake()->createWithContent(
            '01_BL.pdf',
            $this->buildSimplePdf([
                'BILL OF LADING',
                'B/L NO: OOLU77889900',
                'SHIPPER: GUANGZHOU OCEAN SHIPPING FORWARDER',
                'CONSIGNEE: PT SUMBER PANGAN MAKMUR',
                'OCEAN VESSEL: MV OOCL JAKARTA V.088S',
                'PORT OF LOADING: NANSHA, CHINA',
                'PORT OF DISCHARGE: JAKARTA, INDONESIA',
                'CONTAINER NO: OOLU1234567',
                'GROSS WEIGHT: 4200 KGS',
                'TOTAL PACKAGES: 50 CTN',
            ])
        );

        // Invoice berisi data komersial & PIB otoritatif (Invoice No, Date, Valuta EUR, FOB 25000, Pengirim sebenarnya, dan item)
        $invPdf = UploadedFile::fake()->createWithContent(
            '02_Commercial_Invoice.pdf',
            $this->buildSimplePdf([
                'COMMERCIAL INVOICE',
                'EXPORTER: MUNICH INDUSTRIAL COMPONENTS GMBH',
                'LEOPOLDSTR. 10, MUNICH, GERMANY',
                'CONSIGNEE: PT SUMBER PANGAN MAKMUR',
                'INVOICE NO: INV-DE-2026-77',
                'DATE: 2026-11-12',
                'PORT OF LOADING: HAMBURG',
                'OCEAN VESSEL: MV FEEDER DUMMY V.001X',
                '1 PRECISION HYDRAULIC VALVE 50 100 PCS EUR 250.00 EUR 25000.00',
                'TOTAL AMOUNT: EUR 25000.00',
            ])
        );

        /** @var \App\Services\Shipment\DocumentExtractionService $extractor */
        $extractor = app(\App\Services\Shipment\DocumentExtractionService::class);
        $extracted = $extractor->extractFromDocuments([$blPdf, $invPdf], $client->id, null, false, 'IMPORT');

        // Data Pengangkut HARUS diambil dari B/L (bukan Vessel/POL dummy pada Invoice)
        $this->assertSame('OOLU77889900', $extracted['bl_number']);
        $this->assertSame('MV OOCL JAKARTA', $extracted['vessel_name']);
        $this->assertSame('V.088S', $extracted['voyage_number']);
        $this->assertSame('CNNSH', $extracted['port_of_loading_code']);
        $this->assertSame('IDTPP', $extracted['port_of_discharge_code']);
        $this->assertSame('OOLU1234567', $extracted['nomor_kontainer']);

        // Data PIB (Invoice No, Date, Valuta, Nilai, Eksportir, Item) HARUS diambil dari Commercial Invoice
        $this->assertSame('INV-DE-2026-77', $extracted['invoice_number']);
        $this->assertSame('2026-11-12', $extracted['invoice_date']);
        $this->assertSame('EUR', $extracted['currency']);
        $this->assertEquals(25000.0, (float) $extracted['total_cif']);
        $this->assertSame('MUNICH INDUSTRIAL COMPONENTS GMBH', $extracted['exporter_name']);
        $this->assertSame('DE', $extracted['exporter_country']);
        $this->assertCount(1, $extracted['items']);
        $this->assertSame('PRECISION HYDRAULIC VALVE', $extracted['items'][0]['uraian_barang']);
    }

    public function test_wizard_tabs_mapping_invoice_order_pph_hs_rate_and_default_johana_megawati(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        // Seed 2 HS Code dengan PPh khusus (7.5% dan 0.0%) untuk menguji Tab Pungutan sesuai tarif PPh HS Code
        \App\Models\HsCode::updateOrCreate(
            ['code' => '4823.90.90'],
            [
                'description' => 'JOSS PAPER',
                'duty_bm' => 10.0,
                'duty_ppn' => 11.0,
                'duty_pph' => 7.5,
                'satuan' => 'TNE',
                'source' => 'DJBC_BTKI_2022',
            ]
        );
        \App\Models\HsCode::updateOrCreate(
            ['code' => '3406.00.00'],
            [
                'description' => 'CANDLES',
                'duty_bm' => 5.0,
                'duty_ppn' => 11.0,
                'duty_pph' => 0.0,
                'satuan' => 'PK',
                'source' => 'DJBC_BTKI_2022',
            ]
        );

        $client = Client::create([
            'code' => 'CLI-TABS-01',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076229970448000',
            'address' => 'Depok, Jawa Barat',
            'nib' => '9120001122334',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        // Bundel B/L + Commercial Invoice dengan urutan item 1..3 dan satuan MT / PCS / PACK berbeda
        $bundlePdf = UploadedFile::fake()->createWithContent(
            '01_BL_INV_BUNDLE.pdf',
            $this->buildSimplePdf([
                'BILL OF LADING',
                'B/L NO: EGLV9988776655',
                'OCEAN VESSEL: EVER BEFIT 1219-083A',
                'PORT OF LOADING: NANSHA, CHINA',
                'PORT OF DISCHARGE: JAKARTA, INDONESIA',
                'CONSIGNEE: PT KILAHUMA SEMESTA ABADI',
                'EGSU0469334/40H/EMCGUD3135/1167 PACKAGES (HI-CUBE)',
                '1167 PACKAGES',
                'GROSS WEIGHT: 17,540.000 KGS',
                'COMMERCIAL INVOICE',
                'EXPORTER: HANGZHOU HILONGWEI TRADING CO., LTD',
                'ROOM 368, NO. 40, GAOJI STREET, HANGZHOU, CHINA',
                'INVOICE NO: AC20261107',
                'DATE: 2026-11-07',
                '1 JOSS PAPER 4823.90.90 317 7,920 MT ¥ 285,12 36,00 ¥',
                '2 PARAFFIN OIL 2712.90.10 750 4.500 PCS ¥ 148.500,00 33,00 ¥',
                '3 CANDLES 1 DAY 3406.00.00 100 960 PACK ¥ 1.214,88 1,27 ¥',
                'TOTAL 1167 6.648 ¥ 150.000,00',
            ])
        );

        $res = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'after_action' => 'fill_bc_form',
            'ndbm_kurs' => 2200,
            'bundle_files' => [$bundlePdf],
        ]);
        $res->assertRedirect();
        $res->assertSessionMissing('error');

        $ceisaDoc = \App\Models\CeisaDocument::latest('created_at')->firstOrFail();
        $payload = $ceisaDoc->raw_payload;

        // 1. Tab Pengangkut + Tab Kemasan & Petikemas dari B/L
        $this->assertSame('EVER BEFIT', $payload['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('1219-083A', $payload['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('EGSU0469334', $payload['kontainer'][0]['nomorKontainer']);
        $this->assertSame('PK', $payload['kemasan'][0]['kodeJenisKemasan']);
        $this->assertEquals(1167, (int) $payload['kemasan'][0]['jumlahKemasan']);

        // 2. Tab Transaksi dari Invoice
        $this->assertSame('CNY', $ceisaDoc->kode_valuta);

        // 3. Tab Barang dari Invoice & urutan 1, 2, 3 tetap sesuai Invoice (plus satuan asli MT->TNE, PCS->PCE, PACK->PK)
        $this->assertCount(3, $payload['barang']);
        $this->assertSame(1, $payload['barang'][0]['seriBarang']);
        $this->assertSame('JOSS PAPER', $payload['barang'][0]['uraian']);
        $this->assertSame('TNE', $payload['barang'][0]['kodeSatuanBarang']);
        $this->assertEquals(7.92, (float) $payload['barang'][0]['jumlahSatuan']);

        $this->assertSame(2, $payload['barang'][1]['seriBarang']);
        $this->assertSame('PARAFFIN OIL', $payload['barang'][1]['uraian']);
        $this->assertSame('PCE', $payload['barang'][1]['kodeSatuanBarang']);
        $this->assertEquals(4500.0, (float) $payload['barang'][1]['jumlahSatuan']);

        $this->assertSame(3, $payload['barang'][2]['seriBarang']);
        $this->assertSame('CANDLES 1 DAY', $payload['barang'][2]['uraian']);
        $this->assertSame('PK', $payload['barang'][2]['kodeSatuanBarang']);
        $this->assertEquals(960.0, (float) $payload['barang'][2]['jumlahSatuan']);

        // 4. Tab Pungutan sesuai nilai Invoice * Kurs dan tarif PPh HS Code masing-masing item (7.5% dan 0%)
        $pphTarifItem1 = collect($payload['barang'][0]['barangTarif'])->firstWhere('kodeJenisPungutan', 'PPH')['tarif'];
        $pphTarifItem3 = collect($payload['barang'][2]['barangTarif'])->firstWhere('kodeJenisPungutan', 'PPH')['tarif'];
        $this->assertEquals(7.5, (float) $pphTarifItem1);
        $this->assertEquals(0.0, (float) $pphTarifItem3);
        $this->assertGreaterThan(0, (float) $payload['pungutan']['PPH']['dibayar']);

        // 5. Tab Pernyataan default JOHANA MEGAWATI & UI BC 2.0 menampilkan label satuan CEISA + padanan CIPL lengkap
        $this->assertSame('JOHANA MEGAWATI', $payload['namaTtd']);
        $this->assertSame('MT', $payload['barang'][0]['satuanCipl'] ?? null);
        $this->assertSame('PCS', $payload['barang'][1]['satuanCipl'] ?? null);
        $this->assertSame('PACK', $payload['barang'][2]['satuanCipl'] ?? null);

        $serializedOfficial = \App\Services\Ceisa\CeisaPayloadSerializer::serialize($payload, '20');
        $this->assertSame('TNE', $serializedOfficial['barang'][0]['kodeSatuanBarang']);
        $this->assertArrayNotHasKey('satuanCipl', $serializedOfficial['barang'][0]);

        $this->actingAs($this->admin)
            ->get(route('bc20.edit', $ceisaDoc->id))
            ->assertOk()
            ->assertSee('JOHANA MEGAWATI')
            ->assertSee('TNE - Metric Ton (MT')
            ->assertSee('PCE - Piece (PCS')
            ->assertSee('PK - Package (PACK');
    }

    public function test_pengangkut_vessel_voyage_pol_and_bottom_of_page_invoice_extraction(): void
    {
        $client = Client::create([
            'code' => 'CLI-PGK-01',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076229970448000',
            'address' => 'Jakarta',
            'nib' => '9120001122334',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        // Uji format ekstraksi halaman PDF dengan judul COMMERCIAL INVOICE & PACKING LIST di bagian bawah halaman,
        // serta baris vessel+voyage generik tanpa label dan POL NANSHA,CHINA -> CNCAN.
        $multiPagePdf = $this->buildMultiPagePdf([
            // Page 1: B/L tanpa label "OCEAN VESSEL:" tepat sebelum nama kapal + POL NANSHA,CHINA
            [
                'BILL OF LADING',
                'B/L NO: EGLV147601906067',
                'NANSHA,CHINA',
                'PACIFIC TRADER V.204W NANSHA,CHINA',
                'JAKARTA.INDONESIA JAKARTA.INDONESIA',
                '17,540.000 KGS',
                '1167 PACKAGES',
                'CONSIGNEE: PT KILAHUMA SEMESTA ABADI',
                'SHIPPER: HANGZHOU HILONGWEI TRADING CO., LTD',
                'EGSU0469334/40H/EMCGUD3135/1167 PACKAGES (HI-CUBE)',
                '1 X 40H',
            ],
            // Page 2: COMMERCIAL INVOICE dengan judul di bawah total (seperti urutan objek PDF aktual)
            [
                'INV NO: AC20261107',
                'DATE: NOV.07,2026',
                '1 JOSS PAPER 4823.90.90 317 6.815 PCS 67.127,45 ¥',
                '2 CANDLES 4 HOUR 3406.00.00 5 38 PCE 374,30 ¥',
                '150.980,12 ¥',
                'Description',
                'TOTAL',
                'COMMERCIAL INVOICE',
            ],
            // Page 3: PACKING LIST dengan total tanpa spasi sebelum TOTAL
            [
                '1167 6648 67,020 15328,00 17540,00TOTAL',
                'PACKING LIST',
            ],
        ]);

        $bundleFile = UploadedFile::fake()->createWithContent('01_FINAL_DOC_MULTIPAGE.pdf', $multiPagePdf);

        $res = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'after_action' => 'fill_bc_form',
            'ndbm_kurs' => 2200,
            'bundle_files' => [$bundleFile],
        ]);
        $res->assertRedirect();
        $res->assertSessionMissing('error');

        $ceisaDoc = \App\Models\CeisaDocument::latest('created_at')->firstOrFail();
        $payload = $ceisaDoc->raw_payload;

        // Nama kapal generik, voyage, dan Pelabuhan Muat NANSHA (CNCAN, bukan CNYTN default)
        $this->assertSame('PACIFIC TRADER', $payload['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('V.204W', $payload['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('CNNSH', $payload['header']['kodePelMuat']);
        $this->assertSame('IDTPP', $payload['header']['kodePelTujuan']);
        $this->assertNull($payload['pengangkut'][0]['kodeBendera']);

        // Nilai valuta & total invoice terbaca walau judul COMMERCIAL INVOICE berada di bawah total
        $this->assertSame('CNY', $ceisaDoc->kode_valuta);
        $this->assertEquals(150980.12, (float) $ceisaDoc->total_nilai);
        $this->assertEquals(150980.12, (float) $payload['cif']);

        // Kemasan & berat dari Packing List terbaca tepat
        $this->assertEquals(1167, (int) $payload['kemasan'][0]['jumlahKemasan']);
        $this->assertEquals(17540.0, (float) $payload['bruto']);
        $this->assertEquals(15328.0, (float) $payload['netto']);

        // Pastikan tampilan edit memiliki opsi kosong '-- Pilih Bendera Kapal --' agar tidak fallback ke AE
        $this->actingAs($this->admin)
            ->get(route('bc20.edit', $ceisaDoc->id))
            ->assertOk()
            ->assertSee('-- Pilih Bendera Kapal --')
            ->assertSee('PACIFIC TRADER')
            ->assertSee('V.204W')
            ->assertSee('CNNSH');
    }

    public function test_tab_barang_extracts_invoice_qty_and_multilang_units_accurately(): void
    {
        $service = app(\App\Services\Shipment\DocumentExtractionService::class);

        // 1. Uji pola format harga Invoice dengan simbol mata uang menempel (36,00¥  285,12¥) dan Packing List di bawahnya
        $invoiceWithGluedYen = <<<TXT
BILL OF LADING
B/L NO: EGLV147601906067
OCEAN VESSEL: EVER BEFIT 1219-083A
PORT OF LOADING: NANSHA, CHINA
PORT OF DISCHARGE: JAKARTA, INDONESIA
CONSIGNEE: PT KILAHUMA SEMESTA ABADI
1167 PACKAGES
17,540.000 KGS

COMMERCIAL INVOICE
EXPORTER: HANGZHOU HILONGWEI TRADING CO., LTD
INVOICE NO: AC20261107
DATE: NOV.07,2026
Unit Price Total Amount
1 JOSS PAPER 317 7,920 MT 36,00¥ 285,12¥
2 PARAFFIN OIL 750 4.500 PCS 33,00¥ 148.500,00¥
3 CANDLES 1 DAY 20 960 PACK 19,00¥ 380,00¥
TOTAL 150.980,12 ¥

PACKING LIST
1 JOSS PAPER 317 7,920 MT 44,93 6815,00 7920,00
2 PARAFFIN OIL 750 4500 PCS 17,70 7818,00 8850,00
3 CANDLES 1 DAY 20 960 PACK 0,88 136,00 150,00
TXT;

        $items = $service->detectCargoItems($invoiceWithGluedYen, 'IMPORT_BC20', ['jenis_kemasan' => 'PK'], ['exporter_country' => 'CN']);
        $this->assertCount(3, $items);

        $this->assertSame('JOSS PAPER', $items[0]['uraian_barang']);
        $this->assertEquals(7.92, (float) $items[0]['jumlah_satuan']);
        $this->assertSame('TNE', $items[0]['satuan_barang']);
        $this->assertSame('MT', $items[0]['satuan_cipl']);
        $this->assertEquals(285.12, (float) $items[0]['nilai_fob']);

        $this->assertSame('PARAFFIN OIL', $items[1]['uraian_barang']);
        $this->assertEquals(4500.0, (float) $items[1]['jumlah_satuan']);
        $this->assertSame('PCE', $items[1]['satuan_barang']);
        $this->assertSame('PCS', $items[1]['satuan_cipl']);
        $this->assertEquals(148500.0, (float) $items[1]['nilai_fob']);

        $this->assertSame('CANDLES 1 DAY', $items[2]['uraian_barang']);
        $this->assertEquals(960.0, (float) $items[2]['jumlah_satuan']);
        $this->assertSame('PK', $items[2]['satuan_barang']);
        $this->assertSame('PACK', $items[2]['satuan_cipl']);
        $this->assertEquals(380.0, (float) $items[2]['nilai_fob']);

        // 2. Uji multi-bahasa (Indonesia, Mandarin, Jerman/Inggris) & satuan yang menempel di Qty
        $multiLangInvoice = <<<TXT
COMMERCIAL INVOICE
Unit Price Total Amount
1 KERTAS SEMBAHYANG 100 LEMBAR USD 1.50 USD 150.00
2 LILIN PARAFIN 50件 € 2.00 € 100.00
3 KABEL LISTRIK 250 METER $ 3.00 $ 750.00
4 SEPATU KERJA 120 PASANG $ 10.00 $ 1200.00
5 BAUT BAJA 10 DUS USD 5.00 USD 50.00
TXT;

        $multiItems = $service->detectCargoItems($multiLangInvoice, 'IMPORT_BC20', ['jenis_kemasan' => 'PK'], ['exporter_country' => 'CN']);
        $this->assertCount(5, $multiItems);

        $this->assertEquals(100.0, (float) $multiItems[0]['jumlah_satuan']);
        $this->assertSame('PCE', $multiItems[0]['satuan_barang']);

        $this->assertEquals(50.0, (float) $multiItems[1]['jumlah_satuan']);
        $this->assertSame('PCE', $multiItems[1]['satuan_barang']);

        $this->assertEquals(250.0, (float) $multiItems[2]['jumlah_satuan']);
        $this->assertSame('MTR', $multiItems[2]['satuan_barang']);

        $this->assertEquals(120.0, (float) $multiItems[3]['jumlah_satuan']);
        $this->assertSame('NPR', $multiItems[3]['satuan_barang']);

        $this->assertEquals(10.0, (float) $multiItems[4]['jumlah_satuan']);
        $this->assertSame('CT', $multiItems[4]['satuan_barang']);

        // 3. Klasifikasi file Form E ("FE E26...pdf") wajib masuk ke COO (COO / SKA), bukan ETC atau false-positive pada "FEEDER"
        $feClass = $service->classifyBundleFile('FE E26MADBXWWL38440 - EGLV147601906067.pdf', '');
        $this->assertSame('COO', $feClass['doc_type']);
        $blClass = $service->classifyBundleFile('BL 147601906067.pdf', '');
        $this->assertSame('BL', $blClass['doc_type']);
        $feederClass = $service->classifyBundleFile('FEEDER_BL_12345.pdf', 'BILL OF LADING');
        $this->assertSame('BL', $feederClass['doc_type']);
    }

    public function test_standalone_bl_with_watermark_legal_clauses_and_multilang_labels_populates_pengangkut_and_peti_kemas(): void
    {
        $client = Client::create([
            'code' => 'CLI-BL-OPT-01',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076229970448000',
            'address' => 'Jakarta',
            'nib' => '9120001122334',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        // Simulasi B/L 2 halaman seperti "BL 147601906067.pdf" dengan watermark COPY NON-NEGOTIABLE,
        // klausa hukum "RECEIVED BY THE CARRIER", kata jebakan "POLICY", dan Attachment Page 2.
        $blPdf = UploadedFile::fake()->createWithContent(
            'BL 147601906067.pdf',
            $this->buildMultiPagePdf([
                [
                    'EVERGREEN LINE BILL OF LADING',
                    '(2) Shipper / Exporter HANGZHOU HILONGWEI TRADING CO., LTD',
                    '(3) Consignee PT KILAHUMA SEMESTA ABADI',
                    '(14) Ocean Vessel Voy. No. (15) Port of Loading',
                    'COPY NON-NEGOTIABLE',
                    'EVER BEFIT 1219-083A',
                    'NANSHA,CHINA',
                    'JAKARTA.INDONESIA',
                    'RECEIVED BY THE CARRIER in apparent good order and condition',
                    'POLICY clause applies at port of discharge',
                    'EGSU-0469334/40H/EMCGUD3135/1167 PACKAGES (HI-CUBE)',
                    '1 X 40H',
                    'N/M',
                    '1167 PACKAGES',
                    '17,540.000 KGS',
                    'B/L NO. EGLV147601906067',
                ],
                [
                    'EVERGREEN LINE ATTACHMENT',
                    'M.V. EVER BEFIT 1219-083A B/L NO. EGLV147601906067',
                ],
            ])
        );

        $invPdf = UploadedFile::fake()->createWithContent(
            'INV_AC20261107.pdf',
            $this->buildSimplePdf([
                'COMMERCIAL INVOICE',
                'INVOICE NO: AC20261107',
                'DATE: NOV.07,2026',
                '1 JOSS PAPER 317 7,920 MT 36,00 ¥ 285,12 ¥',
                'TOTAL 285,12 ¥',
            ])
        );

        $fePdf = UploadedFile::fake()->createWithContent('FE E26MADBXWWL38440 - EGLV147601906067.pdf', $this->buildSimplePdf(['FORM E']));

        $res = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'after_action' => 'fill_bc_form',
            'ndbm_kurs' => 2200,
            'bundle_files' => [$blPdf, $fePdf, $invPdf],
        ]);
        $res->assertRedirect();
        $res->assertSessionMissing('error');

        $ceisaDoc = \App\Models\CeisaDocument::latest('created_at')->firstOrFail();
        $payload = $ceisaDoc->raw_payload;

        // Tab Pengangkut wajib terisi akurat dari B/L (tidak boleh kosong atau jatuh ke CNYTN)
        $this->assertSame('EVER BEFIT', $payload['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('1219-083A', $payload['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('CNNSH', $payload['header']['kodePelMuat']);
        $this->assertSame('IDTPP', $payload['header']['kodePelTujuan']);

        // Tab Kemasan & Peti Kemas wajib terisi kontainer EGSU0469334 (bukan TOTAL: 0)
        $this->assertCount(1, $payload['kontainer']);
        $this->assertSame('EGSU0469334', $payload['kontainer'][0]['nomorKontainer']);
        $this->assertSame('40', $payload['kontainer'][0]['kodeUkuranKontainer']);
        $this->assertSame('8', $payload['kontainer'][0]['kodeJenisKontainer']);
        $this->assertEquals(1167, (int) $payload['kemasan'][0]['jumlahKemasan']);
        $this->assertSame('PK', $payload['kemasan'][0]['kodeJenisKemasan']);
        $this->assertSame('N/M', $payload['kemasan'][0]['merkKemasan']);

        $this->actingAs($this->admin)
            ->get(route('bc20.edit', $ceisaDoc->id))
            ->assertOk()
            ->assertSee('EVER BEFIT')
            ->assertSee('1219-083A')
            ->assertSee('CNNSH')
            ->assertSee('EGSU0469334')
            ->assertSee('-- Pilih Pelabuhan Muat --');

        // Multi-bahasa B/L (Indonesia & Mandarin)
        $multiBl = UploadedFile::fake()->createWithContent(
            'KONOSEMEN_MANDARIN.txt',
            "KONOSEMEN\n船名：COSCO SHANGHAI\n航次：2408E\n装运港：SHANGHAI\n目的港：TANJUNG PRIOK\nMARKS & NUMBERS: HILONGWEI-ID\nJUMLAH KEMASAN: 500 CTNS\nCONTAINER NO: CSNU-7654321 40GP"
        );
        $multiRes = app(\App\Services\Shipment\DocumentExtractionService::class)
            ->extractFromDocuments([$multiBl], $client->id, null, false, 'IMPORT');

        $this->assertSame('COSCO SHANGHAI', $multiRes['vessel_name']);
        $this->assertSame('2408E', $multiRes['voyage_number']);
        $this->assertSame('CNSHA', $multiRes['port_of_loading_code']);
        $this->assertSame('IDTPP', $multiRes['port_of_discharge_code']);
        $this->assertSame('CSNU7654321', $multiRes['nomor_kontainer']);
        $this->assertSame(500, $multiRes['total_kemasan']);
        $this->assertSame('CT', $multiRes['jenis_kemasan']);
        $this->assertSame('HILONGWEI-ID', $multiRes['merk_kemasan']);
    }

    /**
     * Buat PDF minimal valid multi-halaman dengan teks Helvetica untuk uji ekstraksi per halaman.
     *
     * @param  array<int, array<int, string>>  $pages
     */
    protected function buildMultiPagePdf(array $pages): string
    {
        $objects = [];
        $pageObjectIds = [];

        // Object 1: Catalog, Object 2: Pages, Object 3: Font Helvetica
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $nextId = 4;
        foreach ($pages as $lines) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $pageObjectIds[] = $pageId;

            $content = "BT\n/F1 10 Tf\n50 750 Td\n";
            foreach ($lines as $idx => $line) {
                $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
                if ($idx > 0) {
                    $content .= "0 -14 Td\n";
                }
                $content .= "({$escaped}) Tj\n";
            }
            $content .= 'ET';

            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$contentId} 0 R /Resources << /Font << /F1 3 0 R >> >> >>";
            $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n{$content}\nendstream";
        }

        $kids = implode(' ', array_map(fn (int $id) => "{$id} 0 R", $pageObjectIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($pageObjectIds) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($objects as $num => $body) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    /**
     * Buat PDF minimal valid 1-halaman dengan teks Helvetica yang dapat diekstrak Smalot\PdfParser.
     *
     * @param  array<int, string>  $lines
     */
    protected function buildSimplePdf(array $lines): string
    {
        $content = "BT\n/F1 10 Tf\n50 750 Td\n";
        foreach ($lines as $idx => $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            if ($idx > 0) {
                $content .= "0 -14 Td\n";
            }
            $content .= "({$escaped}) Tj\n";
        }
        $content .= "ET\n";

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 4 0 R >> >> /MediaBox [0 0 612 792] /Contents 5 0 R >>\nendobj\n",
            "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
            "5 0 obj\n<< /Length " . strlen($content) . " >>\nstream\n{$content}endstream\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }

    public function test_secured_encrypted_pdf_pure_php_rc4_and_bl_fe_inv_pl_pib_peb_multicountry(): void
    {
        $client = Client::create([
            'code' => 'CLI-SEC-01',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076229970448000',
            'address' => 'Jakarta',
            'nib' => '9120001122334',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        // 1. Verifikasi dekripsi Pure-PHP RC4 pada PDF berstatus Secured (/Encrypt) tanpa bergantung pdftotext (termasuk byte WinAnsi non-UTF-8 seperti 0x92 / 0xB3)
        $service = app(\App\Services\Shipment\DocumentExtractionService::class);
        $sampleBlStream = "BT\n/F1 10 Tf\n50 750 Td\n(BILL OF LADING) Tj\n0 -14 Td\n(B/L NO. EGLV147601906067) Tj\n0 -14 Td\n(OCEAN VESSEL: EVER BEFIT 1219-083A) Tj\n0 -14 Td\n(FLAG: SINGAPORE) Tj\n0 -14 Td\n(PORT OF LOADING: NANSHA, CHINA) Tj\n0 -14 Td\n(PORT OF DISCHARGE: JAKARTA, INDONESIA) Tj\n0 -14 Td\n(SHIPPER\x92S LOAD & COUNT M\xB3) Tj\n0 -14 Td\n(EGSU0469334/40H/1167 PACKAGES) Tj\n0 -14 Td\n(GROSS WEIGHT: 17,540.000 KGS) Tj\nET\n";
        $rc4Pdf = $this->buildRc4EncryptedPdf($sampleBlStream);
        $decryptMethod = new \ReflectionMethod($service, 'extractTextFromEncryptedPdfPurePhp');
        $decryptMethod->setAccessible(true);
        $decryptedText = $decryptMethod->invoke($service, $rc4Pdf);

        $sufficientMethod = new \ReflectionMethod($service, 'isExtractedTextSufficient');
        $sufficientMethod->setAccessible(true);
        $this->assertTrue(mb_check_encoding($decryptedText, 'UTF-8'));
        $this->assertTrue($sufficientMethod->invoke($service, $decryptedText));
        $this->assertStringContainsString('EVER BEFIT 1219-083A', $decryptedText);
        $this->assertStringContainsString('EGSU0469334', $decryptedText);

        // 2. Uji lengkap bundle PIB (BC 2.0): Secured/RC4-like B/L + Invoice + PL + Form E (FE) lintas dokumen
        $blFile = UploadedFile::fake()->createWithContent('BL_147601906067.txt', implode("\n", [
            'BILL OF LADING',
            'SHIPPER / EXPORTER: HANGZHOU HILONGWEI TRADING CO., LTD',
            'CONSIGNEE: PT KILAHUMA SEMESTA ABADI',
            'TAX ID : 0076 2299 7044 8000',
            '(5) Document No.',
            '147601906067',
            '(14) Ocean Vessel/Voy. No.',
            'EVER BEFIT 1219-083A',
            'FLAG OF VESSEL: SINGAPORE',
            '(15) Port of Loading',
            'NANSHA,CHINA',
            '(16) Port of Discharge: JAKARTA, INDONESIA',
            'EGSU0469334/40H/EMCGUD3135/1167 PACKAGES (HI-CUBE)',
            '1 X 40H',
            'N/M',
            '17,540.000 KGS',
            'B/L NO. EGLV147601906067',
        ]));
        $invFile = UploadedFile::fake()->createWithContent('CI_AC20261107.txt', implode("\n", [
            'HANGZHOU HILONGWEI TRADING CO., LTD',
            'COMMERCIAL INVOICE',
            'INVOICE NO : AC20261107',
            'DATE : NOV. 07, 2026',
            'CONSIGNEE : PT KILAHUMA SEMESTA ABADI',
            'No. Description PACKAGES QTY Unit Price Total Amount',
            '1 JOSS PAPER 317 7,920 MT 36,00¥ 285,12¥',
            '2 PARAFFIN OIL 750 4.500 PCS 33,00¥ 148.500,00¥',
            '3 CANDLES 1 DAY 20 960 PACK 19,00¥ 380,00¥',
            '4 ACRYLIC LOTUS STAND 10 100 PACK 12,00¥ 1.200,00¥',
            'TOTAL 150.365,12¥',
        ]));
        $plFile = UploadedFile::fake()->createWithContent('PL_AC20261107.txt', implode("\n", [
            'PACKING LIST',
            '1 JOSS PAPER 317 7,920 MT 44,93 6815,00 7920,00',
            '2 PARAFFIN OIL 750 4500 PCS 17,70 7818,00 8850,00',
            '3 CANDLES 1 DAY 20 960 PACK 0,88 136,00 150,00',
            '4 ACRYLIC LOTUS STAND 10 100 PACK 1,20 120,00 135,00',
            'TOTAL 1097 12460 64,710 14889,00 17055,00',
        ]));
        $feFile = UploadedFile::fake()->createWithContent('FE_E26MADBXWWL38440.txt', implode("\n", [
            'ASEAN-CHINA FREE TRADE AREA PREFERENTIAL TARIFF CERTIFICATE OF ORIGIN FORM E',
            'Reference No. E26MADBXWWL38440',
            'Issued in CHINA',
            'NOV. 30, 2026',
            '7. Description of products',
            'PACKAGES OF JOSS PAPER',
            'HS CODE: 4821. 90',
            'PACKAGES OF PARAFFIN OIL',
            'HS CODE: 2710. 19',
            'PACKAGES OF CANDLES 1 DAY',
            'HS CODE: 3406. OO',
            'PACKAGES OF ACRYLIC LOTUS STAND',
            'HS CODE: 3926. 40',
        ]));

        $res = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'after_action' => 'fill_bc_form',
            'ndbm_kurs' => 2200,
            'bundle_files' => [$blFile, $invFile, $plFile, $feFile],
        ]);
        $res->assertRedirect();
        $res->assertSessionMissing('error');

        $bc20 = \App\Models\CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $p20 = $bc20->raw_payload;

        $this->assertSame('EVER BEFIT', $p20['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('1219-083A', $p20['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('SG', $p20['pengangkut'][0]['kodeBendera']);
        $this->assertSame('CNNSH', $p20['header']['kodePelMuat']);
        $this->assertSame('IDTPP', $p20['header']['kodePelTujuan']);
        $this->assertSame('EGSU0469334', $p20['kontainer'][0]['nomorKontainer']);

        $dokCodes20 = collect($p20['dokumen'])->keyBy('kodeDokumen');
        $this->assertTrue($dokCodes20->has('861'));
        $this->assertSame('E26MADBXWWL38440', $dokCodes20->get('861')['nomorDokumen']);

        $this->assertContains($p20['barang'][0]['posTarif'], ['44219170', '48219000', '48219090']);
        $this->assertContains($p20['barang'][1]['posTarif'], ['27122000', '27101900', '27101990']);
        $this->assertSame('34060000', $p20['barang'][2]['posTarif']);
        $this->assertSame('39264000', $p20['barang'][3]['posTarif']);

        // 3. Uji Ekspor (PEB BC 3.0) multi-bahasa (Jepang/Indonesia/Inggris) dengan BL + INV + SKA/COO + PL
        $exportBl = UploadedFile::fake()->createWithContent('EXP_BL_ONEY009911.txt', implode("\n", [
            'BILL OF LADING',
            'SHIPPER / EKSPORTIR: PT KILAHUMA SEMESTA ABADI',
            'TAX ID: 0076 2299 7044 8000',
            'CONSIGNEE: TOKYO TRADING CO., LTD',
            'TOKYO, JAPAN',
            'B/L NO: ONEYJKT009911',
            'OCEAN VESSEL: ONE HARMONY V.081E',
            'FLAG: JAPAN',
            'PELABUHAN MUAT: TANJUNG PRIOK, INDONESIA',
            'PORT OF DISCHARGE: TOKYO, JAPAN',
            'ONEY1234567 / 20GP',
            'TOTAL PACKAGES: 500 CARTONS',
            'MARKS & NOS: PTK-TYO',
            'GROSS WEIGHT: 8,500.00 KGS',
            'NET WEIGHT: 8,000.00 KGS',
        ]));
        $exportInv = UploadedFile::fake()->createWithContent('EXP_INV_JKT01.txt', implode("\n", [
            'COMMERCIAL INVOICE',
            'INVOICE NO: EXP-JKT-2026-01',
            'DATE: 2026-11-29',
            'CONSIGNEE: TOKYO TRADING CO., LTD',
            'No. Description Qty Satuan Unit Price Total',
            '1 AROMATIC CANDLES 500 CTN USD 10.00 5000.00',
            'FOB TOTAL USD 5,000.00',
        ]));
        $exportCoo = UploadedFile::fake()->createWithContent('IJEPA_COO_0099.txt', implode("\n", [
            'INDONESIA-JAPAN ECONOMIC PARTNERSHIP AGREEMENT (IJEPA) CERTIFICATE OF ORIGIN',
            'Reference No. ID-IJEPA-2026-0099',
            'HS CODE: 3406.00',
            'AROMATIC CANDLES',
        ]));

        $resExp = $this->actingAs($this->admin)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'EXPORT',
            'after_action' => 'fill_bc_form',
            'bundle_files' => [$exportBl, $exportInv, $exportCoo],
        ]);
        $resExp->assertRedirect();
        $resExp->assertSessionMissing('error');

        $bc30 = \App\Models\CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $p30 = $bc30->raw_payload;

        $this->assertSame('ONE HARMONY', $p30['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('V.081E', $p30['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('JP', $p30['pengangkut'][0]['kodeBendera']);
        $this->assertSame('IDTPP', $p30['kodePelMuat']);
        $this->assertSame('JPTYO', $p30['kodePelTujuan']);
        $this->assertSame('ONEY1234567', $p30['kontainer'][0]['nomorKontainer']);
        $this->assertSame('PTK-TYO', $p30['kemasan'][0]['merkKemasan']);
        $dokCodes30 = collect($p30['dokumen'])->keyBy('kodeDokumen');
        $this->assertTrue($dokCodes30->has('861'));
        $this->assertSame('ID-IJEPA-2026-0099', $dokCodes30->get('861')['nomorDokumen']);

        // 4. Uji file fisik BL 147601906067.pdf & EGLV147601906067.zip bila tersedia di workspace pengujian lokal
        $realBlPath = 'd:/Downloads/BL 147601906067.pdf';
        if (is_file($realBlPath)) {
            $realExtracted = $service->extractFromDocuments([$realBlPath], $client->id, null, false, 'IMPORT');
            $this->assertSame('EVER BEFIT', $realExtracted['vessel_name']);
            $this->assertSame('1219-083A', $realExtracted['voyage_number']);
            $this->assertSame('CNNSH', $realExtracted['port_of_loading_code']);
            $this->assertSame('IDTPP', $realExtracted['port_of_discharge_code']);
            $this->assertSame('EGSU0469334', $realExtracted['nomor_kontainer']);
            $this->assertSame(1, (int) $realExtracted['total_kontainer']);
            $this->assertSame(1167, (int) $realExtracted['total_kemasan']);
            $this->assertEquals(17540.0, (float) $realExtracted['total_bruto']);

            // Uji pula parser Pure-PHP RC4 secara langsung (simulasi host tanpa pdftotext) agar paren bertingkat seperti (HI-CUBE) tidak memotong teks kemasan/bruto
            $rawBlBytes = (string) file_get_contents($realBlPath);
            $purePhpText = $decryptMethod->invoke($service, $rawBlBytes);
            $this->assertStringContainsString('1167 PACKAGES', $purePhpText);
            $this->assertStringContainsString('17,540.000 KGS', $purePhpText);
        }
    }

    public function test_wizard_document_upload_and_resync_persist_to_db_for_bc20_and_bc30(): void
    {
        $client = Client::create([
            'code' => 'CLI-WIZ-PERSIST',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076229970448001',
            'address' => 'Jakarta',
            'nib' => '9120001122335',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        // 1. Uji Wizard BC 2.0 (PIB): Upload B/L berenkripsi RC4 via bc20.upload-document -> otomatis ekstrak & persist ke DB
        $shipment20 = \App\Models\Shipment::create([
            'project_no' => 'SHP-WIZ-20',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'PENDING-BL-20',
            'status_tahap' => 'DRAFT_REVIEW',
            'status_do' => 'PENDING_REQUEST',
            'pelabuhan_muat' => 'CNYTN',
            'pelabuhan_bongkar' => 'IDTPP',
        ]);
        $bc20 = \App\Models\CeisaDocument::create([
            'shipment_id' => $shipment20->id,
            'jenis_dokumen' => '20',
            'nomor_aju' => '000020-001122-20261203-000101',
            'status' => 'DRAFT',
            'kode_kantor' => '040300',
            'raw_payload' => [
                'kodePelMuat' => 'CNYTN',
                'kodePelTujuan' => 'IDTPP',
                'pengangkut' => [['seriPengangkut' => 1, 'kodeCaraAngkut' => '1', 'namaPengangkut' => '', 'nomorPengangkut' => '', 'kodeBendera' => '']],
                'kontainer' => [],
                'kemasan' => [['seriKemasan' => 1, 'kodeJenisKemasan' => 'PK', 'jumlahKemasan' => 0, 'merkKemasan' => '-']],
                'dokumen' => [['seriDokumen' => 1, 'kodeDokumen' => '705', 'nomorDokumen' => '-', 'tanggalDokumen' => '2026-12-01']],
            ],
        ]);

        $rc4Bl1 = $this->buildRc4EncryptedPdf(
            "BT\n/F1 10 Tf\n50 750 Td\n(BILL OF LADING) Tj\n0 -14 Td\n"
            . "(B/L NO. EGLV147601906067) Tj\n0 -14 Td\n"
            . "(EVER BEFIT 1219-083A) Tj\n0 -14 Td\n"
            . "(NANSHA, CHINA) Tj\n0 -14 Td\n"
            . "(JAKARTA, INDONESIA) Tj\n0 -14 Td\n"
            . "(EGSU0469334/40H/EMCGUD3135/1167 PACKAGES (HI-CUBE)) Tj\n0 -14 Td\n"
            . "(N/M) Tj\n0 -14 Td\n"
            . "(17,540.000 KGS) Tj\nET\n"
        );
        $blUpload1 = UploadedFile::fake()->createWithContent('BL_147601906067.pdf', $rc4Bl1);

        $up20 = $this->actingAs($this->admin)->postJson(route('bc20.upload-document', $bc20->id), [
            'file' => $blUpload1,
            'purpose' => 'dokumen',
            'kode_dokumen' => '705',
        ]);
        $up20->assertOk()->assertJson(['success' => true]);
        $this->assertSame('EVER BEFIT', $up20->json('sync_data.pengangkut.nama_sarana_pengangkut'));
        $this->assertSame('1219-083A', $up20->json('sync_data.pengangkut.nomor_voyage'));
        $this->assertSame('CNNSH', $up20->json('sync_data.pengangkut.pelabuhan_muat'));
        $this->assertSame('EGSU0469334', $up20->json('sync_data.kontainer.nomor_kontainer'));
        $this->assertSame(1167, (int) $up20->json('sync_data.kemasan.total_kemasan'));

        // Pastikan perubahan sudah tersimpan di DB & tidak hilang saat reload halaman bc20.edit
        $bc20->refresh();
        $p20 = $bc20->raw_payload;
        $this->assertSame('EVER BEFIT', $p20['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('1219-083A', $p20['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('CNNSH', $p20['kodePelMuat']);
        $this->assertSame('EGSU0469334', $p20['kontainer'][0]['nomorKontainer']);
        $this->assertSame(1167, (int) $p20['kemasan'][0]['jumlahKemasan']);

        $this->actingAs($this->admin)
            ->get(route('bc20.edit', $bc20->id))
            ->assertOk()
            ->assertSee('EVER BEFIT')
            ->assertSee('EGSU0469334')
            ->assertSee('CNNSH');

        // 2. Upload B/L revisi ke slot 705 (B/L lama otomatis is_current=false) -> resync harus baca B/L revisi, bukan data B/L lama
        $rc4Bl2 = $this->buildRc4EncryptedPdf(
            "BT\n/F1 10 Tf\n50 750 Td\n(BILL OF LADING) Tj\n0 -14 Td\n"
            . "(B/L NO. MSKU99887766) Tj\n0 -14 Td\n"
            . "(OCEAN VESSEL: OCEAN STAR V.909N) Tj\n0 -14 Td\n"
            . "(PORT OF LOADING: SHANGHAI, CHINA) Tj\n0 -14 Td\n"
            . "(PORT OF DISCHARGE: JAKARTA, INDONESIA) Tj\n0 -14 Td\n"
            . "(MSKU1234567/40GP/850 CARTONS) Tj\n0 -14 Td\n"
            . "(GROSS WEIGHT: 12,400.00 KGS) Tj\nET\n"
        );
        $blUpload2 = UploadedFile::fake()->createWithContent('BL_REVISED.pdf', $rc4Bl2);
        $this->actingAs($this->admin)->postJson(route('bc20.upload-document', $bc20->id), [
            'file' => $blUpload2,
            'purpose' => 'dokumen',
            'kode_dokumen' => '705',
        ])->assertOk();

        $resync20 = $this->actingAs($this->admin)->postJson(route('bc20.resync-extraction', $bc20->id), [
            'use_ai' => 0,
        ]);
        $resync20->assertOk()->assertJson(['success' => true, 'files_count' => 1]);
        $bc20->refresh();
        $this->assertSame('OCEAN STAR', $bc20->raw_payload['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('V.909N', $bc20->raw_payload['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('CNSHA', $bc20->raw_payload['kodePelMuat']);
        $this->assertSame('MSKU1234567', $bc20->raw_payload['kontainer'][0]['nomorKontainer']);

        // 3. Uji Wizard BC 3.0 (PEB): Upload B/L via bc30.upload-document + resync -> otomatis persist ke DB
        $shipment30 = \App\Models\Shipment::create([
            'project_no' => 'SHP-WIZ-30',
            'client_id' => $client->id,
            'jenis_layanan' => 'EXPORT_BC30',
            'nomor_bl_awb' => 'PENDING-BL-30',
            'status_tahap' => 'DRAFT_REVIEW',
            'status_do' => 'PENDING_REQUEST',
            'pelabuhan_muat' => 'IDTPP',
        ]);
        $bc30 = \App\Models\CeisaDocument::create([
            'shipment_id' => $shipment30->id,
            'jenis_dokumen' => '30',
            'nomor_aju' => '000030-001122-20261203-000202',
            'status' => 'DRAFT',
            'kode_kantor' => '040300',
            'raw_payload' => [
                'kodePelMuat' => 'IDTPP',
                'pengangkut' => [['seriPengangkut' => 1, 'kodeCaraAngkut' => '1', 'namaPengangkut' => '', 'nomorPengangkut' => '', 'kodeBendera' => '']],
                'kontainer' => [],
                'kemasan' => [['seriKemasan' => 1, 'kodeJenisKemasan' => 'PK', 'jumlahKemasan' => 0, 'merkKemasan' => '-']],
                'dokumen' => [],
            ],
        ]);

        $expBlPdf = $this->buildRc4EncryptedPdf(
            "BT\n/F1 10 Tf\n50 750 Td\n(BILL OF LADING) Tj\n0 -14 Td\n"
            . "(B/L NO. ONEYJKT556677) Tj\n0 -14 Td\n"
            . "(OCEAN VESSEL: ONE HARMONY V.081E) Tj\n0 -14 Td\n"
            . "(FLAG: JAPAN) Tj\n0 -14 Td\n"
            . "(PORT OF LOADING: TANJUNG PRIOK, INDONESIA) Tj\n0 -14 Td\n"
            . "(PORT OF DISCHARGE: TOKYO, JAPAN) Tj\n0 -14 Td\n"
            . "(ONEY7654321/40H/500 CARTONS) Tj\n0 -14 Td\n"
            . "(GROSS WEIGHT: 9,800.00 KGS) Tj\nET\n"
        );
        $up30 = $this->actingAs($this->admin)->postJson(route('bc30.upload-document', $bc30->id), [
            'file' => UploadedFile::fake()->createWithContent('EXP_BL_556677.pdf', $expBlPdf),
            'purpose' => 'dokumen',
            'kode_dokumen' => '705',
        ]);
        $up30->assertOk()->assertJson(['success' => true]);

        $bc30->refresh();
        $p30 = $bc30->raw_payload;
        $this->assertSame('ONE HARMONY', $p30['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('V.081E', $p30['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('JP', $p30['pengangkut'][0]['kodeBendera']);
        $this->assertSame('JPTYO', $p30['kodePelTujuan']);
        $this->assertSame('ONEY7654321', $p30['kontainer'][0]['nomorKontainer']);

        $this->actingAs($this->admin)
            ->get(route('bc30.edit', $bc30->id))
            ->assertOk()
            ->assertSee('ONE HARMONY')
            ->assertSee('ONEY7654321');
    }

    public function test_form_e_coo_reference_number_and_box12_certification_date_extraction(): void
    {
        $service = app(\App\Services\Shipment\DocumentExtractionService::class);

        // 1. Teks Form E dengan Box 3 Departure date (NOV. 28, 2026) dan Box 12 Certification dengan noise stempel OCR (YO_V. 302 2026)
        $noisyStampText = <<<TXT
Reference No. E26MADBXWWL38440
ASEAN-CHINA FREE TRADE AREA PREFERENTIAL TARIFF
FORM E
3. Means of transport and route
Departure date NOV. 28, 2026
EVER BEFIT 1219-083A
10. Number, date of Invoices
AC20261107
NOV. 07, 2026
11. Declaration by the exporter
Hangzhou, China, 30, 2026
12. Certification
It is hereby certified, on the basis of control carried out, that the declaration by the exporter is correct.
2629001706528
China, YO_V. 302 2026
Place and date, signature and stamp of certifying authority
TXT;

        $meta = $service->extractCooMetadata($noisyStampText, ['FE E26MADBXWWL38440 - EGLV147601906067.pdf']);
        $this->assertSame('E26MADBXWWL38440', $meta['coo_number']);
        $this->assertSame('2026-11-30', $meta['coo_date']);

        // 2. Pastikan deskriptor path UUID tetap membaca Reference No. asli dari nama file meski teks PDF kosong (simulasi Linux tanpa Tesseract)
        $tmpUuidPdf = tempnam(sys_get_temp_dir(), 'uuid_fe_') . '.pdf';
        file_put_contents($tmpUuidPdf, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF");
        try {
            $res = $service->extractFromDocuments([
                ['path' => $tmpUuidPdf, 'name' => 'FE E26MADBXWWL38440 - EGLV147601906067.pdf', 'doc_type' => 'COO_FORME'],
            ], null, null, false, 'IMPORT');

            $this->assertSame('E26MADBXWWL38440', $res['coo_number']);
            $this->assertNull($res['coo_date']);
        } finally {
            @unlink($tmpUuidPdf);
        }
    }

    public function test_hs_classification_price_verified_qty_and_resync_overwrites_existing_barang(): void
    {
        // 1. Pastikan klasifikasi BTKI tidak lagi terjebak 4421.99.95 ("joss sticks") / 2712.90.10 ("paraffin wax")
        \App\Models\HsCode::updateOrCreate(['code' => '4421.99.95'], [
            'description' => 'Sticks of a kind used for making joss sticks',
            'duty_bm' => 0, 'duty_ppn' => 11, 'duty_pph' => 2.5, 'satuan' => 'KGM', 'is_active' => true,
        ]);
        \App\Models\HsCode::updateOrCreate(['code' => '4823.90.92'], [
            'description' => 'Joss paper',
            'duty_bm' => 0, 'duty_ppn' => 11, 'duty_pph' => 7.5, 'satuan' => 'KGM', 'is_active' => true,
        ]);
        \App\Models\HsCode::updateOrCreate(['code' => '2712.20.00'], [
            'description' => 'Malam parafin mengandung minyak kurang dari 0,75 % menurut beratnya (Paraffin wax containing by weight less than 0.75 % of oil)',
            'duty_bm' => 0, 'duty_ppn' => 11, 'duty_pph' => 2.5, 'satuan' => 'KGM', 'is_active' => true,
        ]);
        \App\Models\HsCode::updateOrCreate(['code' => '2712.90.10'], [
            'description' => 'Paraffin wax',
            'duty_bm' => 0, 'duty_ppn' => 11, 'duty_pph' => 2.5, 'satuan' => 'KGM', 'is_active' => true,
        ]);
        \App\Models\HsCode::updateOrCreate(['code' => '2710.19.90'], [
            'description' => 'Mineral oil / Paraffin oil other',
            'duty_bm' => 0, 'duty_ppn' => 11, 'duty_pph' => 2.5, 'satuan' => 'LTR', 'is_active' => true,
        ]);

        $hsService = app(\App\Services\Ceisa\CeisaHsCodeService::class);
        $jossCls = $hsService->classifyCommodity('JOSS PAPER', 'IMPORT_BC20');
        $oilCls = $hsService->classifyCommodity('PARAFFIN OIL', 'IMPORT_BC20');
        $this->assertSame('4823.90.92', $jossCls['code']);
        $this->assertSame('2710.19.90', $oilCls['code']);

        // 1b. Uji resolusi dinamis Pos 6-digit dari Form E / COO ("2710.19") ke subpos 8-digit BTKI di database tanpa hardcode
        $resolvedPrefix = $hsService->getTariffAndLartas('271019');
        $this->assertTrue($resolvedPrefix['success']);
        $this->assertSame('2710.19.90', $resolvedPrefix['code']);

        // 2. Uji verifikasi silang Unit Price x Qty = Total Amount untuk format US ("1,500" -> 1500), EU ribuan ("4.500" -> 4500), & EU desimal ("7,920" -> 7.92)
        $extService = app(\App\Services\Shipment\DocumentExtractionService::class);
        $usInvoiceText = <<<TXT
COMMERCIAL INVOICE
Unit Price Total Amount
1 WIDGET ALPHA 10 1,500 PCS $ 2.00 $ 3,000.00
2 JOSS PAPER 317 7,920 MT ¥ 36,00 ¥ 285,12
3 PARAFFIN OIL 750 4.500 PCS ¥ 33,00 ¥ 148.500,00
TXT;
        $parsedItems = $extService->detectCargoItems($usInvoiceText, 'IMPORT_BC20', ['jenis_kemasan' => 'PK'], ['exporter_country' => 'CN']);
        $this->assertCount(3, $parsedItems);
        $this->assertEquals(1500.0, (float) $parsedItems[0]['jumlah_satuan']);
        $this->assertSame('PCE', $parsedItems[0]['satuan_barang']);
        $this->assertEquals(7.92, (float) $parsedItems[1]['jumlah_satuan']);
        $this->assertSame('TNE', $parsedItems[1]['satuan_barang']);
        $this->assertEquals(4500.0, (float) $parsedItems[2]['jumlah_satuan']);
        $this->assertSame('PCE', $parsedItems[2]['satuan_barang']);
        $this->assertSame('PCS', $parsedItems[2]['satuan_cipl']);

        // 3. Pastikan Re-Sync Ekstraksi menimpa item lama di payload['barang'] & shipment->items()
        $client = Client::create([
            'code' => 'CLI-RSY-01',
            'name' => 'PT KILAHUMA SEMESTA ABADI',
            'npwp' => '0076229970448000',
            'address' => 'Depok',
            'is_active' => true,
        ]);
        $shipment = \App\Models\Shipment::create([
            'project_no' => 'SHP-RSY-001',
            'nomor_bl_awb' => 'EGLV147601906067',
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DRAFT',
            'kode_valuta' => 'CNY',
            'ndbm_kurs' => 2200,
        ]);
        $ceisaDoc = \App\Models\CeisaDocument::create([
            'nomor_aju' => '04032001234520261204009999',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'shipment_id' => $shipment->id,
            'total_barang' => 1,
            'raw_payload' => [
                'kodeDokumen' => '20',
                'barang' => [[
                    'seriBarang' => 1,
                    'posTarif' => '44219995',
                    'uraian' => 'OLD WRONG ITEM',
                    'fob' => 100,
                ]],
            ],
        ]);
        $shipment->update(['ceisa_document_id' => $ceisaDoc->id]);

        $ciPdf = $this->buildMultiPagePdf([[
            'COMMERCIAL INVOICE',
            'INVOICE NO: AC20261107',
            'DATE: NOV.07,2026',
            'EXPORTER: HANGZHOU HILONGWEI TRADING CO., LTD',
            'CONSIGNEE: PT KILAHUMA SEMESTA ABADI',
            'Unit Price Total Amount',
            '1 JOSS PAPER 317 7,920 MT 36,00¥ 285,12¥',
            '2 PARAFFIN OIL 750 4.500 PCS 33,00¥ 148.500,00¥',
            'TOTAL 150.980,12 ¥',
        ]]);
        $stored = UploadedFile::fake()->createWithContent('CI_AC20261107.pdf', $ciPdf)
            ->storeAs('shipment_docs/' . $shipment->id, 'ci.pdf', 'private');
        $shipment->documents()->create([
            'jenis_dokumen' => 'INVOICE',
            'nama_file' => 'CI_AC20261107.pdf',
            'file_path' => $stored,
            'is_current' => true,
            'status' => 'UPLOADED',
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('bc20.resync-extraction', $ceisaDoc->id), ['use_ai' => false])
            ->assertOk()
            ->assertJsonPath('success', true);

        $freshPayload = $ceisaDoc->fresh()->raw_payload;
        $this->assertCount(2, $freshPayload['barang']);
        $this->assertSame('JOSS PAPER', $freshPayload['barang'][0]['uraian']);
        $this->assertSame('48239092', $freshPayload['barang'][0]['posTarif']);
        $this->assertSame('27101990', $freshPayload['barang'][1]['posTarif']);
        $this->assertSame(2, $shipment->items()->count());
    }

    public function test_pl_217_fe_date_ocr_nansha_cnnsh_tps_dropdown_and_hs_search(): void
    {
        $service = app(\App\Services\Shipment\DocumentExtractionService::class);

        $plStream = $this->buildSimplePdf([
            'PACKING LIST',
            'HANGZHOU HILONGWEI TRADING CO., LTD',
            'INVOICE NO : AC20261107',
            'DATE : NOV. 07, 2026',
            '1 JOSS PAPER 317 PK 6815.00 KGS 7500.00 KGS',
            'TOTAL 317 6815.00 7500.00',
        ]);
        $feStream = $this->buildSimplePdf([
            'ASEAN-CHINA FREE TRADE AREA PREFERENTIAL TARIFF CERTIFICATE OF ORIGIN',
            'FORM E Reference No. E263300604540033',
            '3. Means of transport and route',
            'Departure date: NOV. 28, 2026',
            '11. Declaration by the exporter',
            'NOV. 30, 2026',
            '12. Certification',
            'It is hereby certified, on the basis of control carried out, that the declaration by the exporter is correct.',
            'China, YO_V. 302 2026 Place and date, signature and stamp of certifying authority',
        ]);
        $blStream = $this->buildSimplePdf([
            'BILL OF LADING',
            'B/L NO. EGLV147601906067',
            'OCEAN VESSEL: EVER BEFIT (SG) 1219-083A',
            'PORT OF LOADING: NANSHA, CHINA',
            'PORT OF DISCHARGE: TANJUNG PRIOK, INDONESIA',
        ]);

        $plFile = sys_get_temp_dir() . '/PL AC20261107.pdf';
        $feFile = sys_get_temp_dir() . '/FE E263300604540033.pdf';
        $blFile = sys_get_temp_dir() . '/BL 147601906067.pdf';
        file_put_contents($plFile, $plStream);
        file_put_contents($feFile, $feStream);
        file_put_contents($blFile, $blStream);

        try {
            $extracted = $service->extractFromDocuments([$plFile, $feFile, $blFile], null, null, false, 'IMPORT');
        } finally {
            @unlink($plFile);
            @unlink($feFile);
            @unlink($blFile);
        }

        $this->assertSame('AC20261107', $extracted['packing_list_number']);
        $this->assertSame('2026-11-07', $extracted['packing_list_date']);
        $this->assertSame('2026-11-30', $extracted['coo_date']);
        $this->assertSame('E263300604540033', $extracted['coo_number']);
        $this->assertSame('CNNSH', $extracted['port_of_loading_code']);
        $this->assertSame('SG', $extracted['bendera_kapal']);

        $tpsOptions = \App\Models\CeisaReference::tpsOptions();
        $this->assertArrayHasKey('JICT', $tpsOptions);
        $this->assertArrayHasKey('NPCT1', $tpsOptions);
        $this->assertArrayHasKey('TPS1', $tpsOptions);

        \App\Models\HsCode::updateOrCreate(['code' => '4823.90.92'], [
            'description' => 'Joss paper',
            'duty_bm' => 0, 'duty_ppn' => 11, 'duty_pph' => 7.5, 'satuan' => 'KGM', 'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->getJson(route('ceisa.hs-search', ['q' => '48239092']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.clean_code', '48239092');

        $browseRes = $this->actingAs($this->admin)
            ->getJson(route('ceisa.hs-search', ['browse' => 1]))
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertGreaterThanOrEqual(1, (int) $browseRes->json('count'));
    }

    public function test_auto_adds_missing_ports_and_all_references_extracted_from_pdf(): void
    {
        // Pastikan belum ada di CeisaReference sebelum ekstraksi PDF
        $this->assertNull(\App\Models\CeisaReference::where('category', 'pelabuhan')->where('code', 'CNQNZ')->first());
        $this->assertNull(\App\Models\CeisaReference::where('category', 'pelabuhan')->where('code', 'IDCGD')->first());
        $this->assertNull(\App\Models\CeisaReference::where('category', 'valuta')->where('code', 'PLN')->first());
        $this->assertNull(\App\Models\CeisaReference::where('category', 'incoterm')->where('code', 'DPU')->first());

        $blStream = $this->buildSimplePdf([
            'BILL OF LADING',
            'B/L NO. HLCU99887766',
            'SHIPPER: WARSAW POLYMER SP. Z O.O.',
            'PORT OF LOADING: QINZHOU, CHINA',
            'PORT OF DISCHARGE: CIGADING, INDONESIA',
            'OCEAN VESSEL: MV VISTULA VANGUARD (PL) V.901N',
            'FLAG: PL',
            '120 SACKS 4500.00 KGS',
        ]);
        $invStream = $this->buildSimplePdf([
            'COMMERCIAL INVOICE',
            'WARSAW POLYMER SP. Z O.O.',
            'HO CHI MINH, VIETNAM',
            'INVOICE NO : WAW-2026-88',
            'DATE : 2026-11-18',
            'CURRENCY: PLN',
            'INCOTERM: DPU',
            'Unit Price Total Amount',
            '1 PLASTIC RESIN GRADE A 120 500 DZN PLN 100.00 PLN 50000.00',
        ]);

        $blFile = sys_get_temp_dir() . '/BL_CUSTOM_PORT.pdf';
        $invFile = sys_get_temp_dir() . '/INV_CUSTOM_REF.pdf';
        file_put_contents($blFile, $blStream);
        file_put_contents($invFile, $invStream);

        $service = app(\App\Services\Shipment\DocumentExtractionService::class);
        try {
            $extracted = $service->extractFromDocuments([$blFile, $invFile], null, null, false, 'IMPORT');
        } finally {
            @unlink($blFile);
            @unlink($invFile);
        }

        // Pelabuhan muat & bongkar baru otomatis masuk ke CeisaReference dan langsung terbaca kode + namanya
        $this->assertSame('CNQNZ', $extracted['port_of_loading_code']);
        $this->assertSame('IDCGD', $extracted['port_of_discharge_code']);
        $this->assertDatabaseHas('ceisa_references', [
            'category' => 'pelabuhan',
            'code' => 'CNQNZ',
            'source' => 'AUTO_EXTRACTION',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('ceisa_references', [
            'category' => 'pelabuhan',
            'code' => 'IDCGD',
            'source' => 'AUTO_EXTRACTION',
            'is_active' => true,
        ]);

        // Valuta, Incoterm, Negara, Kemasan, Satuan yang belum ada juga otomatis ditambahkan
        $this->assertSame('PLN', $extracted['currency']);
        $this->assertSame('DPU', $extracted['incoterm']);
        $this->assertDatabaseHas('ceisa_references', ['category' => 'valuta', 'code' => 'PLN', 'is_active' => true]);
        $this->assertDatabaseHas('ceisa_references', ['category' => 'incoterm', 'code' => 'DPU', 'is_active' => true]);
        $this->assertDatabaseHas('ceisa_references', ['category' => 'negara', 'code' => 'VN', 'is_active' => true]);
        $this->assertDatabaseHas('ceisa_references', ['category' => 'negara', 'code' => 'PL', 'is_active' => true]);
        $this->assertDatabaseHas('ceisa_references', ['category' => 'kemasan', 'code' => 'SK', 'is_active' => true]);
        $this->assertDatabaseHas('ceisa_references', ['category' => 'satuan', 'code' => 'DZN', 'is_active' => true]);

        // Sync TPS & HS 8-digit baru melalui CeisaReference::syncFromData() juga otomatis tersimpan
        \App\Models\HsCode::where('code', '9988.77.66')->delete();
        \App\Models\CeisaReference::syncFromData([
            'pelabuhan_muat' => 'CNQNZ',
            'pelabuhan_bongkar' => 'IDCGD',
            'kode_tps' => 'TPSX9',
            'items' => [
                ['hs_code' => '99887766', 'uraian' => 'CUSTOM WIDGET GRADE A', 'satuan' => 'DZN', 'kemasan' => 'SK', 'negara_asal' => 'VN'],
            ],
        ]);
        $this->assertDatabaseHas('ceisa_references', ['category' => 'gudang_tps', 'code' => 'TPSX9', 'is_active' => true]);
        $this->assertDatabaseHas('hs_codes', ['code' => '9988.77.66', 'description' => 'CUSTOM WIDGET GRADE A']);
    }

    private function buildRc4EncryptedPdf(string $contentStream): string
    {
        $compressed = gzcompress($contentStream);
        $pad = hex2bin('28bf4e5e4e758a4164004e56fffa01082e2e00b6d0683e802f0ca9fe6453697a');
        $ownerKey = str_repeat("\xAB", 32);
        $userKey = str_repeat("\xCD", 32);
        $p = -4;
        $id0 = hex2bin('0123456789abcdef0123456789abcdef');
        $digest = md5($pad . $ownerKey . pack('V', $p) . $id0, true);
        for ($i = 0; $i < 50; $i++) {
            $digest = md5($digest, true);
        }
        $fileKey = substr($digest, 0, 16);
        $objKey = md5($fileKey . "\x04\x00\x00\x00\x00", true);
        $encryptedStream = $this->rc4EncryptHelper($objKey, $compressed);

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n",
            "4 0 obj\n<< /Filter /FlateDecode /Length " . strlen($encryptedStream) . " >>\nstream\n{$encryptedStream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Filter /Standard /V 2 /R 3 /Length 128 /P {$p} /O <" . bin2hex($ownerKey) . "> /U <" . bin2hex($userKey) . "> >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R /Encrypt 5 0 R /ID [<" . bin2hex($id0) . "> <" . bin2hex($id0) . ">] >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }

    private function rc4EncryptHelper(string $key, string $data): string
    {
        $s = range(0, 255);
        $j = 0;
        $keyLen = strlen($key);
        for ($i = 0; $i < 256; $i++) {
            $j = ($j + $s[$i] + ord($key[$i % $keyLen])) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
        }
        $i = 0;
        $j = 0;
        $out = '';
        $len = strlen($data);
        for ($k = 0; $k < $len; $k++) {
            $i = ($i + 1) & 255;
            $j = ($j + $s[$i]) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
            $out .= chr(ord($data[$k]) ^ $s[($s[$i] + $s[$j]) & 255]);
        }
        return $out;
    }
}
