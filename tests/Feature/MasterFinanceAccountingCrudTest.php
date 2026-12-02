<?php

namespace Tests\Feature;

use App\Models\AnnualBudget;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaExchangeRate;
use App\Models\ChartOfAccount;
use App\Models\CompanyDeed;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\MasterCostItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shareholder;
use App\Models\TaxRule;
use App\Models\User;
use App\Services\Accounting\AccountingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterFinanceAccountingCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $finAdmin;
    private User $restrictedUser;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['code' => 'R-FIN-ADM'], ['name' => 'Finance Accounting Admin']);
        $fldRole = Role::firstOrCreate(['code' => 'R-FLD-NOFIN'], ['name' => 'Field Only']);

        foreach (['accounting.view', 'accounting.manage', 'finance.view', 'finance.manage'] as $code) {
            $perm = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'Finance']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $this->finAdmin = User::factory()->create(['is_active' => true]);
        $this->finAdmin->roles()->sync([$role->id]);

        $this->restrictedUser = User::factory()->create(['is_active' => true]);
        $this->restrictedUser->roles()->sync([$fldRole->id]);
    }

    public function test_coa_full_crud_and_journal_line_deletion_protection(): void
    {
        $this->actingAs($this->restrictedUser)
            ->postJson(route('accounting.coa.store'), ['code' => '9-9999', 'name' => 'Blocked', 'type' => 'EXPENSE'])
            ->assertStatus(403);

        $res = $this->actingAs($this->finAdmin)
            ->postJson(route('accounting.coa.store'), [
                'code' => '5-9100',
                'name' => 'Beban Uji Audit',
                'type' => 'EXPENSE',
                'description' => 'Akun uji master COA',
            ])
            ->assertOk();

        $coaId = $res->json('data.id');

        $this->actingAs($this->finAdmin)
            ->putJson(route('accounting.coa.update', $coaId), [
                'code' => '5-9100',
                'name' => 'Beban Uji Audit Revisi',
                'type' => 'EXPENSE',
            ])
            ->assertOk();

        $this->assertDatabaseHas('chart_of_accounts', ['id' => $coaId, 'name' => 'Beban Uji Audit Revisi']);

        // Pasang JournalLine agar terproteksi dari delete
        $entry = JournalEntry::create([
            'source_type' => 'MANUAL',
            'source_id' => $coaId,
            'entry_date' => now()->toDateString(),
            'memo' => 'Test lock',
        ]);
        JournalLine::create([
            'entry_id' => $entry->id,
            'account_id' => $coaId,
            'debit' => 1000,
            'credit' => 0,
        ]);

        $this->actingAs($this->finAdmin)
            ->deleteJson(route('accounting.coa.destroy', $coaId))
            ->assertStatus(422);

        // Akun baru tanpa jurnal bisa soft-delete
        $resIdle = $this->actingAs($this->finAdmin)
            ->postJson(route('accounting.coa.store'), [
                'code' => '5-9200',
                'name' => 'Beban Idle Hapus',
                'type' => 'EXPENSE',
            ])
            ->assertOk();

        $idleId = $resIdle->json('data.id');
        $this->actingAs($this->finAdmin)
            ->deleteJson(route('accounting.coa.destroy', $idleId))
            ->assertOk();

        $this->assertSoftDeleted('chart_of_accounts', ['id' => $idleId]);
    }

    public function test_master_cost_item_cash_bank_tax_rule_and_governance_crud(): void
    {
        $coa = ChartOfAccount::create(['code' => '4-9100', 'name' => 'Pendapatan Jasa Audit', 'type' => 'REVENUE', 'is_active' => true]);
        $assetCoa = ChartOfAccount::create(['code' => '1-9100', 'name' => 'Bank Syariah Mandiri Uji', 'type' => 'ASSET', 'is_active' => true]);

        // MasterCostItem CRUD + lookup
        $ciRes = $this->actingAs($this->finAdmin)
            ->postJson(route('finance.cost-items.store'), [
                'code' => 'FEE-UJI-01',
                'name' => 'Jasa Uji Kepabeanan',
                'category' => 'JASA_PPJK',
                'account_id' => $coa->id,
                'default_unit' => 'DOCUMENT',
                'default_price_idr' => 1750000,
                'is_taxable_ppn' => true,
            ])
            ->assertOk();

        $ciId = $ciRes->json('data.id');
        $this->actingAs($this->finAdmin)
            ->getJson(route('finance.cost-items.lookup', ['q' => 'FEE-UJI']))
            ->assertOk()
            ->assertJsonFragment(['code' => 'FEE-UJI-01']);

        $this->actingAs($this->finAdmin)
            ->putJson(route('finance.cost-items.update', $ciId), [
                'code' => 'FEE-UJI-01',
                'name' => 'Jasa Uji Kepabeanan Updated',
                'category' => 'JASA_PPJK',
                'account_id' => $coa->id,
                'default_unit' => 'DOCUMENT',
                'default_price_idr' => 2000000,
            ])
            ->assertOk();

        $this->actingAs($this->finAdmin)
            ->deleteJson(route('finance.cost-items.destroy', $ciId))
            ->assertOk();
        $this->assertSoftDeleted('master_cost_items', ['id' => $ciId]);

        // CashBankAccount Update, COA mapping, Toggle & Soft Delete protection
        $acc = CashBankAccount::create([
            'name' => 'Bank BNI Giro',
            'bank' => 'BNI',
            'account_no' => '9988776655',
            'coa_account_id' => $assetCoa->id,
            'is_active' => true,
        ]);

        $this->assertSame($assetCoa->id, AccountingService::getCoaForCashBank($acc));

        $this->actingAs($this->finAdmin)
            ->putJson(route('finance.cash-bank.accounts.update', $acc->id), [
                'name' => 'Bank BNI Escrow',
                'bank' => 'BNI',
                'account_no' => '9988776655',
                'coa_account_id' => $assetCoa->id,
            ])
            ->assertOk();

        $this->actingAs($this->finAdmin)
            ->patchJson(route('finance.cash-bank.accounts.toggle', $acc->id))
            ->assertOk()
            ->assertJson(['is_active' => false]);

        $this->actingAs($this->finAdmin)
            ->deleteJson(route('finance.cash-bank.accounts.destroy', $acc->id))
            ->assertOk();
        $this->assertSoftDeleted('cash_bank_accounts', ['id' => $acc->id]);

        // TaxRule & CeisaExchangeRate CRUD
        $taxRes = $this->actingAs($this->finAdmin)
            ->postJson(route('finance.tax.rules.store'), [
                'tax_type' => 'PPN_JASA',
                'rate_pct' => 1.2,
                'tax_base_description' => 'Test PMK 2026',
                'effective_from' => now()->toDateString(),
                'regulatory_reference' => 'PMK Test',
            ])
            ->assertOk();
        $ruleId = $taxRes->json('data.id');
        $this->assertEquals(1.2, TaxRule::activeRate('PPN_JASA'));

        $this->actingAs($this->finAdmin)
            ->deleteJson(route('finance.tax.rules.destroy', $ruleId))
            ->assertOk();
        $this->assertSoftDeleted('tax_rules', ['id' => $ruleId]);

        $rateRes = $this->actingAs($this->finAdmin)
            ->postJson(route('finance.tax.exchange-rates.store'), [
                'kode_valuta' => 'USD',
                'nilai_kurs' => 15850,
                'tanggal_mulai' => now()->startOfWeek()->toDateString(),
                'tanggal_selesai' => now()->endOfWeek()->toDateString(),
                'nomor_kmk' => 'KMK-TEST/2026',
            ])
            ->assertOk();
        $rateId = $rateRes->json('data.id');
        $this->assertDatabaseHas('ceisa_exchange_rates', ['id' => $rateId, 'kode_valuta' => 'USD']);

        // Governance edit & delete
        $deed = CompanyDeed::create([
            'deed_number' => 'AKTA-99',
            'deed_title' => 'Akta Perubahan Test',
            'deed_date' => now()->toDateString(),
            'notary_name' => 'Notaris Test SH',
        ]);
        $this->actingAs($this->finAdmin)
            ->delete(route('accounting.governance.deeds.destroy', $deed->id))
            ->assertRedirect();
        $this->assertSoftDeleted('company_deeds', ['id' => $deed->id]);

        $budget = AnnualBudget::create([
            'budget_year' => 2026,
            'division' => 'Finance',
            'cost_center_name' => 'Audit & Tax',
            'planned_amount_idr' => 50000000,
        ]);
        $this->actingAs($this->finAdmin)
            ->put(route('accounting.governance.budgets.update', $budget->id), [
                'budget_year' => 2026,
                'division' => 'Finance',
                'cost_center_name' => 'Audit & Tax Updated',
                'planned_amount_idr' => 75000000,
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('annual_budgets', ['id' => $budget->id, 'cost_center_name' => 'Audit & Tax Updated']);
    }
}
