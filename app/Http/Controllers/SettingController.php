<?php

namespace App\Http\Controllers;

use App\Models\CeisaApiLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ai\OpenAiCustomsService;
use App\Services\Security\RbacGovernanceService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Hash;

class SettingController extends Controller implements HasMiddleware
{
    public function __construct(
        protected RbacGovernanceService $rbac
    ) {
    }

    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:setting.view|setting.manage|setting.user.manage|setting.role.manage|setting.system.configure', only: ['index']),
            new Middleware('permission:setting.user.manage|setting.manage', only: ['storeUser', 'updateUser', 'toggleUserStatus', 'resetUserPassword', 'destroyUser']),
            new Middleware('permission:setting.role.manage|setting.manage', only: ['updateRolePermissions', 'updateUserRole']),
            new Middleware('permission:setting.system.configure|setting.manage', except: ['index', 'storeUser', 'updateUser', 'toggleUserStatus', 'resetUserPassword', 'destroyUser', 'updateRolePermissions', 'updateUserRole']),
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

        $secretStatus = [
            'ceisa_api_key' => !empty($settings['ceisa_api_key'] ?? ($config['api']['api_key'] ?? '')),
            'ceisa_password' => !empty($settings['ceisa_password'] ?? ($config['api']['password'] ?? '')),
            'ceisa_webhook_secret' => !empty($settings['ceisa_webhook_secret'] ?? ($config['api']['webhook_secret'] ?? '')),
            'wa_access_token' => !empty($waSetting->access_token),
            'wa_webhook_verify_token' => !empty($waSetting->webhook_verify_token),
            'google_calendar_client_secret' => !empty($settings['google_calendar_client_secret']),
            'radar_ais_api_key' => !empty($settings['radar_ais_api_key'] ?? config('services.radar.ais_api_key')),
            'radar_flight_api_key' => !empty($settings['radar_flight_api_key'] ?? config('services.radar.flight_api_key')),
            'radar_opensky_password' => !empty($settings['radar_opensky_password'] ?? config('services.radar.opensky_password')),
        ];

        // Mask secrets so plaintext values are never serialized into HTML DOM
        unset(
            $settings['ceisa_api_key'],
            $settings['ceisa_password'],
            $settings['ceisa_webhook_secret'],
            $settings['ai_api_key'],
            $settings['google_calendar_client_secret'],
            $settings['radar_ais_api_key'],
            $settings['radar_flight_api_key'],
            $settings['radar_opensky_password']
        );
        if ($waSetting) {
            $waSetting = clone $waSetting;
            $waSetting->access_token = '';
            $waSetting->webhook_verify_token = '';
        }
        if (isset($config['api']) && is_array($config['api'])) {
            $config['api']['api_key'] = '';
            $config['api']['password'] = '';
            $config['api']['webhook_secret'] = '';
        }

