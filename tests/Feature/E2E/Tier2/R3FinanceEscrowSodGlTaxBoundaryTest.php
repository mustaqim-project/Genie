<?php

namespace Tests\Feature\E2E\Tier2;

use App\Models\AccountingPeriod;
use App\Models\Approval;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaDocument;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientDepositUsage;
use App\Models\ClientInvoice;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\JournalLine;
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
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\E2E\E2ETestCase;

/**
 * E2E Tier 2 (Boundary, Corner & Negative) — R3.1..R3.8 (40 tests):
 * Pre-Funding Escrow Gate (BR-05), AP SoD > Rp 10M (BR-01), P19 Actual-Cost Invoicing,
 * P&L Query Fix (amount & jenis_layanan), PPN 1.1% PMK 71/2022 (BR-07), Double-Entry GL,
 * Accounting Period Reopen & Equity Fallback (BR-12), Annual PPh 21 & Form 1721-A1 (BR-08).
 */
class R3FinanceEscrowSodGlTaxBoundaryTest extends E2ETestCase
{
    // =========================================================================
    // Private Helpers (Strictly Test-Local)
    // =========================================================================

    private function assertJournalBalanced(JournalEntry $entry): void
    {
        $lines = JournalLine::where('entry_id', $entry->id)->get();
        $this->assertNotEmpty($lines, "JournalEntry {$entry->id} must have journal_lines.");
        $debit = round((float) $lines->sum('debit'), 2);
        $credit = round((float) $lines->sum('credit'), 2);
        $this->assertGreaterThan(0.0, $debit, "JournalEntry {$entry->id} total debit must be > 0.");
        $this->assertEqualsWithDelta($debit, $credit, 0.05, "JournalEntry {$entry->id} must balance SUM(DR) == SUM(CR).");
    }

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

