<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ShipmentItem;
use App\Models\User;
use App\Services\Ceisa\CustomsDocumentClassifierService;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use App\Services\Shipment\DocumentExtractionService;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PibPebUploadDeduplicationAndClassifierTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('private');

        $pView = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'View Document', 'module' => 'core']);
        $pCreate = Permission::firstOrCreate(['code' => 'document.create'], ['name' => 'Create Document', 'module' => 'core']);
        $pEdit = Permission::firstOrCreate(['code' => 'document.edit'], ['name' => 'Edit Document', 'module' => 'core']);

        $role = Role::firstOrCreate(['code' => 'R-DEDUP-DOC'], ['name' => 'Operator Deduplikasi']);
        $role->permissions()->syncWithoutDetaching([$pView->id, $pCreate->id, $pEdit->id]);

        $this->user = User::factory()->create();
        $this->user->roles()->attach($role->id);

        $this->client = Client::create([
            'code' => 'CL-DEDUP-01',
            'name' => 'PT Nusantara Manufaktur Jaya',
            'npwp' => '0123456789012345',
            'address' => 'Jl. Yos Sudarso No. 88, Jakarta Utara',
            'nib' => '8120101980731',
        ]);
    }

    public function test_classifier_distinguishes_form_e_860_vs_manual_coo_861_and_prevents_false_positives(): void
    {
        $classifier = new CustomsDocumentClassifierService();

        // 1. Form E China (CEISA 4.0 & INSW: wajib 860 + kodeFasilitas 54)
        $formEChina = $classifier->classify(
            'FORM_E_E26MA94GD5K50026.txt',
            "ORIGINAL\nReference No: E26MA94GD5K50026\nASEAN-CHINA FREE TRADE AREA PREFERENTIAL TARIFF\nCERTIFICATE OF ORIGIN FORM E\nGeneral Administration of Customs of the People's Republic of China\nVerification: http://origin.customs.gov.cn",
            false
        );
        $this->assertSame('860', $formEChina['kode_dokumen']);
        $this->assertSame('54', $formEChina['extracted_fields']['kode_fasilitas'] ?? null);
        $this->assertTrue($formEChina['extracted_fields']['is_electronic_coo'] ?? false);

        // 2. COO Manual / Hardcopy non-elektronik wajib 861 (bukan 860!) walaupun teks memuat "E CO."
        $manualCoo = $classifier->classify(
            'COO_Chamber_Commerce.txt',
            "CERTIFICATE OF ORIGIN\nNon-Electronic Hardcopy COO\nExporter: SHANDONG E CO., LTD.\nChamber of Commerce India\nReference No: CC-IND-2026-0091",
            false
        );
        $this->assertSame('861', $manualCoo['kode_dokumen']);
        $this->assertFalse($manualCoo['extracted_fields']['is_electronic_coo'] ?? true);

        // 3. Regresi False-Positive pada Commercial Invoice yang memakai suffix "_CN_", menyebut NIB, P/O No, & Payment T/T
        $invoiceCn = $classifier->classify(
            'INV_CN_2026_001.txt',
            "COMMERCIAL INVOICE\nInvoice No: PRC20261020-006\nConsignee: PT AGUNG TRANS SOLUSINDO\nNIB: 8120101980731 API-U\nP/O No: PO-2026-998\nPayment Terms: T/T Telegraphic Transfer\nTOTAL AMOUNT: USD 17,800.00",
            false
        );
        $this->assertSame('380', $invoiceCn['kode_dokumen']);

        // 4. Packing List menyebut "Commercial Invoice No:" di header tidak boleh dibajak menjadi 380
        $packingList = $classifier->classify(
            'PL_CN_01.txt',
            "PACKING LIST\nCommercial Invoice No: PRC20261020-006\nPacking List No: PRC20261020-006\nGross Weight: 12,500 KGS\nNet Weight: 12,000 KGS",
            false
        );
        $this->assertSame('217', $packingList['kode_dokumen']);

        // 5. Bill of Lading standar bertanda "COPY NON-NEGOTIABLE" tidak boleh salah menjadi 706 (Sea Waybill)
        $standardBl = $classifier->classify(
            'BL_SITTAGJT726022.txt',
            "HOUSE BILL OF LADING\nCOPY NON-NEGOTIABLE\nB/L No: SITTAGJT726022\nPort of Loading: CNSHA\nPort of Discharge: IDTPP",
            false
        );
        $this->assertSame('705', $standardBl['kode_dokumen']);

        // 6. Proforma Invoice ("PI") & Spesifikasi PE ("Membrane PE") tidak boleh salah menjadi 810 (PI Kemendag)
        $proforma = $classifier->classify(
            'Proforma_PI_01.txt',
            "PROFORMA INVOICE\nPI No: PI-2026-01\nTotal Amount: USD 5,000.00",
            false
        );
        $this->assertSame('325', $proforma['kode_dokumen']);

        $specPe = $classifier->classify(
            'Membrane_PE_Spec.txt',
            "TECHNICAL SPECIFICATION\nProduct: SBS WATERPROOFING MEMBRANE PE 3MM\nSpec No: SPEC-PE-01",
            false
        );
        $this->assertSame('801', $specPe['kode_dokumen']);
    }

    public function test_combined_invoice_packing_list_and_form_e_produces_zero_duplicate_items(): void
    {
        /** @var DocumentExtractionService $extractor */
        $extractor = app(DocumentExtractionService::class);

        $invContent = implode("\n", [
            "COMMERCIAL INVOICE",
            "Invoice No: INV-SH-2026-01",
            "Date: 2026-11-10",
            "NO | DESCRIPTION | QTY | UNIT PRICE | TOTAL AMOUNT",
            "1. HYDRAULIC PUMP MODEL A10VSO 10 PCS USD 500.00 USD 5,000.00",
            "2. PRESSURE RELIEF VALVE DB10 20 PCS USD 100.00 USD 2,000.00",
            "TOTAL AMOUNT: USD 7,000.00",
        ]);
        $plContent = implode("\n", [
            "PACKING LIST",
            "Packing List No: PL-SH-2026-01",
            "NO | DESCRIPTION | PKG | QTY | UNIT | CBM | NETTO | BRUTO",
            "1. HYDRAULIC PUMP MODEL A10VSO 5 10 PCS 1.20 450.00 500.00",
            "2. PRESSURE RELIEF VALVE DB10 2 20 PCS 0.50 180.00 200.00",
            "GROSS WEIGHT: 700.00 KGS",
            "NET WEIGHT: 630.00 KGS",
        ]);
        $formEContent = implode("\n", [
            "CERTIFICATE OF ORIGIN FORM E ASEAN-CHINA (ACFTA)",
            "Reference No: E26MA94GD5K50026",
            "Verification: http://origin.customs.gov.cn",
            "1. HYDRAULIC PUMP MODEL A10VSO HS 8413.50.90",
            "2. PRESSURE RELIEF VALVE DB10 HS 8481.40.90",
        ]);

        $files = [
            UploadedFile::fake()->createWithContent('INV_CN_01.txt', $invContent),
            UploadedFile::fake()->createWithContent('PL_CN_01.txt', $plContent),
            UploadedFile::fake()->createWithContent('Form_E_CN_01.txt', $formEContent),
        ];

        $extracted = $extractor->extractFromDocuments($files, $this->client->id, null, false, 'IMPORT');

        $this->assertCount(2, $extracted['items'], 'Item barang dari Invoice + PL + Form E tidak boleh terinput duplikat.');
        $this->assertSame('860', $extracted['coo_ceisa_code']);
        $this->assertSame('54', $extracted['coo_kode_fasilitas']);

        // Cek juga deduplikasi multi-tier pada level trait terhadap input duplikat bernilai FOB 0 / variasi spasi & tanda baca
        $dupCheck = $extractor->deduplicateCargoItems([
            ['nomor_urut' => 1, 'uraian_barang' => 'HYDRAULIC PUMP MODEL A10VSO', 'kode_hs' => '84135090', 'jumlah_satuan' => 10, 'jumlah_kemasan' => 5, 'nilai_fob' => 5000, 'berat_netto' => 0, 'berat_bruto' => 0],
            ['nomor_urut' => 2, 'uraian_barang' => '1. HYDRAULIC PUMP MODEL A10VSO!', 'kode_hs' => '841350', 'jumlah_satuan' => 10, 'jumlah_kemasan' => 5, 'nilai_fob' => 0, 'berat_netto' => 450, 'berat_bruto' => 500],
        ]);
        $this->assertCount(1, $dupCheck['items']);
        $this->assertSame(1, $dupCheck['duplicates_removed']);
        $this->assertSame(450.0, (float) $dupCheck['items'][0]['berat_netto']);
        $this->assertSame(5000.0, (float) $dupCheck['items'][0]['nilai_fob']);
    }

    public function test_resync_and_uploading_non_item_document_on_bc20_and_bc30_never_duplicates_items(): void
    {
        $payload20 = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 5000,
            'bruto' => 500,
            'netto' => 450,
            'supplier_nama' => 'SHANGHAI PUMP CO LTD',
            'supplier_negara' => 'CN',
            'barang' => [[
                'hs_code' => '84135090',
                'uraian' => 'HYDRAULIC PUMP MODEL A10VSO',
                'jumlah' => 10,
                'satuan' => 'PCE',
                'jumlah_kemasan' => 5,
                'kemasan' => 'PK',
                'netto' => 450,
                'bruto' => 500,
                'fob' => 5000,
                'tarif_bm' => 0,
                'tarif_ppn' => 11,
                'tarif_pph' => 2.5,
            ]],
        ]);

        $bc20 = CeisaDocument::create([
            'nomor_aju' => $payload20['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 5000,
            'total_nilai_idr' => 80000000,
            'total_bruto' => 500,
            'total_netto' => 450,
            'total_kemasan' => 5,
            'total_barang' => 1,
            'nama_perusahaan_lokal' => $this->client->name,
            'npwp_perusahaan_lokal' => $this->client->npwp,
            'nama_mitra_luar_negeri' => 'SHANGHAI PUMP CO LTD',
            'negara_mitra_luar_negeri' => 'CN',
            'raw_payload' => $payload20,
        ]);

        $shipment = $bc20->ensureShipment();
        // Simulasikan item existing memiliki HS Code 6 digit (kurang lengkap), lalu di-resync dari dokumen dengan HS 8 digit
        $existingItem = $shipment->items()->first();
        $this->assertNotNull($existingItem);
        $existingItem->update([
            'kode_hs' => '841350',
            'berat_netto' => 0,
            'berat_bruto' => 0,
        ]);

        /** @var ShipmentWorkflowService $workflow */
        $workflow = app(ShipmentWorkflowService::class);
        $workflow->uploadDocument($shipment, 'INVOICE', UploadedFile::fake()->createWithContent(
            'INV_A10.txt',
            "COMMERCIAL INVOICE\nInvoice No: INV-A10\nDate: 2026-11-10\n1. HYDRAULIC PUMP MODEL A10VSO HS 8413.50.90 10 PCS USD 500.00 USD 5,000.00"
        ));

        // 1. reSyncShipmentFromDocuments dengan HS lebih detail (8 digit) tidak boleh membuat duplikat baris item
        $workflow->reSyncShipmentFromDocuments($shipment);
        $this->assertSame(1, $shipment->items()->count());
        $this->assertSame('8413.50.90', $shipment->items()->first()->kode_hs);

        // 2. Upload dokumen non-barang (Form E -> 860) di wizard BC 2.0 tidak boleh mengganti/menduplikasi barang eksisting
        $res20 = $this->actingAs($this->user)->postJson(route('bc20.upload-wizard-document', $bc20->id), [
            'purpose' => 'dokumen',
            'kode_dokumen' => '860',
            'file' => UploadedFile::fake()->createWithContent(
                'Form_E_A10.txt',
                "CERTIFICATE OF ORIGIN FORM E ASEAN-CHINA (ACFTA)\nReference No: E26MA94GD5K50026"
            ),
        ]);
        $res20->assertOk()->assertJsonPath('success', true);
        $this->assertSame('860', $res20->json('doc_entry.kodeDokumen'));
        $this->assertSame('54', $res20->json('doc_entry.kodeFasilitas'));
        $this->assertFalse((bool) $res20->json('sync_data.replace_items'));
        $this->assertCount(1, $bc20->fresh()->raw_payload['barang'] ?? []);

        // 3. Upload Form E pada wizard BC 3.0 (PEB) juga mempertahankan barang & menyetel kode 860 + kodeFasilitas 54
        $payload30 = DocumentBC30Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 9000,
            'bruto' => 800,
            'netto' => 750,
            'eksportir_nama' => $this->client->name,
            'eksportir_npwp' => $this->client->npwp,
            'buyer_nama' => 'BEIJING BUYER CO LTD',
            'buyer_negara' => 'CN',
            'barang' => [[
                'hs_code' => '44123100',
                'uraian' => 'PLYWOOD MERANTI EXPORT',
                'jumlah' => 20,
                'satuan' => 'M3',
                'jumlah_kemasan' => 10,
                'kemasan' => 'PK',
                'netto' => 750,
                'fob' => 9000,
            ]],
        ]);
        $bc30 = CeisaDocument::create([
            'nomor_aju' => $payload30['nomorAju'],
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 9000,
            'total_nilai_idr' => 144000000,
            'total_bruto' => 800,
            'total_netto' => 750,
            'total_kemasan' => 10,
            'total_barang' => 1,
            'nama_perusahaan_lokal' => $this->client->name,
            'npwp_perusahaan_lokal' => $this->client->npwp,
            'nama_mitra_luar_negeri' => 'BEIJING BUYER CO LTD',
            'negara_mitra_luar_negeri' => 'CN',
            'raw_payload' => $payload30,
        ]);
        $shipment30 = $bc30->ensureShipment();
        $workflow->uploadDocument($shipment30, 'INVOICE', UploadedFile::fake()->createWithContent(
            'EXP_INV.txt',
            "COMMERCIAL INVOICE\nInvoice No: EXP-001\n1. PLYWOOD MERANTI EXPORT 20 M3 USD 450.00 USD 9,000.00"
        ));

        $res30 = $this->actingAs($this->user)->postJson(route('bc30.upload-wizard-document', $bc30->id), [
            'purpose' => 'dokumen',
            'file' => UploadedFile::fake()->createWithContent(
                'Form_E_Export.txt',
                "CERTIFICATE OF ORIGIN FORM E ASEAN-CHINA (ACFTA)\nReference No: E26ID04030012345"
            ),
        ]);
        $res30->assertOk()->assertJsonPath('success', true);
        $this->assertSame('860', $res30->json('doc_entry.kodeDokumen'));
        $this->assertSame('54', $res30->json('doc_entry.kodeFasilitas'));
        $this->assertFalse((bool) $res30->json('sync_data.replace_items'));
        $this->assertCount(1, $bc30->fresh()->raw_payload['barang'] ?? []);
    }

    public function test_per_tab_resync_only_updates_requested_tab_and_preserves_other_manual_edits(): void
    {
        $payload20 = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 99999, // Editan manual Transaksi yang TIDAK boleh tertimpa saat sinkron Tab Barang
            'bruto' => 500,
            'netto' => 450,
            'supplier_nama' => 'MANUAL SUPPLIER EDIT LTD',
            'supplier_negara' => 'SG',
            'nama_sarana_pengangkut' => 'MV MANUAL VESSEL',
            'barang' => [
                ['hs_code' => '84135090', 'uraian' => 'HYDRAULIC PUMP MODEL A10VSO', 'jumlah' => 10, 'satuan' => 'PCE', 'jumlah_kemasan' => 5, 'kemasan' => 'PK', 'netto' => 450, 'fob' => 5000, 'tarif_bm' => 0, 'tarif_ppn' => 11, 'tarif_pph' => 2.5],
                ['hs_code' => '84135090', 'uraian' => 'HYDRAULIC PUMP MODEL A10VSO', 'jumlah' => 10, 'satuan' => 'PCE', 'jumlah_kemasan' => 5, 'kemasan' => 'PK', 'netto' => 450, 'fob' => 5000, 'tarif_bm' => 0, 'tarif_ppn' => 11, 'tarif_pph' => 2.5],
            ],
        ]);

        $bc20 = CeisaDocument::create([
            'nomor_aju' => $payload20['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 99999,
            'total_nilai_idr' => 1599984000,
            'total_bruto' => 500,
            'total_netto' => 450,
            'total_kemasan' => 5,
            'total_barang' => 2,
            'nama_perusahaan_lokal' => $this->client->name,
            'npwp_perusahaan_lokal' => $this->client->npwp,
            'nama_mitra_luar_negeri' => 'MANUAL SUPPLIER EDIT LTD',
            'negara_mitra_luar_negeri' => 'SG',
            'raw_payload' => $payload20,
        ]);

        $shipment20 = $bc20->ensureShipment();
        /** @var ShipmentWorkflowService $workflow */
        $workflow = app(ShipmentWorkflowService::class);
        $workflow->uploadDocument($shipment20, 'INVOICE', UploadedFile::fake()->createWithContent(
            'INV_RESYNC_TAB.txt',
            "COMMERCIAL INVOICE\nEXPORTER: SHANGHAI REAL EXPORTER CO LTD\nCHINA\nInvoice No: INV-TAB-01\nDate: 2026-11-10\n1. HYDRAULIC PUMP MODEL A10VSO HS 8413.50.90 10 PCS USD 500.00 USD 5,000.00\nTOTAL AMOUNT: USD 5,000.00"
        ));
        $workflow->uploadDocument($shipment20, 'BL_AWB', UploadedFile::fake()->createWithContent(
            'BL_RESYNC_TAB.txt',
            "BILL OF LADING\nB/L No: COSU11223344\nVESSEL: MV EVER ACE\nVOYAGE: V.012E\nPORT OF LOADING: CNSHA\nPORT OF DISCHARGE: IDTPP"
        ));

        // 1. Sinkron HANYA Tab Barang pada BC 2.0 -> 2 barang duplikat jadi 1 bersih, sementara Entitas, Pengangkut, Transaksi manual TETAP UTUH!
        $resBarang20 = $this->actingAs($this->user)->postJson(route('bc20.resync-extraction', $bc20->id), [
            'scope' => 'barang',
        ]);
        $resBarang20->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('scope', 'barang')
            ->assertJsonMissingPath('sync_data.entitas')
            ->assertJsonMissingPath('sync_data.pengangkut')
            ->assertJsonMissingPath('sync_data.transaksi');

        $fresh20 = $bc20->fresh();
        $this->assertCount(1, $fresh20->raw_payload['barang'] ?? []);
        $this->assertSame(1, $shipment20->items()->count());
        $this->assertSame('MANUAL SUPPLIER EDIT LTD', $fresh20->nama_mitra_luar_negeri);
        $this->assertSame('MV MANUAL VESSEL', $fresh20->raw_payload['pengangkut'][0]['namaPengangkut'] ?? null);
        $this->assertEquals(99999.0, (float) $fresh20->total_nilai);

        // 2. Sinkron HANYA Tab Pengangkut pada BC 2.0 -> Pengangkut terupdate, sementara Entitas & Transaksi manual TETAP UTUH!
        $resAngkut20 = $this->actingAs($this->user)->postJson(route('bc20.resync-extraction', $bc20->id), [
            'scope' => 'pengangkut',
        ]);
        $resAngkut20->assertOk()->assertJsonPath('scope', 'pengangkut');
        $fresh20b = $bc20->fresh();
        $this->assertStringContainsString('EVER ACE', strtoupper((string) ($fresh20b->raw_payload['pengangkut'][0]['namaPengangkut'] ?? '')));
        $this->assertSame('MANUAL SUPPLIER EDIT LTD', $fresh20b->nama_mitra_luar_negeri);
        $this->assertEquals(99999.0, (float) $fresh20b->total_nilai);

        // 3. Sinkron HANYA Tab Barang pada BC 3.0 -> menghapus duplikat barang sambil mempertahankan editan manual buyer & fob
        $payload30 = DocumentBC30Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 77777,
            'bruto' => 800,
            'netto' => 750,
            'eksportir_nama' => $this->client->name,
            'eksportir_npwp' => $this->client->npwp,
            'buyer_nama' => 'MANUAL BUYER KEEP LTD',
            'buyer_negara' => 'JP',
            'barang' => [
                ['hs_code' => '44123100', 'uraian' => 'PLYWOOD MERANTI EXPORT', 'jumlah' => 20, 'satuan' => 'M3', 'jumlah_kemasan' => 10, 'kemasan' => 'PK', 'netto' => 750, 'fob' => 9000],
                ['hs_code' => '44123100', 'uraian' => 'PLYWOOD MERANTI EXPORT', 'jumlah' => 20, 'satuan' => 'M3', 'jumlah_kemasan' => 10, 'kemasan' => 'PK', 'netto' => 750, 'fob' => 9000],
            ],
        ]);
        $bc30 = CeisaDocument::create([
            'nomor_aju' => $payload30['nomorAju'],
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 77777,
            'total_nilai_idr' => 1244432000,
            'total_bruto' => 800,
            'total_netto' => 750,
            'total_kemasan' => 10,
            'total_barang' => 2,
            'nama_perusahaan_lokal' => $this->client->name,
            'npwp_perusahaan_lokal' => $this->client->npwp,
            'nama_mitra_luar_negeri' => 'MANUAL BUYER KEEP LTD',
            'negara_mitra_luar_negeri' => 'JP',
            'raw_payload' => $payload30,
        ]);
        $shipment30 = $bc30->ensureShipment();
        $workflow->uploadDocument($shipment30, 'INVOICE', UploadedFile::fake()->createWithContent(
            'EXP_INV_TAB.txt',
            "COMMERCIAL INVOICE\nCONSIGNEE: BEIJING OTHER BUYER CO LTD\nCHINA\nInvoice No: EXP-TAB-01\n1. PLYWOOD MERANTI EXPORT 20 M3 USD 450.00 USD 9,000.00\nTOTAL AMOUNT: USD 9,000.00"
        ));

        $resBarang30 = $this->actingAs($this->user)->postJson(route('bc30.resync-extraction', $bc30->id), [
            'scope' => 'barang',
        ]);
        $resBarang30->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('scope', 'barang')
            ->assertJsonMissingPath('sync_data.entitas')
            ->assertJsonMissingPath('sync_data.transaksi');

        $fresh30 = $bc30->fresh();
        $this->assertCount(1, $fresh30->raw_payload['barang'] ?? []);
        $this->assertSame(1, $shipment30->items()->count());
        $this->assertSame('MANUAL BUYER KEEP LTD', $fresh30->nama_mitra_luar_negeri);
        $this->assertEquals(77777.0, (float) $fresh30->total_nilai);

        // 4. Pastikan halaman edit BC 2.0 & BC 3.0 merender tombol "Sinkron Tab Ini"
        $this->actingAs($this->user)->get(route('bc20.edit', $bc20->id))
            ->assertOk()
            ->assertSee('Sinkron Tab Ini', false);
        $this->actingAs($this->user)->get(route('bc30.edit', $bc30->id))
            ->assertOk()
            ->assertSee('Sinkron Tab Ini', false);
    }
}
