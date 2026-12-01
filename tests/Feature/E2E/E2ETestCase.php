<?php

namespace Tests\Feature\E2E;

use App\Models\AccountingPeriod;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\Employee;
use App\Models\HsCode;
use App\Models\HsRegulation;
use App\Models\LeaveBalance;
use App\Models\McpCredential;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentPic;
use App\Models\ShippingVendor;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Ceisa\CeisaBtkiTariffSyncService;
use Carbon\Carbon;
use Database\Seeders\Btki2022DatabaseSeeder;
use Database\Seeders\CashBankAccountSeeder;
use Database\Seeders\ChartOfAccountSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\StagePrerequisiteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpClientFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class E2ETestCase extends TestCase
{
    use RefreshDatabase;

    /**
     * Set to true in subclasses that explicitly require full 11,553-row BTKI 2022 CSV seeding.
     */
    protected bool $seedFullBtki = false;

    /**
     * Temporary files created on disk for PDF/Image/ZIP upload tests, cleaned up in tearDown().
     *
     * @var array<int, string>
     */
    protected array $tempFilesToCleanup = [];

    /**
     * Accumulated Http::fake() URL pattern stubs so sequential fake*() helpers compose cleanly.
     *
     * @var array<string, mixed>
     */
    protected array $httpFakes = [];

    /**
     * Whether stray (non-stubbed) HTTP requests are blocked in the active test.
     */
    protected bool $preventStrayHttp = true;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->clearRateLimiters();
        $this->httpFakes = [];
        $this->preventStrayHttpRequests(true);
        $this->fakeStorageDisks();

        if (!$this->seedFullBtki) {
            $this->bindLightweightBtkiSeeder();
        }

        $this->configureSafeExternalDefaults();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFilesToCleanup as $path) {
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFilesToCleanup = [];
        $this->httpFakes = [];

        parent::tearDown();
    }

    protected function clearRateLimiters(): void
    {
        foreach (['throttle:60,1', 'login', 'portal', 'api'] as $key) {
            RateLimiter::clear($key);
        }
    }

    protected function preventStrayHttpRequests(bool $prevent = true): void
    {
        $this->preventStrayHttp = $prevent;
        Http::preventStrayRequests($prevent);
    }

    protected function fakeStorageDisks(): void
    {
        Storage::fake('private');
        Storage::fake('public');
    }

    protected function fakeMailAndNotifications(): void
    {
        Mail::fake();
        Notification::fake();
    }

    protected function bindLightweightBtkiSeeder(): void
    {
        $this->app->bind(Btki2022DatabaseSeeder::class, function () {
            return new class extends Btki2022DatabaseSeeder {
                public function run(CeisaBtkiTariffSyncService $syncService): void
                {
                    if (!Schema::hasTable('hs_codes')) {
                        return;
                    }

                    $samples = [
                        [
                            'code' => '8452.29.00',
                            'description' => 'Mesin jahit industri lainnya (selain unit otomatis)',
                            'duty_bm' => 5.00,
                            'duty_ppn' => 11.00,
                            'duty_pph' => 2.50,
                            'duty_bk' => 0.00,
                            'satuan' => 'UNIT',
                            'has_lartas' => false,
                            'btki' => '2022',
                            'source' => 'E2E_STUB',
                        ],
                        [
                            'code' => '8452.90.00',
                            'description' => 'Bagian dan suku cadang mesin jahit',
                            'duty_bm' => 0.00,
                            'duty_ppn' => 11.00,
                            'duty_pph' => 2.50,
                            'duty_bk' => 0.00,
                            'satuan' => 'KGM',
                            'has_lartas' => false,
                            'btki' => '2022',
                            'source' => 'E2E_STUB',
                        ],
                        [
                            'code' => '8471.30.20',
                            'description' => 'Komputer jinjing (laptop) portabel <= 10 kg',
                            'duty_bm' => 0.00,
                            'duty_ppn' => 11.00,
                            'duty_pph' => 2.50,
                            'duty_bk' => 0.00,
                            'satuan' => 'C62',
                            'has_lartas' => true,
                            'lartas_desc' => 'PI Elektronika Kemendag / Postel Komdigi',
                            'btki' => '2022',
                            'source' => 'E2E_STUB',
                        ],
                        [
                            'code' => '8430.69.00',
                            'description' => 'Mesin pemindah tanah, penggaruk dan ekskavator lainnya',
                            'duty_bm' => 5.00,
                            'duty_ppn' => 11.00,
                            'duty_pph' => 2.50,
                            'duty_bk' => 0.00,
                            'satuan' => 'UNIT',
                            'has_lartas' => true,
                            'lartas_desc' => 'PI Mesin Industri',
                            'btki' => '2022',
                            'source' => 'E2E_STUB',
                        ],
                        [
                            'code' => '0901.21.10',
                            'description' => 'Kopi Arabika sangrai tidak dihilangkan kafeinnya (Ekspor)',
                            'duty_bm' => 5.00,
                            'duty_ppn' => 11.00,
                            'duty_pph' => 2.50,
                            'duty_bk' => 0.00,
                            'satuan' => 'KGM',
                            'has_lartas' => false,
                            'btki' => '2022',
                            'source' => 'E2E_STUB',
                        ],
                    ];

                    foreach ($samples as $row) {
                        HsCode::updateOrCreate(['code' => $row['code']], $row);
                    }
                }
            };
        });
    }

    protected function configureSafeExternalDefaults(): void
    {
        Config::set('ai.endpoint', 'https://api.openai.com/v1');
        Config::set('ai.api_key', 'e2e-test-openai-key');
        Config::set('ai.default_model', 'gpt-4o');
        Config::set('ai.timeout', 15);

        Config::set('services.meta.token', 'e2e-meta-waba-token');
        Config::set('services.meta.phone_number_id', '100987654321098');
        Config::set('services.meta.verify_token', 'GENIE_WHATSAPP_SECURE_TOKEN_2026');
        Config::set('services.meta.app_secret', 'e2e-meta-app-secret');
        Config::set('services.meta.graph_version', 'v19.0');
        Config::set('services.meta.base_url', 'https://graph.facebook.com');

        Config::set('ceisa.api.env', 'sandbox');
        Config::set('ceisa.api.base_url', 'https://apis-gw.beacukai.go.id/v2/openapi');
        Config::set('ceisa.api.auth_url', 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login');
        Config::set('ceisa.api.refresh_token_url', 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/update-token');
        Config::set('ceisa.api.manifest_url', 'https://apis-gw.beacukai.go.id/v1/openapi/manifes');
        Config::set('ceisa.api.tps_url', 'https://apis-gw.beacukai.go.id/v1/openapi/tps-online');
        Config::set('ceisa.api.username', 'e2e_ceisa_user');
        Config::set('ceisa.api.password', 'e2e_ceisa_pass');
        Config::set('ceisa.api.api_key', 'e2e-ceisa-api-key');
        Config::set('ceisa.api.webhook_secret', 'e2e-ceisa-webhook-secret');
    }

    /**
     * Seed all 12 official roles & 37+ permissions cleanly without running heavy shipment/BTKI seeders.
     * When $strictBr01Sod is true, finance.ap_approve is granted ONLY to R-ADM and R-OWN (never R-FIN/R-MGR).
     *
     * @return array{roles: array<string, Role>, permissions: array<string, Permission>}
     */
    protected function seedRolesAndPermissions(bool $strictBr01Sod = true): array
    {
        $rolesData = [
            ['code' => 'R-ADM', 'name' => 'Admin Sistem', 'description' => 'Master data, hak akses, konfigurasi SLA dan integrasi'],
            ['code' => 'R-OWN', 'name' => 'Pimpinan (Owner)', 'description' => 'Dashboard eksekutif, KPI, laporan semua tim, approval strategis'],
            ['code' => 'R-AM', 'name' => 'Account Manager', 'description' => 'Komunikasi klien; memantau seluruh shipment kliennya'],
            ['code' => 'R-DOC', 'name' => 'Staff Dokumen', 'description' => 'Kelola dokumen, verifikasi HS, susun dokumen pabean BC 2.0 & BC 3.0'],
            ['code' => 'R-DOC-SPV', 'name' => 'Supervisor Dokumen', 'description' => 'Approve dokumen pabean sebelum kirim ke CEISA 4.0'],
            ['code' => 'R-DO', 'name' => 'Staff Delivery Order', 'description' => 'Pelayaran, invoice pelayaran, penebusan DO'],
            ['code' => 'R-TRF', 'name' => 'Staff Traffic', 'description' => 'Kedatangan, jalur, hold, notul, gate out, vendor kirim'],
            ['code' => 'R-FLD', 'name' => 'Staff Lapangan', 'description' => 'Pemeriksaan fisik (behandle) dan urusan lapangan di TPS pelabuhan'],
            ['code' => 'R-MGR', 'name' => 'Manager Tim', 'description' => 'Approve operasional, eskalasi hold/SLA, KPI timnya'],
            ['code' => 'R-FIN', 'name' => 'Finance', 'description' => 'Pembayaran billing pabean, invoice pelayaran, penagihan invoice klien'],
            ['code' => 'R-HR', 'name' => 'HR', 'description' => 'Karyawan, kontrak PKWT/PKWTT, absensi GPS/wajah, cuti, payroll'],
            ['code' => 'R-CS', 'name' => 'Customer Service', 'description' => 'Inbox percakapan WhatsApp Omnichannel dan pipeline'],
        ];

        $roles = [];
        foreach ($rolesData as $r) {
            $roles[$r['code']] = Role::updateOrCreate(['code' => $r['code']], $r);
        }

        $permissionsData = [
            ['code' => 'dashboard.view', 'name' => 'Melihat Dashboard', 'module' => 'Dashboard'],
            ['code' => 'dashboard.financial', 'name' => 'Melihat Metrik Finansial Dashboard', 'module' => 'Dashboard'],
            ['code' => 'document.view', 'name' => 'Melihat Dokumen Pabean & Proyek', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.create', 'name' => 'Membuat Dokumen PIB/PEB', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.edit', 'name' => 'Mengedit Dokumen Pabean (Draft)', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.edit_after_ceisa', 'name' => 'Mengedit Dokumen Pabean Pasca-CEISA', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.approve', 'name' => 'Menyetujui Dokumen Pabean', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.verify', 'name' => 'Memverifikasi Berkas Dokumen (OCR Split)', 'module' => 'Core Bisnis - Document'],
            ['code' => 'document.submit', 'name' => 'Mengirim Dokumen ke CEISA 4.0', 'module' => 'Core Bisnis - Document'],
            ['code' => 'ceisa.submit', 'name' => 'Mengirim Dokumen ke CEISA 4.0 (API)', 'module' => 'Core Bisnis - Document'],
            ['code' => 'workflow.rollback_stage', 'name' => 'Membuka & Mengembalikan Pos Alur Sebelumnya', 'module' => 'Core Bisnis - Document'],
            ['code' => 'do.view', 'name' => 'Melihat Data Delivery Order', 'module' => 'Core Bisnis - DO'],
            ['code' => 'do.manage', 'name' => 'Mengelola DO & Pelayaran', 'module' => 'Core Bisnis - DO'],
            ['code' => 'do.process', 'name' => 'Memproses Penebusan DO Pelayaran', 'module' => 'Core Bisnis - DO'],
            ['code' => 'do.release', 'name' => 'Validasi Rilis DO & SP2', 'module' => 'Core Bisnis - DO'],
            ['code' => 'traffic.view', 'name' => 'Melihat Data Traffic & Pelabuhan', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'traffic.manage', 'name' => 'Mengelola Gate Out & Vendor Trucking', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'traffic.process', 'name' => 'Memproses Surat Jalan & Jadwal Pengiriman', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'traffic.behandle', 'name' => 'Eksekusi Pemeriksaan Lapangan (Behandle)', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'traffic.gateout', 'name' => 'Perekaman Gate Out TPS & Bukti Serah Terima (POD)', 'module' => 'Core Bisnis - Traffic'],
            ['code' => 'hrm.view', 'name' => 'Melihat Data Karyawan & Absensi', 'module' => 'HRM'],
            ['code' => 'hrm.manage', 'name' => 'Mengelola Pegawai, Cuti & Payroll', 'module' => 'HRM'],
            ['code' => 'crm.view', 'name' => 'Melihat CRM, Klien & Kotak Masuk', 'module' => 'CRM'],
            ['code' => 'crm.manage', 'name' => 'Membalas Pesan, Kelola Klien & Media Sosial', 'module' => 'CRM'],
            ['code' => 'crm.deal', 'name' => 'Menyetujui Penawaran & Konversi ke Sales Order', 'module' => 'CRM'],
            ['code' => 'finance.view', 'name' => 'Melihat Tagihan & Pembayaran', 'module' => 'Finance'],
            ['code' => 'finance.manage', 'name' => 'Mengelola Keuangan & Penagihan', 'module' => 'Finance'],
            ['code' => 'finance.invoice', 'name' => 'Membuat & Mengelola Invoice Klien', 'module' => 'Finance'],
            ['code' => 'finance.pay', 'name' => 'Mencatat Pelunasan Tagihan Klien', 'module' => 'Finance'],
            ['code' => 'finance.bill', 'name' => 'Mengelola Tagihan Vendor Pelayaran & Ekspedisi', 'module' => 'Finance'],
            ['code' => 'finance.ap_approve', 'name' => 'Menyetujui Tagihan Hutang Vendor (AP Approval)', 'module' => 'Finance'],
            ['code' => 'accounting.view', 'name' => 'Melihat Laporan Laba Rugi, Neraca & GL', 'module' => 'Accounting'],
            ['code' => 'accounting.manage', 'name' => 'Mengelola COA & Jurnal Manual', 'module' => 'Accounting'],
            ['code' => 'ai.view', 'name' => 'Melihat Laporan Proaktif AI & Asisten HS', 'module' => 'AI Agent'],
            ['code' => 'ai.approve', 'name' => 'Menyetujui Usulan Aksi AI Agent', 'module' => 'AI Agent'],
            ['code' => 'setting.view', 'name' => 'Melihat Pengaturan Sistem', 'module' => 'Setting'],
            ['code' => 'setting.manage', 'name' => 'Mengelola Pengguna & Hak Akses RBAC', 'module' => 'Setting'],
        ];

        $permissions = [];
        foreach ($permissionsData as $p) {
            $permissions[$p['code']] = Permission::updateOrCreate(['code' => $p['code']], $p);
        }

        $allIds = array_values(array_map(fn (Permission $p) => $p->id, $permissions));
        $roles['R-ADM']->permissions()->sync($allIds);
        $roles['R-OWN']->permissions()->sync($allIds);

        $roleMatrix = [
            'R-DOC' => ['dashboard.view', 'document.view', 'document.create', 'document.edit', 'document.verify'],
            'R-DOC-SPV' => [
                'dashboard.view', 'document.view', 'document.create', 'document.edit',
                'document.edit_after_ceisa', 'document.approve', 'document.verify',
                'document.submit', 'ceisa.submit', 'workflow.rollback_stage',
            ],
            'R-DO' => ['dashboard.view', 'do.view', 'do.manage', 'do.process', 'do.release'],
            'R-TRF' => ['dashboard.view', 'traffic.view', 'traffic.manage', 'traffic.process', 'traffic.gateout'],
            'R-FLD' => ['traffic.view', 'traffic.behandle', 'traffic.gateout'],
            'R-FIN' => array_values(array_filter([
                'dashboard.view', 'dashboard.financial', 'finance.view', 'finance.manage',
                'finance.invoice', 'finance.pay', 'finance.bill',
                $strictBr01Sod ? null : 'finance.ap_approve',
                'accounting.view', 'accounting.manage',
            ])),
            'R-HR' => ['dashboard.view', 'hrm.view', 'hrm.manage'],
            'R-CS' => ['dashboard.view', 'crm.view', 'crm.manage'],
            'R-AM' => ['dashboard.view', 'document.view', 'crm.view', 'crm.manage', 'crm.deal'],
            'R-MGR' => array_values(array_filter([
                'dashboard.view', 'dashboard.financial', 'document.view', 'document.approve',
                'do.view', 'traffic.view', 'hrm.view', 'crm.view', 'finance.view',
                $strictBr01Sod ? null : 'finance.ap_approve',
                'accounting.view', 'ai.view',
            ])),
        ];

        foreach ($roleMatrix as $code => $permCodes) {
            $ids = array_map(fn (string $c) => $permissions[$c]->id, $permCodes);
            $roles[$code]->permissions()->sync($ids);
        }

        return ['roles' => $roles, 'permissions' => $permissions];
    }

    /**
     * Run full DatabaseSeeder (with lightweight BTKI stub unless $this->seedFullBtki === true).
     */
    protected function seedFullSystem(): void
    {
        $this->seed(DatabaseSeeder::class);
        Cache::forget('all_system_settings');
    }

    /**
     * Seed Chart of Accounts & Cash/Bank balances without full system seed overhead.
     *
     * @return array{coa_count: int, cash_bank_count: int}
     */
    protected function seedAccountingDefaults(): array
    {
        $this->seed(ChartOfAccountSeeder::class);
        $this->seed(CashBankAccountSeeder::class);

        return [
            'coa_count' => (int) DB::table('chart_of_accounts')->count(),
            'cash_bank_count' => (int) DB::table('cash_bank_accounts')->count(),
        ];
    }

    /**
     * Create a user bound to one of the 12 official roles via user_roles pivot (never passing 'role' column).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, string>  $extraPermissions
     */
    protected function createUserWithRole(string $roleCode, array $attributes = [], array $extraPermissions = []): User
    {
        $role = Role::where('code', $roleCode)->first();
        if (!$role) {
            $this->seedRolesAndPermissions();
            $role = Role::firstOrCreate(
                ['code' => $roleCode],
                ['name' => $roleCode, 'description' => "E2E test role {$roleCode}"]
            );
        }

        // Guard against legacy 'role' key accidentally supplied by callers
        unset($attributes['role']);

        $validAttributes = array_merge([
            'is_active' => true,
        ], $attributes);

        /** @var User $user */
        $user = User::factory()->create($validAttributes);

        $roleIds = [$role->id];

        if (!empty($extraPermissions)) {
            $extraRole = Role::create([
                'code' => 'E2E-EXTRA-' . strtoupper(Str::random(8)),
                'name' => 'E2E Extra Permissions',
                'description' => 'User-scoped extra permissions for E2E test isolation',
            ]);

            $extraPermIds = [];
            foreach ($extraPermissions as $permCode) {
                $perm = Permission::firstOrCreate(
                    ['code' => $permCode],
                    ['name' => $permCode, 'module' => 'E2E']
                );
                $extraPermIds[] = $perm->id;
            }
            $extraRole->permissions()->sync($extraPermIds);
            $roleIds[] = $extraRole->id;
        }

        $user->roles()->sync($roleIds);
        $user->load('roles.permissions');

        return $user;
    }

    /**
     * Create and authenticate a user with the specified official role code (bypasses /login 2FA).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, string>  $extraPermissions
     */
    protected function actingAsRole(string $roleCode, array $attributes = [], array $extraPermissions = []): User
    {
        $user = $this->createUserWithRole($roleCode, $attributes, $extraPermissions);
        $this->actingAs($user);

        return $user;
    }

    /**
     * Generate a persistent McpCredential token and return its plaintext Bearer token.
     *
     * @param  array<int, string>  $scopes
     */
    protected function createMcpToken(
        User $user,
        array $scopes = ['*'],
        string $name = 'E2E MCP Token',
        ?Carbon $expiresAt = null
    ): string {
        $generated = McpCredential::generateToken($user, $name, $scopes, 'all', $expiresAt);

        return $generated['token'];
    }

    /**
     * Merge URL pattern stubs into Http::fake() so multiple fake*() calls compose in one test
     * without overwriting each other or dropping preventStrayRequests().
     *
     * @param  array<string, mixed>  $stubs
     */
    protected function registerHttpFakes(array $stubs): void
    {
        $hasOverride = !empty(array_intersect_key($this->httpFakes, $stubs));
        $this->httpFakes = array_merge($this->httpFakes, $stubs);

        if ($hasOverride) {
            $freshFactory = new HttpClientFactory();
            $freshFactory->preventStrayRequests($this->preventStrayHttp);
            $freshFactory->fake($this->httpFakes);
            Http::swap($freshFactory);
        } else {
            Http::fake($stubs);
            Http::preventStrayRequests($this->preventStrayHttp);
        }
    }

    /**
     * Fake all CEISA 4.0 Open API v2, Auth, Manifest (BC 1.1), and TPS Online endpoints.
     *
     * @param  array<string, mixed>  $overrides  Optional URL-pattern => response stubs or config overrides under 'config'.
     */
    protected function fakeCeisa(array $overrides = []): void
    {
        Config::set('ceisa.api.mock_mode', $overrides['config']['mock_mode'] ?? false);
        Config::set('ceisa.api.read_only', $overrides['config']['read_only'] ?? false);
        unset($overrides['config']);

        Cache::forget('ceisa_access_token_' . md5((string) config('ceisa.api.username', '')));
        $this->app->forgetInstance(\App\Services\Ceisa\CeisaAuthService::class);
        $this->app->forgetInstance(\App\Services\Ceisa\CeisaClientService::class);
        $this->app->forgetInstance(\App\Services\Ceisa\CeisaManifestService::class);

        $defaults = [
            'apis-gw.beacukai.go.id/v1/openapi-auth/user/login*' => Http::response([
                'status' => 'success',
                'item' => [
                    'access_token' => 'e2e_ceisa_access_token',
                    'refresh_token' => 'e2e_ceisa_refresh_token',
                    'expires_in' => 300,
                ],
            ], 200),
            'apis-gw.beacukai.go.id/v1/openapi-auth/user/update-token*' => Http::response([
                'status' => 'success',
                'item' => [
                    'access_token' => 'e2e_ceisa_refreshed_token',
                    'refresh_token' => 'e2e_ceisa_refresh_token_2',
                    'expires_in' => 300,
                ],
            ], 200),
            'apis-gw.beacukai.go.id/v2/openapi/document/check*' => Http::response([
                'status' => 'OK',
                'message' => 'Validasi skema Flat-Root berhasil',
            ], 200),
            'apis-gw.beacukai.go.id/v2/openapi/document*' => Http::response([
                'status' => 'OK',
                'message' => 'Dokumen berhasil diterima oleh CEISA 4.0',
                'nomorDaftar' => '019999',
            ], 200),
            'apis-gw.beacukai.go.id/v2/openapi/status/*' => Http::response([
                'status' => 'Success',
                'dataStatus' => [
                    [
                        'kodeProses' => 'SPPB',
                        'keterangan' => 'SPPB Diterbitkan (Jalur Hijau)',
                        'nomorDaftar' => '019999',
                        'tanggalDaftar' => now()->toDateString(),
                    ],
                ],
                'dataRespon' => [
                    [
                        'kodeRespon' => 'SPPB',
                        'nomorRespon' => 'SPPB-040300-2026-99999',
                        'tanggalRespon' => now()->toDateString(),
                        'jalur' => 'HIJAU',
                    ],
                ],
                'billing' => [
                    'kodeBilling' => '820261127000123',
                    'totalBilling' => 56703375.00,
                ],
            ], 200),
            'apis-gw.beacukai.go.id/v2/openapi/kurs/*' => Http::response([
                'status' => 'true',
                'data' => [
                    [
                        'kodeValuta' => 'USD',
                        'nilaiKurs' => '15850.00',
                        'tanggalMulai' => now()->startOfWeek()->toDateString(),
                        'tanggalSelesai' => now()->endOfWeek()->toDateString(),
                        'nomorKmk' => 'KMK-E2E-001/2026',
                    ],
                ],
            ], 200),
            'apis-gw.beacukai.go.id/v2/openapi/tarif-hs*' => Http::response([
                'status' => 'true',
                'data' => [
                    [
                        'kodeHs' => '84522900',
                        'uraian' => 'Mesin jahit industri lainnya',
                        'bm' => 5,
                        'ppn' => 11,
                        'pph' => 2.5,
                    ],
                ],
            ], 200),
            'apis-gw.beacukai.go.id/v2/openapi/respon/*' => Http::response('%PDF-1.4 E2E CEISA PDF', 200),
            'apis-gw.beacukai.go.id/v1/openapi/manifes/*' => Http::response([
                'status' => 'success',
                'data' => [
                    'nomor_bc11' => '004812',
                    'tanggal_bc11' => now()->subDays(1)->toDateString(),
                    'pos_bc11' => '0012',
                    'subpos_bc11' => '0000',
                    'subsubpos_bc11' => '0000',
                    'nama_kapal' => 'MV COSCO PRIOK',
                    'voyage_no' => 'V.2026E',
                    'pelabuhan_muat' => 'CNSHA',
                    'pelabuhan_bongkar' => 'IDTPP',
                    'jumlah_kemasan' => 100,
                    'jenis_kemasan' => 'CTN',
                    'berat_bruto' => 4500.0,
                ],
            ], 200),
            'apis-gw.beacukai.go.id/v1/openapi/tps-online/*' => Http::response([
                'status' => 'success',
                'data' => [
                    'status_gate' => 'GATE_OUT',
                    'tgl_gate_out' => now()->toDateTimeString(),
                    'nama_tps' => 'KOJA CONTAINER TERMINAL',
                    'lokasi_tps' => 'IDTPP01',
                    'nomor_truk' => 'B 9812 UIK',
                ],
            ], 200),
        ];

        $this->registerHttpFakes(array_merge($defaults, $overrides));
    }

    /**
     * Fake OpenAI-compatible chat/completions endpoints cleanly (and align SystemSetting if present).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function fakeOpenAi(array $overrides = []): void
    {
        $endpoint = $overrides['endpoint'] ?? 'https://api.openai.com/v1';
        $apiKey = $overrides['api_key'] ?? 'e2e-test-openai-key';
        $model = $overrides['model'] ?? 'gpt-4o';
        unset($overrides['endpoint'], $overrides['api_key'], $overrides['model']);

        Config::set('ai.endpoint', $endpoint);
        Config::set('ai.api_key', $apiKey);
        Config::set('ai.default_model', $model);

        if (Schema::hasTable('system_settings')) {
            SystemSetting::set('ai_endpoint', $endpoint, 'ai');
            SystemSetting::set('ai_api_key', $apiKey, 'ai');
            SystemSetting::set('ai_default_model', $model, 'ai');
        }

        $this->app->forgetInstance(\App\Services\Ai\OpenAiCustomsService::class);

        $defaultCompletionPayload = $overrides['bundle'] ?? [
            'file_classifications' => [
                ['filename' => 'invoice.pdf', 'doc_type' => 'INVOICE', 'confidence' => 0.98],
                ['filename' => 'packing_list.pdf', 'doc_type' => 'PACKING_LIST', 'confidence' => 0.97],
                ['filename' => 'bl.pdf', 'doc_type' => 'BL_AWB', 'confidence' => 0.99],
            ],
            'type' => 'IMPORT',
            'bl_number' => 'BL-E2E-2026-001',
            'invoice_number' => 'INV-E2E-2026-001',
            'shipper_name' => 'SHENZHEN EXPORT CO LTD',
            'consignee_name' => 'PT SINAR JAYA TEKSTIL INDONESIA',
            'vessel_name' => 'MV MAERSK PRIOK',
            'voyage_no' => 'V.2611E',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDTPP',
            'container_numbers' => [$this->validContainerNumber('MSKU', '907032')],
            'gross_weight_kg' => 8500.0,
            'net_weight_kg' => 7800.0,
            'currency' => 'USD',
            'total_amount' => 25000.0,
            'items' => [
                [
                    'description' => 'Industrial Sewing Machine DDL-8700',
                    'hs_code' => '8452.29.00',
                    'qty' => 50,
                    'unit' => 'UNIT',
                    'net_weight_kg' => 7800.0,
                    'value' => 25000.0,
                ],
            ],
        ];
        unset($overrides['bundle']);

        $defaults = [
            '*/chat/completions*' => Http::response([
                'id' => 'chatcmpl-e2e-001',
                'object' => 'chat.completion',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => json_encode($defaultCompletionPayload, JSON_UNESCAPED_SLASHES),
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
            ], 200),
            '*/models*' => Http::response([
                'data' => [['id' => $model]],
            ], 200),
        ];

        $this->registerHttpFakes(array_merge($defaults, $overrides));
    }

    /**
     * Fake Meta WhatsApp Business Cloud API v19.0 outbound endpoints.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function fakeMetaWaba(array $overrides = []): void
    {
        $this->app->forgetInstance(\App\Services\Crm\MetaWabaService::class);

        $defaults = [
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => '6281234567890', 'wa_id' => '6281234567890']],
                'messages' => [['id' => 'wamid.e2e_' . Str::random(12)]],
            ], 200),
        ];

        $this->registerHttpFakes(array_merge($defaults, $overrides));
    }

    /**
     * Fake OpenSky ADS-B, OpenStreetMap Nominatim, and MarineRegions IHO endpoints.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function fakeLiveRadar(array $overrides = []): void
    {
        $defaults = [
            'api.adsb.lol/*' => Http::response(['ac' => []], 200),
            'opensky-network.org/*' => Http::response([
                'time' => time(),
                'states' => [
                    ['8a0123', 'GIA881  ', 'Indonesia', time(), time(), 106.7500, -6.1100, 1200.0, false, 180.0, 270.0],
                ],
            ], 200),
            'nominatim.openstreetmap.org/*' => Http::response([
                [
                    'lat' => '-6.1038',
                    'lon' => '106.8825',
                    'display_name' => 'Port of Tanjung Priok, Jakarta Utara, Indonesia',
                    'address' => ['city' => 'Jakarta Utara', 'country' => 'Indonesia'],
                ],
            ], 200),
            'www.marineregions.org/*' => Http::response([
                [
                    'placeType' => 'Sea',
                    'preferredGazetteerName' => 'Java Sea',
                ],
            ], 200),
        ];

        $this->registerHttpFakes(array_merge($defaults, $overrides));
    }

    /**
     * Convenience helper faking CEISA, OpenAI, Meta WABA, and Live Radar simultaneously.
     *
     * @param  array<string, array<string, mixed>>  $overrides  Keyed by 'ceisa', 'openai', 'meta', 'radar'.
     */
    protected function fakeAllExternalApis(array $overrides = []): void
    {
        $this->fakeCeisa($overrides['ceisa'] ?? []);
        $this->fakeOpenAi($overrides['openai'] ?? []);
        $this->fakeMetaWaba($overrides['meta'] ?? []);
        $this->fakeLiveRadar($overrides['radar'] ?? []);
    }

    /**
     * Compute ISO 6346 weighted modulo-11 check digit for a 10-character container prefix (4 letters + 6 digits).
     */
    protected function computeIso6346CheckDigit(string $prefix10): int
    {
        $map = [
            'A' => 10, 'B' => 12, 'C' => 13, 'D' => 14, 'E' => 15, 'F' => 16,
            'G' => 17, 'H' => 18, 'I' => 19, 'J' => 20, 'K' => 21, 'L' => 23,
            'M' => 24, 'N' => 25, 'O' => 26, 'P' => 27, 'Q' => 28, 'R' => 29,
            'S' => 30, 'T' => 31, 'U' => 32, 'V' => 34, 'W' => 35, 'X' => 36,
            'Y' => 37, 'Z' => 38,
        ];

        $normalized = strtoupper($prefix10);
        if (strlen($normalized) < 10) {
            throw new \InvalidArgumentException("ISO 6346 prefix must be at least 10 characters, got '{$prefix10}'.");
        }

        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $ch = $normalized[$i];
            $val = ctype_digit($ch) ? (int) $ch : ($map[$ch] ?? 0);
            $sum += $val * (1 << $i);
        }

        return ($sum % 11) % 10;
    }

    /**
     * Generate a mathematically valid 11-character ISO 6346 container number.
     */
    protected function validContainerNumber(string $owner4 = 'MSKU', ?string $serial6 = null): string
    {
        $letters = strtoupper(preg_replace('/[^A-Z]/i', '', $owner4) ?? '');
        $prefix = substr(str_pad($letters, 4, 'U'), 0, 4);
        $serial = $serial6 !== null
            ? str_pad((string) preg_replace('/\D/', '', $serial6), 6, '0', STR_PAD_LEFT)
            : str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

        $prefix10 = $prefix . substr($serial, 0, 6);

        return $prefix10 . $this->computeIso6346CheckDigit($prefix10);
    }

    /**
     * Generate a syntactically valid regex-matching container number with an intentionally invalid ISO 6346 check digit.
     */
    protected function invalidContainerNumber(string $owner4 = 'MSKU', ?string $serial6 = null): string
    {
        $valid = $this->validContainerNumber($owner4, $serial6);
        $badDigit = (((int) substr($valid, -1)) + 1) % 10;

        return substr($valid, 0, 10) . $badDigit;
    }

    /**
     * Compute Meta Cloud API X-Hub-Signature-256 HMAC-SHA256 header value.
     */
    protected function makeMetaWabaSignature(string $rawPayload, string $appSecret): string
    {
        return 'sha256=' . hash_hmac('sha256', $rawPayload, $appSecret);
    }

    /**
     * Dispatch a raw-body POST to Meta WABA webhook signed with X-Hub-Signature-256.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function postSignedMetaWebhook(array $payload, ?string $appSecret = null): TestResponse
    {
        $secret = $appSecret ?? (string) config('services.meta.app_secret', 'e2e-meta-app-secret');
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        return $this->call(
            'POST',
            '/api/webhook/whatsapp',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $this->makeMetaWabaSignature($raw, $secret),
            ],
            $raw
        );
    }

    /**
     * Dispatch a JSON POST to CEISA 4.0 webhook signed with X-CEISA-Webhook-Secret.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function postSignedCeisaWebhook(array $payload, ?string $secret = null): TestResponse
    {
        $webhookSecret = $secret ?? (string) config('ceisa.api.webhook_secret', 'e2e-ceisa-webhook-secret');

        return $this->postJson('/api/v1/ceisa/webhook', $payload, [
            'X-CEISA-Webhook-Secret' => $webhookSecret,
        ]);
    }

    /**
     * Build a minimal valid PDF 1.4 byte stream containing searchable text (compatible with smalot/pdfparser & fallback reader).
     */
    protected function makeFakePdfBytes(string $text): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 12 Tf 72 720 Td ({$escaped}) Tj ET";
        $len = strlen($stream);

        $o1 = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $o2 = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $o3 = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n";
        $o4 = "4 0 obj\n<< /Length {$len} >>\nstream\n{$stream}\nendstream\nendobj\n";
        $o5 = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";

        $body = "%PDF-1.4\n";
        $offsets = [];
        foreach ([$o1, $o2, $o3, $o4, $o5] as $obj) {
            $offsets[] = strlen($body);
            $body .= $obj;
        }

        $xrefPos = strlen($body);
        $body .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $body .= sprintf("%010d 00000 n \n", $off);
        }
        $body .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        return $body;
    }

    /**
     * Create a real PDF UploadedFile on disk (with %PDF-1.4 header & text stream) for multipart upload tests.
     */
    protected function makeFakePdfUpload(string $filename = 'document.pdf', string $text = 'INV-2026-001 BL-TEST-001'): UploadedFile
    {
        $path = $this->createTempUploadPath('pdf_', $filename);
        file_put_contents($path, $this->makeFakePdfBytes($text));

        return new UploadedFile($path, $filename, 'application/pdf', null, true);
    }

    /**
     * Return valid 1x1 transparent PNG binary bytes without requiring PHP's gd extension.
     */
    protected function makeFakePngBytes(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ) ?: '';
    }

    /**
     * Create a valid PNG UploadedFile on disk with genuine image/png header bytes.
     */
    protected function makeFakeImageUpload(string $filename = 'photo.png'): UploadedFile
    {
        $path = $this->createTempUploadPath('img_', $filename);
        file_put_contents($path, $this->makeFakePngBytes());

        return new UploadedFile($path, $filename, 'image/png', null, true);
    }

    /**
     * Create a real ZIP UploadedFile on disk containing the supplied filename => content entries.
     *
     * @param  array<string, string>  $entries
     */
    protected function makeFakeZipUpload(string $filename, array $entries): UploadedFile
    {
        $path = $this->createTempUploadPath('zip_', $filename);

        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Unable to create fake ZIP archive at {$path}.");
        }
        foreach ($entries as $entryName => $content) {
            $zip->addFromString($entryName, $content);
        }
        $zip->close();

        return new UploadedFile($path, $filename, 'application/zip', null, true);
    }

    protected function createTempUploadPath(string $prefix, string $filename): string
    {
        $dir = storage_path('framework/testing/e2e_uploads');
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $safeName = basename($filename);
        $path = $dir . DIRECTORY_SEPARATOR . uniqid($prefix, true) . '_' . $safeName;
        $this->tempFilesToCleanup[] = $path;

        return $path;
    }

    /**
     * Create an active Client with valid Surat Kuasa (>= 30 days by default per BR-03).
     * Uses unique CLI-E2E-* code directly to avoid ClientFactory's 900-item faker->unique() cap.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createEligibleClient(int $suratKuasaDays = 90, array $overrides = []): Client
    {
        $uniqueCode = 'CLI-E2E-' . strtoupper(Str::random(8));
        $attrs = array_merge([
            'code' => $uniqueCode,
            'name' => 'PT E2E CLIENT ' . strtoupper(Str::random(5)) . ' INDONESIA',
            'npwp' => '01.234.567.8-' . str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT) . '.000',
            'nib' => '912000' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
            'email' => strtolower($uniqueCode) . '@client.e2e.test',
            'phone' => '021-5890' . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'pic_name' => 'PIC E2E Client',
            'address' => 'Jl. Yos Sudarso Kav. 10, Jakarta Utara',
            'surat_kuasa_expired_at' => now()->addDays($suratKuasaDays)->toDateString(),
            'is_active' => true,
        ], $overrides);

        return Client::create($attrs);
    }

    /**
     * Create an active ShippingVendor master record.
     * Uses unique VND-E2E-* code directly to avoid ShippingVendorFactory's 90-item faker->unique() cap.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createVendor(array $overrides = []): ShippingVendor
    {
        $uniqueCode = 'VND-E2E-' . strtoupper(Str::random(8));
        $attrs = array_merge([
            'code' => $uniqueCode,
            'name' => 'PT MAERSK E2E ' . strtoupper(Str::random(4)) . ' INDONESIA',
            'pic_name' => 'PIC E2E Vendor',
            'pic_email' => strtolower($uniqueCode) . '@vendor.e2e.test',
            'pic_phone' => '021-5299' . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'portal_url' => 'https://portal.maersk.e2e.test',
            'address' => 'Jl. Tanjung Priok Raya No. 88, Jakarta Utara',
            'bank_name' => 'Bank Mandiri',
            'bank_account_no' => '12000' . str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'bank_account_name' => 'PT MAERSK E2E INDONESIA',
            'is_active' => true,
        ], $overrides);

        return ShippingVendor::create($attrs);
    }

    /**
     * Create an Employee linked to a User (guarding optional/evolving columns via Schema::hasColumn).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createEmployeeForUser(User $user, array $overrides = []): Employee
    {
        $withLeaveBalance = $overrides['with_leave_balance'] ?? true;
        unset($overrides['with_leave_balance']);

        $defaults = [
            'nik' => 'PATS-E2E-' . strtoupper(Str::random(6)),
            'user_id' => $user->id,
            'full_name' => $user->name,
            'position' => $user->job_title ?? 'Staff Operasional',
            'team' => 'DOCUMENT',
            'start_date' => now()->subYear()->toDateString(),
            'status' => 'ACTIVE',
            'base_salary' => 8500000,
            'tax_ptkp_status' => 'TK/0',
        ];

        $merged = array_merge($defaults, $overrides);
        $filtered = [];
        foreach ($merged as $col => $val) {
            if (Schema::hasColumn('employees', $col)) {
                $filtered[$col] = $val;
            }
        }

        /** @var Employee $employee */
        $employee = Employee::create($filtered);

        if (Schema::hasColumn('users', 'employee_id') && empty($user->employee_id)) {
            $user->employee_id = $employee->id;
            $user->save();
        }

        if ($withLeaveBalance && Schema::hasTable('leave_balances')) {
            LeaveBalance::firstOrCreate(
                ['employee_id' => $employee->id, 'year' => (int) now()->year, 'kind' => 'TAHUNAN'],
                ['balance' => 12.0]
            );
        }

        return $employee;
    }

    /**
     * Create a realistic PT Agung Trans Solusindo Shipment (Tanjung Priok 040300) guarded for M1-M5 schema evolution.
     * Always sets a valid ISO 6346 container number and a valid created_by_user_id.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createRealisticShipment(?Client $client = null, ?ShippingVendor $vendor = null, array $overrides = []): Shipment
    {
        $client ??= $this->createEligibleClient();
        $vendor ??= $this->createVendor();

        $creatorId = $overrides['created_by_user_id']
            ?? auth()->id()
            ?? User::query()->value('id')
            ?? $this->createUserWithRole('R-DOC')->id;

        $defaults = [
            'project_no' => 'SHP-E2E-' . now()->format('Ym') . '-' . strtoupper(Str::random(6)),
            'client_id' => $client->id,
            'shipping_vendor_id' => $vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-PRIOK-' . strtoupper(Str::random(6)),
            'tgl_bl_awb' => now()->subDays(3)->toDateString(),
            'nama_kapal' => 'MV MAERSK PRIOK',
            'voyage_no' => 'V.2611E',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'eta_date' => now()->addDays(2),
            'total_kontainer' => 1,
            'nomor_kontainer' => $this->validContainerNumber('MSKU'),
            'total_kemasan' => 100,
            'jenis_kemasan' => 'CTN',
            'total_bruto' => 8500.00,
            'total_netto' => 7800.00,
            'kode_valuta' => 'USD',
            'total_nilai_valuta' => 25000.00,
            'ndbm_kurs' => 15850.00,
            'total_nilai_idr' => 396250000.00,
            'free_time_days' => 7,
            'free_time_expired_at' => now()->addDays(5),
            'status_tahap' => 'DOC_COLLECTING',
            'status_do' => 'PENDING_REQUEST',
            'created_by_user_id' => $creatorId,
        ];

        $merged = array_merge($defaults, $overrides);

        // Guard M4 Gate-Out or evolving columns if running against pre-M4 schema
        $evolvingCols = ['truck_plate_number', 'driver_name', 'surat_jalan_number', 'gate_out_at'];
        foreach ($evolvingCols as $col) {
            if (array_key_exists($col, $merged) && !Schema::hasColumn('shipments', $col)) {
                unset($merged[$col]);
            }
        }

        return Shipment::create($merged);
    }

    /**
     * Assign a User as PIC on a Shipment stage (required for client_access global scope on R-FLD/R-FIN/R-AM/R-CS/R-HR).
     */
    protected function assignShipmentPic(Shipment $shipment, User $user, string $stageKey = 'hold'): ShipmentPic
    {
        return ShipmentPic::updateOrCreate(
            [
                'shipment_id' => $shipment->id,
                'process_code' => $stageKey,
            ],
            [
                'user_id' => $user->id,
            ]
        );
    }

    /**
     * Seed StagePrerequisite rows required for F16 StageJumpService workflows.
     */
    protected function seedStagePrerequisites(): void
    {
        $this->seed(StagePrerequisiteSeeder::class);
    }

    /**
     * Seed or update an HsCode master record along with optional HsRegulation Lartas rules.
     *
     * @param  array<string, mixed>  $attrs
     * @param  array<int, array<string, mixed>|string>  $regulations
     */
    protected function seedHsCodeWithRegulation(string $code, array $attrs = [], array $regulations = []): HsCode
    {
        $cleanCode = str_replace(['.', ' ', '-'], '', trim($code));
        $hasRegulations = !empty($regulations);

        $firstRegLabel = null;
        if ($hasRegulations) {
            $first = reset($regulations);
            $firstRegLabel = is_array($first)
                ? ($first['required_doc'] ?? ($first['doc_condition']['title'] ?? 'Wajib Perizinan Lartas'))
                : (string) $first;
        }

        $hsAttrs = array_merge([
            'code' => $code,
            'description' => 'Barang Uji E2E HS ' . $code,
            'duty_bm' => 5.00,
            'duty_ppn' => 11.00,
            'duty_pph' => 2.50,
            'duty_bk' => 0.00,
            'satuan' => 'UNIT',
            'has_lartas' => $hasRegulations,
            'lartas_desc' => $hasRegulations ? $firstRegLabel : null,
            'btki' => '2022',
            'source' => 'E2E_STUB',
        ], $attrs);

        $hsCode = HsCode::updateOrCreate(['code' => $code], $hsAttrs);

        foreach ($regulations as $reg) {
            $regData = is_array($reg) ? $reg : ['required_doc' => (string) $reg];
            $reqDoc = $regData['required_doc'] ?? 'Dokumen Perizinan Lartas';

            HsRegulation::create(array_merge([
                'hs_from' => $cleanCode,
                'hs_to' => $cleanCode,
                'doc_condition' => ['code' => '860', 'title' => $reqDoc],
                'required_doc' => $reqDoc,
                'source_regulation' => 'Permendag E2E',
                'verified' => true,
            ], $regData));
        }

        return $hsCode;
    }

    /**
     * Create a realistic CeisaDocument record matching ceisa_documents schema.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createCeisaDocument(array $overrides = []): CeisaDocument
    {
        $nomorAju = '040320012345' . now()->format('Ymd') . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

        $attrs = array_merge([
            'nomor_aju' => $nomorAju,
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BEA DAN CUKAI TIPE A TANJUNG PRIOK',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 15850.00,
            'total_nilai' => 25000.00,
            'total_nilai_idr' => 396250000.00,
            'total_bruto' => 8500.0000,
            'total_netto' => 7800.0000,
            'total_kemasan' => 100,
            'total_kontainer' => 1,
            'total_barang' => 1,
            'nama_perusahaan_lokal' => 'PT SINAR JAYA TEKSTIL INDONESIA',
            'npwp_perusahaan_lokal' => '01.234.567.8-043.000',
            'nama_mitra_luar_negeri' => 'SHENZHEN EXPORT CO LTD',
            'negara_mitra_luar_negeri' => 'CN',
            'is_schema_valid' => true,
            'status_billing' => 'UNPAID',
        ], $overrides);

        return CeisaDocument::create($attrs);
    }

    /**
     * Create a ClientDeposit record matching client_deposits schema.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createClientDeposit(Client $client, float $amount = 10000000, array $overrides = []): ClientDeposit
    {
        $attrs = array_merge([
            'deposit_no' => 'DEP-E2E-' . now()->format('Ym') . '-' . strtoupper(Str::random(6)),
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => $amount,
            'saldo_sisa' => $amount,
            'metode_pembayaran' => 'BANK_TRANSFER',
            'bank_name' => 'Bank Mandiri',
            'rekening_tujuan' => '1200012345678',
            'status' => 'CONFIRMED',
            'created_by_user_id' => auth()->id(),
        ], $overrides);

        return ClientDeposit::create($attrs);
    }

    /**
     * Create an AccountingPeriod record (e.g., '2026-11') matching accounting_periods schema.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createAccountingPeriod(string $periodCode, bool $isClosed = false, array $overrides = []): AccountingPeriod
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', trim($periodCode), $matches)) {
            $start = Carbon::createFromDate((int) $matches[1], (int) $matches[2], 1)->startOfMonth();
        } else {
            try {
                $start = Carbon::parse($periodCode)->startOfMonth();
            } catch (\Throwable) {
                $start = now()->startOfMonth();
            }
        }

        $end = (clone $start)->endOfMonth();

        $attrs = array_merge([
            'name' => $periodCode,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'is_closed' => $isClosed,
            'closed_at' => $isClosed ? now() : null,
            'closed_by_id' => $isClosed ? auth()->id() : null,
            'closing_notes' => $isClosed ? 'Closed for E2E test' : null,
        ], $overrides);

        return AccountingPeriod::create($attrs);
    }

    /**
     * Insert a row into crm_channels (which has no Eloquent model) and return its UUID.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createCrmChannel(array $overrides = []): string
    {
        $id = $overrides['id'] ?? (string) Str::uuid();
        $row = array_merge([
            'id' => $id,
            'kind' => 'WHATSAPP',
            'label' => 'WhatsApp Business Official',
            'external_id' => '100987654321098',
            'status' => 'ACTIVE',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);

        DB::table('crm_channels')->insert($row);

        return (string) $row['id'];
    }
}