    private function createBillingReadyShipment(?User $assignee = null, float $billingAmount = 25000000): array
    {
        $client = $this->createEligibleClient();
        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128' . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT),
            'total_billing' => $billingAmount,
            'status' => 'BILLING',
            'status_billing' => 'UNPAID',
        ]);

        $shipment = $this->createRealisticShipment($client, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $assignee?->id ?? User::query()->value('id'),
        ]);

        if ($assignee !== null) {
            $this->assignShipmentPic($shipment, $assignee, 'bill');
        }

        return ['client' => $client, 'ceisaDoc' => $ceisaDoc, 'shipment' => $shipment];
    }

    // =========================================================================
    // Feature 16 — R3.1: Pre-Funding Escrow Gate (BR-05)
    // =========================================================================

    /**
     * @testdox T2-R3.1-01: R-FIN blocked from paying MPN G3 billing (> threshold) when no client deposit exists
     */
    public function test_t2_r3_1_01_r_fin_blocked_paying_customs_billing_with_zero_deposit(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        ['shipment' => $shipment] = $this->createBillingReadyShipment($finUser, 25000000);
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $res = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 25000000,
        ]);
        $this->assertNotSame(404, $res->getStatusCode(), 'MPN G3 customs billing payment HTTP route must exist.');
        $this->assertNotSame(500, $res->getStatusCode(), 'MPN G3 customs billing payment must reject zero deposit cleanly without 500.');
        $this->assertTrue(
            in_array($res->getStatusCode(), [403, 422], true) || ($res->isRedirect() && session()->has('error')),
            'MPN G3 payment route must block payment with zero client deposit.'
        );

        $caught = null;
        try {
            app(AccountingService::class)->recordCustomsBillingPayment(
                $shipment->fresh(),
                25000000,
                $mandiri,
                now()->toDateString(),
                $finUser->id
            );
        } catch (DomainException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(DomainException::class, $caught, 'Escrow Gate must throw DomainException when deposit is 0.');
        $this->assertMatchesRegularExpression('/Escrow Gate|FUNDS_CLEARED/i', $caught->getMessage());
        $this->assertSame(0, JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->count());
        $this->assertSame(0, CashBankTransaction::where('ref_type', 'CUSTOMS_BILLING')->where('ref_id', $shipment->id)->count());
        $this->assertSame('BILLING_ISSUED', $shipment->fresh()->status_tahap);
    }

    /**
     * @testdox T2-R3.1-02: PENDING (uncleared) deposit does NOT satisfy FUNDS_CLEARED gate
     */
    public function test_t2_r3_1_02_pending_uncleared_deposit_does_not_satisfy_funds_cleared_gate(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        ['client' => $client, 'shipment' => $shipment] = $this->createBillingReadyShipment($finUser, 20000000);
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $this->createClientDeposit($client, 20000000, [
            'status' => 'PENDING',
            'saldo_sisa' => 20000000,
        ]);

        $res = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 20000000,
        ]);
        $this->assertNotSame(404, $res->getStatusCode(), 'MPN G3 customs billing payment HTTP route must exist.');
        $this->assertNotSame(500, $res->getStatusCode(), 'PENDING deposit rejection must not cause HTTP 500.');
        $this->assertTrue(
            in_array($res->getStatusCode(), [403, 422], true) || ($res->isRedirect() && session()->has('error')),
            'PENDING deposit must not unlock MPN G3 escrow payment.'
        );

        $caught = null;
        try {
            app(AccountingService::class)->recordCustomsBillingPayment(
                $shipment->fresh(),
                20000000,
                $mandiri,
                now()->toDateString(),
                $finUser->id
            );
        } catch (DomainException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(DomainException::class, $caught, 'PENDING deposit must NOT satisfy FUNDS_CLEARED Escrow Gate.');
        $this->assertMatchesRegularExpression('/Escrow Gate|FUNDS_CLEARED/i', $caught->getMessage());
        $this->assertSame(0, JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->count());
        $this->assertSame('BILLING_ISSUED', $shipment->fresh()->status_tahap);
    }

    /**
     * @testdox T2-R3.1-03: Partial FUNDS_CLEARED deposit (< billing total) rejected without bypass
     */
    public function test_t2_r3_1_03_partial_funds_cleared_deposit_below_billing_rejected(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        ['client' => $client, 'shipment' => $shipment] = $this->createBillingReadyShipment($finUser, 25000000);
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        // Cleared deposit is only Rp 10,000,000 while MPN G3 billing is Rp 25,000,000
        $this->createClientDeposit($client, 10000000, [
            'status' => 'CONFIRMED',
            'saldo_sisa' => 10000000,
        ]);

        $res = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 25000000,
        ]);
        $this->assertNotSame(404, $res->getStatusCode(), 'MPN G3 customs billing payment HTTP route must exist.');
        $this->assertNotSame(500, $res->getStatusCode(), 'Partial escrow rejection must not cause HTTP 500.');
        $this->assertTrue(
            in_array($res->getStatusCode(), [403, 422], true) || ($res->isRedirect() && session()->has('error')),
            'Partial cleared escrow (< billing total) must be rejected without R-OWN bypass.'
        );

        $caught = null;
        try {
            app(AccountingService::class)->recordCustomsBillingPayment(
                $shipment->fresh(),
                25000000,
                $mandiri,
                now()->toDateString(),
                $finUser->id
            );
        } catch (DomainException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(DomainException::class, $caught, 'Partial cleared deposit (10M < 25M) must fail Escrow Gate.');
        $this->assertSame(0, JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->count());
        $this->assertSame('BILLING_ISSUED', $shipment->fresh()->status_tahap);
    }

    /**
     * @testdox T2-R3.1-04: Non-finance roles (R-DOC, R-FLD) cannot execute or bypass MPN G3 payment (403)
     */
    public function test_t2_r3_1_04_non_finance_roles_blocked_403_from_customs_billing_payment(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        ['shipment' => $shipment] = $this->createBillingReadyShipment(null, 25000000);
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();
        $customsBill = VendorBill::create([
            'vendor_type' => 'CUSTOMS',
            'shipment_id' => $shipment->id,
            'ref_no' => 'MPN-G3-GUARD-01',
            'amount' => 25000000,
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => 'APPROVED',
        ]);

        foreach (['R-DOC', 'R-FLD'] as $roleCode) {
            $actor = $this->actingAsRole($roleCode);
            $this->assignShipmentPic($shipment, $actor, 'bill');

            $this->post($this->resolveCustomsBillingPayUrl($shipment), [
                'account_id' => $mandiri->id,
                'paid_date' => now()->toDateString(),
                'amount' => 25000000,
            ])->assertStatus(403);

            $this->post('/finance/bills/store', [
                'vendor_type' => 'CUSTOMS',
                'shipment_id' => $shipment->id,
                'ref_no' => "HACK-{$roleCode}",
                'amount' => 25000000,
                'due_date' => now()->addDays(3)->toDateString(),
            ])->assertStatus(403);

            $this->post("/finance/bills/{$customsBill->id}/pay", [
                'account_id' => $mandiri->id,
                'paid_at' => now()->toDateString(),
            ])->assertStatus(403);

            $caught = null;
            try {
                app(AccountingService::class)->recordCustomsBillingPayment(
                    $shipment->fresh(),
                    25000000,
                    $mandiri,
                    now()->toDateString(),
                    $actor->id
                );
            } catch (DomainException $e) {
                $caught = $e;
            }
            $this->assertInstanceOf(DomainException::class, $caught, "{$roleCode} must not have executive bypass on Escrow Gate.");
        }

        $this->assertSame(0, JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->count());
        $this->assertSame(0, VendorPayment::where('bill_id', $customsBill->id)->count());
    }

    /**
     * @testdox T2-R3.1-05: Duplicate payment attempt on already-paid MPN G3 billing is blocked/idempotent
     */
    public function test_t2_r3_1_05_duplicate_customs_billing_payment_idempotent_or_blocked(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        ['client' => $client, 'ceisaDoc' => $ceisaDoc, 'shipment' => $shipment] = $this->createBillingReadyShipment($finUser, 15000000);
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        // Satisfy both ClientDeposit escrow & PAID talangan invoice for first legitimate payment
        $this->createClientDeposit($client, 20000000, [
            'status' => 'CONFIRMED',
            'saldo_sisa' => 20000000,
        ]);
        ClientInvoice::create([
            'invoice_no' => 'INV-ESCROW-DUP-01',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(7)->toDateString(),
            'talangan_pabean_idr' => 15000000,
            'subtotal_idr' => 15000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 15000000,
            'sisa_tagihan_idr' => 0,
            'status' => 'PAID',
            'paid_at' => now(),
        ]);

        $accounting = app(AccountingService::class);
        $first = $accounting->recordCustomsBillingPayment($shipment->fresh(), 15000000, $mandiri, now()->toDateString(), $finUser->id);
        $this->assertNotNull($first);
        $this->assertJournalBalanced($first);

        // Second payment attempt for the same CeisaDocument / Shipment must be idempotent or blocked (never 404/500)
        $ceisaDoc->update(['status_billing' => 'PAID', 'status' => 'BILLING_PAID']);
        $dupRes = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 15000000,
        ]);
        $this->assertNotSame(404, $dupRes->getStatusCode(), 'MPN G3 customs billing payment HTTP route must exist.');
        $this->assertNotSame(500, $dupRes->getStatusCode(), 'Duplicate customs billing payment HTTP attempt must not cause HTTP 500.');
        $this->assertContains($dupRes->getStatusCode(), [200, 302, 409, 422]);

        $second = $accounting->recordCustomsBillingPayment($shipment->fresh(), 15000000, $mandiri, now()->toDateString(), $finUser->id);
        $this->assertSame($first->id, $second?->id, 'Duplicate customs billing payment must return existing journal entry idempotently.');
        $this->assertSame(1, JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->count());
        $this->assertLessThanOrEqual(1, CashBankTransaction::where('ref_type', 'CUSTOMS_BILLING')->where('ref_id', $shipment->id)->count());
    }

    // =========================================================================
    // Feature 17 — R3.2: AP SoD > Rp 10 Juta (BR-01) & MCP Statuses
    // =========================================================================

    /**
     * @testdox T2-R3.2-01: R-FIN blocked (403) from self-approving Vendor Bill via POST /finance/bills/{id}/approve
     */
    public function test_t2_r3_2_01_r_fin_blocked_403_from_self_approving_vendor_bill(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $shipment = $this->createRealisticShipment(null, null, ['created_by_user_id' => $finUser->id]);

        $this->post('/finance/bills/store', [
            'vendor_type' => 'SHIPPING_LINE',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-SELF-12M',
            'amount' => 12000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertStatus(302);

        $bill = VendorBill::where('ref_no', 'VB-SELF-12M')->firstOrFail();
        $this->assertSame('PENDING', $bill->status);

        $approveRes = $this->post("/finance/bills/{$bill->id}/approve");
        $approveRes->assertStatus(403);
        $this->assertSame('PENDING', $bill->fresh()->status);
        $this->assertNull($bill->fresh()->approved_by_id);
        $this->assertSame(0, JournalEntry::where('source_type', 'VENDOR_BILL')->where('source_id', $bill->id)->count());
    }

    /**
     * @testdox T2-R3.2-02: R-MGR blocked (403) from approving Vendor Bill via web route (finance.ap_approve revoked)
     */
    public function test_t2_r3_2_02_r_mgr_blocked_403_from_approving_vendor_bill(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $shipment = $this->createRealisticShipment();
        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-MGR-15M',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);

        $this->actingAsRole('R-MGR');
        $this->post("/finance/bills/{$bill->id}/approve")->assertStatus(403);
        $this->assertSame('PENDING', $bill->fresh()->status);
        $this->assertNull($bill->fresh()->approved_by_id);
    }

    /**
     * @testdox T2-R3.2-03: R-FIN blocked from paying PENDING bill > Rp 10,000,000 (Rp 10,000,001 boundary)
     */
    public function test_t2_r3_2_03_r_fin_blocked_paying_pending_bill_above_10m_boundary(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $shipment = $this->createRealisticShipment(null, null, ['created_by_user_id' => $finUser->id]);
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();

        $this->post('/finance/bills/store', [
            'vendor_type' => 'TPS',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-BOUNDARY-10M1',
            'amount' => 10000001,
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertStatus(302);

        $bill = VendorBill::where('ref_no', 'VB-BOUNDARY-10M1')->firstOrFail();
        $this->assertSame('PENDING', $bill->status);
        $this->assertDatabaseHas('approvals', [
            'object_type' => VendorBill::class,
            'object_id' => $bill->id,
            'approver_role' => 'R-OWN',
            'status' => 'PENDING',
        ]);

        $payRes = $this->post("/finance/bills/{$bill->id}/pay", [
            'account_id' => $bca->id,
            'paid_at' => now()->toDateString(),
        ]);

        $this->assertTrue(
            in_array($payRes->getStatusCode(), [403, 422], true) || ($payRes->isRedirect() && session()->has('error')),
            'Paying unapproved PENDING bill > Rp 10,000,000 (10,000,001) must be rejected.'
        );
        $this->assertSame('PENDING', $bill->fresh()->status);
        $this->assertSame(0, VendorPayment::where('bill_id', $bill->id)->count());
        $this->assertSame(0, JournalEntry::where('source_type', 'BILL_PAYMENT')->where('source_id', $bill->id)->count());
    }

    /**
     * @testdox T2-R3.2-04: Non-R-OWN MCP credential blocked from mcp_approve_action on Vendor Bill
     */
    public function test_t2_r3_2_04_non_r_own_mcp_credential_blocked_403_from_mcp_approve_action(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $shipment = $this->createRealisticShipment();
        $bill = VendorBill::create([
            'vendor_type' => 'SHIPPING_LINE',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-MCP-SOD-15M',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);

        foreach (['R-FIN', 'R-MGR'] as $roleCode) {
            $user = $this->createUserWithRole($roleCode);
            $token = $this->createMcpToken($user, ['*'], "{$roleCode} Token");

            $res = $this->withToken($token)->postJson('/api/mcp/execute', [
                'tool' => 'mcp_approve_action',
                'arguments' => [
                    'target_type' => 'VENDOR_BILL',
                    'target_id' => $bill->id,
                    'decision' => 'APPROVE',
                ],
            ]);

            $this->assertTrue(
                $res->getStatusCode() === 403
                || ($res->getStatusCode() === 200 && $res->json('result.structured_data.success') === false),
                "{$roleCode} MCP credential must be blocked (403 or tool error) from approving VendorBill."
            );
            $this->assertSame('PENDING', $bill->fresh()->status);
        }

        $this->assertSame(0, JournalEntry::where('source_type', 'VENDOR_BILL')->where('source_id', $bill->id)->count());
    }

    /**
     * @testdox T2-R3.2-05: Seeded permission matrix check confirms R-FIN and R-MGR do NOT hold finance.ap_approve
     */
    public function test_t2_r3_2_05_seeded_permission_matrix_revokes_ap_approve_from_r_fin_and_r_mgr(): void
    {
        $this->seedFullSystem();

        $own = Role::where('code', 'R-OWN')->firstOrFail();
        $fin = Role::where('code', 'R-FIN')->firstOrFail();
        $mgr = Role::where('code', 'R-MGR')->firstOrFail();

        $this->assertTrue(
            $own->permissions()->where('code', 'finance.ap_approve')->exists(),
            'Seeded R-OWN role must retain finance.ap_approve.'
        );
        $this->assertFalse(
            $fin->permissions()->where('code', 'finance.ap_approve')->exists(),
            'BR-01 SoD violation: Seeded R-FIN must NOT hold finance.ap_approve.'
        );
        $this->assertFalse(
            $mgr->permissions()->where('code', 'finance.ap_approve')->exists(),
            'BR-01 SoD violation: Seeded R-MGR must NOT hold finance.ap_approve.'
        );
    }

    // =========================================================================
    // Feature 18 — R3.3: P19 Actual-Cost Invoicing & Settlement
    // =========================================================================

    /**
     * @testdox T2-R3.3-01: POD delivery with zero costs does NOT inject hardcoded 18.5M/3.85M/1.5M/2.5M
     */
    public function test_t2_r3_3_01_deliver_pod_with_zero_costs_never_injects_hardcoded_prototype_tariffs(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-TRF');
        $shipment = $this->createRealisticShipment(null, null, [
            'ceisa_document_id' => null,
            'nomor_do' => 'DO-ZERO-COST-01',
            'status_do' => 'DO_RELEASED',
            'status_tahap' => 'GATE_OUT',
        ]);

        $res = $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Gudang Zero Cost',
        ]);
        $this->assertContains($res->getStatusCode(), [200, 302]);

        $this->assertNull($shipment->fresh()->closed_at, 'POD delivery must never close shipment before settlement.');

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->first();
        if ($invoice !== null) {
            $this->assertNotEquals(18500000.0, (float) $invoice->talangan_pabean_idr, 'Hardcoded 18.5M talangan prototype must not be injected.');
            $this->assertNotEquals(3850000.0, (float) $invoice->biaya_pelayaran_idr, 'Hardcoded 3.85M pelayaran prototype must not be injected.');
            $this->assertNotEquals(1500000.0, (float) $invoice->jasa_ppjk_idr, 'Hardcoded 1.5M PPJK prototype must not be injected.');
            $this->assertNotEquals(2500000.0, (float) $invoice->biaya_trucking_idr, 'Hardcoded 2.5M trucking prototype must not be injected.');
            $this->assertEqualsWithDelta(0.0, (float) $invoice->total_tagihan_idr, 0.01);
            $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr, (float) $invoice->sisa_tagihan_idr, 0.01);
        }
    }

    /**
     * @testdox T2-R3.3-02: Partial deposit payment leaves sisa_tagihan_idr > 0 and shipments.closed_at = null
     */
    public function test_t2_r3_3_02_partial_deposit_payment_leaves_sisa_tagihan_positive_and_closed_at_null(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment($client, null, [
            'status_tahap' => 'INVOICED_P19',
            'closed_at' => null,
            'created_by_user_id' => $finUser->id,
        ]);
        $deposit = $this->createClientDeposit($client, 10000000, [
            'status' => 'CONFIRMED',
            'saldo_sisa' => 10000000,
        ]);

        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-PARTIAL-01',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 10000000,
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 10000000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 10000000,
            'status' => 'UNPAID',
        ]);

        $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $deposit->id,
            'invoice_id' => $invoice->id,
            'shipment_id' => $shipment->id,
            'nominal' => 4000000,
            'keterangan' => 'Pembayaran parsial deposit 4jt',
        ])->assertStatus(302);

        $invoice->refresh();
        $this->assertSame('PARTIALLY_PAID', $invoice->status);
        $this->assertEqualsWithDelta(4000000.0, (float) $invoice->deposit_deducted_idr, 0.01);
        $this->assertEqualsWithDelta(6000000.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta(6000000.0, (float) $deposit->fresh()->saldo_sisa, 0.01);
        $this->assertNull($shipment->fresh()->closed_at, 'Partial payment must leave shipments.closed_at null.');
    }

    /**
     * @testdox T2-R3.3-03: Duplicate deliverPod call does NOT create duplicate P19 invoices (BR-13)
     */
    public function test_t2_r3_3_03_duplicate_deliver_pod_does_not_create_duplicate_p19_invoice(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-TRF');
        $ceisaDoc = $this->createCeisaDocument(['total_billing' => 5000000]);
        $shipment = $this->createRealisticShipment(null, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'nomor_do' => 'DO-DUP-POD-01',
            'status_do' => 'DO_RELEASED',
            'status_tahap' => 'GATE_OUT',
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'amount' => 1500000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
        ]);

        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Gudang Penerima 1',
        ])->assertStatus(302);

        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Gudang Penerima 2',
        ])->assertStatus(302);

        $this->assertSame(
            1,
            ClientInvoice::where('shipment_id', $shipment->id)->count(),
            'BR-13: Duplicate deliverPod must not create a second P19 invoice.'
        );
    }

    /**
     * @testdox T2-R3.3-04: R-FLD and R-DOC cannot create or mark invoices paid (403)
     */
    public function test_t2_r3_3_04_non_finance_roles_blocked_403_from_invoice_create_and_pay(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $client = $this->createEligibleClient();
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-RBAC-GUARD-01',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 5000000,
            'subtotal_idr' => 5000000,
            'ppn_jasa_idr' => 55000,
            'total_tagihan_idr' => 5055000,
            'sisa_tagihan_idr' => 5055000,
            'status' => 'UNPAID',
        ]);

        foreach (['R-DOC', 'R-FLD'] as $roleCode) {
            $this->actingAsRole($roleCode);

            $this->post('/finance/invoices/store', [
                'client_id' => $client->id,
                'tanggal' => now()->toDateString(),
                'jatuh_tempo' => now()->addDays(14)->toDateString(),
                'jasa_ppjk_idr' => 2000000,
            ])->assertStatus(403);

            $this->post("/finance/invoices/{$invoice->id}/pay", [
                'payment_date' => now()->toDateString(),
                'payment_method' => 'BCA',
            ])->assertStatus(403);
        }

        $this->assertSame(1, ClientInvoice::count());
        $this->assertSame('UNPAID', $invoice->fresh()->status);
    }

    /**
     * @testdox T2-R3.3-05: Invoice with negative item amount rejected by validation (422)
     */
    public function test_t2_r3_3_05_negative_invoice_item_amount_rejected_with_422(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();

        $resJasa = $this->postJson('/finance/invoices/store', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => -500000,
        ]);
        $resJasa->assertStatus(422)->assertJsonValidationErrors(['jasa_ppjk_idr']);

        $resTalangan = $this->postJson('/finance/invoices/store', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => -100000,
            'jasa_ppjk_idr' => 1000000,
        ]);
        $resTalangan->assertStatus(422)->assertJsonValidationErrors(['talangan_pabean_idr']);

        $this->assertSame(0, ClientInvoice::count());
    }

    // =========================================================================
    // Feature 19 — R3.4: P&L Query Fix (amount & jenis_layanan)
    // =========================================================================

    /**
     * @testdox T2-R3.4-01: GET /finance/pnl/export with type or jenis_layanan never throws SQL no such column: type
     */
    public function test_t2_r3_4_01_pnl_export_with_service_type_filters_never_throws_sql_column_error(): void
    {
        $this->seedRolesAndPermissions(true);

        $finUser = $this->actingAsRole('R-FIN');
        $importShipment = $this->createRealisticShipment(null, null, [
            'jenis_layanan' => 'IMPORT_BC20',
            'project_no' => 'SHP-PNL-IMP-01',
            'created_by_user_id' => $finUser->id,
        ]);
        $exportShipment = $this->createRealisticShipment(null, null, [
            'jenis_layanan' => 'EKSPORT_BC30',
            'project_no' => 'SHP-PNL-EXP-01',
            'created_by_user_id' => $finUser->id,
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $importShipment->id,
            'cost_category' => 'LOLO',
            'amount' => 3500000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $finUser->id,
        ]);

        $resType = $this->get('/finance/pnl/export?type=IMPORT_BC20');
        $resType->assertStatus(200);

        $resJenis = $this->get('/finance/pnl/export?jenis_layanan=IMPORT_BC20');
        $resJenis->assertStatus(200);
        $csv = $resJenis->streamedContent();

        $this->assertStringContainsString('SHP-PNL-IMP-01', $csv);
        $this->assertStringContainsString('3500000', $csv);
        $this->assertStringNotContainsString('SHP-PNL-EXP-01', $csv);
    }

    /**
     * @testdox T2-R3.4-02: Loss-making shipment (Costs > Revenue) displays negative margin accurately
     */
    public function test_t2_r3_4_02_loss_making_shipment_displays_negative_margin_without_clamping_to_zero(): void
    {
        $this->seedRolesAndPermissions(true);

        $finUser = $this->actingAsRole('R-FIN');
        $shipment = $this->createRealisticShipment(null, null, [
            'jenis_layanan' => 'IMPORT_BC20',
            'created_by_user_id' => $finUser->id,
        ]);

        ClientInvoice::create([
            'invoice_no' => 'INV-LOSS-01',
            'shipment_id' => $shipment->id,
            'client_id' => $shipment->client_id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 5000000,
            'subtotal_idr' => 5000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 5000000,
            'sisa_tagihan_idr' => 5000000,
            'status' => 'UNPAID',
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'STG',
            'amount' => 7500000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $finUser->id,
        ]);

        $res = $this->get('/finance/pnl');
        $res->assertStatus(200);
        $this->assertEqualsWithDelta(5000000.0, (float) $res->viewData('totalRevenue'), 0.01);
        $this->assertEqualsWithDelta(7500000.0, (float) $res->viewData('totalCost'), 0.01);
        $this->assertEqualsWithDelta(-2500000.0, (float) $res->viewData('totalGrossProfit'), 0.01);
        $res->assertSee('-2.500.000');
    }

    /**
     * @testdox T2-R3.4-03: Date range with zero shipments renders empty-state P&L without division-by-zero crash
     */
    public function test_t2_r3_4_03_empty_future_date_range_renders_zero_pnl_without_division_by_zero(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-FIN');

        $res = $this->get('/finance/pnl?date_from=2099-01-01&date_to=2099-01-31&start_date=2099-01-01&end_date=2099-01-31');
        $res->assertStatus(200);
        $this->assertEqualsWithDelta(0.0, (float) $res->viewData('totalRevenue'), 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $res->viewData('totalCost'), 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $res->viewData('totalGrossProfit'), 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $res->viewData('avgMarginPct'), 0.01);
    }

    /**
     * @testdox T2-R3.4-04: Unauthorized roles (R-DOC, R-FLD) blocked from GET /finance/pnl & /export (403)
     */
    public function test_t2_r3_4_04_unauthorized_roles_blocked_403_from_pnl_and_export(): void
    {
        $this->seedRolesAndPermissions(true);

        foreach (['R-DOC', 'R-FLD'] as $roleCode) {
            $this->actingAsRole($roleCode);
            $this->get('/finance/pnl')->assertStatus(403);
            $this->get('/finance/pnl/export')->assertStatus(403);
        }
    }

    /**
     * @testdox T2-R3.4-05: Soft-deleted ShipmentOperationCost / ClientInvoice excluded from P&L
     */
    public function test_t2_r3_4_05_soft_deleted_invoice_and_cost_excluded_from_pnl(): void
    {
        $this->seedRolesAndPermissions(true);

        $finUser = $this->actingAsRole('R-FIN');
        $shipment = $this->createRealisticShipment(null, null, ['created_by_user_id' => $finUser->id]);

        ClientInvoice::create([
            'invoice_no' => 'INV-ACTIVE-PNL-01',
            'shipment_id' => $shipment->id,
            'client_id' => $shipment->client_id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 10000000,
            'sisa_tagihan_idr' => 10000000,
            'status' => 'UNPAID',
        ]);

        $deletedInvoice = ClientInvoice::create([
            'invoice_no' => 'INV-DELETED-PNL-02',
            'shipment_id' => $shipment->id,
            'client_id' => $shipment->client_id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 7000000,
            'subtotal_idr' => 7000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 7000000,
            'sisa_tagihan_idr' => 7000000,
            'status' => 'UNPAID',
        ]);
        $deletedInvoice->delete();

        $activeCost = ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'TRUCKING',
            'amount' => 2000000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $finUser->id,
        ]);

        if (Schema::hasColumn('shipment_operation_costs', 'deleted_at')) {
            $deletedCost = ShipmentOperationCost::create([
                'shipment_id' => $shipment->id,
                'cost_category' => 'LOLO',
                'amount' => 4500000,
                'status' => 'PAID',
                'cost_date' => now()->toDateString(),
                'created_by' => $finUser->id,
            ]);
            $deletedCost->delete();
        }

        $res = $this->get('/finance/pnl');
        $res->assertStatus(200);
        $this->assertEqualsWithDelta(10000000.0, (float) $res->viewData('totalRevenue'), 0.01);
        $this->assertEqualsWithDelta((float) $activeCost->amount, (float) $res->viewData('totalCost'), 0.01);
        $this->assertEqualsWithDelta(8000000.0, (float) $res->viewData('totalGrossProfit'), 0.01);
    }

    // =========================================================================
    // Feature 20 — R3.5: PPN 1.1% Consistency (PMK 71/2022 BR-07)
    // =========================================================================

    /**
     * @testdox T2-R3.5-01: Pure reimbursement (Talangan-only) invoice produces ppn_jasa_idr = 0
     */
    public function test_t2_r3_5_01_talangan_only_invoice_produces_zero_ppn(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();

        $this->post('/finance/invoices/store', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 40000000,
            'biaya_pelayaran_idr' => 0,
            'jasa_ppjk_idr' => 0,
            'biaya_trucking_idr' => 0,
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('client_id', $client->id)->firstOrFail();
        $this->assertEqualsWithDelta(0.0, (float) $invoice->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(40000000.0, (float) $invoice->total_tagihan_idr, 0.01);
    }

    /**
     * @testdox T2-R3.5-02: Discounted quotation computes 1.1% PPN on net discounted forwarding subtotal
     */
    public function test_t2_r3_5_02_discounted_quotation_computes_1_1_percent_ppn_on_net_subtotal(): void
    {
        $this->seedRolesAndPermissions(true);

        $this->actingAsRole('R-AM');
        $client = $this->createEligibleClient();

        $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'lines' => [
                [
                    'description' => 'Jasa Pengurusan Kepabeanan BC 2.0',
                    'quantity' => 1,
                    'unit' => 'SHIPMENT',
                    'unit_price_idr' => 10000000,
                    'discount_percent' => 10,
                ],
            ],
        ])->assertStatus(302);

        $quotation = Quotation::where('client_id', $client->id)->firstOrFail();
        $this->assertEqualsWithDelta(9000000.0, (float) $quotation->subtotal_idr, 0.01);
        $this->assertEqualsWithDelta(99000.0, (float) $quotation->ppn_idr, 0.01, 'PPN must be 1.1% of net 9,000,000 = 99,000.');
        $this->assertEqualsWithDelta(9099000.0, (float) $quotation->total_idr, 0.01);
    }

    /**
     * @testdox T2-R3.5-03: Zero 11% (0.11) PPN calculation anywhere on forwarding quotation or MCP invoice
     */
    public function test_t2_r3_5_03_zero_11_percent_ppn_calculation_on_web_quotation_and_mcp_invoice(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-AM');
        $client = $this->createEligibleClient();

        $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'total_estimate' => 100000000,
        ])->assertStatus(302);

        $quotation = Quotation::where('client_id', $client->id)->firstOrFail();
        $this->assertNotEquals(11000000.0, (float) $quotation->ppn_idr, 'Web quotation must never use legacy 11% PPN.');
        $this->assertEqualsWithDelta(1100000.0, (float) $quotation->ppn_idr, 0.01);
        $this->assertEqualsWithDelta(101100000.0, (float) $quotation->total_idr, 0.01);

        $finUser = $this->createUserWithRole('R-FIN');
        $finToken = $this->createMcpToken($finUser, ['*'], 'FIN PPN Check');
        $shipment = $this->createRealisticShipment($client, null, ['created_by_user_id' => $finUser->id]);

        $mcpRes = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'tool' => 'finance_manage_invoice',
            'arguments' => [
                'action' => 'create',
                'shipment_id' => $shipment->id,
                'jasa_ppjk_idr' => 100000000,
                'talangan_pabean_idr' => 0,
                'biaya_trucking_idr' => 0,
            ],
        ]);
        $mcpRes->assertStatus(200);

        $mcpInvoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertNotEquals(11000000.0, (float) $mcpInvoice->ppn_jasa_idr, 'MCP finance_manage_invoice must never use legacy 11% PPN.');
        $this->assertEqualsWithDelta(1100000.0, (float) $mcpInvoice->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(101100000.0, (float) $mcpInvoice->total_tagihan_idr, 0.01);
    }

    /**
     * @testdox T2-R3.5-04: Non-finance role (R-DOC) blocked (403) from /finance/tax and /finance/tax/export-efaktur
     */
    public function test_t2_r3_5_04_r_doc_blocked_403_from_tax_index_and_export_efaktur(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-DOC');

        $this->get('/finance/tax')->assertStatus(403);
        $this->get('/finance/tax/export-efaktur')->assertStatus(403);
    }

    /**
     * @testdox T2-R3.5-05: Fractional rupiah rounding on 1.1% PPN (1,234,567 * 0.011) balances GL without 1-sen drift
     */
    public function test_t2_r3_5_05_fractional_rupiah_ppn_rounding_balances_gl_without_sen_drift(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();

        $this->post('/finance/invoices/store', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 0,
            'biaya_pelayaran_idr' => 0,
            'jasa_ppjk_idr' => 1234567,
            'biaya_trucking_idr' => 0,
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('client_id', $client->id)->firstOrFail();
        $ppn = (float) $invoice->ppn_jasa_idr;

        $this->assertGreaterThanOrEqual(13580.0, $ppn);
        $this->assertLessThanOrEqual(13580.24, $ppn);
        $this->assertEqualsWithDelta(1234567.0 + $ppn, (float) $invoice->total_tagihan_idr, 0.01);

        $journal = JournalEntry::where('source_type', 'INVOICE')
            ->where('source_id', $invoice->id)
            ->firstOrFail();
        $this->assertJournalBalanced($journal);

        $debit = round((float) JournalLine::where('entry_id', $journal->id)->sum('debit'), 2);
        $credit = round((float) JournalLine::where('entry_id', $journal->id)->sum('credit'), 2);
        $this->assertEqualsWithDelta($debit, $credit, 0.009, 'Fractional rupiah PPN GL must have zero 1-sen drift.');
    }

    // =========================================================================
    // Feature 21 — R3.6: Double-Entry GL Synchronization
    // =========================================================================

    /**
     * @testdox T2-R3.6-01: Calling markAsPaid() twice on same invoice is idempotent (zero double GL)
     */
    public function test_t2_r3_6_01_duplicate_mark_as_paid_is_idempotent_with_single_gl_and_cash_trx(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-IDEMP-01',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 15000000,
            'subtotal_idr' => 15000000,
            'ppn_jasa_idr' => 165000,
            'total_tagihan_idr' => 15165000,
            'sisa_tagihan_idr' => 15165000,
            'status' => 'UNPAID',
            'created_by_user_id' => $finUser->id,
        ]);

        app(AccountingService::class)->recordClientInvoiceIssued($invoice, $finUser->id);

        $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $invoice->refresh();
        $this->assertSame('PAID', $invoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertSame(1, JournalEntry::where('source_type', 'INVOICE')->where('source_id', $invoice->id)->count());
        $this->assertSame(1, JournalEntry::where('source_type', 'INVOICE_PAYMENT')->where('source_id', $invoice->id)->count());
        $this->assertSame(1, CashBankTransaction::where('ref_type', 'CLIENT_INVOICE')->where('ref_id', $invoice->id)->count());
    }

    /**
     * @testdox T2-R3.6-02: Deducting deposit exceeding remaining balance rejected (422)
     */
    public function test_t2_r3_6_02_deducting_deposit_exceeding_remaining_balance_rejected(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $deposit = $this->createClientDeposit($client, 10000000, [
            'status' => 'CONFIRMED',
            'saldo_sisa' => 10000000,
        ]);

        $res = $this->postJson('/finance/deposits/deduct', [
            'client_deposit_id' => $deposit->id,
            'nominal' => 15000000,
            'keterangan' => 'Exceed deposit balance',
        ]);

        $this->assertTrue(
            $res->getStatusCode() === 422 || ($res->isRedirect() && session()->has('error')),
            'Deducting more than remaining deposit balance must be rejected.'
        );
        $this->assertEqualsWithDelta(10000000.0, (float) $deposit->fresh()->saldo_sisa, 0.01);
        $this->assertSame(0, ClientDepositUsage::where('client_deposit_id', $deposit->id)->count());
        $this->assertSame(0, JournalEntry::count());
    }

    /**
     * @testdox T2-R3.6-03: Deducting deposit exceeding invoice sisa_tagihan_idr rejected or capped cleanly
     */
    public function test_t2_r3_6_03_deducting_deposit_exceeding_invoice_sisa_tagihan_rejected_or_capped_cleanly(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $deposit = $this->createClientDeposit($client, 20000000, [
            'status' => 'CONFIRMED',
            'saldo_sisa' => 20000000,
        ]);
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-OVERDEDUCT-01',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 5000000,
            'subtotal_idr' => 5000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 5000000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 5000000,
            'status' => 'UNPAID',
        ]);

        $res = $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $deposit->id,
            'invoice_id' => $invoice->id,
            'nominal' => 8000000,
            'keterangan' => 'Attempt over-deduct beyond 5M sisa',
        ]);

        $invoice->refresh();
        $deposit->refresh();

        $this->assertGreaterThanOrEqual(0.0, (float) $invoice->sisa_tagihan_idr, 'Invoice sisa_tagihan_idr must never become negative.');
        $this->assertGreaterThanOrEqual(
            15000000.0,
            (float) $deposit->saldo_sisa,
            'Deposit must never lose more than invoice sisa_tagihan_idr (5M) — excess 3M deduction must be rejected or capped.'
        );
        $this->assertContains($res->getStatusCode(), [200, 302, 422]);
    }

    /**
     * @testdox T2-R3.6-04: Unbalanced manual journal entry (DR != CR) rejected without inserting rows
     */
    public function test_t2_r3_6_04_unbalanced_manual_journal_entry_rejected_without_inserting_rows(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $bcaCoa = ChartOfAccount::where('code', '1-1130')->firstOrFail();
        $revCoa = ChartOfAccount::where('code', '4-1100')->firstOrFail();

        $res = $this->post('/accounting/manual-entry', [
            'entry_date' => now()->toDateString(),
            'memo' => 'Unbalanced manual journal test',
            'lines' => [
                ['account_id' => $bcaCoa->id, 'debit' => 1000000, 'credit' => 0],
                ['account_id' => $revCoa->id, 'debit' => 0, 'credit' => 900000],
            ],
        ]);

        $this->assertTrue(
            $res->getStatusCode() === 422 || ($res->isRedirect() && session()->has('error')),
            'Unbalanced manual journal entry (DR != CR) must be rejected.'
        );
        $this->assertSame(0, JournalEntry::where('source_type', 'MANUAL')->count());
        $this->assertSame(0, JournalLine::count());
    }

    /**
     * @testdox T2-R3.6-05: Reverse entry creates exact negated balanced journal and blocks double reversal
     */
    public function test_t2_r3_6_05_reverse_entry_creates_negated_balanced_journal_and_blocks_double_reversal(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $bcaCoa = ChartOfAccount::where('code', '1-1130')->firstOrFail();
        $revCoa = ChartOfAccount::where('code', '4-1100')->firstOrFail();

        $original = AccountingService::createBalancedEntry(
            'MANUAL',
            (string) Str::uuid(),
            now()->toDateString(),
            'Original Entry For Reversal',
            [
                ['account_id' => $bcaCoa->id, 'debit' => 2500000, 'credit' => 0],
                ['account_id' => $revCoa->id, 'debit' => 0, 'credit' => 2500000],
            ],
            $finUser->id
        );

        $this->post("/accounting/reverse/{$original->id}")->assertStatus(302);

        $reversal = JournalEntry::where('source_type', 'REVERSAL')
            ->where('source_id', $original->id)
            ->first();
        $this->assertNotNull($reversal, 'Reversal journal entry must be created.');
        $this->assertJournalBalanced($reversal);

        $revBcaLine = JournalLine::where('entry_id', $reversal->id)->where('account_id', $bcaCoa->id)->firstOrFail();
        $revRevLine = JournalLine::where('entry_id', $reversal->id)->where('account_id', $revCoa->id)->firstOrFail();
        $this->assertEqualsWithDelta(0.0, (float) $revBcaLine->debit, 0.01);
        $this->assertEqualsWithDelta(2500000.0, (float) $revBcaLine->credit, 0.01);
        $this->assertEqualsWithDelta(2500000.0, (float) $revRevLine->debit, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $revRevLine->credit, 0.01);

        // Second reversal of same entry must be rejected
        $dupRes = $this->post("/accounting/reverse/{$original->id}");
        $this->assertTrue(
            $dupRes->getStatusCode() === 422 || ($dupRes->isRedirect() && session()->has('error')),
            'Double reversal of the same journal entry must be blocked.'
        );
        $this->assertSame(1, JournalEntry::where('source_type', 'REVERSAL')->where('source_id', $original->id)->count());
    }

    // =========================================================================
    // Feature 22 — R3.7: Period Reopen & Equity Fallback Fix
    // =========================================================================

    /**
     * @testdox T2-R3.7-01: Creating manual journal entry inside closed period is blocked (BR-12)
     */
    public function test_t2_r3_7_01_manual_journal_entry_in_closed_period_blocked_cleanly(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-FIN');
        $this->createAccountingPeriod('2026-10', true);

        $bcaCoa = ChartOfAccount::where('code', '1-1130')->firstOrFail();
        $revCoa = ChartOfAccount::where('code', '4-1100')->firstOrFail();

        $res = $this->post('/accounting/manual-entry', [
            'entry_date' => '2026-10-15',
            'memo' => 'Blocked manual entry in closed period',
            'lines' => [
                ['account_id' => $bcaCoa->id, 'debit' => 1000000, 'credit' => 0],
                ['account_id' => $revCoa->id, 'debit' => 0, 'credit' => 1000000],
            ],
        ]);

        $this->assertTrue(
            in_array($res->getStatusCode(), [403, 422], true) || ($res->isRedirect() && session()->has('error')),
            'BR-12: Manual journal entry inside closed period must be blocked cleanly.'
        );
        $this->assertSame(0, JournalEntry::where('source_type', 'MANUAL')->count());
    }

    /**
     * @testdox T2-R3.7-02: Reversing a journal entry whose date falls in a closed period is blocked
     */
    public function test_t2_r3_7_02_reversing_journal_entry_in_closed_period_blocked_cleanly(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $bcaCoa = ChartOfAccount::where('code', '1-1130')->firstOrFail();
        $revCoa = ChartOfAccount::where('code', '4-1100')->firstOrFail();

        $entry = AccountingService::createBalancedEntry(
            'MANUAL',
            (string) Str::uuid(),
            '2026-10-10',
            'Entry posted prior to period close',
            [
                ['account_id' => $bcaCoa->id, 'debit' => 3000000, 'credit' => 0],
                ['account_id' => $revCoa->id, 'debit' => 0, 'credit' => 3000000],
            ],
            $finUser->id
        );

        $this->createAccountingPeriod('2026-10', true);
        $this->travelTo(Carbon::create(2026, 10, 20, 10, 0, 0));

        $res = $this->post("/accounting/reverse/{$entry->id}");
        $this->assertTrue(
            in_array($res->getStatusCode(), [403, 422], true) || ($res->isRedirect() && session()->has('error')),
            'Reversing journal entry inside locked period must be blocked cleanly.'
        );
        $this->assertSame(0, JournalEntry::where('source_type', 'REVERSAL')->where('source_id', $entry->id)->count());
    }

    /**
     * @testdox T2-R3.7-03: Creating payment dated inside closed period blocked cleanly without partial DB corruption
     */
    public function test_t2_r3_7_03_invoice_payment_dated_in_closed_period_rejected_without_partial_corruption(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->createAccountingPeriod('2026-10', true);
        $client = $this->createEligibleClient();
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-LOCKED-PAY-01',
            'client_id' => $client->id,
            'tanggal' => '2026-10-05',
            'jatuh_tempo' => '2026-10-19',
            'jasa_ppjk_idr' => 10000000,
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 110000,
            'total_tagihan_idr' => 10110000,
            'sisa_tagihan_idr' => 10110000,
            'status' => 'UNPAID',
        ]);

        $this->actingAsRole('R-FIN');
        $res = $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => '2026-10-15',
            'payment_method' => 'BCA',
        ]);

        $this->assertTrue(
            in_array($res->getStatusCode(), [403, 422], true) || ($res->isRedirect() && session()->has('error')),
            'Payment dated inside closed period must be rejected cleanly (403/422 or redirect with error flash, never 500).'
        );
        $this->assertSame('UNPAID', $invoice->fresh()->status, 'Closed-period rejection must not leave invoice marked PAID.');
        $this->assertEqualsWithDelta(10110000.0, (float) $invoice->fresh()->sisa_tagihan_idr, 0.01);
        $this->assertSame(0, JournalEntry::where('source_type', 'INVOICE_PAYMENT')->where('source_id', $invoice->id)->count());
        $this->assertSame(0, CashBankTransaction::where('ref_type', 'CLIENT_INVOICE')->where('ref_id', $invoice->id)->count());
    }

    /**
     * @testdox T2-R3.7-04: Reopening an already-open period handled gracefully without 500 error
     */
    public function test_t2_r3_7_04_reopening_already_open_period_handled_gracefully_without_500(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-OWN');
        $openPeriod = $this->createAccountingPeriod('2026-11', false);

        $res = $this->post("/accounting/reopen-period/{$openPeriod->id}");
        $this->assertNotSame(500, $res->getStatusCode(), 'Reopening an already-open period must never cause HTTP 500.');
        $this->assertContains($res->getStatusCode(), [200, 302, 422]);
        $this->assertFalse((bool) $openPeriod->fresh()->is_closed);
    }

    /**
     * @testdox T2-R3.7-05: Unauthorized roles (R-DOC, R-AM) blocked (403) from close-period and reopen-period
     */
    public function test_t2_r3_7_05_unauthorized_roles_blocked_403_from_close_and_reopen_period(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $period = $this->createAccountingPeriod('2026-10', true);

        foreach (['R-DOC', 'R-AM'] as $roleCode) {
            $this->actingAsRole($roleCode);

            $this->post('/accounting/close-period', [
                'name' => '2026-11',
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
            ])->assertStatus(403);

            $this->post("/accounting/reopen-period/{$period->id}")->assertStatus(403);
        }

        // R-FIN can view/manage journals but cannot reopen a locked period (R-OWN / SuperAdmin only)
        $this->actingAsRole('R-FIN');
        $this->post("/accounting/reopen-period/{$period->id}")->assertStatus(403);
        $this->assertTrue((bool) $period->fresh()->is_closed);
    }

    // =========================================================================
    // Feature 23 — R3.8: Annual PPh 21 & Form 1721-A1 Fix (BR-08)
    // =========================================================================

    /**
     * @testdox T2-R3.8-01: Below-PTKP employee (TK/0 PTKP 54M) reconciles Dec over-withholding without crash
     */
    public function test_t2_r3_8_01_below_ptkp_employee_reconciles_december_over_withholding_without_crash(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-HR');

        // Gross = 2,000,000 base + 1,200,000 meal + 800,000 transport = 4,000,000/mo = 48,000,000/yr (< 54M TK/0 PTKP)
        $emp = Employee::create([
            'nik' => 'PATS-BVA-PTKP01',
            'full_name' => 'Pegawai Dibawah PTKP',
            'position' => 'Staff Junior',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 2000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        // Seed Jan-Nov payslips including a bonus month where Rp 50,000 PPh 21 TER was withheld
        for ($m = 1; $m <= 11; $m++) {
            $run = PayrollRun::create([
                'period' => sprintf('2026-%02d', $m),
                'status' => 'DISBURSED',
            ]);
            $slip = Payslip::create([
                'run_id' => $run->id,
                'employee_id' => $emp->id,
                'gross' => 4000000,
                'net' => $m === 1 ? 3950000 : 4000000,
                'deductions' => $m === 1 ? 50000 : 0,
            ]);
            PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Gaji Pokok Pegawai', 'kind' => 'ALLOWANCE', 'amount' => 2000000]);
            if ($m === 1) {
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Pajak Penghasilan PPh 21 (TER A 1.00%)', 'kind' => 'DEDUCTION', 'amount' => 50000]);
            }
        }

        $this->post('/hrm/payroll/generate', ['period' => '2026-12'])->assertStatus(302);

        $res = $this->get("/print/employees/{$emp->id}/form-1721-a1?year=2026");
        $res->assertStatus(200);

        $reconciliation = $res->viewData('reconciliation');
        $this->assertSame(12, $reconciliation['months_worked']);
        $this->assertEqualsWithDelta(0.0, (float) $reconciliation['pkp'], 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $reconciliation['pph21_annual_owed'], 0.01);
        $this->assertEqualsWithDelta(50000.0, (float) $reconciliation['pph21_already_withheld'], 0.01);
        $this->assertEqualsWithDelta(-50000.0, (float) $reconciliation['difference'], 0.01);
        $this->assertSame('OVERPAID', $reconciliation['status']);
    }

    /**
     * @testdox T2-R3.8-02: High earner (60M/mo > 500M PKP) triggers 30% Article 17 bracket + Rp 6M Biaya Jabatan cap
     */
    public function test_t2_r3_8_02_high_earner_caps_biaya_jabatan_at_6m_and_applies_30_percent_bracket(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-HR');

        $emp = Employee::create([
            'nik' => 'PATS-BVA-HIGH01',
            'full_name' => 'Direktur Eksekutif Tinggi',
            'position' => 'General Manager',
            'team' => 'FINANCE',
            'start_date' => '2024-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 60000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        for ($m = 1; $m <= 12; $m++) {
            $this->post('/hrm/payroll/generate', ['period' => sprintf('2026-%02d', $m)])->assertStatus(302);
        }

        $res = $this->get("/print/employees/{$emp->id}/form-1721-a1?year=2026");
        $res->assertStatus(200);

        $reconciliation = $res->viewData('reconciliation');
        $this->assertSame(12, $reconciliation['months_worked']);
        // Independently precomputed Article 17 / PMK 168/2023 values for base=60M, FINANCE (+1.2M meal +0.8M transport = 62M/mo -> 744M/yr):
        // Biaya Jabatan = min(5% * 744M = 37.2M, 6,000,000) = 6,000,000
        // BPJS JHT (2% * 60M * 12) = 14,400,000; BPJS JP (1% * min(60M, 11,086,300) * 12) = 1,330,356
        // Neto = 744,000,000 - 6,000,000 - 14,400,000 - 1,330,356 = 722,269,644
        // PKP = floor((722,269,644 - 54,000,000 TK/0) / 1000) * 1000 = 668,269,000
        // Article 17 Tax: 60M*5% (3,000,000) + 190M*15% (28,500,000) + 250M*25% (62,500,000) + 168,269,000*30% (50,480,700) = 144,480,700
        $this->assertEqualsWithDelta(6000000.0, (float) $reconciliation['biaya_jabatan'], 0.01);
        $this->assertEqualsWithDelta(668269000.0, (float) $reconciliation['pkp'], 0.01);
        $this->assertEqualsWithDelta(144480700.0, (float) $reconciliation['pph21_annual_owed'], 0.01);
    }

    /**
     * @testdox T2-R3.8-03: Form 1721-A1 for employee with zero payslips in target year fails gracefully
     */
    public function test_t2_r3_8_03_form_1721_a1_with_zero_payslips_in_target_year_fails_gracefully(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-HR');

        $emp = Employee::create([
            'nik' => 'PATS-BVA-EMPTY2020',
            'full_name' => 'Pegawai Tanpa Slip 2020',
            'position' => 'Staff',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 8000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        $res = $this->get("/print/employees/{$emp->id}/form-1721-a1?year=2020");
        $this->assertNotSame(500, $res->getStatusCode(), 'Form 1721-A1 with 0 payslips must never crash with HTTP 500.');
        $this->assertContains($res->getStatusCode(), [200, 404, 422]);

        if ($res->getStatusCode() === 200) {
            $reconciliation = $res->viewData('reconciliation');
            $this->assertSame(0, $reconciliation['months_worked']);
            $this->assertEqualsWithDelta(0.0, (float) $reconciliation['total_gross'], 0.01);
            $this->assertEqualsWithDelta(0.0, (float) $reconciliation['pph21_annual_owed'], 0.01);
        }
    }

    /**
     * @testdox T2-R3.8-04: Duplicate payroll generation for same period prevented or handled idempotently
     */
    public function test_t2_r3_8_04_duplicate_payroll_generation_for_same_period_prevented_or_idempotent(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-HR');

        Employee::create([
            'nik' => 'PATS-BVA-DUPRUN01',
            'full_name' => 'Pegawai Uji Duplikat Run',
            'position' => 'Staff',
            'team' => 'FINANCE',
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 9000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        $this->post('/hrm/payroll/generate', ['period' => '2026-06'])->assertStatus(302);
        $this->assertSame(1, PayrollRun::where('period', '2026-06')->count());

        $dupRes = $this->post('/hrm/payroll/generate', ['period' => '2026-06']);
        $this->assertNotSame(500, $dupRes->getStatusCode(), 'Duplicate payroll generate for same period must not crash with DB UNIQUE 500 error.');
        $this->assertContains($dupRes->getStatusCode(), [200, 302, 422]);
        $this->assertSame(1, PayrollRun::where('period', '2026-06')->count());
        $this->assertSame(1, Payslip::count());
    }

    /**
     * @testdox T2-R3.8-05: Non-HR employee (R-DOC) blocked (403) from printing another employee's Form 1721-A1
     */
    public function test_t2_r3_8_05_non_hr_employee_blocked_403_from_printing_other_employee_form_1721_a1(): void
    {
        $this->seedRolesAndPermissions(true);

        $otherUser = $this->createUserWithRole('R-FIN');
        $otherEmp = $this->createEmployeeForUser($otherUser, ['base_salary' => 12000000]);

        $docUser = $this->actingAsRole('R-DOC');
        $this->createEmployeeForUser($docUser, ['base_salary' => 7000000]);

        $this->get("/print/employees/{$otherEmp->id}/form-1721-a1?year=2026")
            ->assertStatus(403);
    }
}
