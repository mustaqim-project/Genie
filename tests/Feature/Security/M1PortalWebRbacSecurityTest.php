<?php

namespace Tests\Feature\Security;

use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\DocumentTemplate;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class M1PortalWebRbacSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected Client $client;
    protected Shipment $shipment;
    protected Quotation $quotation;
    protected ClientInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->client = Client::first() ?? Client::create([
            'code' => 'CL-SEC-01',
            'name' => 'PT Security Test',
            'npwp' => '01.234.567.8-901.000',
            'address' => 'Jakarta',
            'email' => 'client@security-test.local',
        ]);

        $this->shipment = Shipment::withoutGlobalScopes()->first() ?? Shipment::create([
            'project_no' => 'PRJ-SEC-001',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-SEC-001',
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        $this->quotation = Quotation::first() ?? Quotation::create([
            'quotation_no' => 'QUO-SEC-001',
            'client_id' => $this->client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'subtotal_idr' => 10000000,
            'ppn_idr' => 1100000,
            'total_idr' => 11100000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
        ]);

        $this->invoice = ClientInvoice::first() ?? ClientInvoice::create([
            'invoice_no' => 'INV-SEC-001',
            'client_id' => $this->client->id,
            'shipment_id' => $this->shipment->id,
            'tanggal' => now(),
            'jatuh_tempo' => now()->addDays(14),
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 1100000,
            'total_tagihan_idr' => 11100000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 11100000,
            'status' => 'UNPAID',
        ]);
    }

    public function test_portal_index_returns_404_and_never_falls_back_to_latest_shipment(): void
    {
        $freshShipment = Shipment::create([
            'project_no' => 'PRJ-SECRET-LATEST-999',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-SECRET-LATEST-999',
            'status_tahap' => 'DOC_COLLECTING',
            'portal_token' => null,
            'portal_expires_at' => null,
        ]);

        $response = $this->get('/portal');
        $response->assertStatus(404);
        $response->assertDontSee('PRJ-SECRET-LATEST-999');
        $response->assertDontSee('BL-SECRET-LATEST-999');

        $freshShipment->refresh();
        $this->assertNull($freshShipment->portal_token);
        $this->assertNull($freshShipment->portal_expires_at);

        $unknownResponse = $this->get('/portal/UNKNOWN-TOKEN-XYZ');
        $unknownResponse->assertStatus(404);
        $unknownResponse->assertDontSee('PRJ-SECRET-LATEST-999');
    }

    public function test_unscoped_portal_shipment_upload_route_is_removed(): void
    {
        $response = $this->post("/portal/{$this->shipment->id}/upload", [
            'document_type' => 'INVOICE',
        ]);

        $this->assertTrue(in_array($response->status(), [404, 405], true));
    }

    public function test_generate_portal_token_requires_authentication_and_document_permission(): void
    {
        $url = route('core.document.generate-portal', $this->shipment->id);

        // Guest
        $this->post($url, ['duration_days' => 7])->assertRedirect(route('login'));

        // Unauthorized role (R-HR lacks document.view / document.edit)
        $hrUser = User::where('email', 'hr@agungtrans.co.id')->firstOrFail();
        $this->actingAs($hrUser)
            ->postJson($url, ['duration_days' => 7])
            ->assertStatus(403);

        // Authorized role (R-DOC has document.view & document.edit)
        $docUser = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();
        $resp = $this->actingAs($docUser)
            ->postJson($url, ['duration_days' => 10]);

        $resp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('duration_days', 10);

        $this->shipment->refresh();
        $this->assertNotEmpty($this->shipment->portal_token);
    }

    public function test_portal_track_records_client_portal_activity_with_valid_token_fk_or_null(): void
    {
        // 1. Generated token creates matching client_portal_tokens row & links activity.token_id
        $token = $this->shipment->generatePortalToken(7);
        $tokenHash = hash('sha256', $token);

        $tokenRow = DB::table('client_portal_tokens')->where('token_hash', $tokenHash)->first();
        $this->assertNotNull($tokenRow);
        $this->assertSame($this->shipment->client_id, $tokenRow->client_id);

        $this->get(route('portal.track', $token))->assertStatus(200);

        $this->assertDatabaseHas('client_portal_activity', [
            'token_id' => $tokenRow->id,
            'shipment_id' => $this->shipment->id,
            'action' => 'VIEW_TRACKING',
        ]);

        // 2. Legacy shipment with direct portal_token (no client_portal_tokens row) logs with nullable token_id
        $legacyToken = 'LEGACY-DIRECT-TOK-' . uniqid();
        $legacyShipment = Shipment::create([
            'project_no' => 'PRJ-LEGACY-PORTAL-01',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-LEGACY-01',
            'status_tahap' => 'DOC_COLLECTING',
            'portal_token' => $legacyToken,
            'portal_expires_at' => now()->addDays(5),
        ]);

        $this->get(route('portal.track', $legacyToken))->assertStatus(200);

        $activity = DB::table('client_portal_activity')
            ->where('shipment_id', $legacyShipment->id)
            ->first();
        $this->assertNotNull($activity);
        $this->assertNull($activity->token_id);
    }

    public function test_division_report_controller_enforces_rbac(): void
    {
        $indexUrl = route('reports.division.index');
        $exportUrl = route('reports.division.export', ['division' => 'marketing']);

        // Guest
        $this->get($indexUrl)->assertRedirect(route('login'));
        $this->get($exportUrl)->assertRedirect(route('login'));

        // Unauthorized roles
        $hrUser = User::where('email', 'hr@agungtrans.co.id')->firstOrFail();
        $docUser = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();
        $this->actingAs($hrUser)->get($indexUrl)->assertStatus(403);
        $this->actingAs($docUser)->get($exportUrl)->assertStatus(403);

        // Authorized roles (R-FIN, R-MGR)
        $finUser = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $this->actingAs($finUser)->get($indexUrl)->assertStatus(200);
        $this->actingAs($finUser)->get($exportUrl)->assertStatus(200);
    }

    public function test_document_template_controller_enforces_setting_view_and_manage_rbac(): void
    {
        $template = DocumentTemplate::first() ?? DocumentTemplate::create([
            'code' => 'TPL-SEC-01',
            'name' => 'Template Security Test',
            'category' => 'EMAIL',
            'division' => 'marketing',
            'subject' => 'Test Subject',
            'body' => 'Test Body',
            'is_active' => true,
        ]);

        // Guest
        $this->get(route('settings.templates.index'))->assertRedirect(route('login'));
        $this->post(route('settings.templates.store'), [])->assertRedirect(route('login'));

        // Unauthorized role (R-FIN has no setting.view or setting.manage)
        $finUser = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $this->actingAs($finUser)->get(route('settings.templates.index'))->assertStatus(403);
        $this->actingAs($finUser)->get(route('settings.templates.preview', $template->id))->assertStatus(403);
        $this->actingAs($finUser)->post(route('settings.templates.store'), [])->assertStatus(403);

        // View-only user (setting.view without setting.manage)
        $viewOnlyRole = Role::create(['code' => 'R-TPL-VIEW', 'name' => 'Template Viewer']);
        $settingViewPerm = Permission::where('code', 'setting.view')->firstOrFail();
        $viewOnlyRole->permissions()->sync([$settingViewPerm->id]);
        $viewOnlyUser = User::create([
            'name' => 'Template Viewer',
            'email' => 'tpl.viewer@agungtrans.co.id',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $viewOnlyUser->roles()->sync([$viewOnlyRole->id]);

        $this->actingAs($viewOnlyUser)->get(route('settings.templates.index'))->assertStatus(200);
        $this->actingAs($viewOnlyUser)->get(route('settings.templates.preview', $template->id))->assertStatus(200);
        $this->actingAs($viewOnlyUser)->post(route('settings.templates.store'), [
            'name' => 'Should Fail',
            'category' => 'EMAIL',
            'division' => 'marketing',
        ])->assertStatus(403);

        // Full admin (setting.view + setting.manage)
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin)->post(route('settings.templates.store'), [
            'name' => 'Admin Created Template',
            'category' => 'EMAIL',
            'division' => 'marketing',
            'subject' => 'Subject',
            'body' => 'Body',
        ])->assertRedirect();

        $this->assertDatabaseHas('document_templates', [
            'name' => 'Admin Created Template',
        ]);
    }

    public function test_email_preview_controller_enforces_granular_division_rbac(): void
    {
        Mail::fake();

        $hrUser = User::where('email', 'hr@agungtrans.co.id')->firstOrFail();
        $csUser = User::where('email', 'cs@agungtrans.co.id')->firstOrFail();
        $docUser = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();
        $finUser = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $trfUser = User::where('email', 'traffic.staff@agungtrans.co.id')->firstOrFail();

        // Guest checks
        $this->get(route('emails.preview.quotation', $this->quotation->id))->assertRedirect(route('login'));
        $this->post(route('crm.quotations.send-email', $this->quotation->id))->assertRedirect(route('login'));

        // R-HR blocked from all 8 email endpoints
        $this->actingAs($hrUser)->get(route('emails.preview.quotation', $this->quotation->id))->assertStatus(403);
        $this->actingAs($hrUser)->post(route('crm.quotations.send-email', $this->quotation->id))->assertStatus(403);
        $this->actingAs($hrUser)->get(route('emails.preview.invoice', $this->invoice->id))->assertStatus(403);
        $this->actingAs($hrUser)->post(route('finance.invoices.send-email', $this->invoice->id))->assertStatus(403);
        $this->actingAs($hrUser)->get(route('emails.preview.document', $this->shipment->id))->assertStatus(403);
        $this->actingAs($hrUser)->post(route('core.document.send-draft-email', $this->shipment->id))->assertStatus(403);
        $this->actingAs($hrUser)->get(route('emails.preview.traffic', $this->shipment->id))->assertStatus(403);
        $this->actingAs($hrUser)->post(route('core.traffic.send-eta-email', $this->shipment->id))->assertStatus(403);

        // Cross-division isolation
        $this->actingAs($csUser)->get(route('emails.preview.document', $this->shipment->id))->assertStatus(403);
        $this->actingAs($csUser)->post(route('core.document.send-draft-email', $this->shipment->id))->assertStatus(403);
        $this->actingAs($docUser)->get(route('emails.preview.invoice', $this->invoice->id))->assertStatus(403);
        $this->actingAs($docUser)->post(route('core.traffic.send-eta-email', $this->shipment->id))->assertStatus(403);

        // Authorized division roles succeed
        $this->actingAs($csUser)->get(route('emails.preview.quotation', $this->quotation->id))->assertStatus(200);
        $this->actingAs($csUser)->postJson(route('crm.quotations.send-email', $this->quotation->id), [
            'recipient_email' => 'client@security-test.local',
        ])->assertStatus(200);

        $this->actingAs($finUser)->get(route('emails.preview.invoice', $this->invoice->id))->assertStatus(200);
        $this->actingAs($finUser)->postJson(route('finance.invoices.send-email', $this->invoice->id), [
            'recipient_email' => 'client@security-test.local',
        ])->assertStatus(200);

        $this->actingAs($docUser)->get(route('emails.preview.document', $this->shipment->id))->assertStatus(200);
        $this->actingAs($docUser)->postJson(route('core.document.send-draft-email', $this->shipment->id), [
            'recipient_email' => 'client@security-test.local',
        ])->assertStatus(200);

        $this->actingAs($trfUser)->get(route('emails.preview.traffic', $this->shipment->id))->assertStatus(200);
        $this->actingAs($trfUser)->postJson(route('core.traffic.send-eta-email', $this->shipment->id), [
            'recipient_email' => 'client@security-test.local',
        ])->assertStatus(200);
    }

    public function test_quotation_convert_to_invoice_requires_crm_deal_permission(): void
    {
        $url = route('crm.quotations.convert-to-invoice', $this->quotation->id);

        // Guest
        $this->post($url)->assertRedirect(route('login'));

        // R-CS has crm.manage WITHOUT crm.deal -> must be blocked 403
        $csUser = User::where('email', 'cs@agungtrans.co.id')->firstOrFail();
        $this->actingAs($csUser)->post($url)->assertStatus(403);

        // R-FIN lacks crm.manage and crm.deal -> 403
        $finUser = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $this->actingAs($finUser)->post($url)->assertStatus(403);

        // R-AM has crm.manage AND crm.deal -> allowed
        $amUser = User::where('email', 'am@agungtrans.co.id')->firstOrFail();
        $response = $this->actingAs($amUser)->post($url);
        $response->assertRedirect();

        $this->assertDatabaseHas('client_invoices', [
            'quotation_id' => $this->quotation->id,
            'client_id' => $this->client->id,
        ]);
    }

    public function test_expired_portal_token_does_not_disclose_shipment_metadata(): void
    {
        $expiredToken = 'TOK-EXPIRED-SEC-' . uniqid();
        $secretShipment = Shipment::create([
            'project_no' => 'PRJ-EXP-LEAK-999',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-EXP-LEAK-999',
            'status_tahap' => 'DOC_COLLECTING',
            'portal_token' => $expiredToken,
            'portal_expires_at' => now()->subHour(),
        ]);

        $response = $this->get(route('portal.track', $expiredToken));

        $response->assertStatus(403);
        $response->assertViewIs('portal.expired');
        $response->assertSee('Tautan Pelacakan Telah Kedaluwarsa');
        $response->assertDontSee($secretShipment->project_no);
        $response->assertDontSee($secretShipment->nomor_bl_awb);
    }
}
