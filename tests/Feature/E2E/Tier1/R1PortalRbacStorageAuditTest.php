<?php

namespace Tests\Feature\E2E\Tier1;

use App\Models\AuditLog;
use App\Models\CashBankAccount;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientInvoice;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Models\Role;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\SystemSetting;
use App\Models\VendorBill;
use App\Services\Ai\OpenAiCustomsService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\E2E\E2ETestCase;

/**
 * E2E Tier 1 (Happy-Path) - R1.4, R1.5, R1.7, R1.8, R1.9:
 * Client Portal Lockdown, Web RBAC HasMiddleware & Quotation Auth,
 * Secret Scrubbing & AI HTTP Client, Private Disk Storage & MIME Allowlist,
 * Salary Encryption, Auditable Models & Pivot Guards.
 */
class R1PortalRbacStorageAuditTest extends E2ETestCase
{
    // =========================================================================
    // Feature 4 - R1.4: Client Portal Lockdown
    // =========================================================================

    /**
     * @testdox T1-R1.4-01: Authorized document staff generates portal token (1-90 days)
     */
    public function test_t1_r1_4_01_authorized_document_staff_generates_portal_token(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-DOC');

        $shipment = $this->createRealisticShipment();

        $response = $this->post("/core/document/{$shipment->id}/generate-portal", [
            'duration_days' => 14,
        ]);

        $this->assertContains($response->getStatusCode(), [200, 302]);
        $response->assertSessionHasNoErrors();

        $fresh = $shipment->fresh();
        $this->assertNotEmpty($fresh->portal_token);
        $this->assertSame(14, (int) $fresh->portal_duration_days);
        $this->assertNotNull($fresh->portal_expires_at);
        $this->assertTrue($fresh->portal_expires_at->gt(now()->addDays(13)));
        $this->assertTrue($fresh->portal_expires_at->lte(now()->addDays(15)));

        $this->assertDatabaseHas('client_portal_tokens', [
            'client_id' => $shipment->client_id,
            'token_hash' => hash('sha256', $fresh->portal_token),
        ]);
    }

