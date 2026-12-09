<?php

namespace Tests\Feature\E2E\Tier2;

use App\Models\AuditLog;
use App\Models\CashBankAccount;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientInvoice;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\ShipmentDocument;
use App\Models\SystemSetting;
use App\Models\UserRole;
use App\Services\Ai\OpenAiCustomsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\E2E\E2ETestCase;

/**
 * E2E Tier 2 (Boundary, Corner & Negative) - R1.4, R1.5, R1.7, R1.8, R1.9:
 * Portal Fallback/Expiry/Rate-Limit, Web RBAC Rejection, AI Fail-Closed & Secret Audits,
 * Private Storage MIME/Traversal/Auth Enforcement, Salary Encryption & Pivot Guards.
 */
class R1PortalRbacStorageAuditBoundaryTest extends E2ETestCase
{
    // =========================================================================
    // Feature 4 - R1.4: Client Portal Lockdown Boundary & Negative
    // =========================================================================

    /**
     * @testdox T2-R1.4-01: Invalid token on /portal/{token} or /portal/track/{token} returns 404 without leaking latest shipment
     */
    public function test_t2_r1_4_01_invalid_token_on_portal_or_track_returns_404_never_latest_shipment(): void
    {
        $client = $this->createEligibleClient(90, ['name' => 'PT PRIVATE SHIPMENT LEAK TEST']);
        $shipment = $this->createRealisticShipment($client, null, [
            'project_no' => 'SHP-MUST-NOT-LEAK-999',
            'nomor_bl_awb' => 'BL-MUST-NOT-LEAK-999',
        ]);
        $shipment->generatePortalToken(7);

        $resShort = $this->get('/portal/NOT-A-VALID-TOKEN');
        $resShort->assertStatus(404);
        $resShort->assertDontSee($shipment->project_no);
        $resShort->assertDontSee($shipment->nomor_bl_awb);

        $resTrack = $this->get('/portal/track/NOT-A-VALID-TOKEN');
        $resTrack->assertStatus(404);
        $resTrack->assertDontSee($shipment->project_no);
        $resTrack->assertDontSee($shipment->nomor_bl_awb);
    }

    /**
     * @testdox T2-R1.4-02: Expired portal token blocked on both view and upload
     */
    public function test_t2_r1_4_02_expired_token_blocked_on_view_and_upload(): void
    {
        $shipment = $this->createRealisticShipment();
        $token = $shipment->generatePortalToken(7);
        $shipment->update(['portal_expires_at' => now()->subMinute()]);

        $viewRes = $this->get("/portal/track/{$token}");
        $this->assertContains($viewRes->getStatusCode(), [403, 410]);
        $viewRes->assertSee('Kedaluwarsa');

        $uploadRes = $this->post("/portal/track/{$token}/upload", [
            'document_type' => 'INVOICE',
            'document_file' => $this->makeFakePdfUpload('expired_upload.pdf', 'SHOULD FAIL'),
        ]);

        $this->assertTrue(
            in_array($uploadRes->getStatusCode(), [403, 410], true)
            || ($uploadRes->isRedirect() && session()->has('error')),
            'Expired portal token upload must be rejected.'
        );
        $this->assertSame(0, ShipmentDocument::where('shipment_id', $shipment->id)->count());
    }

