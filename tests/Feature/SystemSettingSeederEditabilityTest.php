<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\CompanyProfile;
use App\Support\SystemParameterCatalog;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemSettingSeederEditabilityTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_settings_parameters_tab_displays_all_11_seeder_entries_without_leaking_secrets(): void
    {
        $this->seed(SystemSettingSeeder::class);

        $response = $this->actingAs($this->admin)->get(route('setting.index', ['tab' => 'parameters']));
        $response->assertOk();

        foreach (SystemParameterCatalog::keys() as $key) {
            $response->assertSee($key, false);
        }

        // Plaintext secret token and enc:: ciphertext must never appear in HTML DOM
        $response->assertDontSee('GENIE_WHATSAPP_SECURE_TOKEN_2026', false);
        $response->assertDontSee('enc::', false);
    }

    public function test_all_11_seeded_parameters_can_be_edited_via_structured_form_and_json_mode(): void
    {
        $this->seed(SystemSettingSeeder::class);

        // 1. ceisa_mock_manifest_inward
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'ceisa',
            'key' => 'ceisa_mock_manifest_inward',
            'input_mode' => 'form',
            'fields' => [
                'nomor_bc11_default' => '998877',
                'nama_kapal' => 'MV GENIE STAR',
                'voyage_no' => 'V-99',
                'pelabuhan_muat' => 'SGSIN',
                'pelabuhan_bongkar' => 'IDSUB',
                'pos_bc11' => '0012',
                'subpos_bc11' => '0001',
                'subsubpos_bc11' => '0000',
                'jumlah_kemasan' => '250',
                'jenis_kemasan' => 'CT',
                'berat_bruto' => '12345.75',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']))->assertSessionHasNoErrors();

        $mInward = SystemSetting::get('ceisa_mock_manifest_inward');
        $this->assertSame('MV GENIE STAR', $mInward['nama_kapal']);
        $this->assertSame(250, $mInward['jumlah_kemasan']);
        $this->assertSame(12345.75, $mInward['berat_bruto']);

        // 2. ceisa_mock_tps_gate_out
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'ceisa',
            'key' => 'ceisa_mock_tps_gate_out',
            'input_mode' => 'form',
            'fields' => [
                'status_gate' => 'GATE_OUT_VERIFIED',
                'nama_tps' => 'JICT TERMINAL',
                'lokasi_tps' => 'IDTPP02',
                'nomor_truk' => 'B 1234 GEN',
                'keterangan' => 'Kontainer keluar JICT',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $this->assertSame('JICT TERMINAL', SystemSetting::get('ceisa_mock_tps_gate_out')['nama_tps']);

        // 3. ceisa_mock_response_template (boolean false checkbox)
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'ceisa',
            'key' => 'ceisa_mock_response_template',
            'input_mode' => 'form',
            'fields' => [
                'kode_status_default' => '201',
                'keterangan_status' => 'Status custom',
                'id_header_prefix' => 'abc12345',
                'auto_generate_sppb' => '0',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $respTpl = SystemSetting::get('ceisa_mock_response_template');
        $this->assertSame('201', $respTpl['kode_status_default']);
        $this->assertFalse($respTpl['auto_generate_sppb']);

        // 4. accounting_initial_balance_config
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'accounting',
            'key' => 'accounting_initial_balance_config',
            'input_mode' => 'form',
            'fields' => [
                'bca_balance' => '500000000',
                'mandiri_balance' => '400000000',
                'kas_kecil_balance' => '25000000',
                'bca_coa' => '1110-01',
                'mandiri_coa' => '1110-02',
                'kas_kecil_coa' => '1100-01',
                'equity_coa' => '3100-01',
                'description' => 'Modal Awal Update',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $this->assertSame(500000000, SystemSetting::get('accounting_initial_balance_config')['bca_balance']);

        // 5. demurrage_threshold_config (alert_days comma list + booleans)
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'shipment',
            'key' => 'demurrage_threshold_config',
            'input_mode' => 'form',
            'fields' => [
                'alert_days' => '5, 3, 1',
                'default_free_time_days' => '10',
                'daily_penalty_rate_20ft' => '550000',
                'daily_penalty_rate_40ft' => '850000',
                'notify_email_pic' => '1',
                'notify_wa_client' => '0',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $dem = SystemSetting::get('demurrage_threshold_config');
        $this->assertSame([5, 3, 1], $dem['alert_days']);
        $this->assertSame(10, $dem['default_free_time_days']);
        $this->assertTrue($dem['notify_email_pic']);
        $this->assertFalse($dem['notify_wa_client']);

        // 6. tax_pph21_parameters (nested brackets incl null top tier)
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'tax',
            'key' => 'tax_pph21_parameters',
            'input_mode' => 'form',
            'fields' => [
                'brackets' => [
                    ['max' => '65000000', 'rate' => '0.05'],
                    ['max' => '250000000', 'rate' => '0.15'],
                    ['max' => '500000000', 'rate' => '0.25'],
                    ['max' => '5000000000', 'rate' => '0.30'],
                    ['max' => '', 'rate' => '0.35'],
                ],
                'biaya_jabatan_rate' => '0.05',
                'max_biaya_jabatan_tahunan' => '6500000',
                'max_biaya_jabatan_bulanan' => '550000',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $pph21 = SystemSetting::get('tax_pph21_parameters');
        $this->assertSame(65000000, $pph21['brackets'][0]['max']);
        $this->assertNull($pph21['brackets'][4]['max']);
        $this->assertSame(0.35, $pph21['brackets'][4]['rate']);

        // 7. tax_ptkp_rules (also when submitted under group 'hrm')
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'hrm',
            'key' => 'tax_ptkp_rules',
            'input_mode' => 'form',
            'fields' => [
                'TK/0' => '60000000',
                'TK/1' => '64500000',
                'TK/2' => '69000000',
                'TK/3' => '73500000',
                'K/0' => '64500000',
                'K/1' => '69000000',
                'K/2' => '73500000',
                'K/3' => '78000000',
                'tanggungan_tambahan' => '4500000',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $this->assertSame(60000000, SystemSetting::get('tax_ptkp_rules')['TK/0']);

        // 8. shipment_tariff_estimates
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'shipment',
            'key' => 'shipment_tariff_estimates',
            'input_mode' => 'form',
            'fields' => [
                'pnbp_import_standard' => '300000',
                'pnbp_export_standard' => '150000',
                'survey_behandle_standard' => '900000',
                'do_release_admin_fee' => '400000',
                'minimum_escrow_buffer' => '7500000',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $this->assertSame(7500000, SystemSetting::get('shipment_tariff_estimates')['minimum_escrow_buffer']);

        // 9. whatsapp_meta_config (keeps secret when blank, rejects SSRF, blocks non-SuperAdmin)
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'crm',
            'key' => 'whatsapp_meta_config',
            'input_mode' => 'form',
            'fields' => [
                'api_version' => 'v20.0',
                'base_url' => 'https://graph.facebook.com',
                'phone_number_id' => '999888777',
                'waba_id' => 'WABA-NEW',
                'default_sender_name' => 'GENIE Desk',
                'webhook_verify_token' => '',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $waCfg = SystemSetting::get('whatsapp_meta_config');
        $this->assertSame('v20.0', $waCfg['api_version']);
        $this->assertSame('999888777', $waCfg['phone_number_id']);
        $this->assertSame('GENIE_WHATSAPP_SECURE_TOKEN_2026', $waCfg['webhook_verify_token']);

        // 10. company_profile (syncs CompanyProfile::get())
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'company',
            'key' => 'company_profile',
            'input_mode' => 'form',
            'fields' => [
                'name' => 'PT AGUNG TRANS SOLUSINDO MANDIRI',
                'brand_name' => 'GENIE PRO',
                'npwp' => '09.999.888.7-034.000',
                'nib' => '9120009998887',
                'ppjk_license_no' => 'KEP-999/BC.01/2026',
                'kode_kantor_default' => '070100',
                'phone' => '021-99887766',
                'email' => 'ops@agungtranssolusindo.co.id',
                'address' => 'Jl. Tanjung Priok Raya No. 10',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $cp = CompanyProfile::get();
        $this->assertSame('PT AGUNG TRANS SOLUSINDO MANDIRI', $cp['name']);
        $this->assertSame('09.999.888.7-034.000', $cp['npwp']);
        $this->assertSame('070100', config('ceisa.company.default_kode_kantor'));

        // 11. template_do_request (form lines mode + JSON mode compatibility)
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'template',
            'key' => 'template_do_request',
            'input_mode' => 'form',
            'fields' => [
                'company_name' => 'PT AGUNG TRANS SOLUSINDO',
                'company_subtitle' => "Line 1\nLine 2",
                'letter_prefix' => 'ATS/DO-NEW',
                'lampiran' => 'B/L Asli & Bukti Bayar',
                'perihal' => 'Permohonan Rilis DO Custom',
                'salam_pembuka' => 'Dengan hormat,',
                'paragraf_pembuka' => 'Paragraf pembuka custom',
                'lampiran_items' => "Item Lampiran A\nItem Lampiran B\n",
                'instruksi_rilis' => 'Kirim ke email DO',
                'paragraf_penutup' => 'Terima kasih.',
                'signer_name' => 'BUDI SANTOSO',
                'signer_title' => 'DO Manager',
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));
        $doTpl = SystemSetting::get('template_do_request');
        $this->assertSame(['Item Lampiran A', 'Item Lampiran B'], $doTpl['lampiran_items']);
        $this->assertSame('BUDI SANTOSO', $doTpl['signer_name']);

        // JSON fallback mode (e.g. pdf/do_request modal) must also still work cleanly
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'group' => 'template',
            'key' => 'template_do_request',
            'value' => json_encode(array_merge($doTpl, ['letter_prefix' => 'ATS/DO-JSON'])),
        ])->assertRedirect();
        $this->assertSame('ATS/DO-JSON', SystemSetting::get('template_do_request')['letter_prefix']);
    }

    public function test_non_superadmin_with_system_configure_cannot_edit_whatsapp_meta_config_or_ssrf_urls(): void
    {
        $this->seed(SystemSettingSeeder::class);

        $cfgRole = Role::firstOrCreate(['code' => 'R-CFG-STAFF'], ['name' => 'System Config Staff']);
        $perm = Permission::firstOrCreate(['code' => 'setting.system.configure'], ['name' => 'setting.system.configure', 'module' => 'Setting']);
        $cfgRole->permissions()->sync([$perm->id]);

        $staff = User::factory()->create(['is_active' => true]);
        $staff->roles()->sync([$cfgRole->id]);

        // Non-SuperAdmin can edit standard business parameter like template_do_request
        $this->actingAs($staff)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'template',
            'key' => 'template_do_request',
            'input_mode' => 'form',
            'fields' => ['letter_prefix' => 'ATS/STAFF'],
        ])->assertRedirect(route('setting.index', ['tab' => 'parameters']));

        // Non-SuperAdmin cannot edit whatsapp_meta_config
        $this->actingAs($staff)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'crm',
            'key' => 'whatsapp_meta_config',
            'input_mode' => 'form',
            'fields' => ['base_url' => 'https://graph.facebook.com'],
        ])->assertStatus(403);

        // SSRF check blocks internal URL even for SuperAdmin
        $this->actingAs($this->admin)->post(route('setting.parameters.update'), [
            'redirect_tab' => 'parameters',
            'group' => 'crm',
            'key' => 'whatsapp_meta_config',
            'input_mode' => 'form',
            'fields' => [
                'base_url' => 'http://127.0.0.1:8080/internal',
            ],
        ])->assertSessionHasErrors('value');
    }
}
