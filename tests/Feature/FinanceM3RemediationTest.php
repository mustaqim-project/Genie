<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaDocument;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientDepositUsage;
use App\Models\ClientInvoice;
use App\Models\ClientInvoiceLine;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\McpCredential;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\Accounting\AccountingService;
use App\Services\Hrm\AnnualTaxReconciliationService;
use App\Services\Shipment\ShipmentWorkflowService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceM3RemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    protected function userByRole(string $roleCode): User
    {
        $role = Role::where('code', $roleCode)->firstOrFail();

        return User::whereHas('roles', fn ($q) => $q->where('code', $role->code))->firstOrFail();
    }

    protected function assertJournalBalanced(JournalEntry $entry): void
    {
        $lines = $entry->lines()->get();
        $this->assertNotEmpty($lines, "JournalEntry {$entry->id} must have journal_lines.");
        $debit = round((float) $lines->sum('debit'), 2);
        $credit = round((float) $lines->sum('credit'), 2);
        $this->assertGreaterThan(0.0, $debit);
        $this->assertEqualsWithDelta($debit, $credit, 0.05);
    }

    public function test_r3_1_customs_billing_escrow_gate_threshold_bypass_and_audit_log(): void
    {
        $finUser = $this->userByRole('R-FIN');
        $ownUser = $this->userByRole('R-OWN');
        $client = Client::firstOrFail();
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        // 1. Above Rp 5M threshold without deposit -> rejected cleanly (422 JSON)
        $ceisaHigh = CeisaDocument::create([
            'nomor_aju' => '04032001234520261129000101',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'kode_billing' => '820261129000101',
            'total_billing' => 20000000,
            'status' => 'BILLING_ISSUED',
            'status_billing' => 'UNPAID',
        ]);
        $shipmentHigh = Shipment::create([
            'project_no' => 'SHP-M3-ESCROW-HIGH',
            'client_id' => $client->id,
            'ceisa_document_id' => $ceisaHigh->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M3-ESC-HIGH',
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $finUser->id,
        ]);

        $this->actingAs($finUser)
            ->postJson(route('finance.customs-billing.pay', $shipmentHigh->id), [
                'account_id' => $mandiri->id,
                'paid_date' => now()->toDateString(),
                'amount' => 20000000,
            ])
            ->assertStatus(422);

        $this->assertSame(0, JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipmentHigh->id)->count());

        // 2. Within Rp 5M minimum_escrow_buffer -> allowed without deposit
        $ceisaSmall = CeisaDocument::create([
            'nomor_aju' => '04032001234520261129000102',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'kode_billing' => '820261129000102',
            'total_billing' => 4000000,
            'status' => 'BILLING_ISSUED',
            'status_billing' => 'UNPAID',
        ]);
        $shipmentSmall = Shipment::create([
            'project_no' => 'SHP-M3-ESCROW-SMALL',
            'client_id' => $client->id,
            'ceisa_document_id' => $ceisaSmall->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M3-ESC-SMALL',
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $finUser->id,
        ]);

        $this->actingAs($finUser)
            ->postJson(route('finance.customs-billing.pay', $shipmentSmall->id), [
                'account_id' => $mandiri->id,
                'paid_date' => now()->toDateString(),
                'amount' => 4000000,
            ])
            ->assertStatus(200);

        $smallJournal = JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipmentSmall->id)->firstOrFail();
        $this->assertJournalBalanced($smallJournal);

        // 3. R-FIN can print billing MPN PDF cleanly (200) and Smalot PdfParser parses it
        $pdfRes = $this->actingAs($finUser)
            ->get(route('pdf.billing', ['id' => $shipmentSmall->id, 'download' => 1]))
            ->assertStatus(200);
        $parser = new \Smalot\PdfParser\Parser();
        $pdfText = $parser->parseContent((string) $pdfRes->getContent())->getText();
        $this->assertStringContainsString('820261129000102', $pdfText);

        // 4. R-OWN executive bypass logs AuditLog
        $this->actingAs($ownUser)
            ->postJson(route('finance.customs-billing.pay', $shipmentHigh->id), [
                'account_id' => $mandiri->id,
                'paid_date' => now()->toDateString(),
                'amount' => 20000000,
                'bypass_escrow' => true,
                'bypass_reason' => 'Persetujuan Direksi Klien VIP',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'BYPASS_ESCROW_CUSTOMS_BILLING',
            'object_id' => $shipmentHigh->id,
            'actor_id' => $ownUser->id,
        ]);
    }

    public function test_r3_2_ap_sod_seeded_permissions_web_and_mcp_enforcement(): void
    {
        $ownRole = Role::where('code', 'R-OWN')->firstOrFail();
        $finRole = Role::where('code', 'R-FIN')->firstOrFail();
        $mgrRole = Role::where('code', 'R-MGR')->firstOrFail();

        $this->assertTrue($ownRole->permissions()->where('code', 'finance.ap_approve')->exists());
        $this->assertFalse($finRole->permissions()->where('code', 'finance.ap_approve')->exists());
        $this->assertFalse($mgrRole->permissions()->where('code', 'finance.ap_approve')->exists());

        $finUser = $this->userByRole('R-FIN');
        $mgrUser = $this->userByRole('R-MGR');
        $docUser = $this->userByRole('R-DOC');
        $ownUser = $this->userByRole('R-OWN');
        $shipment = Shipment::firstOrFail();

        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-M3-SOD-15M',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);
        Approval::create([
            'object_type' => VendorBill::class,
            'object_id' => $bill->id,
            'step' => 1,
            'approver_role' => 'R-OWN',
            'status' => 'PENDING',
            'reason' => 'AP > 10jt',
        ]);

        // Web approve blocked for R-FIN & R-MGR
        $this->actingAs($finUser)->post("/finance/bills/{$bill->id}/approve")->assertStatus(403);
        $this->actingAs($mgrUser)->post("/finance/bills/{$bill->id}/approve")->assertStatus(403);

        // MCP approve blocked (403 JSON-RPC -32003) for R-FIN & R-DOC even with governance:approve / * scopes
        $finToken = McpCredential::generateToken($finUser, 'FIN MCP', ['*'])['token'];
        $docToken = McpCredential::generateToken($docUser, 'DOC MCP', ['governance:approve', 'finance:*'])['token'];
        $ownToken = McpCredential::generateToken($ownUser, 'OWN MCP', ['*'])['token'];

        foreach ([$finToken, $docToken] as $blockedToken) {
            $this->withToken($blockedToken)->postJson('/api/mcp/execute', [
                'jsonrpc' => '2.0',
                'id' => 'sod-block',
                'method' => 'tools/call',
                'params' => [
                    'name' => 'mcp_approve_action',
                    'arguments' => [
                        'target_type' => 'VENDOR_BILL',
                        'target_id' => $bill->id,
                        'decision' => 'APPROVE',
                    ],
                ],
            ])->assertStatus(403)->assertJsonPath('error.code', -32003);

            $this->assertSame('PENDING', $bill->fresh()->status);
        }

        // MCP list pending approvals & vendor bill status filtering
        $pendingRes = $this->withToken($ownToken)->postJson('/api/mcp/execute', [
            'tool' => 'mcp_list_pending_approvals',
            'arguments' => ['type' => 'BILLS'],
        ])->assertStatus(200);
        $refs = collect($pendingRes->json('result.structured_data.pending_approvals'))->pluck('reference')->all();
        $this->assertContains('VB-M3-SOD-15M', $refs);

        // MCP mark_paid blocked on PENDING bill
        $blockedPayRes = $this->withToken($ownToken)->postJson('/api/mcp/execute', [
            'tool' => 'finance_manage_vendor_bill',
            'arguments' => ['action' => 'mark_paid', 'bill_id' => $bill->id],
        ])->assertStatus(200);
        $this->assertFalse((bool) $blockedPayRes->json('result.structured_data.success'));

        // R-OWN approves via MCP -> APPROVED + Approval updated + balanced GL
        $ownRes = $this->withToken($ownToken)->postJson('/api/mcp/execute', [
            'tool' => 'mcp_approve_action',
            'arguments' => [
                'target_type' => 'VENDOR_BILL',
                'target_id' => $bill->id,
                'decision' => 'APPROVE',
                'notes' => 'Disetujui Pimpinan',
            ],
        ])->assertStatus(200);
        $this->assertTrue((bool) $ownRes->json('result.structured_data.success'));

        $bill->refresh();
        $this->assertSame('APPROVED', $bill->status);
        $this->assertSame($ownUser->id, $bill->approved_by_id);
        $this->assertDatabaseHas('approvals', [
            'object_type' => VendorBill::class,
            'object_id' => $bill->id,
            'status' => 'APPROVED',
            'decided_by_id' => $ownUser->id,
        ]);

        $apJournal = JournalEntry::where('source_type', 'VENDOR_BILL')->where('source_id', $bill->id)->firstOrFail();
        $this->assertJournalBalanced($apJournal);
    }

    public function test_r3_3_p19_actual_cost_invoicing_lines_and_idempotent_settlement(): void
    {
        $finUser = $this->userByRole('R-FIN');
        $client = Client::create([
            'code' => 'CLI-M3-P19-01',
            'name' => 'PT Uji P19 Actual Cost',
            'surat_kuasa_expired_at' => now()->addDays(60),
        ]);
        $ceisaDoc = CeisaDocument::create([
            'nomor_aju' => '04032001234520261129000103',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'kode_billing' => '820261129000103',
            'total_billing' => 10000000,
            'status' => 'BILLING_PAID',
            'status_billing' => 'PAID',
        ]);
        $shipment = Shipment::create([
            'project_no' => 'SHP-M3-P19-01',
            'client_id' => $client->id,
            'ceisa_document_id' => $ceisaDoc->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M3-P19-01',
            'status_tahap' => 'GATE_OUT',
            'created_by_user_id' => $finUser->id,
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'amount' => 2000000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $finUser->id,
        ]);
        VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-P19-APP',
            'amount' => 3000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'APPROVED',
        ]);
        VendorBill::create([
            'vendor_type' => 'TPS',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-P19-PEND',
            'amount' => 12000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);

        $workflow = app(ShipmentWorkflowService::class);
        $invoice = $workflow->generateClientInvoice($shipment, $finUser->id);

        // Idempotency check (BR-13)
        $invoiceSecond = $workflow->generateClientInvoice($shipment, $finUser->id);
        $this->assertSame($invoice->id, $invoiceSecond->id);
        $this->assertNull($shipment->fresh()->closed_at);

        // Talangan = 10M, Pelayaran/Ops = 2M, Trucking = 3M (12M PENDING excluded) -> DPP Jasa = 5M -> PPN 1.1% = 55,000 -> Total = 15,055,000
        $this->assertEqualsWithDelta(10000000.0, (float) $invoice->talangan_pabean_idr, 0.01);
        $this->assertEqualsWithDelta(55000.0, (float) $invoice->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(15055000.0, (float) $invoice->total_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta(15055000.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertGreaterThanOrEqual(3, ClientInvoiceLine::where('invoice_id', $invoice->id)->count());

        // Settle idempotently via markAsPaid
        $this->actingAs($finUser);
        $this->post(route('finance.invoices.pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $this->post(route('finance.invoices.pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $invoice->refresh();
        $this->assertSame('PAID', $invoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertNotNull($shipment->fresh()->closed_at);
        $this->assertSame(1, CashBankTransaction::where('ref_type', 'CLIENT_INVOICE')->where('ref_id', $invoice->id)->count());
    }

    public function test_r3_4_pnl_web_and_mcp_aggregate_operation_costs_and_vendor_bills(): void
    {
        $finUser = $this->userByRole('R-FIN');
        $client = Client::firstOrFail();

        $shipment = Shipment::create([
            'project_no' => 'SHP-M3-PNL-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'BL-M3-PNL-01',
            'status_tahap' => 'INVOICED_P19',
            'created_by_user_id' => $finUser->id,
        ]);

        ClientInvoice::create([
            'invoice_no' => 'INV-M3-PNL-01',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'biaya_trucking_idr' => 5000000,
            'subtotal_idr' => 15000000,
            'ppn_jasa_idr' => 165000,
            'total_tagihan_idr' => 15165000,
            'sisa_tagihan_idr' => 15165000,
            'status' => 'UNPAID',
        ]);
        VendorBill::create([
            'vendor_type' => 'SHIPPING_LINE',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-PNL-3M',
            'amount' => 3000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'APPROVED',
        ]);
        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'amount' => 1500000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $finUser->id,
        ]);

        $finToken = McpCredential::generateToken($finUser, 'FIN PNL', ['accounting:read', 'finance:read'])['token'];
        $mcpRes = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'tool' => 'accounting_get_profit_loss',
            'arguments' => ['shipment_id' => $shipment->id],
        ])->assertStatus(200);

        $data = $mcpRes->json('result.structured_data');
        $this->assertEqualsWithDelta(15000000.0, (float) $data['revenue_breakdown']['total_revenue_idr'], 0.01);
        $this->assertEqualsWithDelta(4500000.0, (float) $data['cost_breakdown']['total_cost_idr'], 0.01);
        $this->assertEqualsWithDelta(10500000.0, (float) $data['profitability']['gross_profit_idr'], 0.01);

        // Global MCP P&L uses real DB records without hardcoded fallback (not 230.5M)
        $globalRes = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'tool' => 'accounting_get_profit_loss',
            'arguments' => [],
        ])->assertStatus(200);
        $this->assertNotEquals(230500000.0, (float) $globalRes->json('result.structured_data.pendapatan.total_pendapatan_idr'));

        // Web P&L filter by jenis_layanan
        $this->actingAs($finUser)
            ->get('/finance/pnl?jenis_layanan=EKSPORT_BC30')
            ->assertStatus(200)
            ->assertSee('SHP-M3-PNL-01');
    }

    public function test_r3_5_and_r3_6_ppn_1_1_percent_and_double_entry_gl_sync(): void
    {
        $amUser = $this->userByRole('R-AM');
        $finUser = $this->userByRole('R-FIN');
        $client = Client::firstOrFail();
        $client->update(['surat_kuasa_expired_at' => now()->addDays(60)]);
        $shipment = Shipment::create([
            'project_no' => 'SHP-M3-R35-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M3-R35-01',
            'doc_review_status' => 'APPROVED',
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $finUser->id,
        ]);
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        // 1. Quotation store computes 1.1% PPN & convertToInvoice posts GL
        $this->actingAs($amUser);
        $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'lines' => [[
                'description' => 'Jasa Forwarding PIB',
                'quantity' => 1,
                'unit' => 'SHIPMENT',
                'unit_price_idr' => 10000000,
            ]],
        ])->assertStatus(302);

        $quotation = Quotation::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->assertEqualsWithDelta(110000.0, (float) $quotation->ppn_idr, 0.01);

        $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice")->assertStatus(302);
        $qInvoice = ClientInvoice::where('quotation_id', $quotation->id)->firstOrFail();
        $qJournal = JournalEntry::where('source_type', 'INVOICE')->where('source_id', $qInvoice->id)->firstOrFail();
        $this->assertJournalBalanced($qJournal);

        // 2. MCP finance_manage_invoice computes 1.1% PPN (0% talangan) & tax_get_summary uses 1.1% key
        $finToken = McpCredential::generateToken($finUser, 'FIN INV', ['*'])['token'];
        $mcpInvRes = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'tool' => 'finance_manage_invoice',
            'arguments' => [
                'action' => 'create',
                'shipment_id' => $shipment->id,
                'talangan_pabean_idr' => 5000000,
                'biaya_pelayaran_idr' => 2000000,
                'jasa_ppjk_idr' => 8000000,
                'biaya_trucking_idr' => 0,
            ],
        ])->assertStatus(200);

        $mcpInv = ClientInvoice::findOrFail($mcpInvRes->json('result.structured_data.invoice.id'));
        $this->assertEqualsWithDelta(110000.0, (float) $mcpInv->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(15110000.0, (float) $mcpInv->total_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta(15110000.0, (float) $mcpInv->sisa_tagihan_idr, 0.01);

        $taxRes = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'tool' => 'tax_get_summary',
            'arguments' => [],
        ])->assertStatus(200);
        $this->assertArrayHasKey('total_ppn_keluaran_1_1_idr', $taxRes->json('result.structured_data.pajak_perusahaan'));

        // 3. ClientDeposit store (FUNDS_CLEARED) + deduct GL + over-deduction guard + CashBank transfer GL
        $this->actingAs($finUser);
        $this->post('/finance/deposits', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 20000000,
            'metode_pembayaran' => 'TRANSFER',
            'status' => 'FUNDS_CLEARED',
            'cash_bank_account_id' => $bca->id,
            'bank_name' => 'BCA',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $deposit = ClientDeposit::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->assertSame('FUNDS_CLEARED', $deposit->status);
        $depJournal = JournalEntry::where('source_type', 'CLIENT_DEPOSIT')->where('source_id', $deposit->id)->firstOrFail();
        $this->assertJournalBalanced($depJournal);

        // Over-deduction > invoice sisa_tagihan_idr rejected (422)
        $this->postJson('/finance/deposits/deduct', [
            'client_deposit_id' => $deposit->id,
            'invoice_id' => $mcpInv->id,
            'nominal' => 18000000,
            'keterangan' => 'Over deduct test',
        ])->assertStatus(422);

        // Partial deduction preserves FUNDS_CLEARED & posts balanced DEPOSIT_DEDUCTION GL
        $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $deposit->id,
            'invoice_id' => $mcpInv->id,
            'nominal' => 5000000,
            'keterangan' => 'Potong sebagian',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->assertSame('FUNDS_CLEARED', $deposit->fresh()->status);
        $this->assertSame('PARTIALLY_PAID', $mcpInv->fresh()->status);
        $this->assertGreaterThanOrEqual(1, JournalEntry::where('source_type', 'DEPOSIT_DEDUCTION')->count());

        // CashBank transfer posts CASH_TRANSFER GL
        $this->post('/finance/cash-bank/transfer', [
            'from_account_id' => $bca->id,
            'to_account_id' => $mandiri->id,
            'amount' => 1000000,
            'transfer_date' => now()->toDateString(),
            'notes' => 'Topup Mandiri',
        ])->assertStatus(302);

        $transferJournal = JournalEntry::where('source_type', 'CASH_TRANSFER')->latest('created_at')->firstOrFail();
        $this->assertJournalBalanced($transferJournal);
    }

    public function test_r3_7_reopen_period_unlocks_before_delete_and_missing_31100_has_zero_fallback(): void
    {
        $ownUser = $this->userByRole('R-OWN');
        $this->actingAs($ownUser);

        $this->post('/accounting/close-period', [
            'name' => '2026-09',
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-30',
            'closing_notes' => 'Penutupan periode September 2026',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $period = AccountingPeriod::where('name', '2026-09')->firstOrFail();
        $this->assertTrue((bool) $period->is_closed);

        // Double-closing an already-closed period must be rejected cleanly without duplicating rows
        $this->post('/accounting/close-period', [
            'name' => '2026-09',
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-30',
            'closing_notes' => 'Duplicate close attempt',
        ])->assertStatus(302)->assertSessionHas('error');
        $this->assertSame(1, AccountingPeriod::where('name', '2026-09')->count());

        $this->post("/accounting/reopen-period/{$period->id}")->assertStatus(302);
        $this->assertFalse((bool) $period->fresh()->is_closed);

        // Re-closing a previously reopened period updates the existing row instead of creating a duplicate
        $this->post('/accounting/close-period', [
            'name' => '2026-09',
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-30',
            'closing_notes' => 'Penutupan ulang September 2026',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->assertSame(1, AccountingPeriod::where('name', '2026-09')->count());
        $reclosed = AccountingPeriod::where('name', '2026-09')->firstOrFail();
        $this->assertSame($period->id, $reclosed->id);
        $this->assertTrue((bool) $reclosed->is_closed);
        $this->assertSame('Penutupan ulang September 2026', $reclosed->closing_notes);

        // Delete 3-1100 and any OPENING_BALANCE -> /accounting must render 0 equity (no 850M fallback & no 500)
        JournalEntry::where('source_type', 'OPENING_BALANCE')->each(function ($je) {
            $je->lines()->delete();
            $je->delete();
        });
        ChartOfAccount::where('code', '3-1100')->delete();

        $res = $this->get('/accounting?tab=balance_sheet');
        $res->assertStatus(200);
        $this->assertEqualsWithDelta(0.0, (float) $res->viewData('capitalPaid'), 0.01);
        $res->assertDontSee('850.000.000');
    }

    public function test_r3_8_annual_tax_reconciliation_handles_jan_nov_ter_jht_jp_and_zero_payslips(): void
    {
        $emp = Employee::create([
            'nik' => 'PATS-M3-R38-01',
            'full_name' => 'Pegawai Rekonsiliasi M3',
            'position' => 'Staff Finance',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 18000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        // 1. Zero payslips year fails gracefully
        $service = app(AnnualTaxReconciliationService::class);
        $emptyResult = $service->reconcileEmployee($emp, 2020);
        $this->assertSame(0, $emptyResult['months_worked']);
        $this->assertEqualsWithDelta(0.0, (float) $emptyResult['total_gross'], 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $emptyResult['pph21_annual_owed'], 0.01);
        $this->assertSame('BALANCED', $emptyResult['status']);

        // 2. Full-year payslips (2025): Jan-Nov TER counted, Dec PPh line excluded from already_withheld, Kes 1% & COMPANY_BPJS excluded
        for ($m = 1; $m <= 12; $m++) {
            $run = PayrollRun::create([
                'period' => sprintf('2025-%02d', $m),
                'status' => 'DISBURSED',
            ]);
            $slip = Payslip::create([
                'run_id' => $run->id,
                'employee_id' => $emp->id,
                'gross' => 20000000,
                'net' => 18000000,
                'deductions' => 2000000,
            ]);
            PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Potongan Iuran JHT BPJS Ketenagakerjaan (2%)', 'kind' => 'DEDUCTION', 'amount' => 360000]);
            PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Potongan Iuran JP BPJS Ketenagakerjaan (1%)', 'kind' => 'DEDUCTION', 'amount' => 110863]);
            PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Potongan Iuran BPJS Kesehatan (1%)', 'kind' => 'DEDUCTION', 'amount' => 120000]);
            PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Tanggungan BPJS Dibayar Perusahaan (JHT, JP, Kes, JKK, JKM)', 'kind' => 'COMPANY_BPJS', 'amount' => 1500000]);
            PayslipLine::create([
                'payslip_id' => $slip->id,
                'label' => $m < 12 ? 'Pajak Penghasilan PPh 21 (TER B 8.00%)' : 'Pajak Penghasilan PPh 21 (Rekonsiliasi Akhir Tahun)',
                'kind' => 'DEDUCTION',
                'amount' => $m < 12 ? 1600000 : 2552350,
            ]);
        }

        $result = $service->reconcileEmployee($emp, 2025);
        $this->assertSame(12, $result['months_worked']);
        $this->assertEqualsWithDelta(240000000.0, (float) $result['total_gross'], 0.01);
        $this->assertEqualsWithDelta(6000000.0, (float) $result['biaya_jabatan'], 0.01);
        $this->assertEqualsWithDelta((360000 + 110863) * 12, (float) $result['iuran_pensiun_jht'], 0.01);
        $this->assertEqualsWithDelta(174349000.0, (float) $result['pkp'], 0.01);
        $this->assertEqualsWithDelta(20152350.0, (float) $result['pph21_annual_owed'], 0.01);
        $this->assertEqualsWithDelta(1600000.0 * 11, (float) $result['pph21_already_withheld'], 0.01);
        $this->assertEqualsWithDelta(20152350.0 - 17600000.0, (float) $result['difference'], 0.01);
        $this->assertSame('UNDERPAID', $result['status']);
    }

    public function test_deduct_rejects_paid_void_invoices_and_pending_deposits_without_mutating_state(): void
    {
        $finUser = $this->userByRole('R-FIN');
        $client = Client::firstOrFail();

        $clearedDeposit = ClientDeposit::create([
            'deposit_no' => 'DEP-M3-GUARD-CLR',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 10000000,
            'saldo_sisa' => 10000000,
            'metode_pembayaran' => 'TRANSFER',
            'status' => 'FUNDS_CLEARED',
            'created_by_user_id' => $finUser->id,
        ]);

        $pendingDeposit = ClientDeposit::create([
            'deposit_no' => 'DEP-M3-GUARD-PND',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 5000000,
            'saldo_sisa' => 5000000,
            'metode_pembayaran' => 'TRANSFER',
            'status' => 'PENDING',
            'created_by_user_id' => $finUser->id,
        ]);

        $paidInvoice = ClientInvoice::create([
            'invoice_no' => 'INV-M3-GUARD-PAID',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 4000000,
            'subtotal_idr' => 4000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 4000000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 0,
            'status' => 'PAID',
            'paid_at' => now(),
        ]);

        $voidInvoice = ClientInvoice::create([
            'invoice_no' => 'INV-M3-GUARD-VOID',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 3000000,
            'subtotal_idr' => 3000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 3000000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 3000000,
            'status' => 'VOID',
        ]);

        $zeroSisaUnpaid = ClientInvoice::create([
            'invoice_no' => 'INV-M3-GUARD-ZERO',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 2500000,
            'subtotal_idr' => 2500000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 2500000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 0,
            'status' => 'UNPAID',
        ]);

        $journalCountBefore = JournalEntry::where('source_type', 'DEPOSIT_DEDUCTION')->count();
        $usageCountBefore = ClientDepositUsage::count();

        $this->actingAs($finUser);

        // 1. PAID invoice rejected (422 JSON & 302 error flash) with zero mutation
        $this->postJson('/finance/deposits/deduct', [
            'client_deposit_id' => $clearedDeposit->id,
            'invoice_id' => $paidInvoice->id,
            'nominal' => 1000000,
            'keterangan' => 'Attempt deduct on PAID invoice JSON',
        ])->assertStatus(422);

        $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $clearedDeposit->id,
            'invoice_id' => $paidInvoice->id,
            'nominal' => 1000000,
            'keterangan' => 'Attempt deduct on PAID invoice web',
        ])->assertStatus(302)->assertSessionHas('error');

        $paidInvoice->refresh();
        $this->assertSame('PAID', $paidInvoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $paidInvoice->sisa_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $paidInvoice->deposit_deducted_idr, 0.01);

        // 2. VOID invoice rejected (422 JSON) with zero mutation
        $this->postJson('/finance/deposits/deduct', [
            'client_deposit_id' => $clearedDeposit->id,
            'invoice_id' => $voidInvoice->id,
            'nominal' => 1000000,
            'keterangan' => 'Attempt deduct on VOID invoice',
        ])->assertStatus(422);

        $voidInvoice->refresh();
        $this->assertSame('VOID', $voidInvoice->status);
        $this->assertEqualsWithDelta(3000000.0, (float) $voidInvoice->sisa_tagihan_idr, 0.01);

        // 3. Invoice with sisa_tagihan_idr = 0.00 must not fall back to total_tagihan_idr
        $this->postJson('/finance/deposits/deduct', [
            'client_deposit_id' => $clearedDeposit->id,
            'invoice_id' => $zeroSisaUnpaid->id,
            'nominal' => 500000,
            'keterangan' => 'Attempt deduct on zero sisa invoice',
        ])->assertStatus(422);

        $this->assertEqualsWithDelta(10000000.0, (float) $clearedDeposit->fresh()->saldo_sisa, 0.01);

        // 4. PENDING deposit rejected (422 JSON & 302 error flash) without promoting to CONFIRMED
        $this->postJson('/finance/deposits/deduct', [
            'client_deposit_id' => $pendingDeposit->id,
            'nominal' => 1000000,
            'keterangan' => 'Attempt deduct from PENDING deposit JSON',
        ])->assertStatus(422);

        $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $pendingDeposit->id,
            'nominal' => 1000000,
            'keterangan' => 'Attempt deduct from PENDING deposit web',
        ])->assertStatus(302)->assertSessionHas('error');

        $pendingDeposit->refresh();
        $this->assertSame('PENDING', $pendingDeposit->status);
        $this->assertEqualsWithDelta(5000000.0, (float) $pendingDeposit->saldo_sisa, 0.01);

        $this->assertSame($usageCountBefore, ClientDepositUsage::count());
        $this->assertSame($journalCountBefore, JournalEntry::where('source_type', 'DEPOSIT_DEDUCTION')->count());
    }

    public function test_accounting_period_is_date_locked_matches_start_mid_and_end_dates(): void
    {
        AccountingPeriod::create([
            'name' => '2026-08',
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-31',
            'is_closed' => true,
            'closed_at' => now(),
        ]);

        AccountingPeriod::create([
            'name' => '2026-07',
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-31',
            'is_closed' => false,
        ]);

        $this->assertTrue(AccountingPeriod::isDateLocked('2026-08-01'));
        $this->assertTrue(AccountingPeriod::isDateLocked('2026-08-15'));
        $this->assertTrue(AccountingPeriod::isDateLocked('2026-08-31'));
        $this->assertFalse(AccountingPeriod::isDateLocked('2026-07-31'));
        $this->assertFalse(AccountingPeriod::isDateLocked('2026-07-01'));
        $this->assertFalse(AccountingPeriod::isDateLocked('2026-09-01'));
    }

    public function test_client_invoice_generate_invoice_no_increments_sequentially_within_frozen_second_and_across_soft_deletes(): void
    {
        $client = Client::firstOrFail();

        Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00'));

        try {
            $generatedNumbers = [];
            for ($i = 1; $i <= 3; $i++) {
                $no = ClientInvoice::generateInvoiceNo();
                $generatedNumbers[] = $no;

                ClientInvoice::create([
                    'invoice_no' => $no,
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
            }

            $this->assertSame([
                'INV-202611-0001',
                'INV-202611-0002',
                'INV-202611-0003',
            ], $generatedNumbers);

            // Soft-deleting the latest invoice must not cause generateInvoiceNo() to reuse -0003
            ClientInvoice::where('invoice_no', 'INV-202611-0003')->firstOrFail()->delete();
            $fourthNo = ClientInvoice::generateInvoiceNo();
            $this->assertSame('INV-202611-0004', $fourthNo);

            ClientInvoice::create([
                'invoice_no' => $fourthNo,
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
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_customs_billing_rejects_underpayment_below_total_billing(): void
    {
        $finUser = $this->userByRole('R-FIN');
        $ownUser = $this->userByRole('R-OWN');
        $client = Client::firstOrFail();
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $ceisaDoc = CeisaDocument::create([
            'nomor_aju' => '04032001234520261129000999',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'kode_billing' => '820261129000999',
            'total_billing' => 30000000,
            'status' => 'BILLING_ISSUED',
            'status_billing' => 'UNPAID',
        ]);
        $shipment = Shipment::create([
            'project_no' => 'SHP-M3-UNDERPAY',
            'client_id' => $client->id,
            'ceisa_document_id' => $ceisaDoc->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M3-UNDERPAY',
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $finUser->id,
        ]);

        // R-FIN attempting Rp 1M (within buffer) on Rp 30M billing -> 422 JSON & 302 error
        $this->actingAs($finUser)
            ->postJson(route('finance.customs-billing.pay', $shipment->id), [
                'account_id' => $mandiri->id,
                'paid_date' => now()->toDateString(),
                'amount' => 1000000,
            ])
            ->assertStatus(422);

        $this->actingAs($ownUser)
            ->post(route('finance.customs-billing.pay', $shipment->id), [
                'account_id' => $mandiri->id,
                'paid_date' => now()->toDateString(),
                'amount' => 1000000,
                'bypass_escrow' => true,
            ])
            ->assertStatus(302)
            ->assertSessionHas('error');

        $this->assertSame('UNPAID', $ceisaDoc->fresh()->status_billing);
        $this->assertSame('BILLING_ISSUED', $shipment->fresh()->status_tahap);
        $this->assertSame(0, JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->count());

        $this->expectException(\DomainException::class);
        app(AccountingService::class)->recordCustomsBillingPayment($shipment->fresh('ceisaDocument'), 1000000.0, $mandiri);
    }

    public function test_manual_entry_on_closed_period_start_date_is_rejected(): void
    {
        $ownUser = $this->userByRole('R-OWN');
        $this->actingAs($ownUser);

        $this->post('/accounting/close-period', [
            'name' => '2026-08-LOCK',
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-31',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->assertTrue(AccountingPeriod::isDateLocked('2026-08-01'));

        $bcaCoa = ChartOfAccount::where('code', '1-1130')->firstOrFail();
        $revCoa = ChartOfAccount::where('code', '4-1100')->firstOrFail();

        $beforeCount = JournalEntry::where('source_type', 'MANUAL')->count();

        $this->post('/accounting/manual-entry', [
            'entry_date' => '2026-08-01',
            'memo' => 'Attempt posting on closed period start_date',
            'lines' => [
                ['account_id' => $bcaCoa->id, 'debit' => 500000, 'credit' => 0],
                ['account_id' => $revCoa->id, 'debit' => 0, 'credit' => 500000],
            ],
        ])->assertStatus(302)->assertSessionHas('error');

        $this->assertSame($beforeCount, JournalEntry::where('source_type', 'MANUAL')->count());
    }

    public function test_vendor_bill_pay_rejects_rejected_and_void_bills_without_mutation(): void
    {
        $finUser = $this->userByRole('R-FIN');
        $shipment = Shipment::firstOrFail();
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();

        CashBankTransaction::create([
            'account_id' => $bca->id,
            'trx_date' => now()->toDateString(),
            'amount' => 50000000,
            'description' => 'Seed liquidity for bill pay guard test',
            'reconciled' => true,
        ]);

        foreach (['REJECTED', 'VOID'] as $blockedStatus) {
            $bill = VendorBill::create([
                'vendor_type' => 'TRUCKING',
                'shipment_id' => $shipment->id,
                'ref_no' => "VB-M3-{$blockedStatus}",
                'amount' => 15000000,
                'due_date' => now()->addDays(7)->toDateString(),
                'status' => $blockedStatus,
            ]);

            $this->actingAs($finUser)
                ->postJson("/finance/bills/{$bill->id}/pay", [
                    'account_id' => $bca->id,
                    'paid_at' => now()->toDateString(),
                ])
                ->assertStatus(422);

            $this->actingAs($finUser)
                ->post("/finance/bills/{$bill->id}/pay", [
                    'account_id' => $bca->id,
                    'paid_at' => now()->toDateString(),
                ])
                ->assertStatus(302)
                ->assertSessionHas('error');

            $this->assertSame($blockedStatus, $bill->fresh()->status);
            $this->assertSame(0, VendorPayment::where('bill_id', $bill->id)->count());
            $this->assertSame(0, CashBankTransaction::where('ref_type', 'VENDOR_BILL')->where('ref_id', $bill->id)->count());
            $this->assertSame(0, JournalEntry::where('source_type', 'BILL_PAYMENT')->where('source_id', $bill->id)->count());
        }
    }

    public function test_close_period_skips_zero_line_entries_and_handles_net_debit_revenue_symmetrically(): void
    {
        $ownUser = $this->userByRole('R-OWN');
        $this->actingAs($ownUser);

        // 0-line createBalancedEntry returns null without creating a 0-line JournalEntry
        $nullEntry = AccountingService::createBalancedEntry(
            'MANUAL',
            'ZERO-LINES-GUARD',
            '2026-04-30',
            'Empty zero-amount lines',
            [['account_id' => ChartOfAccount::where('code', '1-1130')->firstOrFail()->id, 'debit' => 0, 'credit' => 0]],
            $ownUser->id
        );
        $this->assertNull($nullEntry);

        // 1. Zero-activity period closes cleanly with 0 CLOSING_PERIOD JournalEntry rows
        $this->post('/accounting/close-period', [
            'name' => '2026-04-EMPTY',
            'start_date' => '2026-04-01',
            'end_date' => '2026-04-30',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->assertTrue(AccountingPeriod::where('name', '2026-04-EMPTY')->firstOrFail()->is_closed);
        $this->assertSame(0, JournalEntry::where('source_type', 'CLOSING_PERIOD')->count());

        // 2. Net-debit REVENUE (e.g. reversal/refund) & net-credit EXPENSE close cleanly and balance
        $revCoa = ChartOfAccount::where('code', '4-1100')->firstOrFail();
        $expCoa = ChartOfAccount::where('code', '5-1100')->firstOrFail();
        $bcaCoa = ChartOfAccount::where('code', '1-1130')->firstOrFail();

        AccountingService::createBalancedEntry(
            'MANUAL',
            'NEG-BAL-CLOSE-TEST',
            '2026-05-15',
            'Net debit revenue & net credit expense scenario',
            [
                ['account_id' => $revCoa->id, 'debit' => 500000, 'credit' => 0],
                ['account_id' => $expCoa->id, 'debit' => 0, 'credit' => 200000],
                ['account_id' => $bcaCoa->id, 'debit' => 0, 'credit' => 300000],
            ],
            $ownUser->id
        );

        $this->post('/accounting/close-period', [
            'name' => '2026-05-NET',
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-31',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $closingEntry = JournalEntry::where('source_type', 'CLOSING_PERIOD')->firstOrFail();
        $this->assertJournalBalanced($closingEntry);
        $this->assertSame(3, JournalLine::where('entry_id', $closingEntry->id)->count());
    }

    public function test_biaya_pelayaran_is_included_in_1_1_percent_ppn_and_tax_reporting(): void
    {
        $finUser = $this->userByRole('R-FIN');
        $client = Client::firstOrFail();

        $this->actingAs($finUser);

        $this->post(route('finance.invoices.store'), [
            'client_id' => $client->id,
            'tanggal' => '2026-11-15',
            'jatuh_tempo' => '2026-11-29',
            'talangan_pabean_idr' => 5000000,
            'biaya_pelayaran_idr' => 10000000,
            'jasa_ppjk_idr' => 0,
            'biaya_trucking_idr' => 0,
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $inv = ClientInvoice::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->assertEqualsWithDelta(110000.0, (float) $inv->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(15110000.0, (float) $inv->total_tagihan_idr, 0.01);

        $taxRes = $this->get('/finance/tax?year=2026&month=11')->assertStatus(200);
        $this->assertGreaterThanOrEqual(10000000.0, (float) $taxRes->viewData('totalDppJasa'));

        $efakturRes = $this->get('/finance/tax/export-efaktur?year=2026&month=11')->assertStatus(200);
        $csv = $efakturRes->streamedContent();
        $this->assertStringContainsString('10000000.00', $csv);
        $this->assertStringContainsString('110000.00', $csv);
    }

    public function test_generate_invoice_no_ignores_non_numeric_suffix_and_convert_to_invoice_prevents_duplicates_and_rejected(): void
    {
        $amUser = $this->userByRole('R-AM');
        $client = Client::firstOrFail();
        $client->update(['surat_kuasa_expired_at' => now()->addDays(60)]);

        $ym = now()->format('Ym');
        ClientInvoice::create([
            'invoice_no' => "INV-{$ym}-0001",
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
        ClientInvoice::create([
            'invoice_no' => "INV-{$ym}-TEST",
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

        $this->assertSame("INV-{$ym}-0002", ClientInvoice::generateInvoiceNo());

        $this->actingAs($amUser);
        $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'lines' => [[
                'description' => 'Jasa Forwarding Duplicate Guard',
                'quantity' => 1,
                'unit' => 'SHIPMENT',
                'unit_price_idr' => 5000000,
            ]],
        ])->assertStatus(302);

        $quotation = Quotation::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice")->assertStatus(302);
        $this->assertSame(1, ClientInvoice::where('quotation_id', $quotation->id)->count());

        // Second convertToInvoice rejected (422 JSON & 302 error)
        $this->postJson("/crm/quotations/{$quotation->id}/convert-to-invoice")->assertStatus(422);
        $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice")->assertStatus(302)->assertSessionHas('error');
        $this->assertSame(1, ClientInvoice::where('quotation_id', $quotation->id)->count());

        // REJECTED quotations and PENDING_APPROVAL discount quotations cannot be converted
        $rejectedQuo = Quotation::create([
            'quotation_no' => 'QUO-M3-REJECTED',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(10),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa Forwarding', 'quantity' => 1, 'unit' => 'SHIPMENT', 'unit_price_idr' => 2000000]],
            'subtotal_idr' => 2000000,
            'ppn_idr' => 22000,
            'total_idr' => 2022000,
            'status' => 'REJECTED',
            'discount_approval_status' => 'NOT_REQUIRED',
            'created_by_user_id' => $amUser->id,
        ]);

        $this->postJson("/crm/quotations/{$rejectedQuo->id}/convert-to-invoice")->assertStatus(422);
        $this->assertSame(0, ClientInvoice::where('quotation_id', $rejectedQuo->id)->count());

        $pendingDiscQuo = Quotation::create([
            'quotation_no' => 'QUO-M3-PENDING-DISC',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(10),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa Forwarding', 'quantity' => 1, 'unit' => 'SHIPMENT', 'unit_price_idr' => 2000000]],
            'subtotal_idr' => 2000000,
            'ppn_idr' => 22000,
            'total_idr' => 2022000,
            'status' => 'DRAFT',
            'discount_approval_status' => 'PENDING_APPROVAL',
            'created_by_user_id' => $amUser->id,
        ]);

        $this->postJson("/crm/quotations/{$pendingDiscQuo->id}/convert-to-invoice")->assertStatus(422);
        $this->assertSame(0, ClientInvoice::where('quotation_id', $pendingDiscQuo->id)->count());
    }
}
