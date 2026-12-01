<?php

namespace Tests\Feature;

use App\Domain\Mcp\Tools\McpToolRegistry;
use App\Models\BiometricConsent;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileApiAndMcpEnterpriseTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_mobile_api_auth_and_all_enterprise_endpoints(): void
    {
        // Siapkan employee terhubung untuk tes HRM mobile clock-in
        $emp = Employee::create([
            'nik' => 'EMP-MOB-01',
            'user_id' => $this->admin->id,
            'full_name' => 'Mobile Field Tester',
            'position' => 'Account Executive',
            'team' => 'SALES',
            'work_mode' => 'FIELD',
            'status' => 'ACTIVE',
        ]);

        BiometricConsent::create([
            'employee_id' => $emp->id,
            'consent_at' => now(),
            'retention_until' => now()->addYears(2)->toDateString(),
        ]);

        // 1. Unauthenticated must return 401
        $this->getJson('/api/v1/mobile/me')->assertStatus(401);

        // 2. Login Mobile
        $loginRes = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $this->admin->email,
            'password' => 'password',
            'device_name' => 'Android Pixel 9',
        ]);

        $loginRes->assertStatus(200)->assertJsonPath('success', true);
        $token = $loginRes->json('access_token');
        $this->assertNotEmpty($token);

        $headers = ['Authorization' => 'Bearer ' . $token];

        // 3. Profile, Dashboard & Settings
        $this->withHeaders($headers)->getJson('/api/v1/mobile/me')->assertStatus(200)->assertJsonPath('user.email', $this->admin->email);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/dashboard')->assertStatus(200)->assertJsonPath('success', true);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/settings')->assertStatus(200)->assertJsonPath('success', true);

        // 4. Core Shipments, DO & Traffic
        $this->withHeaders($headers)->getJson('/api/v1/mobile/shipments')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/shipments/system-sources')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/do')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/traffic')->assertStatus(200);

        // 5. Salesman Tracking Ping, Live, Activity Report, CRM & Inbox
        $this->withHeaders($headers)->postJson('/api/v1/mobile/sales/ping', [
            'latitude' => -6.1754,
            'longitude' => 106.8272,
            'battery_level' => 92,
            'activity_type' => 'MOVING',
        ])->assertStatus(201);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/sales/live')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/sales/targets')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/sales/activity-report')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/inbox')->assertStatus(200);
        $this->withHeaders($headers)->postJson('/api/v1/mobile/crm/clients', [
            'name' => 'PT Mobile Client Baru',
            'phone' => '08123456789',
        ])->assertStatus(201);

        // 6. HRM Mobile Clock-In
        $this->withHeaders($headers)->postJson('/api/v1/mobile/hrm/clock', [
            'kind' => 'CLOCK_IN',
            'lat' => -7.2575,
            'lng' => 112.7521,
            'accuracy_m' => 10,
        ])->assertStatus(201)->assertJsonPath('data.attendance_mode', 'FIELD');
        $this->withHeaders($headers)->getJson('/api/v1/mobile/hrm/attendance')->assertStatus(200);

        // 7. Finance & Accounting
        $this->withHeaders($headers)->getJson('/api/v1/mobile/finance/summary')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/accounting/trial-balance')->assertStatus(200);

        // 8. Assets, Projects, Todos, Calendar
        $this->withHeaders($headers)->getJson('/api/v1/mobile/assets')->assertStatus(200);
        $this->withHeaders($headers)->postJson('/api/v1/mobile/projects', [
            'name' => 'Mobile Rollout Project',
            'category' => 'IT',
            'priority' => 'HIGH',
        ])->assertStatus(201);
        $this->withHeaders($headers)->postJson('/api/v1/mobile/todos', [
            'title' => 'Review API Docs',
            'priority' => 'MEDIUM',
        ])->assertStatus(201);
        $this->withHeaders($headers)->postJson('/api/v1/mobile/calendar', [
            'title' => 'Sync Mobile Sprint',
            'event_type' => 'MEETING',
            'start_at' => now()->addDay()->toDateTimeString(),
        ])->assertStatus(201);

        // 9. Logout revokes token
        $this->withHeaders($headers)->postJson('/api/v1/mobile/auth/logout')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/mobile/me')->assertStatus(401);
    }

    public function test_mcp_registry_and_enterprise_tools_execution(): void
    {
        $registry = app(McpToolRegistry::class);
        $expectedTools = [
            'sales_tracking_manage',
            'core_risk_and_pull',
            'accounting_reports',
            'hrm_enterprise_manage',
            'asset_manage',
            'project_todo_manage',
            'calendar_manage',
            'system_settings_manage',
        ];

        foreach ($expectedTools as $toolName) {
            $this->assertTrue($registry->hasTool($toolName), "MCP tool {$toolName} harus terdaftar.");
        }

        // Buat McpCredential dengan scope '*' untuk memanggil /api/mcp/execute
        $mcpToken = 'mcp_ent_' . \Illuminate\Support\Str::random(40);
        \App\Models\McpCredential::create([
            'user_id' => $this->admin->id,
            'name' => 'Enterprise MCP Test Token',
            'provider_hint' => 'antigravity',
            'scope_roles' => ['*'],
            'token_hash' => hash('sha256', $mcpToken),
            'expires_at' => now()->addDay(),
        ]);
        $headers = ['Authorization' => 'Bearer ' . $mcpToken];

        $this->withHeaders($headers)->getJson('/api/mcp/tools')->assertStatus(200);

        $this->withHeaders($headers)->postJson('/api/mcp/execute', [
            'tool' => 'sales_tracking_manage',
            'arguments' => ['action' => 'live_status'],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $this->withHeaders($headers)->postJson('/api/mcp/execute', [
            'tool' => 'core_risk_and_pull',
            'arguments' => ['action' => 'system_sources'],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $this->withHeaders($headers)->postJson('/api/mcp/execute', [
            'tool' => 'accounting_reports',
            'arguments' => ['report' => 'trial_balance'],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $this->withHeaders($headers)->postJson('/api/mcp/execute', [
            'tool' => 'hrm_enterprise_manage',
            'arguments' => ['action' => 'workforce_analytics'],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $this->withHeaders($headers)->postJson('/api/mcp/execute', [
            'tool' => 'asset_manage',
            'arguments' => ['action' => 'create', 'code' => 'AST-MCP-01', 'name' => 'Gudang MCP', 'category' => 'BUILDING', 'ownership_scope' => 'COMPANY_FACILITY', 'purchase_value' => 1000000000],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $this->withHeaders($headers)->postJson('/api/mcp/execute', [
            'tool' => 'project_todo_manage',
            'arguments' => ['action' => 'create_project', 'name' => 'Proyek via MCP', 'category' => 'IT', 'priority' => 'HIGH'],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $this->withHeaders($headers)->postJson('/api/mcp/execute', [
            'tool' => 'calendar_manage',
            'arguments' => ['action' => 'create_event', 'title' => 'Meeting via MCP', 'event_type' => 'MEETING'],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $this->withHeaders($headers)->postJson('/api/mcp/execute', [
            'tool' => 'system_settings_manage',
            'arguments' => ['action' => 'update_setting', 'key' => 'sales_ping_interval_sec', 'value' => 25],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true)->assertJsonPath('result.structured_data.value', 25);
    }
}
