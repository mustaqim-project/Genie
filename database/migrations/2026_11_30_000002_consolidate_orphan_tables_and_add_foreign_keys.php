<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 57 verified orphan / duplicate blueprint tables (54 zero-ref + documents + currencies + ports)
     * listed in reverse topological order (children before parents).
     *
     * @var array<int, string>
     */
    private array $orphanTables = [
        // 2026_11_12_000002
        'jump_batch_rows',
        'jump_batches',
        // 2026_11_12_000001
        'payroll_tax_parameters',
        // 2026_10_12_000019
        'import_errors',
        'import_jobs',
        'ai_reply_rules',
        'ai_daily_reports',
        // 2026_10_12_000018
        'device_tokens',
        'crm_deals',
        'crm_pipeline_stages',
        // 2026_10_12_000015
        'sla_timers',
        'sla_policies',
        'notification_prefs',
        'notifications',
        'kpi_snapshots',
        // 2026_10_12_000014
        'container_returns',
        'claims',
        'pod_records',
        'delivery_checkpoints',
        'deliveries',
        'vendor_rates',
        'vendor_quotes',
        'delivery_vendors',
        'field_inspections',
        'shipment_hold_steps',
        'shipment_holds',
        // 2026_10_12_000013
        'carrier_invoices',
        'carrier_emails',
        'do_validity_events',
        'tracking_events',
        'shipment_containers',
        'shipment_voyages',
        'carriers',
        // 2026_10_12_000012
        'item_hs_suggestions',
        'api_sync_logs',
        'outbound_jobs',
        'customs_billings',
        'shipment_declarations',
        'document_types',
        'client_product_master',
        // 2026_10_12_000011
        'shipment_required_documents',
        'document_validations',
        'documents',
        'client_warehouses',
        'client_poa',
        'client_contacts',
        // 2026_10_12_000010
        'client_assignments',
        'integration_accounts',
        'incoterms',
        'holidays',
        'hold_types',
        'exchange_rates',
        'ports',
        'countries',
        'currencies',
        'customs_offices',
        'container_types',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Detach or re-point active-table FKs that previously targeted orphan tables
        $this->repointForeignKeyToShipmentDocuments('vendor_payments', 'proof_id');
        $this->repointForeignKeyToShipmentDocuments('employee_documents', 'file_id');
        $this->repointForeignKeyToShipmentDocuments('asset_assignments', 'handover_proof_id');

        $this->dropForeignKeysOnColumn('cash_bank_accounts', 'currency_id', 'currencies');
        $this->dropForeignKeysOnColumn('hs_regulations', 'origin_country_id', 'countries');

        // 2. Non-destructively drop verified empty orphan/duplicate tables
        Schema::disableForeignKeyConstraints();
        try {
            foreach ($this->orphanTables as $table) {
                if (Schema::hasTable($table) && DB::table($table)->count() === 0) {
                    Schema::dropIfExists($table);
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // 3. Add missing FKs on active domain tables (after sanitizing any dangling UUIDs)
        $this->addForeignKeyIfMissing('todos', 'assigned_to_user_id', 'users', 'set null', false);
        $this->addForeignKeyIfMissing('todos', 'created_by_user_id', 'users', 'set null', false);
        $this->addForeignKeyIfMissing('todos', 'shipment_id', 'shipments', 'set null', false);
        if (
            Schema::hasTable('todos')
            && Schema::hasColumn('todos', 'project_id')
            && !Schema::hasIndex('todos', 'todos_project_id_index')
        ) {
            Schema::table('todos', function (Blueprint $blueprint): void {
                $blueprint->index('project_id');
            });
        }
        $this->addForeignKeyIfMissing('todos', 'project_id', 'projects', 'set null', false);

        $this->addForeignKeyIfMissing('sales_orders', 'quotation_id', 'quotations', 'set null', false);
        $this->addForeignKeyIfMissing('sales_orders', 'client_id', 'clients', 'cascade', true);
        $this->addForeignKeyIfMissing('sales_orders', 'shipment_id', 'shipments', 'set null', false);
        $this->addForeignKeyIfMissing('sales_orders', 'created_by_user_id', 'users', 'set null', false);

        $this->addForeignKeyIfMissing('sales_visits', 'sales_user_id', 'users', 'cascade', true);
        $this->addForeignKeyIfMissing('sales_visits', 'client_id', 'clients', 'cascade', true);

        $this->addForeignKeyIfMissing('employees', 'user_id', 'users', 'set null', false);
    }

    /**
     * Reverse the migrations cleanly & idempotently.
     */
    public function down(): void
    {
        $this->dropForeignKeysOnColumn('employees', 'user_id');

        $this->dropForeignKeysOnColumn('sales_visits', 'client_id');
        $this->dropForeignKeysOnColumn('sales_visits', 'sales_user_id');

        $this->dropForeignKeysOnColumn('sales_orders', 'created_by_user_id');
        $this->dropForeignKeysOnColumn('sales_orders', 'shipment_id');
        $this->dropForeignKeysOnColumn('sales_orders', 'client_id');
        $this->dropForeignKeysOnColumn('sales_orders', 'quotation_id');

        $this->dropForeignKeysOnColumn('todos', 'project_id');
        if (Schema::hasTable('todos') && Schema::hasIndex('todos', 'todos_project_id_index')) {
            Schema::table('todos', function (Blueprint $blueprint): void {
                try {
                    $blueprint->dropIndex('todos_project_id_index');
                } catch (\Throwable) {
                    // Ignore if already dropped
                }
            });
        }
        $this->dropForeignKeysOnColumn('todos', 'shipment_id');
        $this->dropForeignKeysOnColumn('todos', 'created_by_user_id');
        $this->dropForeignKeysOnColumn('todos', 'assigned_to_user_id');

        $this->dropForeignKeysOnColumn('asset_assignments', 'handover_proof_id', 'shipment_documents');
        $this->dropForeignKeysOnColumn('employee_documents', 'file_id', 'shipment_documents');
        $this->dropForeignKeysOnColumn('vendor_payments', 'proof_id', 'shipment_documents');
    }

    private function repointForeignKeyToShipmentDocuments(string $table, string $column): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
            return;
        }

        // Drop legacy FK pointing to orphan `documents` table (or any table other than shipment_documents)
        foreach ($this->getForeignKeysForColumn($table, $column) as $fk) {
            if (($fk['foreign_table'] ?? null) !== 'shipment_documents') {
                $this->dropSpecificForeignKey($table, $column, $fk['name'] ?? null);
            }
        }

        if (Schema::hasTable('shipment_documents') && !$this->hasForeignKey($table, $column)) {
            $this->sanitizeOrphanForeignColumn($table, $column, 'shipment_documents', 'id', false);
            Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                $blueprint->foreign($column)->references('id')->on('shipment_documents')->nullOnDelete();
            });
        }
    }

    private function addForeignKeyIfMissing(
        string $table,
        string $column,
        string $referencedTable,
        string $onDelete = 'set null',
        bool $deleteDangling = false
    ): void {
        if (
            !Schema::hasTable($table)
            || !Schema::hasColumn($table, $column)
            || !Schema::hasTable($referencedTable)
            || $this->hasForeignKey($table, $column)
        ) {
            return;
        }

        $this->sanitizeOrphanForeignColumn($table, $column, $referencedTable, 'id', $deleteDangling);

        Schema::table($table, function (Blueprint $blueprint) use ($column, $referencedTable, $onDelete): void {
            $blueprint->foreign($column)
                ->references('id')
                ->on($referencedTable)
                ->onDelete($onDelete);
        });
    }

    private function sanitizeOrphanForeignColumn(
        string $table,
        string $column,
        string $referencedTable,
        string $referencedColumn = 'id',
        bool $deleteIfNotNullable = false
    ): void {
        $danglingQuery = DB::table($table)
            ->where(function ($q) use ($column, $referencedTable, $referencedColumn): void {
                $q->where($column, '')
                    ->orWhere(function ($sub) use ($column, $referencedTable, $referencedColumn): void {
                        $sub->whereNotNull($column)
                            ->whereNotIn($column, DB::table($referencedTable)->select($referencedColumn));
                    });
            });

        if ($deleteIfNotNullable) {
            $danglingQuery->delete();
        } else {
            $danglingQuery->update([$column => null]);
        }
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        return count($this->getForeignKeysForColumn($table, $column)) > 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getForeignKeysForColumn(string $table, string $column): array
    {
        if (!Schema::hasTable($table)) {
            return [];
        }

        $matches = [];
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (in_array($column, $fk['columns'] ?? [], true)) {
                $matches[] = $fk;
            }
        }

        return $matches;
    }

    private function dropForeignKeysOnColumn(string $table, string $column, ?string $onlyForeignTable = null): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
            return;
        }

        foreach ($this->getForeignKeysForColumn($table, $column) as $fk) {
            if ($onlyForeignTable !== null && ($fk['foreign_table'] ?? null) !== $onlyForeignTable) {
                continue;
            }
            $this->dropSpecificForeignKey($table, $column, $fk['name'] ?? null);
        }
    }

    private function dropSpecificForeignKey(string $table, string $column, ?string $fkName): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($column, $fkName): void {
            if (is_string($fkName) && $fkName !== '') {
                try {
                    $blueprint->dropForeign($fkName);
                    return;
                } catch (\Throwable) {
                    // Fallback to column array syntax (e.g. SQLite unnamed FKs)
                }
            }

            try {
                $blueprint->dropForeign([$column]);
            } catch (\Throwable) {
                // Ignore if already dropped
            }
        });
    }
};
