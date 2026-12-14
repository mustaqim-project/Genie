<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AuditLog;
use App\Models\CashAdvance;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientHsCode;
use App\Models\ClientInvoice;
use App\Models\CrmContact;
use App\Models\CrmConversation;
use App\Models\Employee;
use App\Models\ExitClearance;
use App\Models\ExpenseRequest;
use App\Models\JournalEntry;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\McpCallLog;
use App\Models\McpCredential;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Models\ShipmentDiscrepancy;
use App\Models\ShipmentOperationCost;
use App\Models\User;
use App\Models\VendorBill;
use App\Services\Ceisa\CeisaClientService;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Shipment\EnterpriseCoreService;
use App\Services\Shipment\ShipmentDiscrepancyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseAuditP0P1RemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_p0_security_customs_review_ceisa_and_discrepancy_controls(): void
    {
        // 1. /quick-login blocked in staging & production
        $originalEnv = $this->app['env'];
        try {
            $this->app['env'] = 'staging';
            $this->get('/quick-login/R-OWN')->assertStatus(403);

            $this->app['env'] = 'production';
            $this->get('/quick-login/R-ADM')->assertStatus(403);
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $docStaff = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();
        $docSpv = User::where('email', 'spv.doc@agungtrans.co.id')->firstOrFail();
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $client = Client::firstOrFail();

        $shipment = Shipment::create([
            'project_no' => 'SHP-P0-' . strtoupper(Str::random(5)),
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status_tahap' => 'P01_INTAKE',
            'nomor_bl_awb' => 'BL-P0-001',
            'nomor_kontainer' => 'CONT1111111',
            'kode_valuta' => 'USD',
            'total_bruto' => 1200,
            'total_netto' => 1500, // Netto > Bruto discrepancy
            'doc_review_sent_at' => now(),
            'doc_review_sent_by_id' => $docSpv->id,
            'doc_review_status' => 'PENDING',
            'created_by_user_id' => $docStaff->id,
        ]);

        // 2. Document Review approval blocks R-DOC (403) & blocks self-approval by sender (SoD)
        $this->actingAs($docStaff)
            ->post(route('core.document.review.approve', $shipment->id))
            ->assertStatus(403);

        $this->actingAs($docSpv)
            ->post(route('core.document.review.approve', $shipment->id))
            ->assertSessionHas('error');

        $this->assertNotEquals('APPROVED', $shipment->fresh()->doc_review_status);

        // 3. CEISA submit blocked while doc review is pending approval
        $ceisaDoc = CeisaDocument::create([
            'nomor_aju' => '000020' . now()->format('YmdHis') . '000001',
            'jenis_dokumen' => '20',
            'status' => 'READY',
            'total_bruto' => 1000,
            'total_netto' => 900,
            'kode_valuta' => 'EUR',
            'raw_payload' => ['header' => ['bruto' => 1000, 'netto' => 900, 'kodeValuta' => 'EUR']],
        ]);
        $shipment->update(['ceisa_document_id' => $ceisaDoc->id]);

        $ceisaSvc = app(CeisaDocumentService::class);
        config(['ceisa.api.read_only' => false]);
        $submitBlockedRes = $ceisaSvc->submit($ceisaDoc, true);
        $this->assertFalse((bool) ($submitBlockedRes['success'] ?? true), 'CEISA submit must return success=false while doc review approval is pending.');
        $this->assertSame(422, $submitBlockedRes['status_code'] ?? null);

        // 4. CEISA HTTP 200 business error validation
        config([
            'ceisa.api.mode' => 'sandbox',
            'ceisa.api.read_only' => false,
            'ceisa.api.base_url' => 'https://apisdev-gw.beacukai.go.id',
        ]);
        $this->mock(\App\Services\Ceisa\CeisaAuthService::class, function ($mock) {
            $mock->shouldReceive('isMockMode')->andReturn(false);
            $mock->shouldReceive('getAccessToken')->andReturn('fake-jwt-token');
            $mock->shouldReceive('clearToken')->andReturnNull();
        });
        Http::fake([
            '*' => Http::response(['status' => 'error', 'errorCode' => 'VAL-99', 'message' => 'Invalid HS Payload'], 200),
        ]);
        $clientSvc = app(CeisaClientService::class);
        $sendRes = $clientSvc->send('POST', '/openapi/document', ['nomorAju' => $ceisaDoc->nomor_aju], $ceisaDoc->nomor_aju);
        $this->assertFalse($sendRes['success']);

        // 5. Stage skip guard inside EnterpriseCoreService::advanceToNextStage()
        $this->actingAs($docStaff);
        $coreSvc = app(EnterpriseCoreService::class);
        $skipBlocked = false;
        try {
            $coreSvc->advanceToNextStage($shipment->fresh(), 'P06_CUSTOMS_CLEARANCE');
        } catch (\DomainException $e) {
            $skipBlocked = str_contains($e->getMessage(), 'F16');
        }
        $this->assertTrue($skipBlocked, 'Sequential advanceToNextStage must block stage skip.');

        // 6. Discrepancy detection + resolution
        $discRes = $this->actingAs($docStaff)
            ->getJson(route('core.document.discrepancies', $shipment->id))
            ->assertStatus(200)
            ->json();
        $this->assertGreaterThanOrEqual(2, $discRes['open_count']);

        $firstDisc = ShipmentDiscrepancy::where('shipment_id', $shipment->id)->firstOrFail();
        $this->actingAs($docSpv)
            ->postJson(route('core.document.discrepancies.resolve', [$shipment->id, $firstDisc->id]), [
                'status' => 'RESOLVED',
                'resolution_note' => 'Verified against revised Packing List.',
            ])
            ->assertStatus(200);
        $this->assertSame('RESOLVED', $firstDisc->fresh()->status);

        // 7. Client HS Code governance: store PENDING -> block SoD self-approve -> supervisor approve -> suggest warnings
        $this->actingAs($admin)
            ->post(route('core.client-hs-codes.store'), [
                'client_id' => $client->id,
                'hs_code_manual' => '84713020',
                'uraian_barang_client' => 'Laptop Industrial Controller',
                'tarif_bm_persen' => 0,
                'tarif_ppn_persen' => 11,
                'tarif_pph_persen' => 2.5,
            ])
            ->assertRedirect();

        $hsEntry = ClientHsCode::where('uraian_barang_client', 'Laptop Industrial Controller')->firstOrFail();
        $this->assertSame('PENDING', $hsEntry->approval_status);

        // Self-approval blocked via SoD even when creator is Supervisor
        $hsSelf = ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $hsEntry->hs_code_id,
            'uraian_barang_client' => 'Self Created Valve',
            'approval_status' => 'PENDING',
            'created_by_user_id' => $docSpv->id,
        ]);
        $this->actingAs($docSpv)
            ->post(route('core.client-hs-codes.approve', $hsSelf->id))
            ->assertSessionHas('error');
        $this->assertSame('PENDING', $hsSelf->fresh()->approval_status);

        $this->actingAs($docSpv)
            ->post(route('core.client-hs-codes.approve', $hsEntry->id))
            ->assertSessionHas('success');
        $this->assertSame('APPROVED', $hsEntry->fresh()->approval_status);

        $suggestions = $this->actingAs($admin)
            ->getJson(route('core.client-hs-codes.suggest', ['client_id' => $client->id, 'q' => 'Laptop Industrial']))
            ->assertStatus(200)
            ->json();
        $this->assertNotEmpty($suggestions);
        $this->assertContains('Spesifikasi teknis belum dilengkapi', $suggestions[0]['warnings']);
    }

    public function test_p0_finance_gl_accounting_escrow_tax_and_commercial_guards(): void
    {
        $finance = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $owner = User::where('email', 'soehartono@agungtrans.co.id')->firstOrFail();
        $am = User::where('email', 'am@agungtrans.co.id')->firstOrFail();

        $client = Client::firstOrFail();
        $otherClient = Client::create([
            'name' => 'PT Klien Berbeda Test',
            'code' => 'KBT-' . strtoupper(Str::random(4)),
            'npwp' => '012345678901234',
            'is_active' => true,
        ]);

        $bank = CashBankAccount::firstOrFail();
        CashBankTransaction::create([
            'account_id' => $bank->id,
            'trx_date' => now()->toDateString(),
            'amount' => 250000000,
            'description' => 'Topup Modal Operasional Test',
        ]);

        // 1. Expense payment requires APPROVED + SoD + Bank balance + posts GL + ShipmentOperationCost
        $expense = ExpenseRequest::create([
            'request_no' => 'EXP-P0-' . strtoupper(Str::random(4)),
            'requester_division' => 'TRAFFIC',
            'category' => 'TRANSPORT',
            'description' => 'Biaya Trucking Pelabuhan Test',
            'amount_idr' => 1500000,
            'payee_name' => 'PT Truk Andal',
            'status' => 'PENDING',
            'requested_by_user_id' => $am->id,
        ]);

        // Paying PENDING expense must be blocked
        $this->actingAs($finance)
            ->post(route('finance.expenses.pay', $expense->id), ['account_id' => $bank->id])
            ->assertSessionHas('error');

        // Self-approve by requester blocked
        $this->actingAs($am)
            ->post(route('finance.expenses.approve', $expense->id));
        $this->assertSame('PENDING', $expense->fresh()->status);

        // Approve by owner, then pay by finance
        $this->actingAs($owner)
            ->post(route('finance.expenses.approve', $expense->id))
            ->assertSessionHas('success');
        $this->assertSame('APPROVED', $expense->fresh()->status);

        \Illuminate\Support\Facades\Storage::fake('private');
        $this->actingAs($finance)
            ->post(route('finance.expenses.pay', $expense->id), [
                'account_id' => $bank->id,
                'proof_file' => \Illuminate\Http\UploadedFile::fake()->create('bukti_expense.pdf', 50, 'application/pdf'),
            ])
            ->assertSessionHas('success');
        $this->assertSame('PAID', $expense->fresh()->status);
        $this->assertDatabaseHas('journal_entries', ['source_type' => 'EXPENSE_PAYMENT', 'source_id' => $expense->id]);

        // 2. Partial Invoice payments both post to GL + Void excludes from Tax report
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-P0-' . strtoupper(Str::random(5)),
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'ppn_jasa_idr' => 110000,
            'total_tagihan_idr' => 10110000,
            'sisa_tagihan_idr' => 10110000,
            'paid_amount_idr' => 0,
            'status' => 'ISSUED',
        ]);

        $this->actingAs($finance)
            ->post(route('finance.invoices.partial-pay', $invoice->id), [
                'payment_date' => now()->toDateString(),
                'amount' => 3000000,
                'account_id' => $bank->id,
                'notes' => 'Termin 1',
            ])
            ->assertSessionHas('success');

        $this->actingAs($finance)
            ->post(route('finance.invoices.partial-pay', $invoice->id), [
                'payment_date' => now()->toDateString(),
                'amount' => 2000000,
                'account_id' => $bank->id,
                'notes' => 'Termin 2',
            ])
            ->assertSessionHas('success');

        $payTrxCount = JournalEntry::where('source_type', 'INVOICE_PAYMENT')->count();
        $this->assertGreaterThanOrEqual(2, $payTrxCount, 'Both 1st and 2nd partial invoice payments must post separate GL entries.');

        // Unpaid invoice void test + Tax report exclusion
        $voidTargetInv = ClientInvoice::create([
            'invoice_no' => 'INV-VOID-' . strtoupper(Str::random(5)),
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 5000000,
            'ppn_jasa_idr' => 55000,
            'total_tagihan_idr' => 5055000,
            'sisa_tagihan_idr' => 5055000,
            'paid_amount_idr' => 0,
            'status' => 'ISSUED',
        ]);
        $this->actingAs($finance)
            ->post(route('finance.invoices.void', $voidTargetInv->id), ['reason' => 'Dibatalkan klien'])
            ->assertSessionHas('success');
        $this->assertSame('VOID', $voidTargetInv->fresh()->status);

        $this->actingAs($finance)
            ->get(route('finance.tax.index'))
            ->assertStatus(200)
            ->assertViewHas('invoices', fn ($invoices) => !$invoices->contains('id', $voidTargetInv->id));

        // 3. Cross-client Deposit deduction blocked
        $deposit = ClientDeposit::create([
            'deposit_no' => 'DEP-P0-' . strtoupper(Str::random(4)),
            'client_id' => $otherClient->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 20000000,
            'saldo_sisa' => 20000000,
            'status' => 'ACTIVE',
        ]);
        $this->actingAs($finance)
            ->post(route('finance.deposits.deduct'), [
                'client_deposit_id' => $deposit->id,
                'invoice_id' => $invoice->id,
                'nominal' => 1000000,
                'keterangan' => 'Uji blokir potong invoice lintas klien',
            ])
            ->assertSessionHas('error');
        $this->assertEquals(20000000.0, (float) $deposit->fresh()->saldo_sisa);

        // 4. VendorBill AP RBAC & SoD: user with finance.ap_approve cannot self-approve own bill
        $apRole = \App\Models\Role::create([
            'code' => 'R-AP-MGR',
            'name' => 'AP Approver Test',
            'description' => 'Test non-superadmin AP approver',
        ]);
        $apPerm = \App\Models\Permission::where('code', 'finance.ap_approve')->firstOrFail();
        $apRole->permissions()->attach($apPerm->id);
        $apUser = User::create([
            'name' => 'AP Approver Test User',
            'email' => 'ap.test.' . strtolower(Str::random(5)) . '@agungtrans.co.id',
            'password' => bcrypt('password123'),
            'is_active' => true,
        ]);
        $apUser->roles()->attach($apRole->id);

        $bill = VendorBill::create([
            'vendor_type' => 'SHIPPING_LINE',
            'ref_no' => 'VB-SOD-' . strtoupper(Str::random(4)),
            'created_by_user_id' => $apUser->id,
            'amount' => 5000000,
            'status' => 'PENDING',
        ]);
        $this->actingAs($finance)
            ->post(route('finance.bills.approve', $bill->id))
            ->assertStatus(403);
        $this->actingAs($apUser)
            ->post(route('finance.bills.approve', $bill->id))
            ->assertSessionHas('error');
        $this->assertSame('PENDING', $bill->fresh()->status);

        // 5. Locked accounting period blocks invoice revise
        $invToRevise = ClientInvoice::create([
            'invoice_no' => 'INV-REV-' . strtoupper(Str::random(5)),
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 4000000,
            'ppn_jasa_idr' => 44000,
            'total_tagihan_idr' => 4044000,
            'sisa_tagihan_idr' => 4044000,
            'paid_amount_idr' => 0,
            'status' => 'ISSUED',
        ]);
        AccountingPeriod::create([
            'name' => now()->format('Y-m'),
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'is_closed' => true,
            'closed_at' => now(),
            'closed_by_id' => $owner->id,
        ]);
        $this->actingAs($finance)
            ->post(route('finance.invoices.revise', $invToRevise->id), [
                'adjustment_amount_idr' => 500000,
                'revision_reason' => 'Revisi nilai jasa',
            ])
            ->assertSessionHas('error');
        $this->assertSame('ISSUED', $invToRevise->fresh()->status);

        // 6. Quotation >10% discount bypass closed on updateStatus('SENT') & convertToProject()
        $quote = Quotation::create([
            'quotation_no' => 'QT-P0-' . strtoupper(Str::random(4)),
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'term_of_shipment' => 'CY / CY',
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'rincian_biaya' => [
                ['description' => 'Jasa Customs', 'amount_idr' => 10000000, 'discount_pct' => 15],
            ],
            'status' => 'DRAFT',
            'discount_approval_status' => 'PENDING_APPROVAL',
            'created_by_user_id' => $am->id,
        ]);
        $this->actingAs($am)
            ->post(route('crm.quotations.status', $quote->id), ['status' => 'SENT'])
            ->assertSessionHas('error');
        $this->actingAs($am)
            ->post(route('crm.quotations.convert-to-project', $quote->id))
            ->assertSessionHas('error');

        // 7. Inbox WABA dispatch sends outbound HTTP via MetaWabaService (no dummy)
        config([
            'services.meta.token' => 'test-meta-waba-token',
            'services.meta.phone_number_id' => '999888777',
        ]);
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TEST_WABA_001']]], 200),
        ]);
        $channelId = \Illuminate\Support\Facades\DB::table('crm_channels')->where('kind', 'WHATSAPP')->value('id');
        if (!$channelId) {
            $channelId = (string) Str::uuid();
            \Illuminate\Support\Facades\DB::table('crm_channels')->insert([
                'id' => $channelId,
                'kind' => 'WHATSAPP',
                'label' => 'WhatsApp Business',
                'status' => 'ACTIVE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $contact = CrmContact::create([
            'client_id' => $client->id,
            'name' => 'Pak Budi Importir',
            'phone' => '6281234567890',
            'handle' => '6281234567890',
            'opt_in' => true,
        ]);
        $conv = CrmConversation::create([
            'contact_id' => $contact->id,
            'channel_id' => $channelId,
            'status' => 'OPEN',
        ]);
        $this->actingAs($am)
            ->post(route('inbox.whatsapp.send'), [
                'conversation_id' => $conv->id,
                'message' => 'Status PIB sudah SPPB Pak.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'graph.facebook.com') && str_contains($req->body(), 'Status PIB sudah SPPB Pak.'));
        $this->assertDatabaseHas('crm_messages', [
            'conversation_id' => $conv->id,
            'direction' => 'OUTBOUND',
            'body' => 'Status PIB sudah SPPB Pak.',
        ]);
    }

    public function test_p1_hrm_approval_center_recycle_bin_and_mcp_governance(): void
    {
        $hr = User::where('email', 'hr@agungtrans.co.id')->firstOrFail();
        $owner = User::where('email', 'soehartono@agungtrans.co.id')->firstOrFail();
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $docStaff = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();

        // 1. HRM tax_id_npwp persistence + Exit Clearance checks + User deactivation
        $this->actingAs($hr)
            ->post(route('hrm.employees.store'), [
                'nik' => 'NIK-P1-' . strtoupper(Str::random(4)),
                'full_name' => 'Budi Santoso Test',
                'email' => 'budi.p1.' . strtolower(Str::random(5)) . '@agungtrans.co.id',
                'position' => 'Staff Operasional',
                'team' => 'DOC',
                'start_date' => now()->subMonths(6)->toDateString(),
                'base_salary' => 6000000,
                'contract_kind' => 'PKWTT',
                'tax_id_npwp' => '123456789012345',
            ])
            ->assertRedirect();

        $emp = Employee::where('full_name', 'Budi Santoso Test')->firstOrFail();
        $this->assertSame('123456789012345', $emp->tax_id_npwp);

        $asset = Asset::create([
            'code' => 'AST-P1-' . strtoupper(Str::random(4)),
            'name' => 'Laptop Kerja ThinkPad',
            'category' => 'IT_EQUIPMENT',
            'status' => 'IN_USE',
        ]);
        $assignment = AssetAssignment::create([
            'asset_id' => $asset->id,
            'employee_id' => $emp->id,
            'assigned_at' => now()->subDays(10),
        ]);
        $ec = ExitClearance::create([
            'employee_id' => $emp->id,
            'resignation_date' => now()->toDateString(),
            'last_working_date' => now()->addDays(30)->toDateString(),
            'reason' => 'RESIGNATION',
            'status' => 'PENDING',
        ]);

        // Unreturned asset blocks clearance
        $this->actingAs($hr)
            ->post(route('hrm.ops.exit.clear', $ec->id))
            ->assertSessionHas('error');
        $this->assertSame('PENDING', $ec->fresh()->status);

        // Return asset -> clearance succeeds and deactivates linked User
        $assignment->update(['returned_at' => now()]);
        $this->actingAs($hr)
            ->post(route('hrm.ops.exit.clear', $ec->id))
            ->assertSessionHas('success');
        $this->assertSame('CLEARED', $ec->fresh()->status);
        $this->assertFalse((bool) $emp->user->fresh()->is_active);

        // 2. Unified Approval Center renders & enforces SoD
        $leave = LeaveRequest::create([
            'employee_id' => $emp->id,
            'kind' => 'TAHUNAN',
            'from_date' => now()->addDays(5)->toDateString(),
            'to_date' => now()->addDays(6)->toDateString(),
            'status' => 'PENDING',
        ]);

        $this->actingAs($owner)
            ->get(route('approvals.index'))
            ->assertStatus(200)
            ->assertSee('Approval Center');

        $this->actingAs($owner)
            ->post(route('approvals.decide'), [
                'source_type' => 'LEAVE_REQUEST',
                'source_id' => $leave->id,
                'decision' => 'APPROVE',
            ])
            ->assertSessionHas('success');
        $this->assertSame('APPROVED', $leave->fresh()->status);

        // 3. Soft Delete & Recycle Bin Restore
        $softBill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'ref_no' => 'VB-RB-' . strtoupper(Str::random(4)),
            'created_by_user_id' => $admin->id,
            'amount' => 1250000,
            'status' => 'PENDING',
        ]);
        $softBill->delete();

        $this->actingAs($admin)
            ->get(route('settings.recycle-bin.index'))
            ->assertStatus(200)
            ->assertSee($softBill->ref_no);

        $this->actingAs($admin)
            ->post(route('settings.recycle-bin.restore', ['vendor_bill', $softBill->id]))
            ->assertSessionHas('success');
        $this->assertNull($softBill->fresh()->deleted_at);

        // 4. MCP Governance: REST RBAC + Idempotency-Key + isError on failure
        $token = 'mcp_test_admin_' . Str::random(24);
        McpCredential::create([
            'user_id' => $admin->id,
            'name' => 'Admin MCP Test Key',
            'provider_hint' => 'claude',
            'scope_roles' => ['*'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(30),
        ]);
        $client = Client::firstOrFail();

        $docToken = 'mcp_test_doc_' . Str::random(24);
        McpCredential::create([
            'user_id' => $docStaff->id,
            'name' => 'Doc Staff MCP Test Key',
            'provider_hint' => 'claude',
            'scope_roles' => ['R-DOC'],
            'token_hash' => hash('sha256', $docToken),
            'expires_at' => now()->addDays(30),
        ]);
        $hrToken = 'mcp_test_hr_' . Str::random(24);
        McpCredential::create([
            'user_id' => $hr->id,
            'name' => 'HR MCP Test Key',
            'provider_hint' => 'claude',
            'scope_roles' => ['*'],
            'token_hash' => hash('sha256', $hrToken),
            'expires_at' => now()->addDays(30),
        ]);

        // Unauthorized role blocked at MCP RBAC layer (403)
        $this->withHeaders(['Authorization' => 'Bearer ' . $docToken])
            ->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 101,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'mcp_approve_action',
                    'arguments' => [
                        'target_type' => 'VENDOR_BILL',
                        'target_id' => $softBill->id,
                        'decision' => 'APPROVED',
                    ],
                ],
            ])
            ->assertStatus(403);

        // Self-approval SoD failure inside MCP tool returns isError: true
        $hrEmp = Employee::where('user_id', $hr->id)->first();
        if (!$hrEmp) {
            $hrEmp = Employee::create([
                'nik' => 'NIK-HR-' . strtoupper(Str::random(4)),
                'user_id' => $hr->id,
                'full_name' => $hr->name,
                'position' => 'HR Manager',
                'team' => 'HR',
                'start_date' => now()->subYear()->toDateString(),
                'base_salary' => 8000000,
                'status' => 'ACTIVE',
            ]);
        }
        $selfLeave = LeaveRequest::create([
            'employee_id' => $hrEmp->id,
            'kind' => 'TAHUNAN',
            'from_date' => now()->addDays(10)->toDateString(),
            'to_date' => now()->addDays(11)->toDateString(),
            'status' => 'PENDING',
        ]);
        $errRes = $this->withHeaders(['Authorization' => 'Bearer ' . $hrToken])
            ->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 102,
                'method' => 'tools/call',
                'params' => [
                    'name' => 'mcp_approve_action',
                    'arguments' => [
                        'target_type' => 'LEAVE_REQUEST',
                        'target_id' => $selfLeave->id,
                        'decision' => 'APPROVED',
                    ],
                ],
            ])
            ->assertStatus(200)
            ->json();
        $this->assertTrue((bool) ($errRes['result']['isError'] ?? false), 'SoD rejection in MCP tool must set isError: true');

        // Idempotency-Key replay on MCP write tool (mcp_delete_record)
        $idemKey = 'IDEM-TEST-' . Str::random(8);
        $firstCall = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Idempotency-Key' => $idemKey,
        ])->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 201,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_delete_record',
                'arguments' => [
                    'entity_type' => 'VENDOR_BILL',
                    'entity_id' => $softBill->id,
                    'reason' => 'Duplicate entry test',
                ],
            ],
        ])->assertStatus(200)->json();

        $secondCall = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Idempotency-Key' => $idemKey,
        ])->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 202,
            'method' => 'tools/call',
            'params' => [
                'name' => 'mcp_delete_record',
                'arguments' => [
                    'entity_type' => 'VENDOR_BILL',
                    'entity_id' => $softBill->id,
                    'reason' => 'Duplicate entry test',
                ],
            ],
        ])->assertStatus(200)->json();

        $this->assertTrue((bool) ($secondCall['result']['idempotent_replay'] ?? false));
        $this->assertSame($firstCall['result']['content'] ?? null, $secondCall['result']['content'] ?? null);
        $this->assertDatabaseHas('mcp_idempotency_keys', ['idempotency_key' => $idemKey, 'tool_name' => 'mcp_delete_record']);
        $this->assertTrue(McpCallLog::where('tool', 'mcp_delete_record')->exists());
    }
}
