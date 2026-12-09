<?php

namespace Tests\Feature\E2E\Tier1;

use App\Models\AccountingPeriod;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\CashAdvance;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaDocument;
use App\Models\ChartOfAccount;
use App\Models\ClientDeposit;
use App\Models\ClientDepositUsage;
use App\Models\ClientInvoice;
use App\Models\ClientInvoiceLine;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\Accounting\AccountingService;
use App\Services\Hrm\TaxTerCalculatorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\Feature\E2E\E2ETestCase;

/**
 * E2E Tier 1 (Happy-Path) - R3.1–R3.8 (40 tests):
 * Pre-Funding Escrow Gate (BR-05), AP SoD > Rp 10M (BR-01) & MCP Statuses,
 * P19 Actual-Cost Invoicing & Settlement, P&L Query Fix (amount & jenis_layanan),
 * PPN 1.1% Consistency (PMK 71/2022 BR-07), Double-Entry GL Synchronization,
 * Period Reopen & Equity Fallback Fix, and Annual PPh 21 & Form 1721-A1 Fix (BR-08).
 */
class R3FinanceEscrowSodGlTaxTest extends E2ETestCase
{
    private function resolveCustomsBillingPayUrl(Shipment $shipment): string
    {
        foreach ([
            'finance.customs-billing.pay',
            'finance.billing.pay',
            'core.document.pay-billing',
            'finance.shipments.pay-billing',
        ] as $routeName) {
            if (Route::has($routeName)) {
                return route($routeName, $shipment->id, false);
            }
        }

        return "/finance/customs-billing/{$shipment->id}/pay";
    }

    private function assertJournalBalanced(JournalEntry $entry): void
    {
        $entry->load('lines');
        $this->assertNotEmpty($entry->lines, "JournalEntry {$entry->id} must contain at least one line.");

        $debit = (float) $entry->lines->sum('debit');
        $credit = (float) $entry->lines->sum('credit');

        $this->assertGreaterThan(0.0, $debit, "JournalEntry {$entry->id} debit sum must be > 0.");
        $this->assertEqualsWithDelta($debit, $credit, 0.05, "JournalEntry {$entry->id} must be balanced (DR == CR).");
    }