    /**
     * @testdox T2-R1.4-03: Unscoped /portal/{shipmentUuid}/upload route is rejected without storing files
     */
    public function test_t2_r1_4_03_unscoped_shipment_uuid_upload_route_rejected(): void
    {
        $shipment = $this->createRealisticShipment();

        $response = $this->post("/portal/{$shipment->id}/upload", [
            'document_type' => 'INVOICE',
            'document_file' => $this->makeFakePdfUpload('unscoped_idor.pdf', 'IDOR PAYLOAD'),
        ]);

        $this->assertContains($response->getStatusCode(), [403, 404, 405]);
        $this->assertSame(0, ShipmentDocument::where('shipment_id', $shipment->id)->count());
        $this->assertEmpty(Storage::disk('private')->allFiles());
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    /**
     * @testdox T2-R1.4-04: Unauthorized roles (R-FLD, R-HR) blocked from generate-portal endpoint
     */
    public function test_t2_r1_4_04_unauthorized_roles_blocked_from_generate_portal_token(): void
    {
        $this->seedRolesAndPermissions();
        $shipment = $this->createRealisticShipment();

        $this->actingAsRole('R-FLD');
        $this->post("/core/document/{$shipment->id}/generate-portal", ['duration_days' => 7])
            ->assertStatus(403);

        $this->actingAsRole('R-HR');
        $this->post("/core/document/{$shipment->id}/generate-portal", ['duration_days' => 7])
            ->assertStatus(403);

        $this->assertNull($shipment->fresh()->portal_token);
    }

    /**
     * @testdox T2-R1.4-05: Portal rate limit throttle:60,1 triggers HTTP 429 on 61st request
     */
    public function test_t2_r1_4_05_portal_rate_limit_throttle_triggers_429_on_61st_request(): void
    {
        $shipment = $this->createRealisticShipment();
        $token = $shipment->generatePortalToken(7);

        for ($i = 1; $i <= 60; $i++) {
            $res = $this->get("/portal/track/{$token}");
            $this->assertSame(200, $res->getStatusCode(), "Request #{$i} should succeed within 60/min limit.");
        }

        $rateLimited = $this->get("/portal/track/{$token}");
        $rateLimited->assertStatus(429);
    }

    // =========================================================================
    // Feature 5 - R1.5: Web RBAC HasMiddleware & Quotation Auth Boundary
    // =========================================================================

    /**
     * @testdox T2-R1.5-01: R-FLD and R-CS blocked from Division Reports index and export
     */
    public function test_t2_r1_5_01_r_fld_and_r_cs_blocked_from_division_reports(): void
    {
        $this->seedRolesAndPermissions();

        $this->actingAsRole('R-FLD');
        $this->get('/reports/division')->assertStatus(403);
        $this->get('/reports/division/export')->assertStatus(403);

        $this->actingAsRole('R-CS');
        $this->get('/reports/division')->assertStatus(403);
        $this->get('/reports/division/export')->assertStatus(403);
    }

    /**
     * @testdox T2-R1.5-02: R-DOC and R-CS blocked from DocumentTemplateController mutations
     */
    public function test_t2_r1_5_02_r_doc_and_r_cs_blocked_from_document_template_mutations(): void
    {
        $this->seedRolesAndPermissions();
        $template = DocumentTemplate::create([
            'code' => 'E2E_TPL_GUARD_01',
            'name' => 'Protected Template',
            'category' => 'EMAIL',
            'division' => 'marketing',
            'subject' => 'Subject',
            'body' => 'Body',
            'is_active' => true,
        ]);

        $this->actingAsRole('R-CS');
        $this->get('/settings/templates')->assertStatus(403);
        $this->post('/settings/templates', ['name' => 'Hack', 'category' => 'EMAIL'])->assertStatus(403);
        $this->delete("/settings/templates/{$template->id}")->assertStatus(403);

        $this->actingAsRole('R-DOC');
        $this->post('/settings/templates', ['name' => 'Hack2', 'category' => 'EMAIL'])->assertStatus(403);
        $this->delete("/settings/templates/{$template->id}")->assertStatus(403);

        $this->assertDatabaseHas('document_templates', ['id' => $template->id]);
    }

    /**
     * @testdox T2-R1.5-03: R-CS (has crm.manage, lacks crm.deal) blocked from QuotationController::convertToInvoice
     */
    public function test_t2_r1_5_03_r_cs_lacking_crm_deal_blocked_from_convert_to_invoice(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();

        $client = $this->createEligibleClient();
        $am = $this->createUserWithRole('R-AM');
        $quotation = Quotation::create([
            'quotation_no' => 'QUO-E2E-BLOCK-001',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK', 'amount' => 1500000]],
            'subtotal_idr' => 5000000,
            'ppn_idr' => 55000,
            'total_idr' => 5055000,
            'status' => 'ACCEPTED',
            'discount_approval_status' => 'NOT_REQUIRED',
            'created_by_user_id' => $am->id,
        ]);

        $this->actingAsRole('R-CS');
        $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice")
            ->assertStatus(403);

        $this->assertSame(0, ClientInvoice::where('quotation_id', $quotation->id)->count());
    }

    /**
     * @testdox T2-R1.5-04: R-FLD blocked from Finance/Marketing/Document email previews and sending
     */
    public function test_t2_r1_5_04_r_fld_blocked_from_email_previews_and_sending(): void
    {
        $this->seedRolesAndPermissions();

        $client = $this->createEligibleClient(90, ['email' => 'client@e2e.test']);
        $shipment = $this->createRealisticShipment($client);
        $am = $this->createUserWithRole('R-AM');
        $quotation = Quotation::create([
            'quotation_no' => 'QUO-E2E-EMAIL-001',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK', 'amount' => 1500000]],
            'subtotal_idr' => 3000000,
            'ppn_idr' => 33000,
            'total_idr' => 3033000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
            'created_by_user_id' => $am->id,
        ]);
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-E2E-EMAIL-001',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now(),
            'jatuh_tempo' => now()->addDays(14),
            'subtotal_idr' => 3000000,
            'ppn_jasa_idr' => 33000,
            'total_tagihan_idr' => 3033000,
            'sisa_tagihan_idr' => 3033000,
            'status' => 'UNPAID',
            'created_by_user_id' => $am->id,
        ]);

