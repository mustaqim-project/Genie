<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CentralizedSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_centralized_settings_page_renders_feature_modules_tab_and_quick_links(): void
    {
        $response = $this->actingAs($this->admin)->get(route('setting.index', ['tab' => 'feature_modules']));

        $response->assertStatus(200);
        $response->assertViewHas('featureSettings');
        $response->assertSee('Pengaturan Modul &amp; Fitur', false);
        $response->assertSee('Pusat Pengaturan Modul Bisnis Enterprise');
    }

    public function test_admin_can_save_centralized_feature_settings(): void
    {
        $response = $this->actingAs($this->admin)->post(route('setting.features.update'), [
            'core_auto_dedup_items' => '1',
            'core_block_duplicate_bl' => '1',
            'core_default_free_time_days' => 10,
            'core_ai_extraction_enabled' => '1',
            'sales_geofence_radius_m' => 250,
            'sales_ping_interval_sec' => 45,
            'hrm_allow_field_attendance' => '1',
            'hrm_block_mock_gps' => '1',
            'hrm_grace_period_minutes' => 20,
            'hrm_payroll_auto_journal' => '1',
            'finance_default_payment_terms_days' => 45,
            'finance_ppn_rate_pct' => 11.0,
            'finance_auto_lock_closed_period' => '1',
            'crm_surat_kuasa_min_days' => 30,
            'crm_max_discount_without_approval_pct' => 12.5,
        ]);

        $response->assertRedirect(route('setting.index', ['tab' => 'feature_modules']));

        $this->assertEquals(10, SystemSetting::get('core_default_free_time_days'));
        $this->assertEquals(250, SystemSetting::get('sales_geofence_radius_m'));
        $this->assertEquals(45, SystemSetting::get('finance_default_payment_terms_days'));
        $this->assertEquals(12.5, SystemSetting::get('crm_max_discount_without_approval_pct'));
        $this->assertTrue((bool) SystemSetting::get('core_auto_dedup_items'));
    }
}
