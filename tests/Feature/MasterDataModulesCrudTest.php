<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AnnualBudget;
use App\Models\Asset;
use App\Models\CashBankAccount;
use App\Models\CeisaReference;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\CompanyDeed;
use App\Models\CrmTemplate;
use App\Models\DocumentTemplate;
use App\Models\EmailAutomationRule;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\SystemSetting;
use App\Models\TaxRule;
use App\Models\User;
use App\Services\Accounting\AccountingService;
use App\Services\Hrm\HrmPolicyCalculator;
use Carbon\Carbon;
use Database\Seeders\CeisaReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MasterDataModulesCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $restrictedUser;

    protected function setUp(): void
    {
        parent::setUp();

        $admRole = Role::firstOrCreate(['code' => 'R-ADM'], ['name' => 'Admin Sistem']);
        $fldRole = Role::firstOrCreate(['code' => 'R-FLD-MASTER'], ['name' => 'Restricted Master']);

        $codes = [
            'crm.view', 'crm.manage', 'crm.deal', 'do.view', 'do.manage',
            'setting.view', 'setting.manage', 'accounting.view', 'accounting.manage',
            'finance.view', 'finance.manage', 'document.view', 'document.edit', 'document.create',
            'hrm.view', 'hrm.manage',
        ];
        $now = now();
        $existingPerms = Permission::pluck('id', 'code')->all();
        $permRows = [];
        $rolePermRows = [];
        foreach ($codes as $code) {
            if (!isset($existingPerms[$code])) {
                $id = (string) Str::uuid();
                $existingPerms[$code] = $id;
                $permRows[] = ['id' => $id, 'code' => $code, 'name' => $code, 'module' => 'Master', 'created_at' => $now, 'updated_at' => $now];
            }
            $rolePermRows[] = ['id' => (string) Str::uuid(), 'role_id' => $admRole->id, 'permission_id' => $existingPerms[$code], 'created_at' => $now, 'updated_at' => $now];
        }
        if ($permRows) {
            DB::table('permissions')->insert($permRows);
        }
        DB::table('role_permissions')->where('role_id', $admRole->id)->delete();
        DB::table('role_permissions')->insert($rolePermRows);

        $fastPw = '$2y$04$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $this->admin = User::factory()->create(['is_active' => true, 'password' => $fastPw]);
        $this->admin->roles()->sync([$admRole->id]);
        $this->admin->load('roles.permissions');

        $this->restrictedUser = User::factory()->create(['is_active' => true, 'password' => $fastPw]);
        $this->restrictedUser->roles()->sync([$fldRole->id]);
        $this->restrictedUser->load('roles.permissions');
    }

    public function test_modules_1_to_4_dynamic_master_data_crud_end_to_end(): void
    {
        // =====================================================================
        // MODULE 1: Commercial, Contacts, Warehouses, Vendor Rates & Quotations
        // =====================================================================
        $client = Client::create([
            'code' => 'CLI-TEST-01',
            'name' => 'PT Uji Komersial Nusantara',
            'is_active' => true,
            'surat_kuasa_expired_at' => now()->addDays(60),
        ]);

        $this->actingAs($this->admin)
            ->deleteJson(route('crm.clients.destroy', $client->id), ['reason' => 'Duplikat'])
            ->assertOk();
        $this->assertSoftDeleted('clients', ['id' => $client->id]);

        $this->actingAs($this->admin)
            ->post(route('settings.recycle-bin.restore', ['entity' => 'client', 'id' => $client->id]))
            ->assertRedirect();
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'deleted_at' => null]);

        Shipment::create([
            'project_no' => 'SHP-LOCK-01',
            'client_id' => $client->id,
            'nomor_bl_awb' => 'BL-LOCK-01',
            'eta_date' => now()->addDays(5),
            'current_stage' => 'P01_PROJECT_OPEN',
        ]);
        $this->actingAs($this->admin)->deleteJson(route('crm.clients.destroy', $client->id))->assertStatus(422);

        $clientCw = Client::create(['code' => 'CLI-CW-01', 'name' => 'PT Gudang & Kontak', 'is_active' => true]);

        $resContact = $this->actingAs($this->admin)
            ->postJson(route('crm.clients.contacts.store', $clientCw->id), [
                'name' => 'Budi Santoso',
                'position' => 'Purchasing Manager',
                'phone' => '081234567890',
                'email' => 'budi@gudangkontak.co.id',
                'is_primary' => true,
            ])
            ->assertOk();
        $contactId = $resContact->json('data.id');
        $this->actingAs($this->admin)
            ->putJson(route('crm.contacts.update', $contactId), ['name' => 'Budi Santoso SE', 'position' => 'VP Procurement', 'is_primary' => true])
            ->assertOk();
        $this->assertDatabaseHas('crm_contacts', ['id' => $contactId, 'name' => 'Budi Santoso SE']);
        $this->actingAs($this->admin)->deleteJson(route('crm.contacts.destroy', $contactId))->assertOk();
        $this->assertSoftDeleted('crm_contacts', ['id' => $contactId]);

        $resWh = $this->actingAs($this->admin)
            ->postJson(route('crm.clients.warehouses.store', $clientCw->id), [
                'code' => 'WH-CKR',
                'name' => 'Gudang Cikarang',
                'address' => 'Jl. Jababeka Raya Blok A1',
                'city' => 'Bekasi',
                'is_default' => true,
            ])
            ->assertOk();
        $whId = $resWh->json('data.id');
        $this->actingAs($this->admin)
            ->putJson(route('crm.warehouses.update', $whId), ['name' => 'Gudang Cikarang Hub', 'address' => 'Jl. Jababeka Raya Blok A1-A2', 'city' => 'Bekasi', 'is_default' => true])
            ->assertOk();
        $this->assertDatabaseHas('client_warehouses', ['id' => $whId, 'name' => 'Gudang Cikarang Hub']);
        $this->actingAs($this->admin)->deleteJson(route('crm.warehouses.destroy', $whId))->assertOk();
        $this->assertSoftDeleted('client_warehouses', ['id' => $whId]);

        $vendor = ShippingVendor::create([
            'code' => 'VND-TRK-99',
            'vendor_type' => ShippingVendor::TYPE_TRUCKING,
            'name' => 'PT Truk Cepat Mandiri',
            'is_active' => true,
        ]);
        $this->actingAs($this->restrictedUser)
            ->postJson(route('vendors.rates.store', $vendor->id), ['service_type' => 'TRUCKING', 'unit' => 'CONTAINER', 'currency' => 'IDR', 'rate_amount' => 3000000])
            ->assertStatus(403);

        $resRate = $this->actingAs($this->admin)
            ->postJson(route('vendors.rates.store', $vendor->id), [
                'rate_code' => 'TRK-TPP-40', 'service_type' => 'TRUCKING', 'route_origin' => 'IDTPP',
                'route_destination' => 'Cikarang', 'container_size' => '40FT', 'unit' => 'CONTAINER',
                'currency' => 'IDR', 'rate_amount' => 2750000,
            ])
            ->assertOk();
        $rateId = $resRate->json('data.id');
        $this->actingAs($this->admin)->getJson(route('vendors.rates.lookup', ['q' => 'TRK-TPP']))->assertOk()->assertJsonFragment(['rate_code' => 'TRK-TPP-40']);
        $this->actingAs($this->admin)->putJson(route('vendors.rates.update', $rateId), ['rate_code' => 'TRK-TPP-40', 'service_type' => 'TRUCKING', 'unit' => 'CONTAINER', 'currency' => 'IDR', 'rate_amount' => 2900000])->assertOk();
        $this->assertDatabaseHas('vendor_rates', ['id' => $rateId, 'rate_amount' => 2900000]);
        $this->actingAs($this->admin)->patchJson(route('vendors.rates.toggle', $rateId))->assertOk()->assertJson(['is_active' => false]);
        $this->actingAs($this->admin)->deleteJson(route('vendors.rates.destroy', $rateId))->assertOk();
        $this->assertSoftDeleted('vendor_rates', ['id' => $rateId]);

        $clientQuo = Client::create(['code' => 'CLI-Q-01', 'name' => 'PT Penawaran Jaya', 'is_active' => true, 'surat_kuasa_expired_at' => now()->addDays(90)]);
        $quo = Quotation::create([
            'quotation_no' => 'QUO-TEST-001', 'client_id' => $clientQuo->id, 'tanggal' => now(),
            'valid_until' => now()->addDays(30), 'pelabuhan_asal' => 'CNSHA', 'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [], 'subtotal_idr' => 10000000, 'ppn_idr' => 110000, 'total_idr' => 10110000, 'status' => 'DRAFT',
        ]);
        $this->actingAs($this->admin)->put(route('crm.quotations.update', $quo->id), ['origin_port' => 'CNSZX', 'destination_port' => 'IDTPP', 'total_estimate' => 12000000])->assertRedirect();
        $this->assertDatabaseHas('quotations', ['id' => $quo->id, 'pelabuhan_asal' => 'CNSZX']);
        $this->actingAs($this->admin)->delete(route('crm.quotations.destroy', $quo->id))->assertRedirect();
        $this->assertSoftDeleted('quotations', ['id' => $quo->id]);

        // =====================================================================
        // MODULE 2: COA, Cost Items, Cash/Bank, Tax Rules, Exchange Rates & Governance
        // =====================================================================
        $this->actingAs($this->restrictedUser)->postJson(route('accounting.coa.store'), ['code' => '9-9999', 'name' => 'Blocked', 'type' => 'EXPENSE'])->assertStatus(403);
        $coaRes = $this->actingAs($this->admin)->postJson(route('accounting.coa.store'), ['code' => '5-9100', 'name' => 'Beban Uji Audit', 'type' => 'EXPENSE', 'description' => 'Akun uji master COA'])->assertOk();
        $coaId = $coaRes->json('data.id');
        $this->actingAs($this->admin)->putJson(route('accounting.coa.update', $coaId), ['code' => '5-9100', 'name' => 'Beban Uji Audit Revisi', 'type' => 'EXPENSE'])->assertOk();
        $this->assertDatabaseHas('chart_of_accounts', ['id' => $coaId, 'name' => 'Beban Uji Audit Revisi']);

        $entry = JournalEntry::create(['source_type' => 'MANUAL', 'source_id' => $coaId, 'entry_date' => now()->toDateString(), 'memo' => 'Test lock']);
        JournalLine::create(['entry_id' => $entry->id, 'account_id' => $coaId, 'debit' => 1000, 'credit' => 0]);
        $this->actingAs($this->admin)->deleteJson(route('accounting.coa.destroy', $coaId))->assertStatus(422);

        $resIdle = $this->actingAs($this->admin)->postJson(route('accounting.coa.store'), ['code' => '5-9200', 'name' => 'Beban Idle Hapus', 'type' => 'EXPENSE'])->assertOk();
        $idleId = $resIdle->json('data.id');
        $this->actingAs($this->admin)->deleteJson(route('accounting.coa.destroy', $idleId))->assertOk();
        $this->assertSoftDeleted('chart_of_accounts', ['id' => $idleId]);

        $coaRev = ChartOfAccount::create(['code' => '4-9100', 'name' => 'Pendapatan Jasa Audit', 'type' => 'REVENUE', 'is_active' => true]);
        $assetCoa = ChartOfAccount::create(['code' => '1-9100', 'name' => 'Bank Syariah Mandiri Uji', 'type' => 'ASSET', 'is_active' => true]);

        $ciRes = $this->actingAs($this->admin)->postJson(route('finance.cost-items.store'), [
            'code' => 'FEE-UJI-01', 'name' => 'Jasa Uji Kepabeanan', 'category' => 'JASA_PPJK',
            'account_id' => $coaRev->id, 'default_unit' => 'DOCUMENT', 'default_price_idr' => 1750000, 'is_taxable_ppn' => true,
        ])->assertOk();
        $ciId = $ciRes->json('data.id');
        $this->actingAs($this->admin)->getJson(route('finance.cost-items.lookup', ['q' => 'FEE-UJI']))->assertOk()->assertJsonFragment(['code' => 'FEE-UJI-01']);
        $this->actingAs($this->admin)->putJson(route('finance.cost-items.update', $ciId), ['code' => 'FEE-UJI-01', 'name' => 'Jasa Uji Kepabeanan Updated', 'category' => 'JASA_PPJK', 'account_id' => $coaRev->id, 'default_unit' => 'DOCUMENT', 'default_price_idr' => 2000000])->assertOk();
        $this->actingAs($this->admin)->deleteJson(route('finance.cost-items.destroy', $ciId))->assertOk();
        $this->assertSoftDeleted('master_cost_items', ['id' => $ciId]);

        $acc = CashBankAccount::create(['name' => 'Bank BNI Giro', 'bank' => 'BNI', 'account_no' => '9988776655', 'coa_account_id' => $assetCoa->id, 'is_active' => true]);
        $this->assertSame($assetCoa->id, AccountingService::getCoaForCashBank($acc));
        $this->actingAs($this->admin)->putJson(route('finance.cash-bank.accounts.update', $acc->id), ['name' => 'Bank BNI Escrow', 'bank' => 'BNI', 'account_no' => '9988776655', 'coa_account_id' => $assetCoa->id])->assertOk();
        $this->actingAs($this->admin)->patchJson(route('finance.cash-bank.accounts.toggle', $acc->id))->assertOk()->assertJson(['is_active' => false]);
        $this->actingAs($this->admin)->deleteJson(route('finance.cash-bank.accounts.destroy', $acc->id))->assertOk();
        $this->assertSoftDeleted('cash_bank_accounts', ['id' => $acc->id]);

        $taxRes = $this->actingAs($this->admin)->postJson(route('finance.tax.rules.store'), ['tax_type' => 'PPN_JASA', 'rate_pct' => 1.2, 'tax_base_description' => 'Test PMK 2026', 'effective_from' => now()->toDateString(), 'regulatory_reference' => 'PMK Test'])->assertOk();
        $ruleId = $taxRes->json('data.id');
        $this->assertEquals(1.2, TaxRule::activeRate('PPN_JASA'));
        $this->actingAs($this->admin)->deleteJson(route('finance.tax.rules.destroy', $ruleId))->assertOk();
        $this->assertSoftDeleted('tax_rules', ['id' => $ruleId]);

        $rateRes = $this->actingAs($this->admin)->postJson(route('finance.tax.exchange-rates.store'), ['kode_valuta' => 'USD', 'nilai_kurs' => 15850, 'tanggal_mulai' => now()->startOfWeek()->toDateString(), 'tanggal_selesai' => now()->endOfWeek()->toDateString(), 'nomor_kmk' => 'KMK-TEST/2026'])->assertOk();
        $this->assertDatabaseHas('ceisa_exchange_rates', ['id' => $rateRes->json('data.id'), 'kode_valuta' => 'USD']);

        $deed = CompanyDeed::create(['deed_number' => 'AKTA-99', 'deed_title' => 'Akta Perubahan Test', 'deed_date' => now()->toDateString(), 'notary_name' => 'Notaris Test SH']);
        $this->actingAs($this->admin)->delete(route('accounting.governance.deeds.destroy', $deed->id))->assertRedirect();
        $this->assertSoftDeleted('company_deeds', ['id' => $deed->id]);

        $budget = AnnualBudget::create(['budget_year' => 2026, 'division' => 'Finance', 'cost_center_name' => 'Audit & Tax', 'planned_amount_idr' => 50000000]);
        $this->actingAs($this->admin)->put(route('accounting.governance.budgets.update', $budget->id), ['budget_year' => 2026, 'division' => 'Finance', 'cost_center_name' => 'Audit & Tax Updated', 'planned_amount_idr' => 75000000])->assertRedirect();
        $this->assertDatabaseHas('annual_budgets', ['id' => $budget->id, 'cost_center_name' => 'Audit & Tax Updated']);

        // =====================================================================
        // MODULE 3: Customs References, BC20/BC30 Dynamic Views & Stage Prerequisites
        // =====================================================================
        $this->seed(CeisaReferenceSeeder::class);
        $this->assertNotEmpty(CeisaReference::options('pelabuhan'));
        $this->assertNotEmpty(CeisaReference::options('incoterm'));
        $this->assertNotEmpty(CeisaReference::options('ukuran_kontainer'));
        $this->assertNotEmpty(CeisaReference::options('fasilitas_tarif'));
        $this->assertNotEmpty(CeisaReference::options('jalur'));
        $this->assertNotEmpty(CeisaReference::options('hold_type'));

        $this->actingAs($this->restrictedUser)->postJson(route('config.references.store'), ['category' => 'pelabuhan', 'code' => 'IDTST', 'name' => 'Pelabuhan Test'])->assertStatus(403);
        $refRes = $this->actingAs($this->admin)->postJson(route('config.references.store'), ['category' => 'pelabuhan', 'code' => 'IDTST', 'name' => 'Pelabuhan Uji Terpadu'])->assertOk();
        $refId = $refRes->json('data.id');
        $this->assertArrayHasKey('IDTST', CeisaReference::options('pelabuhan'));
        $this->actingAs($this->admin)->putJson(route('config.references.update', $refId), ['category' => 'pelabuhan', 'code' => 'IDTST', 'name' => 'Pelabuhan Uji Terpadu Revisi'])->assertOk();
        $this->assertDatabaseHas('ceisa_references', ['id' => $refId, 'name' => 'Pelabuhan Uji Terpadu Revisi']);
        $this->actingAs($this->admin)->patchJson(route('config.references.toggle', $refId))->assertOk()->assertJson(['is_active' => false]);
        $this->actingAs($this->admin)->deleteJson(route('config.references.destroy', $refId))->assertOk();
        $this->assertSoftDeleted('ceisa_references', ['id' => $refId]);

        $this->actingAs($this->admin)->get(route('bc20.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('bc30.create'))->assertOk();

        $preRes = $this->actingAs($this->admin)->postJson(route('core.tracking.prerequisites.store'), [
            'stage_code' => 'P99_AUDIT', 'stage_name' => 'Uji Prasyarat Tahap', 'stage_number' => 12,
            'required_fields_csv' => 'nomor_bl_awb,kode_kantor', 'required_documents_csv' => 'INVOICE,PACKING_LIST',
            'is_approval_required' => true, 'approver_role' => 'R-DOC-SPV',
        ])->assertOk();
        $preId = $preRes->json('data.id');
        $this->assertDatabaseHas('stage_prerequisites', ['id' => $preId, 'stage_code' => 'P99_AUDIT']);
        $this->actingAs($this->admin)->putJson(route('core.tracking.prerequisites.update', $preId), ['stage_name' => 'Uji Prasyarat Tahap Revisi', 'stage_number' => 12, 'required_fields_csv' => 'nomor_bl_awb', 'required_documents_csv' => 'INVOICE'])->assertOk();
        $this->assertDatabaseHas('stage_prerequisites', ['id' => $preId, 'stage_name' => 'Uji Prasyarat Tahap Revisi']);
        $this->actingAs($this->admin)->deleteJson(route('core.tracking.prerequisites.destroy', $preId))->assertOk();
        $this->assertSoftDeleted('stage_prerequisites', ['id' => $preId]);

        // =====================================================================
        // MODULE 4: Dynamic Asset Categories, Holidays, Tax Params, Leaves, Contracts, Email & WA
        // =====================================================================
        $this->actingAs($this->admin)->postJson(route('assets.categories.store'), ['code' => 'COLD_CHAIN', 'label' => 'Pendingin Reefer'])->assertOk();
        $this->assertArrayHasKey('COLD_CHAIN', SystemSetting::get('asset_categories'));

        $this->actingAs($this->admin)->post(route('assets.store'), ['code' => 'AST-RF-01', 'name' => 'Reefer Generator 40ft', 'category' => 'COLD_CHAIN', 'ownership_scope' => 'COMPANY_FACILITY', 'purchase_value' => 85000000, 'useful_life_years' => 8])->assertRedirect();
        $asset = Asset::where('code', 'AST-RF-01')->firstOrFail();
        $this->actingAs($this->admin)->putJson(route('assets.update', $asset->id), ['code' => 'AST-RF-01', 'name' => 'Reefer Generator Updated', 'category' => 'COLD_CHAIN', 'ownership_scope' => 'COMPANY_FACILITY', 'purchase_value' => 90000000])->assertOk();
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'name' => 'Reefer Generator Updated']);
        $this->actingAs($this->admin)->deleteJson(route('assets.destroy', $asset->id))->assertOk();
        $this->assertSoftDeleted('assets', ['id' => $asset->id]);

        $resHol = $this->actingAs($this->admin)->postJson(route('hrm.ops.holidays.store'), ['date' => '2026-08-17', 'name' => 'Hari Kemerdekaan RI', 'kind' => 'NATIONAL', 'is_port_holiday' => true])->assertOk();
        $holId = $resHol->json('data.id');
        $this->assertTrue(app(HrmPolicyCalculator::class)->isHolidayOrSunday(Carbon::parse('2026-08-17')));
        $this->actingAs($this->admin)->deleteJson(route('hrm.ops.holidays.destroy', $holId))->assertOk();
        $this->assertSoftDeleted('holidays', ['id' => $holId]);

        $this->actingAs($this->admin)->postJson(route('hrm.ops.tax-parameters.update'), ['ptkp_rules' => ['TK/0' => 55000000], 'bpjs_kes_cap' => 13000000, 'bpjs_jp_cap' => 10500000, 'biaya_jabatan_max_yr' => 6000000])->assertOk();
        $this->assertEquals(13000000, (int) SystemSetting::get('hrm_bpjs_kes_cap_idr'));

        $emp = Employee::create(['nik' => 'EMP-M4-001', 'full_name' => 'Siti Aminah', 'team' => 'DOC', 'status' => 'ACTIVE']);
        $lbRes = $this->actingAs($this->admin)->postJson(route('hrm.ops.leave-balances.upsert'), ['employee_id' => $emp->id, 'year' => 2026, 'kind' => 'ANNUAL', 'balance' => 14])->assertOk();
        $this->assertDatabaseHas('leave_balances', ['employee_id' => $emp->id, 'balance' => 14]);
        $this->actingAs($this->admin)->deleteJson(route('hrm.ops.leave-balances.destroy', $lbRes->json('data.id')))->assertOk();
        $this->assertSoftDeleted('leave_balances', ['id' => $lbRes->json('data.id')]);

        $ctRes = $this->actingAs($this->admin)->postJson(route('hrm.ops.contracts.store'), ['employee_id' => $emp->id, 'kind' => 'PKWT', 'number' => 'PKWT-2026-99', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31'])->assertOk();
        $this->actingAs($this->admin)->deleteJson(route('hrm.ops.contracts.destroy', $ctRes->json('data.id')))->assertOk();
        $this->assertSoftDeleted('employment_contracts', ['id' => $ctRes->json('data.id')]);

        $this->actingAs($this->restrictedUser)->postJson(route('email-center.accounts.store'), ['code' => 'cs_extra', 'name' => 'CS Extra', 'email_address' => 'cs@genie.test', 'display_name' => 'CS', 'required_permission' => 'crm.view'])->assertStatus(403);
        $accRes = $this->actingAs($this->admin)->postJson(route('email-center.accounts.store'), ['code' => 'marketing', 'name' => 'Marketing & Sales', 'email_address' => 'marketing@genie.test', 'display_name' => 'GENIE Marketing', 'required_permission' => 'crm.view'])->assertOk();
        $accId = $accRes->json('data.id');
        $this->assertDatabaseHas('email_accounts', ['id' => $accId, 'code' => 'marketing']);

        $docTpl = DocumentTemplate::create(['name' => 'Promo Freight', 'code' => 'PROMO_FRT_M4', 'category' => 'EMAIL', 'division' => 'marketing', 'subject' => 'Promo', 'body' => 'Body', 'is_active' => true]);
        $this->actingAs($this->admin)->post(route('email-center.automations.store'), ['name' => 'Auto Marketing', 'source_module' => 'marketing', 'trigger_event' => 'quotation.sent', 'email_account_id' => $accId, 'template_id' => $docTpl->id, 'recipient_mode' => 'entity_contact'])->assertRedirect();
        $rule = EmailAutomationRule::where('source_module', 'marketing')->firstOrFail();
        $this->actingAs($this->admin)->putJson(route('email-center.automations.update', $rule->id), ['name' => 'Auto Marketing V2', 'source_module' => 'marketing', 'trigger_event' => 'quotation.sent', 'email_account_id' => $accId, 'template_id' => $docTpl->id, 'recipient_mode' => 'entity_contact', 'rate_limit_per_hour' => 30])->assertOk();
        $this->actingAs($this->admin)->deleteJson(route('email-center.automations.destroy', $rule->id))->assertOk();
        $this->assertSoftDeleted('email_automation_rules', ['id' => $rule->id]);

        $this->actingAs($this->admin)->deleteJson(route('email-center.accounts.destroy', $accId))->assertOk();
        $this->assertSoftDeleted('email_accounts', ['id' => $accId]);

        $waTpl = CrmTemplate::create(['name' => 'sppb_notif_m4', 'language' => 'id', 'category' => 'UTILITY', 'body' => 'SPPB terbit!', 'meta_status' => 'APPROVED']);
        $this->actingAs($this->admin)->putJson(route('whatsapp.templates.update', $waTpl->id), ['name' => 'sppb_notif_m4', 'category' => 'UTILITY', 'body' => 'SPPB terbit diperbarui!'])->assertOk();
        $this->actingAs($this->admin)->deleteJson(route('whatsapp.templates.destroy', $waTpl->id))->assertOk();
        $this->assertSoftDeleted('crm_templates', ['id' => $waTpl->id]);
    }
}
