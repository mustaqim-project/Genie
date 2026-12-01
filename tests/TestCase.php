<?php

namespace Tests;

use App\Models\SystemSetting;
use App\Services\Accounting\AccountingService;
use Carbon\Carbon;
use Database\Seeders\Btki2022DatabaseSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use WithCachedConfig, WithCachedRoutes;
    /**
     * Pre-migrated and seeded SQLite :memory: PDO reused across RefreshDatabase tests via transaction rollback.
     */
    protected static ?\PDO $seededSqlitePdo = null;

    /**
     * Cached runtime config values loaded from SystemSetting after DatabaseSeeder.
     *
     * @var array<string, mixed>|null
     */
    protected static ?array $seededSystemConfig = null;

    public function seed($class = DatabaseSeeder::class)
    {
        if (
            $class === DatabaseSeeder::class
            && ! Carbon::hasTestNow()
            && $this->canUseSeededSqliteSwap()
        ) {
            $connection = DB::connection();

            if (static::$seededSqlitePdo === null) {
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }

                $unseededPdo = $connection->getPdo();
                $seededPdo = $this->cloneSqliteSchemaAndBaseline($unseededPdo);
                $connection->setPdo($seededPdo);
                parent::seed($class);

                static::$seededSqlitePdo = $connection->getPdo();
                $connection->beginTransaction();
                Cache::flush();
                AccountingService::flushCoaCache();
                SystemSetting::loadIntoConfig();
                static::$seededSystemConfig = [
                    'ceisa.company' => config('ceisa.company'),
                    'ceisa.api' => config('ceisa.api'),
                    'session.lifetime' => config('session.lifetime'),
                ];

                return $this;
            }

            if ($this->isSqliteDatabaseEmptyForSeededSwap()) {
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }

                $connection->setPdo(static::$seededSqlitePdo);
                $connection->beginTransaction();
                Cache::flush();
                AccountingService::flushCoaCache();
                if (static::$seededSystemConfig !== null) {
                    config(static::$seededSystemConfig);
                } else {
                    SystemSetting::loadIntoConfig();
                }

                return $this;
            }
        }

        return parent::seed($class);
    }

    protected function cloneSqliteSchemaAndBaseline(\PDO $sourcePdo): \PDO
    {
        $ddls = $sourcePdo
            ->query("SELECT sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 1 WHEN 'index' THEN 2 ELSE 3 END")
            ->fetchAll(\PDO::FETCH_COLUMN);

        $migRows = $sourcePdo->query('SELECT id, migration, batch FROM "migrations"')->fetchAll(\PDO::FETCH_NUM);
        $permRows = $sourcePdo->query('SELECT * FROM "permissions"')->fetchAll(\PDO::FETCH_ASSOC);

        $targetPdo = new \PDO('sqlite::memory:');
        $targetPdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $targetPdo->setAttribute(\PDO::ATTR_ORACLE_NULLS, $sourcePdo->getAttribute(\PDO::ATTR_ORACLE_NULLS));
        $targetPdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, $sourcePdo->getAttribute(\PDO::ATTR_STRINGIFY_FETCHES));

        $targetPdo->beginTransaction();
        foreach ($ddls as $sql) {
            $targetPdo->exec((string) $sql);
        }

        $migStmt = $targetPdo->prepare('INSERT INTO "migrations" (id, migration, batch) VALUES (?, ?, ?)');
        foreach ($migRows as $row) {
            $migStmt->execute($row);
        }

        if (! empty($permRows)) {
            $cols = array_keys($permRows[0]);
            $quotedCols = implode(', ', array_map(static fn (string $c): string => '"' . str_replace('"', '""', $c) . '"', $cols));
            $placeholders = implode(', ', array_fill(0, count($cols), '?'));
            $permStmt = $targetPdo->prepare("INSERT INTO \"permissions\" ({$quotedCols}) VALUES ({$placeholders})");
            foreach ($permRows as $row) {
                $permStmt->execute(array_values($row));
            }
        }

        $targetPdo->commit();

        return $targetPdo;
    }

    protected function canUseSeededSqliteSwap(): bool
    {
        if (! in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            return false;
        }

        $connection = DB::connection();

        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            return false;
        }

        return get_class($this->app->make(Btki2022DatabaseSeeder::class)) === Btki2022DatabaseSeeder::class
            && get_class($this->app->make(DatabaseSeeder::class)) === DatabaseSeeder::class;
    }

    protected function isSqliteDatabaseEmptyForSeededSwap(): bool
    {
        $pdo = DB::connection()->getPdo();

        foreach (['roles', 'users', 'hs_codes', 'chart_of_accounts', 'clients', 'shipments', 'system_settings', 'employees'] as $table) {
            try {
                if ($pdo->query("SELECT 1 FROM \"{$table}\" LIMIT 1")->fetchColumn() !== false) {
                    return false;
                }
            } catch (\Throwable) {
                return false;
            }
        }

        return true;
    }
}
