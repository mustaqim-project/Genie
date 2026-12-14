<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Client;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McpStrictToolVisibilityAndScopeIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_provider_tools_list_and_rest_manifest_only_expose_accessible_tools(): void
    {
        // Even if owner is SuperAdmin, a token scoped strictly to ['customs:read']
        // must ONLY advertise customs read/inspect tools to the AI provider.
        $customsReadToken = McpCredential::generateToken($this->admin, 'Customs Read Only', ['customs:read'])['token'];

        foreach ([
            $this->withToken($customsReadToken)->getJson('/api/mcp/tools')->assertOk()->json('tools'),
            $this->withToken($customsReadToken)->postJson('/api/mcp', [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/list',
            ])->assertOk()->json('result.tools'),
            $this->postJson("/api/mcp/connect/{$customsReadToken}", [
                'jsonrpc' => '2.0',
                'id' => 2,
                'method' => 'tools/list',
            ])->assertOk()->json('result.tools'),
        ] as $listedTools) {
            $names = array_column($listedTools, 'name');
            $this->assertContains('customs_check_hs_code', $names);
            $this->assertContains('customs_manage_bc20', $names);
            $this->assertContains('customs_manage_bc30', $names);
            $this->assertContains('customs_check_ceisa_status', $names);

            $this->assertNotContains('finance_get_summary', $names);
            $this->assertNotContains('finance_manage_invoice', $names);
            $this->assertNotContains('accounting_get_profit_loss', $names);
            $this->assertNotContains('accounting_reports', $names);
            $this->assertNotContains('tax_get_summary', $names);
            $this->assertNotContains('hrm_get_payroll_summary', $names);
            $this->assertNotContains('hrm_get_attendance_summary', $names);
            $this->assertNotContains('crm_search_clients', $names);
            $this->assertNotContains('master_data_manage', $names);
            $this->assertNotContains('system_settings_manage', $names);
            $this->assertNotContains('mcp_approve_action', $names);
            $this->assertNotContains('mcp_delete_record', $names);
            $this->assertNotContains('mcp_list_pending_approvals', $names);
        }

        // Calling an unpermitted tool directly returns 403 even if token owner is SuperAdmin
        $this->withToken($customsReadToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => ['name' => 'finance_get_summary', 'arguments' => []],
        ])->assertStatus(403)->assertJsonPath('error.code', -32003);
    }

    public function test_finance_read_does_not_leak_accounting_or_tax_and_settings_read_does_not_leak_master_data(): void
    {
        $finOnlyToken = McpCredential::generateToken($this->admin, 'Finance Only', ['finance:read'])['token'];

        $finTools = array_column($this->withToken($finOnlyToken)->getJson('/api/mcp/tools')->assertOk()->json('tools'), 'name');
        $this->assertContains('finance_get_summary', $finTools);
        $this->assertContains('finance_manage_invoice', $finTools);
        $this->assertNotContains('accounting_get_profit_loss', $finTools);
        $this->assertNotContains('accounting_reports', $finTools);
        $this->assertNotContains('tax_get_summary', $finTools);

        $this->withToken($finOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => ['name' => 'accounting_get_profit_loss', 'arguments' => []],
        ])->assertStatus(403);

        $this->withToken($finOnlyToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => ['name' => 'tax_get_summary', 'arguments' => []],
        ])->assertStatus(403);

        // settings:read must only expose system_settings_manage, NOT master_data_manage
        $settingsToken = McpCredential::generateToken($this->admin, 'Settings Only', ['settings:read'])['token'];
        $settingsTools = array_column($this->withToken($settingsToken)->getJson('/api/mcp/tools')->assertOk()->json('tools'), 'name');
        $this->assertContains('system_settings_manage', $settingsTools);
        $this->assertNotContains('master_data_manage', $settingsTools);

        $this->withToken($settingsToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 12,
            'method' => 'tools/call',
            'params' => [
                'name' => 'master_data_manage',
                'arguments' => ['action' => 'list', 'entity' => 'cash_bank_accounts'],
            ],
        ])->assertStatus(403);
    }

    public function test_pending_approvals_tool_respects_token_scopes_and_payroll_requires_hrm_payroll(): void
    {
        $client = Client::firstOrFail();
        $shipment = Shipment::create([
            'project_no' => 'SHP-MCP-SCOPE-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-MCP-SCOPE-01',
            'status_tahap' => 'DOCUMENT_RECEIVED',
        ]);
        VendorBill::create([
            'vendor_type' => 'SHIPPING_LINE',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-SECRET-FIN-01',
            'amount' => 9500000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);

        // SuperAdmin token limited to ['customs:approve'] must NOT see VENDOR_BILL in mcp_list_pending_approvals
        $customsApproveToken = McpCredential::generateToken($this->admin, 'Customs Approve Only', ['customs:approve'])['token'];
        $res = $this->withToken($customsApproveToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 20,
            'method' => 'tools/call',
            'params' => ['name' => 'mcp_list_pending_approvals', 'arguments' => ['type' => 'ALL']],
        ])->assertOk();

        $categories = array_column($res->json('result.structured_data.pending_approvals') ?? [], 'category');
        $this->assertContains('CUSTOMS_DECLARATION', $categories);
        $this->assertNotContains('VENDOR_BILL', $categories);
        $this->assertNotContains('AI_ACTION_QUEUE', $categories);

        // User with hrm.view (without hrm.payroll) cannot see or call hrm_get_payroll_summary even with wildcard token
        $hrAttRole = Role::firstOrCreate(['code' => 'R-HR-ATT-ONLY'], ['name' => 'HR Attendance Only']);
        $hrmViewPerm = Permission::firstOrCreate(['code' => 'hrm.view'], ['name' => 'hrm.view', 'module' => 'HRM']);
        $hrAttRole->permissions()->sync([$hrmViewPerm->id]);
        $hrAttUser = User::factory()->create(['is_active' => true]);
        $hrAttUser->roles()->sync([$hrAttRole->id]);

        $hrWildToken = McpCredential::generateToken($hrAttUser, 'HR Wildcard', ['*'])['token'];
        $hrTools = array_column($this->withToken($hrWildToken)->getJson('/api/mcp/tools')->assertOk()->json('tools'), 'name');
        $this->assertContains('hrm_get_attendance_summary', $hrTools);
        $this->assertNotContains('hrm_get_payroll_summary', $hrTools);

        $this->withToken($hrWildToken)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 21,
            'method' => 'tools/call',
            'params' => ['name' => 'hrm_get_payroll_summary', 'arguments' => []],
        ])->assertStatus(403);
    }
}
