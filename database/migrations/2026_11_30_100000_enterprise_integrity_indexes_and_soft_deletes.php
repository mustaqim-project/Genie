<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees') && !Schema::hasColumn('employees', 'deleted_at')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->softDeletes();
            });
        }

        $indexes = [
            ['shipments', ['status_tahap', 'created_at'], 'idx_shipments_status_created'],
            ['vendor_bills', ['status', 'due_date'], 'idx_vendor_bills_status_due'],
            ['client_invoices', ['status', 'due_date'], 'idx_client_invoices_status_due'],
            ['todos', ['assigned_to_user_id', 'status'], 'idx_todos_assignee_status'],
            ['journal_entries', ['entry_date', 'source_type'], 'idx_journal_entries_date_source'],
        ];

        foreach ($indexes as [$tableName, $columns, $indexName]) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            foreach ($columns as $col) {
                if (!Schema::hasColumn($tableName, $col)) {
                    continue 2;
                }
            }
            try {
                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                    $table->index($columns, $indexName);
                });
            } catch (\Throwable) {
                // Index already exists on target connection
            }
        }
    }

    public function down(): void
    {
        $indexes = [
            ['shipments', 'idx_shipments_status_created'],
            ['vendor_bills', 'idx_vendor_bills_status_due'],
            ['client_invoices', 'idx_client_invoices_status_due'],
            ['todos', 'idx_todos_assignee_status'],
            ['journal_entries', 'idx_journal_entries_date_source'],
        ];

        foreach ($indexes as [$tableName, $indexName]) {
            if (Schema::hasTable($tableName)) {
                try {
                    Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                        $table->dropIndex($indexName);
                    });
                } catch (\Throwable) {
                    // ignore
                }
            }
        }

        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'deleted_at')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
