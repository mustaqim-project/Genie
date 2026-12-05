<?php

namespace Tests\Feature\E2E\Tier1;

use App\Models\Client;
use App\Models\Employee;
use App\Models\HsCode;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\SocialMediaAccount;
use App\Models\SystemSetting;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Feature\E2E\E2ETestCase;

/**
 * E2E Tier 1 (Happy-Path) — R4.1, R4.2, R4.3:
 * Non-Destructive Schema Consolidation & FKs, Backup/Timezone/Repo Cleanup,
 * and Full Non-E2E PHPUnit Suite + Honest Remediation Docs.
 */
class R4SchemaInfraQaTest extends E2ETestCase
{
    /**
     * Execute a callback against a completely isolated SQLite :memory: connection
     * without disturbing RefreshDatabase's default connection/transaction or MySQL.
     */
    private function withIsolatedSqliteConnection(string $connectionName, callable $callback): void
    {
        $originalDefault = Config::get('database.default');
        $this->assertSame('sqlite', $originalDefault, 'E2E tests must only run under sqlite test configuration.');

        Config::set("database.connections.{$connectionName}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        DB::purge($connectionName);
        DB::setDefaultConnection($connectionName);
        app('migrator')->setConnection($connectionName);

        try {
            $callback($connectionName);
        } finally {
            DB::setDefaultConnection($originalDefault);
            app('migrator')->setConnection($originalDefault);
            DB::purge($connectionName);
            Config::set("database.connections.{$connectionName}", null);
        }
    }

    /**
     * Snapshot existing files under a directory recursively (relative paths).
     *
     * @return array<int, string>
     */
    private function snapshotRelativeFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /**
     * Run PHPUnit via Symfony Process safely (never targeting tests/Feature/E2E) and assert 100% pass.
     *
     * @param  array<int, string>  $args
     * @return array{exit_code: int, output: string, elapsed: float}
     */
    private function runPhpunitSubprocess(array $args, int $timeoutSeconds = 120): array
    {
        $cmd = array_merge(
            [PHP_BINARY, base_path('vendor/phpunit/phpunit/phpunit'), '--do-not-cache-result'],
            $args
        );

        $process = new Process($cmd, base_path(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'SESSION_DRIVER' => 'array',
        ], null, $timeoutSeconds);

        $start = microtime(true);
        $process->run();
        $elapsed = microtime(true) - $start;

        $output = $process->getOutput() . "\n" . $process->getErrorOutput();

        return [
            'exit_code' => $process->getExitCode() ?? 1,
            'output' => trim($output),
            'elapsed' => $elapsed,
        ];
    }

    private function assertPhpunitPassed(array $result, string $label): void
    {
        $this->assertSame(
            0,
            $result['exit_code'],
            "{$label} must pass with exit code 0. Output:\n{$result['output']}"
        );

        $output = $result['output'];
        $this->assertStringNotContainsString('FAILURES!', $output, "{$label} reported failures.");
        $this->assertStringNotContainsString('ERRORS!', $output, "{$label} reported errors.");
        $this->assertStringNotContainsString('no such table', $output, "{$label} reported SQLite missing-table error.");

        $decoded = json_decode($output, true);
        if (is_array($decoded) && isset($decoded['result'])) {
            $this->assertSame('passed', $decoded['result'], "{$label} JSON runner result was not 'passed'.");
            $this->assertGreaterThan(0, (int) ($decoded['tests'] ?? 0), "{$label} must execute at least 1 test.");
        }
    }

    // =========================================================================
    // Feature 27 — R4.1: Non-Destructive Schema Consolidation & FKs
    // =========================================================================

    /**
     * @testdox T1-R4.1-01: Fresh migration & full seeder execute cleanly with exit code 0
     */
    public function test_t1_r4_1_01_fresh_migration_and_full_seeder_execute_cleanly(): void
    {
        $this->withIsolatedSqliteConnection('sqlite_r4_fresh', function (string $conn): void {
            $exitCode = Artisan::call('migrate:fresh', [
                '--seed' => true,
                '--database' => $conn,
                '--force' => true,
            ]);

            $this->assertSame(0, $exitCode, 'migrate:fresh --seed must exit with code 0. Output: ' . Artisan::output());
            $this->assertSame(12, Role::count(), 'All 12 official PRD roles must be seeded.');
            $this->assertGreaterThanOrEqual(37, Permission::count(), 'All 37+ permissions must be seeded.');
            $this->assertGreaterThan(0, SystemSetting::count(), 'SystemSetting records must be seeded.');
            $this->assertGreaterThanOrEqual(5, HsCode::count(), 'BTKI HS Code records must be seeded.');
            $this->assertGreaterThanOrEqual(12, User::count(), 'All 12 role demo users must be seeded.');
            $this->assertGreaterThanOrEqual(3, Client::count(), 'Master client records must be seeded.');
            $this->assertGreaterThanOrEqual(1, Shipment::count(), 'Sample shipment records must be seeded.');
        });
    }

    /**
     * @testdox T1-R4.1-02: All active core & supporting tables exist with expected columns
     */
    public function test_t1_r4_1_02_active_core_and_supporting_tables_exist_with_expected_columns(): void
    {
        $requiredTables = [
            'shipments' => ['id', 'project_no', 'client_id', 'shipping_vendor_id', 'status_tahap', 'portal_token', 'truck_plate_number', 'driver_name', 'surat_jalan_number', 'gate_out_at'],
            'ceisa_documents' => ['id', 'nomor_aju', 'jenis_dokumen', 'status', 'kode_billing', 'total_billing'],
            'client_invoices' => ['id', 'invoice_no', 'shipment_id', 'client_id', 'sisa_tagihan_idr', 'status'],
            'vendor_bills' => ['id', 'vendor_type', 'shipment_id', 'ref_no', 'amount', 'status', 'approved_by_id'],
            'journal_entries' => ['id', 'source_type', 'source_id', 'entry_date', 'memo'],
            'employees' => ['id', 'nik', 'user_id', 'full_name', 'base_salary', 'status'],
            'todos' => ['id', 'title', 'priority', 'status', 'assigned_to_user_id', 'created_by_user_id'],
            'sales_orders' => ['id', 'order_number', 'quotation_id', 'client_id', 'status'],
            'sales_visits' => ['id', 'sales_user_id', 'client_id', 'check_in_time', 'result_status'],
            'crm_conversations' => ['id', 'contact_id', 'channel_id', 'status'],
            'crm_messages' => ['id', 'conversation_id', 'direction', 'body', 'sent_by'],
            'client_portal_activity' => ['id', 'token_id', 'action', 'shipment_id'],
        ];

        foreach ($requiredTables as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Active table '{$table}' must exist after migration.");
            $this->assertTrue(
                Schema::hasColumns($table, $columns),
                "Active table '{$table}' is missing one or more required columns: " . implode(', ', $columns)
            );
        }
    }

    /**
     * @testdox T1-R4.1-03: Valid relational inserts succeed on todos, sales_orders, sales_visits, employees.user_id
     */
    public function test_t1_r4_1_03_valid_relational_inserts_succeed_with_foreign_keys_enabled(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');

        $this->seedRolesAndPermissions();
        $user = $this->createUserWithRole('R-AM');
        $client = $this->createEligibleClient(90);
        $shipment = $this->createRealisticShipment($client);
        $employee = $this->createEmployeeForUser($user);

        $quotation = Quotation::create([
            'quotation_no' => 'QUO-R4-REL-' . strtoupper(Str::random(5)),
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(15)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['komponen' => 'Jasa PPJK', 'biaya' => 2500000]],
            'subtotal_idr' => 2500000,
            'ppn_idr' => 27500,
            'total_idr' => 2527500,
            'status' => 'ACCEPTED',
            'created_by_user_id' => $user->id,
        ]);

        $todo = Todo::create([
            'title' => 'Verifikasi PIB R4 Relational',
            'priority' => 'HIGH',
            'status' => 'TODO',
            'assigned_to_user_id' => $user->id,
            'created_by_user_id' => $user->id,
            'shipment_id' => $shipment->id,
            'category' => 'CUSTOMS',
        ]);

        $salesOrder = SalesOrder::create([
            'order_number' => 'SO-R4-' . strtoupper(Str::random(6)),
            'quotation_id' => $quotation->id,
            'client_id' => $client->id,
            'order_date' => now()->toDateString(),
            'expected_shipment_date' => now()->addDays(5)->toDateString(),
            'total_amount_idr' => 2527500,
            'status' => 'CONFIRMED',
            'shipment_id' => $shipment->id,
            'created_by_user_id' => $user->id,
        ]);

        $salesVisit = SalesVisit::create([
            'sales_user_id' => $user->id,
            'client_id' => $client->id,
            'check_in_time' => now(),
            'latitude' => -6.1038,
            'longitude' => 106.8825,
            'result_status' => 'INTERESTED',
            'notes' => 'Relational FK check R4.1',
        ]);

        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'user_id' => $user->id]);
        $this->assertDatabaseHas('todos', ['id' => $todo->id, 'assigned_to_user_id' => $user->id, 'shipment_id' => $shipment->id]);
        $this->assertDatabaseHas('sales_orders', ['id' => $salesOrder->id, 'quotation_id' => $quotation->id, 'client_id' => $client->id]);
        $this->assertDatabaseHas('sales_visits', ['id' => $salesVisit->id, 'sales_user_id' => $user->id, 'client_id' => $client->id]);
    }

    /**
     * @testdox T1-R4.1-04: Non-destructive forward migration preserves existing active business rows
     */
    public function test_t1_r4_1_04_non_destructive_forward_migration_preserves_existing_business_rows(): void
    {
        $this->withIsolatedSqliteConnection('sqlite_r4_nondestructive', function (string $conn): void {
            $migrator = app('migrator');
            $migrator->getRepository()->createRepository();

            $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
            ksort($allFiles);

            // Migrate up to 2026_11_17_094000 (creating all core tables) before later encryption & M5 migrations
            $preFiles = [];
            foreach ($allFiles as $name => $path) {
                if (strcmp($name, '2026_11_27_000001') < 0) {
                    $preFiles[$name] = $path;
                }
            }
            $this->assertNotEmpty($preFiles, 'Pre-consolidation migrations must exist.');
            $migrator->runPending($preFiles);

            $userId = (string) Str::uuid();
            $clientId = (string) Str::uuid();
            $vendorId = (string) Str::uuid();
            $ceisaId = (string) Str::uuid();
            $shipmentId = (string) Str::uuid();
            $employeeId = (string) Str::uuid();

            DB::table('users')->insert([
                'id' => $userId,
                'name' => 'R4 Migration Preservation User',
                'email' => 'r4.preserve@agungtrans.co.id',
                'password' => bcrypt('secret123'),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('clients')->insert([
                'id' => $clientId,
                'code' => 'CLI-R4-PRESERVE',
                'name' => 'PT DATA INTACT MANDIRI',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('shipping_vendors')->insert([
                'id' => $vendorId,
                'code' => 'VND-R4-PRESERVE',
                'name' => 'PT PELAYARAN INTACT',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('ceisa_documents')->insert([
                'id' => $ceisaId,
                'nomor_aju' => '04032001234520261128990001',
                'jenis_dokumen' => '20',
                'kode_kantor' => '040300',
                'status' => 'SPPB',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('shipments')->insert([
                'id' => $shipmentId,
                'project_no' => 'SHP-R4-PRESERVE-001',
                'client_id' => $clientId,
                'shipping_vendor_id' => $vendorId,
                'ceisa_document_id' => $ceisaId,
                'jenis_layanan' => 'IMPORT_BC20',
                'nomor_bl_awb' => 'BL-R4-PRESERVE-001',
                'status_tahap' => 'DOC_COLLECTING',
                'status_do' => 'PENDING_REQUEST',
                'created_by_user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('employees')->insert([
                'id' => $employeeId,
                'nik' => 'NIK-R4-PRESERVE-01',
                'user_id' => $userId,
                'full_name' => 'Pegawai Intact R4',
                'status' => 'ACTIVE',
                'base_salary' => '9250000.00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Run remaining forward migrations (including M1 encryption & M5 consolidation/FKs)
            $exitCode = Artisan::call('migrate', ['--database' => $conn, '--force' => true]);
            $this->assertSame(0, $exitCode, 'Forward migration must exit 0. Output: ' . Artisan::output());

            $this->assertDatabaseHas('clients', ['id' => $clientId, 'code' => 'CLI-R4-PRESERVE']);
            $this->assertDatabaseHas('ceisa_documents', ['id' => $ceisaId, 'nomor_aju' => '04032001234520261128990001']);
            $this->assertDatabaseHas('shipments', ['id' => $shipmentId, 'project_no' => 'SHP-R4-PRESERVE-001']);
            $this->assertDatabaseHas('employees', ['id' => $employeeId, 'nik' => 'NIK-R4-PRESERVE-01']);

            $preservedEmployee = Employee::findOrFail($employeeId);
            $this->assertEquals(9250000.00, (float) $preservedEmployee->base_salary);
        });
    }

    /**
     * @testdox T1-R4.1-05: Migration rollback --step=3 & re-migrate cycle is clean and idempotent
     */
    public function test_t1_r4_1_05_migration_rollback_and_remigrate_cycle_is_clean(): void
    {
        $this->withIsolatedSqliteConnection('sqlite_r4_rollback', function (string $conn): void {
            $migrateCode = Artisan::call('migrate', ['--database' => $conn, '--force' => true]);
            $this->assertSame(0, $migrateCode, 'Initial migrate must exit 0.');

            $rollbackCode = Artisan::call('migrate:rollback', ['--step' => 3, '--database' => $conn, '--force' => true]);
            $this->assertSame(0, $rollbackCode, 'migrate:rollback --step=3 must exit 0. Output: ' . Artisan::output());

            $remigrateCode = Artisan::call('migrate', ['--database' => $conn, '--force' => true]);
            $this->assertSame(0, $remigrateCode, 'Re-migrate after rollback must exit 0. Output: ' . Artisan::output());

            foreach (['shipments', 'ceisa_documents', 'employees', 'todos', 'sales_orders', 'sales_visits'] as $table) {
                $this->assertTrue(Schema::hasTable($table), "Table '{$table}' must exist after rollback + re-migrate.");
            }
        });
    }

    // =========================================================================
    // Feature 28 — R4.2: Backup, Timezone & Repo Cleanup
    // =========================================================================

    /**
     * @testdox T1-R4.2-01: php artisan backup:archive-10yr --type=db succeeds on Laravel 13 without getDoctrineSchemaManager
     */
    public function test_t1_r4_2_01_backup_archive_10yr_type_db_succeeds_on_laravel_13(): void
    {
        $archiveBase = storage_path('app/backups/archive_10yr');
        $beforeFiles = $this->snapshotRelativeFiles($archiveBase);
        $manifestExistedBefore = file_exists($archiveBase . '/manifest_retention_10yr.json');
        $manifestBackup = $manifestExistedBefore ? file_get_contents($archiveBase . '/manifest_retention_10yr.json') : null;

        try {
            $commandSource = (string) file_get_contents(app_path('Console/Commands/BackupSystemArchiveCommand.php'));
            $this->assertStringNotContainsString(
                'getDoctrineSchemaManager',
                $commandSource,
                'BackupSystemArchiveCommand must not call removed Laravel <11 getDoctrineSchemaManager().'
            );

            $exitCode = Artisan::call('backup:archive-10yr', ['--type' => 'db']);
            $output = Artisan::output();

            $this->assertSame(0, $exitCode, "backup:archive-10yr --type=db must exit 0. Output:\n{$output}");
            $this->assertStringNotContainsString('getDoctrineSchemaManager', $output);
            $this->assertStringNotContainsString('[ERR]', $output);

            $dbDir = $archiveBase . '/database';
            $this->assertDirectoryExists($dbDir);

            $afterFiles = $this->snapshotRelativeFiles($dbDir);
            $newDbFiles = array_values(array_diff($afterFiles, $beforeFiles));
            $this->assertNotEmpty(
                $newDbFiles,
                'backup:archive-10yr --type=db must create a database archive file in storage/app/backups/archive_10yr/database.'
            );
            $this->assertGreaterThan(0, filesize($newDbFiles[0]), 'Generated DB backup file must be non-empty.');
        } finally {
            $afterAll = $this->snapshotRelativeFiles($archiveBase);
            foreach (array_diff($afterAll, $beforeFiles) as $created) {
                @unlink($created);
            }
            if ($manifestExistedBefore && $manifestBackup !== null) {
                @file_put_contents($archiveBase . '/manifest_retention_10yr.json', $manifestBackup);
            }
        }
    }

    /**
     * @testdox T1-R4.2-02: php artisan backup:archive-10yr --type=all archives DB and private documents
     */
    public function test_t1_r4_2_02_backup_archive_10yr_type_all_archives_db_and_manifest(): void
    {
        $archiveBase = storage_path('app/backups/archive_10yr');
        $beforeFiles = $this->snapshotRelativeFiles($archiveBase);
        $manifestExistedBefore = file_exists($archiveBase . '/manifest_retention_10yr.json');
        $manifestBackup = $manifestExistedBefore ? file_get_contents($archiveBase . '/manifest_retention_10yr.json') : null;

        Storage::disk('private')->put('shipment_docs/r4_archive_probe.pdf', $this->makeFakePdfBytes('R4 ARCHIVE DOC'));

        try {
            $exitCode = Artisan::call('backup:archive-10yr', ['--type' => 'all']);
            $output = Artisan::output();

            $this->assertSame(0, $exitCode, "backup:archive-10yr --type=all must exit 0. Output:\n{$output}");
            $this->assertStringNotContainsString('getDoctrineSchemaManager', $output);
            $this->assertStringNotContainsString('[ERR]', $output);

            $manifestPath = $archiveBase . '/manifest_retention_10yr.json';
            $this->assertFileExists($manifestPath);

            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            $this->assertIsArray($manifest);
            $this->assertNotEmpty($manifest);
            $this->assertSame('VERIFIED_ACTIVE', $manifest[0]['status'] ?? null);
            $this->assertArrayHasKey('customs_documents', $manifest[0]['document_categories'] ?? []);

            $afterDbFiles = $this->snapshotRelativeFiles($archiveBase . '/database');
            $newDbFiles = array_values(array_diff($afterDbFiles, $beforeFiles));
            $this->assertNotEmpty($newDbFiles, '--type=all must produce a DB archive artifact alongside manifest.');
        } finally {
            $afterAll = $this->snapshotRelativeFiles($archiveBase);
            foreach (array_diff($afterAll, $beforeFiles) as $created) {
                @unlink($created);
            }
            if ($manifestExistedBefore && $manifestBackup !== null) {
                @file_put_contents($archiveBase . '/manifest_retention_10yr.json', $manifestBackup);
            }
        }
    }

    /**
     * @testdox T1-R4.2-03: Configured application & schedule timezone is Asia/Jakarta (WIB)
     */
    public function test_t1_r4_2_03_application_and_schedule_timezone_is_asia_jakarta(): void
    {
        $this->assertSame(
            'Asia/Jakarta',
            config('app.timezone'),
            'config/app.php timezone must resolve to Asia/Jakarta (WIB / UTC+7), not UTC.'
        );

        $envExamplePath = base_path('.env.example');
        $this->assertFileExists($envExamplePath, '.env.example must exist at repository root.');
        $this->assertMatchesRegularExpression(
            '/^APP_TIMEZONE\s*=\s*["\']?Asia\/Jakarta["\']?/m',
            (string) file_get_contents($envExamplePath)
        );

        $exitCode = Artisan::call('schedule:list', ['--json' => true]);
        $scheduleOutput = Artisan::output();

        $this->assertSame(0, $exitCode);
        $events = json_decode($scheduleOutput, true);
        $this->assertIsArray($events);
        $this->assertGreaterThanOrEqual(10, count($events), 'All scheduled ERP commands must be registered.');

        $commands = [];
        foreach ($events as $event) {
            $this->assertSame(
                'Asia/Jakarta',
                $event['timezone'] ?? null,
                'Every scheduled command must use Asia/Jakarta timezone.'
            );
            $commands[] = (string) ($event['command'] ?? '');
        }

        $allCommands = implode("\n", $commands);
        $this->assertStringContainsString('backup:archive-10yr', $allCommands);
        $this->assertStringContainsString('shipment:check-demurrage', $allCommands);
        $this->assertStringContainsString('ops:health-check', $allCommands);
        $this->assertStringContainsString('hrm:check-pkwt-reminders', $allCommands);
        $this->assertStringContainsString('email:sync-imap', $allCommands);
        $this->assertStringContainsString('email:dispatch-scheduled', $allCommands);
    }

    /**
     * @testdox T1-R4.2-04: .env.example exists and contains safe placeholder keys with zero real secrets
     */
    public function test_t1_r4_2_04_env_example_exists_with_safe_placeholders_and_zero_secrets(): void
    {
        $envExamplePath = base_path('.env.example');
        $this->assertFileExists($envExamplePath, '.env.example must exist at repository root.');

        $content = (string) file_get_contents($envExamplePath);
        $this->assertNotEmpty(trim($content));

        foreach (['APP_TIMEZONE=Asia/Jakarta', 'CEISA_', 'AI_', 'META_', 'QUEUE_CONNECTION='] as $requiredKey) {
            $this->assertStringContainsString($requiredKey, $content, ".env.example must define {$requiredKey}.");
        }

        $this->assertStringNotContainsString('abc-' . 'tunnel.us', $content);
        $this->assertStringNotContainsString('PasswordCeisa123!', $content);
        $this->assertDoesNotMatchRegularExpression('/\bsk-[A-Za-z0-9_-]{16,}/', $content);
    }

    /**
     * @testdox T1-R4.2-05: Connecting social account does NOT inject rand(800, 4500) fake follower counts
     */
    public function test_t1_r4_2_05_connect_social_account_does_not_inject_random_follower_counts(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-ADM');

        $res1 = $this->post('/setting/social/connect', [
            'platform' => 'instagram',
            'account_name' => 'PT Agung Trans Solusindo IG',
            'username' => '@agungtrans.official',
        ]);
        $this->assertContains($res1->getStatusCode(), [200, 302]);
        $res1->assertSessionHasNoErrors();

        $res2 = $this->post('/setting/social/connect', [
            'platform' => 'linkedin',
            'account_name' => 'PT Agung Trans Solusindo LI',
            'username' => 'agung-trans-solusindo',
        ]);
        $this->assertContains($res2->getStatusCode(), [200, 302]);
        $res2->assertSessionHasNoErrors();

        $ig = SocialMediaAccount::where('platform', 'instagram')->firstOrFail();
        $li = SocialMediaAccount::where('platform', 'linkedin')->firstOrFail();

        $this->assertSame(0, (int) $ig->followers_count, 'Connected social account must start with deterministic 0 followers, never rand(800, 4500).');
        $this->assertSame(0, (int) $li->followers_count, 'Connected social account must start with deterministic 0 followers, never rand(800, 4500).');
    }

    // =========================================================================
    // Feature 29 — R4.3: Full 35+ PHPUnit Suite & Honest Docs
    // =========================================================================

    /**
     * @testdox T1-R4.3-01: Unit test suite (tests/Unit) passes 100%
     */
    public function test_t1_r4_3_01_unit_test_suite_passes_100_percent(): void
    {
        $result = $this->runPhpunitSubprocess(['tests/Unit'], 60);
        $this->assertPhpunitPassed($result, 'tests/Unit');
    }

    /**
     * @testdox T1-R4.3-02: Security test suite (tests/Feature/Security) passes 100%
     */
    public function test_t1_r4_3_02_security_test_suite_passes_100_percent(): void
    {
        $result = $this->runPhpunitSubprocess(['tests/Feature/Security'], 90);
        $this->assertPhpunitPassed($result, 'tests/Feature/Security');
    }

    /**
     * @testdox T1-R4.3-03: TimDocumentWorkflowTest executes rapidly (< 10s) without external HTTP hang
     */
    public function test_t1_r4_3_03_tim_document_workflow_test_executes_rapidly_without_http_hang(): void
    {
        $result = $this->runPhpunitSubprocess(['tests/Feature/TimDocumentWorkflowTest.php'], 30);
        $this->assertPhpunitPassed($result, 'TimDocumentWorkflowTest');
        $this->assertLessThan(
            10.0,
            $result['elapsed'],
            sprintf('TimDocumentWorkflowTest must complete in < 10s with mocked HTTP (took %.2fs).', $result['elapsed'])
        );
    }

    /**
     * @testdox T1-R4.3-04: Full non-E2E repository PHPUnit suite passes 100% in < 300s
     */
    public function test_t1_r4_3_04_full_non_e2e_phpunit_suite_passes_100_percent(): void
    {
        $tempConfig = storage_path('framework/testing/r4_non_e2e_phpunit.xml');
        $phpunitXml = (string) file_get_contents(base_path('phpunit.xml'));

        // Exclude tests/Feature/E2E cleanly so there is zero recursive E2E execution
        $scopedXml = str_replace(
            '<directory>tests/Feature</directory>',
            "<directory>tests/Feature</directory>\n            <exclude>tests/Feature/E2E</exclude>",
            $phpunitXml
        );
        $scopedXml = str_replace('bootstrap="vendor/autoload.php"', 'bootstrap="../../../vendor/autoload.php"', $scopedXml);
        $scopedXml = str_replace('<directory>tests/Unit</directory>', '<directory>../../../tests/Unit</directory>', $scopedXml);
        $scopedXml = str_replace('<directory>tests/Feature</directory>', '<directory>../../../tests/Feature</directory>', $scopedXml);
        $scopedXml = str_replace('<exclude>tests/Feature/E2E</exclude>', '<exclude>../../../tests/Feature/E2E</exclude>', $scopedXml);
        $scopedXml = str_replace('<directory>app</directory>', '<directory>../../../app</directory>', $scopedXml);

        file_put_contents($tempConfig, $scopedXml);

        try {
            $result = $this->runPhpunitSubprocess(['-c', $tempConfig], 360);
            $this->assertPhpunitPassed($result, 'Full non-E2E PHPUnit suite');
            $this->assertLessThan(
                300.0,
                $result['elapsed'],
                sprintf('Full non-E2E PHPUnit suite must complete in < 300s (took %.2fs).', $result['elapsed'])
            );
        } finally {
            @unlink($tempConfig);
        }
    }

    /**
     * @testdox T1-R4.3-05: Remediation docs match actual verified codebase and real test file counts without false claims
     */
    public function test_t1_r4_3_05_remediation_docs_match_actual_verified_state(): void
    {
        $testReportPath = base_path('docs/remediation/TEST_EXECUTION_REPORT.md');
        $trackerPath = base_path('docs/remediation/REMEDIATION_TRACKER.md');

        $this->assertFileExists($testReportPath);
        $this->assertFileExists($trackerPath);

        $testReport = (string) file_get_contents($testReportPath);
        $tracker = (string) file_get_contents($trackerPath);

        // Count actual non-E2E *Test.php files on disk
        $nonE2eFiles = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('tests')));
        foreach ($it as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
                $norm = str_replace('\\', '/', $file->getPathname());
                if (!str_contains($norm, '/tests/Feature/E2E/')) {
                    $nonE2eFiles[] = $norm;
                }
            }
        }
        $actualCount = count($nonE2eFiles);
        $this->assertGreaterThanOrEqual(33, $actualCount);

        // Ensure TEST_EXECUTION_REPORT no longer passes off 5/33 files (22 tests) as "100% of the repo"
        $this->assertStringNotContainsString(
            '| **TOTAL** | **Enterprise Test Coverage** | **22** |',
            $testReport,
            'TEST_EXECUTION_REPORT.md must be updated with real full-suite test counts instead of the stale 22-test subset claim.'
        );

        // Ensure REMEDIATION_TRACKER honesty matches OpenAiCustomsService reality (zero abc-tunnel.us)
        $openAiSource = (string) file_get_contents(app_path('Services/Ai/OpenAiCustomsService.php'));
        $this->assertStringNotContainsString('abc-' . 'tunnel.us', $openAiSource);
        $this->assertStringContainsString('VERIFIED', $tracker);
    }
}
