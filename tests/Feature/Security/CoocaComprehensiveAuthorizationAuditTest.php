<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Asset;
use App\Models\AttendanceLog;
use App\Models\Client;
use App\Models\Employee;
use App\Models\McpCredential;
use App\Models\PayrollRun;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\Todo;
use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CoocaComprehensiveAuthorizationAuditTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->superAdmin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->owner = $this->makeUserWithRole('R-OWN', 'owner.audit@agungtrans.test');
    }

    protected function makeUserWithRole(string $roleCode, string $email): User
    {
        $role = Role::where('code', $roleCode)->firstOrFail();
        $user = User::factory()->create([
            'email' => $email,
            'is_active' => true,
        ]);
        $user->roles()->sync([$role->id]);

        return $user->fresh('roles.permissions');
    }

    protected function makeCustomUser(string $email, array $permissionCodes): User
    {
        $role = Role::create([
            'name' => 'Audit Role ' . substr(md5($email), 0, 6),
            'code' => 'R-AUD-' . strtoupper(substr(md5($email), 0, 6)),
        ]);

        $permIds = Permission::whereIn('code', $permissionCodes)->pluck('id')->all();
        $role->permissions()->sync($permIds);

        $user = User::factory()->create([
            'email' => $email,
            'is_active' => true,
        ]);
        $user->roles()->sync([$role->id]);

        return $user->fresh('roles.permissions');
    }

    // =========================================================================
    // 1. DIRECT URL & ENDPOINT NEGATIVE/POSITIVE MATRIX ACROSS MODULES
    // =========================================================================

    public function test_unauthenticated_and_minimal_role_cannot_bypass_module_routes_via_direct_url(): void
    {
        $minimalUser = $this->makeCustomUser('minimal.audit@agungtrans.test', ['dashboard.view']);

        $protectedGets = [
            route('setting.index'),
            route('settings.roles.index'),
            route('settings.templates.index'),
            route('settings.error-logs.index'),
            route('settings.recycle-bin.index'),
            route('settings.mcp'),
            route('ai.index'),
            route('finance.invoices.index'),
            route('accounting.index'),
            route('accounting.governance.index'),
            route('hrm.index'),
            route('crm.quotations.index'),
            route('crm.sales-visits.index'),
            route('crm.sales-tracking.index'),
            route('bc20.index'),
            route('bc30.index'),
            route('core.do.index'),
            route('core.traffic.index'),
        ];

        // Unauthenticated requests must all redirect to login
        foreach ($protectedGets as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        // Minimal user with only dashboard.view must receive 403 on all module routes
        foreach ($protectedGets as $url) {
            $this->actingAs($minimalUser)
                ->get($url)
                ->assertStatus(403, "Expected 403 for minimal user on GET {$url}");
        }

        // Direct POST mutations without permission must return 403
        $this->actingAs($minimalUser)->post(route('settings.roles.store'), ['name' => 'Hack'])->assertStatus(403);
        $this->actingAs($minimalUser)->post(route('ai.test-connection'), [])->assertStatus(403);
        $this->actingAs($minimalUser)->post(route('crm.quotations.store'), [])->assertStatus(403);
        $this->actingAs($minimalUser)->post(route('hrm.employees.store'), [])->assertStatus(403);
        $this->actingAs($minimalUser)->post(route('accounting.close-period'), [])->assertStatus(403);
        $this->actingAs($minimalUser)->post(route('finance.invoices.store'), [])->assertStatus(403);
    }

    // =========================================================================
    // 2. PRIVILEGE ESCALATION, ROLE HIERARCHY & SESSION REVOCATION
    // =========================================================================

    public function test_delegated_manager_cannot_escalate_privileges_or_touch_protected_roles(): void
    {
        // Delegated manager holds setting.view + setting.manage + crm.view ONLY (no finance/hrm/document/ceisa)
        $delegatedManager = $this->makeCustomUser('delegated.mgr@agungtrans.test', [
            'setting.view',
            'setting.manage',
            'crm.view',
        ]);

        $adminRole = Role::where('code', 'R-ADM')->firstOrFail();
        $ownerRole = Role::where('code', 'R-OWN')->firstOrFail();
        $financeRole = Role::where('code', 'R-FIN')->firstOrFail();
        $docRole = Role::where('code', 'R-DOC')->firstOrFail();

        $financePayPerm = Permission::where('code', 'finance.pay')->firstOrFail();
        $crmViewPerm = Permission::where('code', 'crm.view')->firstOrFail();

        // Cannot modify R-ADM or R-OWN permissions
        $this->actingAs($delegatedManager)
            ->post(route('setting.roles.permissions', $adminRole->id), [
                'permissions' => [$crmViewPerm->id],
            ])
            ->assertStatus(403);

        $this->actingAs($delegatedManager)
            ->put(route('settings.roles.update', $ownerRole->id), [
                'name' => 'Hijacked Owner',
            ])
            ->assertStatus(403);

        // Cannot delete protected role
        $this->actingAs($delegatedManager)
            ->delete(route('settings.roles.destroy', $adminRole->id))
            ->assertStatus(403);

        // Cannot grant permissions they do not possess (permission ceiling)
        $this->actingAs($delegatedManager)
            ->post(route('settings.roles.store'), [
                'name' => 'Shadow Finance',
                'code' => 'R-SHADOW-FIN',
                'permissions' => [$financePayPerm->id],
            ])
            ->assertStatus(403);

        $this->assertDatabaseMissing('roles', ['code' => 'R-SHADOW-FIN']);

        // CAN create custom role strictly within own permission ceiling
        $this->actingAs($delegatedManager)
            ->post(route('settings.roles.store'), [
                'name' => 'CRM Viewer Clone',
                'code' => 'R-CRM-CLONE',
                'permissions' => [$crmViewPerm->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('roles', ['code' => 'R-CRM-CLONE']);

        // Cannot assign R-ADM / R-OWN or a role containing unheld permissions to another user
        $targetUser = $this->makeCustomUser('target.staff@agungtrans.test', ['dashboard.view']);

        $this->actingAs($delegatedManager)
            ->put(route('settings.roles.members.role', $targetUser->id), [
                'role_id' => $adminRole->id,
            ])
            ->assertStatus(403);

        $this->actingAs($delegatedManager)
            ->put(route('settings.roles.members.role', $targetUser->id), [
                'role_id' => $financeRole->id,
            ])
            ->assertStatus(403);

        $this->actingAs($delegatedManager)
            ->post(route('settings.roles.members.store'), [
                'name' => 'Escalated User',
                'email' => 'escalated.new@agungtrans.test',
                'password' => 'StrongPass123!',
                'role_id' => $docRole->id,
            ])
            ->assertStatus(403);
    }

    public function test_primary_super_admin_cannot_be_deactivated_and_deactivated_user_is_blocked_mid_session(): void
    {
        // Primary super admin cannot be deactivated via SettingController
        $this->actingAs($this->owner)
            ->post(route('setting.users.toggle-status', $this->superAdmin->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertTrue((bool) $this->superAdmin->fresh()->is_active);

        // Regular active user deactivated mid-session must be logged out on next request
        $staff = $this->makeCustomUser('active.staff@agungtrans.test', ['dashboard.view']);
        $staff->update(['is_active' => false]);

        $this->actingAs($staff->fresh())
            ->getJson(route('dashboard'))
            ->assertStatus(403);

        $this->actingAs($staff->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_profile_password_change_enforces_policy_and_revokes_api_tokens(): void
    {
        $user = $this->makeCustomUser('pwpolicy@agungtrans.test', ['dashboard.view']);
        $user->forceFill([
            'password' => Hash::make('OldPass12345'),
            'remember_token' => 'existing_remember_token_123',
        ])->save();
        McpCredential::generateToken($user, 'User Session MCP Token', ['customs:read']);
        $credential = McpCredential::where('user_id', $user->id)->latest()->firstOrFail();
        $credentialId = $credential->id;

        $this->assertNull($credential->revoked_at);

        // Weak password (< 10 chars or missing digits) must fail validation
        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'OldPass12345',
                'password' => 'weakpass',
                'password_confirmation' => 'weakpass',
            ])
            ->assertSessionHasErrors('password');

        // Password containing email prefix must fail validation
        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'OldPass12345',
                'password' => 'MyPwpolicy99',
                'password_confirmation' => 'MyPwpolicy99',
            ])
            ->assertSessionHasErrors('password');

        // Valid strong password succeeds and revokes active credentials + remember_token
        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'OldPass12345',
                'password' => 'Sup3rSecureKey99',
                'password_confirmation' => 'Sup3rSecureKey99',
            ])
            ->assertSessionHas('success');

        $this->assertNull($user->fresh()->remember_token);
        $this->assertNotNull(McpCredential::find($credentialId)->revoked_at);
    }

    // =========================================================================
    // 3. IDOR & DATA SCOPE AUTHORIZATION
    // =========================================================================

    public function test_idor_protections_on_todos_sales_visits_attendance_photo_and_1721_a1(): void
    {
        $userA = $this->makeCustomUser('idora@agungtrans.test', ['dashboard.view', 'crm.view', 'crm.manage', 'hrm.view']);
        $userB = $this->makeCustomUser('idorb@agungtrans.test', ['dashboard.view', 'crm.view', 'crm.manage', 'hrm.view']);

        // Todo IDOR: User B owns todo, User A cannot mutate status/delegate
        $todoB = Todo::create([
            'title' => 'Private Task User B',
            'status' => 'TODO',
            'priority' => 'MEDIUM',
            'created_by_user_id' => $userB->id,
            'assigned_to_user_id' => $userB->id,
        ]);

        $this->actingAs($userA)
            ->post(route('todos.status', $todoB->id), ['status' => 'DONE'])
            ->assertStatus(403);

        $this->actingAs($userA)
            ->post(route('todos.delegate', $todoB->id), ['assigned_to_user_id' => $userA->id])
            ->assertStatus(403);

        // SalesVisit IDOR: User B owns visit, User A cannot check-out or view photo
        $client = Client::create([
            'code' => 'CL-IDOR-01',
            'name' => 'PT Klien IDOR',
            'npwp' => '01.111.222.3-444.000',
            'email' => 'klien.idor@test.co.id',
        ]);

        $visitB = SalesVisit::create([
            'sales_user_id' => $userB->id,
            'client_id' => $client->id,
            'check_in_time' => now(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'photo_path' => 'uploads/nonexistent.jpg',
            'result_status' => 'FOLLOW_UP_REQUIRED',
        ]);

        $this->actingAs($userA)
            ->post(route('crm.sales-visits.check-out', $visitB->id), [
                'result_status' => 'DEAL_CLOSE',
                'notes' => 'Hijack attempt',
            ])
            ->assertStatus(403);

        $this->actingAs($userA)
            ->get(route('crm.sales-visits.photo', $visitB->id))
            ->assertStatus(403);

        // Employee 1721-A1 & Attendance Photo IDOR
        $empA = Employee::create([
            'user_id' => $userA->id,
            'nik' => 'EMP-IDOR-A',
            'full_name' => 'Employee A',
            'start_date' => '2025-01-01',
            'base_salary' => 7000000,
            'status' => 'ACTIVE',
        ]);
        $empB = Employee::create([
            'user_id' => $userB->id,
            'nik' => 'EMP-IDOR-B',
            'full_name' => 'Employee B',
            'start_date' => '2025-01-01',
            'base_salary' => 9000000,
            'status' => 'ACTIVE',
        ]);

        $attB = AttendanceLog::create([
            'employee_id' => $empB->id,
            'kind' => 'IN',
            'at' => now(),
            'valid' => true,
            'photo_url' => 'data:image/jpeg;base64,' . base64_encode('fake-img'),
        ]);

        // User A cannot print User B's 1721-A1 or view User B's biometric attendance photo
        $this->actingAs($userA)
            ->get(route('pdf.form-1721-a1', $empB->id))
            ->assertStatus(403);

        $this->actingAs($userA)
            ->get(route('private.attendance-photo', $attB->id))
            ->assertStatus(403);

        // Signed URL or HR user can access attendance photo
        $signedUrl = URL::temporarySignedRoute('private.attendance-photo', now()->addMinutes(5), ['attendanceLogId' => $attB->id]);
        $this->get($signedUrl)->assertStatus(200);
    }

    // =========================================================================
    // 4. SEPARATION OF DUTIES (PAYROLL SOD) & MCP AUTHORIZATION
    // =========================================================================

    public function test_payroll_run_creator_cannot_self_approve_even_with_hrm_manage(): void
    {
        $hrA = $this->makeUserWithRole('R-HR', 'hra.sod@agungtrans.test');
        $hrB = $this->makeUserWithRole('R-HR', 'hrb.sod@agungtrans.test');

        $run = PayrollRun::create([
            'period' => '2026-11',
            'status' => 'DRAFT',
            'created_by_user_id' => $hrA->id,
        ]);

        // Creator HR-A cannot approve own PayrollRun
        $this->actingAs($hrA)
            ->post(route('hrm.payroll.approve', $run->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('DRAFT', $run->fresh()->status);

        // Independent HR-B can approve PayrollRun
        $this->actingAs($hrB)
            ->post(route('hrm.payroll.approve', $run->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('APPROVED', $run->fresh()->status);
        $this->assertSame($hrB->id, $run->fresh()->approved_by_id);
    }

    public function test_mcp_token_scope_ceiling_read_only_block_and_whitespace_action_defense(): void
    {
        // User with ai.approve + setting.manage + document.view ONLY (no finance/hrm/ceisa)
        $limitedAdmin = $this->makeCustomUser('mcp.limited@agungtrans.test', [
            'ai.approve',
            'ai.view',
            'setting.manage',
            'setting.view',
            'document.view',
        ]);

        // Cannot mint wildcard '*' or 'finance:approve' MCP token exceeding user's permissions
        $this->actingAs($limitedAdmin)
            ->post(route('settings.mcp.tokens.store'), [
                'name' => 'Overprivileged Token',
                'provider_hint' => 'claude',
                'scope_roles' => ['*'],
                'expires_in' => '30_days',
            ])
            ->assertStatus(403);

        $this->actingAs($limitedAdmin)
            ->post(route('settings.mcp.tokens.store'), [
                'name' => 'Finance Escalation Token',
                'provider_hint' => 'claude',
                'scope_roles' => ['finance:approve'],
                'expires_in' => '30_days',
            ])
            ->assertStatus(403);

        // Mint read-only token WITH approval:read + finance:read (but user has NO approve permissions)
        $readOnlyUser = $this->makeCustomUser('mcp.readonly@agungtrans.test', ['approval.view', 'finance.view', 'document.view']);
        $readOnlyToken = McpCredential::generateToken($readOnlyUser, 'ReadOnly Audit Token', ['approval:read', 'finance:read', 'customs:read'])['token'];

        // Whitespace padded action " approve_all " on pending approvals must NOT bypass write authorization
        $resWhitespace = $this->withToken($readOnlyToken)->postJson('/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => 101,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_list_pending_approvals',
                'arguments' => [
                    'action' => ' approve_all ',
                ],
            ],
        ]);
        $this->assertTrue(in_array($resWhitespace->getStatusCode(), [200, 403], true));
        if ($resWhitespace->getStatusCode() === 200) {
            $payload = $resWhitespace->json();
            $this->assertTrue(
                isset($payload['error']) || (($payload['result']['isError'] ?? false) === true),
                'Whitespace action bypass must fail authorization or validation: ' . json_encode($payload)
            );
        }

        // Finance read-only token cannot mutate vendor bills
        $resMutate = $this->withToken($readOnlyToken)->postJson('/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => 102,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_vendor_bill',
                'arguments' => [
                    'action' => 'approve',
                    'bill_id' => '00000000-0000-0000-0000-000000000001',
                ],
            ],
        ]);
        $this->assertTrue(in_array($resMutate->getStatusCode(), [200, 403], true));
        if ($resMutate->getStatusCode() === 200) {
            $mutatePayload = $resMutate->json();
            $this->assertTrue(
                isset($mutatePayload['error']) || (($mutatePayload['result']['isError'] ?? false) === true),
                'Read-only token must not execute vendor bill mutation'
            );
        }
    }

    // =========================================================================
    // 5. UI MENU & BUTTON VISIBILITY ALIGNMENT (@can / hasPermission)
    // =========================================================================

    public function test_viewer_roles_do_not_see_mutating_buttons_or_secrets_in_ui(): void
    {
        $settingViewer = $this->makeCustomUser('setting.viewer@agungtrans.test', ['setting.view', 'dashboard.view']);
        $this->actingAs($settingViewer)
            ->get(route('settings.roles.index'))
            ->assertStatus(200)
            ->assertDontSee('Buat Role Baru');

        // Viewer on settings.index must not see Backup button or unmasked API secrets
        $this->actingAs($settingViewer)
            ->get(route('setting.index'))
            ->assertStatus(200)
            ->assertDontSee('Backup Sekarang');

        $crmViewer = $this->makeCustomUser('crm.viewer@agungtrans.test', ['crm.view', 'dashboard.view']);
        $this->actingAs($crmViewer)
            ->get(route('crm.quotations.index'))
            ->assertStatus(200)
            ->assertDontSee('Buat Penawaran Baru');

        $financeViewer = $this->makeCustomUser('fin.viewer@agungtrans.test', ['finance.view', 'dashboard.view']);
        $this->actingAs($financeViewer)
            ->get(route('finance.invoices.index'))
            ->assertStatus(200)
            ->assertDontSee('Buat Invoice Baru');

        $docViewer = $this->makeCustomUser('doc.viewer@agungtrans.test', ['document.view', 'dashboard.view']);
        $this->actingAs($docViewer)
            ->get(route('bc30.index'))
            ->assertStatus(200)
            ->assertDontSee('Buat Dokumen BC 3.0');
    }

    public function test_standalone_granular_permissions_enforce_sidebar_ui_and_controller_crud_boundaries(): void
    {
        $dummyUuid = '00000000-0000-0000-0000-000000000001';

        $sampleAsset = Asset::create([
            'code' => 'AST-RBAC-001',
            'name' => 'Laptop Audit RBAC',
            'category' => 'IT_EQUIPMENT',
            'ownership_scope' => 'COMPANY',
            'status' => 'AVAILABLE',
            'condition' => 'GOOD',
            'purchase_value' => 12000000,
        ]);

        // 1. Standalone Asset Viewer
        $assetViewer = $this->makeCustomUser('asset.viewer@agungtrans.test', ['asset.view']);
        $this->actingAs($assetViewer)
            ->get(route('assets.index'))
            ->assertStatus(200)
            ->assertSee('Master Aset & Kategori')
            ->assertDontSee('Vendor Pelayaran & Truk');

        $this->actingAs($assetViewer)->post(route('assets.store'), ['name' => 'Denied'])->assertStatus(403);
        $this->actingAs($assetViewer)->post(route('assets.categories.store'), ['code' => 'NEW_CAT', 'label' => 'Denied'])->assertStatus(403);
        $this->actingAs($assetViewer)->delete(route('assets.destroy', $sampleAsset->id))->assertStatus(403);
        $this->actingAs($assetViewer)->get(route('vendors.index'))->assertStatus(403);

        // 2. Standalone Vendor Viewer
        $vendorViewer = $this->makeCustomUser('vendor.viewer@agungtrans.test', ['vendor.view']);
        $this->actingAs($vendorViewer)
            ->get(route('vendors.index'))
            ->assertStatus(200)
            ->assertSee('Vendor Pelayaran & Truk')
            ->assertDontSee('Master Aset & Kategori');

        $this->actingAs($vendorViewer)->post(route('vendors.store'), ['name' => 'Denied Vendor'])->assertStatus(403);
        $this->actingAs($vendorViewer)->delete(route('vendors.destroy', $dummyUuid))->assertStatus(403);
        $this->actingAs($vendorViewer)->get(route('assets.index'))->assertStatus(403);

        // 3. Standalone Tax Viewer
        $taxViewer = $this->makeCustomUser('tax.viewer@agungtrans.test', ['tax.view']);
        $this->actingAs($taxViewer)
            ->get(route('finance.tax.index'))
            ->assertStatus(200)
            ->assertSee('Aturan Pajak & Kurs CEISA')
            ->assertDontSee('Akuntansi & Jurnal')
            ->assertDontSee('Tambah Aturan Pajak');

        $this->actingAs($taxViewer)->post(route('finance.tax.rules.store'), ['name' => 'Denied Tax'])->assertStatus(403);
        $this->actingAs($taxViewer)->post(route('finance.tax.exchange-rates.store'), ['currency_code' => 'USD'])->assertStatus(403);
        $this->actingAs($taxViewer)->get(route('accounting.index'))->assertStatus(403);

        // 4. Email Center Mailbox Isolation & Granular Email Manage Boundary
        $emailNoScope = $this->makeCustomUser('email.noscope@agungtrans.test', ['email.view']);
        $this->actingAs($emailNoScope)->get(route('email-center.index'))->assertStatus(403);
        $this->actingAs($emailNoScope)->post(route('email-center.send'), ['subject' => 'Blocked'])->assertStatus(403);
        $this->actingAs($emailNoScope)->post(route('email-center.messages.bulk-action'), ['action' => 'trash'])->assertStatus(403);
        $this->actingAs($emailNoScope)->post(route('email-center.accounts.mark-all-read', 'finance'))->assertStatus(403);
        $this->actingAs($emailNoScope)->get(route('email-center.accounts'))->assertStatus(403);

        $emailDocScoped = $this->makeCustomUser('email.docscoped@agungtrans.test', ['email.view', 'document.view']);
        $this->actingAs($emailDocScoped)
            ->get(route('email-center.index', ['account' => 'document']))
            ->assertStatus(200)
            ->assertSee('Email Center')
            ->assertDontSee('Akun Email Divisi (IMAP/SMTP)');
        $this->actingAs($emailDocScoped)->get(route('email-center.index', ['account' => 'finance']))->assertStatus(403);
        $this->actingAs($emailDocScoped)->get(route('email-center.accounts'))->assertStatus(403);

        $emailAdmin = $this->makeCustomUser('email.admin@agungtrans.test', ['email.manage']);
        $this->actingAs($emailAdmin)->get(route('email-center.accounts'))->assertStatus(200);

        // 5. CRM Quotation Creator (can create quotation, cannot approve discount / convert / delete / create client)
        $quotationCreator = $this->makeCustomUser('crm.quote.create@agungtrans.test', ['crm.view', 'crm.quotation.create']);
        $this->actingAs($quotationCreator)
            ->get(route('crm.quotations.index'))
            ->assertStatus(200)
            ->assertSee('Penawaran (Quotation & SO)')
            ->assertSee('Buat Penawaran Baru');

        $this->actingAs($quotationCreator)->delete(route('crm.quotations.destroy', $dummyUuid))->assertStatus(403);
        $this->actingAs($quotationCreator)->post(route('crm.quotations.approve-discount', $dummyUuid))->assertStatus(403);
        $this->actingAs($quotationCreator)->post(route('crm.quotations.convert-to-so', $dummyUuid))->assertStatus(403);
        $this->actingAs($quotationCreator)->post(route('crm.clients.store'), ['name' => 'Denied Client'])->assertStatus(403);

        // 6. Standalone HRM Employee Viewer
        $sampleEmployee = Employee::create([
            'nik' => 'EMP-RBAC-001',
            'full_name' => 'Pegawai Audit RBAC',
            'start_date' => '2025-01-01',
            'base_salary' => 6000000,
            'status' => 'ACTIVE',
        ]);

        $hrmViewer = $this->makeCustomUser('hrm.viewer@agungtrans.test', ['hrm.view']);
        $this->actingAs($hrmViewer)
            ->get(route('hrm.index'))
            ->assertStatus(200)
            ->assertSee('Karyawan, Absensi & Shift')
            ->assertDontSee('Proses Payroll Bulanan')
            ->assertDontSee('Tambah Pegawai')
            ->assertDontSee('Buat Batch Payroll Baru');

        $this->actingAs($hrmViewer)->post(route('hrm.employees.store'), ['full_name' => 'Denied Employee'])->assertStatus(403);
        $this->actingAs($hrmViewer)->delete(route('hrm.employees.destroy', $sampleEmployee->id))->assertStatus(403);
        $this->actingAs($hrmViewer)->get(route('hrm.payrolls.create'))->assertStatus(403);
        $this->actingAs($hrmViewer)->post(route('hrm.shifts.store'), ['name' => 'Denied Shift'])->assertStatus(403);

        // 7. Finance Invoice Creator (can list & create invoices, cannot publish / void / pay / access cash-bank or finance treasury)
        $invoiceCreator = $this->makeCustomUser('fin.inv.create@agungtrans.test', ['finance.invoice.create']);
        $this->actingAs($invoiceCreator)
            ->get(route('finance.invoices.index'))
            ->assertStatus(200)
            ->assertSee('Piutang & Invoice Klien')
            ->assertDontSee('Kas & Rekening Bank')
            ->assertDontSee('Ringkasan Finance & Treasury Korporasi')
            ->assertDontSee('Finance Overview');

        $this->actingAs($invoiceCreator)->get(route('finance.invoices.create'))->assertStatus(200);
        $this->actingAs($invoiceCreator)->post(route('finance.invoices.void', $dummyUuid))->assertStatus(403);
        $this->actingAs($invoiceCreator)->post(route('finance.invoices.pay', $dummyUuid))->assertStatus(403);
        $this->actingAs($invoiceCreator)->post(route('finance.invoices.publish', $dummyUuid))->assertStatus(403);
        $this->actingAs($invoiceCreator)->get(route('finance.cash-bank.index'))->assertStatus(403);
        $this->actingAs($invoiceCreator)->get(route('finance.index'))->assertStatus(403);

        // 8. Standalone Setting Template Viewer
        $templateViewer = $this->makeCustomUser('template.viewer@agungtrans.test', ['setting.template.view']);
        $this->actingAs($templateViewer)
            ->get(route('settings.templates.index'))
            ->assertStatus(200)
            ->assertSee('Template Surat & Dokumen')
            ->assertDontSee('Master Peran & Akses (RBAC)')
            ->assertDontSee('Tambah Template Baru');

        $this->actingAs($templateViewer)->post(route('settings.templates.store'), ['name' => 'Denied Template'])->assertStatus(403);
        $this->actingAs($templateViewer)->delete(route('settings.templates.destroy', $dummyUuid))->assertStatus(403);
        $this->actingAs($templateViewer)->get(route('settings.roles.index'))->assertStatus(403);
        $this->actingAs($templateViewer)->get(route('setting.index'))->assertStatus(403);
    }
}
