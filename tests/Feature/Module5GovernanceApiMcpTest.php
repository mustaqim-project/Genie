<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CeisaReference;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\DoPaymentRequest;
use App\Models\Holiday;
use App\Models\HsCode;
use App\Models\ClientHsCode;
use App\Models\MasterCostItem;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class Module5GovernanceApiMcpTest extends TestCase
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

        $user = User::factory()->create([
            'is_active' => true,
            'password' => '$2y$04$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        ]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh('roles.permissions');
    }

    public function test_approval_recycle_bin_mobile_api_and_mcp_parity_end_to_end(): void
    {
        $sender = $this->createUserWithPermissions('R-DOC', [
            'dashboard.view', 'approval.view', 'approval.manage', 'document.approve', 'finance.ap_approve',
        ]);
        $approver = $this->createUserWithPermissions('R-DOC-SPV', [
            'dashboard.view', 'approval.view', 'approval.manage', 'document.approve', 'finance.ap_approve', 'finance.manage',
        ]);

        $client = Client::create([
            'code' => 'CL-M5-01',
            'name' => 'PT Governance Mandiri',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-M5-001',
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'nomor_bl_awb' => 'BL-M5-001',
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DRAFT_PIB',
            'doc_review_sent_at' => now(),
            'doc_review_sent_by_id' => $sender->id,
            'doc_review_status' => 'PENDING',
        ]);

        $doPay = DoPaymentRequest::create([
            'shipment_id' => $shipment->id,
            'request_no' => 'DOP-M5-0001',
            'payment_option' => DoPaymentRequest::OPTION_FINANCE_PAY,
            'amount_idr' => 2500000,
            'vendor_name' => 'Maersk Line Indonesia',
            'status' => 'PENDING',
            'requested_by_user_id' => $sender->id,
        ]);

        // Index collects both DOCUMENT_REVIEW & DO_PAYMENT
        $this->actingAs($approver)
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertSee('SHP-M5-001')
            ->assertSee('DOP-M5-0001');

        // Reject without reason fails validation
        $this->actingAs($approver)
            ->post(route('approvals.decide'), [
                'source_type' => 'DO_PAYMENT',
                'source_id' => $doPay->id,
                'decision' => 'REJECT',
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');

        // SoD blocks sender from approving own DO_PAYMENT
        $this->actingAs($sender)
            ->post(route('approvals.decide'), [
                'source_type' => 'DO_PAYMENT',
                'source_id' => $doPay->id,
                'decision' => 'APPROVE',
            ])
            ->assertSessionHas('error');
        $this->assertSame('PENDING', $doPay->fresh()->status);

        // SoD blocks sender from approving own DOCUMENT_REVIEW
        $this->actingAs($sender)
            ->post(route('approvals.decide'), [
                'source_type' => 'DOCUMENT_REVIEW',
                'source_id' => $shipment->id,
                'decision' => 'APPROVE',
            ])
            ->assertSessionHas('error');
        $this->assertSame('PENDING', $shipment->fresh()->doc_review_status);

        // Approver can REJECT DOCUMENT_REVIEW with explicit reason
        $this->actingAs($approver)
            ->post(route('approvals.decide'), [
                'source_type' => 'DOCUMENT_REVIEW',
                'source_id' => $shipment->id,
                'decision' => 'REJECT',
                'reason' => 'HS Code pos 2 belum sesuai packing list',
            ])
            ->assertSessionHas('success');
        $this->assertSame('CHANGES_REQUESTED', $shipment->fresh()->doc_review_status);

        // Approver can APPROVE DO_PAYMENT and AuditLog records both decisions
        $this->actingAs($approver)
            ->post(route('approvals.decide'), [
                'source_type' => 'DO_PAYMENT',
                'source_id' => $doPay->id,
                'decision' => 'APPROVE',
                'reason' => 'Terverifikasi tagihan shipping line',
            ])
            ->assertSessionHas('success');

        $doPay->refresh();
        $this->assertSame('APPROVED', $doPay->status);
        $this->assertSame((string) $approver->id, (string) $doPay->approved_by_user_id);
        $this->assertTrue(AuditLog::where('action', 'APPROVAL_CENTER_APPROVE')->where('object_id', $doPay->id)->exists());

        $admin = $this->createUserWithPermissions('R-ADM', [
            'setting.manage', 'setting.view', 'document.view', 'hrm.manage', 'hrm.view',
            'crm.manage', 'crm.view', 'finance.view', 'accounting.view',
        ]);

        $coa = ChartOfAccount::create([
            'code' => '9901',
            'name' => 'Biaya Uji Recycle Bin',
            'type' => 'EXPENSE',
            'is_active' => true,
        ]);
        $costItem = MasterCostItem::create([
            'code' => 'M5-RESTORE-COST',
            'name' => 'Handling Khusus Uji',
            'category' => 'HANDLING',
            'account_id' => $coa->id,
            'default_price_idr' => 350000,
        ]);
        $ceisaRef = CeisaReference::create([
            'category' => 'incoterm',
            'code' => 'M5X',
            'name' => 'Incoterm Test Recycle',
            'is_active' => true,
        ]);
        $holiday = Holiday::create([
            'date' => '2026-12-26',
            'name' => 'Libur Uji Recycle',
            'kind' => 'NATIONAL',
            'is_active' => true,
        ]);

        $costItem->delete();
        $ceisaRef->delete();
        $holiday->delete();
        $coa->delete();

        $this->actingAs($admin)
            ->get(route('settings.recycle-bin.index'))
            ->assertOk()
            ->assertSee('Master Data')
            ->assertSee('Master Klien, PIC &amp; Gudang', false)
            ->assertSee('Vendor Pelayaran &amp; Truk', false)
            ->assertSee('Kamus HS Code Klien')
            ->assertSee('Master Akun (COA)')
            ->assertSee('Master Komponen Biaya')
            ->assertSee('Aturan Pajak &amp; Kurs CEISA', false)
            ->assertSee('Master Aset &amp; Kategori', false)
            ->assertSee('Handling Khusus Uji')
            ->assertSee('Incoterm Test Recycle')
            ->assertSee('Libur Uji Recycle')
            ->assertSee('Biaya Uji Recycle Bin');

        $this->actingAs($admin)->post(route('settings.recycle-bin.restore', ['entity' => 'chart_of_account', 'id' => $coa->id]))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('settings.recycle-bin.restore', ['entity' => 'master_cost_item', 'id' => $costItem->id]))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('settings.recycle-bin.restore', ['entity' => 'ceisa_reference', 'id' => $ceisaRef->id]))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('settings.recycle-bin.restore', ['entity' => 'holiday', 'id' => $holiday->id]))->assertSessionHas('success');

        $this->assertNull($coa->fresh()->deleted_at);
        $this->assertNull($costItem->fresh()->deleted_at);
        $this->assertNull($ceisaRef->fresh()->deleted_at);
        $this->assertNull($holiday->fresh()->deleted_at);

        $viewer = $this->createUserWithPermissions('R-DOC', ['dashboard.view', 'crm.view', 'approval.view']);
        $manager = $this->createUserWithPermissions('R-MGR', [
            'dashboard.view', 'crm.view', 'crm.manage', 'finance.view', 'finance.manage',
            'finance.ap_approve', 'accounting.view', 'accounting.manage', 'setting.manage', 'approval.view', 'approval.manage',
        ]);

        $viewerMobileToken = McpCredential::generateToken($viewer, 'Viewer Mobile', ['*'], 'mobile')['token'];
        $managerMobileToken = McpCredential::generateToken($manager, 'Manager Mobile', ['*'], 'mobile')['token'];

        // Unauthenticated fails 401
        $this->getJson('/api/v1/mobile/master/cost-items')->assertStatus(401);

        // Viewer can list clients but gets 403 creating cost item
        $this->withToken($viewerMobileToken)->getJson('/api/v1/mobile/master/clients')->assertOk()->assertJsonPath('success', true);
        $this->withToken($viewerMobileToken)->postJson('/api/v1/mobile/master/cost-items', [
            'code' => 'NOPE-1',
            'name' => 'Forbidden Item',
            'default_price_idr' => 10000,
        ])->assertStatus(403);

        // Manager full CRUD on cost-items + tax-rules + asset-categories via Mobile API
        $createdCost = $this->withToken($managerMobileToken)
            ->postJson('/api/v1/mobile/master/cost-items', [
                'code' => 'MOB-HANDLING-01',
                'name' => 'Biaya Mobile Handling',
                'category' => 'HANDLING',
                'default_price_idr' => 450000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('item.code', 'MOB-HANDLING-01');

        $costId = $createdCost->json('item.id');

        $this->withToken($managerMobileToken)
            ->putJson("/api/v1/mobile/master/cost-items/{$costId}", [
                'name' => 'Biaya Mobile Handling Rev 2',
                'default_price_idr' => 500000,
            ])
            ->assertOk()
            ->assertJsonPath('item.name', 'Biaya Mobile Handling Rev 2');

        $this->withToken($managerMobileToken)
            ->deleteJson("/api/v1/mobile/master/cost-items/{$costId}", ['reason' => 'Arsip uji mobile'])
            ->assertOk();
        $this->assertSoftDeleted('master_cost_items', ['id' => $costId]);

        // Mobile unified approval flow
        $requester = $this->createUserWithPermissions('R-DO', ['do.manage']);
        $client = Client::create(['code' => 'CL-MOB', 'name' => 'PT Mobile Approval']);
        $shipment = Shipment::create(['project_no' => 'SHP-MOB-01', 'client_id' => $client->id, 'type' => 'IMPORT', 'nomor_bl_awb' => 'BL-MOB-001', 'status_tahap' => 'DO_PROCESS']);
        $dp = DoPaymentRequest::create([
            'shipment_id' => $shipment->id,
            'request_no' => 'DOP-MOB-001',
            'payment_option' => DoPaymentRequest::OPTION_FINANCE_PAY,
            'amount_idr' => 1250000,
            'vendor_name' => 'ONE Line',
            'status' => 'PENDING',
            'requested_by_user_id' => $requester->id,
        ]);

        $this->withToken($managerMobileToken)
            ->getJson('/api/v1/mobile/approvals?module=DO_PAYMENT')
            ->assertOk()
            ->assertJsonPath('items.0.source_id', $dp->id);

        $this->withToken($managerMobileToken)
            ->postJson('/api/v1/mobile/approvals/decide', [
                'source_type' => 'DO_PAYMENT',
                'source_id' => $dp->id,
                'decision' => 'APPROVE',
                'reason' => 'Disetujui dari aplikasi mobile',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('APPROVED', $dp->fresh()->status);

        $docUser = $this->createUserWithPermissions('R-DOC', ['document.view']);
        $docMcpToken = McpCredential::generateToken($docUser, 'Doc MCP', ['*'], 'claude')['token'];
        $adminMcpToken = McpCredential::generateToken($admin, 'Admin MCP', ['*'], 'claude')['token'];

        // Document viewer cannot mutate master_cost_items via MCP (403)
        $this->withToken($docMcpToken)->postJson('/api/mcp/execute', [
            'tool' => 'master_data_manage',
            'arguments' => [
                'action' => 'create',
                'entity' => 'master_cost_items',
                'data' => ['code' => 'UNAUTH', 'name' => 'No Access', 'default_price_idr' => 1000],
            ],
        ])->assertStatus(403);

        // Admin creates, lists, updates, and soft deletes Holiday via MCP
        $created = $this->withToken($adminMcpToken)->postJson('/api/mcp/execute', [
            'tool' => 'master_data_manage',
            'arguments' => [
                'action' => 'create',
                'entity' => 'holidays',
                'data' => [
                    'date' => '2026-12-31',
                    'name' => 'Libur Tutup Tahun Pelabuhan',
                    'kind' => 'PORT_HOLIDAY',
                    'is_port_holiday' => true,
                ],
            ],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $holidayId = $created->json('result.structured_data.item.id');
        $this->assertNotEmpty($holidayId);

        $this->withToken($adminMcpToken)->postJson('/api/mcp/execute', [
            'tool' => 'master_data_manage',
            'arguments' => [
                'action' => 'list',
                'entity' => 'holidays',
                'data' => ['search' => 'Tutup Tahun'],
            ],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.count', 1);

        $this->withToken($adminMcpToken)->postJson('/api/mcp/execute', [
            'tool' => 'master_data_manage',
            'arguments' => [
                'action' => 'update',
                'entity' => 'holidays',
                'id' => $holidayId,
                'data' => ['name' => 'Libur Operasional Tutup Tahun'],
            ],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.item.name', 'Libur Operasional Tutup Tahun');

        $this->withToken($adminMcpToken)->postJson('/api/mcp/execute', [
            'tool' => 'master_data_manage',
            'arguments' => [
                'action' => 'soft_delete',
                'entity' => 'holidays',
                'id' => $holidayId,
                'reason' => 'Penyesuaian jadwal operasional',
            ],
        ])->assertStatus(200)->assertJsonPath('result.structured_data.success', true);

        $this->assertSoftDeleted('holidays', ['id' => $holidayId]);

        // 5. Full 12-Role RBAC Menu & Controller Parity Audit (batch-inserted permissions for fast execution)
        $roleSpecs = [
            'R-ADM' => '*',
            'R-OWN' => '*',
            'R-DOC' => ['dashboard.view', 'document.view', 'document.create', 'document.edit', 'document.verify', 'hrm.portal', 'project.view', 'approval.view'],
            'R-DOC-SPV' => ['dashboard.view', 'document.view', 'document.create', 'document.edit', 'document.edit_after_ceisa', 'document.approve', 'document.verify', 'document.submit', 'ceisa.submit', 'workflow.rollback_stage', 'hrm.portal', 'project.view', 'project.manage', 'approval.view', 'approval.manage'],
            'R-DO' => ['dashboard.view', 'do.view', 'do.manage', 'do.process', 'do.release', 'hrm.portal', 'project.view', 'approval.view'],
            'R-TRF' => ['dashboard.view', 'traffic.view', 'traffic.manage', 'traffic.process', 'traffic.gateout', 'hrm.portal', 'project.view', 'approval.view'],
            'R-FLD' => ['traffic.view', 'traffic.behandle', 'traffic.gateout', 'hrm.portal'],
            'R-FIN' => ['dashboard.view', 'dashboard.financial', 'finance.view', 'finance.manage', 'finance.invoice', 'finance.pay', 'finance.bill', 'accounting.view', 'accounting.manage', 'hrm.portal', 'project.view', 'approval.view', 'approval.manage'],
            'R-HR' => ['dashboard.view', 'hrm.portal', 'hrm.view', 'hrm.manage', 'project.view', 'approval.view', 'approval.manage'],
            'R-CS' => ['dashboard.view', 'crm.view', 'crm.manage', 'hrm.portal', 'project.view'],
            'R-AM' => ['dashboard.view', 'document.view', 'crm.view', 'crm.manage', 'crm.deal', 'hrm.portal', 'project.view', 'approval.view'],
            'R-MGR' => ['dashboard.view', 'dashboard.financial', 'document.view', 'document.approve', 'do.view', 'traffic.view', 'hrm.portal', 'hrm.view', 'crm.view', 'finance.view', 'accounting.view', 'ai.view', 'project.view', 'project.manage', 'approval.view', 'approval.manage'],
        ];
        $allPermCodes = [
            'dashboard.view', 'dashboard.financial',
            'document.view', 'document.create', 'document.edit', 'document.edit_after_ceisa', 'document.approve', 'document.verify', 'document.submit', 'ceisa.submit', 'workflow.rollback_stage',
            'do.view', 'do.manage', 'do.process', 'do.release',
            'traffic.view', 'traffic.manage', 'traffic.process', 'traffic.behandle', 'traffic.gateout',
            'hrm.portal', 'hrm.view', 'hrm.manage',
            'crm.view', 'crm.manage', 'crm.deal',
            'finance.view', 'finance.manage', 'finance.invoice', 'finance.pay', 'finance.bill', 'finance.ap_approve',
            'accounting.view', 'accounting.manage',
            'ai.view', 'ai.approve',
            'setting.view', 'setting.manage',
            'project.view', 'project.manage', 'approval.view', 'approval.manage',
        ];

        $now = now();
        $existingPerms = Permission::pluck('id', 'code')->all();
        $missingPerms = [];
        foreach ($allPermCodes as $code) {
            if (!isset($existingPerms[$code])) {
                $id = (string) \Illuminate\Support\Str::uuid();
                $existingPerms[$code] = $id;
                $missingPerms[] = ['id' => $id, 'code' => $code, 'name' => $code, 'module' => 'Audit', 'created_at' => $now, 'updated_at' => $now];
            }
        }
        if ($missingPerms) {
            \Illuminate\Support\Facades\DB::table('permissions')->insert($missingPerms);
        }

        $rbacUsers = [];
        $rolePermRows = [];
        foreach ($roleSpecs as $rCode => $spec) {
            $rModel = Role::firstOrCreate(['code' => $rCode], ['name' => $rCode, 'description' => $rCode]);
            $targetCodes = $spec === '*' ? $allPermCodes : $spec;
            foreach ($targetCodes as $pCode) {
                $rolePermRows[] = [
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'role_id' => $rModel->id,
                    'permission_id' => $existingPerms[$pCode],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $uModel = User::factory()->create(['is_active' => true, 'password' => '$2y$04$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi']);
            $uModel->roles()->sync([$rModel->id]);
            $rbacUsers[$rCode] = $uModel;
        }
        \Illuminate\Support\Facades\DB::table('role_permissions')->whereIn('role_id', Role::whereIn('code', array_keys($roleSpecs))->pluck('id'))->delete();
        \Illuminate\Support\Facades\DB::table('role_permissions')->insert($rolePermRows);
        foreach ($rbacUsers as $k => $uModel) {
            $rbacUsers[$k] = $uModel->fresh('roles.permissions');
        }

        // Validate every permission code in sidebar.blade.php exists in official permissions
        $sidebarContent = File::get(resource_path('views/layouts/sidebar.blade.php'));
        preg_match_all("/hasPermission\('([^']+)'\)/", $sidebarContent, $singleMatches);
        preg_match_all("/hasAnyPermission\(\[([^\]]+)\]\)/", $sidebarContent, $anyMatches);
        $sidebarPerms = $singleMatches[1] ?? [];
        foreach ($anyMatches[1] ?? [] as $listRaw) {
            preg_match_all("/'([^']+)'/", $listRaw, $itemMatches);
            $sidebarPerms = array_merge($sidebarPerms, $itemMatches[1] ?? []);
        }
        foreach (array_unique($sidebarPerms) as $pCode) {
            $this->assertContains($pCode, $allPermCodes, "Sidebar references undefined permission '{$pCode}'!");
        }

        // Verify 100% of sidebar hrefs across all 12 roles against real Laravel Route permission middleware
        $roleOrder = ['R-FLD', 'R-CS', 'R-DOC', 'R-DO', 'R-TRF', 'R-HR', 'R-AM', 'R-FIN', 'R-DOC-SPV', 'R-MGR', 'R-OWN', 'R-ADM'];
        foreach ($roleOrder as $rCode) {
            $u = $rbacUsers[$rCode];
            $this->actingAs($u);
            $html = view('layouts.sidebar')->render();
            preg_match_all('/href="([^"]+)"/', $html, $hrefMatches);
            $urls = array_unique($hrefMatches[1] ?? []);
            $this->assertNotEmpty($urls);

            if ($rCode === 'R-ADM') {
                foreach (['General', 'Dokumen', 'DO', 'Traffic', 'Finance', 'Accounting', 'HRM', 'CRM', 'Master Data', 'Setting'] as $groupTitle) {
                    $this->assertStringContainsString($groupTitle, $html);
                }
                preg_match('/<nav\b[^>]*>.*?<\/nav>/s', $html, $navMatch);
                preg_match_all('/href="([^"]+)"/', $navMatch[0] ?? '', $navHrefs);
                $navUrlList = $navHrefs[1] ?? [];
                $this->assertSame(count(array_unique($navUrlList)), count($navUrlList), 'Duplicate href found in sidebar nav!');

                // Extract Master Data group block and verify it contains ONLY real master data items
                preg_match('/<!-- GRUP 9: MASTER DATA.*?<!-- GRUP 10: SETTING/s', $html, $masterBlockMatch);
                $masterBlock = $masterBlockMatch[0] ?? '';
                $this->assertNotEmpty($masterBlock);
                foreach (['/crm', '/vendors', '/core/client-hs-codes', '/accounting/coa', '/finance/cost-items', '/finance/tax', '/assets'] as $masterPath) {
                    $this->assertStringContainsString($masterPath, $masterBlock);
                }
                foreach (['/finance/cash-bank', '/accounting/governance', '/hrm/ops', '/core/tracking', '/config', '/core/import/sources', '/email-center/accounts', '/settings/templates'] as $nonMasterPath) {
                    $this->assertStringNotContainsString($nonMasterPath, $masterBlock);
                }
            }

            foreach ($urls as $url) {
                $path = parse_url($url, PHP_URL_PATH) ?: '/';
                $query = parse_url($url, PHP_URL_QUERY);
                $fullUri = $query ? "{$path}?{$query}" : $path;
                $matched = \Illuminate\Support\Facades\Route::getRoutes()->match(\Illuminate\Http\Request::create($fullUri, 'GET'));
                foreach ($matched->gatherMiddleware() as $mw) {
                    if (is_string($mw) && str_starts_with($mw, 'permission:')) {
                        $alts = explode('|', substr($mw, strlen('permission:')));
                        $allowed = $u->isSuperAdmin() || collect($alts)->contains(fn ($p) => $u->hasPermission(trim($p)));
                        $this->assertTrue($allowed, "Role {$rCode} saw [{$fullUri}] in sidebar requiring [{$mw}]!");
                    }
                }
            }
        }
        $this->actingAs($rbacUsers['R-DOC'])->get(route('config.index'))->assertOk();
        $this->actingAs($rbacUsers['R-ADM'])->get(route('core.import.sources.index'))->assertOk();

        // Cross-role controller enforcement checks
        $hsRef = HsCode::firstOrCreate(['code' => '84713020'], ['description' => 'Laptop', 'duty_bm' => 0, 'duty_ppn' => 11, 'duty_pph' => 2.5]);
        $clientHs = ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $hsRef->id,
            'uraian_barang_client' => 'Laptop Audit RBAC',
            'approval_status' => 'PENDING',
            'created_by_user_id' => $rbacUsers['R-DOC']->id,
        ]);
        $this->actingAs($rbacUsers['R-DOC'])->post(route('core.client-hs-codes.approve', $clientHs->id))->assertSessionHas('error');
        $this->actingAs($rbacUsers['R-MGR'])->post(route('core.client-hs-codes.approve', $clientHs->id))->assertSessionHas('success');
        $this->assertSame('APPROVED', $clientHs->fresh()->approval_status);

        $this->actingAs($rbacUsers['R-FLD'])->post(route('projects.store'), ['name' => 'No Perm'])->assertStatus(403);
        $this->actingAs($rbacUsers['R-FLD'])->get(route('finance.invoices.index'))->assertStatus(403);
        $this->actingAs($rbacUsers['R-FLD'])->post(route('approvals.decide'), ['source_type' => 'DO_PAYMENT', 'source_id' => '0000', 'decision' => 'APPROVE'])->assertStatus(403);
        $this->actingAs($rbacUsers['R-CS'])->post(route('finance.bills.approve', '0000'))->assertStatus(403);
        $this->actingAs($rbacUsers['R-DOC'])->post(route('config.save-settings'), [])->assertStatus(403);
        $this->actingAs($rbacUsers['R-FIN'])->post(route('core.document.submit-ceisa', $shipment->id))->assertStatus(403);
        $this->actingAs($rbacUsers['R-FIN'])->post(route('core.document.rollback-stage', $shipment->id))->assertStatus(403);
        $this->assertNotSame(403, $this->actingAs($rbacUsers['R-DOC-SPV'])->post(route('core.document.rollback-stage', $shipment->id))->getStatusCode());

        // 6. Non-Business Cash IN/OUT (Beli Galon, Pemasukan Lain) & GENERAL Expense Flow
        $this->actingAs($rbacUsers['R-FIN'])->get(route('finance.approvals'))->assertOk();
        $pettyCoa = \App\Models\ChartOfAccount::firstOrCreate(
            ['code' => '1-1110'],
            ['name' => 'Kas Kecil & Kas Operasional', 'type' => 'ASSET', 'is_active' => true]
        );
        $officeExpCoa = \App\Models\ChartOfAccount::firstOrCreate(
            ['code' => '5-2400'],
            ['name' => 'Beban Perlengkapan & Pemeliharaan Kantor', 'type' => 'EXPENSE', 'is_active' => true]
        );
        $otherRevCoa = \App\Models\ChartOfAccount::firstOrCreate(
            ['code' => '4-2100'],
            ['name' => 'Pendapatan Bunga Bank & Jasa Giro', 'type' => 'REVENUE', 'is_active' => true]
        );
        \App\Services\Accounting\AccountingService::flushCoaCache();
        $pettyAccount = \App\Models\CashBankAccount::create([
            'name' => 'Kas Kecil Kantor',
            'bank' => 'CASH',
            'account_no' => 'PETTY-M5-01',
            'coa_account_id' => $pettyCoa->id,
            'is_active' => true,
        ]);

        $this->actingAs($rbacUsers['R-FIN'])->post(route('finance.cash-bank.transactions.store'), [
            'account_id' => $pettyAccount->id,
            'type' => 'IN',
            'amount' => 150000,
            'trx_date' => now()->toDateString(),
            'description' => 'Pemasukan non-bisnis jual kardus bekas',
            'counter_coa_id' => $otherRevCoa->id,
        ])->assertSessionHas('success');

        $this->actingAs($rbacUsers['R-FIN'])->post(route('finance.cash-bank.transactions.store'), [
            'account_id' => $pettyAccount->id,
            'type' => 'OUT',
            'amount' => 25000,
            'trx_date' => now()->toDateString(),
            'description' => 'Beli galon air minum kantor',
        ])->assertSessionHas('success');

        $gallonTrx = \App\Models\CashBankTransaction::where('description', 'Beli galon air minum kantor')->firstOrFail();
        $gallonJournal = \App\Models\JournalEntry::with('lines')->where('source_type', 'MANUAL_CASH')->where('source_id', $gallonTrx->id)->firstOrFail();
        $this->assertTrue($gallonJournal->lines->contains(fn ($line) => $line->account_id === $officeExpCoa->id && (float) $line->debit === 25000.0));
        $this->assertSame(125000.0, (float) $pettyAccount->fresh()->current_balance);
    }
}