        $this->actingAsRole('R-FLD');
        $this->post("/finance/invoices/{$invoice->id}/send-email")->assertStatus(403);
        $this->get("/emails/preview/quotation/{$quotation->id}")->assertStatus(403);
        $this->get("/emails/preview/invoice/{$invoice->id}")->assertStatus(403);
        $this->post("/core/document/{$shipment->id}/send-draft-email")->assertStatus(403);
    }

    /**
     * @testdox T2-R1.5-05: Unauthenticated guest redirected to /login or receives 401 JSON on protected controllers
     */
    public function test_t2_r1_5_05_unauthenticated_guest_redirected_to_login_or_401_on_protected_controllers(): void
    {
        $fakeUuid = '00000000-0000-0000-0000-000000000001';

        $this->get('/reports/division')->assertRedirect(route('login'));
        $this->get('/settings/templates')->assertRedirect(route('login'));
        $this->get("/emails/preview/invoice/{$fakeUuid}")->assertRedirect(route('login'));
        $this->post("/crm/quotations/{$fakeUuid}/convert-to-invoice")->assertRedirect(route('login'));

        $this->getJson('/reports/division')->assertStatus(401);
        $this->postJson("/crm/quotations/{$fakeUuid}/convert-to-invoice")->assertStatus(401);
    }

    // =========================================================================
    // Feature 7 - R1.7: Secret Scrubbing & AI HTTP Client Boundary
    // =========================================================================

    /**
     * @testdox T2-R1.7-01: AI client fails closed when api_key or endpoint is unconfigured with zero outbound HTTP calls
     */
    public function test_t2_r1_7_01_fail_closed_when_ai_api_key_or_endpoint_unconfigured(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-ADM');

        Config::set('ai.endpoint', '');
        Config::set('ai.api_key', '');
        SystemSetting::set('ai_endpoint', '', 'ai');
        SystemSetting::set('ai_api_key', '', 'ai');
        $this->app->forgetInstance(OpenAiCustomsService::class);

        Http::fake();
        Http::preventStrayRequests(true);

        $testRes = $this->postJson('/ai/test-connection');
        $testRes->assertStatus(422)
            ->assertJson(['success' => false]);

        $chatResult = app(OpenAiCustomsService::class)->chatCompletion([
            ['role' => 'user', 'content' => 'classify laptop'],
        ]);
        $this->assertFalse($chatResult['success']);
        $this->assertStringContainsString('fail-closed', strtolower((string) ($chatResult['error'] ?? '')));

        Http::assertNothingSent();
    }

    /**
     * @testdox T2-R1.7-02: AI HTTP 500 handled gracefully without fabricating AI success
     */
    public function test_t2_r1_7_02_ai_http_500_handled_gracefully_without_fabricating_ai_success(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeOpenAi([
            '*/chat/completions*' => Http::response(['error' => ['message' => 'Upstream Error 500']], 500),
        ]);
        $this->actingAsRole('R-ADM');

        $testRes = $this->postJson('/ai/test-connection');
        $testRes->assertStatus(422)
            ->assertJson(['success' => false]);

        $matchRes = $this->postJson('/ai/match-packing-list', [
            'raw_text' => '10 CTN Unclassified Mysterious Gadget XYZ',
        ]);
        $matchRes->assertJson(['success' => false]);
        $this->assertNotSame(500, $matchRes->getStatusCode());
    }

    /**
     * @testdox T2-R1.7-03: AI and CEISA configs/services contain zero hardcoded tunnels, secrets, or SSL bypass flags
     */
    public function test_t2_r1_7_03_config_ai_and_ceisa_have_zero_hardcoded_tunnels_secrets_or_insecure_ssl(): void
    {
        $aiConfigRaw = file_get_contents(config_path('ai.php')) ?: '';
        $ceisaConfigRaw = file_get_contents(config_path('ceisa.php')) ?: '';
        $aiServiceRaw = file_get_contents(app_path('Services/Ai/OpenAiCustomsService.php')) ?: '';
        $aiViewRaw = file_get_contents(resource_path('views/ai/index.blade.php')) ?: '';

        $combined = $aiConfigRaw . "\n" . $ceisaConfigRaw . "\n" . $aiServiceRaw . "\n" . $aiViewRaw;

        $this->assertStringNotContainsString('abc-tunnel.us', $combined);
        $this->assertStringNotContainsString('sk-59807b51', $combined);
        $this->assertStringNotContainsString('PasswordCeisa123!', $combined);
        $this->assertStringNotContainsString('pats-ceisa-mock-key-0403', $combined);
        $this->assertStringNotContainsString('CURLOPT_SSLVERIFYPEER', $aiServiceRaw);

        $ceisaDefaults = require config_path('ceisa.php');
        $this->assertNotSame('PasswordCeisa123!', $ceisaDefaults['api']['password'] ?? null);
        $this->assertNotSame('pats-ceisa-mock-key-0403', $ceisaDefaults['api']['api_key'] ?? null);

        $aiDefaults = require config_path('ai.php');
        $this->assertStringNotContainsString('abc-tunnel.us', (string) ($aiDefaults['endpoint'] ?? ''));
        $this->assertEmpty($aiDefaults['api_key'] ?? null);
    }

    /**
     * @testdox T2-R1.7-04: Non-privileged roles (R-FLD, R-DOC) blocked from POST /ai/settings
     */
    public function test_t2_r1_7_04_non_privileged_role_blocked_from_ai_settings_update(): void
    {
        $this->seedRolesAndPermissions();

        $this->actingAsRole('R-FLD');
        $this->postJson('/ai/settings', [
            'provider' => 'openai',
            'endpoint' => 'https://evil.example.test/v1',
            'default_model' => 'gpt-4o',
        ])->assertStatus(403);

        $this->actingAsRole('R-DOC');
        $this->postJson('/ai/settings', [
            'provider' => 'openai',
            'endpoint' => 'https://evil.example.test/v1',
            'default_model' => 'gpt-4o',
        ])->assertStatus(403);
    }

    /**
     * @testdox T2-R1.7-05: Malformed AI HTML 502 response handled without PHP TypeError or 500 crash
     */
    public function test_t2_r1_7_05_malformed_ai_html_502_response_handled_without_type_error_or_500(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeOpenAi([
            '*/chat/completions*' => Http::response('<html><body>502 Bad Gateway</body></html>', 200),
        ]);
        $this->actingAsRole('R-ADM');

        $response = $this->postJson('/ai/match-packing-list', [
            'raw_text' => '50 CTN Industrial Valves Model V-100',
        ]);

        $this->assertNotSame(500, $response->getStatusCode());
        $response->assertJson(['success' => false]);
    }

    // =========================================================================
    // Feature 8 - R1.8: Private Disk Storage & MIME Allowlist Boundary
    // =========================================================================

    /**
     * @testdox T2-R1.8-01: Batch import rejects .php and .html disguised uploads
     */
    public function test_t2_r1_8_01_batch_import_rejects_php_and_html_disguised_uploads(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();

        $phpUpload = UploadedFile::fake()->create('exploit.php', 10, 'text/x-php');
        $resPhp = $this->post('/core/import/store', [
            'type' => 'IMPORT',
            'client_id' => $client->id,
            'files' => [$phpUpload],
        ]);
        $resPhp->assertSessionHasErrors('files.0');

        $htmlUpload = UploadedFile::fake()->create('payload.html', 10, 'text/html');
        $resHtml = $this->post('/core/import/store', [
            'type' => 'IMPORT',
            'client_id' => $client->id,
            'files' => [$htmlUpload],
        ]);
        $resHtml->assertSessionHasErrors('files.0');

        $this->assertSame(0, DB::table('import_batches')->count());
        $this->assertEmpty(Storage::disk('private')->allFiles());
    }

    /**
     * @testdox T2-R1.8-02: Client legal upload and shipment upload reject disallowed MIME types
     */
    public function test_t2_r1_8_02_client_legal_and_shipment_upload_reject_disallowed_mime_types(): void
    {
        $this->seedRolesAndPermissions();

        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);

        $this->actingAsRole('R-AM');
        $shFile = UploadedFile::fake()->create('shell.sh', 5, 'application/x-sh');
        $this->postJson("/crm/clients/{$client->id}/upload-legal", [
            'doc_type' => 'NIB',
            'file' => $shFile,
        ])->assertStatus(422);

        $this->actingAsRole('R-DOC');
        $jsFile = UploadedFile::fake()->create('xss.js', 5, 'application/javascript');
        $this->post("/core/document/{$shipment->id}/upload-document", [
            'document_type' => 'INVOICE',
            'document_file' => $jsFile,
        ])->assertSessionHasErrors('document_file');

        $this->assertEmpty(Storage::disk('private')->allFiles());
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    /**
     * @testdox T2-R1.8-03: Path traversal blocked on GET /crm/clients/{id}/legal/{filename}
     */
    public function test_t2_r1_8_03_path_traversal_blocked_on_client_legal_download(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-AM');

        $client = $this->createEligibleClient();

        $resEncoded = $this->get("/crm/clients/{$client->id}/legal/..%2F..%2F.env");
        $this->assertContains($resEncoded->getStatusCode(), [400, 403, 404]);
        $resEncoded->assertDontSee('APP_KEY=');

        $resDotEnv = $this->get("/crm/clients/{$client->id}/legal/.env");
        $this->assertContains($resDotEnv->getStatusCode(), [400, 403, 404]);
        $resDotEnv->assertDontSee('APP_KEY=');
    }

    /**
     * @testdox T2-R1.8-04: Unauthorized roles blocked from downloading deposit proof or shipment document
     */
    public function test_t2_r1_8_04_unauthorized_roles_blocked_from_deposit_proof_and_shipment_doc_download(): void
    {
        $this->seedRolesAndPermissions();

        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);

        Storage::disk('private')->put('deposits/test_proof.png', $this->makeFakePngBytes());
        $deposit = $this->createClientDeposit($client, 2000000, [
            'bukti_bayar_path' => 'deposits/test_proof.png',
        ]);

        Storage::disk('private')->put("shipment_docs/{$shipment->id}/secret.pdf", $this->makeFakePdfBytes('SECRET DOC'));
        $doc = ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'INVOICE',
            'nama_file' => 'secret.pdf',
            'file_path' => "shipment_docs/{$shipment->id}/secret.pdf",
            'status' => 'UPLOADED',
            'version' => 1,
            'is_current' => true,
        ]);

        $this->actingAsRole('R-FLD');
        $this->get("/finance/deposits/{$deposit->id}/proof")->assertStatus(403);

        $this->actingAsRole('R-HR');
        $this->get("/core/document/{$shipment->id}/download-doc/{$doc->id}")->assertStatus(403);
    }

    /**
     * @testdox T2-R1.8-05: Oversized file (>50MB) rejected on POST /core/import/store
     */
    public function test_t2_r1_8_05_oversized_file_exceeding_50mb_rejected_on_batch_import(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();
        $hugeFile = UploadedFile::fake()->create('huge_bundle.pdf', 52000, 'application/pdf');

        $response = $this->post('/core/import/store', [
            'type' => 'IMPORT',
            'client_id' => $client->id,
            'files' => [$hugeFile],
        ]);

        $response->assertSessionHasErrors('files.0');
        $this->assertSame(0, DB::table('import_batches')->count());
    }

    // =========================================================================
    // Feature 9 - R1.9: Salary Encryption, Auditable & Pivot Guard Boundary
    // =========================================================================

    /**
     * @testdox T2-R1.9-01: HRM salary aggregation does not rely on raw SQL SUM(base_salary) over ciphertext
     */
    public function test_t2_r1_9_01_hrm_salary_sum_does_not_rely_on_raw_sql_sum_over_ciphertext(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-HR');

        $u1 = $this->createUserWithRole('R-DOC');
        $u2 = $this->createUserWithRole('R-DO');
        $e1 = $this->createEmployeeForUser($u1, ['base_salary' => 8000000]);
        $e2 = $this->createEmployeeForUser($u2, ['base_salary' => 4500000]);

        $raw1 = DB::table('employees')->where('id', $e1->id)->value('base_salary');
        $raw2 = DB::table('employees')->where('id', $e2->id)->value('base_salary');
        $this->assertFalse(is_numeric($raw1));
        $this->assertFalse(is_numeric($raw2));

        $response = $this->get('/hrm');
        $response->assertStatus(200);
        $response->assertViewHas('totalBaseSalary', 12500000.0);
        $response->assertSee('12.500.000');
    }

    /**
     * @testdox T2-R1.9-02: Mass-assignment on RolePermission and UserRole drops unlisted attributes
     */
    public function test_t2_r1_9_02_mass_assignment_on_role_permission_and_user_role_drops_unlisted_fields(): void
    {
        $seeded = $this->seedRolesAndPermissions();
        $role = $seeded['roles']['R-DOC'];
        $perm = $seeded['permissions']['dashboard.view'];
        $user = $this->createUserWithRole('R-FLD');

        $rp = new RolePermission([
            'id' => 'forged-rp-id',
            'role_id' => $role->id,
            'permission_id' => $perm->id,
            'rogue_field' => 'injected',
        ]);

        $this->assertNotSame('forged-rp-id', $rp->getAttributes()['id'] ?? null);
        $this->assertArrayNotHasKey('rogue_field', $rp->getAttributes());
        $this->assertSame($role->id, $rp->role_id);
        $this->assertSame($perm->id, $rp->permission_id);

        $ur = new UserRole([
            'id' => 'forged-ur-id',
            'user_id' => $user->id,
            'role_id' => $role->id,
            'is_super_admin' => true,
        ]);

        $this->assertNotSame('forged-ur-id', $ur->getAttributes()['id'] ?? null);
        $this->assertArrayNotHasKey('is_super_admin', $ur->getAttributes());
        $this->assertSame($user->id, $ur->user_id);
        $this->assertSame($role->id, $ur->role_id);
    }

    /**
     * @testdox T2-R1.9-03: Audit logs preserve append-only chronological history across consecutive updates
     */
    public function test_t2_r1_9_03_audit_logs_are_append_only_chronological_history(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-ADM');

        SystemSetting::set('e2e_append_test', 'v1', 'general');
        SystemSetting::set('e2e_append_test', 'v2', 'general');
        SystemSetting::set('e2e_append_test', 'v3', 'general');

        $setting = SystemSetting::where('key', 'e2e_append_test')->firstOrFail();
        $logs = AuditLog::where('object_type', 'SystemSetting')
            ->where('object_id', $setting->id)
            ->orderBy('created_at')
            ->get();

        $this->assertGreaterThanOrEqual(3, $logs->count());
        $this->assertSame('CREATE', $logs->first()->action);
        $this->assertSame(2, $logs->where('action', 'UPDATE')->count());

        $this->delete("/audit-logs/{$logs->first()->id}")
            ->assertStatus(404);
    }

    /**
     * @testdox T2-R1.9-04: Zero and null base_salary encrypt and decrypt safely without DecryptException
     */
    public function test_t2_r1_9_04_zero_and_null_base_salary_encrypted_and_decrypted_safely(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-HR');

        $resZero = $this->post('/hrm/employees', [
            'nik' => 'PATS-ZERO-001',
            'full_name' => 'Magang Nol',
            'position' => 'Intern',
            'team' => 'DOCUMENT',
            'start_date' => now()->toDateString(),
            'base_salary' => 0,
            'contract_kind' => 'INTERNSHIP',
        ]);
        $resZero->assertRedirect();
        $resZero->assertSessionHasNoErrors();

        $empZero = Employee::where('nik', 'PATS-ZERO-001')->firstOrFail();
        $this->assertSame(0.0, (float) $empZero->base_salary);

        $uNull = $this->createUserWithRole('R-DO');
        $empNull = $this->createEmployeeForUser($uNull, [
            'nik' => 'PATS-NULL-001',
            'base_salary' => null,
        ]);
        $this->assertNull($empNull->fresh()->base_salary);

        $this->get('/hrm')->assertStatus(200);
    }

    /**
     * @testdox T2-R1.9-05: Non-HR roles (R-DOC, R-FLD) cannot read employee salaries via /hrm
     */
    public function test_t2_r1_9_05_non_hr_roles_blocked_from_reading_employee_salaries(): void
    {
        $this->seedRolesAndPermissions();
        $u = $this->createUserWithRole('R-DO');
        $emp = $this->createEmployeeForUser($u, ['base_salary' => 15000000]);

        $this->actingAsRole('R-DOC');
        $this->get('/hrm')->assertStatus(403);
        $this->get("/hrm/employees/{$emp->id}")->assertStatus(403);

        $this->actingAsRole('R-FLD');
        $this->get('/hrm')->assertStatus(403);
        $this->get("/hrm/employees/{$emp->id}")->assertStatus(403);
    }
}
