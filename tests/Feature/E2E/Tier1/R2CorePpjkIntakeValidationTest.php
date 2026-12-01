<?php

namespace Tests\Feature\E2E\Tier1;

use App\Jobs\Import\ExtractBatchZipJob;
use App\Jobs\Import\ProcessDocumentOcrJob;
use App\Jobs\Import\RunCrossValidationJob;
use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientHsCode;
use App\Models\HsCode;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ImportFile;
use App\Models\ImportItem;
use App\Models\ImportValidation;
use App\Models\ProjectJumpRequest;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentStageEntry;
use App\Models\ShippingVendor;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\E2E\E2ETestCase;

/**
 * Tier 1 (Happy-Path) E2E Suite for R2.1 - R2.6:
 * Core PPJK, Vendor & Client HS RBAC, F15 Extraction & Queue, F16 Jump Approval,
 * Cross-Document Validation V01-V10 + ISO 6346, and BR-03 Surat Kuasa >= 30 Days.
 */
class R2CorePpjkIntakeValidationTest extends E2ETestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
    }

    // =========================================================================
    // FEATURE 10 — R2.1: Vendor Detail Route & Client HS RBAC (5 Tier 1)
    // =========================================================================

    /**
     * T1-R2.1-01 — Render vendor detail page with linked shipments without HTTP 500.
     */
    public function test_t1_r2_1_01_vendor_detail_page_renders_linked_shipments_pointing_to_core_document_show(): void
    {
        $this->actingAsRole('R-DO');

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor(['name' => 'PT MAERSK PRIOK LINE']);
        $shipmentA = $this->createRealisticShipment($client, $vendor, ['nomor_bl_awb' => 'BL-VND-001']);
        $shipmentB = $this->createRealisticShipment($client, $vendor, ['nomor_bl_awb' => 'BL-VND-002']);

        $response = $this->get(route('vendors.show', $vendor->id));

        $response->assertStatus(200);
        $response->assertSee($vendor->name);
        $response->assertSee('BL-VND-001');
        $response->assertSee('BL-VND-002');
        $response->assertSee(route('core.document.show', $shipmentA->id, false));
        $response->assertSee(route('core.document.show', $shipmentB->id, false));
    }

    /**
     * T1-R2.1-02 — R-DOC views Client HS Code dictionary & searches autocomplete.
     */
    public function test_t1_r2_1_02_r_doc_views_client_hs_code_dictionary_and_suggest_autocomplete(): void
    {
        $user = $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();
        $hs = $this->seedHsCodeWithRegulation('8471.30.20', ['description' => 'Laptop Komputer Portabel']);

        ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'Laptop Bisnis UltraBook 14 Inch',
            'spesifikasi_teknis' => 'Intel i7 16GB RAM',
            'negara_asal_default' => 'CN',
            'tarif_bm_persen' => 0.00,
            'tarif_ppn_persen' => 11.00,
            'tarif_pph_persen' => 2.50,
            'created_by_user_id' => $user->id,
        ]);

        $indexResponse = $this->get(route('core.client-hs-codes.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('Laptop Bisnis UltraBook 14 Inch');

        $suggestResponse = $this->getJson(route('core.client-hs-codes.suggest', [
            'client_id' => $client->id,
            'q' => 'laptop',
        ]));
        $suggestResponse->assertStatus(200);
        $suggestResponse->assertJsonFragment([
            'hs_code' => '8471.30.20',
            'uraian_barang' => 'Laptop Bisnis UltraBook 14 Inch',
        ]);
    }

    /**
     * T1-R2.1-03 — R-DOC creates a new Client HS Code entry.
     */
    public function test_t1_r2_1_03_r_doc_creates_client_hs_code_entry(): void
    {
        $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();
        $hs = $this->seedHsCodeWithRegulation('8471.30.20');

        $response = $this->post(route('core.client-hs-codes.store'), [
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'Notebook WorkStation Pro 2026',
            'spesifikasi_teknis' => '16GB / 512GB NVMe',
            'negara_asal_default' => 'CN',
            'tarif_bm_persen' => 0,
            'tarif_ppn_persen' => 11,
            'tarif_pph_persen' => 2.5,
        ]);

        $this->assertTrue(in_array($response->status(), [200, 302], true), "Expected 200 or 302, got {$response->status()}");
        $this->assertDatabaseHas('client_hs_codes', [
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'Notebook WorkStation Pro 2026',
        ]);
    }

    /**
     * T1-R2.1-04 — R-DOC-SPV deletes an obsolete Client HS Code entry.
     */
    public function test_t1_r2_1_04_r_doc_spv_deletes_obsolete_client_hs_code_entry(): void
    {
        $spv = $this->actingAsRole('R-DOC-SPV');

        $client = $this->createEligibleClient();
        $hs = $this->seedHsCodeWithRegulation('8452.29.00');

        $entry = ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'Mesin Jahit Seri Lama',
            'negara_asal_default' => 'CN',
            'created_by_user_id' => $spv->id,
        ]);

        $response = $this->delete(route('core.client-hs-codes.destroy', $entry->id));

        $this->assertTrue(in_array($response->status(), [200, 302], true), "Expected 200 or 302, got {$response->status()}");
        $this->assertSoftDeleted('client_hs_codes', ['id' => $entry->id]);
    }

    /**
     * T1-R2.1-05 — R-DO creates, edits, and toggles status of Shipping Vendor.
     */
    public function test_t1_r2_1_05_r_do_creates_edits_and_toggles_shipping_vendor(): void
    {
        $this->actingAsRole('R-DO');

        $createResponse = $this->post(route('vendors.store'), [
            'name' => 'PT OCEAN NETWORK EXPRESS INDONESIA',
            'code' => 'VND-ONE-E2E',
            'pic_name' => 'Budi Santoso',
            'pic_email' => 'do@one-line.e2e.test',
            'pic_phone' => '021-5550101',
            'portal_url' => 'https://ecomm.one-line.com',
            'bank_name' => 'Bank Mandiri',
            'bank_account_no' => '1200099887766',
            'bank_account_name' => 'PT OCEAN NETWORK EXPRESS INDONESIA',
        ]);

        $this->assertTrue(in_array($createResponse->status(), [200, 302], true));

        $vendor = ShippingVendor::where('code', 'VND-ONE-E2E')->first();
        $this->assertNotNull($vendor);
        $this->assertTrue((bool) $vendor->is_active);

        $updateResponse = $this->put(route('vendors.update', $vendor->id), [
            'name' => 'PT ONE SHIPPING INDONESIA TBK',
            'pic_name' => 'Siti Rahma',
            'pic_email' => 'ops@one-line.e2e.test',
        ]);
        $this->assertTrue(in_array($updateResponse->status(), [200, 302], true));

        $vendor->refresh();
        $this->assertSame('PT ONE SHIPPING INDONESIA TBK', $vendor->name);
        $this->assertSame('Siti Rahma', $vendor->pic_name);

        $toggleResponse = $this->patch(route('vendors.toggle-status', $vendor->id));
        $this->assertTrue(in_array($toggleResponse->status(), [200, 302], true));

        $vendor->refresh();
        $this->assertFalse((bool) $vendor->is_active);
    }

    // =========================================================================
    // FEATURE 11 — R2.2: F15 Extraction & No-Dummy Contract (5 Tier 1)
    // =========================================================================

    /**
     * T1-R2.2-01 — AI-enabled batch extraction parses flat JSON bundle into import_fields & import_items.
     */
    public function test_t1_r2_2_01_ai_enabled_batch_extraction_parses_flat_json_bundle_into_import_fields_and_items(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        if (class_exists(SystemSetting::class)) {
            SystemSetting::set('ai_enabled', '1', 'ai');
        }

        $this->fakeOpenAi([
            'bundle' => [
                'file_classifications' => [
                    ['filename' => 'bundle_doc.pdf', 'slot' => 'INVOICE', 'confidence' => 98],
                ],
                'type' => 'IMPORT',
                'bl_number' => 'BL-REAL-991',
                'invoice_number' => 'INV-991',
                'vessel_name' => 'MV REAL VESSEL 01',
                'voyage_number' => 'V.991E',
                'port_of_loading' => 'CNSHA',
                'port_of_discharge' => 'IDTPP',
                'currency' => 'USD',
                'total_cif' => 18500.0,
                'total_bruto' => 2200.0,
                'total_netto' => 2000.0,
                'items' => [
                    [
                        'nomor_urut' => 1,
                        'uraian_barang' => 'Precision CNC Spindle Motor',
                        'kode_hs' => '8452.29.00',
                        'jumlah_kemasan' => 10,
                        'jenis_kemasan' => 'CTN',
                        'berat_bruto' => 2200.0,
                        'berat_netto' => 2000.0,
                        'nilai_fob' => 18500.0,
                    ],
                ],
            ],
        ]);

        // PDF content intentionally omits BL-REAL-991 and INV-991 so extraction must come from AI bundle
        $pdf = $this->makeFakePdfUpload('bundle_doc.pdf', 'COMMERCIAL INVOICE ATTACHMENT FOR CUSTOMS');

        $response = $this->post(route('core.import.store'), [
            'files' => [$pdf],
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'use_ai' => '1',
        ]);

        $this->assertTrue(in_array($response->status(), [200, 302], true));

        $batch = ImportBatch::latest('created_at')->first();
        $this->assertNotNull($batch);

        $doc = ImportDocument::where('batch_id', $batch->id)->first();
        $this->assertNotNull($doc);

        $fieldValues = ImportField::where('document_id', $doc->id)
            ->pluck('original_value', 'field_key')
            ->toArray();

        $this->assertContains('BL-REAL-991', $fieldValues, 'AI-extracted bl_number BL-REAL-991 must be stored in import_fields.');
        $this->assertContains('INV-991', $fieldValues, 'AI-extracted invoice_number INV-991 must be stored in import_fields.');
        $this->assertGreaterThan(0, ImportItem::where('document_id', $doc->id)->count(), 'AI-extracted items must populate import_items.');
    }

    /**
     * T1-R2.2-02 — Rule-based PDF extraction matches EXISTING client by NPWP/name without creating new Client.
     */
    public function test_t1_r2_2_02_rule_based_extraction_matches_existing_client_without_creating_new_client(): void
    {
        $this->actingAsRole('R-DOC');

        Config::set('ai.api_key', '');
        Config::set('ai.endpoint', '');
        SystemSetting::set('ai_api_key', '', 'ai');
        SystemSetting::set('ai_endpoint', '', 'ai');

        $existingClient = $this->createEligibleClient(90, [
            'name' => 'PT SINAR ABADI MAKMUR',
            'npwp' => '01.888.999.1-043.000',
        ]);
        $initialClientCount = Client::count();

        $pdf = $this->makeFakePdfUpload(
            'invoice_sinar.pdf',
            "COMMERCIAL INVOICE NO: INV-2026-771\nBL# COSU88990011\nIMPORTER:\nPT SINAR ABADI MAKMUR\nNPWP: 01.888.999.1-043.000\nTOTAL AMOUNT: USD 12500.00"
        );

        $parseResponse = $this->postJson(route('core.document.parse-documents'), [
            'invoice_file' => $pdf,
            'type' => 'IMPORT',
            'use_ai' => false,
        ]);

        $parseResponse->assertStatus(200);
        $parseResponse->assertJsonPath('status', 'success');
        $parseResponse->assertJsonPath('data.client_id', $existingClient->id);
        $this->assertSame($initialClientCount, Client::count());
    }

    /**
     * T1-R2.2-03 — POST /core/document/parse-documents returns parsed flat fields without creating fake client rows.
     */
    public function test_t1_r2_2_03_parse_documents_returns_flat_fields_without_auto_creating_fake_client(): void
    {
        $this->actingAsRole('R-DOC');

        $this->fakeOpenAi([
            'bundle' => [
                'file_classifications' => [
                    ['filename' => 'alpha_inv.pdf', 'slot' => 'INVOICE', 'confidence' => 97],
                ],
                'type' => 'IMPORT',
                'client_name' => 'PT ALPHA TEST NUSANTARA',
                'bl_number' => 'BL-ALPHA-2026',
                'invoice_number' => 'INV-ALPHA-01',
                'currency' => 'USD',
                'total_cif' => 14000.0,
                'items' => [
                    [
                        'nomor_urut' => 1,
                        'uraian_barang' => 'Industrial Sewing Machine',
                        'kode_hs' => '8452.29.00',
                        'jumlah_kemasan' => 20,
                        'jenis_kemasan' => 'CTN',
                        'berat_bruto' => 1200.0,
                        'berat_netto' => 1100.0,
                        'nilai_fob' => 14000.0,
                    ],
                ],
            ],
        ]);

        $pdf = $this->makeFakePdfUpload(
            'alpha_inv.pdf',
            "COMMERCIAL INVOICE\nIMPORTER:\nPT ALPHA TEST NUSANTARA\nBL NO: BL-ALPHA-2026\nINVOICE NO: INV-ALPHA-01"
        );

        $response = $this->postJson(route('core.document.parse-documents'), [
            'invoice_file' => $pdf,
            'type' => 'IMPORT',
            'use_ai' => true,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'success');
        $response->assertJsonStructure([
            'status',
            'data' => ['bl_number', 'invoice_number', 'items', 'type'],
        ]);

        $this->assertSame(0, Client::count(), 'parse-documents must NOT auto-create Client rows in the database.');
    }

    /**
     * T1-R2.2-04 — POST /core/document/store creates shipment using ONLY submitted inputs (no fake MV WAN HAI 315).
     */
    public function test_t1_r2_2_04_core_document_store_creates_shipment_without_hardcoded_fake_defaults(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $response = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-CUSTOM-01',
        ]);

        $response->assertStatus(302);

        $shipment = Shipment::where('nomor_bl_awb', 'BL-CUSTOM-01')->first();
        $this->assertNotNull($shipment);
        $this->assertNotSame('MV WAN HAI 315', $shipment->nama_kapal, 'Shipment must not inject hardcoded MV WAN HAI 315 default.');
        $this->assertNotSame('WHLU-9182341 (1x40HC)', $shipment->nomor_kontainer, 'Shipment must not inject hardcoded WHLU-9182341 default.');
        $this->assertNotEquals(25000.00, (float) $shipment->total_nilai_valuta, 'Shipment must not inject hardcoded 25000 default when omitted.');
    }

    /**
     * T1-R2.2-05 — Shipment detail GET /core/document/{id} displays real billing / null when no billing exists.
     */
    public function test_t1_r2_2_05_shipment_detail_displays_no_prototype_billing_fallback_when_no_billing_exists(): void
    {
        $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'ceisa_document_id' => null,
            'nomor_bl_awb' => 'BL-NOBILL-001',
        ]);

        $response = $this->get(route('core.document.show', $shipment->id));

        $response->assertStatus(200);
        $response->assertSee('BL-NOBILL-001');
        $response->assertDontSee('028192847192841');
        $response->assertDontSee('18.500.000');
    }

    // =========================================================================
    // FEATURE 12 — R2.3: CEISA HS/Manifest & Fail-Closed Config (5 Tier 1)
    // =========================================================================

    /**
     * T1-R2.3-01 — HS Code detection resolves from BTKI DB / Client HS dictionary (not hardcoded fallback).
     */
    public function test_t1_r2_3_01_hs_code_detection_resolves_from_btki_or_client_dictionary(): void
    {
        $user = $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $hs = $this->seedHsCodeWithRegulation('7304.19.00', [
            'description' => 'Seamless Steel Line Pipe for Oil and Gas',
            'duty_bm' => 7.50,
            'duty_ppn' => 11.00,
            'duty_pph' => 2.50,
            'satuan' => 'KGM',
        ]);

        ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'Steel Pipe Seamless API 5L',
            'negara_asal_default' => 'CN',
            'created_by_user_id' => $user->id,
        ]);

        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $user->id,
        ]);

        $response = $this->postJson(route('core.document.detect-hs', $shipment->id), [
            'raw_text' => '1 | Steel Pipe Seamless API 5L | 7304.19.00 | 100 | 5000 | 12000',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        $shipment->refresh();
        $item = $shipment->items()->first();
        $this->assertNotNull($item);
        $this->assertSame('73041900', str_replace(['.', ' '], '', (string) $item->kode_hs));
    }

    /**
     * T1-R2.3-02 — PIB BC 2.0 generation uses shipment's actual freight, insurance, container & manifest BC 1.1.
     */
    public function test_t1_r2_3_02_pib_generation_uses_actual_freight_insurance_container_and_manifest_bc11(): void
    {
        $user = $this->actingAsRole('R-DOC');
        $this->fakeCeisa(['config' => ['mock_mode' => false, 'read_only' => false]]);

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $validContainer = $this->validContainerNumber('MSKU', '907032');

        $ceisaDoc = $this->createCeisaDocument([
            'nomor_bc11' => '012345',
            'tanggal_bc11' => now()->subDay()->toDateString(),
            'pos_bc11' => '0088',
            'subpos_bc11' => '0000',
        ]);

        $shipmentAttrs = [
            'created_by_user_id' => $user->id,
            'ceisa_document_id' => $ceisaDoc->id,
            'nomor_kontainer' => $validContainer,
            'total_nilai_valuta' => 10000.00,
            'total_bruto' => 1500.00,
            'total_netto' => 1400.00,
            'total_kemasan' => 50,
        ];
        foreach (['freight' => 450.00, 'asuransi' => 75.00, 'insurance' => 75.00, 'nomor_bc11' => '012345'] as $col => $val) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('shipments', $col)) {
                $shipmentAttrs[$col] = $val;
            }
        }

        $shipment = $this->createRealisticShipment($client, $vendor, $shipmentAttrs);
        $shipment->items()->create([
            'nomor_urut' => 1,
            'uraian_barang' => 'Industrial Sewing Machine',
            'kode_hs' => '8452.29.00',
            'negara_asal' => 'CN',
            'jumlah_kemasan' => 50,
            'jenis_kemasan' => 'CTN',
            'berat_netto' => 1400.00,
            'berat_bruto' => 1500.00,
            'nilai_fob' => 10000.00,
            'tarif_bm_persen' => 5.0,
            'tarif_ppn_persen' => 11.0,
            'tarif_pph_persen' => 2.5,
        ]);

        $response = $this->postJson(route('core.document.generate-pib-peb.post', $shipment->id), [
            'freight' => 450.00,
            'asuransi' => 75.00,
            'nomor_bc11' => '012345',
        ]);

        $response->assertStatus(200);
        $ceisaDoc->refresh();

        $payload = $ceisaDoc->raw_payload;
        $this->assertIsArray($payload);
        $this->assertSame('012345', $payload['nomorBc11'] ?? null);
        $this->assertNotEquals(1200.00, (float) ($payload['freight'] ?? 0), 'PIB generation must not hardcode freight = 1200.00');
        $this->assertNotEquals(150.00, (float) ($payload['asuransi'] ?? 0), 'PIB generation must not hardcode asuransi = 150.00');
        $this->assertEquals(450.00, (float) ($payload['freight'] ?? 0));
        $this->assertEquals(75.00, (float) ($payload['asuransi'] ?? 0));
        $this->assertSame($validContainer, $payload['kontainer'][0]['nomorKontainer'] ?? null);
    }

    /**
     * T1-R2.3-03 — Mock mode CEISA submission (CEISA_MOCK_MODE=true) generates Nomor Aju & logs call.
     */
    public function test_t1_r2_3_03_mock_mode_ceisa_submission_submits_and_logs_api_call(): void
    {
        $this->actingAsRole('R-DOC-SPV');

        Config::set('ceisa.api.mock_mode', true);
        Config::set('ceisa.api.read_only', false);
        $this->app->forgetInstance(\App\Services\Ceisa\CeisaAuthService::class);
        $this->app->forgetInstance(\App\Services\Ceisa\CeisaClientService::class);

        $compliantPayload = \App\Services\Ceisa\DocumentBC20Service::buildPayload([
            'nomor_aju' => '04032001234520261128000001',
            'kode_kantor' => '040300',
            'importir_npwp' => '012345678901000',
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 2000,
            'netto' => 1800,
            'supplier_nama' => 'SHANGHAI CHEM CO',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-E2E-001',
            'invoice_date' => '2026-11-20',
            'bl_no' => 'BL-E2E-001',
            'nama_sarana_pengangkut' => 'MV OCEAN MOCK',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '004812',
            'tanggal_bc11' => '2026-11-25',
            'pos_bc11' => '0012',
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'MESIN INDUSTRI', 'fob' => 10000, 'netto' => 1800],
            ],
        ]);

        $doc = $this->createCeisaDocument([
            'status' => 'DRAFT',
            'raw_payload' => $compliantPayload,
        ]);
        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $this->createRealisticShipment($client, $vendor, ['ceisa_document_id' => $doc->id]);

        $response = $this->post(route('bc20.submit', $doc->id));

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $doc->refresh();
        $this->assertSame('SUBMITTED', $doc->status);
        $this->assertDatabaseHas('ceisa_api_logs', [
            'nomor_aju' => $doc->nomor_aju,
            'is_success' => true,
        ]);
    }

    /**
     * T1-R2.3-04 — Live H2H pre-PIB manifest check & TPS Gate-Out check via Http::fake() (CEISA_MOCK_MODE=false).
     */
    public function test_t1_r2_3_04_live_h2h_manifest_and_tps_gate_out_wired_into_pre_pib_and_traffic(): void
    {
        $user = $this->actingAsRole('R-ADM');
        $this->fakeCeisa(['config' => ['mock_mode' => false, 'read_only' => false]]);

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $validContainer = $this->validContainerNumber('MSKU', '907032');

        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $user->id,
            'status_tahap' => 'SPPB_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-E2E-2026-01',
            'nomor_kontainer' => $validContainer,
        ]);
        $shipment->items()->create([
            'nomor_urut' => 1,
            'uraian_barang' => 'Industrial Sewing Machine',
            'kode_hs' => '8452.29.00',
            'negara_asal' => 'CN',
            'jumlah_kemasan' => 10,
            'jenis_kemasan' => 'CTN',
            'berat_netto' => 1000,
            'berat_bruto' => 1100,
            'nilai_fob' => 5000,
        ]);

        // Pre-PIB generation should consult CEISA Manifest BC 1.1 when live
        $this->postJson(route('core.document.generate-pib-peb.post', $shipment->id));

        // TPS Gate-Out should consult CEISA TPS Online when live
        $this->post(route('core.traffic.gate-out', $shipment->id), [
            'truck_plate_number' => 'B 9812 UIK',
            'driver_name' => 'Supriadi',
            'surat_jalan_number' => 'SJ-E2E-001',
        ]);

        Http::assertSent(function ($request) {
            $url = $request->url();
            return str_contains($url, '/manifes') || str_contains($url, '/tps-online');
        });
    }

    /**
     * T1-R2.3-05 — CEISA Config Test Auth (POST /config/test-auth) & HS lookup (GET /ceisa/tarif-hs/{hsCode}).
     */
    public function test_t1_r2_3_05_ceisa_config_test_auth_and_hs_lookup_succeed(): void
    {
        $this->actingAsRole('R-ADM');
        $this->fakeCeisa(['config' => ['mock_mode' => false, 'read_only' => false]]);
        $this->seedHsCodeWithRegulation('7304.19.00', [
            'description' => 'Seamless Steel Pipe',
            'duty_bm' => 7.50,
            'duty_ppn' => 11.00,
            'duty_pph' => 2.50,
        ]);

        $authResponse = $this->post(route('config.test-auth'));
        $authResponse->assertStatus(302);
        $authResponse->assertSessionHas('success');

        $hsResponse = $this->getJson(route('ceisa.tarif-hs', '73041900'));
        $hsResponse->assertStatus(200);
        $hsResponse->assertJsonFragment([
            'success' => true,
            'bm' => 7.5,
            'ppn' => 11.0,
            'pph' => 2.5,
        ]);
    }

    // =========================================================================
    // FEATURE 13 — R2.4: F15 Async Queue Jobs & F16 Jump Approval (5 Tier 1)
    // =========================================================================

    /**
     * T1-R2.4-01 — Upload .zip batch dispatches async jobs & extracts inner PDFs cleanly.
     */
    public function test_t1_r2_4_01_zip_batch_upload_dispatches_extract_job_and_extracts_inner_pdfs(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $queuedBatchId = null;

        // Phase A: verify async queue dispatch on POST /core/import/store
        Queue::fakeFor(function () use ($client, &$queuedBatchId): void {
            $zipOne = $this->makeFakeZipUpload('batch_one.zip', [
                'invoice_01.pdf' => $this->makeFakePdfBytes("COMMERCIAL INVOICE NO: INV-ZIP-01\nBL# BL-ZIP-001\nTOTAL AMOUNT: USD 10000"),
                'packing_list_01.pdf' => $this->makeFakePdfBytes("PACKING LIST\nBL# BL-ZIP-001\nGROSS WEIGHT: 1200\nNET WEIGHT: 1000"),
            ]);

            $queuedResponse = $this->post(route('core.import.store'), [
                'files' => [$zipOne],
                'client_id' => $client->id,
                'type' => 'IMPORT',
            ]);
            $queuedResponse->assertStatus(302);
            Queue::assertPushed(ExtractBatchZipJob::class);

            $queuedBatchId = ImportBatch::firstOrFail()->id;
        });

        // Phase B: verify sync queue execution extracts the 2 inner PDFs cleanly
        $zipTwo = $this->makeFakeZipUpload('batch_two.zip', [
            'invoice_02.pdf' => $this->makeFakePdfBytes("COMMERCIAL INVOICE NO: INV-ZIP-02\nBL# BL-ZIP-002\nTOTAL AMOUNT: USD 15000"),
            'packing_list_02.pdf' => $this->makeFakePdfBytes("PACKING LIST\nBL# BL-ZIP-002\nGROSS WEIGHT: 1500\nNET WEIGHT: 1300"),
        ]);

        $syncResponse = $this->post(route('core.import.store'), [
            'files' => [$zipTwo],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ]);
        $syncResponse->assertStatus(302);

        $latestBatch = ImportBatch::where('id', '!=', $queuedBatchId)->first();
        $this->assertNotNull($latestBatch);
        $this->assertSame(2, ImportFile::where('batch_id', $latestBatch->id)->count(), 'Extracted ZIP must yield 2 inner PDF ImportFile rows.');
        $this->assertSame(2, ImportDocument::where('batch_id', $latestBatch->id)->count());
        $this->assertGreaterThan(0, ImportField::whereIn('document_id', ImportDocument::where('batch_id', $latestBatch->id)->pluck('id'))->count());
        $this->assertContains($latestBatch->status, ['FINISHED', 'COMPLETED', 'READY', 'DRAFT']);
    }

    /**
     * T1-R2.4-02 — Split-screen review loads, field edit saves, and applyToShipment creates Shipment.
     */
    public function test_t1_r2_4_02_split_screen_review_edits_field_and_applies_to_shipment(): void
    {
        $user = $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();
        $this->createVendor();

        $batch = ImportBatch::create([
            'batch_no' => 'BATCH-E2E-' . strtoupper(Str::random(5)),
            'uploaded_by_id' => $user->id,
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status' => 'DRAFT',
            'total_files' => 1,
            'processed_files' => 1,
            'success_count' => 1,
        ]);

        $pdfPath = 'import_batches/' . $batch->id . '/invoice_review.pdf';
        Storage::disk('private')->put($pdfPath, $this->makeFakePdfBytes('COMMERCIAL INVOICE BL-REV-001'));

        $file = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => 'invoice_review.pdf',
            'file_path' => $pdfPath,
            'file_size_kb' => 12,
            'file_hash' => hash('sha256', 'rev-' . Str::random(8)),
            'mime_type' => 'application/pdf',
            'detected_type' => 'INVOICE',
            'type_confidence' => 98,
            'status' => 'READY',
        ]);

        $doc = ImportDocument::create([
            'file_id' => $file->id,
            'batch_id' => $batch->id,
            'document_type' => 'INVOICE',
            'review_status' => 'PENDING',
        ]);

        $blField = ImportField::create([
            'document_id' => $doc->id,
            'field_key' => 'nomor_bl_awb',
            'field_label' => 'Nomor B/L',
            'original_value' => 'BL-REV-OLD',
            'confidence_score' => 88,
            'bounding_box' => ['x' => 100, 'y' => 120, 'width' => 180, 'height' => 24],
            'status' => 'DETECTED',
        ]);

        $reviewResponse = $this->get(route('core.import.review', $doc->id));
        $reviewResponse->assertStatus(200);
        $reviewResponse->assertSee('BL-REV-OLD');

        $updateResponse = $this->postJson(route('core.import.fields.update', $blField->id), [
            'corrected_value' => 'BL-REV-FIXED-01',
        ]);
        $updateResponse->assertStatus(200);
        $updateResponse->assertJsonPath('status', 'success');

        $applyResponse = $this->post(route('core.import.doc.apply', $doc->id));
        $applyResponse->assertStatus(302);

        $shipment = Shipment::where('nomor_bl_awb', 'BL-REV-FIXED-01')->first();
        $this->assertNotNull($shipment);
        $this->assertDatabaseHas('import_applications', [
            'batch_id' => $batch->id,
            'shipment_id' => $shipment->id,
        ]);
    }

    /**
     * T1-R2.4-03 — F16 Jump Request created on valid Shipment & approved by R-DOC-SPV.
     */
    public function test_t1_r2_4_03_f16_jump_request_created_by_r_doc_and_approved_by_r_doc_spv(): void
    {
        $this->seedStagePrerequisites();
        $docUser = $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $docUser->id,
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        foreach (['INVOICE', 'PACKING_LIST', 'BL_AWB'] as $slot) {
            ShipmentDocument::create([
                'shipment_id' => $shipment->id,
                'jenis_dokumen' => $slot,
                'nama_file' => strtolower($slot) . '.pdf',
                'file_path' => 'shipment_docs/' . $shipment->id . '/' . strtolower($slot) . '.pdf',
                'status' => 'VERIFIED',
                'is_current' => true,
            ]);
        }

        // BILLING_ISSUED requires R-DOC-SPV approval in StagePrerequisiteSeeder
        $jumpResponse = $this->post(route('core.import.jump', $shipment->id), [
            'target_stage' => 'BILLING_ISSUED',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => 'Migrasi proyek berjalan yang sudah terbit billing di sistem lama',
        ]);

        $jumpResponse->assertStatus(302);

        $jumpReq = ProjectJumpRequest::where('shipment_id', $shipment->id)
            ->where('to_stage', 'BILLING_ISSUED')
            ->first();
        $this->assertNotNull($jumpReq);
        $this->assertSame('PENDING', $jumpReq->status);

        // Now R-DOC-SPV approves via jump approval endpoint
        $this->actingAsRole('R-DOC-SPV');
        $approveUrl = Route::has('core.import.jump-requests.approve')
            ? route('core.import.jump-requests.approve', $jumpReq->id, false)
            : "/core/import/jump-requests/{$jumpReq->id}/approve";

        $approveResponse = $this->post($approveUrl);
        $this->assertTrue(
            in_array($approveResponse->status(), [200, 302], true),
            "Expected HTTP 200/302 for R-DOC-SPV jump approval at {$approveUrl}, got {$approveResponse->status()}"
        );

        $jumpReq->refresh();
        $shipment->refresh();
        $this->assertSame('APPROVED', $jumpReq->status);
        $this->assertSame('BILLING_ISSUED', $shipment->status_tahap);

        $this->assertDatabaseHas('shipment_stage_entries', [
            'shipment_id' => $shipment->id,
            'stage_code' => 'DOC_COLLECTING',
            'entry_mode' => 'IMPORTED',
        ]);
        $this->assertDatabaseHas('shipment_stage_entries', [
            'shipment_id' => $shipment->id,
            'stage_code' => 'BILLING_ISSUED',
            'entry_mode' => 'NATIVE',
        ]);
    }

    /**
     * T1-R2.4-04 — Jumped IMPORTED/SKIPPED stages excluded from SLA overdue metrics (BR-16).
     */
    public function test_t1_r2_4_04_jumped_imported_stages_excluded_from_sla_overdue_metrics(): void
    {
        $this->seedStagePrerequisites();
        $spv = $this->actingAsRole('R-DOC-SPV');

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $spv->id,
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'BL_AWB',
            'nama_file' => 'bl.pdf',
            'file_path' => 'shipment_docs/' . $shipment->id . '/bl.pdf',
            'status' => 'VERIFIED',
            'is_current' => true,
        ]);

        // Execute jump to DO_PROCESSING
        $this->post(route('core.import.jump', $shipment->id), [
            'target_stage' => 'DO_PROCESSING',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => 'Migrasi proyek historis dengan tanggal B/L 10 hari lalu',
        ])->assertStatus(302);

        // Simulate old historical timestamps on IMPORTED stage entries & shipment created_at/updated_at
        ShipmentStageEntry::where('shipment_id', $shipment->id)
            ->where('entry_mode', 'IMPORTED')
            ->update([
                'original_date' => now()->subDays(10)->toDateString(),
                'created_at' => now()->subDays(10),
                'updated_at' => now()->subDays(10),
            ]);

        // Set shipment created_at 10 days ago while NATIVE stage started now
        \Illuminate\Support\Facades\DB::table('shipments')
            ->where('id', $shipment->id)
            ->update(['created_at' => now()->subDays(10)]);

        $trackingResponse = $this->get(route('core.tracking.index', ['overdue' => '1']));
        $trackingResponse->assertStatus(200);
        $trackingResponse->assertDontSee($shipment->project_no);
    }

    /**
     * T1-R2.4-05 — OPENING_BALANCE jump isolates accounting from closed historical periods (FR-JMP-02).
     */
    public function test_t1_r2_4_05_opening_balance_jump_succeeds_even_when_current_period_is_closed(): void
    {
        $this->seedStagePrerequisites();
        $this->seedAccountingDefaults();
        $docUser = $this->actingAsRole('R-DOC');

        $this->createAccountingPeriod(now()->format('Y-m'), true);

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $docUser->id,
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'BL_AWB',
            'nama_file' => 'bl.pdf',
            'file_path' => 'shipment_docs/' . $shipment->id . '/bl.pdf',
            'status' => 'VERIFIED',
            'is_current' => true,
        ]);

        $response = $this->post(route('core.import.jump', $shipment->id), [
            'target_stage' => 'DO_PROCESSING',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => 'Saldo awal proyek historis periode terkunci',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');
        $response->assertSessionMissing('error');

        $shipment->refresh();
        $this->assertSame('DO_PROCESSING', $shipment->status_tahap);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    // =========================================================================
    // FEATURE 14 — R2.5: Cross-Document Validation V01-V10 + ISO 6346 (5 Tier 1)
    // =========================================================================

    /**
     * Helper to build an ImportBatch + ImportDocument + Fields + Items for V01-V10 validation tests.
     *
     * @param  array<string, string>  $fields
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function createImportDocumentWithFieldsAndItems(
        ?Client $client,
        string $docType,
        array $fields,
        array $items = [],
        ?ImportBatch $existingBatch = null
    ): array {
        $userId = auth()->id() ?? $this->createUserWithRole('R-DOC')->id;

        $batch = $existingBatch ?? ImportBatch::create([
            'batch_no' => 'BATCH-V-' . strtoupper(Str::random(6)),
            'uploaded_by_id' => $userId,
            'client_id' => $client?->id,
            'type' => 'IMPORT',
            'status' => 'PROCESSING',
            'total_files' => 1,
            'processed_files' => 1,
            'success_count' => 1,
        ]);

        $file = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => strtolower($docType) . '_' . Str::random(4) . '.pdf',
            'file_path' => 'import_batches/' . $batch->id . '/' . strtolower($docType) . '.pdf',
            'file_size_kb' => 10,
            'file_hash' => hash('sha256', Str::uuid()->toString()),
            'mime_type' => 'application/pdf',
            'detected_type' => $docType,
            'type_confidence' => 98,
            'status' => 'READY',
        ]);

        $doc = ImportDocument::create([
            'file_id' => $file->id,
            'batch_id' => $batch->id,
            'document_type' => $docType,
            'review_status' => 'PENDING',
        ]);

        $createdFields = [];
        foreach ($fields as $key => $val) {
            $createdFields[$key] = ImportField::create([
                'document_id' => $doc->id,
                'field_key' => $key,
                'field_label' => ucwords(str_replace('_', ' ', $key)),
                'original_value' => $val,
                'confidence_score' => 98,
                'status' => 'DETECTED',
            ]);
        }

        foreach ($items as $idx => $item) {
            ImportItem::create(array_merge([
                'document_id' => $doc->id,
                'item_no' => $idx + 1,
                'description' => 'Item ' . ($idx + 1),
                'hs_code' => '8452.29.00',
                'quantity' => 10,
                'unit' => 'UNIT',
                'unit_price' => 1000,
                'total_price' => 10000,
                'gross_weight' => 1000,
                'net_weight' => 900,
                'country_of_origin' => 'CN',
                'confidence_score' => 98,
            ], $item));
        }

        return ['batch' => $batch, 'file' => $file, 'doc' => $doc, 'fields' => $createdFields];
    }

    /**
     * T1-R2.5-01 — Complete valid batch documents pass all 10 rules (V01-V10).
     */
    public function test_t1_r2_5_01_complete_valid_batch_documents_pass_all_ten_rules_v01_to_v10(): void
    {
        $this->actingAsRole('R-DOC');
        $this->seedHsCodeWithRegulation('8452.29.00');
        $client = $this->createEligibleClient(90, [
            'npwp' => '0123456780120001',
            'nib' => '912000123456789',
        ]);

        $created = $this->createImportDocumentWithFieldsAndItems(
            $client,
            'INVOICE',
            [
                'bl_number' => 'BL-VALID-V01',
                'gross_weight' => '1000',
                'net_weight' => '900',
                'total_amount' => '10000.00',
                'container_number' => $this->validContainerNumber('MSKU', '907032'),
                'currency' => 'USD',
                'importer_npwp' => '0123456780120001',
                'importer_nib' => '912000123456789',
                'pol' => 'CNSHA',
                'pod' => 'IDTPP',
                'port_of_loading' => 'CNSHA',
                'port_of_discharge' => 'IDTPP',
            ],
            [
                [
                    'description' => 'Industrial Sewing Machine',
                    'hs_code' => '8452.29.00',
                    'total_price' => 10000.00,
                ],
            ]
        );

        // Include matching BL_AWB and PACKING_LIST in same batch for V09/V10 completeness
        $this->createImportDocumentWithFieldsAndItems(
            $client,
            'BL_AWB',
            [
                'bl_number' => 'BL-VALID-V01',
                'pol' => 'CNSHA',
                'pod' => 'IDTPP',
                'port_of_loading' => 'CNSHA',
                'port_of_discharge' => 'IDTPP',
                'importer_npwp' => '0123456780120001',
                'importer_nib' => '912000123456789',
            ],
            [],
            $created['batch']
        );

        RunCrossValidationJob::dispatchSync($created['batch']);

        $validations = ImportValidation::where('document_id', $created['doc']->id)
            ->get()
            ->keyBy('rule_code');

        for ($i = 1; $i <= 10; $i++) {
            $code = sprintf('V%02d', $i);
            $this->assertTrue($validations->has($code), "Rule {$code} must be evaluated and persisted in import_validations.");
            $this->assertTrue((bool) $validations->get($code)->is_passed, "Rule {$code} should pass on valid batch: " . $validations->get($code)->message);
        }

        $review = $this->get(route('core.import.review', $created['doc']->id));
        $review->assertStatus(200);
        $review->assertSee('V10');
    }

    /**
     * T1-R2.5-02 — Valid ISO 6346 check digit (CSQU3054383, MSKU9070323, check-digit=0 edge sum%11==10) passes V04.
     */
    public function test_t1_r2_5_02_valid_iso_6346_containers_including_check_digit_zero_edge_pass_v04(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        // MSKU9070350 has weighted sum 4344 -> 4344 % 11 == 10 -> check digit 0
        $zeroEdge = $this->validContainerNumber('MSKU', '907035');
        $this->assertSame('MSKU9070350', $zeroEdge);

        foreach (['CSQU3054383', 'MSKU9070323', $zeroEdge] as $container) {
            $created = $this->createImportDocumentWithFieldsAndItems($client, 'BL_AWB', [
                'bl_number' => 'BL-ISO-' . $container,
                'container_number' => $container,
            ]);

            RunCrossValidationJob::dispatchSync($created['batch']);

            $v04 = ImportValidation::where('document_id', $created['doc']->id)
                ->where('rule_code', 'V04')
                ->first();

            $this->assertNotNull($v04);
            $this->assertTrue((bool) $v04->is_passed, "Valid ISO 6346 container {$container} must pass V04.");
        }
    }

    /**
     * T1-R2.5-03 — Lartas item with complete required permit passes V08.
     */
    public function test_t1_r2_5_03_lartas_item_with_required_permit_passes_v08(): void
    {
        $this->actingAsRole('R-DOC');
        $this->seedHsCodeWithRegulation('8471.30.20', ['has_lartas' => true], [
            ['required_doc' => 'PI Elektronika Kemendag'],
        ]);
        $client = $this->createEligibleClient();

        $created = $this->createImportDocumentWithFieldsAndItems(
            $client,
            'INVOICE',
            [
                'bl_number' => 'BL-LARTAS-OK',
                'lartas_permit_no' => 'PI-KEMENDAG-2026-001',
                'lartas_permits' => 'PI Elektronika Kemendag: PI-KEMENDAG-2026-001',
            ],
            [
                [
                    'description' => 'Laptop Portabel',
                    'hs_code' => '8471.30.20',
                    'total_price' => 12000.00,
                ],
            ]
        );

        // Also include permit document in the batch
        $this->createImportDocumentWithFieldsAndItems(
            $client,
            'PERIJINAN_LARTAS',
            ['bl_number' => 'BL-LARTAS-OK', 'permit_number' => 'PI-KEMENDAG-2026-001'],
            [],
            $created['batch']
        );

        RunCrossValidationJob::dispatchSync($created['batch']);

        $v08 = ImportValidation::where('document_id', $created['doc']->id)
            ->where('rule_code', 'V08')
            ->first();

        $this->assertNotNull($v08, 'V08 Lartas rule must be evaluated.');
        $this->assertTrue((bool) $v08->is_passed, 'Lartas item with valid permit must pass V08.');
    }

    /**
     * T1-R2.5-04 — Fixing failing field in Split-Review re-evaluates V01-V10 to PASSED.
     */
    public function test_t1_r2_5_04_fixing_invalid_npwp_in_split_review_reevaluates_v07_to_passed(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $created = $this->createImportDocumentWithFieldsAndItems($client, 'INVOICE', [
            'bl_number' => 'BL-FIX-V07',
            'importer_npwp' => '012345678012', // 12 digits (invalid)
        ]);

        RunCrossValidationJob::dispatchSync($created['batch']);

        $v07Before = ImportValidation::where('document_id', $created['doc']->id)
            ->where('rule_code', 'V07')
            ->first();
        $this->assertNotNull($v07Before);
        $this->assertFalse((bool) $v07Before->is_passed);

        $npwpField = $created['fields']['importer_npwp'];

        $updateResponse = $this->postJson(route('core.import.fields.update', $npwpField->id), [
            'corrected_value' => '0123456780120001', // 16 digits (valid)
        ]);
        $updateResponse->assertStatus(200);

        $v07After = ImportValidation::where('document_id', $created['doc']->id)
            ->where('rule_code', 'V07')
            ->first();
        $this->assertNotNull($v07After);
        $this->assertTrue((bool) $v07After->is_passed, 'Updating invalid NPWP via split-review must re-evaluate V07 to PASSED.');
    }

    /**
     * T1-R2.5-05 — Invoice item sum within $0.50 rounding tolerance passes V03.
     */
    public function test_t1_r2_5_05_invoice_item_sum_within_tolerance_passes_v03(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $created = $this->createImportDocumentWithFieldsAndItems(
            $client,
            'INVOICE',
            [
                'bl_number' => 'BL-V03-TOL',
                'total_amount' => '10000.00',
            ],
            [
                ['description' => 'Line 1', 'total_price' => 5000.00],
                ['description' => 'Line 2', 'total_price' => 4999.60],
            ]
        );

        RunCrossValidationJob::dispatchSync($created['batch']);

        $v03 = ImportValidation::where('document_id', $created['doc']->id)
            ->where('rule_code', 'V03')
            ->first();

        $this->assertNotNull($v03);
        $this->assertTrue((bool) $v03->is_passed);
    }

    // =========================================================================
    // FEATURE 15 — R2.6: Surat Kuasa < 30 hari Enforcement BR-03 (5 Tier 1)
    // =========================================================================

    /**
     * T1-R2.6-01 — Create Quotation when client Surat Kuasa valid for 60 days.
     */
    public function test_t1_r2_6_01_create_quotation_succeeds_when_surat_kuasa_valid_for_60_days(): void
    {
        $this->actingAsRole('R-AM');
        $client = $this->createEligibleClient(60);

        $response = $this->post(route('crm.quotations.store'), [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'total_estimate' => 5000000,
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('quotations', ['client_id' => $client->id]);
    }

    /**
     * T1-R2.6-02 — Convert Quotation to Project when Surat Kuasa valid for >= 30 days.
     */
    public function test_t1_r2_6_02_convert_quotation_to_project_succeeds_when_surat_kuasa_valid_45_days(): void
    {
        $user = $this->actingAsRole('R-AM');
        $client = $this->createEligibleClient(45);

        $quotation = Quotation::create([
            'quotation_no' => 'QUO-E2E-' . strtoupper(Str::random(6)),
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(15)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [],
            'subtotal_idr' => 3000000,
            'ppn_idr' => 33000,
            'total_idr' => 3033000,
            'status' => 'SENT',
            'created_by_user_id' => $user->id,
        ]);

        $response = $this->post(route('crm.quotations.convert-to-project', $quotation->id), [
            'nomor_bl_awb' => 'BL-QUO-CONV-01',
            'eta_date' => now()->addDays(5)->toDateString(),
            'jenis_layanan' => 'IMPORT_BC20',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('shipments', [
            'client_id' => $client->id,
            'nomor_bl_awb' => 'BL-QUO-CONV-01',
        ]);
    }

    /**
     * T1-R2.6-03 — Create Shipment directly via POST /core/document/store with Surat Kuasa valid >= 30 days.
     */
    public function test_t1_r2_6_03_create_shipment_directly_succeeds_with_surat_kuasa_90_days(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient(90);

        $response = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-SK-90D',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('shipments', [
            'client_id' => $client->id,
            'nomor_bl_awb' => 'BL-SK-90D',
        ]);
    }

    /**
     * T1-R2.6-04 — Exact boundary: Surat Kuasa expiring in exactly 30 calendar days succeeds.
     */
    public function test_t1_r2_6_04_exact_boundary_surat_kuasa_30_calendar_days_succeeds_for_quotation_and_shipment(): void
    {
        $exact30 = now()->startOfDay()->addDays(30)->toDateString();
        $client = $this->createEligibleClient(30, ['surat_kuasa_expired_at' => $exact30]);

        $this->actingAsRole('R-AM');
        $quoResponse = $this->post(route('crm.quotations.store'), [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'total_estimate' => 4000000,
        ]);
        $quoResponse->assertStatus(302);
        $quoResponse->assertSessionHas('success');
        $this->assertDatabaseHas('quotations', ['client_id' => $client->id]);

        $this->actingAsRole('R-DOC');
        $shpResponse = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-SK-EXACT30',
        ]);
        $shpResponse->assertStatus(302);
        $shpResponse->assertSessionHas('success');
        $this->assertDatabaseHas('shipments', ['nomor_bl_awb' => 'BL-SK-EXACT30']);
    }

    /**
     * T1-R2.6-05 — Renewing expired Surat Kuasa via PUT /crm/clients/{id} unblocks project creation.
     */
    public function test_t1_r2_6_05_renewing_expired_surat_kuasa_unblocks_project_creation(): void
    {
        $client = $this->createEligibleClient(-5, [
            'name' => 'PT RENEW KUASA INDONESIA',
            'surat_kuasa_expired_at' => now()->subDays(5)->toDateString(),
        ]);

        // Blocked initially
        $this->actingAsRole('R-DOC');
        $blockedResponse = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-BEFORE-RENEW',
        ]);
        $this->assertDatabaseMissing('shipments', ['nomor_bl_awb' => 'BL-BEFORE-RENEW']);
        $this->assertTrue(in_array($blockedResponse->status(), [302, 422], true));

        // Renew via PUT /crm/clients/{id}
        $this->actingAsRole('R-AM');
        $renewResponse = $this->put(route('crm.clients.update', $client->id), [
            'name' => $client->name,
            'surat_kuasa_expired_at' => now()->addDays(180)->toDateString(),
        ]);
        $renewResponse->assertStatus(302);

        // Retry project creation succeeds
        $this->actingAsRole('R-DOC');
        $retryResponse = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-AFTER-RENEW',
        ]);
        $retryResponse->assertStatus(302);
        $retryResponse->assertSessionHas('success');
        $this->assertDatabaseHas('shipments', ['nomor_bl_awb' => 'BL-AFTER-RENEW']);
    }
}
