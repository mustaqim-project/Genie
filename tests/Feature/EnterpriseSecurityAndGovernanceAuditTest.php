<?php

namespace Tests\Feature;

use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\McpCredential;
use App\Models\PayrollRun;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseSecurityAndGovernanceAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithPermissions(string $roleCode, array $permCodes): User
    {
        $role = Role::firstOrCreate(
            ['code' => $roleCode],
            ['name' => "Role {$roleCode}", 'description' => "Test Role {$roleCode}"]
        );

        $permIds = [];
        foreach ($permCodes as $code) {
            $perm = Permission::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'module' => 'Test']
            );
            $permIds[] = $perm->id;
        }
        $role->permissions()->syncWithoutDetaching($permIds);

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh('roles.permissions');
    }

    public function test_auth_mobile_mcp_and_ssrf_security_hardening(): void
    {
        Mail::fake();
        $resetUser = $this->createUserWithPermissions('R-DOC', ['document.view']);
        $mcpGen = McpCredential::generateToken($resetUser, 'Reset Revoke Probe', ['customs:read']);

        $this->post(route('password.email'), ['email' => $resetUser->email])->assertStatus(200);

        $row = DB::table('password_reset_tokens')->where('email', $resetUser->email)->first();
        $this->assertNotNull($row);
        $this->assertSame(64, strlen($row->token)); // SHA-256 hashed, never plaintext

        // Expired token (> 30 min) rejected
        $expiredRaw = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $resetUser->email],
            ['token' => hash('sha256', $expiredRaw), 'created_at' => now()->subMinutes(45)]
        );
        $this->post(route('password.update'), [
            'email' => $resetUser->email,
            'token' => $expiredRaw,
            'password' => 'NewEnterprisePass!99',
            'password_confirmation' => 'NewEnterprisePass!99',
        ])->assertOk()->assertViewIs('auth.reset-expired');

        // Valid fresh token resets password & revokes MCP credential
        $freshRaw = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $resetUser->email],
            ['token' => hash('sha256', $freshRaw), 'created_at' => now()]
        );
        $this->post(route('password.update'), [
            'email' => $resetUser->email,
            'token' => $freshRaw,
            'password' => 'NewEnterprisePass!99',
            'password_confirmation' => 'NewEnterprisePass!99',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewEnterprisePass!99', $resetUser->fresh()->password));
        $this->assertNotNull($mcpGen['model']->fresh()->revoked_at);

        // Mobile & MCP token isolation + mobile login lockout
        $admin = $this->createUserWithPermissions('R-ADM', ['setting.manage', 'document.view', 'ai.view']);
        $admin->update(['password' => Hash::make('CorrectPass!123')]);

        $mobileToken = McpCredential::generateToken($admin, 'Mobile Only', ['*'], 'mobile')['token'];
        $mcpToken = McpCredential::generateToken($admin, 'Claude MCP Only', ['*'], 'claude')['token'];

        $this->withToken($mobileToken)->getJson('/api/mcp/tools')->assertStatus(403);
        $this->withToken($mcpToken)->getJson('/api/v1/mobile/me')->assertStatus(403);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/mobile/auth/login', [
                'email' => $admin->email,
                'password' => 'WrongPassword!1',
            ])->assertStatus(401);
        }
        $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $admin->email,
            'password' => 'WrongPassword!1',
        ])->assertStatus(429);

        // MCP Dual RBAC, settings redaction, writable allowlist & token revoke IDOR
        $docUser = $this->createUserWithPermissions('R-DOC', ['document.view', 'ai.view']);
        $owner = $this->createUserWithPermissions('R-OWN', ['setting.manage', 'finance.ap_approve', 'ai.view']);
        SystemSetting::set('ceisa_password', 'SuperSecretCeisa99!', 'ceisa');

        $docWideToken = McpCredential::generateToken($docUser, 'Doc Wide Scope', ['*'])['token'];
        $this->withToken($docWideToken)->postJson('/api/mcp/execute', [
            'tool' => 'system_settings_manage',
            'arguments' => ['action' => 'get_all'],
        ])->assertStatus(403)->assertJsonPath('error.code', -32003);

        $ownerCred = McpCredential::generateToken($owner, 'Owner Token', ['*']);
        $getAllResp = $this->withToken($ownerCred['token'])->postJson('/api/mcp/execute', [
            'tool' => 'system_settings_manage',
            'arguments' => ['action' => 'get_all'],
        ])->assertStatus(200);
        $this->assertStringContainsString('REDACTED', (string) ($getAllResp->json('result.structured_data.settings.ceisa_password') ?? ''));

        $this->withToken($ownerCred['token'])->postJson('/api/mcp/execute', [
            'tool' => 'system_settings_manage',
            'arguments' => ['action' => 'update_setting', 'key' => 'ceisa_password', 'value' => 'Hacked!'],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', false);

        $aiViewer = $this->createUserWithPermissions('R-AI-VIEW', ['ai.approve']);
        $this->actingAs($aiViewer)
            ->delete(route('settings.mcp.tokens.revoke', $ownerCred['model']->id))
            ->assertStatus(403);

        // Controller RBAC gates & AI SSRF guard
        $vendor = ShippingVendor::create(['name' => 'PT Vendor RBAC', 'code' => 'VRB01', 'type' => 'SHIPPING_LINE']);
        $this->actingAs($docUser)->postJson(route('ai.settings.update'), [
            'provider' => 'openai',
            'endpoint' => 'https://api.openai.com/v1',
            'default_model' => 'gpt-4o-mini',
        ])->assertStatus(403);

        $this->actingAs($docUser)->patchJson(route('vendors.toggle-status', $vendor->id))->assertStatus(403);
        $this->actingAs($docUser)->postJson(route('config.import-document'), ['nomor_aju' => '04030001'])->assertStatus(403);

        $this->actingAs($admin)->postJson(route('ai.settings.update'), [
            'provider' => 'custom',
            'endpoint' => 'http://169.254.169.254/latest/meta-data',
            'default_model' => 'local-model',
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson(route('ai.settings.update'), [
            'provider' => 'custom',
            'endpoint' => 'http://127.0.0.1:8080/v1',
            'default_model' => 'local-model',
        ])->assertStatus(422);

        // Configurable strict CSP enforcement & report-uri
        config([
            'security.csp_enforce' => true,
            'security.csp_report_uri' => '/csp-report',
        ]);
        $cspRes = $this->actingAs($admin)->get(route('dashboard'))->assertStatus(200);
        $this->assertFalse($cspRes->headers->has('Content-Security-Policy-Report-Only'));
        $this->assertStringContainsString('report-uri /csp-report;', (string) $cspRes->headers->get('Content-Security-Policy'));
        config(['security.csp_enforce' => false, 'security.csp_report_uri' => null]);

        // Operational health check detects 95-day-old active MCP credential
        DB::table('mcp_credentials')->where('id', $ownerCred['model']->id)->update([
            'created_at' => now()->subDays(95),
        ]);
        $this->assertSame(0, Artisan::call('ops:health-check', ['--json' => true]));
        $healthPayload = json_decode(Artisan::output(), true);
        $this->assertTrue($healthPayload['healthy'] ?? false);
        $this->assertGreaterThanOrEqual(1, $healthPayload['mcp_governance']['mcp_stale_tokens_count'] ?? 0);

        // External gateway smoke readiness runs cleanly offline
        $this->assertSame(0, Artisan::call('ops:smoke-external', ['--json' => true]));
        $smokePayload = json_decode(Artisan::output(), true);
        $this->assertSame('dry-run', $smokePayload['mode'] ?? null);
        $this->assertCount(4, $smokePayload['gateways'] ?? []);
    }

    public function test_financial_idempotency_employee_soft_delete_and_fixed_routes(): void
    {
        $admin = $this->createUserWithPermissions('R-OWN', [
            'document.view', 'finance.view', 'finance.pay', 'finance.ap_approve', 'hrm.manage', 'accounting.view',
        ]);

        // Seed minimal COA & Bank Account
        ChartOfAccount::create(['code' => '1-1110', 'name' => 'Kas Kecil', 'type' => 'ASSET']);
        ChartOfAccount::create(['code' => '1-1120', 'name' => 'Bank Mandiri', 'type' => 'ASSET']);
        $bankCoa = ChartOfAccount::create(['code' => '1-1130', 'name' => 'Bank BCA', 'type' => 'ASSET']);
        $arCoa = ChartOfAccount::create(['code' => '1-1200', 'name' => 'Piutang Usaha', 'type' => 'ASSET']);
        ChartOfAccount::create(['code' => '1-1300', 'name' => 'Talangan Pabean Operasional', 'type' => 'ASSET']);
        ChartOfAccount::create(['code' => '1-1400', 'name' => 'Talangan Pabean', 'type' => 'ASSET']);
        ChartOfAccount::create(['code' => '4-1100', 'name' => 'Pendapatan Jasa PPJK', 'type' => 'REVENUE']);
        ChartOfAccount::create(['code' => '5-1100', 'name' => 'Beban Vendor', 'type' => 'EXPENSE']);
        ChartOfAccount::create(['code' => '2-1100', 'name' => 'Hutang Usaha AP', 'type' => 'LIABILITY']);
        ChartOfAccount::create(['code' => '2-1600', 'name' => 'PPN Keluaran', 'type' => 'LIABILITY']);
        $bankAcc = CashBankAccount::create(['name' => 'BCA Operasional', 'bank' => 'BCA', 'account_no' => '11223344']);

        $client = Client::create(['name' => 'PT Audit Client', 'code' => 'CLAUDIT']);
        $vendor = ShippingVendor::create(['name' => 'PT Audit Line', 'code' => 'VAUD', 'type' => 'SHIPPING_LINE']);
        $shipment = Shipment::create([
            'project_no' => 'SHP-AUD-001',
            'client_id' => $client->id,
            'shipping_vendor_id' => $vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-AUDIT-001',
            'status_tahap' => 'DELIVERED_POD',
        ]);

        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-AUDIT-001',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 1000000,
            'subtotal_idr' => 1000000,
            'ppn_jasa_idr' => 11000,
            'total_tagihan_idr' => 1011000,
            'sisa_tagihan_idr' => 1011000,
            'status' => 'UNPAID',
        ]);

        // Double markAsPaid produces only 1 CashBankTransaction
        $this->actingAs($admin)->post(route('finance.invoices.pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'account_id' => $bankAcc->id,
        ])->assertStatus(302);
        $this->actingAs($admin)->postJson(route('finance.invoices.pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'account_id' => $bankAcc->id,
        ])->assertStatus(200);

        $this->assertSame(1, CashBankTransaction::where('ref_type', 'CLIENT_INVOICE')->where('ref_id', $invoice->id)->count());

        // Double VendorBill approve blocked on 2nd call
        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-AUDIT-001',
            'amount' => 500000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);
        $this->actingAs($admin)->post(route('finance.bills.approve', $bill->id))->assertStatus(302);
        $this->actingAs($admin)->postJson(route('finance.bills.approve', $bill->id))->assertStatus(422);

        // Employee soft delete preserves trashed record + INACTIVE status
        $emp = Employee::create([
            'nik' => 'EMP-AUD-01',
            'full_name' => 'Karyawan Audit',
            'position' => 'Staff',
            'team' => 'DOCUMENT',
            'start_date' => now()->toDateString(),
            'status' => 'ACTIVE',
            'base_salary' => 6000000,
        ]);
        $this->actingAs($admin)->delete(route('hrm.employees.destroy', $emp->id))->assertStatus(302);
        $this->assertNull(Employee::find($emp->id));
        $trashed = Employee::withTrashed()->find($emp->id);
        $this->assertNotNull($trashed);
        $this->assertSame('INACTIVE', $trashed->status);

        // Live fixed routes: /finance/bills -> 200, /bc-20/recommend-hs -> 200 (not 404!)
        $plainRes = $this->actingAs($admin)->get(route('finance.bills.index'))->assertStatus(200);
        $this->assertFalse($plainRes->headers->has('Content-Encoding'));
        $this->assertSame((string) strlen((string) $plainRes->getContent()), (string) $plainRes->headers->get('Content-Length'));

        $gzipRes = $this->actingAs($admin)
            ->withHeaders(['Accept-Encoding' => 'gzip, deflate'])
            ->get(route('finance.bills.index'))
            ->assertStatus(200);
        $this->assertSame('gzip', $gzipRes->headers->get('Content-Encoding'));
        $this->assertStringContainsString('Accept-Encoding', (string) $gzipRes->headers->get('Vary'));
        $this->assertSame((string) strlen((string) $gzipRes->getContent()), (string) $gzipRes->headers->get('Content-Length'));
        $this->assertStringContainsString('</html>', (string) @gzdecode((string) $gzipRes->getContent()));

        $this->actingAs($admin)->get('/bc-20/recommend-hs?q=laptop')->assertStatus(200);
    }
}
