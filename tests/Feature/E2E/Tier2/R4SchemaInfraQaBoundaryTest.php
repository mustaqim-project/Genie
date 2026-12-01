<?php

namespace Tests\Feature\E2E\Tier2;

use App\Models\AttendanceLog;
use App\Models\BiometricConsent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Feature\E2E\E2ETestCase;

/**
 * E2E Tier 2 (Boundary, Corner & Negative) — R4.1, R4.2, R4.3:
 * DB FK constraint enforcement, orphan table consolidation, idempotent seeding,
 * CLI error handling, root cleanup, biometric purge boundaries, and test suite isolation.
 */
class R4SchemaInfraQaBoundaryTest extends E2ETestCase
{
    /**
     * Execute a callback against an isolated SQLite :memory: connection without disturbing RefreshDatabase or MySQL.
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
     * Run PHPUnit via Symfony Process safely (never targeting tests/Feature/E2E).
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
    // Feature 27 — R4.1: Boundary & Negative
    // =========================================================================

    /**
     * @testdox T2-R4.1-01: Foreign key violation on todos.assigned_to_user_id and sales_orders.quotation_id rejected at DB layer
     */
    public function test_t2_r4_1_01_fk_violation_on_todos_and_sales_orders_rejected_at_db_layer(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');

        $todoFailed = false;
        try {
            DB::table('todos')->insert([
                'id' => (string) Str::uuid(),
                'title' => 'Bogus FK Todo',
                'priority' => 'HIGH',
                'status' => 'TODO',
                'assigned_to_user_id' => (string) Str::uuid(),
                'created_by_user_id' => (string) Str::uuid(),
                'category' => 'CUSTOMS',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $todoFailed = true;
        }
        $this->assertTrue($todoFailed, 'todos.assigned_to_user_id must enforce a DB foreign key constraint against users(id).');

        $salesOrderFailed = false;
        try {
            DB::table('sales_orders')->insert([
                'id' => (string) Str::uuid(),
                'order_number' => 'SO-BOGUS-' . strtoupper(Str::random(6)),
                'quotation_id' => (string) Str::uuid(),
                'client_id' => (string) Str::uuid(),
                'order_date' => now()->toDateString(),
                'total_amount_idr' => 1000000,
                'status' => 'DRAFT',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $salesOrderFailed = true;
        }
        $this->assertTrue($salesOrderFailed, 'sales_orders.quotation_id / client_id must enforce DB foreign key constraints.');
    }

    /**
     * @testdox T2-R4.1-02: Foreign key violation on employees.user_id and sales_visits.client_id rejected at DB layer
     */
    public function test_t2_r4_1_02_fk_violation_on_employees_user_id_and_sales_visits_client_id_rejected(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');

        $employeeFailed = false;
        try {
            DB::table('employees')->insert([
                'id' => (string) Str::uuid(),
                'nik' => 'NIK-BOGUS-' . strtoupper(Str::random(5)),
                'user_id' => (string) Str::uuid(),
                'full_name' => 'Bogus FK Employee',
                'status' => 'ACTIVE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $employeeFailed = true;
        }
        $this->assertTrue($employeeFailed, 'employees.user_id must enforce a DB foreign key constraint against users(id).');

        $this->seedRolesAndPermissions();
        $validUser = $this->createUserWithRole('R-AM');

        $visitFailed = false;
        try {
            DB::table('sales_visits')->insert([
                'id' => (string) Str::uuid(),
                'sales_user_id' => $validUser->id,
                'client_id' => (string) Str::uuid(),
                'check_in_time' => now(),
                'latitude' => -6.1038,
                'longitude' => 106.8825,
                'result_status' => 'INTERESTED',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $visitFailed = true;
        }
        $this->assertTrue($visitFailed, 'sales_visits.client_id must enforce a DB foreign key constraint against clients(id).');
    }

    /**
     * @testdox T2-R4.1-03: Schema check confirms 55 zero-ref orphan tables & duplicate documents table are consolidated/removed
     */
    public function test_t2_r4_1_03_zero_reference_orphan_tables_are_consolidated_or_removed(): void
    {
        // Build corpus of all PHP files in app/ and database/seeders/
        $corpusParts = [];
        foreach ([app_path(), database_path('seeders')] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $corpusParts[] = (string) file_get_contents($file->getPathname());
                }
            }
        }
        $corpus = implode("\n", $corpusParts);

        $rows = DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
        $migratedTables = array_map(fn ($r) => (string) $r->name, $rows);

        $frameworkAndFkAllowed = [
            'migrations',
            'cache',
            'cache_locks',
            'jobs',
            'job_batches',
            'failed_jobs',
            'sessions',
            'password_reset_tokens',
            'client_portal_tokens', // FK target of client_portal_activity.token_id (tested in T2-R4.1-05)
        ];

        $unreferencedTables = [];
        foreach ($migratedTables as $table) {
            if (in_array($table, $frameworkAndFkAllowed, true)) {
                continue;
            }
            if (!preg_match('/\b' . preg_quote($table, '/') . '\b/', $corpus)) {
                $unreferencedTables[] = $table;
            }
        }

        $this->assertSame(
            [],
            $unreferencedTables,
            'All zero-reference orphan blueprint tables must be pruned or actively wired into app/models. Remaining unreferenced tables: ' . implode(', ', $unreferencedTables)
        );

        $this->assertFalse(
            Schema::hasTable('documents'),
            "Duplicate orphan table 'documents' (which conflicted with 'shipment_documents') must be removed."
        );
    }

    /**
     * @testdox T2-R4.1-04: Re-running DatabaseSeeder twice consecutively is idempotent
     */
    public function test_t2_r4_1_04_rerunning_database_seeder_twice_is_idempotent(): void
    {
        $this->withIsolatedSqliteConnection('sqlite_r4_idempotent', function (string $conn): void {
            $this->assertSame(0, Artisan::call('migrate', ['--database' => $conn, '--force' => true]));

            $firstSeed = Artisan::call('db:seed', ['--database' => $conn, '--force' => true]);
            $this->assertSame(0, $firstSeed, 'First db:seed must exit 0.');

            $secondSeed = Artisan::call('db:seed', ['--database' => $conn, '--force' => true]);
            $this->assertSame(0, $secondSeed, 'Second consecutive db:seed must exit 0 without unique-constraint errors.');

            $this->assertSame(12, (int) DB::table('roles')->count(), 'Exactly 12 roles must exist after double seed.');
            $totalPerms = (int) DB::table('permissions')->count();
            $distinctPermCodes = (int) DB::table('permissions')->distinct()->count('code');
            $this->assertSame($totalPerms, $distinctPermCodes, 'Permission codes must remain unique.');
            $this->assertGreaterThanOrEqual(37, $totalPerms);
        });
    }

    /**
     * @testdox T2-R4.1-05: client_portal_activity accepts valid token_id FK with foreign key checks active
     */
    public function test_t2_r4_1_05_client_portal_activity_accepts_valid_token_id_fk(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');

        $client = $this->createEligibleClient(90);
        $shipment = $this->createRealisticShipment($client);

        $tokenId = (string) Str::uuid();
        DB::table('client_portal_tokens')->insert([
            'id' => $tokenId,
            'client_id' => $client->id,
            'token_hash' => hash('sha256', Str::random(40)),
            'expires_at' => now()->addDays(7),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activityId = (string) Str::uuid();
        DB::table('client_portal_activity')->insert([
            'id' => $activityId,
            'token_id' => $tokenId,
            'action' => 'VIEW_STATUS',
            'shipment_id' => $shipment->id,
            'ip' => '127.0.0.1',
            'device' => 'E2E Test Agent',
            'created_at' => now(),
        ]);

        $this->assertDatabaseHas('client_portal_activity', [
            'id' => $activityId,
            'token_id' => $tokenId,
            'shipment_id' => $shipment->id,
            'action' => 'VIEW_STATUS',
        ]);
    }

    // =========================================================================
    // Feature 28 — R4.2: Boundary & Negative
    // =========================================================================

    /**
     * @testdox T2-R4.2-01: php artisan route:list --json executes cleanly without dead DoController/TrafficController imports
     */
    public function test_t2_r4_2_01_route_list_json_clean_and_no_dead_controller_imports(): void
    {
        $exitCode = Artisan::call('route:list', ['--json' => true]);
        $jsonOutput = Artisan::output();

        $this->assertSame(0, $exitCode, 'route:list --json must exit 0.');
        $routes = json_decode($jsonOutput, true);
        $this->assertIsArray($routes);
        $this->assertNotEmpty($routes);

        $this->assertStringNotContainsString('DoController', $jsonOutput);
        $this->assertStringNotContainsString('TrafficController', $jsonOutput);

        $webRoutesSource = (string) file_get_contents(base_path('routes/web.php'));
        $this->assertDoesNotMatchRegularExpression('/use\s+App\\\\Http\\\\Controllers\\\\DoController\s*;/', $webRoutesSource);
        $this->assertDoesNotMatchRegularExpression('/use\s+App\\\\Http\\\\Controllers\\\\TrafficController\s*;/', $webRoutesSource);
    }

    /**
     * @testdox T2-R4.2-02: Invalid --type=invalid on backup:archive-10yr fails gracefully with non-zero exit code
     */
    public function test_t2_r4_2_02_invalid_type_on_backup_archive_10yr_fails_gracefully(): void
    {
        $exitCode = Artisan::call('backup:archive-10yr', ['--type' => 'invalid']);
        $output = Artisan::output();

        $this->assertNotSame(
            0,
            $exitCode,
            "backup:archive-10yr --type=invalid must return non-zero exit code instead of succeeding silently. Output:\n{$output}"
        );
        $this->assertMatchesRegularExpression('/(invalid|tidak valid|error|db, docs, all)/i', $output);
    }

    /**
     * @testdox T2-R4.2-03: Repository root contains zero leftover dump or debug files
     */
    public function test_t2_r4_2_03_repository_root_contains_zero_leftover_dump_or_debug_files(): void
    {
        $rootEntries = scandir(base_path()) ?: [];
        $forbiddenExact = [
            'PATS_CEISA',
            'rendered_document_show.html',
            'all_activetab.php',
            'check_balance.php',
            'check_balance_rendered.php',
            'check_ceisa.php',
            'check_depth.php',
            'extract_scripts.php',
            'find_div_close.php',
            'find_preview.php',
            'inspect_lines.php',
            'inspect_modals.php',
            'inspect_table.php',
            'read_script8.php',
            'show_line.php',
            'test_dom.php',
            'test_view_depth.php',
        ];

        $leftovers = [];
        foreach ($rootEntries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (
                in_array($entry, $forbiddenExact, true)
                || preg_match('/^script_\d+\.js$/', $entry)
                || preg_match('/^trace_.*\.php$/', $entry)
            ) {
                $leftovers[] = $entry;
            }
        }

        $this->assertSame(
            [],
            $leftovers,
            'Repository root must be clean of leftover dump/debug files. Found: ' . implode(', ', $leftovers)
        );
    }

    /**
     * @testdox T2-R4.2-04: biometric:purge-expired purges only records > 2 years old and preserves recent biometrics (BR-11)
     */
    public function test_t2_r4_2_04_biometric_purge_expired_purges_only_older_than_two_years(): void
    {
        $this->seedRolesAndPermissions();

        $expiredUser = $this->createUserWithRole('R-FLD', ['name' => 'Expired Biometric Staff']);
        $expiredEmp = $this->createEmployeeForUser($expiredUser, [
            'face_data' => '[0.11,0.22,0.33]',
            'photo_url' => 'expired_face_r4.png',
        ]);
        BiometricConsent::create([
            'employee_id' => $expiredEmp->id,
            'consent_at' => now()->subYears(3),
            'retention_until' => now()->subDays(5)->toDateString(),
        ]);
        $expiredLog = AttendanceLog::create([
            'employee_id' => $expiredEmp->id,
            'kind' => 'CLOCK_IN',
            'at' => now()->subYears(2)->subDays(10),
            'face_match' => 0.91,
            'valid' => true,
            'photo_url' => 'expired_att_r4.png',
        ]);

        $recentUser = $this->createUserWithRole('R-DOC', ['name' => 'Recent Biometric Staff']);
        $recentEmp = $this->createEmployeeForUser($recentUser, [
            'face_data' => '[0.44,0.55,0.66]',
            'photo_url' => 'recent_face_r4.png',
        ]);
        BiometricConsent::create([
            'employee_id' => $recentEmp->id,
            'consent_at' => now()->subMonths(6),
            'retention_until' => now()->addYears(1)->toDateString(),
        ]);
        $recentLog = AttendanceLog::create([
            'employee_id' => $recentEmp->id,
            'kind' => 'CLOCK_IN',
            'at' => now()->subMonths(6),
            'face_match' => 0.96,
            'valid' => true,
            'photo_url' => 'recent_att_r4.png',
        ]);

        Storage::disk('private')->put('attendances/expired_att_r4.png', $this->makeFakePngBytes());
        Storage::disk('private')->put('attendances/recent_att_r4.png', $this->makeFakePngBytes());
        Storage::disk('private')->put('biometrics/expired_face_r4.png', $this->makeFakePngBytes());
        Storage::disk('private')->put('biometrics/recent_face_r4.png', $this->makeFakePngBytes());

        $exitCode = Artisan::call('biometric:purge-expired');
        $this->assertSame(0, $exitCode);

        $this->assertNull($expiredLog->fresh()->photo_url);
        $this->assertNull($expiredLog->fresh()->face_match);
        Storage::disk('private')->assertMissing('attendances/expired_att_r4.png');

        $this->assertNull($expiredEmp->fresh()->face_data);
        $this->assertNull($expiredEmp->fresh()->photo_url);
        Storage::disk('private')->assertMissing('biometrics/expired_face_r4.png');

        $this->assertSame('recent_att_r4.png', $recentLog->fresh()->photo_url);
        $this->assertNotNull($recentLog->fresh()->face_match);
        Storage::disk('private')->assertExists('attendances/recent_att_r4.png');

        $this->assertNotNull($recentEmp->fresh()->face_data);
        $this->assertSame('recent_face_r4.png', $recentEmp->fresh()->photo_url);
        Storage::disk('private')->assertExists('biometrics/recent_face_r4.png');
    }

    /**
     * @testdox T2-R4.2-05: php artisan session:reset-weekly-monday --force clears active sessions cleanly
     */
    public function test_t2_r4_2_05_session_reset_weekly_monday_force_clears_active_sessions(): void
    {
        $this->seedRolesAndPermissions();
        $user = $this->createUserWithRole('R-DOC');

        DB::table('sessions')->insert([
            [
                'id' => Str::random(40),
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'E2E-Test-1',
                'payload' => base64_encode('test1'),
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => Str::random(40),
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'E2E-Test-2',
                'payload' => base64_encode('test2'),
                'last_activity' => now()->subDays(10)->timestamp,
            ],
        ]);

        $this->assertSame(2, (int) DB::table('sessions')->count());

        $exitCode = Artisan::call('session:reset-weekly-monday', ['--force' => true]);
        $this->assertSame(0, $exitCode);
        $this->assertSame(0, (int) DB::table('sessions')->count());
    }

    // =========================================================================
    // Feature 29 — R4.3: Boundary & Negative
    // =========================================================================

    /**
     * @testdox T2-R4.3-01: Clean isolated SQLite :memory: DB runs zero no-such-table errors across previously failing suites
     */
    public function test_t2_r4_3_01_isolated_sqlite_memory_db_runs_zero_no_such_table_errors(): void
    {
        $targets = [
            'tests/Unit/OpenAiCustomsServiceTest.php',
            'tests/Feature/Accounting/GeneralLedgerAndLockPeriodTest.php',
            'tests/Feature/Hrm/BiometricComplianceFeatureTest.php',
            'tests/Feature/Import/BatchImportQueueAndBombTest.php',
            'tests/Feature/Logistics/DoReleaseAndDemurrageTest.php',
            'tests/Feature/Portal/PublicPortalRateLimitTest.php',
            'tests/Feature/BundleTrackingAndInspectionTest.php',
            'tests/Feature/CeisaSyncAndCallbackTest.php',
            'tests/Feature/Sprint3And4ModulesTest.php',
        ];

        $result = $this->runPhpunitSubprocess($targets, 120);
        $this->assertPhpunitPassed($result, 'Isolated SQLite :memory: schema-error suites');
    }

    /**
     * @testdox T2-R4.3-02: Zero unmocked stray HTTP or abc-tunnel references remain in app/config/tests
     */
    public function test_t2_r4_3_02_zero_stray_http_or_tunnel_references_in_code_and_tests(): void
    {
        $tunnelHost = 'abc-' . 'tunnel.us';
        $scanDirs = [
            app_path(),
            config_path(),
            resource_path('views'),
            base_path('tests/Unit'),
            base_path('tests/Feature'),
        ];

        $hits = [];
        foreach ($scanDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
            foreach ($it as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $norm = str_replace('\\', '/', $file->getPathname());
                if (str_contains($norm, '/tests/Feature/E2E/')) {
                    continue;
                }
                $content = (string) file_get_contents($file->getPathname());
                if (str_contains($content, $tunnelHost)) {
                    $hits[] = $norm;
                }
            }
        }

        $this->assertSame([], $hits, "Found leftover {$tunnelHost} references in: " . implode(', ', $hits));

        // Verify OpenAiCustomsServiceTest + TimDocumentWorkflowTest run cleanly without live outbound HTTP
        $result = $this->runPhpunitSubprocess([
            'tests/Unit/OpenAiCustomsServiceTest.php',
            'tests/Feature/TimDocumentWorkflowTest.php',
        ], 45);
        $this->assertPhpunitPassed($result, 'OpenAiCustomsServiceTest + TimDocumentWorkflowTest (offline HTTP isolation)');
    }

    /**
     * @testdox T2-R4.3-03: Previously failing 5 assertion suites pass 100%
     */
    public function test_t2_r4_3_03_previously_failing_five_assertion_suites_pass_100_percent(): void
    {
        $fiveSuites = [
            'tests/Feature/Bc20CompleteLifecycleTest.php',
            'tests/Feature/BulkDraftAndDeleteAssetsTest.php',
            'tests/Feature/CustomsTrackingIntegrationTest.php',
            'tests/Feature/DocumentEditAndRollbackPermissionsTest.php',
            'tests/Feature/RbacAuthenticationTest.php',
        ];

        foreach ($fiveSuites as $suite) {
            $this->assertFileExists(base_path($suite));
            $result = $this->runPhpunitSubprocess([$suite], 60);
            $this->assertPhpunitPassed($result, $suite);
        }
    }

    /**
     * @testdox T2-R4.3-04: All 8 converted DatabaseTransactions suites use RefreshDatabase and pass cleanly
     */
    public function test_t2_r4_3_04_converted_database_transactions_suites_use_refresh_database_and_pass(): void
    {
        $suites = [
            'tests/Feature/BundleTrackingAndInspectionTest.php',
            'tests/Feature/Sprint3And4ModulesTest.php',
            'tests/Feature/Accounting/GeneralLedgerAndLockPeriodTest.php',
            'tests/Feature/Hrm/BiometricComplianceFeatureTest.php',
            'tests/Feature/Import/BatchImportQueueAndBombTest.php',
            'tests/Feature/Logistics/DoReleaseAndDemurrageTest.php',
            'tests/Feature/Portal/PublicPortalRateLimitTest.php',
            'tests/Feature/CeisaSyncAndCallbackTest.php',
        ];

        foreach ($suites as $suite) {
            $source = (string) file_get_contents(base_path($suite));
            $this->assertStringNotContainsString(
                'DatabaseTransactions',
                $source,
                "{$suite} must be converted from DatabaseTransactions to RefreshDatabase for SQLite :memory: safety."
            );
            $this->assertStringContainsString(
                'RefreshDatabase',
                $source,
                "{$suite} must use RefreshDatabase."
            );
        }

        $suitesWithAdmin = array_merge(['tests/Feature/AdminPanelRoutesTest.php'], $suites);
        $result = $this->runPhpunitSubprocess($suitesWithAdmin, 120);
        $this->assertPhpunitPassed($result, 'AdminPanelRoutesTest + 8 converted RefreshDatabase suites');
    }

    /**
     * @testdox T2-R4.3-05: Running non-E2E test suite leaves zero dirty temporary artifacts in workspace
     */
    public function test_t2_r4_3_05_running_test_suite_leaves_zero_dirty_temp_artifacts(): void
    {
        $gitBefore = new Process(['git', 'status', '--short'], base_path(), null, null, 15);
        $gitBefore->run();
        $this->assertSame(0, $gitBefore->getExitCode(), 'git status --short must succeed.');
        $statusBefore = array_values(array_filter(explode("\n", str_replace("\r\n", "\n", trim($gitBefore->getOutput())))));

        $result = $this->runPhpunitSubprocess([
            'tests/Unit',
            'tests/Feature/AdminPanelRoutesTest.php',
            'tests/Feature/Security',
        ], 90);
        $this->assertPhpunitPassed($result, 'Clean-artifact PHPUnit check');

        $gitAfter = new Process(['git', 'status', '--short'], base_path(), null, null, 15);
        $gitAfter->run();
        $this->assertSame(0, $gitAfter->getExitCode());
        $statusAfter = array_values(array_filter(explode("\n", str_replace("\r\n", "\n", trim($gitAfter->getOutput())))));

        $newDirty = array_values(array_diff($statusAfter, $statusBefore));
        $this->assertSame(
            [],
            $newDirty,
            'Running PHPUnit must not leave new untracked/dirty artifacts in git working tree: ' . implode(', ', $newDirty)
        );
    }
}
