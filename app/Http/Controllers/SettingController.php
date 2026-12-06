<?php

namespace App\Http\Controllers;

use App\Models\CeisaApiLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Hash;

class SettingController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:setting.view', only: ['index']),
            new Middleware('permission:setting.manage', except: ['index']),
        ];
    }

    public function index()
    {
        $users = User::with('roles')->latest()->paginate(10);
        $roles = Role::with('permissions', 'users')->get();
        $permissions = Permission::all()->groupBy('module');
        $config = config('ceisa');
        $logs = CeisaApiLog::latest()->take(10)->get();

        $waSetting = \App\Models\WhatsappSetting::current();

        $socialAccounts = \App\Models\SocialMediaAccount::all();
        $kantorList = config('ceisa.kantor_pabean', []);
        $settings = \App\Models\SystemSetting::getAllGrouped();

        $featureSettings = [
            'core_auto_dedup_items' => (bool) ($settings['core_auto_dedup_items'] ?? true),
            'core_block_duplicate_bl' => (bool) ($settings['core_block_duplicate_bl'] ?? true),
            'core_default_free_time_days' => (int) ($settings['core_default_free_time_days'] ?? 7),
            'core_ai_extraction_enabled' => (bool) ($settings['core_ai_extraction_enabled'] ?? true),
            'document_require_review_approval' => (bool) ($settings['document_require_review_approval'] ?? false),
            'sales_geofence_radius_m' => (int) ($settings['sales_geofence_radius_m'] ?? 200),
            'sales_ping_interval_sec' => (int) ($settings['sales_ping_interval_sec'] ?? 30),
            'hrm_allow_field_attendance' => (bool) ($settings['hrm_allow_field_attendance'] ?? true),
            'hrm_block_mock_gps' => (bool) ($settings['hrm_block_mock_gps'] ?? true),
            'hrm_grace_period_minutes' => (int) ($settings['hrm_grace_period_minutes'] ?? 15),
            'hrm_late_fine_per_10m_idr' => (int) ($settings['hrm_late_fine_per_10m_idr'] ?? 5000),
            'hrm_cutoff_day' => (int) ($settings['hrm_cutoff_day'] ?? 25),
            'hrm_saturday_end_time' => (string) ($settings['hrm_saturday_end_time'] ?? '12:00'),
            'hrm_saturday_incentive_idr' => (int) ($settings['hrm_saturday_incentive_idr'] ?? 50000),
            'hrm_overtime_hourly_idr' => (int) ($settings['hrm_overtime_hourly_idr'] ?? 10000),
            'hrm_overtime_meal_idr' => (int) ($settings['hrm_overtime_meal_idr'] ?? 15000),
            'hrm_payroll_auto_journal' => (bool) ($settings['hrm_payroll_auto_journal'] ?? true),
            'finance_default_payment_terms_days' => (int) ($settings['finance_default_payment_terms_days'] ?? 30),
            'finance_ppn_rate_pct' => (float) ($settings['finance_ppn_rate_pct'] ?? 11.0),
            'finance_ppn_jasa_rate_pct' => (float) ($settings['finance_ppn_jasa_rate_pct'] ?? 1.1),
            'finance_pph23_rate_pct' => (float) ($settings['finance_pph23_rate_pct'] ?? 2.0),
            'finance_pph_final_rate_pct' => (float) ($settings['finance_pph_final_rate_pct'] ?? 0.5),
            'finance_auto_lock_closed_period' => (bool) ($settings['finance_auto_lock_closed_period'] ?? true),
            'crm_surat_kuasa_min_days' => (int) ($settings['crm_surat_kuasa_min_days'] ?? 30),
            'crm_max_discount_without_approval_pct' => (float) ($settings['crm_max_discount_without_approval_pct'] ?? 10.0),
            'google_calendar_client_id' => (string) ($settings['google_calendar_client_id'] ?? ''),
            'google_calendar_client_secret' => (string) ($settings['google_calendar_client_secret'] ?? ''),
            'radar_ais_provider' => (string) ($settings['radar_ais_provider'] ?? config('services.radar.ais_provider', 'openwaters')),
            'radar_ais_api_url' => (string) ($settings['radar_ais_api_url'] ?? config('services.radar.ais_api_url', '')),
            'radar_ais_api_key' => (string) ($settings['radar_ais_api_key'] ?? config('services.radar.ais_api_key', '')),
            'radar_flight_api_url' => (string) ($settings['radar_flight_api_url'] ?? config('services.radar.flight_api_url', '')),
            'radar_flight_api_key' => (string) ($settings['radar_flight_api_key'] ?? config('services.radar.flight_api_key', '')),
            'radar_opensky_username' => (string) ($settings['radar_opensky_username'] ?? config('services.radar.opensky_username', '')),
            'radar_opensky_password' => (string) ($settings['radar_opensky_password'] ?? config('services.radar.opensky_password', '')),
        ];

        return view('settings.index', compact(
            'users',
            'roles',
            'permissions',
            'config',
            'logs',
            'waSetting',
            'socialAccounts',
            'kantorList',
            'settings',
            'featureSettings'
        ));
    }

    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'role_id' => 'required|exists:roles,id',
            'phone' => 'nullable|string|max:20',
            'job_title' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'],
            'job_title' => $validated['job_title'],
            'department' => $validated['department'],
            'is_active' => true,
        ]);

        $user->roles()->sync([$validated['role_id']]);

        return back()->with('success', "Pengguna {$user->name} berhasil ditambahkan dengan peran terkait.");
    }

    public function updateUser(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'role_id' => 'required|exists:roles,id',
            'phone' => 'nullable|string|max:20',
            'job_title' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'job_title' => $validated['job_title'],
            'department' => $validated['department'],
        ]);

        $user->roles()->sync([$validated['role_id']]);

        return back()->with('success', "Data pengguna {$user->name} berhasil diperbarui.");
    }

    public function updateUserRole(Request $request, User $user)
    {
        $request->validate([
            'role_id' => 'required|exists:roles,id',
        ]);

        $user->roles()->sync([$request->role_id]);

        return back()->with('success', "Peran pengguna {$user->name} berhasil diperbarui.");
    }

    public function toggleUserStatus(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang aktif.');
        }

        if ($user->email === 'admin@agungtrans.co.id') {
            return back()->with('error', 'Akun Administrator Utama tidak boleh dinonaktifkan.');
        }

        $user->update([
            'is_active' => !$user->is_active,
        ]);

        $statusStr = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';
        return back()->with('success', "Status akun {$user->name} berhasil {$statusStr}.");
    }

    public function resetUserPassword(Request $request, User $user)
    {
        $request->validate([
            'password' => 'required|string|min:8',
        ]);

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return back()->with('success', "Kata sandi untuk pengguna {$user->name} berhasil diatur ulang.");
    }

    public function destroyUser(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if ($user->email === 'admin@agungtrans.co.id') {
            return back()->with('error', 'Akun Administrator Sistem utama tidak dapat dihapus.');
        }

        $name = $user->name;
        $user->roles()->detach();
        $user->delete();

        return back()->with('success', "Pengguna {$name} berhasil dihapus dari sistem.");
    }

    public function updateRolePermissions(Request $request, Role $role)
    {
        $permissionIds = $request->input('permissions', []);
        $role->permissions()->sync($permissionIds);
        $count = count($permissionIds);

        return back()->with('success', "Matriks hak akses untuk peran [{$role->code}] {$role->name} berhasil diperbarui ({$count} izin aktif).");
    }

    /**
     * Update WhatsApp Meta WABA Settings from Centralized Settings Hub.
     */
    public function updateWaSettings(Request $request)
    {
        $validated = $request->validate([
            'display_phone_number' => 'required|string|max:50',
            'verified_name' => 'required|string|max:150',
            'phone_number_id' => 'nullable|string|max:100',
            'waba_id' => 'nullable|string|max:100',
            'access_token' => 'nullable|string',
            'webhook_verify_token' => 'nullable|string|max:100',
        ]);

        $setting = \App\Models\WhatsappSetting::first() ?? new \App\Models\WhatsappSetting();
        $setting->display_phone_number = $validated['display_phone_number'];
        $setting->verified_name = $validated['verified_name'];
        if (!empty($validated['phone_number_id'])) $setting->phone_number_id = $validated['phone_number_id'];
        if (!empty($validated['waba_id'])) $setting->waba_id = $validated['waba_id'];
        if (!empty($validated['access_token'])) $setting->access_token = $validated['access_token'];
        if (!empty($validated['webhook_verify_token'])) $setting->webhook_verify_token = $validated['webhook_verify_token'];

        $setting->auto_send_sppb = $request->has('auto_send_sppb');
        $setting->auto_send_npe = $request->has('auto_send_npe');
        $setting->auto_send_do = $request->has('auto_send_do');
        $setting->auto_send_billing = $request->has('auto_send_billing');
        $setting->is_connected = true;
        $setting->save();

        return redirect()->route('setting.index', ['tab' => 'waba'])
            ->with('success', 'Konfigurasi WhatsApp Meta WABA resmi perusahaan berhasil disimpan.');
    }

    /**
     * Hubungkan Akun Media Sosial Resmi Baru dari Menu Setting.
     */
    public function connectSocialAccount(Request $request)
    {
        $validated = $request->validate([
            'platform' => 'required|string|in:linkedin,instagram,facebook,tiktok,youtube',
            'account_name' => 'required|string|max:150',
            'username' => 'required|string|max:100',
        ]);

        \App\Models\SocialMediaAccount::updateOrCreate(
            ['platform' => $validated['platform']],
            [
                'account_id' => 'acc_' . \Illuminate\Support\Str::random(12),
                'account_name' => $validated['account_name'],
                'username' => ltrim($validated['username'], '@'),
                'status' => 'active',
                'followers_count' => 0,
                'metadata' => ['connected_at' => now()->toIso8601String()],
            ]
        );

        return redirect()->route('setting.index', ['tab' => 'social'])
            ->with('success', "Akun " . strtoupper($validated['platform']) . " resmi berhasil dihubungkan ke sistem.");
    }

    /**
     * Putuskan Akun Media Sosial dari Menu Setting.
     */
    public function disconnectSocialAccount($id)
    {
        $account = \App\Models\SocialMediaAccount::findOrFail($id);
        $account->update(['status' => 'disconnected']);

        return redirect()->route('setting.index', ['tab' => 'social'])
            ->with('success', "Koneksi akun {$account->account_name} ({$account->platform}) telah dinonaktifkan.");
    }

    /**
     * Simpan Pengaturan Gateway CEISA 4.0 dan Profil Entitas DJBC ke Basis Data (Tanpa .env)
     */
    public function updateCeisaSettings(Request $request)
    {
        $validated = $request->validate([
            // Environment & Gateway
            'ceisa_mode' => 'required|in:sandbox,production',
            'ceisa_base_url' => 'required|url',
            'ceisa_auth_url' => 'required|url',
            'ceisa_refresh_token_url' => 'nullable|url',
            'ceisa_username' => 'required|string|max:100',
            'ceisa_password' => 'nullable|string|max:100',
            'ceisa_api_key' => 'required|string|max:100',
            'ceisa_application_id' => 'nullable|string|max:100',
            'ceisa_whatsapp_no' => 'nullable|string|max:50',
            'ceisa_webhook_secret' => 'nullable|string|max:150',
            'ceisa_read_only' => 'nullable|boolean',

            // Profil Perusahaan
            'company_name' => 'required|string|max:200',
            'company_nib' => 'required|string|max:50',
            'company_npwp' => 'required|string|max:50',
            'company_address' => 'required|string|max:500',
            'company_kode_kantor' => 'required|string|max:20',
            'company_id_perusahaan' => 'required|string|max:20',
        ]);

        $mockMode = $validated['ceisa_mode'] === 'sandbox' ? '1' : '0';

        \App\Models\SystemSetting::set('ceisa_env', $validated['ceisa_mode'], 'ceisa', 'Lingkungan CEISA 4.0');
        \App\Models\SystemSetting::set('ceisa_mock_mode', $mockMode, 'ceisa', 'Mode Mock Simulator');
        \App\Models\SystemSetting::set('ceisa_base_url', $validated['ceisa_base_url'], 'ceisa', 'Base URL Gateway DJBC');
        \App\Models\SystemSetting::set('ceisa_auth_url', $validated['ceisa_auth_url'], 'ceisa', 'Auth Login URL DJBC');
        if (!empty($validated['ceisa_refresh_token_url'])) {
            \App\Models\SystemSetting::set('ceisa_refresh_token_url', $validated['ceisa_refresh_token_url'], 'ceisa', 'Refresh Token URL');
        }
        \App\Models\SystemSetting::set('ceisa_username', $validated['ceisa_username'], 'ceisa', 'Username API DJBC');
        if (!empty($validated['ceisa_password'])) {
            \App\Models\SystemSetting::set('ceisa_password', $validated['ceisa_password'], 'ceisa', 'Password API DJBC');
        }
        \App\Models\SystemSetting::set('ceisa_api_key', $validated['ceisa_api_key'], 'ceisa', 'API Key Resmi DJBC');
        \App\Models\SystemSetting::set('ceisa_application_id', $validated['ceisa_application_id'] ?? '', 'ceisa', 'Application ID Resmi DJBC');
        \App\Models\SystemSetting::set('ceisa_whatsapp_no', $validated['ceisa_whatsapp_no'] ?? '', 'ceisa', 'Nomor WhatsApp Notifikasi DJBC');
        \App\Models\SystemSetting::set('ceisa_webhook_secret', $validated['ceisa_webhook_secret'] ?? '', 'ceisa', 'Secret Token Verifikasi Webhook Callback CEISA');
        \App\Models\SystemSetting::set('ceisa_read_only', $request->boolean('ceisa_read_only') ? '1' : '0', 'ceisa', 'Mode Tarik Data Saja (Blokir Kirim ke CEISA)');

        \App\Models\SystemSetting::set('company_name', $validated['company_name'], 'company', 'Nama Resmi Perusahaan');
        \App\Models\SystemSetting::set('company_nib', $validated['company_nib'], 'company', 'Nomor Induk Berusaha');
        \App\Models\SystemSetting::set('company_npwp', $validated['company_npwp'], 'company', 'NPWP 15/16 Digit');
        \App\Models\SystemSetting::set('company_address', $validated['company_address'], 'company', 'Alamat Resmi Sesuai NIB');
        \App\Models\SystemSetting::set('company_kode_kantor', $validated['company_kode_kantor'], 'company', 'Kode Kantor Pabean Default');
        \App\Models\SystemSetting::set('company_id_perusahaan', $validated['company_id_perusahaan'], 'company', 'ID Unik Perusahaan untuk Nomor Aju');

        // Reload configuration into runtime immediately
        \App\Models\SystemSetting::loadIntoConfig();

        // Clear cached token so new credentials take effect immediately
        app(\App\Services\Ceisa\CeisaAuthService::class)->clearToken();

        $modeLabel = $validated['ceisa_mode'] === 'production' ? 'LIVE PRODUCTION (Gateway DJBC Asli)' : 'SANDBOX / SIMULASI';

        return redirect()->route('setting.index', ['tab' => 'gateway'])
            ->with('success', "Pengaturan Gateway CEISA 4.0 dan Profil Entitas berhasil disimpan ke basis data! Mode aktif: {$modeLabel}.");
    }

    /**
     * Simpan Pengaturan Kebijakan Sesi Mingguan (Tanpa .env)
     */
    public function updateSessionSettings(Request $request)
    {
        $validated = $request->validate([
            'session_weekly_monday_reset' => 'required|in:1,0',
            'session_lifetime_days' => 'required|integer|min:1|max:30',
        ]);

        $lifetimeMinutes = (int) $validated['session_lifetime_days'] * 24 * 60;

        \App\Models\SystemSetting::set('session_weekly_monday_reset', $validated['session_weekly_monday_reset'] === '1', 'security', 'Reset Sesi Mingguan Setiap Senin');
        \App\Models\SystemSetting::set('session_lifetime_days', (int) $validated['session_lifetime_days'], 'security', 'Masa Berlaku Sesi (Hari)');
        \App\Models\SystemSetting::set('session_lifetime_minutes', $lifetimeMinutes, 'security', 'Masa Berlaku Sesi (Menit)');

        \App\Models\SystemSetting::loadIntoConfig();

        return redirect()->route('setting.index', ['tab' => 'security'])
            ->with('success', 'Pengaturan kebijakan sesi 1x dalam 7 hari (reset tiap hari Senin) berhasil disimpan ke basis data.');
    }

    /**
     * Force Reset Sesi Semua Pengguna (Admin Emergency Action)
     */
    public function forceResetSessions()
    {
        \Illuminate\Support\Facades\Artisan::call('session:reset-weekly-monday', ['--force' => true]);

        return redirect()->route('setting.index', ['tab' => 'security'])
            ->with('success', 'Seluruh sesi pengguna aktif berhasil di-reset secara paksa.');
    }

    /**
     * Simpan Parameter Konfigurasi Bisnis & Integrasi Terpusat (Zero Hardcoding)
     */
    public function updateSystemParameters(Request $request)
    {
        $validated = $request->validate([
            'group' => 'required|string|in:ceisa,accounting,shipment,tax,crm,company,template,document,security',
            'key' => 'required|string',
            'value' => 'required',
            'description' => 'nullable|string',
        ]);

        $val = $validated['value'];
        if (is_string($val) && (str_starts_with(trim($val), '{') || str_starts_with(trim($val), '['))) {
            $decoded = json_decode($val, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $val = $decoded;
            }
        }

        \App\Models\SystemSetting::set(
            $validated['key'],
            $val,
            $validated['group'],
            $validated['description'] ?? null
        );

        return back()->with('success', "Parameter [{$validated['key']}] berhasil diperbarui di basis data.");
    }

    /**
     * Simpan Pengaturan Konfigurasi MoM ERP (Surat Jalan, Email 4 Divisi, Deposit, & Retensi 10 Tahun)
     */
    public function updateMomConfig(Request $request)
    {
        $validated = $request->validate([
            'surat_jalan_default_template' => 'nullable|string|in:fcl,lcl,inter_factory,empty_depo',
            'surat_jalan_signee_name' => 'nullable|string|max:150',
            'surat_jalan_emergency_phone' => 'nullable|string|max:50',
            'surat_jalan_terms' => 'nullable|string|max:1000',
            
            // Divisi Marketing (Quotation & Sales)
            'email_marketing_from_address' => 'nullable|email|max:150',
            'email_marketing_from_name' => 'nullable|string|max:150',
            'email_marketing_reply_to' => 'nullable|email|max:150',
            'email_marketing_subject' => 'nullable|string|max:200',
            'email_marketing_smtp_custom' => 'nullable|boolean',
            'email_marketing_smtp_host' => 'nullable|string|max:150',
            'email_marketing_smtp_port' => 'nullable|numeric',
            'email_marketing_smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'email_marketing_smtp_username' => 'nullable|string|max:150',
            'email_marketing_smtp_password' => 'nullable|string|max:150',

            // Divisi Finance (Invoice P19, Kwitansi, Deposit)
            'email_finance_from_address' => 'nullable|email|max:150',
            'email_finance_from_name' => 'nullable|string|max:150',
            'email_finance_reply_to' => 'nullable|email|max:150',
            'email_finance_subject' => 'nullable|string|max:200',
            'email_finance_bank_info' => 'nullable|string|max:500',
            'email_finance_smtp_custom' => 'nullable|boolean',
            'email_finance_smtp_host' => 'nullable|string|max:150',
            'email_finance_smtp_port' => 'nullable|numeric',
            'email_finance_smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'email_finance_smtp_username' => 'nullable|string|max:150',
            'email_finance_smtp_password' => 'nullable|string|max:150',

            // Divisi Dokumen (PIB/PEB Customs Draft)
            'email_document_from_address' => 'nullable|email|max:150',
            'email_document_from_name' => 'nullable|string|max:150',
            'email_document_reply_to' => 'nullable|email|max:150',
            'email_document_subject' => 'nullable|string|max:200',
            'email_document_smtp_custom' => 'nullable|boolean',
            'email_document_smtp_host' => 'nullable|string|max:150',
            'email_document_smtp_port' => 'nullable|numeric',
            'email_document_smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'email_document_smtp_username' => 'nullable|string|max:150',
            'email_document_smtp_password' => 'nullable|string|max:150',

            // Divisi Traffic (ETA, Tracking, SPPB, Dispatch)
            'email_traffic_from_address' => 'nullable|email|max:150',
            'email_traffic_from_name' => 'nullable|string|max:150',
            'email_traffic_reply_to' => 'nullable|email|max:150',
            'email_traffic_subject' => 'nullable|string|max:200',
            'email_traffic_smtp_custom' => 'nullable|boolean',
            'email_traffic_smtp_host' => 'nullable|string|max:150',
            'email_traffic_smtp_port' => 'nullable|numeric',
            'email_traffic_smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'email_traffic_smtp_username' => 'nullable|string|max:150',
            'email_traffic_smtp_password' => 'nullable|string|max:150',

            'backup_retention_years' => 'nullable|numeric|min:1|max:30',
            'backup_schedule_time' => 'nullable|string|max:10',
            'deposit_rekening_tujuan' => 'nullable|string|max:300',
        ]);

        // Tangani checkbox boolean kustom smtp untuk 4 divisi
        $divisions = ['marketing', 'finance', 'document', 'traffic'];
        foreach ($divisions as $div) {
            $validated["email_{$div}_smtp_custom"] = $request->has("email_{$div}_smtp_custom") ? 1 : 0;
        }

        foreach ($validated as $key => $val) {
            $group = 'logistics';
            if (str_starts_with($key, 'email_')) $group = 'email';
            elseif (str_starts_with($key, 'backup_')) $group = 'backup';
            elseif (str_starts_with($key, 'deposit_')) $group = 'finance';

            \App\Models\SystemSetting::set($key, $val, $group);
        }

        return redirect()->route('setting.index', ['tab' => 'mom_config'])
            ->with('success', 'Konfigurasi Master MoM ERP (Template Surat Jalan, Email Divisi & Retensi) berhasil disimpan ke basis data.');
    }

    /**
     * Eksekusi Manual Snapshot Backup Database & Retensi 10 Tahun (MoM Poin 11)
     */
    public function triggerManualBackup(Request $request)
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('backup:archive-10yr');
            $output = \Illuminate\Support\Facades\Artisan::output();

            return redirect()->route('setting.index', ['tab' => 'mom_config'])
                ->with('success', 'Snapshot backup database & arsip manifest retensi 10 tahun berhasil dieksekusi secara instan!');
        } catch (\Throwable $e) {
            return redirect()->route('setting.index', ['tab' => 'mom_config'])
                ->with('error', 'Gagal memicu backup database: ' . $e->getMessage());
        }
    }

    /**
     * Tes Koneksi SMTP Server Per Divisi (AJAX)
     */
    public function testSmtpConnection(Request $request)
    {
        $request->validate([
            'division' => 'required|string|in:marketing,finance,document,traffic',
            'test_email' => 'nullable|email',
            'smtp_host' => 'nullable|string|max:150',
            'smtp_port' => 'nullable|numeric',
            'smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'smtp_username' => 'nullable|string|max:150',
            'smtp_password' => 'nullable|string|max:150',
            'from_address' => 'nullable|email|max:150',
            'from_name' => 'nullable|string|max:150',
        ]);

        $runtimeConfig = [
            'is_custom_smtp' => true,
            'smtp_host' => $request->smtp_host,
            'smtp_port' => $request->smtp_port ? (int) $request->smtp_port : null,
            'smtp_encryption' => $request->smtp_encryption ?: 'tls',
            'smtp_username' => $request->smtp_username,
            'smtp_password' => $request->smtp_password,
            'from_address' => $request->from_address,
            'from_name' => $request->from_name,
        ];

        $result = \App\Services\DivisionMailService::testConnection(
            $request->division,
            $request->test_email,
            $runtimeConfig
        );

        return response()->json($result);
    }

    /**
     * Simpan Pengaturan Terpusat Seluruh Modul Fitur (Core, Sales Tracking, HRM, Finance, CRM).
     */
    public function updateFeatureSettings(Request $request)
    {
        $validated = $request->validate([
            'core_default_free_time_days' => 'required|integer|min:0|max:60',
            'sales_geofence_radius_m' => 'required|integer|min:50|max:5000',
            'sales_ping_interval_sec' => 'required|integer|min:10|max:600',
            'hrm_grace_period_minutes' => 'required|integer|min:0|max:120',
            'hrm_late_fine_per_10m_idr' => 'nullable|integer|min:0|max:100000',
            'hrm_cutoff_day' => 'nullable|integer|min:1|max:28',
            'hrm_saturday_end_time' => 'nullable|string|max:10',
            'hrm_saturday_incentive_idr' => 'nullable|integer|min:0|max:1000000',
            'hrm_overtime_hourly_idr' => 'nullable|integer|min:0|max:500000',
            'hrm_overtime_meal_idr' => 'nullable|integer|min:0|max:200000',
            'finance_default_payment_terms_days' => 'required|integer|min:0|max:180',
            'finance_ppn_rate_pct' => 'required|numeric|min:0|max:25',
            'finance_ppn_jasa_rate_pct' => 'nullable|numeric|min:0|max:25',
            'finance_pph23_rate_pct' => 'nullable|numeric|min:0|max:25',
            'finance_pph_final_rate_pct' => 'nullable|numeric|min:0|max:25',
            'crm_surat_kuasa_min_days' => 'required|integer|min:0|max:365',
            'crm_max_discount_without_approval_pct' => 'required|numeric|min:0|max:100',
            'google_calendar_client_id' => 'nullable|string|max:255',
            'google_calendar_client_secret' => 'nullable|string|max:255',
            'radar_ais_provider' => 'nullable|in:openwaters,aisstream,custom,datalastic,vesselfinder,myshiptracking',
            'radar_ais_api_url' => 'nullable|url|max:255',
            'radar_ais_api_key' => 'nullable|string|max:255',
            'radar_flight_api_url' => 'nullable|url|max:255',
            'radar_flight_api_key' => 'nullable|string|max:255',
            'radar_opensky_username' => 'nullable|string|max:150',
            'radar_opensky_password' => 'nullable|string|max:150',
        ]);

        $boolKeys = [
            'core_auto_dedup_items',
            'core_block_duplicate_bl',
            'core_ai_extraction_enabled',
            'document_require_review_approval',
            'hrm_allow_field_attendance',
            'hrm_block_mock_gps',
            'hrm_payroll_auto_journal',
            'finance_auto_lock_closed_period',
        ];

        foreach ($boolKeys as $key) {
            \App\Models\SystemSetting::set($key, $request->boolean($key), 'features');
        }

        foreach ($validated as $key => $val) {
            \App\Models\SystemSetting::set($key, $val, 'features');
        }

        return redirect()->route('setting.index', ['tab' => 'feature_modules'])
            ->with('success', 'Pengaturan terpusat seluruh modul fitur berhasil disimpan.');
    }
}