    /**
     * @testdox T1-R1.4-02: Public client accesses /portal/track/{validToken} with 6-phase tracker and activity log
     */
    public function test_t1_r1_4_02_public_client_accesses_portal_track_with_valid_token(): void
    {
        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'DO_RELEASED',
        ]);
        $token = $shipment->generatePortalToken(10);

        $response = $this->get("/portal/track/{$token}");

        $response->assertStatus(200);
        $response->assertSee($shipment->project_no);
        $response->assertSee($shipment->client->name);

        $fresh = $shipment->fresh();
        $this->assertNotNull($fresh->portal_last_accessed_at);

        $tokenRow = DB::table('client_portal_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->first();
        $this->assertNotNull($tokenRow);

        $this->assertDatabaseHas('client_portal_activity', [
            'token_id' => $tokenRow->id,
            'shipment_id' => $shipment->id,
            'action' => 'VIEW_TRACKING',
        ]);
    }

    /**
     * @testdox T1-R1.4-03: Public GET /portal without token never falls back to latest shipment or leaks data
     */
    public function test_t1_r1_4_03_public_portal_without_token_never_leaks_shipments(): void
    {
        $clientA = $this->createEligibleClient(90, ['name' => 'PT SECRET ALPHA LOGISTIK']);
        $clientB = $this->createEligibleClient(90, ['name' => 'PT SECRET BETA LOGISTIK']);

        $shipmentA = $this->createRealisticShipment($clientA, null, [
            'project_no' => 'SHP-SECRET-ALPHA-001',
            'nomor_bl_awb' => 'BL-SECRET-ALPHA-99',
        ]);
        $shipmentA->generatePortalToken(7);

        $shipmentB = $this->createRealisticShipment($clientB, null, [
            'project_no' => 'SHP-SECRET-BETA-002',
            'nomor_bl_awb' => 'BL-SECRET-BETA-88',
        ]);
        $shipmentB->generatePortalToken(7);

        $response = $this->get('/portal');

        $this->assertContains($response->getStatusCode(), [200, 404]);
        $response->assertDontSee($shipmentA->project_no);
        $response->assertDontSee($shipmentB->project_no);
        $response->assertDontSee($shipmentA->nomor_bl_awb);
        $response->assertDontSee($shipmentB->nomor_bl_awb);
        $response->assertDontSee($clientA->name);
        $response->assertDontSee($clientB->name);
    }

    /**
     * @testdox T1-R1.4-04: Client uploads supplementary PDF via POST /portal/track/{validToken}/upload to private disk
     */
    public function test_t1_r1_4_04_client_uploads_supplementary_pdf_via_valid_token_to_private_disk(): void
    {
        $shipmentA = $this->createRealisticShipment();
        $shipmentB = $this->createRealisticShipment();
        $tokenA = $shipmentA->generatePortalToken(7);

        $pdf = $this->makeFakePdfUpload('coo_forme.pdf', 'Certificate of Origin Form E E2E');

        $response = $this->post("/portal/track/{$tokenA}/upload", [
            'document_type' => 'COO_FORME',
            'document_file' => $pdf,
        ]);

        $this->assertContains($response->getStatusCode(), [200, 302]);
        $response->assertSessionHasNoErrors();

        $doc = ShipmentDocument::where('shipment_id', $shipmentA->id)
            ->where('jenis_dokumen', 'COO_FORME')
            ->first();

        $this->assertNotNull($doc);
        $this->assertSame(0, ShipmentDocument::where('shipment_id', $shipmentB->id)->count());
        Storage::disk('private')->assertExists($doc->file_path);
        Storage::disk('public')->assertMissing($doc->file_path);
    }

    /**
     * @testdox T1-R1.4-05: Accessing GET /portal/{validToken} resolves strictly to that token's shipment
     */
    public function test_t1_r1_4_05_portal_short_url_with_valid_token_resolves_strictly_to_token_shipment(): void
    {
        $clientA = $this->createEligibleClient(90, ['name' => 'PT KLIEN PERTAMA']);
        $clientB = $this->createEligibleClient(90, ['name' => 'PT KLIEN TERBARU']);

        $shipmentA = $this->createRealisticShipment($clientA, null, [
            'project_no' => 'SHP-PORTAL-FIRST-01',
            'nomor_bl_awb' => 'BL-FIRST-01',
        ]);
        $tokenA = $shipmentA->generatePortalToken(10);

        $shipmentB = $this->createRealisticShipment($clientB, null, [
            'project_no' => 'SHP-PORTAL-LATEST-02',
            'nomor_bl_awb' => 'BL-LATEST-02',
        ]);
        $shipmentB->generatePortalToken(10);

        $response = $this->get("/portal/{$tokenA}");
        $response->assertRedirect(route('portal.track', $tokenA));

        $followed = $this->get("/portal/track/{$tokenA}");
        $followed->assertStatus(200);
        $followed->assertSee($shipmentA->project_no);
        $followed->assertDontSee($shipmentB->project_no);
        $followed->assertDontSee($shipmentB->nomor_bl_awb);
    }

    // =========================================================================
    // Feature 5 - R1.5: Web RBAC HasMiddleware & Quotation Auth
    // =========================================================================

    /**
     * @testdox T1-R1.5-01: R-OWN views and exports Division Reports
     */
    public function test_t1_r1_5_01_owner_views_and_exports_division_reports(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();
        $owner = $this->actingAsRole('R-OWN');

        $client = $this->createEligibleClient();
        Quotation::create([
            'quotation_no' => 'QUO-E2E-RPT-001',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK', 'amount' => 1500000]],
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
            'created_by_user_id' => $owner->id,
        ]);

        $indexRes = $this->get('/reports/division');
        $indexRes->assertStatus(200);

        $exportRes = $this->get('/reports/division/export?division=marketing');
        $exportRes->assertStatus(200);
        $csv = $exportRes->streamedContent();
        $this->assertStringContainsString('QUO-E2E-RPT-001', $csv);
    }

    /**
     * @testdox T1-R1.5-02: R-ADM manages and duplicates Document Templates
     */
    public function test_t1_r1_5_02_admin_manages_and_duplicates_document_templates(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-ADM');

        $this->get('/settings/templates')->assertStatus(200);

        $storeRes = $this->post('/settings/templates', [
            'name' => 'Template Penawaran E2E',
            'category' => 'EMAIL',
            'division' => 'marketing',
            'subject' => 'Penawaran {quotation_no}',
            'body' => 'Halo {client_name}, terlampir {quotation_no}.',
            'is_default' => false,
        ]);
        $storeRes->assertRedirect();
        $storeRes->assertSessionHasNoErrors();

        $template = DocumentTemplate::where('name', 'Template Penawaran E2E')->first();
        $this->assertNotNull($template);

        $dupRes = $this->post("/settings/templates/{$template->id}/duplicate");
        $dupRes->assertRedirect();

        $this->assertDatabaseHas('document_templates', [
            'name' => 'Template Penawaran E2E (Salinan)',
            'category' => 'EMAIL',
        ]);

        $previewRes = $this->getJson("/settings/templates/{$template->id}/preview");
        $previewRes->assertStatus(200)
            ->assertJsonStructure(['template', 'rendered', 'sample_data']);
    }

    /**
     * @testdox T1-R1.5-03: R-FIN previews and sends invoice email via Mail::fake()
     */
    public function test_t1_r1_5_03_finance_previews_and_sends_invoice_email(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeMailAndNotifications();
        $fin = $this->actingAsRole('R-FIN');

        $client = $this->createEligibleClient(90, ['email' => 'ap@client-e2e.test']);
        $shipment = $this->createRealisticShipment($client);
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-E2E-2026-0101',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now(),
            'jatuh_tempo' => now()->addDays(14),
            'talangan_pabean_idr' => 10000000,
            'jasa_ppjk_idr' => 2000000,
            'subtotal_idr' => 12000000,
            'ppn_jasa_idr' => 22000,
            'total_tagihan_idr' => 12022000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 12022000,
            'status' => 'UNPAID',
            'created_by_user_id' => $fin->id,
        ]);

        $previewRes = $this->get("/emails/preview/invoice/{$invoice->id}");
        $previewRes->assertStatus(200);
        $previewRes->assertSee($invoice->invoice_no);

        $sendRes = $this->post("/finance/invoices/{$invoice->id}/send-email", [
            'recipient_email' => 'ap@client-e2e.test',
            'custom_notes' => 'Mohon segera diproses.',
        ]);
        $sendRes->assertRedirect();
        $sendRes->assertSessionHas('success');
    }

    /**
     * @testdox T1-R1.5-04: R-AM (with crm.deal) converts accepted quotation to ClientInvoice
     */
    public function test_t1_r1_5_04_account_manager_with_crm_deal_converts_quotation_to_invoice(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();
        $am = $this->actingAsRole('R-AM');

        $client = $this->createEligibleClient();
        $quotation = Quotation::create([
            'quotation_no' => 'QUO-E2E-CONV-001',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK', 'amount' => 1500000]],
            'subtotal_idr' => 5000000,
            'ppn_idr' => 55000,
            'total_idr' => 5055000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
            'created_by_user_id' => $am->id,
        ]);

        QuotationLine::create([
            'quotation_id' => $quotation->id,
            'service_code' => 'PPJK',
            'description' => 'Jasa Customs Clearance PIB BC 2.0',
            'quantity' => 1,
            'unit' => 'SHIPMENT',
            'unit_price_idr' => 5000000,
            'discount_percent' => 0,
            'discount_amount_idr' => 0,
            'subtotal_idr' => 5000000,
        ]);

        $response = $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice");
        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $invoice = ClientInvoice::where('quotation_id', $quotation->id)->first();
        $this->assertNotNull($invoice);
        $this->assertSame($client->id, $invoice->client_id);
        $this->assertSame(5055000.0, (float) $invoice->total_tagihan_idr);
        $this->assertDatabaseHas('client_invoice_lines', [
            'invoice_id' => $invoice->id,
        ]);
    }

    /**
     * @testdox T1-R1.5-05: R-DOC accesses document draft email preview
     */
    public function test_t1_r1_5_05_document_staff_previews_document_draft_email(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-DOC');

        $shipment = $this->createRealisticShipment();

        $response = $this->get("/emails/preview/document/{$shipment->id}");
        $response->assertStatus(200);
        $response->assertSee($shipment->nomor_bl_awb);
    }

    // =========================================================================
    // Feature 7 - R1.7: Secret Scrubbing & AI HTTP Client
    // =========================================================================

    /**
     * @testdox T1-R1.7-01: AI test connection succeeds via Laravel Http::fake() and configured endpoint
     */
    public function test_t1_r1_7_01_ai_test_connection_succeeds_via_laravel_http_and_configured_endpoint(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeOpenAi([
            'endpoint' => 'https://api.openai.com/v1',
            'api_key' => 'e2e-test-openai-key',
            'model' => 'gpt-4o',
        ]);
        $this->actingAsRole('R-ADM');

        $response = $this->postJson('/ai/test-connection');

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'https://api.openai.com/v1/chat/completions')
                && !str_contains($request->url(), 'abc-tunnel.us');
        });
    }

    /**
     * @testdox T1-R1.7-02: AI HS classification via /ai/classify-hs succeeds cleanly with Http::fake()
     */
    public function test_t1_r1_7_02_ai_classify_hs_succeeds_cleanly_via_http_fake(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeOpenAi([
            '*/chat/completions*' => Http::response([
                'id' => 'chatcmpl-hs-001',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => json_encode([
                                'code' => '8452.29.00',
                                'clean_code' => '84522900',
                                'desc' => 'Mesin jahit industri lainnya',
                                'legal' => 'BTKI 2022 Pos 8452.29',
                                'reasoning' => 'Mesin jahit industri non-otomatis',
                                'confidence_score' => 0.99,
                                'bm' => 5.0,
                                'ppn' => 11.0,
                                'pph' => 2.5,
                                'bk' => 0.0,
                                'satuan' => 'UNIT',
                                'has_lartas' => false,
                                'lartas' => 'Bebas Lartas',
                                'required_documents' => [],
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);
        $this->actingAsRole('R-MGR');

        $response = $this->postJson('/ai/classify-hs', [
            'query' => 'Mesin Jahit Industri High Speed',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'clean_code' => '84522900',
                    'code' => '8452.29.00',
                ],
            ]);
    }

    /**
     * @testdox T1-R1.7-03: OpenAiCustomsService instantiates cleanly when system_settings table is absent
     */
    public function test_t1_r1_7_03_openai_customs_service_instantiates_when_system_settings_table_is_absent(): void
    {
        $this->assertTrue(Schema::hasTable('system_settings'));

        Schema::rename('system_settings', 'system_settings_e2e_tmp');
        try {
            $this->app->forgetInstance(OpenAiCustomsService::class);
            $service = app(OpenAiCustomsService::class);
            $this->assertInstanceOf(OpenAiCustomsService::class, $service);
        } finally {
            if (Schema::hasTable('system_settings_e2e_tmp') && !Schema::hasTable('system_settings')) {
                Schema::rename('system_settings_e2e_tmp', 'system_settings');
            }
        }
    }

    /**
     * @testdox T1-R1.7-04: Rendered /ai page contains zero leaked secrets or tunnel URLs
     */
    public function test_t1_r1_7_04_rendered_ai_page_contains_zero_leaked_secrets_or_tunnel_urls(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-ADM');

        SystemSetting::set('ai_endpoint', 'https://api.openai.com/v1', 'ai');
        SystemSetting::set('ai_api_key', 'sk-e2e-supersecret-value-9876', 'ai');
        $this->app->forgetInstance(OpenAiCustomsService::class);

        $response = $this->get('/ai');

        $response->assertStatus(200);
        $response->assertDontSee('abc-tunnel.us');
        $response->assertDontSee('sk-59807b51');
        $response->assertDontSee('sk-e2e-supersecret-value-9876');
    }

    /**
     * @testdox T1-R1.7-05: AI settings update persists masked key and new endpoint cleanly
     */
    public function test_t1_r1_7_05_ai_settings_update_persists_new_endpoint_and_masks_key(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-ADM');

        $envPath = base_path('.env');
        $envBackup = is_file($envPath) ? file_get_contents($envPath) : null;

        try {
            $response = $this->postJson('/ai/settings', [
                'provider' => 'openai',
                'endpoint' => 'https://api.openai.com/v1',
                'api_key' => 'sk-e2e-updated-key-123456',
                'default_model' => 'gpt-4o',
                'timeout' => 30,
            ]);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'endpoint' => 'https://api.openai.com/v1',
                    'model' => 'gpt-4o',
                    'provider' => 'openai',
                ]);

            $this->assertSame('https://api.openai.com/v1', SystemSetting::get('ai_endpoint'));
            $this->assertSame('sk-e2e-updated-key-123456', SystemSetting::get('ai_api_key'));

            $this->app->forgetInstance(OpenAiCustomsService::class);
            $masked = app(OpenAiCustomsService::class)->getMaskedApiKey();
            $this->assertStringContainsString('****', $masked);
            $this->assertNotSame('sk-e2e-updated-key-123456', $masked);
        } finally {
            if ($envBackup !== null && is_file($envPath)) {
                file_put_contents($envPath, $envBackup);
            }
        }
    }

    // =========================================================================
    // Feature 8 - R1.8: Private Disk Storage & MIME Allowlist
    // =========================================================================

    /**
     * @testdox T1-R1.8-01: Shipment document uploaded to private disk and streamed to R-DOC
     */
    public function test_t1_r1_8_01_shipment_document_stored_on_private_disk_and_streamed_to_r_doc(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-DOC');

        $shipment = $this->createRealisticShipment();
        $pdf = $this->makeFakePdfUpload('commercial_invoice.pdf', 'INVOICE NO INV-E2E-001');

        $uploadRes = $this->post("/core/document/{$shipment->id}/upload-document", [
            'document_type' => 'INVOICE',
            'document_file' => $pdf,
        ]);
        $uploadRes->assertRedirect();
        $uploadRes->assertSessionHasNoErrors();

        $doc = ShipmentDocument::where('shipment_id', $shipment->id)
            ->where('jenis_dokumen', 'INVOICE')
            ->first();

        $this->assertNotNull($doc);
        Storage::disk('private')->assertExists($doc->file_path);
        Storage::disk('public')->assertMissing($doc->file_path);

        $downloadRes = $this->get("/core/document/{$shipment->id}/download-doc/{$doc->id}");
        $downloadRes->assertStatus(200);
        $this->assertStringContainsString('pdf', strtolower((string) $downloadRes->headers->get('content-type')));
    }

    /**
     * @testdox T1-R1.8-02: Deposit payment proof stored on private disk and streamed to R-FIN
     */
    public function test_t1_r1_8_02_deposit_payment_proof_stored_on_private_disk_and_streamed_to_r_fin(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-FIN');

        $client = $this->createEligibleClient();
        $proof = $this->makeFakeImageUpload('deposit_receipt.png');

        $response = $this->post('/finance/deposits', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 5000000,
            'metode_pembayaran' => 'BANK_TRANSFER',
            'bank_name' => 'Bank Mandiri',
            'bukti_bayar' => $proof,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $deposit = ClientDeposit::where('client_id', $client->id)->first();
        $this->assertNotNull($deposit);
        $this->assertNotEmpty($deposit->bukti_bayar_path);
        Storage::disk('private')->assertExists($deposit->bukti_bayar_path);
        Storage::disk('public')->assertMissing($deposit->bukti_bayar_path);

        $proofRes = $this->get("/finance/deposits/{$deposit->id}/proof");
        $proofRes->assertStatus(200);
    }

    /**
     * @testdox T1-R1.8-03: Client legal document uploaded, tracked in audit_logs, and downloaded via private route
     */
    public function test_t1_r1_8_03_client_legal_document_uploaded_tracked_and_downloaded_privately(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-AM');

        $client = $this->createEligibleClient();
        $legalPdf = $this->makeFakePdfUpload('surat_kuasa.pdf', 'SURAT KUASA PPJK PT AGUNG TRANS');

        $uploadRes = $this->postJson("/crm/clients/{$client->id}/upload-legal", [
            'doc_type' => 'SURAT_KUASA',
            'file' => $legalPdf,
        ]);

        $uploadRes->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $fileName = $uploadRes->json('file_name');
        $this->assertNotEmpty($fileName);

        Storage::disk('private')->assertExists("clients/{$client->id}/{$fileName}");
        Storage::disk('public')->assertMissing("clients/{$client->id}/{$fileName}");

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'UPLOAD_CLIENT_LEGAL',
            'object_type' => 'Client',
            'object_id' => $client->id,
        ]);

        $downloadRes = $this->get("/crm/clients/{$client->id}/legal/{$fileName}");
        $downloadRes->assertStatus(200);
    }

    /**
     * @testdox T1-R1.8-04: DO release, POD file, and Sales Visit photos are all stored on private disk
     */
    public function test_t1_r1_8_04_do_release_pod_and_sales_visit_photos_stored_on_private_disk(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();

        $client = $this->createEligibleClient();
        $vendor = $this->createVendor();
        $shipment = $this->createRealisticShipment($client, $vendor, [
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'EMAIL_SENT',
        ]);

        // 1. DO release PDF by R-DO
        $this->actingAsRole('R-DO');
        $doRes = $this->post("/core/do/{$shipment->id}/release-do", [
            'do_number' => 'DO-E2E-001',
            'do_expired_at' => now()->addDays(7)->toDateString(),
            'do_file' => $this->makeFakePdfUpload('do_release.pdf', 'DELIVERY ORDER DO-E2E-001'),
        ]);
        $doRes->assertRedirect();
        $doRes->assertSessionHasNoErrors();

        // 2. POD photo by R-TRF
        $this->actingAsRole('R-TRF');
        $podRes = $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Pak Hendra Gudang',
            'pod_file' => $this->makeFakeImageUpload('pod_signed.png'),
        ]);
        $podRes->assertRedirect();
        $podRes->assertSessionHasNoErrors();

        // 3. Sales Visit base64 photo by R-AM
        $am = $this->actingAsRole('R-AM');
        $visitRes = $this->post('/crm/sales-visits/check-in', [
            'client_id' => $client->id,
            'latitude' => -6.1038,
            'longitude' => 106.8825,
            'photo' => 'data:image/png;base64,' . base64_encode($this->makeFakePngBytes()),
            'notes' => 'Kunjungan follow up',
        ]);
        $visitRes->assertRedirect();
        $visitRes->assertSessionHasNoErrors();

        $visit = SalesVisit::where('sales_user_id', $am->id)->latest('check_in_time')->first();
        $this->assertNotNull($visit);
        $this->assertNotEmpty($visit->photo_path);

        Storage::disk('private')->assertExists($visit->photo_path);
        $this->assertNotEmpty(Storage::disk('private')->allFiles("shipments/{$shipment->project_no}/do"));
        $this->assertNotEmpty(Storage::disk('private')->allFiles("shipments/{$shipment->project_no}/pod"));
        $this->assertEmpty(Storage::disk('public')->allFiles());

        $this->get("/crm/sales-visits/{$visit->id}/photo")->assertStatus(200);
    }

    /**
     * @testdox T1-R1.8-05: Batch import accepts allowed PDF and ZIP MIME types on private disk
     */
    public function test_t1_r1_8_05_batch_import_accepts_allowed_pdf_and_zip_on_private_disk(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();
        $pdf = $this->makeFakePdfUpload('inv_batch.pdf', 'COMMERCIAL INVOICE INV-BATCH-001');
        $zip = $this->makeFakeZipUpload('docs_batch.zip', [
            'pl_batch.pdf' => $this->makeFakePdfBytes('PACKING LIST PL-BATCH-001'),
        ]);

        $response = $this->post('/core/import/store', [
            'type' => 'IMPORT',
            'client_id' => $client->id,
            'files' => [$pdf, $zip],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $files = DB::table('import_files')->get();
        $this->assertGreaterThanOrEqual(2, $files->count());

        foreach ($files as $f) {
            Storage::disk('private')->assertExists($f->file_path);
            Storage::disk('public')->assertMissing($f->file_path);
        }
    }

    // =========================================================================
    // Feature 9 - R1.9: Salary Encryption, Auditable & Pivot Guard
    // =========================================================================

    /**
     * @testdox T1-R1.9-01: Employee base_salary encrypted at rest in DB and decrypted on /hrm
     */
    public function test_t1_r1_9_01_employee_base_salary_encrypted_at_rest_and_decrypted_in_hrm_ui(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-HR');

        $response = $this->post('/hrm/employees', [
            'nik' => 'PATS-ENC-001',
            'full_name' => 'Budi Enkripsi',
            'position' => 'Staff Dokumen',
            'team' => 'DOCUMENT',
            'start_date' => now()->subMonths(6)->toDateString(),
            'base_salary' => 12500000,
            'contract_kind' => 'PKWTT',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $rawDbSalary = DB::table('employees')->where('nik', 'PATS-ENC-001')->value('base_salary');
        $this->assertNotNull($rawDbSalary);
        $this->assertNotSame('12500000', (string) $rawDbSalary);
        $this->assertNotSame('12500000.00', (string) $rawDbSalary);
        $this->assertFalse(is_numeric($rawDbSalary), 'Raw DB base_salary must be encrypted ciphertext, not numeric plaintext.');

        $emp = Employee::where('nik', 'PATS-ENC-001')->firstOrFail();
        $this->assertSame(12500000.0, (float) $emp->base_salary);

        $hrmRes = $this->get('/hrm');
        $hrmRes->assertStatus(200);
        $hrmRes->assertSee('12.500.000');
    }

    /**
     * @testdox T1-R1.9-02: Creating and updating Client, CeisaDocument, and ClientDeposit writes audit_logs
     */
    public function test_t1_r1_9_02_client_ceisa_document_and_client_deposit_write_audit_logs(): void
    {
        $this->seedRolesAndPermissions();
        $am = $this->actingAsRole('R-AM');

        $this->post('/crm/clients', [
            'name' => 'PT AUDIT LOG CLIENT',
            'npwp' => '01.222.333.4-043.000',
        ])->assertRedirect();

        $client = Client::where('name', 'PT AUDIT LOG CLIENT')->firstOrFail();
        $this->put("/crm/clients/{$client->id}", [
            'name' => 'PT AUDIT LOG CLIENT UPDATED',
        ])->assertRedirect();

        $ceisaDoc = $this->createCeisaDocument();
        $ceisaDoc->update(['status' => 'SUBMITTED']);

        $this->actingAsRole('R-FIN');
        $this->post('/finance/deposits', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 5000000,
            'metode_pembayaran' => 'BANK_TRANSFER',
        ])->assertRedirect();

        $deposit = ClientDeposit::where('client_id', $client->id)->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'CREATE',
            'object_type' => 'Client',
            'object_id' => $client->id,
            'actor_id' => $am->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'UPDATE',
            'object_type' => 'Client',
            'object_id' => $client->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'CREATE',
            'object_type' => 'CeisaDocument',
            'object_id' => $ceisaDoc->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'UPDATE',
            'object_type' => 'CeisaDocument',
            'object_id' => $ceisaDoc->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'CREATE',
            'object_type' => 'ClientDeposit',
            'object_id' => $deposit->id,
        ]);
    }

    /**
     * @testdox T1-R1.9-03: Mutating CashBankTransaction, VendorPayment, BiometricConsent, Role & SystemSetting writes audit_logs
     */
    public function test_t1_r1_9_03_cash_bank_vendor_payment_biometric_role_and_setting_write_audit_logs(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();

        $account = CashBankAccount::firstOrFail();

        // 1. CashBankTransaction + 2. VendorPayment via R-FIN
        $this->actingAsRole('R-FIN');
        $this->post('/finance/cash-bank/transactions', [
            'account_id' => $account->id,
            'type' => 'IN',
            'amount' => 2500000,
            'trx_date' => now()->toDateString(),
            'description' => 'Audit Log Mutasi Kas',
        ])->assertRedirect();

        $bill = VendorBill::create([
            'vendor_type' => 'TPS',
            'ref_no' => 'BILL-AUDIT-001',
            'amount' => 500000,
            'due_date' => now()->addDays(7),
            'status' => 'APPROVED',
        ]);
        $this->post("/finance/bills/{$bill->id}/pay", [
            'account_id' => $account->id,
            'paid_at' => now()->toDateString(),
        ])->assertRedirect();

        // 3. BiometricConsent via R-HR
        $hr = $this->actingAsRole('R-HR');
        $emp = $this->createEmployeeForUser($hr);
        $this->post('/hrm/attendance/consent', [
            'employee_id' => $emp->id,
            'agree' => '1',
        ])->assertRedirect();

        // 4. Role & 5. SystemSetting via R-ADM
        $this->actingAsRole('R-ADM');
        $this->post('/settings/roles', [
            'name' => 'Audit Custom Role',
            'code' => 'R-AUDIT-CUSTOM',
        ])->assertRedirect();

        $this->post('/setting/parameters', [
            'group' => 'shipment',
            'key' => 'e2e_audit_param',
            'value' => 'verified',
        ])->assertRedirect();

        foreach (['CashBankTransaction', 'VendorPayment', 'BiometricConsent', 'Role', 'SystemSetting'] as $modelType) {
            $this->assertTrue(
                AuditLog::where('object_type', $modelType)->where('action', 'CREATE')->exists(),
                "Expected CREATE audit_logs entry for {$modelType}."
            );
        }
    }

    /**
     * @testdox T1-R1.9-04: Payroll generate sums encrypted base_salary values accurately
     */
    public function test_t1_r1_9_04_payroll_generate_sums_encrypted_base_salaries_accurately(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();
        $this->actingAsRole('R-HR');

        $u1 = $this->createUserWithRole('R-DOC');
        $u2 = $this->createUserWithRole('R-DO');
        $u3 = $this->createUserWithRole('R-TRF');

        $e1 = $this->createEmployeeForUser($u1, ['base_salary' => 5000000]);
        $e2 = $this->createEmployeeForUser($u2, ['base_salary' => 7500000]);
        $e3 = $this->createEmployeeForUser($u3, ['base_salary' => 10000000]);

        $response = $this->post('/hrm/payroll/generate', [
            'period' => '2026-11',
        ]);
        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $run = PayrollRun::where('period', '2026-11')->firstOrFail();
        $slips = Payslip::where('run_id', $run->id)->with('lines')->get();
        $this->assertCount(3, $slips);

        $baseSum = $slips->sum(function (Payslip $slip) {
            return (float) ($slip->lines->firstWhere('label', 'Gaji Pokok Pegawai')?->amount ?? 0);
        });
        $this->assertSame(22500000.0, (float) $baseSum);

        $hrmRes = $this->get('/hrm');
        $hrmRes->assertStatus(200);
        $hrmRes->assertViewHas('totalBaseSalary', 22500000.0);
    }

    /**
     * @testdox T1-R1.9-05: Deleting an Employee logs DELETE event in audit_logs
     */
    public function test_t1_r1_9_05_deleting_employee_logs_delete_event_in_audit_logs(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-HR');

        $targetUser = $this->createUserWithRole('R-DOC');
        $employee = $this->createEmployeeForUser($targetUser, ['nik' => 'PATS-DEL-001']);

        $response = $this->delete("/hrm/employees/{$employee->id}");
        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $this->assertSoftDeleted('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'status' => 'INACTIVE']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'DELETE',
            'object_type' => 'Employee',
            'object_id' => $employee->id,
        ]);
    }
}
