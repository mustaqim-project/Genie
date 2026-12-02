<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CrmTemplate;
use App\Models\DocumentTemplate;
use App\Models\EmailAccount;
use App\Models\EmailAutomationRule;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Hrm\HrmPolicyCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterHrmAssetsCommsCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $restrictedUser;

    protected function setUp(): void
    {
        parent::setUp();

        $admRole = Role::firstOrCreate(['code' => 'R-ADM-M4'], ['name' => 'Admin M4']);
        $fldRole = Role::firstOrCreate(['code' => 'R-FLD-M4'], ['name' => 'Restricted M4']);

        foreach (['hrm.view', 'hrm.manage', 'crm.view', 'crm.manage', 'setting.view', 'setting.manage'] as $code) {
            $perm = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'M4']);
            $admRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->roles()->sync([$admRole->id]);

        $this->restrictedUser = User::factory()->create(['is_active' => true]);
        $this->restrictedUser->roles()->sync([$fldRole->id]);
    }

    public function test_asset_crud_and_dynamic_categories(): void
    {
        // Tambah kategori aset dinamis baru
        $this->actingAs($this->admin)
            ->postJson(route('assets.categories.store'), ['code' => 'COLD_CHAIN', 'label' => 'Pendingin Reefer'])
            ->assertOk();

        $this->assertArrayHasKey('COLD_CHAIN', SystemSetting::get('asset_categories'));

        $this->actingAs($this->admin)
            ->post(route('assets.store'), [
                'code' => 'AST-RF-01',
                'name' => 'Reefer Generator 40ft',
                'category' => 'COLD_CHAIN',
                'ownership_scope' => 'COMPANY_FACILITY',
                'purchase_value' => 85000000,
                'useful_life_years' => 8,
            ])
            ->assertRedirect();

        $asset = Asset::where('code', 'AST-RF-01')->firstOrFail();

        $this->actingAs($this->admin)
            ->putJson(route('assets.update', $asset->id), [
                'code' => 'AST-RF-01',
                'name' => 'Reefer Generator Updated',
                'category' => 'COLD_CHAIN',
                'ownership_scope' => 'COMPANY_FACILITY',
                'purchase_value' => 90000000,
            ])
            ->assertOk();

        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'name' => 'Reefer Generator Updated']);

        $this->actingAs($this->admin)
            ->deleteJson(route('assets.destroy', $asset->id))
            ->assertOk();
        $this->assertSoftDeleted('assets', ['id' => $asset->id]);
    }

    public function test_holidays_tax_params_leave_balance_and_contract_crud(): void
    {
        $resHol = $this->actingAs($this->admin)
            ->postJson(route('hrm.ops.holidays.store'), [
                'date' => '2026-08-17',
                'name' => 'Hari Kemerdekaan RI',
                'kind' => 'NATIONAL',
                'is_port_holiday' => true,
            ])
            ->assertOk();

        $holId = $resHol->json('data.id');
        $calc = app(HrmPolicyCalculator::class);
        $this->assertTrue($calc->isHolidayOrSunday(Carbon::parse('2026-08-17')));

        $this->actingAs($this->admin)
            ->deleteJson(route('hrm.ops.holidays.destroy', $holId))
            ->assertOk();
        $this->assertSoftDeleted('holidays', ['id' => $holId]);

        // Tax / BPJS Parameters
        $this->actingAs($this->admin)
            ->postJson(route('hrm.ops.tax-parameters.update'), [
                'ptkp_rules' => ['TK/0' => 55000000],
                'bpjs_kes_cap' => 13000000,
                'bpjs_jp_cap' => 10500000,
                'biaya_jabatan_max_yr' => 6000000,
            ])
            ->assertOk();
        $this->assertEquals(13000000, (int) SystemSetting::get('hrm_bpjs_kes_cap_idr'));

        // Employee Contract & Leave Balance CRUD
        $emp = Employee::create([
            'nik' => 'EMP-M4-001',
            'full_name' => 'Siti Aminah',
            'team' => 'DOC',
            'status' => 'ACTIVE',
        ]);

        $lbRes = $this->actingAs($this->admin)
            ->postJson(route('hrm.ops.leave-balances.upsert'), [
                'employee_id' => $emp->id,
                'year' => 2026,
                'kind' => 'ANNUAL',
                'balance' => 14,
            ])
            ->assertOk();
        $this->assertDatabaseHas('leave_balances', ['employee_id' => $emp->id, 'balance' => 14]);
        $this->actingAs($this->admin)->deleteJson(route('hrm.ops.leave-balances.destroy', $lbRes->json('data.id')))->assertOk();
        $this->assertSoftDeleted('leave_balances', ['id' => $lbRes->json('data.id')]);

        $ctRes = $this->actingAs($this->admin)
            ->postJson(route('hrm.ops.contracts.store'), [
                'employee_id' => $emp->id,
                'kind' => 'PKWT',
                'number' => 'PKWT-2026-99',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
            ])
            ->assertOk();
        $this->actingAs($this->admin)->deleteJson(route('hrm.ops.contracts.destroy', $ctRes->json('data.id')))->assertOk();
        $this->assertSoftDeleted('employment_contracts', ['id' => $ctRes->json('data.id')]);
    }

    public function test_unlimited_email_account_automation_and_whatsapp_template_crud(): void
    {
        // RBAC check
        $this->actingAs($this->restrictedUser)
            ->postJson(route('email-center.accounts.store'), [
                'code' => 'cs_extra',
                'name' => 'CS Extra',
                'email_address' => 'cs@genie.test',
                'display_name' => 'CS',
                'required_permission' => 'crm.view',
            ])
            ->assertStatus(403);

        // Tambah akun email divisi baru di luar 5 default
        $accRes = $this->actingAs($this->admin)
            ->postJson(route('email-center.accounts.store'), [
                'code' => 'marketing',
                'name' => 'Marketing & Sales',
                'email_address' => 'marketing@genie.test',
                'display_name' => 'GENIE Marketing',
                'required_permission' => 'crm.view',
            ])
            ->assertOk();

        $accId = $accRes->json('data.id');
        $this->assertDatabaseHas('email_accounts', ['id' => $accId, 'code' => 'marketing']);

        $docTpl = DocumentTemplate::create([
            'name' => 'Promo Freight',
            'code' => 'PROMO_FRT_M4',
            'category' => 'EMAIL',
            'division' => 'marketing',
            'subject' => 'Promo',
            'body' => 'Body',
            'is_active' => true,
        ]);

        // Automation Rule create + update + soft delete
        $this->actingAs($this->admin)
            ->post(route('email-center.automations.store'), [
                'name' => 'Auto Marketing',
                'source_module' => 'marketing',
                'trigger_event' => 'quotation.sent',
                'email_account_id' => $accId,
                'template_id' => $docTpl->id,
                'recipient_mode' => 'entity_contact',
            ])
            ->assertRedirect();

        $rule = EmailAutomationRule::where('source_module', 'marketing')->firstOrFail();

        $this->actingAs($this->admin)
            ->putJson(route('email-center.automations.update', $rule->id), [
                'name' => 'Auto Marketing V2',
                'source_module' => 'marketing',
                'trigger_event' => 'quotation.sent',
                'email_account_id' => $accId,
                'template_id' => $docTpl->id,
                'recipient_mode' => 'entity_contact',
                'rate_limit_per_hour' => 30,
            ])
            ->assertOk();

        $this->actingAs($this->admin)
            ->deleteJson(route('email-center.automations.destroy', $rule->id))
            ->assertOk();
        $this->assertSoftDeleted('email_automation_rules', ['id' => $rule->id]);

        $this->actingAs($this->admin)
            ->deleteJson(route('email-center.accounts.destroy', $accId))
            ->assertOk();
        $this->assertSoftDeleted('email_accounts', ['id' => $accId]);

        // WhatsApp Template update + toggle + soft delete
        $waTpl = CrmTemplate::create([
            'name' => 'sppb_notif_m4',
            'language' => 'id',
            'category' => 'UTILITY',
            'body' => 'SPPB terbit!',
            'meta_status' => 'APPROVED',
        ]);

        $this->actingAs($this->admin)
            ->putJson(route('whatsapp.templates.update', $waTpl->id), [
                'name' => 'sppb_notif_m4',
                'category' => 'UTILITY',
                'body' => 'SPPB terbit diperbarui!',
            ])
            ->assertOk();

        $this->actingAs($this->admin)
            ->deleteJson(route('whatsapp.templates.destroy', $waTpl->id))
            ->assertOk();
        $this->assertSoftDeleted('crm_templates', ['id' => $waTpl->id]);
    }
}