    private function callMcpTool(string $token, string $toolName, array $arguments = [], string $requestId = 'r3-t1'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => $requestId,
            'method' => 'tools/call',
            'params' => [
                'name' => $toolName,
                'arguments' => $arguments,
            ],
        ], [
            'Authorization' => 'Bearer ' . $token,
        ]);
    }

    private function parsePdfText(string $rawPdf): string
    {
        $this->assertStringStartsWith('%PDF', $rawPdf);
        $parser = new Parser();

        return $parser->parseContent($rawPdf)->getText();
    }

    // =========================================================================
    // Feature 16 - R3.1: Pre-Funding Escrow Gate (BR-05)
    // =========================================================================

    /**
     * @testdox T1-R3.1-01: Customs billing payment succeeds when client escrow deposit is FUNDS_CLEARED
     */
    public function test_t1_r3_1_01_customs_billing_payment_succeeds_with_cleared_escrow_deposit(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128000101',
            'total_billing' => 25000000.00,
            'status' => 'BILLING',
            'status_billing' => 'UNPAID',
        ]);
        $shipment = $this->createRealisticShipment($client, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'status_tahap' => 'BILLING_ISSUED',
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        $depositRes = $this->post('/finance/deposits', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 25000000,
            'metode_pembayaran' => 'BANK_TRANSFER',
            'bank_name' => 'Bank Mandiri',
            'status' => 'FUNDS_CLEARED',
            'bukti_bayar' => $this->makeFakeImageUpload('escrow_01.png'),
        ]);
        $this->assertContains($depositRes->getStatusCode(), [200, 302]);
        $depositRes->assertSessionHasNoErrors();

        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $payRes = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 25000000,
        ]);
        $this->assertContains($payRes->getStatusCode(), [200, 302]);
        $payRes->assertSessionHasNoErrors();

        $freshDoc = $ceisaDoc->fresh();
        $freshShipment = $shipment->fresh();
        $this->assertSame('BILLING_PAID', $freshShipment->status_tahap);
        $this->assertTrue(
            in_array($freshDoc->status, ['BILLING_PAID', 'PAID'], true) || $freshDoc->status_billing === 'PAID',
            'CeisaDocument must reflect paid billing status after MPN G3 payment.'
        );

        $journal = JournalEntry::where('source_type', 'CUSTOMS_BILLING')
            ->where('source_id', $shipment->id)
            ->first();
        $this->assertNotNull($journal, 'CUSTOMS_BILLING JournalEntry must be posted.');
        $this->assertJournalBalanced($journal);
        $this->assertEqualsWithDelta(25000000.0, (float) $journal->lines->sum('debit'), 0.01);

        $this->assertDatabaseHas('cash_bank_transactions', [
            'account_id' => $mandiri->id,
            'ref_type' => 'CUSTOMS_BILLING',
            'ref_id' => $shipment->id,
        ]);
    }

    /**
     * @testdox T1-R3.1-02: R-OWN bypass approval allows customs billing payment without cleared escrow
     */
    public function test_t1_r3_1_02_r_own_bypass_allows_customs_billing_payment_without_escrow(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $owner = $this->actingAsRole('R-OWN');
        $client = $this->createEligibleClient();
        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128000102',
            'total_billing' => 30000000.00,
            'status' => 'BILLING',
            'status_billing' => 'UNPAID',
        ]);
        $shipment = $this->createRealisticShipment($client, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'status_tahap' => 'BILLING_ISSUED',
        ]);

        $this->assertSame(0, ClientDeposit::where('client_id', $client->id)->count());

        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $payRes = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 30000000,
            'bypass_escrow' => true,
            'bypass_reason' => 'Otorisasi Direksi Klien VIP',
        ]);
        $this->assertContains($payRes->getStatusCode(), [200, 302]);
        $payRes->assertSessionHasNoErrors();

        $this->assertSame('BILLING_PAID', $shipment->fresh()->status_tahap);

        $journal = JournalEntry::where('source_type', 'CUSTOMS_BILLING')
            ->where('source_id', $shipment->id)
            ->first();
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);
        $this->assertSame($owner->id, $journal->posted_by_id);

        $this->assertTrue(
            AuditLog::where('actor_id', $owner->id)
                ->whereIn('object_type', [Shipment::class, CeisaDocument::class, JournalEntry::class, 'Shipment'])
                ->exists(),
            'Bypass actor (R-OWN ID) must be recorded in audit_logs.'
        );
    }

    /**
     * @testdox T1-R3.1-03: Multiple FUNDS_CLEARED deposits accumulate to cover large MPN G3 billing
     */
    public function test_t1_r3_1_03_multiple_cleared_deposits_accumulate_to_cover_large_billing(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128000103',
            'total_billing' => 32000000.00,
            'status' => 'BILLING',
            'status_billing' => 'UNPAID',
        ]);
        $shipment = $this->createRealisticShipment($client, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'status_tahap' => 'BILLING_ISSUED',
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        foreach ([15000000, 20000000] as $idx => $amt) {
            $res = $this->post('/finance/deposits', [
                'client_id' => $client->id,
                'tanggal' => now()->toDateString(),
                'nominal' => $amt,
                'metode_pembayaran' => 'BANK_TRANSFER',
                'bank_name' => 'Bank Mandiri',
                'status' => 'FUNDS_CLEARED',
                'bukti_bayar' => $this->makeFakeImageUpload("escrow_acc_{$idx}.png"),
            ]);
            $this->assertContains($res->getStatusCode(), [200, 302]);
            $res->assertSessionHasNoErrors();
        }

        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $payRes = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 32000000,
        ]);
        $this->assertContains($payRes->getStatusCode(), [200, 302]);
        $payRes->assertSessionHasNoErrors();

        $this->assertSame('BILLING_PAID', $shipment->fresh()->status_tahap);

        $journal = JournalEntry::where('source_type', 'CUSTOMS_BILLING')
            ->where('source_id', $shipment->id)
            ->first();
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        // Exercise FIFO escrow deduction via /finance/deposits/deduct (15M + 17M = 32M)
        $depositsFifo = ClientDeposit::where('client_id', $client->id)
            ->where('status', 'FUNDS_CLEARED')
            ->orderBy('nominal', 'asc')
            ->get();
        $this->assertCount(2, $depositsFifo);
        $this->assertEqualsWithDelta(15000000.0, (float) $depositsFifo[0]->nominal, 0.01);
        $this->assertEqualsWithDelta(20000000.0, (float) $depositsFifo[1]->nominal, 0.01);

        $deductAmounts = [15000000.0, 17000000.0];
        foreach ($depositsFifo as $idx => $dep) {
            $deductRes = $this->post('/finance/deposits/deduct', [
                'client_deposit_id' => $dep->id,
                'shipment_id' => $shipment->id,
                'nominal' => $deductAmounts[$idx],
                'keterangan' => 'Pemotongan escrow billing MPN G3 tahap ' . ($idx + 1),
            ]);
            $this->assertContains($deductRes->getStatusCode(), [200, 302]);
            $deductRes->assertSessionHasNoErrors();
        }

        $this->assertSame('DEPLETED', $depositsFifo[0]->fresh()->status);
        $this->assertSame('FUNDS_CLEARED', $depositsFifo[1]->fresh()->status);
        $this->assertSame(2, ClientDepositUsage::where('client_id', $client->id)->where('shipment_id', $shipment->id)->count());

        $deductJournals = JournalEntry::where('source_type', 'DEPOSIT_DEDUCTION')
            ->whereIn('source_id', ClientDepositUsage::where('client_id', $client->id)->pluck('id'))
            ->get();
        $this->assertCount(2, $deductJournals);
        foreach ($deductJournals as $dj) {
            $this->assertJournalBalanced($dj);
        }

        $remainingEscrow = (float) ClientDeposit::where('client_id', $client->id)->sum('saldo_sisa');
        $this->assertEqualsWithDelta(3000000.0, $remainingEscrow, 0.01, 'Remaining client escrow balance must equal Rp 3,000,000.');
    }

    /**
     * @testdox T1-R3.1-04: Small customs billing (<= Rp 5,000,000) executes cleanly with balanced GL
     */
    public function test_t1_r3_1_04_small_customs_billing_within_threshold_executes_with_balanced_gl(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128000104',
            'total_billing' => 4500000.00,
            'status' => 'BILLING',
            'status_billing' => 'UNPAID',
        ]);
        $shipment = $this->createRealisticShipment($client, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'status_tahap' => 'BILLING_ISSUED',
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $payRes = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 4500000,
        ]);
        $this->assertContains($payRes->getStatusCode(), [200, 302]);
        $payRes->assertSessionHasNoErrors();

        $journal = JournalEntry::where('source_type', 'CUSTOMS_BILLING')
            ->where('source_id', $shipment->id)
            ->first();
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);

        $piutangTalanganId = AccountingService::getCoaId('1-1300');
        $bankMandiriId = AccountingService::getCoaId('1-1120');

        $this->assertTrue(
            $journal->lines->contains(fn ($l) => $l->account_id === $piutangTalanganId && abs((float) $l->debit - 4500000.0) < 0.01),
            'Customs billing GL must debit 1-1300 Piutang Talangan Pabean.'
        );
        $this->assertTrue(
            $journal->lines->contains(fn ($l) => $l->account_id === $bankMandiriId && abs((float) $l->credit - 4500000.0) < 0.01),
            'Customs billing GL must credit 1-1120 Bank Mandiri.'
        );
    }

    /**
     * @testdox T1-R3.1-05: Billing MPN PDF displays accurate kode_billing and payment status for R-FIN
     */
    public function test_t1_r3_1_05_billing_mpn_pdf_displays_kode_billing_and_payment_status(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $client = $this->createEligibleClient();
        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128999001',
            'total_billing' => 15000000.00,
            'nomor_daftar' => '019876',
            'status' => 'BILLING_PAID',
            'status_billing' => 'PAID',
        ]);
        $shipment = $this->createRealisticShipment($client, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'status_tahap' => 'BILLING_PAID',
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        $pdfRes = $this->get("/print/shipments/{$shipment->id}/billing?download=1");
        $pdfRes->assertStatus(200);
        $this->assertStringContainsStringIgnoringCase(
            'application/pdf',
            (string) $pdfRes->headers->get('Content-Type')
        );

        $text = $this->parsePdfText((string) $pdfRes->getContent());
        $this->assertStringContainsString('820261128999001', $text);
        $this->assertStringContainsStringIgnoringCase('LUNAS', $text);
    }

    // =========================================================================
    // Feature 17 - R3.2: AP SoD > Rp 10 Juta (BR-01) & MCP Statuses
    // =========================================================================

    /**
     * @testdox T1-R3.2-01: R-FIN creates Vendor Bill > Rp 10M -> PENDING with R-OWN approval record
     */
    public function test_t1_r3_2_01_r_fin_creates_vendor_bill_over_10m_as_pending_with_r_own_approval(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $shipment = $this->createRealisticShipment();
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        $res = $this->post('/finance/bills/store', [
            'vendor_type' => 'SHIPPING_LINE',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-T1-R32-01',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $bill = VendorBill::where('ref_no', 'VB-T1-R32-01')->firstOrFail();
        $this->assertSame('PENDING', $bill->status);
        $this->assertNull($bill->approved_by_id);

        $this->assertDatabaseHas('approvals', [
            'object_type' => VendorBill::class,
            'object_id' => $bill->id,
            'approver_role' => 'R-OWN',
            'status' => 'PENDING',
        ]);
    }

    /**
     * @testdox T1-R3.2-02: R-OWN approves Vendor Bill > Rp 10M -> APPROVED + GL, then R-FIN pays -> PAID
     */
    public function test_t1_r3_2_02_r_own_approves_bill_with_gl_then_r_fin_pays_to_paid(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $shipment = $this->createRealisticShipment();
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        $this->post('/finance/bills/store', [
            'vendor_type' => 'SHIPPING_LINE',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-T1-R32-02',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertStatus(302);

        $bill = VendorBill::where('ref_no', 'VB-T1-R32-02')->firstOrFail();
        $this->assertSame('PENDING', $bill->status);

        $owner = $this->actingAsRole('R-OWN');
        $approveRes = $this->post("/finance/bills/{$bill->id}/approve", [
            'reason' => 'Disetujui sesuai tarif pelayaran',
        ]);
        $this->assertContains($approveRes->getStatusCode(), [200, 302]);
        $approveRes->assertSessionHasNoErrors();

        $bill->refresh();
        $this->assertSame('APPROVED', $bill->status);
        $this->assertSame($owner->id, $bill->approved_by_id);

        $apJournal = JournalEntry::where('source_type', 'VENDOR_BILL')
            ->where('source_id', $bill->id)
            ->first();
        $this->assertNotNull($apJournal, 'Approving VendorBill must post VENDOR_BILL GL journal.');
        $this->assertJournalBalanced($apJournal);
        $this->assertEqualsWithDelta(15000000.0, (float) $apJournal->lines->sum('debit'), 0.01);

        $this->actingAs($finUser);
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();

        $payRes = $this->post("/finance/bills/{$bill->id}/pay", [
            'account_id' => $bca->id,
            'paid_at' => now()->toDateString(),
            'payment_ref' => 'TRF-AP-002',
        ]);
        $this->assertContains($payRes->getStatusCode(), [200, 302]);
        $payRes->assertSessionHasNoErrors();

        $this->assertSame('PAID', $bill->fresh()->status);
        $this->assertDatabaseHas('vendor_payments', [
            'bill_id' => $bill->id,
            'account_id' => $bca->id,
            'amount' => 15000000,
        ]);
        $this->assertDatabaseHas('cash_bank_transactions', [
            'account_id' => $bca->id,
            'ref_type' => 'VENDOR_BILL',
            'ref_id' => $bill->id,
        ]);

        $payJournal = JournalEntry::where('source_type', 'BILL_PAYMENT')
            ->where('source_id', $bill->id)
            ->first();
        $this->assertNotNull($payJournal, 'Paying VendorBill must post BILL_PAYMENT GL journal.');
        $this->assertJournalBalanced($payJournal);
        $this->assertEqualsWithDelta(15000000.0, (float) $payJournal->lines->sum('debit'), 0.01);
    }

    /**
     * @testdox T1-R3.2-03: R-OWN approves Vendor Bill > Rp 10M via MCP mcp_approve_action
     */
    public function test_t1_r3_2_03_r_own_approves_vendor_bill_over_10m_via_mcp_approve_action(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $owner = $this->createUserWithRole('R-OWN');
        $token = $this->createMcpToken($owner, ['finance:approve', 'governance:approve']);

        $shipment = $this->createRealisticShipment();
        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-T1-R32-03',
            'amount' => 18000000,
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => 'PENDING',
        ]);
        Approval::create([
            'object_type' => VendorBill::class,
            'object_id' => $bill->id,
            'step' => 1,
            'approver_role' => 'R-OWN',
            'status' => 'PENDING',
            'reason' => 'Tagihan > 10jt',
        ]);

        $res = $this->callMcpTool($token, 'mcp_approve_action', [
            'target_type' => 'VENDOR_BILL',
            'target_id' => $bill->id,
            'decision' => 'APPROVE',
            'notes' => 'Approved by R-OWN via MCP',
        ], 'r32-03');

        $res->assertStatus(200);
        $data = $res->json('result.structured_data');
        $this->assertTrue((bool) ($data['success'] ?? false));

        $bill->refresh();
        $this->assertSame('APPROVED', $bill->status, 'MCP approval must transition VendorBill to aligned status APPROVED.');
        $this->assertSame($owner->id, $bill->approved_by_id);

        $apJournal = JournalEntry::where('source_type', 'VENDOR_BILL')
            ->where('source_id', $bill->id)
            ->first();
        $this->assertNotNull($apJournal, 'MCP VendorBill approval must post balanced AP GL journal.');
        $this->assertJournalBalanced($apJournal);
        $this->assertEqualsWithDelta(18000000.0, (float) $apJournal->lines->sum('debit'), 0.01);
    }

    /**
     * @testdox T1-R3.2-04: MCP mcp_list_pending_approvals and finance_manage_vendor_bill use aligned statuses
     */
    public function test_t1_r3_2_04_mcp_pending_approvals_and_vendor_bill_tool_use_aligned_statuses(): void
    {
        $this->seedRolesAndPermissions(true);

        $owner = $this->createUserWithRole('R-OWN');
        $token = $this->createMcpToken($owner, ['*']);

        $shipment = $this->createRealisticShipment();
        $pendingBill = VendorBill::create([
            'vendor_type' => 'TPS',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-MCP-PEND-01',
            'amount' => 14000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);
        $approvedBill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-MCP-APPR-01',
            'amount' => 5000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'APPROVED',
            'approved_by_id' => $owner->id,
        ]);

        $pendingRes = $this->callMcpTool($token, 'mcp_list_pending_approvals', ['type' => 'BILLS'], 'r32-04a');
        $pendingRes->assertStatus(200);
        $pendingData = $pendingRes->json('result.structured_data');
        $this->assertTrue((bool) ($pendingData['success'] ?? false));

        $pendingRefs = collect($pendingData['pending_approvals'] ?? [])->pluck('reference')->all();
        $this->assertContains($pendingBill->ref_no, $pendingRefs);
        $this->assertNotContains($approvedBill->ref_no, $pendingRefs);

        $listRes = $this->callMcpTool($token, 'finance_manage_vendor_bill', [
            'action' => 'list',
            'status' => 'PENDING',
        ], 'r32-04b');
        $listRes->assertStatus(200);
        $listData = $listRes->json('result.structured_data');
        $this->assertTrue((bool) ($listData['success'] ?? false));

        $bills = collect($listData['bills'] ?? []);
        $this->assertTrue($bills->contains(fn ($b) => ($b['ref_no'] ?? null) === 'VB-MCP-PEND-01' && ($b['status'] ?? null) === 'PENDING'));
        $this->assertFalse($bills->contains(fn ($b) => ($b['ref_no'] ?? null) === 'VB-MCP-APPR-01'));
    }

    /**
     * @testdox T1-R3.2-05: Exact boundary bill <= Rp 10,000,000 processes without R-OWN >10M block
     */
    public function test_t1_r3_2_05_exact_10m_boundary_bill_processes_without_r_own_over_limit_block(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $shipment = $this->createRealisticShipment();
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        $storeRes = $this->post('/finance/bills/store', [
            'vendor_type' => 'TPS',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-EXACT-10M',
            'amount' => 10000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ]);
        $this->assertContains($storeRes->getStatusCode(), [200, 302]);
        $storeRes->assertSessionHasNoErrors();

        $bill = VendorBill::where('ref_no', 'VB-EXACT-10M')->firstOrFail();
        $this->assertSame('APPROVED', $bill->status, 'Bill <= Rp 10,000,000 must be APPROVED immediately without R-OWN >10M gate.');

        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();
        $payRes = $this->post("/finance/bills/{$bill->id}/pay", [
            'account_id' => $bca->id,
            'paid_at' => now()->toDateString(),
        ]);
        $this->assertContains($payRes->getStatusCode(), [200, 302]);
        $payRes->assertSessionHasNoErrors();

        $this->assertSame('PAID', $bill->fresh()->status);
        $this->assertDatabaseHas('vendor_payments', [
            'bill_id' => $bill->id,
            'amount' => 10000000,
        ]);
    }

    // =========================================================================
    // Feature 18 - R3.3: P19 Actual-Cost Invoicing & Settlement
    // =========================================================================

    /**
     * @testdox T1-R3.3-01: POD delivery generates P19 ClientInvoice from actual costs (zero prototype tariffs)
     */
    public function test_t1_r3_3_01_deliver_pod_generates_p19_invoice_from_actual_costs_without_prototype_tariffs(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $client = $this->createEligibleClient();
        $quotation = Quotation::create([
            'quotation_no' => 'QUO-R33-0001',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa Forwarding PPJK', 'amount' => 3000000]],
            'subtotal_idr' => 3000000,
            'ppn_idr' => 33000,
            'total_idr' => 3033000,
            'status' => 'ACCEPTED',
        ]);

        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128000331',
            'total_billing' => 12345000.00,
        ]);
        $shipment = $this->createRealisticShipment($client, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'nomor_do' => 'DO-R33-01',
            'status_do' => 'DO_RELEASED',
            'status_tahap' => 'GATE_OUT',
        ]);

        $trfUser = $this->actingAsRole('R-TRF');
        $this->assignShipmentPic($shipment, $trfUser, 'pod');

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'vendor_name' => 'PT TPS Priok',
            'amount' => 2100000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $trfUser->id,
        ]);

        VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-R33-TRK-01',
            'amount' => 4200000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'APPROVED',
        ]);

        $podRes = $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Kepala Gudang Klien',
        ]);
        $this->assertContains($podRes->getStatusCode(), [200, 302]);
        $podRes->assertSessionHasNoErrors();

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertEqualsWithDelta(12345000.0, (float) $invoice->talangan_pabean_idr, 0.01);
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertGreaterThan(0.0, (float) $invoice->total_tagihan_idr);
        $this->assertNull($shipment->fresh()->closed_at, 'POD delivery must NOT set closed_at before invoice settlement.');

        $lines = ClientInvoiceLine::where('invoice_id', $invoice->id)->get();
        $this->assertNotEmpty($lines, 'P19 invoice must generate itemized client_invoice_lines.');

        $lineAmounts = $lines->pluck('amount')->map(fn ($a) => (float) $a)->all();
        foreach ([12345000.0, 2100000.0, 4200000.0] as $expectedAmount) {
            $this->assertTrue(
                collect($lineAmounts)->contains(fn ($a) => abs($a - $expectedAmount) < 0.01),
                "client_invoice_lines must contain actual cost amount {$expectedAmount}."
            );
        }

        foreach ([18500000.0, 3850000.0, 1500000.0, 2500000.0] as $prototypeTariff) {
            $this->assertNotEquals($prototypeTariff, (float) $invoice->talangan_pabean_idr);
            $this->assertNotEquals($prototypeTariff, (float) $invoice->biaya_pelayaran_idr);
            $this->assertNotEquals($prototypeTariff, (float) $invoice->jasa_ppjk_idr);
            $this->assertNotEquals($prototypeTariff, (float) $invoice->biaya_trucking_idr);
        }
    }

    /**
     * @testdox T1-R3.3-02: Manual invoice store sets sisa_tagihan_idr and creates client_invoice_lines
     */
    public function test_t1_r3_3_02_manual_invoice_store_sets_sisa_tagihan_and_client_invoice_lines(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        $res = $this->post('/finance/invoices/store', [
            'client_id' => $client->id,
            'shipment_id' => $shipment->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 10000000,
            'jasa_ppjk_idr' => 5000000,
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->latest('created_at')->firstOrFail();
        $this->assertEqualsWithDelta(55000.0, (float) $invoice->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(15055000.0, (float) $invoice->total_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta(15055000.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertContains($invoice->status, ['UNPAID', 'ISSUED']);

        $lines = ClientInvoiceLine::where('invoice_id', $invoice->id)->get();
        $this->assertNotEmpty($lines, 'Manual invoice creation must persist itemized client_invoice_lines.');
    }

    /**
     * @testdox T1-R3.3-03: Settling P19 invoice via markAsPaid clears sisa_tagihan_idr and closes shipment
     */
    public function test_t1_r3_3_03_settling_p19_invoice_clears_sisa_tagihan_and_closes_shipment(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DELIVERED_POD',
            'closed_at' => null,
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-R33-0003',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 10000000,
            'jasa_ppjk_idr' => 5000000,
            'subtotal_idr' => 15000000,
            'ppn_jasa_idr' => 55000,
            'total_tagihan_idr' => 15055000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 15055000,
            'status' => 'UNPAID',
            'created_by_user_id' => $finUser->id,
        ]);

        $payRes = $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ]);
        $this->assertContains($payRes->getStatusCode(), [200, 302]);
        $payRes->assertSessionHasNoErrors();

        $freshInvoice = $invoice->fresh();
        $freshShipment = $shipment->fresh();

        $this->assertSame('PAID', $freshInvoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $freshInvoice->sisa_tagihan_idr, 0.01);
        $this->assertNotNull($freshShipment->closed_at, 'Full invoice settlement must close the shipment project.');
    }

    /**
     * @testdox T1-R3.3-04: Invoice PDF renders itemized reimbursement vs forwarding lines
     */
    public function test_t1_r3_3_04_invoice_pdf_renders_itemized_reimbursement_and_forwarding_lines(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-R33-PDF-04',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 12345000,
            'jasa_ppjk_idr' => 5000000,
            'subtotal_idr' => 17345000,
            'ppn_jasa_idr' => 55000,
            'total_tagihan_idr' => 17400000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 17400000,
            'status' => 'UNPAID',
            'created_by_user_id' => $finUser->id,
        ]);

        ClientInvoiceLine::create([
            'invoice_id' => $invoice->id,
            'description' => 'Talangan Bea Masuk & Pajak Impor (MPN G3)',
            'amount' => 12345000,
        ]);
        ClientInvoiceLine::create([
            'invoice_id' => $invoice->id,
            'description' => 'Jasa Pengurusan Kepabeanan PPJK',
            'amount' => 5000000,
        ]);

        $res = $this->get("/print/invoices/{$invoice->id}?download=1");
        $res->assertStatus(200);
        $this->assertStringContainsStringIgnoringCase('application/pdf', (string) $res->headers->get('Content-Type'));

        $text = $this->parsePdfText((string) $res->getContent());
        $this->assertStringContainsString('INV-R33-PDF-04', $text);
        $this->assertStringContainsString('12.345.000', $text);
        $this->assertStringContainsString('5.000.000', $text);
    }

    /**
     * @testdox T1-R3.3-05: Invoice detail view displays accurate breakdown and remaining balance
     */
    public function test_t1_r3_3_05_invoice_show_displays_itemized_breakdown_ppn_1_1_and_sisa_tagihan(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-R33-SHOW-05',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 10000000,
            'jasa_ppjk_idr' => 5000000,
            'subtotal_idr' => 15000000,
            'ppn_jasa_idr' => 55000,
            'total_tagihan_idr' => 15055000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 15055000,
            'status' => 'UNPAID',
            'created_by_user_id' => $finUser->id,
        ]);

        ClientInvoiceLine::create([
            'invoice_id' => $invoice->id,
            'description' => 'Jasa Pengurusan PPJK Spesifik',
            'amount' => 5000000,
        ]);

        $res = $this->get("/finance/invoices/{$invoice->id}");
        $res->assertStatus(200);
        $res->assertSee('INV-R33-SHOW-05');
        $res->assertSee('10.000.000');
        $res->assertSee('5.000.000');
        $res->assertSee('55.000');
        $res->assertSee('15.055.000');
    }

    // =========================================================================
    // Feature 19 - R3.4: P&L Query Fix (amount & jenis_layanan)
    // =========================================================================

    /**
     * @testdox T1-R3.4-01: P&L report reflects actual shipment_operation_costs.amount
     */
    public function test_t1_r3_4_01_pnl_report_reflects_actual_shipment_operation_costs_amount(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $shipment = $this->createRealisticShipment();
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        ClientInvoice::create([
            'invoice_no' => 'INV-R34-0001',
            'shipment_id' => $shipment->id,
            'client_id' => $shipment->client_id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 20000000,
            'subtotal_idr' => 20000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 20000000,
            'sisa_tagihan_idr' => 20000000,
            'status' => 'UNPAID',
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'vendor_name' => 'Pelindo',
            'amount' => 4500000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $finUser->id,
        ]);

        $res = $this->get('/finance/pnl');
        $res->assertStatus(200);
        $this->assertEqualsWithDelta(20000000.0, (float) $res->viewData('totalRevenue'), 0.01);
        $this->assertEqualsWithDelta(4500000.0, (float) $res->viewData('totalCost'), 0.01);
        $this->assertEqualsWithDelta(15500000.0, (float) $res->viewData('totalGrossProfit'), 0.01);
        $res->assertSee('4.500.000');
        $res->assertSee('15.500.000');
    }

    /**
     * @testdox T1-R3.4-02: P&L filtered by jenis_layanan=IMPORT_BC20 executes cleanly without SQL error
     */
    public function test_t1_r3_4_02_pnl_report_filters_by_jenis_layanan_without_sql_error(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $importShipment = $this->createRealisticShipment(null, null, [
            'project_no' => 'SHP-PNL-IMP-01',
            'jenis_layanan' => 'IMPORT_BC20',
        ]);
        $exportShipment = $this->createRealisticShipment(null, null, [
            'project_no' => 'SHP-PNL-EXP-01',
            'jenis_layanan' => 'EKSPORT_BC30',
        ]);
        $this->assignShipmentPic($importShipment, $finUser, 'inv');
        $this->assignShipmentPic($exportShipment, $finUser, 'inv');

        ClientInvoice::create([
            'invoice_no' => 'INV-R34-IMP',
            'shipment_id' => $importShipment->id,
            'client_id' => $importShipment->client_id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 10000000,
            'sisa_tagihan_idr' => 10000000,
            'status' => 'UNPAID',
        ]);
        ClientInvoice::create([
            'invoice_no' => 'INV-R34-EXP',
            'shipment_id' => $exportShipment->id,
            'client_id' => $exportShipment->client_id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 30000000,
            'subtotal_idr' => 30000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 30000000,
            'sisa_tagihan_idr' => 30000000,
            'status' => 'UNPAID',
        ]);

        $res = $this->get('/finance/pnl?jenis_layanan=IMPORT_BC20');
        $res->assertStatus(200);
        $res->assertSee('SHP-PNL-IMP-01');
        $res->assertDontSee('SHP-PNL-EXP-01');
        $this->assertEqualsWithDelta(10000000.0, (float) $res->viewData('totalRevenue'), 0.01);
    }

    /**
     * @testdox T1-R3.4-03: P&L export with jenis_layanan filter downloads valid CSV with cost sums
     */
    public function test_t1_r3_4_03_pnl_export_with_jenis_layanan_filter_downloads_valid_csv(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $importShipment = $this->createRealisticShipment(null, null, [
            'project_no' => 'SHP-EXP-IMP-01',
            'jenis_layanan' => 'IMPORT_BC20',
        ]);
        $exportShipment = $this->createRealisticShipment(null, null, [
            'project_no' => 'SHP-EXP-BC30-01',
            'jenis_layanan' => 'EKSPORT_BC30',
        ]);
        $this->assignShipmentPic($importShipment, $finUser, 'inv');
        $this->assignShipmentPic($exportShipment, $finUser, 'inv');

        ClientInvoice::create([
            'invoice_no' => 'INV-R34-E01',
            'shipment_id' => $exportShipment->id,
            'client_id' => $exportShipment->client_id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 25000000,
            'subtotal_idr' => 25000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 25000000,
            'sisa_tagihan_idr' => 25000000,
            'status' => 'UNPAID',
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $exportShipment->id,
            'cost_category' => 'BHDL',
            'amount' => 5500000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $finUser->id,
        ]);

        $res = $this->get('/finance/pnl/export?jenis_layanan=EKSPORT_BC30');
        $res->assertStatus(200);

        $csv = $res->streamedContent();
        $this->assertStringContainsString('SHP-EXP-BC30-01', $csv);
        $this->assertStringContainsString('5500000.00', $csv);
        $this->assertStringNotContainsString('SHP-EXP-IMP-01', $csv);
    }

    /**
     * @testdox T1-R3.4-04: P&L report aggregates VendorBill and ShipmentOperationCost accurately
     */
    public function test_t1_r3_4_04_pnl_report_aggregates_vendor_bill_and_operation_costs(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $shipment = $this->createRealisticShipment();
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        ClientInvoice::create([
            'invoice_no' => 'INV-R34-0004',
            'shipment_id' => $shipment->id,
            'client_id' => $shipment->client_id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 20000000,
            'subtotal_idr' => 20000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 20000000,
            'sisa_tagihan_idr' => 20000000,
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
            'cost_category' => 'TRUCKING',
            'amount' => 1500000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $finUser->id,
        ]);

        $res = $this->get('/finance/pnl');
        $res->assertStatus(200);
        $this->assertEqualsWithDelta(4500000.0, (float) $res->viewData('totalCost'), 0.01);
        $this->assertEqualsWithDelta(15500000.0, (float) $res->viewData('totalGrossProfit'), 0.01);
    }

    /**
     * @testdox T1-R3.4-05: MCP accounting_get_profit_loss matches web P&L figures
     */
    public function test_t1_r3_4_05_mcp_accounting_get_profit_loss_matches_web_pnl_figures(): void
    {
        $this->seedRolesAndPermissions(true);

        $finUser = $this->createUserWithRole('R-FIN');
        $token = $this->createMcpToken($finUser, ['accounting:read', 'finance:read']);

        $shipment = $this->createRealisticShipment();
        ClientInvoice::create([
            'invoice_no' => 'INV-R34-MCP-05',
            'shipment_id' => $shipment->id,
            'client_id' => $shipment->client_id,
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
            'ref_no' => 'VB-R34-MCP-3M',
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

        $res = $this->callMcpTool($token, 'accounting_get_profit_loss', [
            'shipment_id' => $shipment->id,
        ], 'r34-05');

        $res->assertStatus(200);
        $data = $res->json('result.structured_data');
        $this->assertTrue((bool) ($data['success'] ?? false));
        $this->assertEqualsWithDelta(15000000.0, (float) ($data['revenue_breakdown']['total_revenue_idr'] ?? 0), 0.01);
        $this->assertEqualsWithDelta(10500000.0, (float) ($data['profitability']['gross_profit_idr'] ?? 0), 0.01);
    }

    // =========================================================================
    // Feature 20 - R3.5: PPN 1.1% Consistency (PMK 71/2022 BR-07)
    // =========================================================================

    /**
     * @testdox T1-R3.5-01: Quotation store calculates 1.1% PPN on forwarding services
     */
    public function test_t1_r3_5_01_quotation_store_calculates_1_1_percent_ppn_on_forwarding_services(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-AM');

        $client = $this->createEligibleClient();

        $res = $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'lines' => [
                [
                    'description' => 'Jasa Pengurusan Kepabeanan PIB BC 2.0',
                    'quantity' => 1,
                    'unit' => 'SHIPMENT',
                    'unit_price_idr' => 10000000,
                ],
            ],
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $quotation = Quotation::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->assertEqualsWithDelta(10000000.0, (float) $quotation->subtotal_idr, 0.01);
        $this->assertEqualsWithDelta(110000.0, (float) $quotation->ppn_idr, 0.01, 'Quotation PPN must be 1.1% (Rp 110,000), never 11% (Rp 1,100,000).');
        $this->assertEqualsWithDelta(10110000.0, (float) $quotation->total_idr, 0.01);
    }

    /**
     * @testdox T1-R3.5-02: Converting quotation to invoice preserves 1.1% PPN into ClientInvoice
     */
    public function test_t1_r3_5_02_quotation_convert_to_invoice_preserves_1_1_percent_ppn(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();
        $this->actingAsRole('R-AM');

        $client = $this->createEligibleClient();

        $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'SGSIN',
            'destination_port' => 'IDTPP',
            'lines' => [
                [
                    'description' => 'Jasa Forwarding & Clearance',
                    'quantity' => 1,
                    'unit' => 'SHIPMENT',
                    'unit_price_idr' => 10000000,
                ],
            ],
        ])->assertStatus(302);

        $quotation = Quotation::where('client_id', $client->id)->latest('created_at')->firstOrFail();

        $convRes = $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice");
        $this->assertContains($convRes->getStatusCode(), [200, 302]);
        $convRes->assertSessionHasNoErrors();

        $invoice = ClientInvoice::where('quotation_id', $quotation->id)->firstOrFail();
        $this->assertEqualsWithDelta(110000.0, (float) $invoice->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(10110000.0, (float) $invoice->total_tagihan_idr, 0.01);
    }

    /**
     * @testdox T1-R3.5-03: Mixed invoice separates Talangan (0% PPN) and Jasa Forwarding (1.1% PPN)
     */
    public function test_t1_r3_5_03_mixed_invoice_separates_talangan_0_percent_and_jasa_1_1_percent_ppn(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        $res = $this->post('/finance/invoices/store', [
            'client_id' => $client->id,
            'shipment_id' => $shipment->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 50000000,
            'jasa_ppjk_idr' => 10000000,
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->latest('created_at')->firstOrFail();
        $this->assertEqualsWithDelta(110000.0, (float) $invoice->ppn_jasa_idr, 0.01, 'PPN 1.1% must apply ONLY to Rp 10M Jasa, never to Rp 50M Talangan.');
        $this->assertEqualsWithDelta(60110000.0, (float) $invoice->total_tagihan_idr, 0.01);
    }

    /**
     * @testdox T1-R3.5-04: MCP finance_manage_invoice creates invoice with 1.1% PPN (not 11%)
     */
    public function test_t1_r3_5_04_mcp_finance_manage_invoice_creates_invoice_with_1_1_percent_ppn(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->createUserWithRole('R-FIN');
        $token = $this->createMcpToken($finUser, ['finance:create', 'finance:write']);
        $shipment = $this->createRealisticShipment();

        $res = $this->callMcpTool($token, 'finance_manage_invoice', [
            'action' => 'create',
            'shipment_id' => $shipment->id,
            'jasa_ppjk_idr' => 20000000,
            'biaya_trucking_idr' => 0,
            'talangan_pabean_idr' => 0,
        ], 'r35-04');

        $res->assertStatus(200);
        $data = $res->json('result.structured_data');
        $this->assertTrue((bool) ($data['success'] ?? false));

        $invoiceId = $data['invoice']['id'] ?? null;
        $invoice = ClientInvoice::findOrFail($invoiceId);
        $this->assertEqualsWithDelta(220000.0, (float) $invoice->ppn_jasa_idr, 0.01, 'MCP invoice PPN must be 1.1% (Rp 220,000), never 11% (Rp 2,200,000).');
        $this->assertEqualsWithDelta(20220000.0, (float) $invoice->total_tagihan_idr, 0.01);
    }

    /**
     * @testdox T1-R3.5-05: Finance tax dashboard and export-efaktur report 1.1% PPN and PPh 23 2%
     */
    public function test_t1_r3_5_05_finance_tax_and_export_efaktur_report_1_1_ppn_and_2_percent_pph23(): void
    {
        $this->seedRolesAndPermissions(true);
        $finUser = $this->actingAsRole('R-FIN');

        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-R35-TAX-05',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 50000000,
            'jasa_ppjk_idr' => 10000000,
            'biaya_trucking_idr' => 0,
            'subtotal_idr' => 60000000,
            'ppn_jasa_idr' => 110000,
            'total_tagihan_idr' => 60110000,
            'sisa_tagihan_idr' => 60110000,
            'status' => 'UNPAID',
        ]);

        $taxRes = $this->get('/finance/tax');
        $taxRes->assertStatus(200);
        $this->assertEqualsWithDelta(10000000.0, (float) $taxRes->viewData('totalDppJasa'), 0.01);
        $this->assertEqualsWithDelta(110000.0, (float) $taxRes->viewData('totalPpnKeluaran'), 0.01);
        $this->assertEqualsWithDelta(200000.0, (float) $taxRes->viewData('totalPph23Withheld'), 0.01);

        $efakturRes = $this->get('/finance/tax/export-efaktur');
        $efakturRes->assertStatus(200);
        $csv = $efakturRes->streamedContent();
        $this->assertStringContainsString('INV-R35-TAX-05', $csv);
        $this->assertStringContainsString('10000000.00', $csv);
        $this->assertStringContainsString('110000.00', $csv);
    }

    // =========================================================================
    // Feature 21 - R3.6: Double-Entry GL Synchronization
    // =========================================================================

    /**
     * @testdox T1-R3.6-01: Creating client deposit posts balanced GL and increases cash/bank + deposit balance
     */
    public function test_t1_r3_6_01_client_deposit_store_posts_balanced_gl_and_cash_inflow(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();
        $bcaBalanceBefore = (float) $bca->current_balance;
        $journalsBefore = JournalEntry::count();

        $res = $this->post('/finance/deposits', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 50000000,
            'metode_pembayaran' => 'BANK_TRANSFER',
            'bank_name' => 'Bank BCA',
            'cash_bank_account_id' => $bca->id,
            'bukti_bayar' => $this->makeFakeImageUpload('deposit_gl.png'),
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $deposit = ClientDeposit::where('client_id', $client->id)->firstOrFail();
        $this->assertEqualsWithDelta(50000000.0, (float) $deposit->nominal, 0.01);
        $this->assertEqualsWithDelta(50000000.0, (float) $deposit->saldo_sisa, 0.01);

        $this->assertEqualsWithDelta($bcaBalanceBefore + 50000000.0, (float) $bca->fresh()->current_balance, 0.01);
        $this->assertSame($journalsBefore + 1, JournalEntry::count(), 'ClientDeposit store must post 1 balanced GL journal.');

        $journal = JournalEntry::latest('created_at')->firstOrFail();
        $this->assertJournalBalanced($journal);
        $this->assertEqualsWithDelta(50000000.0, (float) $journal->lines->sum('debit'), 0.01);
    }

    /**
     * @testdox T1-R3.6-02: Deducting client deposit toward invoice posts balanced GL and reduces sisa_tagihan_idr
     */
    public function test_t1_r3_6_02_deducting_client_deposit_posts_balanced_gl_and_reduces_sisa_tagihan(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        $deposit = $this->createClientDeposit($client, 50000000);
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-R36-DED-02',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 30000000,
            'subtotal_idr' => 30000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 30000000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 30000000,
            'status' => 'UNPAID',
        ]);

        $journalsBefore = JournalEntry::count();

        $res = $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $deposit->id,
            'invoice_id' => $invoice->id,
            'shipment_id' => $shipment->id,
            'nominal' => 30000000,
            'keterangan' => 'Pelunasan penuh via deposit klien',
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(20000000.0, (float) $deposit->fresh()->saldo_sisa, 0.01);
        $this->assertSame('PAID', $invoice->fresh()->status);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->fresh()->sisa_tagihan_idr, 0.01);

        $this->assertDatabaseHas('client_deposit_usages', [
            'client_deposit_id' => $deposit->id,
            'client_invoice_id' => $invoice->id,
            'nominal_terpakai' => 30000000,
        ]);

        $this->assertSame($journalsBefore + 1, JournalEntry::count(), 'Deposit deduction must post 1 balanced GL journal.');
        $journal = JournalEntry::latest('created_at')->firstOrFail();
        $this->assertJournalBalanced($journal);
        $this->assertEqualsWithDelta(30000000.0, (float) $journal->lines->sum('debit'), 0.01);
    }

    /**
     * @testdox T1-R3.6-03: Quotation convertToInvoice posts balanced AR issuance GL journal
     */
    public function test_t1_r3_6_03_quotation_convert_to_invoice_posts_balanced_ar_issuance_gl(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $am = $this->actingAsRole('R-AM');
        $client = $this->createEligibleClient();

        $quotation = Quotation::create([
            'quotation_no' => 'QUO-R36-0003',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK Import BC 2.0', 'amount' => 10000000]],
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
            'created_by_user_id' => $am->id,
        ]);

        $res = $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice");
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $invoice = ClientInvoice::where('quotation_id', $quotation->id)->firstOrFail();
        $journal = JournalEntry::where('source_type', 'INVOICE')
            ->where('source_id', $invoice->id)
            ->first();

        $this->assertNotNull($journal, 'Quotation convertToInvoice() must post balanced AR issuance GL journal.');
        $this->assertJournalBalanced($journal);
        $this->assertEqualsWithDelta(10110000.0, (float) $journal->lines->sum('debit'), 0.01);
    }

    /**
     * @testdox T1-R3.6-04: markAsPaid sets sisa_tagihan_idr = 0 and posts single payment GL
     */
    public function test_t1_r3_6_04_mark_as_paid_zeros_sisa_tagihan_and_posts_single_payment_gl(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        $this->post('/finance/invoices/store', [
            'client_id' => $client->id,
            'shipment_id' => $shipment->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->latest('created_at')->firstOrFail();
        $this->assertSame(1, JournalEntry::where('source_id', $invoice->id)->count());

        $payRes = $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ]);
        $this->assertContains($payRes->getStatusCode(), [200, 302]);
        $payRes->assertSessionHasNoErrors();

        $fresh = $invoice->fresh();
        $this->assertSame('PAID', $fresh->status);
        $this->assertEqualsWithDelta(0.0, (float) $fresh->sisa_tagihan_idr, 0.01);

        $issuanceJournals = JournalEntry::where('source_type', 'INVOICE')->where('source_id', $invoice->id)->get();
        $paymentJournals = JournalEntry::where('source_type', 'INVOICE_PAYMENT')->where('source_id', $invoice->id)->get();

        $this->assertCount(1, $issuanceJournals);
        $this->assertCount(1, $paymentJournals);
        $this->assertJournalBalanced($issuanceJournals->first());
        $this->assertJournalBalanced($paymentJournals->first());
    }

    /**
     * @testdox T1-R3.6-05: Cash/Bank transfer updates account balances and posts balanced GL
     */
    public function test_t1_r3_6_05_cash_bank_transfer_updates_balances_and_posts_balanced_gl(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $bcaBefore = (float) $bca->current_balance;
        $mandiriBefore = (float) $mandiri->current_balance;
        $journalsBefore = JournalEntry::count();

        $res = $this->post('/finance/cash-bank/transfer', [
            'from_account_id' => $bca->id,
            'to_account_id' => $mandiri->id,
            'amount' => 10000000,
            'transfer_date' => now()->toDateString(),
            'notes' => 'Top up kuota MPN G3',
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta($bcaBefore - 10000000.0, (float) $bca->fresh()->current_balance, 0.01);
        $this->assertEqualsWithDelta($mandiriBefore + 10000000.0, (float) $mandiri->fresh()->current_balance, 0.01);

        $this->assertSame($journalsBefore + 1, JournalEntry::count(), 'Cash/Bank transfer must post 1 balanced GL journal.');
        $journal = JournalEntry::latest('created_at')->firstOrFail();
        $this->assertJournalBalanced($journal);
        $this->assertEqualsWithDelta(10000000.0, (float) $journal->lines->sum('debit'), 0.01);
    }

    // =========================================================================
    // Feature 22 - R3.7: Period Reopen & Equity Fallback Fix
    // =========================================================================

    /**
     * @testdox T1-R3.7-01: Close accounting period locks period and creates closing entry
     */
    public function test_t1_r3_7_01_close_accounting_period_locks_period_and_creates_closing_entry(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $owner = $this->actingAsRole('R-OWN');

        $bcaCoaId = AccountingService::getCoaId('1-1130');
        $revCoaId = AccountingService::getCoaId('4-1100');
        AccountingService::createBalancedEntry('MANUAL', (string) Str::uuid(), '2026-10-15', 'Pendapatan Oktober', [
            ['account_id' => $bcaCoaId, 'debit' => 12000000, 'credit' => 0],
            ['account_id' => $revCoaId, 'debit' => 0, 'credit' => 12000000],
        ], $owner->id);

        $res = $this->post('/accounting/close-period', [
            'name' => '2026-10',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'closing_notes' => 'Tutup buku Oktober 2026',
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $period = AccountingPeriod::where('name', '2026-10')->firstOrFail();
        $this->assertTrue((bool) $period->is_closed);

        $closingEntry = JournalEntry::where('source_type', 'CLOSING_PERIOD')->first();
        $this->assertNotNull($closingEntry);
        $this->assertJournalBalanced($closingEntry);
    }

    /**
     * @testdox T1-R3.7-02: Reopen closed period unlocks period and removes closing entry cleanly
     */
    public function test_t1_r3_7_02_reopen_closed_period_unlocks_and_removes_closing_entry(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $owner = $this->actingAsRole('R-OWN');

        $bcaCoaId = AccountingService::getCoaId('1-1130');
        $revCoaId = AccountingService::getCoaId('4-1100');
        AccountingService::createBalancedEntry('MANUAL', (string) Str::uuid(), '2026-10-12', 'Pendapatan Sebelum Close', [
            ['account_id' => $bcaCoaId, 'debit' => 8000000, 'credit' => 0],
            ['account_id' => $revCoaId, 'debit' => 0, 'credit' => 8000000],
        ], $owner->id);

        $this->post('/accounting/close-period', [
            'name' => '2026-10',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'closing_notes' => 'Closing 2026-10',
        ])->assertStatus(302);

        $period = AccountingPeriod::where('name', '2026-10')->firstOrFail();
        $this->assertTrue((bool) $period->is_closed);
        $this->assertSame(1, JournalEntry::where('source_type', 'CLOSING_PERIOD')->count());

        $reopenRes = $this->post("/accounting/reopen-period/{$period->id}");
        $this->assertContains($reopenRes->getStatusCode(), [200, 302]);
        $reopenRes->assertSessionHasNoErrors();

        $this->assertFalse((bool) $period->fresh()->is_closed);
        $this->assertSame(0, JournalEntry::where('source_type', 'CLOSING_PERIOD')->count());
    }

    /**
     * @testdox T1-R3.7-03: Posting manual journal entry succeeds after closed period is reopened
     */
    public function test_t1_r3_7_03_manual_journal_entry_succeeds_after_period_reopened(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $owner = $this->actingAsRole('R-OWN');
        $this->post('/accounting/close-period', [
            'name' => '2026-10',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'closing_notes' => 'Lock before reopen',
        ])->assertStatus(302);

        $period = AccountingPeriod::where('name', '2026-10')->firstOrFail();
        $this->post("/accounting/reopen-period/{$period->id}")->assertStatus(302);
        $this->assertFalse((bool) $period->fresh()->is_closed);

        $this->actingAsRole('R-FIN');
        $bcaCoaId = AccountingService::getCoaId('1-1130');
        $revCoaId = AccountingService::getCoaId('4-1100');

        $manualRes = $this->post('/accounting/manual-entry', [
            'entry_date' => '2026-10-15',
            'memo' => 'Penyesuaian pasca reopen periode',
            'lines' => [
                ['account_id' => $bcaCoaId, 'debit' => 500000, 'credit' => 0],
                ['account_id' => $revCoaId, 'debit' => 0, 'credit' => 500000],
            ],
        ]);
        $this->assertContains($manualRes->getStatusCode(), [200, 302]);
        $manualRes->assertSessionHasNoErrors();

        $entry = JournalEntry::where('source_type', 'MANUAL')
            ->where('memo', 'Penyesuaian pasca reopen periode')
            ->first();
        $this->assertNotNull($entry);
        $this->assertSame('2026-10-15', $entry->entry_date->format('Y-m-d'));
        $this->assertJournalBalanced($entry);
    }

    /**
     * @testdox T1-R3.7-04: Accounting dashboard displays real equity (0 when 3-1100 absent, never 850M fallback)
     */
    public function test_t1_r3_7_04_accounting_dashboard_displays_real_equity_without_850m_fallback(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');

        // Prevent syncHistoricalTransactions() from auto-seeding 850M OPENING_BALANCE,
        // and test when COA 3-1100 has zero balance / is absent.
        JournalEntry::create([
            'id' => (string) Str::uuid(),
            'entry_date' => '2026-01-01',
            'source_type' => 'OPENING_BALANCE',
            'source_id' => 'CAPITAL-INIT',
            'memo' => 'Zero capital baseline',
            'posted_by_id' => $finUser->id,
        ]);
        ChartOfAccount::where('code', '3-1100')->delete();
        AccountingService::flushCoaCache();

        $zeroRes = $this->get('/accounting?tab=balance_sheet');
        $zeroRes->assertStatus(200);
        $this->assertEqualsWithDelta(0.0, (float) $zeroRes->viewData('capitalPaid'), 0.01, 'Missing 3-1100 must yield 0 equity, never 850,000,000.');
        $zeroRes->assertDontSee('850.000.000');

        // Re-create 3-1100 with real Rp 250,000,000 equity posting
        $equityParent = ChartOfAccount::where('code', '3-1000')->firstOrFail();
        $capitalCoa = ChartOfAccount::create([
            'code' => '3-1100',
            'name' => 'Modal Disetor Saham',
            'type' => 'EQUITY',
            'parent_id' => $equityParent->id,
        ]);
        AccountingService::flushCoaCache();

        $bcaCoaId = AccountingService::getCoaId('1-1130');
        AccountingService::createBalancedEntry('MANUAL', (string) Str::uuid(), now()->toDateString(), 'Setoran Modal Riil', [
            ['account_id' => $bcaCoaId, 'debit' => 250000000, 'credit' => 0],
            ['account_id' => $capitalCoa->id, 'debit' => 0, 'credit' => 250000000],
        ], $finUser->id);

        $realRes = $this->get('/accounting?tab=balance_sheet');
        $realRes->assertStatus(200);
        $this->assertEqualsWithDelta(250000000.0, (float) $realRes->viewData('capitalPaid'), 0.01);
        $realRes->assertSee('250.000.000');
        $realRes->assertDontSee('850.000.000');
    }

    /**
     * @testdox T1-R3.7-05: Export ledger downloads valid CSV containing posted journal lines
     */
    public function test_t1_r3_7_05_export_ledger_downloads_valid_csv(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $bcaCoaId = AccountingService::getCoaId('1-1130');
        $revCoaId = AccountingService::getCoaId('4-1100');

        $this->post('/accounting/manual-entry', [
            'entry_date' => now()->toDateString(),
            'memo' => 'Jurnal Ekspor Ledger R3.7',
            'lines' => [
                ['account_id' => $bcaCoaId, 'debit' => 750000, 'credit' => 0],
                ['account_id' => $revCoaId, 'debit' => 0, 'credit' => 750000],
            ],
        ])->assertStatus(302);

        $res = $this->get('/accounting/export-ledger');
        $res->assertStatus(200);
        $this->assertStringContainsStringIgnoringCase('text/csv', (string) $res->headers->get('Content-Type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('ID_JURNAL', $csv);
        $this->assertStringContainsString('Jurnal Ekspor Ledger R3.7', $csv);
        $this->assertStringContainsString('750000.00', $csv);
    }

    // =========================================================================
    // Feature 23 - R3.8: Annual PPh 21 & Form 1721-A1 Fix (BR-08)
    // =========================================================================

    /**
     * @testdox T1-R3.8-01: Jan-Nov payroll calculates exact TER PMK 168/2023 and BPJS JP cap Rp 11,086,300
     */
    public function test_t1_r3_8_01_jan_nov_payroll_calculates_ter_pmk_168_and_bpjs_jp_cap(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-HR');

        $emp = Employee::create([
            'nik' => 'PATS-R38-001',
            'full_name' => 'Pegawai TER Uji',
            'position' => 'Staff Finance',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 15000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        $res = $this->post('/hrm/payroll/generate', [
            'period' => '2026-06',
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);
        $res->assertSessionHasNoErrors();

        $run = PayrollRun::where('period', '2026-06')->firstOrFail();
        $slip = Payslip::where('run_id', $run->id)->where('employee_id', $emp->id)->firstOrFail();

        // Gross = 15,000,000 + 1,200,000 + 800,000 = 17,000,000
        $this->assertEqualsWithDelta(17000000.0, (float) $slip->gross, 0.01);

        $jpLine = $slip->lines()->where('label', 'like', '%JP%')->where('kind', 'DEDUCTION')->first();
        $this->assertNotNull($jpLine);
        $this->assertEqualsWithDelta(110863.0, (float) $jpLine->amount, 0.01, 'BPJS JP 1% must obey wage cap Rp 11,086,300.');

        $bpjs = TaxTerCalculatorService::calculateBpjs(15000000.0);
        $companyPremiums = $bpjs['company']['kes'] + $bpjs['company']['jkk'] + $bpjs['company']['jkm'];
        $expectedTax = TaxTerCalculatorService::calculatePph21(17000000.0, $companyPremiums, 'TK/0', !empty($emp->tax_id_npwp));

        $pphLine = $slip->lines()->where('label', 'like', '%PPh 21%')->first();
        $this->assertNotNull($pphLine);
        $this->assertStringContainsString('TER ' . $expectedTax['category'], $pphLine->label);
        $this->assertEqualsWithDelta($expectedTax['pph21'], (float) $pphLine->amount, 1.0);
    }

    /**
     * @testdox T1-R3.8-02: December payroll reconciles full-year Article 17 PPh 21 minus Jan-Nov paid
     */
    public function test_t1_r3_8_02_december_payroll_reconciles_annual_article_17_pph21(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();
        $this->actingAsRole('R-HR');

        $emp = Employee::create([
            'nik' => 'PATS-R38-002',
            'full_name' => 'Pegawai Rekonsiliasi Des',
            'position' => 'Supervisor Finance',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 18000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        $janNovTaxTotal = 0.0;
        for ($m = 1; $m <= 11; $m++) {
            $period = sprintf('2026-%02d', $m);
            $this->post('/hrm/payroll/generate', ['period' => $period])->assertStatus(302);
            $run = PayrollRun::where('period', $period)->firstOrFail();
            $this->post("/hrm/payroll/{$run->id}/approve")->assertStatus(302);
            $this->post("/hrm/payroll/{$run->id}/disburse")->assertStatus(302);

            $slip = Payslip::where('run_id', $run->id)->where('employee_id', $emp->id)->firstOrFail();
            $pphLine = $slip->lines()->where('label', 'like', '%PPh 21%')->first();
            $janNovTaxTotal += $pphLine ? (float) $pphLine->amount : 0.0;
        }

        $decRes = $this->post('/hrm/payroll/generate', ['period' => '2026-12']);
        $this->assertContains($decRes->getStatusCode(), [200, 302]);
        $decRes->assertSessionHasNoErrors();

        $decRun = PayrollRun::where('period', '2026-12')->firstOrFail();
        $decSlip = Payslip::where('run_id', $decRun->id)->where('employee_id', $emp->id)->firstOrFail();
        $decPphLine = $decSlip->lines()->where('label', 'like', '%PPh 21%')->first();
        $decPphAmount = $decPphLine ? (float) $decPphLine->amount : 0.0;

        // Independently precomputed Article 17 / PMK 168/2023 values for base=18M, FINANCE (+1.2M meal +0.8M transport = 20M/mo -> 240M/yr):
        // Biaya Jabatan = min(5% * 240M = 12M, 6,000,000) = 6,000,000
        // BPJS JHT (2% * 18M * 12) = 4,320,000; BPJS JP (1% * min(18M, 11,086,300) * 12) = 1,330,356
        // Neto = 240,000,000 - 6,000,000 - 4,320,000 - 1,330,356 = 228,349,644
        // PKP = floor((228,349,644 - 54,000,000 TK/0) / 1000) * 1000 = 174,349,000
        // Article 17 Tax: 60M*5% (3,000,000) + 114,349,000*15% (17,152,350) = 20,152,350
        $formRes = $this->get("/print/employees/{$emp->id}/form-1721-a1?year=2026");
        $formRes->assertStatus(200);
        $reconciliation = $formRes->viewData('reconciliation');
        $this->assertEqualsWithDelta(6000000.0, (float) $reconciliation['biaya_jabatan'], 1.0, 'Annual Biaya Jabatan must be capped at Rp 6,000,000.');
        $this->assertEqualsWithDelta(174349000.0, (float) $reconciliation['pkp'], 1.0);
        $this->assertEqualsWithDelta(20152350.0, (float) $reconciliation['pph21_annual_owed'], 1.0);

        $expectedDecPph = 20152350.0 - $janNovTaxTotal;
        $this->assertEqualsWithDelta($expectedDecPph, $decPphAmount, 100.0, 'December PPh 21 must equal Annual Article 17 tax (Rp 20,152,350) minus Jan-Nov PPh 21 withheld.');
    }

    /**
     * @testdox T1-R3.8-03: Download Form 1721-A1 PDF succeeds cleanly for reconciled employee
     */
    public function test_t1_r3_8_03_form_1721_a1_pdf_downloads_cleanly_for_reconciled_employee(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-HR');

        $emp = Employee::create([
            'nik' => 'PATS-R38-003',
            'full_name' => 'Pegawai Form 1721',
            'position' => 'Staff Finance',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 15000000,
            'tax_ptkp_status' => 'K/1',
        ]);

        for ($m = 1; $m <= 12; $m++) {
            $this->post('/hrm/payroll/generate', [
                'period' => sprintf('2026-%02d', $m),
            ])->assertStatus(302);
        }

        $res = $this->get("/print/employees/{$emp->id}/form-1721-a1?year=2026&download=1");
        $res->assertStatus(200);
        $this->assertStringContainsStringIgnoringCase('application/pdf', (string) $res->headers->get('Content-Type'));

        $text = $this->parsePdfText((string) $res->getContent());
        $this->assertStringContainsString('1721', $text);
        $this->assertStringContainsString('PATS-R38-003', $text);
        $this->assertStringContainsString('Pegawai Form 1721', $text);
    }

    /**
     * @testdox T1-R3.8-04: Approve and disburse payroll posts balanced GL journal and deducts active kasbon
     */
    public function test_t1_r3_8_04_approve_and_disburse_payroll_posts_balanced_gl_and_deducts_kasbon(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();
        $this->actingAsRole('R-HR');

        $emp = Employee::create([
            'nik' => 'PATS-R38-004',
            'full_name' => 'Pegawai Kasbon Uji',
            'position' => 'Staff Finance',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 10000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        $kasbon = CashAdvance::create([
            'employee_id' => $emp->id,
            'amount' => 3000000,
            'installments' => 3,
            'balance' => 3000000,
            'status' => 'ACTIVE',
        ]);

        $this->post('/hrm/payroll/generate', ['period' => '2026-07'])->assertStatus(302);
        $run = PayrollRun::where('period', '2026-07')->firstOrFail();

        $appRes = $this->post("/hrm/payroll/{$run->id}/approve");
        $this->assertContains($appRes->getStatusCode(), [200, 302]);
        $appRes->assertSessionHasNoErrors();
        $this->assertSame('APPROVED', $run->fresh()->status);

        $disbRes = $this->post("/hrm/payroll/{$run->id}/disburse");
        $this->assertContains($disbRes->getStatusCode(), [200, 302]);
        $disbRes->assertSessionHasNoErrors();

        $this->assertSame('DISBURSED', $run->fresh()->status);
        $this->assertEqualsWithDelta(2000000.0, (float) $kasbon->fresh()->balance, 0.01);

        $journal = JournalEntry::where('source_type', 'PAYROLL_RUN')
            ->where('source_id', $run->id)
            ->first();
        $this->assertNotNull($journal, 'Payroll disbursement must post balanced PAYROLL_RUN GL journal.');
        $this->assertJournalBalanced($journal);
    }

    /**
     * @testdox T1-R3.8-05: Export payroll Excel and Bank CSV succeed with employee payroll rows
     */
    public function test_t1_r3_8_05_export_payroll_excel_and_bank_csv_succeed(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-HR');

        Employee::create([
            'nik' => 'PATS-R38-005',
            'full_name' => 'Pegawai Ekspor Payroll',
            'position' => 'Staff Finance',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 9500000,
            'bank_name' => 'BCA',
            'bank_account_number' => '8877665544',
            'bank_account_holder' => 'Pegawai Ekspor Payroll',
            'tax_ptkp_status' => 'TK/0',
        ]);

        $this->post('/hrm/payroll/generate', ['period' => '2026-08'])->assertStatus(302);
        $run = PayrollRun::where('period', '2026-08')->firstOrFail();

        $excelRes = $this->get("/hrm/payrolls/{$run->id}/export-excel");
        $excelRes->assertStatus(200);
        $excelCsv = $excelRes->streamedContent();
        $this->assertStringContainsString('PATS-R38-005', $excelCsv);
        $this->assertStringContainsString('Pegawai Ekspor Payroll', $excelCsv);
        $this->assertStringContainsString('2026-08', $excelCsv);

        $bankRes = $this->get("/hrm/payrolls/{$run->id}/export-bank");
        $bankRes->assertStatus(200);
        $bankCsv = $bankRes->streamedContent();
        $this->assertStringContainsString('8877665544', $bankCsv);
        $this->assertStringContainsString('Pegawai Ekspor Payroll', $bankCsv);
        $this->assertStringContainsString('GAJI 2026-08', $bankCsv);
    }
}