        app(\App\Services\Email\EmailAccountService::class)->ensureDefaultAccounts();
        $emailAccounts = \App\Models\EmailAccount::query()
            ->orderByRaw("CASE code WHEN 'finance' THEN 1 WHEN 'document' THEN 2 WHEN 'traffic' THEN 3 WHEN 'hrm' THEN 4 WHEN 'do' THEN 5 WHEN 'marketing' THEN 6 ELSE 9 END")
            ->orderBy('name')
            ->get();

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
            'google_calendar_client_secret' => '',
            'radar_ais_provider' => (string) ($settings['radar_ais_provider'] ?? config('services.radar.ais_provider', 'openwaters')),
            'radar_ais_api_url' => (string) ($settings['radar_ais_api_url'] ?? config('services.radar.ais_api_url', '')),
            'radar_ais_api_key' => '',
            'radar_flight_api_url' => (string) ($settings['radar_flight_api_url'] ?? config('services.radar.flight_api_url', '')),
            'radar_flight_api_key' => '',
            'radar_opensky_username' => (string) ($settings['radar_opensky_username'] ?? config('services.radar.opensky_username', '')),
            'radar_opensky_password' => '',
        ];

        $parameterEntries = [];
        $dbSettingRecords = \App\Models\SystemSetting::orderBy('group')->orderBy('key')->get()->keyBy('key');
        $catalogKeys = \App\Support\SystemParameterCatalog::keys();

        foreach (\App\Support\SystemParameterCatalog::all() as $catalogItem) {
            $paramKey = (string) $catalogItem['key'];
            $dbRecord = $dbSettingRecords->get($paramKey);
            $rawVal = $dbRecord
                ? \App\Models\SystemSetting::get($paramKey, $catalogItem['value'])
                : $catalogItem['value'];
            $safeVal = \App\Support\SystemParameterCatalog::sanitizeForView($paramKey, $rawVal);

            $parameterEntries[] = [
                'key' => $paramKey,
                'group' => (string) $catalogItem['group'],
                'title' => (string) $catalogItem['title'],
                'description' => (string) ($dbRecord?->description ?: $catalogItem['description']),
                'superadmin_only' => (bool) ($catalogItem['superadmin_only'] ?? false),
                'is_catalog' => true,
                'exists_in_db' => $dbRecord !== null,
                'fields' => $catalogItem['fields'],
                'value' => $safeVal,
                'is_json' => is_array($safeVal),
            ];
        }

        foreach ($dbSettingRecords as $extraKey => $dbRecord) {
            $extraKeyStr = (string) $extraKey;
            if (in_array($extraKeyStr, $catalogKeys, true)) {
                continue;
            }
            if (\App\Models\SystemSetting::isSecretKey($extraKeyStr)) {
                continue;
            }
            $decodedExtra = \App\Models\SystemSetting::get($extraKeyStr, $dbRecord->value);
            $parameterEntries[] = [
                'key' => $extraKeyStr,
                'group' => (string) ($dbRecord->group ?: 'general'),
                'title' => $extraKeyStr,
                'description' => (string) ($dbRecord->description ?? 'Tidak ada deskripsi'),
                'superadmin_only' => (string) $dbRecord->group === 'security' || in_array($extraKeyStr, [
                    'ceisa_base_url', 'ceisa_auth_url', 'ceisa_refresh_token_url', 'ceisa_manifest_url', 'ceisa_tps_url',
                    'ai_endpoint', 'radar_ais_api_url', 'radar_flight_api_url',
                    'session_weekly_monday_reset', 'session_lifetime_minutes',
                ], true),
                'is_catalog' => false,
                'exists_in_db' => true,
                'fields' => [],
                'value' => $decodedExtra,
                'is_json' => is_array($decodedExtra) || is_object($decodedExtra),
            ];
        }

        $parameterGroups = collect($parameterEntries)->groupBy('group');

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
            'featureSettings',
            'emailAccounts',
            'secretStatus',
            'parameterGroups'
        ));
    }

    public function storeUser(Request $request)
    {
        $actor = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'role_id' => 'required|exists:roles,id',
            'phone' => 'nullable|string|max:20',
            'job_title' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
        ]);

        $targetRole = Role::with('permissions')->findOrFail($validated['role_id']);
        $this->rbac->assertCanAssignRole($actor, $targetRole);

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
            'is_active' => true,
        ]);

        $user->roles()->sync([$targetRole->id]);

        $this->rbac->recordAudit('USER_CREATED', 'User', $user->id, null, [
            'email' => $user->email,
            'role' => $targetRole->code,
        ], $actor);

        return back()->with('success', "Pengguna {$user->name} berhasil ditambahkan dengan peran terkait.");
    }

    public function updateUser(Request $request, User $user)
    {
        $actor = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'role_id' => 'required|exists:roles,id',
            'phone' => 'nullable|string|max:20',
            'job_title' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
        ]);

        $targetRole = Role::with('permissions')->findOrFail($validated['role_id']);
        $this->rbac->assertCanManageUser($actor, $user, $targetRole, 'update');

        if (strtolower((string) $user->email) === RbacGovernanceService::PRIMARY_ADMIN_EMAIL
            && strtolower(trim((string) $validated['email'])) !== RbacGovernanceService::PRIMARY_ADMIN_EMAIL) {
            return back()->with('error', 'Email Administrator Sistem utama tidak boleh diubah.');
        }

        $oldRoles = $user->roles()->pluck('code')->all();
        $user->update([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'phone' => $validated['phone'] ?? null,
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
        ]);

        $user->roles()->sync([$targetRole->id]);
        if ($oldRoles !== [$targetRole->code]) {
            $this->rbac->revokeUserSessionsAndTokens($user, $user->id === $actor->id ? $request->session()->getId() : null);
        }

        $this->rbac->recordAudit('USER_UPDATED', 'User', $user->id, [
            'roles' => $oldRoles,
        ], [
            'email' => $user->email,
            'roles' => [$targetRole->code],
        ], $actor);

        return back()->with('success', "Data pengguna {$user->name} berhasil diperbarui.");
    }

    public function updateUserRole(Request $request, User $user)
    {
        $actor = $request->user();
        $request->validate([
            'role_id' => 'required|exists:roles,id',
        ]);

        $targetRole = Role::with('permissions')->findOrFail($request->role_id);
        $this->rbac->assertCanManageUser($actor, $user, $targetRole, 'role_change');

        $oldRoles = $user->roles()->pluck('code')->all();
        $user->roles()->sync([$targetRole->id]);
        $this->rbac->revokeUserSessionsAndTokens($user, $user->id === $actor->id ? $request->session()->getId() : null);

        $this->rbac->recordAudit('USER_ROLE_UPDATED', 'User', $user->id, [
            'roles' => $oldRoles,
        ], [
            'roles' => [$targetRole->code],
        ], $actor);

        return back()->with('success', "Peran pengguna {$user->name} berhasil diperbarui.");
    }

    public function toggleUserStatus(User $user)
    {
        $actor = auth()->user();
        if ($user->id === $actor->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang aktif.');
        }

        if (strtolower((string) $user->email) === RbacGovernanceService::PRIMARY_ADMIN_EMAIL) {
            return back()->with('error', 'Akun Administrator Utama tidak boleh dinonaktifkan.');
        }

        $this->rbac->assertCanManageUser($actor, $user, null, $user->is_active ? 'deactivate' : 'activate');

        $oldActive = (bool) $user->is_active;
        $user->update([
            'is_active' => !$user->is_active,
        ]);

        if (!$user->is_active) {
            $this->rbac->revokeUserSessionsAndTokens($user);
        }

        $this->rbac->recordAudit('USER_STATUS_TOGGLED', 'User', $user->id, [
            'is_active' => $oldActive,
        ], [
            'is_active' => (bool) $user->is_active,
        ], $actor);

        $statusStr = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';
        return back()->with('success', "Status akun {$user->name} berhasil {$statusStr}.");
    }

    public function resetUserPassword(Request $request, User $user)
    {
        $actor = $request->user();
        $this->rbac->assertCanManageUser($actor, $user, null, 'reset_password');

        $request->validate([
            'password' => 'required|string|min:8',
        ]);

        $user->forceFill([
            'password' => Hash::make($request->password),
            'remember_token' => null,
        ])->save();

        $this->rbac->revokeUserSessionsAndTokens($user, $user->id === $actor->id ? $request->session()->getId() : null);
        $this->rbac->recordAudit('USER_PASSWORD_RESET', 'User', $user->id, null, ['email' => $user->email], $actor);

        return back()->with('success', "Kata sandi untuk pengguna {$user->name} berhasil diatur ulang.");
    }

    public function destroyUser(User $user)
    {
        $actor = auth()->user();
        if ($user->id === $actor->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if (strtolower((string) $user->email) === RbacGovernanceService::PRIMARY_ADMIN_EMAIL) {
            return back()->with('error', 'Akun Administrator Sistem utama tidak dapat dihapus.');
        }

        $this->rbac->assertCanManageUser($actor, $user, null, 'delete');

        $name = $user->name;
        $email = $user->email;
        $oldRoles = $user->roles()->pluck('code')->all();

        $this->rbac->revokeUserSessionsAndTokens($user);
        $user->roles()->detach();
        $user->delete();

        $this->rbac->recordAudit('USER_DELETED', 'User', $user->id, [
            'email' => $email,
            'roles' => $oldRoles,
        ], null, $actor);

        return back()->with('success', "Pengguna {$name} berhasil dihapus dari sistem.");
    }

    public function updateRolePermissions(Request $request, Role $role)
    {
        $actor = $request->user();
        $this->rbac->assertCanManageRole($actor, $role);

        $validated = $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'uuid|exists:permissions,id',
        ]);

        $permissionIds = $validated['permissions'] ?? [];
        $this->rbac->assertPermissionCeiling($actor, $permissionIds);

        $oldPermCodes = $role->permissions()->pluck('code')->sort()->values()->all();
        $role->permissions()->sync($permissionIds);
        $newPermCodes = Permission::whereIn('id', $permissionIds)->pluck('code')->sort()->values()->all();

        $this->rbac->recordAudit('ROLE_PERMISSIONS_UPDATED', 'Role', $role->id, [
            'code' => $role->code,
            'permissions' => $oldPermCodes,
        ], [
            'code' => $role->code,
            'permissions' => $newPermCodes,
        ], $actor);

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
        if ($this->isUsableSecret($validated['access_token'] ?? null)) {
            $setting->access_token = trim((string) $validated['access_token']);
        }
        if ($this->isUsableSecret($validated['webhook_verify_token'] ?? null)) {
            $setting->webhook_verify_token = trim((string) $validated['webhook_verify_token']);
        }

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
            'ceisa_api_key' => 'nullable|string|max:100',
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

        foreach (['ceisa_base_url', 'ceisa_auth_url', 'ceisa_refresh_token_url'] as $urlField) {
            $urlVal = trim((string) ($validated[$urlField] ?? ''));
            if ($urlVal !== '' && !\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($urlVal)) {
                return back()->withInput()->withErrors([
                    $urlField => 'URL endpoint CEISA tidak valid atau ditolak oleh proteksi SSRF.',
                ]);
            }
        }

        $mockMode = $validated['ceisa_mode'] === 'sandbox' ? '1' : '0';

        \App\Models\SystemSetting::set('ceisa_env', $validated['ceisa_mode'], 'ceisa', 'Lingkungan CEISA 4.0');
        \App\Models\SystemSetting::set('ceisa_mock_mode', $mockMode, 'ceisa', 'Mode Mock Simulator');
        \App\Models\SystemSetting::set('ceisa_base_url', $validated['ceisa_base_url'], 'ceisa', 'Base URL Gateway DJBC');
        \App\Models\SystemSetting::set('ceisa_auth_url', $validated['ceisa_auth_url'], 'ceisa', 'Auth Login URL DJBC');
        if (!empty($validated['ceisa_refresh_token_url'])) {
            \App\Models\SystemSetting::set('ceisa_refresh_token_url', $validated['ceisa_refresh_token_url'], 'ceisa', 'Refresh Token URL');
        }
        \App\Models\SystemSetting::set('ceisa_username', $validated['ceisa_username'], 'ceisa', 'Username API DJBC');
        if ($this->isUsableSecret($validated['ceisa_password'] ?? null)) {
            \App\Models\SystemSetting::set('ceisa_password', trim((string) $validated['ceisa_password']), 'ceisa', 'Password API DJBC');
        }
        if ($this->isUsableSecret($validated['ceisa_api_key'] ?? null)) {
            \App\Models\SystemSetting::set('ceisa_api_key', trim((string) $validated['ceisa_api_key']), 'ceisa', 'API Key Resmi DJBC');
        }
        \App\Models\SystemSetting::set('ceisa_application_id', $validated['ceisa_application_id'] ?? '', 'ceisa', 'Application ID Resmi DJBC');
        \App\Models\SystemSetting::set('ceisa_whatsapp_no', $validated['ceisa_whatsapp_no'] ?? '', 'ceisa', 'Nomor WhatsApp Notifikasi DJBC');
        if ($this->isUsableSecret($validated['ceisa_webhook_secret'] ?? null)) {
            \App\Models\SystemSetting::set('ceisa_webhook_secret', trim((string) $validated['ceisa_webhook_secret']), 'ceisa', 'Secret Token Verifikasi Webhook Callback CEISA');
        }
        \App\Models\SystemSetting::set('ceisa_read_only', $request->boolean('ceisa_read_only') ? '1' : '0', 'ceisa', 'Mode Tarik Data Saja (Blokir Kirim ke CEISA)');

        \App\Models\SystemSetting::set('company_name', $validated['company_name'], 'company', 'Nama Resmi Perusahaan');
        \App\Models\SystemSetting::set('company_nib', $validated['company_nib'], 'company', 'Nomor Induk Berusaha');
        \App\Models\SystemSetting::set('company_npwp', $validated['company_npwp'], 'company', 'NPWP 15/16 Digit');
        \App\Models\SystemSetting::set('company_address', $validated['company_address'], 'company', 'Alamat Resmi Sesuai NIB');
        \App\Models\SystemSetting::set('company_kode_kantor', $validated['company_kode_kantor'], 'company', 'Kode Kantor Pabean Default');
        \App\Models\SystemSetting::set('company_id_perusahaan', $validated['company_id_perusahaan'], 'company', 'ID Unik Perusahaan untuk Nomor Aju');

        $existingProfile = \App\Models\SystemSetting::get('company_profile', []);
        $syncedProfile = is_array($existingProfile) ? $existingProfile : [];
        $syncedProfile['name'] = $validated['company_name'];
        $syncedProfile['nib'] = $validated['company_nib'];
        $syncedProfile['npwp'] = $validated['company_npwp'];
        $syncedProfile['address'] = $validated['company_address'];
        $syncedProfile['kode_kantor_default'] = $validated['company_kode_kantor'];
        \App\Models\SystemSetting::set(
            'company_profile',
            $syncedProfile,
            'company',
            'Identitas resmi perusahaan, legalitas PPJK, NPWP, dan kontak operasional'
        );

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
            'group' => 'required|string|in:ceisa,accounting,shipment,tax,crm,company,template,document,security,hrm,features,ai,finance,email,backup,logistics,general',
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/'],
            'input_mode' => 'nullable|string|in:form,json',
            'fields' => 'nullable|array',
            'value' => 'nullable',
            'description' => 'nullable|string',
            'redirect_tab' => 'nullable|string|max:50',
        ]);

        $actor = $request->user();
        $key = trim((string) $validated['key']);
        $group = (string) $validated['group'];
        $catalogItem = \App\Support\SystemParameterCatalog::find($key);

        // Parameter keamanan & endpoint integrasi kritikal hanya boleh diubah SuperAdmin
        if (
            (
                $group === 'security'
                || ($catalogItem && !empty($catalogItem['superadmin_only']))
                || in_array($key, ['ceisa_base_url', 'ceisa_auth_url', 'ceisa_refresh_token_url', 'ceisa_manifest_url', 'ceisa_tps_url', 'ceisa_api_key', 'ceisa_password', 'ceisa_webhook_secret', 'ai_endpoint', 'ai_api_key', 'whatsapp_meta_config', 'radar_ais_api_url', 'radar_flight_api_url', 'session_weekly_monday_reset', 'session_lifetime_minutes'], true)
            )
            && !$actor->isSuperAdmin()
        ) {
            abort(403, 'Forbidden: Parameter keamanan & kredensial integrasi hanya boleh diubah oleh SuperAdmin / Pimpinan.');
        }

        $inputMode = (string) ($validated['input_mode'] ?? 'json');
        if ($inputMode === 'form' && $catalogItem !== null) {
            $existing = \App\Models\SystemSetting::get($key, $catalogItem['value'] ?? []);
            $val = \App\Support\SystemParameterCatalog::normalizeFields(
                $key,
                is_array($validated['fields'] ?? null) ? $validated['fields'] : [],
                $existing
            );
        } else {
            $val = $validated['value'] ?? null;
            if ($val === null || (is_string($val) && trim($val) === '')) {
                return back()->withInput()->withErrors(['value' => "Nilai parameter [{$key}] wajib diisi."]);
            }
            if (is_string($val) && (str_starts_with(trim($val), '{') || str_starts_with(trim($val), '['))) {
                $decoded = json_decode($val, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    return back()->withInput()->withErrors(['value' => "Format JSON untuk [{$key}] tidak valid: " . json_last_error_msg()]);
                }
                $val = $decoded;
            }
            if ($key === 'whatsapp_meta_config' && is_array($val)) {
                $existingWa = \App\Models\SystemSetting::get('whatsapp_meta_config', []);
                if (is_array($existingWa)) {
                    foreach (['webhook_verify_token', 'api_token'] as $secretSubKey) {
                        $incoming = trim((string) ($val[$secretSubKey] ?? ''));
                        if ($incoming === '' || preg_match('/^[*•]+/', $incoming)) {
                            if (array_key_exists($secretSubKey, $existingWa)) {
                                $val[$secretSubKey] = $existingWa[$secretSubKey];
                            }
                        }
                    }
                }
            }
        }

        if (in_array($key, ['ceisa_base_url', 'ceisa_auth_url', 'ceisa_refresh_token_url', 'ceisa_manifest_url', 'ceisa_tps_url', 'ai_endpoint', 'radar_ais_api_url', 'radar_flight_api_url'], true)) {
            if (!is_string($val) || !\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($val)) {
                return back()->withInput()->withErrors(['value' => 'URL endpoint tidak valid atau ditolak oleh proteksi SSRF.']);
            }
        }
        if ($key === 'whatsapp_meta_config' && is_array($val) && !empty($val['base_url'])) {
            if (!is_string($val['base_url']) || !\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($val['base_url'])) {
                return back()->withInput()->withErrors(['value' => 'URL base_url Meta WABA ditolak oleh proteksi SSRF.']);
            }
        }

        $description = $validated['description'] ?? ($catalogItem['description'] ?? null);

        \App\Models\SystemSetting::set(
            $key,
            $val,
            $group,
            $description
        );

        if ($key === 'company_profile' && is_array($val)) {
            if (!empty($val['name'])) {
                \App\Models\SystemSetting::set('company_name', (string) $val['name'], 'company', 'Nama Resmi Perusahaan');
            }
            if (!empty($val['nib'])) {
                \App\Models\SystemSetting::set('company_nib', (string) $val['nib'], 'company', 'Nomor Induk Berusaha');
            }
            if (!empty($val['npwp'])) {
                \App\Models\SystemSetting::set('company_npwp', (string) $val['npwp'], 'company', 'NPWP 15/16 Digit');
            }
            if (array_key_exists('address', $val)) {
                \App\Models\SystemSetting::set('company_address', (string) ($val['address'] ?? ''), 'company', 'Alamat Resmi Sesuai NIB');
            }
            if (!empty($val['kode_kantor_default'])) {
                \App\Models\SystemSetting::set('company_kode_kantor', (string) $val['kode_kantor_default'], 'company', 'Kode Kantor Pabean Default');
            }
        }

        \App\Models\SystemSetting::loadIntoConfig();

        $redirectTab = trim((string) ($validated['redirect_tab'] ?? ''));
        if ($redirectTab !== '' && preg_match('/^[a-z0-9_]+$/i', $redirectTab) === 1) {
            return redirect()->route('setting.index', ['tab' => $redirectTab])
                ->with('success', "Parameter [{$key}] berhasil diperbarui di basis data.");
        }

        return back()->with('success', "Parameter [{$key}] berhasil diperbarui di basis data.");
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

            // Format sinkronisasi terpadu per kode EmailAccount
            'email_accounts' => 'nullable|array',
            'email_accounts.*.from_address' => 'nullable|email|max:190',
            'email_accounts.*.from_name' => 'nullable|string|max:190',
            'email_accounts.*.reply_to' => 'nullable|email|max:190',
            'email_accounts.*.subject' => 'nullable|string|max:200',
            'email_accounts.*.smtp_custom' => 'nullable|boolean',
            'email_accounts.*.smtp_host' => 'nullable|string|max:190',
            'email_accounts.*.smtp_port' => 'nullable|numeric|min:1|max:65535',
            'email_accounts.*.smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'email_accounts.*.smtp_username' => 'nullable|string|max:190',
            'email_accounts.*.smtp_password' => 'nullable|string|max:255',

            // Kompatibilitas input flat lama (4 divisi)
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

        // Simpan pengaturan non-email (Surat Jalan, Backup, Deposit, Info Rekening Finance)
        foreach ($validated as $key => $val) {
            if ($key === 'email_accounts') {
                continue;
            }
            if (str_starts_with($key, 'email_') && $key !== 'email_finance_bank_info') {
                continue;
            }
            $group = 'logistics';
            if ($key === 'email_finance_bank_info') {
                $group = 'email';
            } elseif (str_starts_with($key, 'backup_')) {
                $group = 'backup';
            } elseif (str_starts_with($key, 'deposit_')) {
                $group = 'finance';
            }

            \App\Models\SystemSetting::set($key, $val, $group);
        }

        $accountService = app(\App\Services\Email\EmailAccountService::class);
        $accountService->ensureDefaultAccounts();

        if (is_array($request->input('email_accounts'))) {
            foreach ($request->input('email_accounts') as $code => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $smtpHost = trim((string) ($row['smtp_host'] ?? ''));
                if ($smtpHost !== '' && !\App\Services\Security\SsrfGuard::isSafeExternalHost($smtpHost)) {
                    return back()->withInput()->withErrors(['email_accounts' => "Host SMTP [{$smtpHost}] ditolak oleh proteksi SSRF."]);
                }
                $row['smtp_custom'] = !empty($row['smtp_custom']);
                $accountService->syncFromMomConfig((string) $code, $row);
            }
        } else {
            foreach (['marketing', 'finance', 'document', 'traffic'] as $div) {
                $prefix = "email_{$div}_";
                $hasAny = $request->hasAny([
                    "{$prefix}from_address",
                    "{$prefix}from_name",
                    "{$prefix}reply_to",
                    "{$prefix}subject",
                    "{$prefix}smtp_custom",
                    "{$prefix}smtp_host",
                    "{$prefix}smtp_port",
                    "{$prefix}smtp_encryption",
                    "{$prefix}smtp_username",
                    "{$prefix}smtp_password",
                ]);
                if (!$hasAny) {
                    continue;
                }
                $smtpHost = trim((string) ($validated["{$prefix}smtp_host"] ?? ''));
                if ($smtpHost !== '' && !\App\Services\Security\SsrfGuard::isSafeExternalHost($smtpHost)) {
                    return back()->withInput()->withErrors(["{$prefix}smtp_host" => "Host SMTP [{$smtpHost}] ditolak oleh proteksi SSRF."]);
                }
                $accountService->syncFromMomConfig($div, [
                    'from_address' => $validated["{$prefix}from_address"] ?? null,
                    'from_name' => $validated["{$prefix}from_name"] ?? null,
                    'reply_to' => $validated["{$prefix}reply_to"] ?? null,
                    'subject' => $validated["{$prefix}subject"] ?? null,
                    'smtp_custom' => $request->has("{$prefix}smtp_custom"),
                    'smtp_host' => $validated["{$prefix}smtp_host"] ?? null,
                    'smtp_port' => $validated["{$prefix}smtp_port"] ?? 587,
                    'smtp_encryption' => $validated["{$prefix}smtp_encryption"] ?? 'tls',
                    'smtp_username' => $validated["{$prefix}smtp_username"] ?? null,
                    'smtp_password' => $validated["{$prefix}smtp_password"] ?? null,
                ]);
            }
        }

        return redirect()->route('setting.index', ['tab' => 'mom_config'])
            ->with('success', 'Konfigurasi Master MoM ERP & Akun Email Divisi berhasil disinkronkan ke basis data.');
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
            'division' => 'required|string|max:32|alpha_dash',
            'test_email' => 'nullable|email',
            'is_custom_smtp' => 'nullable|boolean',
            'smtp_host' => 'nullable|string|max:150',
            'smtp_port' => 'nullable|numeric',
            'smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'smtp_username' => 'nullable|string|max:150',
            'smtp_password' => 'nullable|string|max:150',
            'from_address' => 'nullable|email|max:150',
            'from_name' => 'nullable|string|max:150',
        ]);

        $runtimeConfig = [
            'is_custom_smtp' => $request->has('is_custom_smtp') ? $request->boolean('is_custom_smtp') : true,
            'smtp_host' => $request->smtp_host,
            'smtp_port' => $request->smtp_port ? (int) $request->smtp_port : null,
            'smtp_encryption' => $request->smtp_encryption ?: 'tls',
            'smtp_username' => $request->smtp_username,
            'from_address' => $request->from_address,
            'from_name' => $request->from_name,
        ];
        if (!empty($runtimeConfig['is_custom_smtp']) && !empty($runtimeConfig['smtp_host'])) {
            if (!\App\Services\Security\SsrfGuard::isSafeExternalHost((string) $runtimeConfig['smtp_host'])) {
                return response()->json(['success' => false, 'message' => 'Host SMTP ditolak oleh proteksi SSRF.'], 422);
            }
            $storedCfg = \App\Services\DivisionMailService::getDivisionConfig((string) $request->division);
            if (
                !empty($storedCfg['smtp_host'])
                && strcasecmp(trim((string) $runtimeConfig['smtp_host']), trim((string) $storedCfg['smtp_host'])) !== 0
                && !$request->filled('smtp_password')
            ) {
                return response()->json(['success' => false, 'message' => 'Password SMTP wajib disertakan saat menguji host SMTP berbeda.'], 422);
            }
        }
        if ($request->filled('smtp_password')) {
            $runtimeConfig['smtp_password'] = $request->smtp_password;
        }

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

        foreach (['radar_ais_api_url', 'radar_flight_api_url'] as $radarField) {
            $radarUrl = trim((string) ($validated[$radarField] ?? ''));
            if ($radarUrl !== '' && !\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($radarUrl)) {
                return back()->withInput()->withErrors([
                    $radarField => 'URL Radar API tidak valid atau ditolak oleh proteksi SSRF.',
                ]);
            }
        }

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

        $secretKeys = [
            'google_calendar_client_secret',
            'radar_ais_api_key',
            'radar_flight_api_key',
            'radar_opensky_password',
        ];

        foreach ($validated as $key => $val) {
            if (in_array($key, $secretKeys, true) && !$this->isUsableSecret($val)) {
                continue;
            }
            \App\Models\SystemSetting::set($key, $val, 'features');
        }

        return redirect()->route('setting.index', ['tab' => 'feature_modules'])
            ->with('success', 'Pengaturan terpusat seluruh modul fitur berhasil disimpan.');
    }

    private function isUsableSecret(?string $value): bool
    {
        if ($value === null) {
            return false;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return false;
        }
        return preg_match('/^[•*\s]+$/u', $trimmed) !== 1;
    }
}
