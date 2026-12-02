<?php

namespace Tests\Feature\Accounting;

use App\Models\ChartOfAccount;
use App\Services\Accounting\AccountingService;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountingServiceCoaCacheTest extends TestCase
{
    use RefreshDatabase;

    private static ?string $firstTestCoaUuid = null;

    public function test_coa_cache_reuses_lookup_within_same_request_without_extra_queries(): void
    {
        $this->seed(ChartOfAccountSeeder::class);

        $expectedId = ChartOfAccount::where('code', '5-2100')->value('id');
        $this->assertNotNull($expectedId);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $firstLookup = AccountingService::getCoaId('5-2100');
        $queriesAfterFirstLookup = count(DB::getQueryLog());

        $secondLookup = AccountingService::getCoaId('1-1130');
        $thirdLookup = AccountingService::getCoaId('5-2100');
        $queriesAfterCachedLookups = count(DB::getQueryLog());

        DB::disableQueryLog();

        $this->assertSame($expectedId, $firstLookup);
        $this->assertSame($expectedId, $thirdLookup);
        $this->assertNotNull($secondLookup);
        $this->assertSame(1, $queriesAfterFirstLookup);
        $this->assertSame(1, $queriesAfterCachedLookups);
    }

    public function test_coa_cache_invalidates_on_chart_of_account_created_updated_and_deleted(): void
    {
        $this->assertNull(AccountingService::getCoaId('9-9901'));

        $coa = ChartOfAccount::create([
            'code' => '9-9901',
            'name' => 'Akun Uji Mutasi',
            'type' => 'EXPENSE',
        ]);

        $this->assertSame($coa->id, AccountingService::getCoaId('9-9901'));

        $coa->update(['code' => '9-9902']);

        $this->assertNull(AccountingService::getCoaId('9-9901'));
        $this->assertSame($coa->id, AccountingService::getCoaId('9-9902'));

        $coa->delete();

        $this->assertNull(AccountingService::getCoaId('9-9902'));
    }

    public function test_coa_cache_invalidates_on_transaction_rollback_and_scoped_reset(): void
    {
        $this->seed(ChartOfAccountSeeder::class);
        $seededId = AccountingService::getCoaId('5-2100');
        $this->assertNotNull($seededId);

        DB::beginTransaction();
        $rolledBackCoa = ChartOfAccount::create([
            'code' => '9-9903',
            'name' => 'Akun Rollback',
            'type' => 'EXPENSE',
        ]);
        $this->assertSame($rolledBackCoa->id, AccountingService::getCoaId('9-9903'));
        DB::rollBack();

        $this->assertNull(AccountingService::getCoaId('9-9903'));
        $this->assertSame($seededId, AccountingService::getCoaId('5-2100'));

        // Simulate Octane/queue request boundary scoped instance flush
        app()->forgetScopedInstances();
        $this->assertSame($seededId, AccountingService::getCoaId('5-2100'));
    }

    public function test_coa_cache_invalidates_when_pdo_connection_changes_within_same_container(): void
    {
        $this->seed(ChartOfAccountSeeder::class);
        $originalId = AccountingService::getCoaId('5-2100');
        $this->assertNotNull($originalId);

        $defaultConnection = DB::getDefaultConnection();

        $pdoOne = new \PDO('sqlite::memory:');
        $pdoOne->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdoOne->exec('CREATE TABLE chart_of_accounts (id TEXT PRIMARY KEY, code TEXT UNIQUE, name TEXT, type TEXT, parent_id TEXT NULL, deleted_at TEXT NULL, created_at TEXT NULL, updated_at TEXT NULL)');
        $uuidOne = (string) Str::uuid();
        $pdoOne->prepare('INSERT INTO chart_of_accounts (id, code, name, type) VALUES (?, ?, ?, ?)')->execute([$uuidOne, '5-2100', 'Beban Gaji PDO 1', 'EXPENSE']);

        $pdoTwo = new \PDO('sqlite::memory:');
        $pdoTwo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdoTwo->exec('CREATE TABLE chart_of_accounts (id TEXT PRIMARY KEY, code TEXT UNIQUE, name TEXT, type TEXT, parent_id TEXT NULL, deleted_at TEXT NULL, created_at TEXT NULL, updated_at TEXT NULL)');
        $uuidTwo = (string) Str::uuid();
        $pdoTwo->prepare('INSERT INTO chart_of_accounts (id, code, name, type) VALUES (?, ?, ?, ?)')->execute([$uuidTwo, '5-2100', 'Beban Gaji PDO 2', 'EXPENSE']);

        config(['database.connections.sqlite_coa_test' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);

        DB::setDefaultConnection('sqlite_coa_test');

        try {
            $altConnection = DB::connection('sqlite_coa_test');
            $altConnection->setPdo($pdoOne);
            $this->assertSame($uuidOne, AccountingService::getCoaId('5-2100'));

            // Replace PDO on the same connection name + :memory: database within the same container
            $altConnection->setPdo($pdoTwo);
            $this->assertSame($uuidTwo, AccountingService::getCoaId('5-2100'));
            $this->assertNotSame($uuidOne, $uuidTwo);
            $this->assertNotSame($originalId, $uuidTwo);
        } finally {
            DB::setDefaultConnection($defaultConnection);
            DB::purge('sqlite_coa_test');
            AccountingService::flushCoaCache();
        }
    }

    public function test_refresh_database_step_one_populates_coa_cache(): void
    {
        $this->seed(ChartOfAccountSeeder::class);
        self::$firstTestCoaUuid = AccountingService::getCoaId('5-2100');

        $this->assertNotNull(self::$firstTestCoaUuid);
        $this->assertSame(ChartOfAccount::where('code', '5-2100')->value('id'), self::$firstTestCoaUuid);
    }

    public function test_refresh_database_step_two_never_serves_stale_uuid_from_prior_test(): void
    {
        $this->seed(ChartOfAccountSeeder::class);
        $freshDbUuid = ChartOfAccount::where('code', '5-2100')->value('id');
        $resolvedUuid = AccountingService::getCoaId('5-2100');

        $this->assertNotNull($freshDbUuid);
        $this->assertSame($freshDbUuid, $resolvedUuid);
        if (self::$firstTestCoaUuid !== null) {
            $this->assertNotSame(self::$firstTestCoaUuid, $resolvedUuid);
        }
    }

    public function test_coa_cache_invalidates_on_raw_db_table_and_eloquent_mass_mutations(): void
    {
        $this->seed(ChartOfAccountSeeder::class);

        $orig52100 = AccountingService::getCoaId('5-2100');
        $orig11130 = AccountingService::getCoaId('1-1130');
        $this->assertNotNull($orig52100);
        $this->assertNotNull($orig11130);

        // 1. Raw DB::table update & delete bypasses Eloquent model events
        $rawUpdatedUuid = (string) Str::uuid();
        DB::table('chart_of_accounts')->where('code', '5-2100')->update(['id' => $rawUpdatedUuid]);
        DB::table('chart_of_accounts')->where('code', '1-1130')->delete();

        $this->assertSame($rawUpdatedUuid, AccountingService::getCoaId('5-2100'));
        $this->assertNull(AccountingService::getCoaId('1-1130'));

        // 2. Raw DB::table insert
        $rawInsertedUuid = (string) Str::uuid();
        DB::table('chart_of_accounts')->insert([
            'id' => $rawInsertedUuid,
            'code' => '9-9910',
            'name' => 'Raw Insert COA',
            'type' => 'EXPENSE',
        ]);
        $this->assertSame($rawInsertedUuid, AccountingService::getCoaId('9-9910'));

        // 3. Eloquent mass query update & delete bypasses model events
        $massUpdatedUuid = (string) Str::uuid();
        ChartOfAccount::where('code', '5-2100')->update(['id' => $massUpdatedUuid]);
        $this->assertSame($massUpdatedUuid, AccountingService::getCoaId('5-2100'));

        ChartOfAccount::where('code', '5-2100')->delete();
        $this->assertNull(AccountingService::getCoaId('5-2100'));
    }
}
