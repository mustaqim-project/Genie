<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CeisaReference;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\DoPaymentRequest;
use App\Models\Holiday;
use App\Models\MasterCostItem;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $user = User::factory()->create(['is_active' => true]);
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
            ->assertSee('Komersial &amp; Logistik', false)
            ->assertSee('Keuangan &amp; Pajak', false)
            ->assertSee('Kepabeanan &amp; SLA', false)
            ->assertSee('SDM, Aset &amp; Template', false)
            ->assertSee('Master Akun (COA)')
            ->assertSee('Master Komponen Biaya')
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
    }
}
