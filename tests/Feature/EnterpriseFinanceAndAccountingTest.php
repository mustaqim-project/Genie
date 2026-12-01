<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\User;
use App\Models\VendorBill;
use App\Services\Accounting\EnterpriseFinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnterpriseFinanceAndAccountingTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_accounting_dashboard_loads_with_trial_balance_and_aging(): void
    {
        $response = $this->actingAs($this->admin)->get(route('accounting.index'));

        $response->assertStatus(200);
        $response->assertViewHas([
            'trialBalance',
            'arAging',
            'apAging',
            'periods',
            'isBalanceSheetBalanced',
        ]);
        $response->assertSee('Neraca Saldo (Trial Balance)');
        $response->assertSee('AR Aging Schedule');
    }

    public function test_trial_balance_and_aging_calculations_are_accurate(): void
    {
        $service = app(EnterpriseFinanceService::class);
        $arBefore = $service->getArAgingSchedule(now());
        $apBefore = $service->getApAgingSchedule(now());

        $client = Client::create([
            'code' => 'CL-ENT-01',
            'name' => 'PT Ekspor Jaya',
            'is_active' => true,
        ]);

        ClientInvoice::create([
            'invoice_no' => 'INV-ENT-001',
            'client_id' => $client->id,
            'total_tagihan_idr' => 25000000,
            'sisa_tagihan_idr' => 25000000,
            'status' => 'SENT',
            'tanggal' => now()->subDays(60)->toDateString(),
            'jatuh_tempo' => now()->subDays(45)->toDateString(),
        ]);

        ClientInvoice::create([
            'invoice_no' => 'INV-ENT-VOID',
            'client_id' => $client->id,
            'total_tagihan_idr' => 99000000,
            'sisa_tagihan_idr' => 99000000,
            'status' => 'VOID',
            'tanggal' => now()->subDays(20)->toDateString(),
            'jatuh_tempo' => now()->subDays(10)->toDateString(),
        ]);

        VendorBill::create([
            'vendor_type' => 'SHIPPING_LINE',
            'ref_no' => 'VB-ENT-001',
            'amount' => 12000000,
            'status' => 'APPROVED',
            'due_date' => now()->subDays(15)->toDateString(),
        ]);

        $ar = $service->getArAgingSchedule(now());
        $ap = $service->getApAgingSchedule(now());

        // VOID invoice tidak boleh masuk AR aging; delta AR harus tepat 25.000.000
        $this->assertEquals(25000000.0, $ar['buckets']['31_60'] - $arBefore['buckets']['31_60']);
        $this->assertEquals(25000000.0, $ar['buckets']['total'] - $arBefore['buckets']['total']);

        // Delta AP harus tepat 12.000.000 di bucket 1_30
        $this->assertEquals(12000000.0, $ap['buckets']['1_30'] - $apBefore['buckets']['1_30']);
        $this->assertEquals(12000000.0, $ap['buckets']['total'] - $apBefore['buckets']['total']);

        $tb = $service->getTrialBalance(now()->startOfYear(), now()->endOfDay());
        $this->assertTrue($tb['is_balanced']);
    }

    public function test_streaming_exports_and_finance_dashboard_work(): void
    {
        $this->actingAs($this->admin)
            ->get(route('finance.index'))
            ->assertStatus(200);

        $this->actingAs($this->admin)
            ->get(route('finance.pnl'))
            ->assertStatus(200);

        $this->actingAs($this->admin)
            ->get(route('finance.pnl.export'))
            ->assertStatus(200);

        $this->actingAs($this->admin)
            ->get(route('accounting.export-ledger'))
            ->assertStatus(200);

        $tbExport = $this->actingAs($this->admin)
            ->get(route('accounting.export-trial-balance'));
        $tbExport->assertStatus(200);
        $this->assertStringContainsString('text/csv', $tbExport->headers->get('Content-Type'));
    }
}
