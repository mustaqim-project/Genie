<?php

namespace Tests\Feature\E2E\Tier2;

use App\Jobs\Import\ExtractBatchZipJob;
use App\Jobs\Import\RunCrossValidationJob;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientHsCode;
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
use App\Models\SystemSetting;
use App\Services\Ceisa\CeisaAuthService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\E2E\E2ETestCase;

/**
 * Tier 2 (Boundary, Corner & Negative) E2E Suite for R2.1 - R2.6:
 * Vendor Detail & Client HS RBAC Boundaries, F15 Extraction Fail-Closed & No-Dummy Contract,
 * CEISA HS/Manifest Fail-Closed & RBAC, F15 Zip Bomb & F16 Jump Approval Boundaries,
 * Cross-Document Validation V01-V10 + ISO 6346 Checksum Failures, and BR-03 Surat Kuasa < 30 Days.
 */
class R2CorePpjkIntakeValidationBoundaryTest extends E2ETestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
    }

    // =========================================================================
    // FEATURE 10 — R2.1: Vendor Detail Route & Client HS RBAC (5 Tier 2)
    // =========================================================================

    /**
     * @testdox T2-R2.1-01: Vendor detail with 0 shipments and soft-deleted shipments renders cleanly (HTTP 200)
     */
    public function test_t2_r2_1_01_vendor_detail_with_empty_and_soft_deleted_shipments_renders_cleanly(): void
    {
        $this->actingAsRole('R-DO');

        $emptyVendor = $this->createVendor(['name' => 'PT EMPTY SHIPPING LINE']);
        $emptyResponse = $this->get(route('vendors.show', $emptyVendor->id));
        $emptyResponse->assertStatus(200);
        $emptyResponse->assertSee('PT EMPTY SHIPPING LINE');

        $client = $this->createEligibleClient();
        $softDeletedVendor = $this->createVendor(['name' => 'PT SOFTDELETED SHIPMENT LINE']);
        $deletedShipment = $this->createRealisticShipment($client, $softDeletedVendor, [
            'nomor_bl_awb' => 'BL-SOFTDEL-001',
        ]);
        $deletedShipment->delete();

        $softDeletedResponse = $this->get(route('vendors.show', $softDeletedVendor->id));
        $softDeletedResponse->assertStatus(200);
        $softDeletedResponse->assertSee('PT SOFTDELETED SHIPMENT LINE');
        $softDeletedResponse->assertDontSee('BL-SOFTDEL-001');
    }

    /**
     * @testdox T2-R2.1-02: Unrelated roles (R-FLD, R-CS, R-HR) receive HTTP 403 on /core/client-hs-codes
     */
    public function test_t2_r2_1_02_unrelated_roles_receive_403_on_client_hs_codes(): void
    {
        $client = $this->createEligibleClient();
        $hs = $this->seedHsCodeWithRegulation('8471.30.20');

        foreach (['R-FLD', 'R-CS', 'R-HR'] as $roleCode) {
            $this->actingAsRole($roleCode);

            $this->get(route('core.client-hs-codes.index'))->assertStatus(403);
            $this->getJson(route('core.client-hs-codes.suggest', ['client_id' => $client->id, 'q' => 'laptop']))
                ->assertStatus(403);
            $this->post(route('core.client-hs-codes.store'), [
                'client_id' => $client->id,
                'hs_code_id' => $hs->id,
                'uraian_barang_client' => 'Unauthorized HS Entry',
            ])->assertStatus(403);
        }

        $this->assertDatabaseCount('client_hs_codes', 0);
    }

    /**
     * @testdox T2-R2.1-03: Read-only role R-AM (document.view only) blocked (403) from creating or deleting Client HS Code
     */
    public function test_t2_r2_1_03_read_only_r_am_blocked_from_creating_or_deleting_client_hs_code(): void
    {
        $docUser = $this->createUserWithRole('R-DOC');
        $client = $this->createEligibleClient();
        $hs = $this->seedHsCodeWithRegulation('8452.29.00');

        $entry = ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'Mesin Jahit Industri Tetap',
            'negara_asal_default' => 'CN',
            'created_by_user_id' => $docUser->id,
        ]);

        $this->actingAsRole('R-AM');

        $this->post(route('core.client-hs-codes.store'), [
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'R-AM Mutation Attempt',
        ])->assertStatus(403);

        $this->delete(route('core.client-hs-codes.destroy', $entry->id))->assertStatus(403);

        $this->assertDatabaseHas('client_hs_codes', [
            'id' => $entry->id,
            'deleted_at' => null,
        ]);
    }

    /**
     * @testdox T2-R2.1-04: Invalid HS code format (<8 digits or non-numeric) rejected (422) on POST /core/client-hs-codes
     */
    public function test_t2_r2_1_04_invalid_hs_code_format_rejected_with_422_on_client_hs_codes_store(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $nonNumeric = $this->postJson(route('core.client-hs-codes.store'), [
            'client_id' => $client->id,
            'hs_code_manual' => 'ABC12',
            'hs_code' => 'ABC12',
            'uraian_barang_client' => 'Invalid Non-Numeric HS',
        ]);
        $nonNumeric->assertStatus(422);

        $tooShort = $this->postJson(route('core.client-hs-codes.store'), [
            'client_id' => $client->id,
            'hs_code_manual' => '847130',
            'hs_code' => '847130',
            'uraian_barang_client' => 'Invalid 6-Digit HS',
        ]);
        $tooShort->assertStatus(422);

        $this->assertDatabaseCount('client_hs_codes', 0);
    }

    /**
     * @testdox T2-R2.1-05: Non-existent vendor UUID returns HTTP 404 on GET /vendors/{invalidId}
     */
    public function test_t2_r2_1_05_non_existent_vendor_uuid_returns_404(): void
    {
        $this->actingAsRole('R-DO');

        $response = $this->get(route('vendors.show', '00000000-0000-0000-0000-000000000000'));
        $response->assertStatus(404);
    }

    // =========================================================================
    // FEATURE 11 — R2.2: F15 Extraction & No-Dummy Contract (5 Tier 2)
    // =========================================================================

    /**
     * @testdox T2-R2.2-01: AI mode enabled + API returns 500 fails explicitly with zero dummy payload
     */
    public function test_t2_r2_2_01_ai_mode_api_500_returns_explicit_error_and_zero_dummy_payload(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        SystemSetting::set('ai_enabled', '1', 'ai');
        $this->fakeOpenAi([
            '*/chat/completions*' => Http::response(['error' => ['message' => 'Upstream LLM 500']], 500),
        ]);

        $pdfForParse = $this->makeFakePdfUpload('ai_fail_parse.pdf', 'COMMERCIAL INVOICE ATTACHMENT');
        $parseResponse = $this->postJson(route('core.document.parse-documents'), [
            'invoice_file' => $pdfForParse,
            'type' => 'IMPORT',
            'use_ai' => true,
        ]);

        $parseBody = $parseResponse->getContent() ?: '';
        $this->assertStringNotContainsString('WEIFANG SINO-TRUST', $parseBody);
        $this->assertStringNotContainsString('EVER VIM', $parseBody);
        $this->assertStringNotContainsString('EGSU9374000', $parseBody);
        $this->assertStringNotContainsString('487940.90', $parseBody);
        $this->assertStringNotContainsString('PT. JINDI MATERIAL INDONESIA', $parseBody);

        $isExplicitParseError = $parseResponse->status() >= 400
            || ($parseResponse->json('status') === 'error')
            || ($parseResponse->json('success') === false);
        $this->assertTrue(
            $isExplicitParseError,
            "parse-documents must fail explicitly when AI mode is active and API returns HTTP 500. Got HTTP {$parseResponse->status()}."
        );

        $pdfForBatch = $this->makeFakePdfUpload('ai_fail_batch.pdf', 'COMMERCIAL INVOICE ATTACHMENT');
        $batchResponse = $this->post(route('core.import.store'), [
            'files' => [$pdfForBatch],
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'use_ai' => '1',
        ]);

        $batch = ImportBatch::latest('created_at')->first();
        $this->assertNotNull($batch);

        $fieldValues = ImportField::whereIn(
            'document_id',
            ImportDocument::where('batch_id', $batch->id)->pluck('id')
        )->pluck('original_value')->implode(' ');

        foreach (['WEIFANG SINO-TRUST', 'EVER VIM', 'EGSU9374000', '487940.90'] as $dummy) {
            $this->assertStringNotContainsString($dummy, $fieldValues);
        }

        $this->assertTrue(
            $batch->status === 'FAILED'
                || $batchResponse->status() >= 400
                || session()->has('error'),
            "Batch import with AI enabled and HTTP 500 must fail explicitly (FAILED status or error). Got batch status '{$batch->status}'."
        );
    }

    /**
     * @testdox T2-R2.2-02: Unrecognized "PT. UNKNOWN DUMMY XYZ" in PDF does NOT auto-create Client row
     */
    public function test_t2_r2_2_02_unrecognized_company_name_does_not_auto_create_client_row(): void
    {
        $this->actingAsRole('R-DOC');

        Config::set('ai.api_key', '');
        Config::set('ai.endpoint', '');
        SystemSetting::set('ai_api_key', '', 'ai');
        SystemSetting::set('ai_endpoint', '', 'ai');
        SystemSetting::set('ai_enabled', '0', 'ai');

        $initialClientCount = Client::count();

        $pdf = $this->makeMultiLinePdfUpload('unknown_importer.pdf', [
            'COMMERCIAL INVOICE',
            'INVOICE NO: INV-XYZ-01',
            'BL NO: BL-XYZ-01',
            'IMPORTER:',
            'PT. UNKNOWN DUMMY XYZ',
            'TOTAL AMOUNT: USD 8500.00',
        ]);

        $response = $this->postJson(route('core.document.parse-documents'), [
            'invoice_file' => $pdf,
            'type' => 'IMPORT',
            'use_ai' => false,
        ]);

        $response->assertStatus(200);
        $this->assertNull($response->json('data.client_id'), 'Unrecognized importer must remain unmatched (null client_id) for manual selection.');
        $this->assertSame($initialClientCount, Client::count(), 'Unrecognized importer must NOT auto-create any Client row.');
        $this->assertDatabaseMissing('clients', ['name' => 'PT. UNKNOWN DUMMY XYZ']);
        $this->assertDatabaseMissing('clients', ['name' => 'PT. JINDI MATERIAL INDONESIA']);
    }

    /**
     * @testdox T2-R2.2-03: Blank image-only PDF without OCR text does NOT silently assign $clients->first()
     */
    public function test_t2_r2_2_03_blank_pdf_without_text_does_not_silently_assign_first_client(): void
    {
        $this->actingAsRole('R-DOC');

        Config::set('ai.api_key', '');
        Config::set('ai.endpoint', '');
        SystemSetting::set('ai_api_key', '', 'ai');
        SystemSetting::set('ai_endpoint', '', 'ai');
        SystemSetting::set('ai_enabled', '0', 'ai');

        $unrelatedFirstClient = $this->createEligibleClient(90, ['name' => 'PT UNRELATED FIRST CLIENT']);
        $blankPdf = $this->makeBlankPdfUpload('blank_scan.pdf');

        $parseResponse = $this->postJson(route('core.document.parse-documents'), [
            'invoice_file' => $blankPdf,
            'type' => 'IMPORT',
            'use_ai' => false,
        ]);

        $parseResponse->assertStatus(200);
        $this->assertNull(
            $parseResponse->json('data.client_id'),
            'Blank PDF must NOT silently bind to unrelated first Client in database.'
        );
        $this->assertNotSame($unrelatedFirstClient->id, $parseResponse->json('data.client_id'));

        $blankPdfBatch = $this->makeBlankPdfUpload('blank_scan_batch.pdf');
        $this->post(route('core.import.store'), [
            'files' => [$blankPdfBatch],
            'type' => 'IMPORT',
        ]);

        $batch = ImportBatch::latest('created_at')->first();
        $this->assertNotNull($batch);
        $this->assertNull($batch->client_id, 'Batch created from blank PDF without client_id must stay null.');
        $this->assertDatabaseMissing('shipments', ['client_id' => $unrelatedFirstClient->id]);
    }

    /**
     * @testdox T2-R2.2-04: AI returning empty or malformed {} payload fails cleanly without dummy injection
     */
    public function test_t2_r2_2_04_malformed_empty_ai_response_fails_cleanly_without_dummy_injection(): void
    {
        $this->actingAsRole('R-DOC');

        SystemSetting::set('ai_enabled', '1', 'ai');
        $this->fakeOpenAi(['bundle' => []]);

        $pdf = $this->makeFakePdfUpload('malformed_ai.pdf', 'COMMERCIAL INVOICE ATTACHMENT');

        $response = $this->postJson(route('core.document.parse-documents'), [
            'invoice_file' => $pdf,
            'type' => 'IMPORT',
            'use_ai' => true,
        ]);

        $body = $response->getContent() ?: '';
        foreach (['WEIFANG SINO-TRUST', 'EVER VIM', 'EGSU9374000', 'MV WAN HAI 315', 'PT. JINDI MATERIAL INDONESIA'] as $dummy) {
            $this->assertStringNotContainsString($dummy, $body);
        }

        $isFailure = $response->status() >= 400
            || ($response->json('status') === 'error')
            || ($response->json('success') === false);
        $this->assertTrue(
            $isFailure,
            "Empty/malformed '{}' AI response must fail explicitly without dummy injection. Got HTTP {$response->status()}."
        );
    }

    /**
     * @testdox T2-R2.2-05: POST /core/document/{id}/sync-from-docs fails cleanly when shipment has 0 uploaded docs
     */
    public function test_t2_r2_2_05_sync_from_docs_with_zero_uploaded_documents_fails_cleanly_without_mutating_shipment(): void
    {
        $user = $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();

        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $user->id,
            'nomor_bl_awb' => 'BL-UNCHANGED-SYNC',
            'nama_kapal' => 'MV ORIGINAL UNCHANGED',
            'total_nilai_valuta' => 12345.00,
        ]);

        $response = $this->post(route('core.document.sync-from-docs', $shipment->id));

        $this->assertTrue(
            $response->status() === 422 || ($response->status() === 302 && session()->has('error')),
            "sync-from-docs with 0 uploaded docs must fail cleanly (422 or redirect with error flash). Got HTTP {$response->status()}."
        );
        $response->assertSessionMissing('success');

        $shipment->refresh();
        $this->assertSame('BL-UNCHANGED-SYNC', $shipment->nomor_bl_awb);
        $this->assertSame('MV ORIGINAL UNCHANGED', $shipment->nama_kapal);
        $this->assertEquals(12345.00, (float) $shipment->total_nilai_valuta);
    }

    // =========================================================================
    // FEATURE 12 — R2.3: CEISA HS/Manifest & Fail-Closed Config (5 Tier 2)
    // =========================================================================

    /**
     * @testdox T2-R2.3-01: CEISA_MOCK_MODE=false with missing credentials fails closed (zero PasswordCeisa123! or mock fallback)
     */
    public function test_t2_r2_3_01_ceisa_live_mode_missing_credentials_fails_closed(): void
    {
        $this->actingAsRole('R-ADM');

        Config::set('ceisa.api.mock_mode', false);
        Config::set('ceisa.api.read_only', false);
        Config::set('ceisa.api.username', '');
        Config::set('ceisa.api.password', '');
        Config::set('ceisa.api.api_key', '');
        Cache::flush();
        $this->app->forgetInstance(CeisaAuthService::class);

        $authService = app(CeisaAuthService::class);
        $this->assertTrue(
            method_exists($authService, 'isMockMode') && (new \ReflectionMethod($authService, 'isMockMode'))->isPublic(),
            'CeisaAuthService::isMockMode() must be publicly callable.'
        );
        $this->assertFalse($authService->isMockMode());

        $testAuthResponse = $this->post(route('config.test-auth'));
        $this->assertTrue(
            in_array($testAuthResponse->status(), [422, 503], true)
                || ($testAuthResponse->status() === 302 && session()->has('error')),
            "POST /config/test-auth with missing live CEISA credentials must fail closed. Got HTTP {$testAuthResponse->status()}."
        );
        $testAuthResponse->assertSessionMissing('success');

        Http::assertNothingSent();

        $this->actingAsRole('R-DOC-SPV');
        $doc = $this->createCeisaDocument(['status' => 'DRAFT']);
        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $this->createRealisticShipment($client, $vendor, ['ceisa_document_id' => $doc->id]);

        $submitResponse = $this->post(route('bc20.submit', $doc->id));
        $this->assertTrue(
            in_array($submitResponse->status(), [422, 503], true)
                || ($submitResponse->status() === 302 && session()->has('error')),
            "BC20 submit with missing live CEISA credentials must fail closed. Got HTTP {$submitResponse->status()}."
        );
        $this->assertSame('DRAFT', $doc->fresh()->status);

        Http::assertNotSent(function ($request) {
            return str_contains($request->body(), 'PasswordCeisa123!');
        });
    }

    /**
     * @testdox T2-R2.3-02: Unmatched obscure commodity does NOT return hardcoded 15111000 or 84522900
     */
    public function test_t2_r2_3_02_unmatched_commodity_does_not_return_hardcoded_15111000_or_84522900(): void
    {
        $user = $this->actingAsRole('R-DOC');
        Config::set('ai.api_key', '');
        Config::set('ai.endpoint', '');
        SystemSetting::set('ai_api_key', '', 'ai');
        SystemSetting::set('ai_endpoint', '', 'ai');
        SystemSetting::set('ai_enabled', '0', 'ai');

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $user->id,
        ]);

        $detectResponse = $this->postJson(route('core.document.detect-hs', $shipment->id), [
            'raw_text' => '1 | Unclassified Quantum Flux 999 | | 10 | 500 | 1000',
        ]);

        $detectBody = $detectResponse->getContent() ?: '';
        $this->assertStringNotContainsString('15111000', $detectBody);
        $this->assertStringNotContainsString('84522900', $detectBody);
        $this->assertStringNotContainsString('8452.29.00', $detectBody);

        foreach ($shipment->items()->get() as $item) {
            $clean = str_replace(['.', ' '], '', (string) $item->kode_hs);
            $this->assertNotSame('15111000', $clean);
            $this->assertNotSame('84522900', $clean);
        }

        $recommendResponse = $this->postJson(route('ceisa.hs-recommend'), [
            'description' => 'Unclassified Quantum Flux 999',
            'direction' => 'IMPORT',
        ]);
        $recBody = $recommendResponse->getContent() ?: '';
        $this->assertStringNotContainsString('15111000', $recBody);
        $this->assertStringNotContainsString('84522900', $recBody);
    }

    /**
     * @testdox T2-R2.3-03: PIB generation without BC 1.1 or freight does NOT inject 004567, 1200.00, 150.00, or TEMU1234567
     */
    public function test_t2_r2_3_03_pib_generation_without_bc11_or_freight_does_not_inject_hardcoded_defaults(): void
    {
        $user = $this->actingAsRole('R-DOC');
        $this->fakeCeisa([
            'config' => ['mock_mode' => false, 'read_only' => false],
            'apis-gw.beacukai.go.id/v1/openapi/manifes/*' => Http::response(['status' => 'not_found', 'data' => null], 404),
        ]);

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $user->id,
            'nomor_kontainer' => null,
            'total_nilai_valuta' => 10000.00,
        ]);

        $shipment->items()->create([
            'nomor_urut' => 1,
            'uraian_barang' => 'Seamless Steel Pipe',
            'kode_hs' => '7304.19.00',
            'negara_asal' => 'CN',
            'jumlah_kemasan' => 20,
            'jenis_kemasan' => 'PKGS',
            'berat_netto' => 900.00,
            'berat_bruto' => 1000.00,
            'nilai_fob' => 10000.00,
        ]);

        $response = $this->postJson(route('core.document.generate-pib-peb.post', $shipment->id));

        if ($response->status() === 200) {
            $doc = CeisaDocument::find($shipment->fresh()->ceisa_document_id);
            $this->assertNotNull($doc);
            $payload = $doc->raw_payload ?? [];
            $this->assertNotSame('004567', $doc->nomor_bc11);
            $this->assertNotSame('004567', $payload['nomorBc11'] ?? null);
            $this->assertNotEquals(1200.00, (float) ($payload['freight'] ?? 0));
            $this->assertNotEquals(150.00, (float) ($payload['asuransi'] ?? 0));
            $this->assertNotSame('TEMU1234567', $payload['kontainer'][0]['nomorKontainer'] ?? null);
        } else {
            $this->assertTrue(in_array($response->status(), [422, 400], true));
        }
    }

    /**
     * @testdox T2-R2.3-04: R-DOC (lacks ceisa.submit) blocked (403) from submitting BC 2.0/3.0 to CEISA (BR-04)
     */
    public function test_t2_r2_3_04_r_doc_blocked_403_from_submitting_bc20_and_ceisa(): void
    {
        $docUser = $this->actingAsRole('R-DOC');
        Config::set('ceisa.api.mock_mode', true);
        Config::set('ceisa.api.read_only', false);

        $doc = $this->createCeisaDocument([
            'status' => 'DRAFT',
            'raw_payload' => ['nomorAju' => '04032001234520261128000099', 'kodeDokumen' => '20'],
        ]);
        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $docUser->id,
            'ceisa_document_id' => $doc->id,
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

        $this->post(route('bc20.submit', $doc->id))->assertStatus(403);
        $this->post(route('core.document.submit-ceisa', $shipment->id))->assertStatus(403);
        $this->assertSame('DRAFT', $doc->fresh()->status);
    }

    /**
     * @testdox T2-R2.3-05: CEISA gateway HTTP 500 during submit sets SUBMISSION_PENDING_RETRY without destroying project
     */
    public function test_t2_r2_3_05_ceisa_gateway_http_500_sets_submission_pending_retry_without_destroying_project(): void
    {
        $this->actingAsRole('R-DOC-SPV');
        $this->fakeCeisa([
            'config' => ['mock_mode' => false, 'read_only' => false],
            'apis-gw.beacukai.go.id/v2/openapi/document*' => Http::response(['error' => 'CEISA Gateway Down'], 500),
        ]);

        $compliantPayload = \App\Services\Ceisa\DocumentBC20Service::buildPayload([
            'nomor_aju' => '04032001234520261128000077',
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
            'invoice_no' => 'INV-E2E-077',
            'invoice_date' => '2026-11-20',
            'bl_no' => 'BL-E2E-077',
            'nama_sarana_pengangkut' => 'MV OCEAN RETRY',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '012345',
            'tanggal_bc11' => '2026-11-25',
            'pos_bc11' => '0012',
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'KOMPONEN ELEKTRONIK', 'fob' => 10000, 'netto' => 1800],
            ],
        ]);

        $doc = $this->createCeisaDocument([
            'status' => 'DRAFT',
            'raw_payload' => $compliantPayload,
        ]);
        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, ['ceisa_document_id' => $doc->id]);

        $response = $this->post(route('bc20.submit', $doc->id));
        $this->assertLessThan(500, $response->status());

        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'deleted_at' => null]);
        $this->assertSame('SUBMISSION_PENDING_RETRY', $doc->fresh()->status);
    }

    // =========================================================================
    // FEATURE 13 — R2.4: F15 Async Queue Jobs & F16 Jump Approval (5 Tier 2)
    // =========================================================================

    /**
     * @testdox T2-R2.4-01: Zip Bomb (>100:1 compression ratio or depth >2) rejected cleanly with status FAILED
     */
    public function test_t2_r2_4_01_zip_bomb_high_ratio_and_deep_nesting_rejected_cleanly(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        // 1MB repeating 'A' compresses to ~1KB -> ratio > 500:1 (> 100:1 threshold) without causing OOM
        $highRatioZip = $this->makeFakeZipUpload('zip_bomb_ratio.zip', [
            'bomb_payload.pdf' => str_repeat('A', 1024 * 1024),
        ]);

        $respRatio = $this->post(route('core.import.store'), [
            'files' => [$highRatioZip],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ]);

        $this->assertNotSame(500, $respRatio->status(), 'Zip Bomb upload must fail cleanly without HTTP 500/OOM.');
        $batchRatio = ImportBatch::latest('created_at')->first();
        $this->assertNotNull($batchRatio);
        $this->assertSame('FAILED', $batchRatio->status);
        $this->assertSame(0, ImportDocument::where('batch_id', $batchRatio->id)->count());

        // Depth > 2 traversal archive
        $deepZip = $this->makeFakeZipUpload('zip_deep_nested.zip', [
            'lvl1/lvl2/lvl3/lvl4/nested.pdf' => $this->makeFakePdfBytes('COMMERCIAL INVOICE DEEP'),
        ]);

        $respDeep = $this->post(route('core.import.store'), [
            'files' => [$deepZip],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ]);

        $this->assertNotSame(500, $respDeep->status());
        $batchDeep = ImportBatch::where('id', '!=', $batchRatio->id)->latest('created_at')->first();
        $this->assertNotNull($batchDeep);
        $this->assertSame('FAILED', $batchDeep->status);
    }

    /**
     * @testdox T2-R2.4-02: split_review.blade.php never renders /core/import/jump/new and POST /core/import/jump/new returns 404
     */
    public function test_t2_r2_4_02_split_review_never_renders_or_posts_jump_new(): void
    {
        $user = $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $batch = ImportBatch::create([
            'batch_no' => 'BATCH-JMPNEW-' . strtoupper(Str::random(5)),
            'uploaded_by_id' => $user->id,
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status' => 'DRAFT',
            'total_files' => 1,
            'processed_files' => 1,
            'success_count' => 1,
        ]);

        $pdfPath = 'import_batches/' . $batch->id . '/unlinked.pdf';
        Storage::disk('private')->put($pdfPath, $this->makeFakePdfBytes('INVOICE UNLINKED'));

        $file = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => 'unlinked.pdf',
            'file_path' => $pdfPath,
            'file_size_kb' => 8,
            'file_hash' => hash('sha256', 'unlinked-' . Str::random(8)),
            'mime_type' => 'application/pdf',
            'detected_type' => 'INVOICE',
            'type_confidence' => 95,
            'status' => 'READY',
        ]);

        $doc = ImportDocument::create([
            'file_id' => $file->id,
            'batch_id' => $batch->id,
            'shipment_id' => null,
            'document_type' => 'INVOICE',
            'review_status' => 'PENDING',
        ]);

        $reviewResponse = $this->get(route('core.import.review', $doc->id));
        $reviewResponse->assertStatus(200);
        $reviewResponse->assertDontSee('/core/import/jump/new');

        $jumpNewResponse = $this->post('/core/import/jump/new', [
            'target_stage' => 'DO_PROCESSING',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => 'Attempt posting to invalid literal new ID',
        ]);
        $jumpNewResponse->assertStatus(404);
    }

    /**
     * @testdox T2-R2.4-03: R-DOC (non-supervisor) blocked (403) from approving ProjectJumpRequest (FR-JMP-01)
     */
    public function test_t2_r2_4_03_r_doc_blocked_403_from_approving_project_jump_request(): void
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

        $this->post(route('core.import.jump', $shipment->id), [
            'target_stage' => 'BILLING_ISSUED',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => 'Need SPV approval before jump',
        ])->assertStatus(302);

        $jumpReq = ProjectJumpRequest::where('shipment_id', $shipment->id)
            ->where('to_stage', 'BILLING_ISSUED')
            ->first();
        $this->assertNotNull($jumpReq);
        $this->assertSame('PENDING', $jumpReq->status);

        $approveUrl = Route::has('core.import.jump-requests.approve')
            ? route('core.import.jump-requests.approve', $jumpReq->id, false)
            : "/core/import/jump-requests/{$jumpReq->id}/approve";

        $this->post($approveUrl)->assertStatus(403);
        $this->assertSame('PENDING', $jumpReq->fresh()->status);
    }

    /**
     * @testdox T2-R2.4-04: Duplicate SHA-256 PDF uploaded twice is flagged/handled without crashing worker
     */
    public function test_t2_r2_4_04_duplicate_sha256_pdf_flagged_and_handled_without_crash(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $identicalBytes = $this->makeFakePdfBytes("COMMERCIAL INVOICE NO: INV-DUP-01\nBL# BL-DUP-01\nTOTAL AMOUNT: USD 5000");
        $expectedHash = hash('sha256', $identicalBytes);

        $path1 = $this->createTempUploadPath('dup1_', 'dup_invoice.pdf');
        file_put_contents($path1, $identicalBytes);
        $file1 = new \Illuminate\Http\UploadedFile($path1, 'dup_invoice.pdf', 'application/pdf', null, true);

        $resp1 = $this->post(route('core.import.store'), [
            'files' => [$file1],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ]);
        $resp1->assertStatus(302);

        $path2 = $this->createTempUploadPath('dup2_', 'dup_invoice_copy.pdf');
        file_put_contents($path2, $identicalBytes);
        $file2 = new \Illuminate\Http\UploadedFile($path2, 'dup_invoice_copy.pdf', 'application/pdf', null, true);

        $resp2 = $this->post(route('core.import.store'), [
            'files' => [$file2],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ]);
        $this->assertTrue(in_array($resp2->status(), [200, 302], true));

        $files = ImportFile::where('file_hash', $expectedHash)->orderBy('created_at')->get();
        $this->assertCount(2, $files);
        $this->assertSame('DUPLICATE', $files->last()->status);
    }

    /**
     * @testdox T2-R2.4-05: Jump request without mandatory reason or invalid target_stage rejected (422)
     */
    public function test_t2_r2_4_05_jump_request_missing_reason_or_invalid_target_stage_rejected(): void
    {
        $this->seedStagePrerequisites();
        $docUser = $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'created_by_user_id' => $docUser->id,
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        $missingReasonResp = $this->postJson(route('core.import.jump', $shipment->id), [
            'target_stage' => 'DO_PROCESSING',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => '',
        ]);
        $missingReasonResp->assertStatus(422)->assertJsonValidationErrors(['reason']);

        $invalidStageResp = $this->postJson(route('core.import.jump', $shipment->id), [
            'target_stage' => 'NON_EXISTENT_STAGE_XYZ',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => 'Testing invalid stage validation',
        ]);
        $this->assertTrue(
            $invalidStageResp->status() === 422 || ($invalidStageResp->status() === 302 && session()->has('error')),
            "Invalid target_stage must be rejected. Got HTTP {$invalidStageResp->status()}."
        );

        $this->assertDatabaseCount('project_jump_requests', 0);
        $this->assertSame('DOC_COLLECTING', $shipment->fresh()->status_tahap);
    }

    // =========================================================================
    // FEATURE 14 — R2.5: Cross-Document Validation V01-V10 + ISO 6346 (5 Tier 2)
    // =========================================================================

    /**
     * @testdox T2-R2.5-01: Wrong ISO 6346 check digit (MSKU9070329 vs MSKU9070323) fails V04
     */
    public function test_t2_r2_5_01_wrong_iso_6346_check_digit_fails_v04(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        // MSKU9070323 is valid; MSKU9070329 matches ^[A-Z]{4}[0-9]{7}$ but fails mod-11 check digit
        $created = $this->buildImportDocument($client, 'BL_AWB', [
            'bl_number' => 'BL-BAD-ISO',
            'container_number' => 'MSKU9070329',
        ]);

        RunCrossValidationJob::dispatchSync($created['batch']);

        $v04 = ImportValidation::where('document_id', $created['doc']->id)
            ->where('rule_code', 'V04')
            ->first();

        $this->assertNotNull($v04);
        $this->assertFalse((bool) $v04->is_passed, 'Container MSKU9070329 with wrong ISO 6346 check digit must fail V04.');
        $this->assertMatchesRegularExpression('/6346|check|digit|checksum/i', (string) $v04->message);
    }

    /**
     * @testdox T2-R2.5-02: Lartas item missing required permit fails V08 (BLOCKING)
     */
    public function test_t2_r2_5_02_lartas_item_missing_permit_fails_v08_as_blocking(): void
    {
        $this->actingAsRole('R-DOC');
        $this->seedHsCodeWithRegulation('8471.30.20', ['has_lartas' => true], [
            ['required_doc' => 'PI Elektronika Kemendag'],
        ]);
        $client = $this->createEligibleClient();

        $created = $this->buildImportDocument(
            $client,
            'INVOICE',
            ['bl_number' => 'BL-LARTAS-MISSING'],
            [
                [
                    'description' => 'Laptop Portabel Tanpa Izin',
                    'hs_code' => '8471.30.20',
                    'total_price' => 10000.00,
                ],
            ]
        );

        RunCrossValidationJob::dispatchSync($created['batch']);

        $v08 = ImportValidation::where('document_id', $created['doc']->id)
            ->where('rule_code', 'V08')
            ->first();

        $this->assertNotNull($v08, 'V08 Lartas rule must be evaluated.');
        $this->assertFalse((bool) $v08->is_passed, 'Lartas HS code without permit must fail V08.');
        $this->assertSame('BLOCKING', strtoupper((string) $v08->severity));
    }

    /**
     * @testdox T2-R2.5-03: Mismatched POL/POD across Invoice (IDSUB) and B/L (IDTPP) fails V09
     */
    public function test_t2_r2_5_03_mismatched_pol_pod_across_invoice_and_bl_fails_v09(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $invoice = $this->buildImportDocument($client, 'INVOICE', [
            'bl_number' => 'BL-PORT-MISMATCH',
            'pol' => 'CNSHA',
            'pod' => 'IDSUB',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDSUB',
        ]);

        $this->buildImportDocument($client, 'BL_AWB', [
            'bl_number' => 'BL-PORT-MISMATCH',
            'pol' => 'CNSHA',
            'pod' => 'IDTPP',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDTPP',
        ], [], $invoice['batch']);

        RunCrossValidationJob::dispatchSync($invoice['batch']);

        $v09 = ImportValidation::where('document_id', $invoice['doc']->id)
            ->where('rule_code', 'V09')
            ->first();

        $this->assertNotNull($v09, 'V09 Port Consistency rule must be evaluated.');
        $this->assertFalse((bool) $v09->is_passed, 'Mismatched POD (IDSUB vs IDTPP) must fail V09.');
    }

    /**
     * @testdox T2-R2.5-04: Missing importer NIB / license completeness fails V10 (BLOCKING)
     */
    public function test_t2_r2_5_04_missing_importer_nib_and_license_fails_v10_as_blocking(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient(90, [
            'nib' => null,
        ]);

        $created = $this->buildImportDocument($client, 'INVOICE', [
            'bl_number' => 'BL-NO-NIB',
            'importer_npwp' => '0123456780120001',
        ]);

        RunCrossValidationJob::dispatchSync($created['batch']);

        $v10 = ImportValidation::where('document_id', $created['doc']->id)
            ->where('rule_code', 'V10')
            ->first();

        $this->assertNotNull($v10, 'V10 Import/Export License & Entity Completeness rule must be evaluated.');
        $this->assertFalse((bool) $v10->is_passed, 'Missing importer NIB/license completeness must fail V10.');
        $this->assertSame('BLOCKING', strtoupper((string) $v10->severity));
    }

    /**
     * @testdox T2-R2.5-05: Conflicting B/L (V01), net>gross (V02), 6-digit HS (V05), unknown currency (V06), 14-digit NPWP (V07)
     */
    public function test_t2_r2_5_05_conflicting_bl_weight_hs_currency_and_npwp_fail_v01_v02_v05_v06_v07(): void
    {
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        $inv = $this->buildImportDocument(
            $client,
            'INVOICE',
            [
                'bl_number' => 'BL-CONFLICT-AAA',
                'gross_weight' => '800',
                'net_weight' => '950', // net > gross -> V02 fail
                'currency' => 'ZZZ',   // unknown currency -> V06 fail
                'importer_npwp' => '01234567890123', // 14 digits -> V07 fail
            ],
            [
                [
                    'description' => 'Incomplete HS Item',
                    'hs_code' => '845229', // 6 digits -> V05 fail
                    'total_price' => 5000.00,
                ],
            ]
        );

        $this->buildImportDocument($client, 'BL_AWB', [
            'bl_number' => 'BL-CONFLICT-BBB', // conflicting B/L -> V01 fail
        ], [], $inv['batch']);

        RunCrossValidationJob::dispatchSync($inv['batch']);

        $validations = ImportValidation::where('document_id', $inv['doc']->id)
            ->get()
            ->keyBy('rule_code');

        foreach (['V01', 'V02', 'V05', 'V06', 'V07'] as $ruleCode) {
            $this->assertTrue($validations->has($ruleCode), "Rule {$ruleCode} must be persisted in import_validations.");
            $this->assertFalse((bool) $validations->get($ruleCode)->is_passed, "Rule {$ruleCode} must fail on invalid input.");
        }
    }

    // =========================================================================
    // FEATURE 15 — R2.6: Surat Kuasa < 30 hari Enforcement BR-03 (5 Tier 2)
    // =========================================================================

    /**
     * @testdox T2-R2.6-01: Exact boundary failure — Surat Kuasa expiring in 29 calendar days rejected across all 3 paths (BR-03)
     */
    public function test_t2_r2_6_01_exact_boundary_29_days_surat_kuasa_rejected_across_all_3_paths(): void
    {
        $day29 = now()->startOfDay()->addDays(29)->toDateString();
        $client = $this->createEligibleClient(29, ['surat_kuasa_expired_at' => $day29]);

        // Path 1: POST /crm/quotations/store
        $amUser = $this->actingAsRole('R-AM');
        $quoStoreResp = $this->post(route('crm.quotations.store'), [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'total_estimate' => 5000000,
        ]);
        $this->assertRejectedWithNoSuccess($quoStoreResp);
        $this->assertDatabaseCount('quotations', 0);

        // Path 2: POST /crm/quotations/{id}/convert-to-project
        $existingQuotation = $this->createSeededQuotation($client, $amUser);
        $convertResp = $this->post(route('crm.quotations.convert-to-project', $existingQuotation->id), [
            'nomor_bl_awb' => 'BL-SK29-CONV',
            'eta_date' => now()->addDays(5)->toDateString(),
            'jenis_layanan' => 'IMPORT_BC20',
        ]);
        $this->assertRejectedWithNoSuccess($convertResp);
        $this->assertDatabaseCount('shipments', 0);

        // Path 3: POST /core/document/store
        $this->actingAsRole('R-DOC');
        $docStoreResp = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-SK29-DIRECT',
        ]);
        $this->assertRejectedWithNoSuccess($docStoreResp);
        $this->assertDatabaseCount('shipments', 0);
    }

    /**
     * @testdox T2-R2.6-02: Null surat_kuasa_expired_at rejected on quotation store, convert-to-project, and document store
     */
    public function test_t2_r2_6_02_null_surat_kuasa_rejected_across_all_3_paths(): void
    {
        $client = $this->createEligibleClient(90, ['surat_kuasa_expired_at' => null]);

        $amUser = $this->actingAsRole('R-AM');
        $quoStoreResp = $this->post(route('crm.quotations.store'), [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'total_estimate' => 4500000,
        ]);
        $this->assertRejectedWithNoSuccess($quoStoreResp);
        $this->assertDatabaseCount('quotations', 0);

        $existingQuotation = $this->createSeededQuotation($client, $amUser);
        $convertResp = $this->post(route('crm.quotations.convert-to-project', $existingQuotation->id), [
            'nomor_bl_awb' => 'BL-SKNULL-CONV',
            'eta_date' => now()->addDays(5)->toDateString(),
            'jenis_layanan' => 'IMPORT_BC20',
        ]);
        $this->assertRejectedWithNoSuccess($convertResp);
        $this->assertDatabaseCount('shipments', 0);

        $this->actingAsRole('R-DOC');
        $docStoreResp = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-SKNULL-DIRECT',
        ]);
        $this->assertRejectedWithNoSuccess($docStoreResp);
        $this->assertDatabaseCount('shipments', 0);
    }

    /**
     * @testdox T2-R2.6-03: Expired surat_kuasa_expired_at (yesterday) rejected on quotation & direct shipment creation
     */
    public function test_t2_r2_6_03_expired_surat_kuasa_yesterday_rejected(): void
    {
        $yesterday = now()->subDay()->toDateString();
        $client = $this->createEligibleClient(-1, ['surat_kuasa_expired_at' => $yesterday]);

        $this->actingAsRole('R-AM');
        $quoResp = $this->post(route('crm.quotations.store'), [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'total_estimate' => 3500000,
        ]);
        $this->assertRejectedWithNoSuccess($quoResp);
        $this->assertDatabaseCount('quotations', 0);

        $this->actingAsRole('R-DOC');
        $docResp = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-SK-YESTERDAY',
        ]);
        $this->assertRejectedWithNoSuccess($docResp);
        $this->assertDatabaseCount('shipments', 0);
    }

    /**
     * @testdox T2-R2.6-04: Quotation created at day 40, later drops to day 20 before convert-to-project -> conversion blocked
     */
    public function test_t2_r2_6_04_quotation_created_at_day_40_blocked_when_converted_at_day_20(): void
    {
        $amUser = $this->actingAsRole('R-AM');
        $client = $this->createEligibleClient(40, [
            'surat_kuasa_expired_at' => now()->startOfDay()->addDays(40)->toDateString(),
        ]);

        $createResp = $this->post(route('crm.quotations.store'), [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'total_estimate' => 6000000,
        ]);
        $createResp->assertStatus(302);
        $createResp->assertSessionHas('success');

        $quotation = Quotation::where('client_id', $client->id)->first();
        $this->assertNotNull($quotation);

        $this->travel(20)->days();
        // Simulate a fresh login 20 days later so weekly Monday session-reset middleware does not intercept
        $this->flushSession();
        $this->actingAs($amUser);

        $convertResp = $this->post(route('crm.quotations.convert-to-project', $quotation->id), [
            'nomor_bl_awb' => 'BL-TRAVEL-20D',
            'eta_date' => now()->addDays(5)->toDateString(),
            'jenis_layanan' => 'IMPORT_BC20',
        ]);

        $this->assertRejectedWithNoSuccess($convertResp);
        $this->assertDatabaseMissing('shipments', ['nomor_bl_awb' => 'BL-TRAVEL-20D']);
    }

    /**
     * @testdox T2-R2.6-05: Inactive client (is_active = false) with valid Surat Kuasa cannot create new shipment
     */
    public function test_t2_r2_6_05_inactive_client_with_valid_surat_kuasa_cannot_create_shipment(): void
    {
        $client = $this->createEligibleClient(90, ['is_active' => true]);

        $this->actingAsRole('R-AM');
        $toggleResp = $this->patch(route('crm.clients.toggle-status', $client->id));
        $toggleResp->assertStatus(302);
        $this->assertFalse((bool) $client->fresh()->is_active);

        $this->actingAsRole('R-DOC');
        $docResp = $this->post(route('core.document.store'), [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-INACTIVE-CLIENT',
        ]);

        $this->assertRejectedWithNoSuccess($docResp);
        $this->assertDatabaseMissing('shipments', ['nomor_bl_awb' => 'BL-INACTIVE-CLIENT']);
    }

    // =========================================================================
    // PRIVATE TEST HELPERS
    // =========================================================================

    private function makeMultiLinePdfUpload(string $filename, array $lines): \Illuminate\Http\UploadedFile
    {
        $ops = [];
        $y = 740;
        foreach ($lines as $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            $ops[] = "1 0 0 1 72 {$y} Tm ({$escaped}) Tj";
            $y -= 16;
        }
        $stream = "BT /F1 12 Tf\n" . implode("\n", $ops) . "\nET";
        $len = strlen($stream);

        $o1 = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $o2 = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $o3 = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n";
        $o4 = "4 0 obj\n<< /Length {$len} >>\nstream\n{$stream}\nendstream\nendobj\n";
        $o5 = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";

        $body = "%PDF-1.4\n";
        $offsets = [];
        foreach ([$o1, $o2, $o3, $o4, $o5] as $obj) {
            $offsets[] = strlen($body);
            $body .= $obj;
        }

        $xrefPos = strlen($body);
        $body .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $body .= sprintf("%010d 00000 n \n", $off);
        }
        $body .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        $path = $this->createTempUploadPath('mlpdf_', $filename);
        file_put_contents($path, $body);

        return new \Illuminate\Http\UploadedFile($path, $filename, 'application/pdf', null, true);
    }

    private function makeBlankPdfUpload(string $filename): \Illuminate\Http\UploadedFile
    {
        $blankPdf = "%PDF-1.4\n"
            . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
            . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] >>\nendobj\n"
            . "xref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n"
            . "trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF\n";

        $path = $this->createTempUploadPath('blankpdf_', $filename);
        file_put_contents($path, $blankPdf);

        return new \Illuminate\Http\UploadedFile($path, $filename, 'application/pdf', null, true);
    }

    /**
     * @param  array<string, string>  $fields
     * @param  array<int, array<string, mixed>>  $items
     * @return array{batch: ImportBatch, file: ImportFile, doc: ImportDocument, fields: array<string, ImportField>}
     */
    private function buildImportDocument(
        ?Client $client,
        string $docType,
        array $fields,
        array $items = [],
        ?ImportBatch $existingBatch = null
    ): array {
        $userId = auth()->id() ?? $this->createUserWithRole('R-DOC')->id;

        $batch = $existingBatch ?? ImportBatch::create([
            'batch_no' => 'BATCH-T2-' . strtoupper(Str::random(6)),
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

    private function createSeededQuotation(Client $client, \App\Models\User $user): Quotation
    {
        return Quotation::create([
            'quotation_no' => 'QUO-T2-' . strtoupper(Str::random(6)),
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
    }

    private function assertRejectedWithNoSuccess(\Illuminate\Testing\TestResponse $response): void
    {
        $response->assertSessionMissing('success');
        $location = (string) $response->headers->get('Location', '');
        $this->assertStringNotContainsString('/login', $location, 'Request must not fail due to auth/session redirect.');
        $hasFailureSignal = $response->status() === 422
            || ($response->status() === 302 && (session()->has('error') || session()->has('errors')));
        $this->assertTrue(
            $hasFailureSignal,
            "Expected HTTP 422 or redirect with error/validation errors, got HTTP {$response->status()}."
        );
    }
}
