<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaDocument;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientInvoice;
use App\Models\DoDocument;
use App\Models\DoExtension;
use App\Models\DoPaymentRequest;
use App\Models\ExpenseRequest;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\ShippingVendor;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\VendorBill;
use App\Services\Accounting\AccountingService;
use App\Services\Accounting\EnterpriseFinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FullSystemEndToEndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $docStaff;
    protected User $opsStaff;
    protected User $financeStaff;
    protected User $financeApprover;
    protected User $owner;
    protected Client $client;
    protected ShippingVendor $vendor;
    protected CashBankAccount $bcaAccount;
    protected CashBankAccount $mandiriAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        Storage::fake('public');
        Storage::fake('private');
        Mail::fake();

        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
        ]);

        // Pastikan permission inti tersedia
        $allPerms = [
            'document.view', 'document.create', 'document.edit', 'document.edit_after_ceisa',
            'document.verify', 'document.submit', 'document.manage', 'document.rollback',
            'do.view', 'do.process', 'do.release', 'do.manage',
            'traffic.view', 'traffic.process', 'traffic.gateout', 'traffic.manage',
            'ceisa.submit', 'ceisa.view',
            'finance.view', 'finance.manage', 'finance.invoice', 'finance.bill',
            'finance.ap_approve', 'finance.pay', 'finance.reconcile',
            'accounting.view', 'accounting.manage', 'setting.view', 'setting.manage',
        ];
        foreach ($allPerms as $code) {
            Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => explode('.', $code)[0]]);
        }

        $this->superAdmin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();

        $this->docStaff = $this->createUserWithRole('R-E2E-DOC', 'Doc E2E Staff', [
            'document.view', 'document.create', 'document.edit', 'document.verify', 'document.submit', 'ceisa.submit', 'ceisa.view',
        ]);
        $this->opsStaff = $this->createUserWithRole('R-E2E-OPS', 'DO & Traffic E2E Staff', [
            'do.view', 'do.process', 'do.release', 'traffic.view', 'traffic.process', 'traffic.gateout',
        ]);
        $this->financeStaff = $this->createUserWithRole('R-E2E-FIN-STAFF', 'Finance E2E Staff', [
            'finance.view', 'finance.manage', 'finance.invoice', 'finance.bill', 'finance.pay', 'accounting.view',
        ]);
        $this->financeApprover = $this->createUserWithRole('R-E2E-FIN-APP', 'Finance E2E Approver', [
            'finance.view', 'finance.manage', 'finance.ap_approve', 'finance.pay', 'accounting.view', 'accounting.manage',
        ]);
        $this->owner = $this->createUserWithRole('R-OWN', 'Owner E2E', $allPerms);

        $this->client = Client::create([
            'code' => 'CL-E2E-001',
            'name' => 'PT Nusantara Ekspor Impor Tbk',
            'npwp' => '012345678901000',
            'nib' => '9120001234567',
            'email' => 'ap@nusantara-ei.co.id',
            'phone' => '021-5550101',
            'address' => 'Kawasan Industri Jababeka Blok A-1, Bekasi',
            'surat_kuasa_expired_at' => now()->addDays(120),
            'is_active' => true,
        ]);

        $this->vendor = ShippingVendor::create([
            'code' => 'VND-E2E-01',
            'name' => 'MSC Shipping Line Indonesia',
            'vendor_type' => 'SHIPPING_LINE',
            'email' => 'do@msc-test.local',
            'pic_email' => 'do@msc-test.local',
            'phone' => '021-3330202',
            'is_active' => true,
        ]);

        $coaBca = ChartOfAccount::where('code', '1-1130')->first();
        $coaMandiri = ChartOfAccount::where('code', '1-1120')->first();

        $this->bcaAccount = CashBankAccount::where('bank', 'like', '%BCA%')->first()
            ?? CashBankAccount::create([
                'name' => 'Bank BCA Operasional',
                'bank' => 'BCA',
                'account_no' => '8880011223',
                'coa_account_id' => $coaBca?->id,
                'is_active' => true,
            ]);

        $this->mandiriAccount = CashBankAccount::where('bank', 'like', '%Mandiri%')->first()
            ?? CashBankAccount::create([
                'name' => 'Bank Mandiri Pabean',
                'bank' => 'Mandiri',
                'account_no' => '9990011223',
                'coa_account_id' => $coaMandiri?->id,
                'is_active' => true,
            ]);

        if (!$this->bcaAccount->coa_account_id && $coaBca) {
            $this->bcaAccount->update(['coa_account_id' => $coaBca->id]);
        }
        if (!$this->mandiriAccount->coa_account_id && $coaMandiri) {
            $this->mandiriAccount->update(['coa_account_id' => $coaMandiri->id]);
        }

        // Pastikan saldo kas awal memadai + tercatat seimbang di GL (Opening Balance 500jt per rekening)
        $this->seedBalancedOpeningCash($this->bcaAccount, 500000000.0);
        $this->seedBalancedOpeningCash($this->mandiriAccount, 500000000.0);
        app(\App\Services\Email\EmailAccountService::class)->ensureDefaultAccounts();
    }

    protected function createUserWithRole(string $roleCode, string $name, array $permCodes): User
    {
        $role = Role::firstOrCreate(['code' => $roleCode], ['name' => $name]);
        $permIds = Permission::whereIn('code', $permCodes)->pluck('id')->all();
        $role->permissions()->syncWithoutDetaching($permIds);
        $user = User::factory()->create(['name' => $name, 'is_active' => true]);
        $user->roles()->sync([$role->id]);
        return $user;
    }

    protected function seedBalancedOpeningCash(CashBankAccount $account, float $amount): void
    {
        $trx = CashBankTransaction::create([
            'account_id' => $account->id,
            'trx_date' => now()->startOfYear()->toDateString(),
            'amount' => $amount,
            'description' => "Modal Awal Pembukaan {$account->name}",
            'reconciled' => true,
            'ref_type' => 'OPENING_BALANCE',
        ]);
        app(AccountingService::class)->recordCashBankManualMutation(
            $account,
            $trx,
            'OPENING_BALANCE',
            $this->superAdmin->id
        );
    }

    protected function assertRedirectSuccess(\Illuminate\Testing\TestResponse $res, string $step): void
    {
        $res->assertRedirect();
        $err = session('error') ?: session('warning') ?: session('info');
        $errors = session('errors') ? json_encode(session('errors')->toArray()) : '';
        $this->assertTrue(
            session()->has('success'),
            "Step [{$step}] tidak memiliki flash [success]. error/warning/info=[" . (string) $err . "] validation={$errors}"
        );
    }

    protected function assertAllJournalEntriesAreBalanced(): void
    {
        $entries = JournalEntry::with('lines')->get();
        $this->assertGreaterThan(0, $entries->count(), 'Harus ada minimal 1 jurnal akuntansi tercatat.');
        foreach ($entries as $entry) {
            $debit = round((float) $entry->lines->sum('debit'), 2);
            $credit = round((float) $entry->lines->sum('credit'), 2);
            $this->assertEqualsWithDelta(
                $debit,
                $credit,
                0.05,
                "Jurnal [{$entry->source_type}:{$entry->source_id}] tidak seimbang (Debit={$debit}, Kredit={$credit})."
            );
        }
    }

    protected function getCoaNetBalance(string $coaCode): float
    {
        $coa = ChartOfAccount::where('code', $coaCode)->first();
        if (!$coa) {
            return 0.0;
        }
        $row = JournalLine::where('account_id', $coa->id)
            ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(credit),0) as c')
            ->first();
        $d = (float) ($row->d ?? 0);
        $c = (float) ($row->c ?? 0);
        return in_array($coa->type, ['LIABILITY', 'EQUITY', 'REVENUE'], true) ? ($c - $d) : ($d - $c);
    }

    /**
     * SKENARIO 1 (HAPPY PATH + FULL RECONCILIATION):
     * Open Project PIB (BC 2.0) -> Verifikasi Docs -> Submit CEISA -> Review Approval ->
     * Client Deposit & MPN G3 -> DO Lifecycle (Request, Finance Pay, Release) ->
     * Traffic Lifecycle (SPPB, Ops Cost, Expense, Gate Out, POD) ->
     * AP Vendor Bill (Approve > 10jt, Partial + Final Pay) ->
     * AR Client Invoice (Jasa + Trucking + Pelayaran + Rembes + PPN, Partial + Full Pay) ->
     * Project Closed + Full Finance & Accounting Reconciliation.
     */
    public function test_e2e_pib_bc20_full_lifecycle_with_full_financial_and_accounting_reconciliation(): void
    {
        $this->withoutExceptionHandling();

        // 1. OPEN PROJECT PIB & UPLOAD BERKAS
        $storeRes = $this->actingAs($this->superAdmin)->post(route('core.document.store'), [
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'MSCE2E2026001',
            'vessel_name' => 'MSC ANNA',
            'voyage_number' => 'V.2612E',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDTPP',
            'total_kontainer' => 1,
            'nomor_kontainer' => 'MSCU9988776',
            'total_kemasan' => 120,
            'jenis_kemasan' => 'CTN',
            'total_bruto' => 6200,
            'total_netto' => 6000,
            'total_cif' => 25000,
            'currency' => 'USD',
            'ndbm_kurs' => 16000,
            'bl_file' => UploadedFile::fake()->create('bl_e2e.pdf', 120, 'application/pdf'),
            'invoice_file' => UploadedFile::fake()->create('inv_e2e.pdf', 120, 'application/pdf'),
            'packing_list_file' => UploadedFile::fake()->create('pl_e2e.pdf', 120, 'application/pdf'),
        ]);
        $storeRes->assertRedirect();

        $shipment = Shipment::where('nomor_bl_awb', 'MSCE2E2026001')->firstOrFail();
        $this->assertSame('IMPORT', $shipment->type);

        // Verifikasi semua dokumen wajib
        $this->assertRedirectSuccess($this->actingAs($this->superAdmin)->post(route('core.document.verify-all', $shipment->id)), 'verify-all');
        $shipment->refresh();

        // Tambah item barang
        $this->actingAs($this->superAdmin)->post(route('core.document.items.store', $shipment->id), [
            'uraian_barang' => 'INDUSTRIAL VALVE STAINLESS STEEL',
            'kode_hs' => '8481.80.99',
            'jumlah_kemasan' => 120,
            'jenis_kemasan' => 'CTN',
            'berat_bruto' => 6200,
            'berat_netto' => 6000,
            'nilai_fob' => 25000,
            'tarif_bm_persen' => 5.0,
            'tarif_ppn_persen' => 11.0,
            'tarif_pph_persen' => 2.5,
        ])->assertRedirect();
        $this->assertGreaterThanOrEqual(1, $shipment->items()->count());

        // 2. GENERATE PIB (BC 2.0) + SUBMIT CEISA + REVIEW APPROVAL
        $this->assertRedirectSuccess(
            $this->actingAs($this->superAdmin)->post(route('core.document.submit-ceisa', $shipment->id)),
            'submit-ceisa'
        );
        $shipment->refresh();
        $this->assertNotNull($shipment->ceisaDocument);
        $this->assertSame('20', $shipment->ceisaDocument->jenis_dokumen);
        $this->assertSame('BILLING_ISSUED', $shipment->status_tahap);

        // Approve Draft Document Review agar tidak terblokir Finance Gate (BR-05 / DocReview)
        $this->actingAs($this->superAdmin)
            ->post(route('core.document.review.approve', $shipment->id))
            ->assertRedirect();
        $this->assertSame('APPROVED', $shipment->fresh()->doc_review_status);

        // 3. CLIENT DEPOSIT (ESCROW) + BAYAR BILLING MPN G3
        $enterpriseSvc = app(EnterpriseFinanceService::class);
        $apBaseline = $enterpriseSvc->getApAgingSchedule(now())['buckets']['total'];
        $arBaseline = $enterpriseSvc->getArAgingSchedule(now())['buckets']['total'];
        $finArBaseline = (float) $this->actingAs($this->financeStaff)->get(route('finance.index'))->assertOk()->viewData('totalAr');
        $pnlBaselineView = $this->actingAs($this->financeStaff)->get(route('finance.pnl'))->assertOk();
        $pnlRevBaseline = (float) $pnlBaselineView->viewData('totalRevenue');
        $pnlCostBaseline = (float) $pnlBaselineView->viewData('totalCost');
        $coa1200Before = $this->getCoaNetBalance('1-1200');
        $coa2110Before = $this->getCoaNetBalance('2-1110');
        $coa1130Before = $this->getCoaNetBalance('1-1130');
        $coa1120Before = $this->getCoaNetBalance('1-1120');
        $bcaCashBefore = (float) $this->bcaAccount->transactions()->sum('amount');
        $mandiriCashBefore = (float) $this->mandiriAccount->transactions()->sum('amount');

        $billingAmount = max(6500000.0, (float) ($shipment->ceisaDocument->total_billing ?? 0));
        $shipment->ceisaDocument->update([
            'total_billing' => $billingAmount,
            'status_billing' => 'UNPAID',
            'status' => 'BILLING_ISSUED',
        ]);

        $this->assertRedirectSuccess($this->actingAs($this->financeStaff)->post(route('finance.deposits.store'), [
            'client_id' => $this->client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 200000000,
            'metode_pembayaran' => 'TRANSFER_BANK',
            'cash_bank_account_id' => $this->mandiriAccount->id,
            'status' => 'CONFIRMED',
            'catatan' => 'Deposit Escrow MPN G3 Klien E2E',
        ]), 'deposits.store');

        $deposit = ClientDeposit::where('client_id', $this->client->id)->latest()->firstOrFail();
        $deposit->update(['status' => 'FUNDS_CLEARED']);

        $this->assertRedirectSuccess($this->actingAs($this->financeStaff)->post(route('finance.customs-billing.pay', $shipment->id), [
            'account_id' => $this->mandiriAccount->id,
            'paid_date' => now()->toDateString(),
            'amount' => $billingAmount,
        ]), 'customs-billing.pay');

        $this->assertDatabaseHas('journal_entries', [
            'source_type' => 'CUSTOMS_BILLING',
            'source_id' => $shipment->id,
        ]);
        $this->assertSame('BILLING_PAID', $shipment->fresh()->status_tahap);

        // 4. DO FLOW (EMAIL, ETA, UPLOAD DOKUMEN, PENGAJUAN DO KE FINANCE -> PAID, RELEASE DO)
        $this->assertRedirectSuccess($this->actingAs($this->superAdmin)->post(route('core.do.send-email', $shipment->id), [
            'recipient_email' => 'do@msc-test.local',
            'email_subject' => 'Permohonan Invoice & Rilis DO MSCE2E2026001',
            'email_body' => 'Mohon terbitkan tagihan DO untuk B/L MSCE2E2026001.',
        ]), 'do.send-email');

        $this->actingAs($this->superAdmin)->post(route('core.do.eta.update', $shipment->id), [
            'eta_date' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $this->actingAs($this->superAdmin)->post(route('core.do.documents.store', $shipment->id), [
            'doc_category' => 'INVOICE_DO',
            'title' => 'Invoice DO MSC E2E',
            'file' => UploadedFile::fake()->create('inv_do_msc.pdf', 80, 'application/pdf'),
        ])->assertRedirect();

        // Staff DO mengajukan pembayaran DO Rp 3.500.000 (actor berbeda dari Finance pembayar -> SoD)
        $this->assertRedirectSuccess($this->actingAs($this->opsStaff)->post(route('core.do.payment-request.store', $shipment->id), [
            'payment_option' => DoPaymentRequest::OPTION_FINANCE_PAY,
            'amount_idr' => 3500000,
            'vendor_name' => 'MSC Shipping Line Indonesia',
            'bank_account_info' => 'Bank Mandiri 1230009988',
            'notes' => 'Tebus DO Kontainer 1x40ft',
        ]), 'do.payment-request.store');

        $doPayReq = DoPaymentRequest::where('shipment_id', $shipment->id)->latest()->firstOrFail();

        // Finance mencairkan pembayaran DO (SoD: actor berbeda dari creator) + wajib upload bukti bayar
        $this->assertRedirectSuccess($this->actingAs($this->financeStaff)->post(route('finance.do-payments.pay', $doPayReq->id), [
            'account_id' => $this->bcaAccount->id,
            'paid_date' => now()->toDateString(),
            'proof_file' => UploadedFile::fake()->create('bukti_bayar_do.pdf', 80, 'application/pdf'),
        ]), 'finance.do-payments.pay');

        $this->assertSame('PAID', $doPayReq->fresh()->status);
        $this->assertDatabaseHas('journal_entries', ['source_type' => 'DO_PAYMENT', 'source_id' => $doPayReq->id]);

        // Rilis DO + Upload Valid DO
        $this->actingAs($this->superAdmin)->post(route('core.do.documents.store', $shipment->id), [
            'doc_category' => 'VALID_DO',
            'title' => 'Valid DO Resmi MSC',
            'do_expired_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
            'file' => UploadedFile::fake()->create('valid_do_msc.pdf', 80, 'application/pdf'),
        ])->assertRedirect();

        $this->actingAs($this->superAdmin)->post(route('core.do.release-do', $shipment->id), [
            'do_number' => 'DO-MSC-2026-991',
            'do_expired_at' => now()->addDays(5)->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertTrue($shipment->fresh()->do_is_released);

        // 5. TRAFFIC FLOW (SPPB, TRACKING, BIAYA OPS, EXPENSE REQUEST -> APPROVED -> PAID, GATE OUT, POD)
        $this->actingAs($this->superAdmin)->post(route('core.traffic.customs-status', $shipment->id), [
            'channel' => 'HIJAU',
            'notes' => 'SPPB terbit otomatis',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($this->superAdmin)->post(route('core.traffic.tracking.update', $shipment->id), [
            'eta_port_at' => now()->toDateString(),
            'sppb_at' => now()->toDateString(),
            'shipping_line' => 'MSC',
        ])->assertRedirect();

        // Pengajuan Expense Operasional Lapangan Rp 1.250.000 oleh tim Traffic/Ops
        $this->actingAs($this->opsStaff)->post(route('core.traffic.expense-request.store', $shipment->id), [
            'category' => 'OB / Lift Off Pelabuhan',
            'amount_idr' => 1250000,
            'payee_name' => 'Koordinator Lapangan Priok',
            'description' => 'Biaya buruh & fork-lift pemeriksaan TPS',
        ])->assertRedirect()->assertSessionHas('success');

        $expReq = ExpenseRequest::where('shipment_id', $shipment->id)->latest()->firstOrFail();

        // Finance Approve -> Finance Pay Expense
        $this->actingAs($this->financeStaff)->post(route('finance.expenses.approve', $expReq->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->financeStaff)->post(route('finance.expenses.pay', $expReq->id), [
            'account_id' => $this->bcaAccount->id,
            'paid_date' => now()->toDateString(),
            'proof_file' => UploadedFile::fake()->create('bukti_bayar_traffic.pdf', 80, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('PAID', $expReq->fresh()->status);
        $this->assertDatabaseHas('journal_entries', ['source_type' => 'EXPENSE_PAYMENT', 'source_id' => $expReq->id]);

        // Gate Out & POD
        $this->actingAs($this->superAdmin)->post(route('core.traffic.gate-out', $shipment->id), [
            'trucking_vendor_name' => 'PT Logistik Darat Utama',
            'destination_address' => 'Gudang Jababeka Blok A-1 Bekasi',
            'truck_plate_number' => 'B 9123 E2E',
            'driver_name' => 'Ahmad Supriadi',
            'driver_phone' => '0812-1111-2222',
            'surat_jalan_number' => 'SJ/E2E/2026/001',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($this->superAdmin)->post(route('core.traffic.deliver-pod', $shipment->id), [
            'receiver_name' => 'Kepala Gudang Nusantara',
            'pod_file' => UploadedFile::fake()->create('pod_e2e.jpg', 100, 'image/jpeg'),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('INVOICED_P19', $shipment->fresh()->status_tahap);

        // 6. FINANCE AP: VENDOR BILL > Rp 10JT (APPROVAL R-OWN + PARTIAL & PELUNASAN AP)
        $this->actingAs($this->financeStaff)->post(route('finance.bills.store'), [
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-TRK-E2E-001',
            'amount' => 12000000,
            'due_date' => now()->addDays(14)->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');

        $vendorBill = VendorBill::where('ref_no', 'VB-TRK-E2E-001')->firstOrFail();
        $this->assertSame('PENDING', $vendorBill->status);

        $this->actingAs($this->owner)->post(route('finance.bills.approve', $vendorBill->id), [
            'reason' => 'Approved trucking fee E2E',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('APPROVED', $vendorBill->fresh()->status);
        $this->assertDatabaseHas('journal_entries', ['source_type' => 'VENDOR_BILL', 'source_id' => $vendorBill->id]);

        // Cicilan AP 1 (Rp 5.000.000) -> PARTIAL
        $this->actingAs($this->financeStaff)->post(route('finance.bills.pay', $vendorBill->id), [
            'account_id' => $this->bcaAccount->id,
            'paid_at' => now()->toDateString(),
            'amount' => 5000000,
            'payment_ref' => 'TRF-AP-PART1',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('PARTIAL', $vendorBill->fresh()->status);
        $this->assertEqualsWithDelta(7000000.0, (float) $vendorBill->fresh()->remaining_amount, 0.01);

        // Pelunasan AP 2 (Rp 7.000.000) -> PAID
        $this->actingAs($this->financeStaff)->post(route('finance.bills.pay', $vendorBill->id), [
            'account_id' => $this->bcaAccount->id,
            'paid_at' => now()->toDateString(),
            'amount' => 7000000,
            'payment_ref' => 'TRF-AP-FINAL',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('PAID', $vendorBill->fresh()->status);
        $this->assertEqualsWithDelta(0.0, (float) $vendorBill->fresh()->remaining_amount, 0.01);
        $this->assertEquals(2, JournalEntry::where('source_type', 'BILL_PAYMENT')->count());

        // 7. FINANCE AR: CREATE INVOICE + DP PARTIAL PAYMENT + REKONSILIASI SEMENTARA + PELUNASAN
        // Note: Auto-draft P19 invoice dibuat oleh deliverPod(); kita uji alur pembuatan invoice lengkap via store()
        $existingP19 = ClientInvoice::where('shipment_id', $shipment->id)->first();
        if ($existingP19) {
            // Void P19 draft kosong/awal agar kita uji invoice full terstruktur secara bersih
            $this->actingAs($this->financeStaff)->post(route('finance.invoices.void', $existingP19->id), [
                'reason' => 'Diganti invoice gabungan rinci E2E',
            ])->assertRedirect();
        }

        $this->actingAs($this->financeStaff)->post(route('finance.invoices.store'), [
            'client_id' => $this->client->id,
            'shipment_id' => $shipment->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'biaya_trucking_idr' => 15000000,
            'biaya_pelayaran_idr' => 5000000,
            'talangan_pabean_idr' => $billingAmount,
            'hpp_idr' => 16750000,
            'pph_type' => 'PPH_23',
        ])->assertRedirect();

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)
            ->where('status', '!=', 'VOID')
            ->latest('created_at')
            ->firstOrFail();

        $dppJasa = 10000000.0 + 15000000.0 + 5000000.0; // 30.000.000
        $expectedPpn = round($dppJasa * 0.011, 2); // 330.000
        $expectedTotal = $dppJasa + $billingAmount + $expectedPpn;
        $this->assertEqualsWithDelta($expectedTotal, (float) $invoice->total_tagihan_idr, 0.01);

        // Partial payment (DP Rp 15.000.000)
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.partial-pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'amount' => 15000000,
            'account_id' => $this->bcaAccount->id,
            'notes' => 'DP 1 Klien E2E',
        ])->assertRedirect()->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('PARTIALLY_PAID', $invoice->status);
        $this->assertEqualsWithDelta($expectedTotal - 15000000.0, (float) $invoice->sisa_tagihan_idr, 0.01);

        // Rekonsiliasi sementara sebelum lunas: Finance Dashboard totalAr & AR Aging delta harus == sisa_tagihan_idr == delta GL 1-1200!
        $finDash = $this->actingAs($this->financeStaff)->get(route('finance.index'))->assertOk();
        $this->assertEqualsWithDelta((float) $invoice->sisa_tagihan_idr, (float) $finDash->viewData('totalAr') - $finArBaseline, 0.05);
        $arAgingMid = app(EnterpriseFinanceService::class)->getArAgingSchedule(now());
        $this->assertEqualsWithDelta((float) $invoice->sisa_tagihan_idr, $arAgingMid['buckets']['total'] - $arBaseline, 0.05);
        $this->assertEqualsWithDelta((float) $invoice->sisa_tagihan_idr, $this->getCoaNetBalance('1-1200') - $coa1200Before, 0.05);

        // Pelunasan akhir via markAsPaid
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'account_id' => $this->bcaAccount->id,
            'notes' => 'Pelunasan Sisa E2E',
        ])->assertRedirect()->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('PAID', $invoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta($expectedTotal, (float) $invoice->paid_amount_idr, 0.01);
        $this->assertNotNull($shipment->fresh()->closed_at);

        // 8. FULL RECONCILIATION: JOURNAL, TRIAL BALANCE, BALANCE SHEET, CASH/BANK, AR/AP, JOB COSTING & PNL
        $this->assertAllJournalEntriesAreBalanced();

        $tb = $enterpriseSvc->getTrialBalance(now()->startOfYear(), now()->endOfDay());
        $this->assertTrue($tb['is_balanced'], 'Trial Balance wajib seimbang!');
        $this->assertEqualsWithDelta($tb['totals']['ending_debit'], $tb['totals']['ending_credit'], 0.05);

        $arAgingEnd = $enterpriseSvc->getArAgingSchedule(now());
        $apAgingEnd = $enterpriseSvc->getApAgingSchedule(now());
        $this->assertEqualsWithDelta($arBaseline, $arAgingEnd['buckets']['total'], 0.05);
        $this->assertEqualsWithDelta($apBaseline, $apAgingEnd['buckets']['total'], 0.05);
        $this->assertEqualsWithDelta($coa1200Before, $this->getCoaNetBalance('1-1200'), 0.05, 'Delta Piutang Usaha (1-1200) wajib kembali 0 setelah pelunasan');
        $this->assertEqualsWithDelta($coa2110Before, $this->getCoaNetBalance('2-1110'), 0.05, 'Delta Hutang Trucking (2-1110) wajib kembali 0 setelah pelunasan');

        // Reconcile perubahan GL Bank (1-1130 BCA + 1-1120 Mandiri) vs perubahan mutasi CashBankTransaction
        $bcaCashDelta = (float) $this->bcaAccount->transactions()->sum('amount') - $bcaCashBefore;
        $mandiriCashDelta = (float) $this->mandiriAccount->transactions()->sum('amount') - $mandiriCashBefore;
        $this->assertEqualsWithDelta($bcaCashDelta, $this->getCoaNetBalance('1-1130') - $coa1130Before, 0.05, 'Delta GL Bank BCA wajib sama persis dengan delta mutasi CashBankTransaction BCA');
        $this->assertEqualsWithDelta($mandiriCashDelta, $this->getCoaNetBalance('1-1120') - $coa1120Before, 0.05, 'Delta GL Bank Mandiri wajib sama persis dengan delta mutasi CashBankTransaction Mandiri');

        // Accounting Dashboard Balance Sheet & Job Costing
        $accDash = $this->actingAs($this->financeApprover)->get(route('accounting.index'))->assertOk();
        $this->assertTrue((bool) $accDash->viewData('isBalanceSheetBalanced'), 'Neraca (Assets = Liabilities + Equity) wajib seimbang!');

        $jobRow = collect($accDash->viewData('shipments'))->firstWhere('id', $shipment->id);
        $this->assertNotNull($jobRow);
        $this->assertEqualsWithDelta(30000000.0, (float) $jobRow['revenue'], 0.05);
        // Cost langsung = VendorBill (12jt) + DoPayment (3.5jt) + ExpensePaid (1.25jt) = 16.750.000
        $this->assertEqualsWithDelta(16750000.0, (float) $jobRow['cost'], 0.05);

        // Finance P&L Report delta
        $pnlView = $this->actingAs($this->financeStaff)->get(route('finance.pnl'))->assertOk();
        $this->assertEqualsWithDelta($expectedTotal, (float) $pnlView->viewData('totalRevenue') - $pnlRevBaseline, 0.05);
        $this->assertEqualsWithDelta(16750000.0, (float) $pnlView->viewData('totalCost') - $pnlCostBaseline, 0.05);
    }

    /**
     * SKENARIO 2: PEB (BC 3.0), REOPEN/ROLLBACK, REVISI INVOICE, CREDIT/DEBIT NOTE, JURNAL MANUAL, REVERSAL, & CLOSING PERIOD
     */
    public function test_e2e_peb_bc30_lifecycle_reopen_revisions_credit_debit_notes_and_period_closing(): void
    {
        // 1. Buat PEB BC 3.0 lengkap
        $this->actingAs($this->superAdmin)->post(route('bc30.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 40000,
            'freight' => 1500,
            'asuransi' => 200,
            'bruto' => 12000,
            'netto' => 11500,
            'buyer_nama' => 'HAMBURG IMPORT GMBH',
            'buyer_negara' => 'DE',
            'buyer_alamat' => 'Hafenstrasse 50, Hamburg',
            'invoice_no' => 'INV-PEB-E2E-01',
            'invoice_date' => now()->toDateString(),
            'nama_sarana_pengangkut' => 'MV NORDIC STAR',
            'nomor_voyage' => 'V.901W',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'DEHAM',
            'pic_pembuat' => 'Siti Aminah',
            'telepon_pembuat' => '081355667788',
            'lokasi_siap_periksa' => 'Gudang Cakung Cilincing',
            'tanggal_periksa' => now()->addDay()->toDateString(),
            'bank_kode' => 'BBCA',
            'bank_nama' => 'PT BANK CENTRAL ASIA TBK',
            'barang' => [[
                'hs_code' => '15111000',
                'uraian' => 'CRUDE PALM OIL EXPORT',
                'jumlah_kemasan' => 40,
                'jenis_kemasan' => 'DR',
                'fob' => 40000,
                'netto' => 11500,
                'tarif_bk' => 5,
                'nilai_dana_sawit' => 1500000,
            ]],
        ])->assertRedirect();

        $bc30 = CeisaDocument::where('jenis_dokumen', '30')
            ->where('nama_mitra_luar_negeri', 'HAMBURG IMPORT GMBH')
            ->latest('created_at')
            ->firstOrFail();

        $shipment = $bc30->shipment;
        $this->assertNotNull($shipment);
        $shipment->update(['client_id' => $this->client->id, 'doc_review_status' => 'APPROVED']);

        // 2. Uji Rollback & Reopen stage project (termasuk tanpa alasan/nullable agar bebas error 500)
        $shipment->update(['status_tahap' => 'TRAFFIC_SPPB']);
        $this->actingAs($this->superAdmin)->post(route('core.document.rollback-stage', $shipment->id), [
            'target_stage' => 'DO_PROCESSING',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('DO_PROCESSING', $shipment->fresh()->status_tahap);

        $shipment->update(['status_tahap' => 'TRAFFIC_SPPB']);
        $this->actingAs($this->superAdmin)->post(route('core.document.rollback-stage', $shipment->id), [
            'target_stage' => 'DO_PROCESSING',
            'alasan' => 'Perlu perbaikan data stuffing ekspor',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('DO_PROCESSING', $shipment->fresh()->status_tahap);

        // Traffic Gate Out & POD Ekspor
        $this->actingAs($this->superAdmin)->post(route('core.traffic.gate-out', $shipment->id), [
            'truck_plate_number' => 'B 8899 E2E',
            'driver_name' => 'Rudi Hartono',
            'driver_phone' => '0815-7777-8888',
            'surat_jalan_number' => 'SJ/PEB/2026/002',
        ])->assertRedirect();

        // 3. Invoice Item CRUD sebelum bayar -> verifikasi GL ikut ter-resync tanpa duplikasi
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.store'), [
            'client_id' => $this->client->id,
            'shipment_id' => $shipment->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'items' => [[
                'description' => 'Jasa Pengurusan Ekspor PEB',
                'line_kind' => 'JASA',
                'cost_bucket' => 'JASA_PPJK',
                'qty' => 1,
                'unit_price_idr' => 5000000,
            ]],
        ])->assertRedirect();

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->latest('created_at')->firstOrFail();
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.items.store', $invoice->id), [
            'description' => 'Biaya Trucking Stuffing',
            'line_kind' => 'JASA',
            'qty' => 1,
            'unit_price_idr' => 3000000,
        ])->assertRedirect();

        $lineToEdit = $invoice->fresh()->lines()->where('description', 'Biaya Trucking Stuffing')->firstOrFail();
        $this->actingAs($this->financeStaff)->put(route('finance.invoices.items.update', [$invoice->id, $lineToEdit->id]), [
            'description' => 'Biaya Trucking Stuffing Updated',
            'line_kind' => 'JASA',
            'qty' => 1,
            'unit_price_idr' => 4000000,
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertEqualsWithDelta(9000000.0 + round(9000000.0 * 0.011, 2), (float) $invoice->total_tagihan_idr, 0.01);
        $this->assertSame(1, JournalEntry::where('source_type', 'INVOICE')->where('source_id', $invoice->id)->count());

        // Partial payment -> lalu Revisi Invoice -> lalu Credit Note & Debit Note
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.partial-pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'amount' => 2000000,
            'account_id' => $this->bcaAccount->id,
        ])->assertRedirect();

        $this->actingAs($this->financeStaff)->post(route('finance.invoices.revise', $invoice->id), [
            'revision_reason' => 'Penambahan biaya handling malam hari',
            'adjustment_amount_idr' => 1000000,
            'description' => 'Biaya Overtime Handling',
        ])->assertRedirect();

        $this->assertSame('VOID', $invoice->fresh()->status);
        $revInvoice = ClientInvoice::where('parent_invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame('PARTIALLY_PAID', $revInvoice->status);

        $pnlBeforeCn = (float) $this->actingAs($this->financeStaff)->get(route('finance.pnl'))->assertOk()->viewData('totalRevenue');

        // Terbitkan Credit Note Rp 500.000
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.note', $revInvoice->id), [
            'note_type' => 'CREDIT_NOTE',
            'amount_idr' => 500000,
            'reason' => 'Diskon kompensasi ekspor',
        ])->assertRedirect();
        $this->assertSame(1, JournalEntry::where('source_type', 'CREDIT_NOTE')->count());

        // Pastikan Finance P&L memperhitungkan Credit Note secara negatif (turun sebesar Rp 500.000 + PPN 1.1% = Rp 505.500)
        $pnl = $this->actingAs($this->financeStaff)->get(route('finance.pnl'))->assertOk();
        $expectedCnGross = 500000.0 + round(500000.0 * 0.011, 2);
        $this->assertEqualsWithDelta($pnlBeforeCn - $expectedCnGross, (float) $pnl->viewData('totalRevenue'), 0.05);

        // 4. Jurnal Manual + Reversal + Tolak Reversal Ganda
        $debitAcc = ChartOfAccount::where('code', '5-2400')->first() ?? ChartOfAccount::where('type', 'EXPENSE')->whereNotNull('parent_id')->firstOrFail();
        $creditAcc = ChartOfAccount::where('code', '1-1110')->firstOrFail();

        $this->actingAs($this->financeApprover)->post(route('accounting.manual-entry'), [
            'entry_date' => now()->toDateString(),
            'memo' => 'Biaya Materai & Kurir Ekspor PEB',
            'lines' => [
                ['account_id' => $debitAcc->id, 'debit' => 250000, 'credit' => 0],
                ['account_id' => $creditAcc->id, 'debit' => 0, 'credit' => 250000],
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $manualJournal = JournalEntry::where('source_type', 'MANUAL')->latest('created_at')->firstOrFail();

        // Reverse entry + tolak double reverse
        $this->actingAs($this->financeApprover)->post(route('accounting.reverse', $manualJournal->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->financeApprover)->post(route('accounting.reverse', $manualJournal->id))
            ->assertRedirect()->assertSessionHas('error');

        $this->assertAllJournalEntriesAreBalanced();

        // 5. Close Period -> Tolak posting tanggal terkunci -> Reopen oleh R-OWN
        $periodName = 'E2E Close ' . now()->format('Y-m');
        $this->actingAs($this->financeApprover)->post(route('accounting.close-period'), [
            'name' => $periodName,
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfDay()->toDateString(),
            'closing_notes' => 'Tutup buku pengujian E2E',
        ])->assertRedirect()->assertSessionHas('success');

        $period = AccountingPeriod::where('name', $periodName)->firstOrFail();
        $this->assertTrue((bool) $period->is_closed);

        // Posting manual entry saat periode dikunci harus ditolak
        $this->actingAs($this->financeApprover)->post(route('accounting.manual-entry'), [
            'entry_date' => now()->toDateString(),
            'memo' => 'Harus Ditolak Karena Locked',
            'lines' => [
                ['account_id' => $debitAcc->id, 'debit' => 100000, 'credit' => 0],
                ['account_id' => $creditAcc->id, 'debit' => 0, 'credit' => 100000],
            ],
        ])->assertRedirect()->assertSessionHas('error');

        // Reopen oleh R-OWN
        $this->actingAs($this->owner)->post(route('accounting.reopen-period', $period->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertFalse((bool) $period->fresh()->is_closed);
        $this->assertSame(0, JournalEntry::where('source_type', 'CLOSING_PERIOD')->count());
    }

    /**
     * SKENARIO 3 (INVALID DATA & EDGE CASES):
     * - Form validasi gagal (tanggal terbalik, nominal negatif, jurnal tidak seimbang)
     * - Pembayaran invoice VOID ditolak
     * - Pembayaran MPN G3 tanpa Escrow ditolak
     * - Reject VendorBill APPROVED membalik jurnal VENDOR_BILL & hilang dari AP Aging
     * - Multiple DO extension & Refund Deposit Klien
     */
    public function test_e2e_invalid_data_edge_cases_vendor_rejection_deposit_refund_and_void_guards(): void
    {
        // 1. Validasi invoice jatuh_tempo < tanggal & nominal negatif
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.store'), [
            'client_id' => $this->client->id,
            'tanggal' => '2026-12-10',
            'jatuh_tempo' => '2026-12-01',
            'jasa_ppjk_idr' => -5000,
        ])->assertSessionHasErrors(['jatuh_tempo', 'jasa_ppjk_idr']);

        // 2. Jurnal manual tidak seimbang ditolak
        $accA = ChartOfAccount::where('code', '1-1110')->firstOrFail();
        $accB = ChartOfAccount::where('code', '5-2400')->first() ?? ChartOfAccount::where('type', 'EXPENSE')->whereNotNull('parent_id')->firstOrFail();
        $this->actingAs($this->financeApprover)->post(route('accounting.manual-entry'), [
            'entry_date' => now()->toDateString(),
            'memo' => 'Jurnal Pincang',
            'lines' => [
                ['account_id' => $accA->id, 'debit' => 100000, 'credit' => 0],
                ['account_id' => $accB->id, 'debit' => 0, 'credit' => 90000],
            ],
        ])->assertRedirect()->assertSessionHas('error');

        // 3. Pembayaran VOID Invoice harus ditolak oleh markAsPaid maupun recordPayment
        $voidInv = ClientInvoice::create([
            'invoice_no' => 'INV-VOID-E2E-01',
            'client_id' => $this->client->id,
            'total_tagihan_idr' => 1000000,
            'sisa_tagihan_idr' => 0,
            'status' => 'VOID',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(7)->toDateString(),
        ]);

        $this->actingAs($this->financeStaff)->postJson(route('finance.invoices.pay', $voidInv->id), [
            'payment_date' => now()->toDateString(),
            'account_id' => $this->bcaAccount->id,
        ])->assertStatus(422);

        $this->actingAs($this->financeStaff)->postJson(route('finance.invoices.partial-pay', $voidInv->id), [
            'payment_date' => now()->toDateString(),
            'amount' => 500000,
            'account_id' => $this->bcaAccount->id,
        ])->assertStatus(422);

        $this->assertSame(0, JournalEntry::where('source_type', 'INVOICE_PAYMENT')->where('source_id', $voidInv->id)->count());

        // 4. Reject auto-approved VendorBill (<= Rp 10jt) wajib membalik jurnal VENDOR_BILL & delta AP Aging = 0
        $apBeforeReject = app(EnterpriseFinanceService::class)->getApAgingSchedule(now())['buckets']['total'];
        $coa2112Before = $this->getCoaNetBalance('2-1120');
        $this->actingAs($this->financeStaff)->post(route('finance.bills.store'), [
            'vendor_type' => 'TPS',
            'ref_no' => 'VB-AUTO-REJ-01',
            'amount' => 4500000,
            'due_date' => now()->addDays(10)->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');

        $autoBill = VendorBill::where('ref_no', 'VB-AUTO-REJ-01')->firstOrFail();
        $this->assertSame('APPROVED', $autoBill->status);
        $origBillJournal = JournalEntry::where('source_type', 'VENDOR_BILL')->where('source_id', $autoBill->id)->firstOrFail();

        $this->actingAs($this->financeApprover)->post(route('finance.bills.reject', $autoBill->id), [
            'reason' => 'Tagihan TPS dobel / dibatalkan vendor',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('REJECTED', $autoBill->fresh()->status);
        $this->assertDatabaseHas('journal_entries', ['source_type' => 'REVERSAL', 'source_id' => $origBillJournal->id]);
        $apAfterReject = app(EnterpriseFinanceService::class)->getApAgingSchedule(now());
        $this->assertEqualsWithDelta($apBeforeReject, $apAfterReject['buckets']['total'], 0.05);
        $this->assertEqualsWithDelta($coa2112Before, $this->getCoaNetBalance('2-1120'), 0.05);

        // 5. MPN G3 tanpa Escrow (> threshold 5jt) ditolak (BR-05)
        $shipment = Shipment::create([
            'project_no' => 'SHP-E2E-NOESCROW',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-E2E-NOESCROW-01',
            'status_tahap' => 'BILLING_ISSUED',
            'doc_review_status' => 'APPROVED',
        ]);
        $ceisa = CeisaDocument::create([
            'nomor_aju' => '000020261211999001',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'BILLING_ISSUED',
            'total_billing' => 15000000,
        ]);
        $shipment->update(['ceisa_document_id' => $ceisa->id]);

        $this->actingAs($this->financeStaff)->postJson(route('finance.customs-billing.pay', $shipment->id), [
            'account_id' => $this->mandiriAccount->id,
            'amount' => 15000000,
        ])->assertStatus(422);

        // 6. Multiple DO Extensions & Refund Client Deposit
        $this->actingAs($this->superAdmin)->post(route('core.do.extensions.store', $shipment->id), [
            'requested_expired_at' => now()->addDays(10)->toDateString(),
            'extension_fee_idr' => 1500000,
            'reason' => 'Menunggu pemeriksaan fisik',
        ])->assertRedirect();
        $ext = DoExtension::where('shipment_id', $shipment->id)->firstOrFail();
        $this->actingAs($this->superAdmin)->post(route('core.do.extensions.complete', [$shipment->id, $ext->id]), [
            'approved_expired_at' => now()->addDays(10)->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('EXTENDED', $ext->fresh()->status);

        // Deposit -> Deduct -> Refund sisa
        $this->actingAs($this->financeStaff)->post(route('finance.deposits.store'), [
            'client_id' => $this->client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 10000000,
            'metode_pembayaran' => 'TRANSFER_BANK',
            'cash_bank_account_id' => $this->bcaAccount->id,
            'status' => 'CONFIRMED',
            'catatan' => 'Deposit untuk uji refund',
        ])->assertRedirect();
        $dep = ClientDeposit::where('client_id', $this->client->id)->latest('created_at')->firstOrFail();

        $this->actingAs($this->financeStaff)->post(route('finance.deposits.refund', $dep->id), [
            'amount' => 4000000,
            'cash_bank_account_id' => $this->bcaAccount->id,
            'refund_date' => now()->toDateString(),
            'reason' => 'Refund kelebihan deposit',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertEqualsWithDelta(6000000.0, (float) $dep->fresh()->saldo_sisa, 0.01);
        $this->assertEquals(1, JournalEntry::where('source_type', 'DEPOSIT_REFUND')->count());
        $this->assertAllJournalEntriesAreBalanced();
    }

    /**
     * SKENARIO 4 (RBAC, SEGREGATION OF DUTIES, IDEMPOTENCY & CONCURRENCY GUARDS):
     */
    public function test_e2e_rbac_permissions_sod_and_idempotency_concurrency_guards(): void
    {
        // 1. RBAC: Doc Staff ditolak (403) pada modul Finance, Accounting, & DO/Traffic
        $this->actingAs($this->docStaff)->get(route('finance.index'))->assertStatus(403);
        $this->actingAs($this->docStaff)->get(route('accounting.index'))->assertStatus(403);

        // 2. SoD: Pembuat VendorBill > 10jt tidak bisa approve sendiri (walaupun punya permission ap_approve)
        $creatorApprover = $this->createUserWithRole('R-E2E-BOTH', 'Both Bill Creator & Approver', [
            'finance.view', 'finance.manage', 'finance.bill', 'finance.ap_approve', 'finance.pay', 'accounting.manage',
        ]);
        $this->actingAs($creatorApprover)->post(route('finance.bills.store'), [
            'vendor_type' => 'SHIPPING_LINE',
            'ref_no' => 'VB-SOD-TEST-01',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertRedirect();

        $sodBill = VendorBill::where('ref_no', 'VB-SOD-TEST-01')->firstOrFail();
        $this->actingAs($creatorApprover)->postJson(route('finance.bills.approve', $sodBill->id))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Pelanggaran Segregation of Duties (SoD): Pembuat tagihan vendor tidak diizinkan menyetujui tagihannya sendiri.']);

        // 3. Duplicate VendorBill ref_no ditolak
        $this->actingAs($creatorApprover)->postJson(route('finance.bills.store'), [
            'vendor_type' => 'SHIPPING_LINE',
            'ref_no' => 'VB-SOD-TEST-01',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertStatus(422);

        // 4. Non-Owner ditolak (403) saat coba buka kembali periode akuntansi
        $period = AccountingPeriod::create([
            'name' => 'Lock Guard Test',
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
            'is_closed' => true,
        ]);
        $this->actingAs($this->financeApprover)
            ->post(route('accounting.reopen-period', $period->id))
            ->assertStatus(403);

        // 5. Idempotency markAsPaid & overpay recordPayment guard (mencegah double CashBank & double GL AR)
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.store'), [
            'client_id' => $this->client->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(7)->toDateString(),
            'jasa_ppjk_idr' => 2000000,
        ])->assertRedirect();
        $inv = ClientInvoice::where('client_id', $this->client->id)->latest('created_at')->firstOrFail();

        // Bayar melebihi tagihan lewat partial-pay -> otomatis dikunci tepat sebesar sisa_tagihan_idr
        $totalTagihan = (float) $inv->total_tagihan_idr;
        $this->actingAs($this->financeStaff)->post(route('finance.invoices.partial-pay', $inv->id), [
            'payment_date' => now()->toDateString(),
            'amount' => $totalTagihan + 5000000,
            'account_id' => $this->bcaAccount->id,
        ])->assertRedirect();

        $inv->refresh();
        $this->assertSame('PAID', $inv->status);
        $this->assertEqualsWithDelta($totalTagihan, (float) $inv->paid_amount_idr, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $inv->sisa_tagihan_idr, 0.01);

        // Panggil markAsPaid ulang -> idempoten, tidak menambah mutasi bank atau jurnal kedua
        $this->actingAs($this->financeStaff)->postJson(route('finance.invoices.pay', $inv->id), [
            'payment_date' => now()->toDateString(),
            'account_id' => $this->bcaAccount->id,
        ])->assertOk()->assertJsonPath('status', 'PAID');

        $this->assertSame(1, CashBankTransaction::where('ref_id', $inv->id)->count());
        $this->assertEqualsWithDelta(0.0, $this->getCoaNetBalance('1-1200'), 0.05);
    }
}
