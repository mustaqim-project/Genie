<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientInvoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\AccountingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiInvoicePaymentAndDepositTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Client $client;
    protected CashBankAccount $bankAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->client = Client::firstOrFail();
        $this->bankAccount = CashBankAccount::where('bank', 'like', '%BCA%')->first()
            ?? CashBankAccount::firstOrFail();
    }

    private function createIssuedInvoice(Client $client, float $amount, string $tanggal): ClientInvoice
    {
        return ClientInvoice::create([
            'invoice_no' => 'INV-BATCH-' . strtoupper(Str::random(6)),
            'invoice_type' => ClientInvoice::TYPE_JASA,
            'client_id' => $client->id,
            'tanggal' => $tanggal,
            'jatuh_tempo' => date('Y-m-d', strtotime($tanggal . ' +14 days')),
            'jasa_ppjk_idr' => $amount,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => $amount,
            'paid_amount_idr' => 0,
            'sisa_tagihan_idr' => $amount,
            'status' => 'UNPAID',
        ]);
    }

    public function test_1_batch_payment_settles_three_invoices_and_converts_overpayment_to_confirmed_deposit_with_single_cash_trx_and_balanced_gl(): void
    {
        Storage::fake('private');
        $this->actingAs($this->admin);

        $inv1 = $this->createIssuedInvoice($this->client, 1000000, '2026-12-01');
        $inv2 = $this->createIssuedInvoice($this->client, 1200000, '2026-12-05');
        $inv3 = $this->createIssuedInvoice($this->client, 1300000, '2026-12-10');

        $beforeDepositCount = ClientDeposit::count();
        $beforeTrxCount = CashBankTransaction::count();

        $proof = UploadedFile::fake()->create('bukti-transfer-batch.pdf', 120, 'application/pdf');

        $res = $this->postJson(route('finance.invoices.batch-pay'), [
            'client_id' => $this->client->id,
            'invoice_ids' => [$inv3->id, $inv1->id, $inv2->id],
            'payment_date' => '2026-12-14',
            'amount' => 5000000, // Total 3.500.000 -> Kelebihan 1.500.000 otomatis jadi Deposit
            'account_id' => $this->bankAccount->id,
            'reference_no' => 'TRF-BCA-MULTI-001',
            'notes' => 'Transfer lump sum 3 invoice',
            'payment_proof' => $proof,
        ]);

        $res->assertOk()
            ->assertJsonPath('settled_count', 3)
            ->assertJsonPath('allocated_total', 3500000)
            ->assertJsonPath('overpayment_amount', 1500000);

        $inv1->refresh();
        $inv2->refresh();
        $inv3->refresh();

        $this->assertSame('PAID', $inv1->status);
        $this->assertSame('PAID', $inv2->status);
        $this->assertSame('PAID', $inv3->status);
        $this->assertEqualsWithDelta(0.0, (float) $inv1->sisa_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $inv2->sisa_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $inv3->sisa_tagihan_idr, 0.01);
        $this->assertNotEmpty($inv1->proof_file_path);

        // Hanya 1 ClientDeposit baru terbentuk untuk kelebihan Rp 1.500.000
        $this->assertSame($beforeDepositCount + 1, ClientDeposit::count());
        $deposit = ClientDeposit::where('deposit_no', $res->json('overpayment_deposit_no'))->firstOrFail();
        $this->assertSame($this->client->id, $deposit->client_id);
        $this->assertSame('CONFIRMED', $deposit->status);
        $this->assertEqualsWithDelta(1500000.0, (float) $deposit->nominal, 0.01);
        $this->assertEqualsWithDelta(1500000.0, (float) $deposit->saldo_sisa, 0.01);
        $this->assertStringContainsString($this->bankAccount->name, (string) $deposit->rekening_tujuan);
        $this->assertSame('TRF-BCA-MULTI-001', $deposit->nomor_referensi_bank);
        $this->assertNotEmpty($deposit->bukti_bayar_path);

        // Hanya 1 mutasi bank sebesar full Rp 5.000.000 (1-to-1 rekonsiliasi bank)
        $this->assertSame($beforeTrxCount + 1, CashBankTransaction::count());
        $cashTrx = CashBankTransaction::findOrFail($res->json('cash_bank_trx_id'));
        $this->assertSame('CLIENT_BATCH_PAYMENT', $cashTrx->ref_type);
        $this->assertEqualsWithDelta(5000000.0, (float) $cashTrx->amount, 0.01);

        // Jurnal GL: DR Bank 5.000.000, CR 1-1200 AR 3.500.000, CR 2-1200 Deposit 1.500.000
        $entry = JournalEntry::where('source_type', 'INVOICE_PAYMENT')
            ->where('source_id', $cashTrx->id)
            ->firstOrFail();

        $bankCoaId = AccountingService::getCoaForCashBank($this->bankAccount);
        $arCoaId = ChartOfAccount::where('code', '1-1200')->value('id');
        $depCoaId = ChartOfAccount::where('code', '2-1200')->value('id');

        $lines = JournalLine::where('journal_entry_id', $entry->id)->get();
        $this->assertEqualsWithDelta(5000000.0, (float) $lines->where('account_id', $bankCoaId)->sum('debit'), 0.01);
        $this->assertEqualsWithDelta(3500000.0, (float) $lines->where('account_id', $arCoaId)->sum('credit'), 0.01);
        $this->assertEqualsWithDelta(1500000.0, (float) $lines->where('account_id', $depCoaId)->sum('credit'), 0.01);
    }

    public function test_2_batch_payment_partial_allocates_chronologically_without_creating_deposit(): void
    {
        $this->actingAs($this->admin);

        $invOldest = $this->createIssuedInvoice($this->client, 1000000, '2026-12-01');
        $invMiddle = $this->createIssuedInvoice($this->client, 1200000, '2026-12-05');
        $invNewest = $this->createIssuedInvoice($this->client, 1300000, '2026-12-10');

        $beforeDepositCount = ClientDeposit::count();

        $res = $this->postJson(route('finance.invoices.batch-pay'), [
            'client_id' => $this->client->id,
            'invoice_ids' => [$invNewest->id, $invOldest->id, $invMiddle->id],
            'payment_date' => '2026-12-14',
            'amount' => 1800000,
            'account_id' => $this->bankAccount->id,
        ]);

        $res->assertOk()
            ->assertJsonPath('settled_count', 2)
            ->assertJsonPath('allocated_total', 1800000)
            ->assertJsonPath('overpayment_amount', 0);

        $invOldest->refresh();
        $invMiddle->refresh();
        $invNewest->refresh();

        $this->assertSame('PAID', $invOldest->status);
        $this->assertSame('PARTIALLY_PAID', $invMiddle->status);
        $this->assertEqualsWithDelta(800000.0, (float) $invMiddle->paid_amount_idr, 0.01);
        $this->assertEqualsWithDelta(400000.0, (float) $invMiddle->sisa_tagihan_idr, 0.01);
        $this->assertSame('UNPAID', $invNewest->status);
        $this->assertSame($beforeDepositCount, ClientDeposit::count());
    }

    public function test_3_single_invoice_overpayment_via_partial_pay_creates_confirmed_deposit_and_balanced_gl(): void
    {
        $this->actingAs($this->admin);
        $inv = $this->createIssuedInvoice($this->client, 1000000, '2026-12-14');

        $res = $this->postJson(route('finance.invoices.partial-pay', $inv->id), [
            'payment_date' => '2026-12-14',
            'amount' => 1250000,
            'account_id' => $this->bankAccount->id,
            'notes' => 'Transfer lebih 250rb',
        ]);

        $res->assertOk()
            ->assertJsonPath('allocated_total', 1000000)
            ->assertJsonPath('overpayment_amount', 250000);

        $inv->refresh();
        $this->assertSame('PAID', $inv->status);
        $this->assertEqualsWithDelta(1000000.0, (float) $inv->paid_amount_idr, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $inv->sisa_tagihan_idr, 0.01);

        $deposit = ClientDeposit::where('deposit_no', $res->json('overpayment_deposit_no'))->firstOrFail();
        $this->assertEqualsWithDelta(250000.0, (float) $deposit->nominal, 0.01);
        $this->assertEqualsWithDelta(250000.0, (float) $deposit->saldo_sisa, 0.01);
        $this->assertSame('CONFIRMED', $deposit->status);
        $this->assertStringContainsString($this->bankAccount->name, (string) $deposit->rekening_tujuan);

        $trx = CashBankTransaction::where('ref_id', $inv->id)->firstOrFail();
        $this->assertEqualsWithDelta(1250000.0, (float) $trx->amount, 0.01);
    }

    public function test_4_batch_pay_rejects_cross_client_invoices_locked_period_and_unauthorized_users(): void
    {
        $otherClient = Client::create([
            'name' => 'PT Klien Lain Test',
            'code' => 'KLT-' . strtoupper(Str::random(4)),
            'npwp' => '0998887776665550',
            'address' => 'Jakarta',
            'status' => 'ACTIVE',
        ]);

        $invA = $this->createIssuedInvoice($this->client, 500000, '2026-12-14');
        $invB = $this->createIssuedInvoice($otherClient, 500000, '2026-12-14');

        // 1. Cross-client rejection
        $this->actingAs($this->admin)
            ->postJson(route('finance.invoices.batch-pay'), [
                'client_id' => $this->client->id,
                'invoice_ids' => [$invA->id, $invB->id],
                'payment_date' => '2026-12-14',
                'amount' => 1000000,
                'account_id' => $this->bankAccount->id,
            ])
            ->assertStatus(422);

        $invA->refresh();
        $this->assertSame('UNPAID', $invA->status);

        // 2. Locked accounting period rejection
        AccountingPeriod::create([
            'name' => 'Desember 2026 Closed',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'is_closed' => true,
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('finance.invoices.batch-pay'), [
                'client_id' => $this->client->id,
                'invoice_ids' => [$invA->id],
                'payment_date' => '2026-12-14',
                'amount' => 500000,
                'account_id' => $this->bankAccount->id,
            ])
            ->assertStatus(422);

        // 3. Unauthorized role (403)
        $noPermRole = Role::create([
            'name' => 'Guest Minimal',
            'code' => 'GUEST_MIN_' . strtoupper(Str::random(4)),
        ]);
        $unauthUser = User::factory()->create();
        $unauthUser->roles()->attach($noPermRole->id);

        $this->actingAs($unauthUser)
            ->postJson(route('finance.invoices.batch-pay'), [
                'client_id' => $this->client->id,
                'invoice_ids' => [$invA->id],
                'payment_date' => '2026-12-14',
                'amount' => 500000,
                'account_id' => $this->bankAccount->id,
            ])
            ->assertStatus(403);
    }

    public function test_5_invoices_index_renders_batch_pay_modal_and_endpoint(): void
    {
        $this->actingAs($this->admin);
        $this->createIssuedInvoice($this->client, 750000, '2026-12-14');

        $this->get(route('finance.invoices.index'))
            ->assertOk()
            ->assertSee('Bayar Multi-Invoice')
            ->assertSee(route('finance.invoices.batch-pay'), false);
    }
}
