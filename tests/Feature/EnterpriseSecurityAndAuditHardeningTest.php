<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\McpCredential;
use App\Models\Role;
use App\Models\Todo;
use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EnterpriseSecurityAndAuditHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_security_headers_and_api_rate_limiters_are_active(): void
    {
        $webRes = $this->get(route('login'));
        $webRes->assertStatus(200);
        $webRes->assertHeader('X-Content-Type-Options', 'nosniff');
        $webRes->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $webRes->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $webRes->assertHeader('Permissions-Policy');

        $loginRes = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $this->admin->email,
            'password' => 'password',
            'device_name' => 'Audit Spec Device',
        ]);

        $loginRes->assertStatus(200);
        $loginRes->assertHeader('X-Content-Type-Options', 'nosniff');
        $loginRes->assertHeader('X-RateLimit-Limit');
    }

    public function test_mobile_api_enforces_idor_ownership_and_maker_checker_sod(): void
    {
        $staffA = User::create([
            'name' => 'Staff A',
            'email' => 'staff.a@agungtrans.co.id',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $staffB = User::create([
            'name' => 'Staff B',
            'email' => 'staff.b@agungtrans.co.id',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $finRole = Role::where('code', 'R-FIN')->firstOrFail();
        $staffA->roles()->sync([$finRole->id]);

        $tokenA = McpCredential::generateToken($staffA, 'Staff A Mobile', ['*'], 'mobile_app');
        $tokenB = McpCredential::generateToken($staffB, 'Staff B Mobile', ['*'], 'mobile_app');

        // 1. Staff B creates a Todo; Staff A (non-admin without project.manage) cannot mutate it
        $todoB = Todo::create([
            'title' => 'Private Task Staff B',
            'priority' => 'MEDIUM',
            'status' => 'TODO',
            'assigned_to_user_id' => $staffB->id,
            'created_by_user_id' => $staffB->id,
        ]);

        $this->withHeaders(['Authorization' => 'Bearer ' . $tokenA['token']])
            ->postJson("/api/v1/mobile/todos/{$todoB->id}/status", ['status' => 'DONE'])
            ->assertStatus(403);

        // 2. Staff B cannot query another user's daily route via Mobile API (403)
        $this->withHeaders(['Authorization' => 'Bearer ' . $tokenB['token']])
            ->getJson('/api/v1/mobile/sales/route?sales_user_id=' . $staffA->id)
            ->assertStatus(403);

        // 3. Maker-Checker SoD on VendorBill approval
        $this->actingAs($staffA);
        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'ref_no' => 'BILL-SOD-001',
            'amount' => 1500000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);

        $this->withHeaders(['Authorization' => 'Bearer ' . $tokenA['token']])
            ->postJson("/api/v1/mobile/finance/bills/{$bill->id}/approve")
            ->assertStatus(403);
    }

    public function test_extended_auditable_models_record_logs_and_redact_secrets(): void
    {
        $this->actingAs($this->admin);

        $asset = Asset::create([
            'code' => 'AST-AUD-01',
            'name' => 'Server Rack Dell',
            'category' => 'IT',
            'ownership_scope' => 'COMPANY',
            'status' => 'AVAILABLE',
            'condition' => 'GOOD',
            'purchase_value' => 25000000,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'object_type' => 'Asset',
            'object_id' => $asset->id,
            'action' => 'CREATE',
        ]);

        $issued = McpCredential::generateToken($this->admin, 'Audit MCP Token Test', ['*'], 'claude_desktop');
        $credLog = AuditLog::where('object_type', 'McpCredential')
            ->where('object_id', $issued['model']->id)
            ->where('action', 'CREATE')
            ->first();

        $this->assertNotNull($credLog);
        $this->assertArrayNotHasKey('token_hash', $credLog->new_value ?? []);
    }

    public function test_pwa_manifest_exists_and_is_valid_json(): void
    {
        $manifestPath = public_path('manifest.json');
        $this->assertFileExists($manifestPath);

        $decoded = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($decoded);
        $this->assertSame('GENIE ERP', $decoded['short_name'] ?? null);
        $this->assertSame('standalone', $decoded['display'] ?? null);
    }
}
