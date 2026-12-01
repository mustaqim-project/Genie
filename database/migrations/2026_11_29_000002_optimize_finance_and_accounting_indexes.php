<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Enterprise Composite Indexes untuk optimasi query Finance & Accounting skala besar.
     */
    public function up(): void
    {
        $this->addIndexSafely('journal_entries', ['entry_date'], 'idx_je_entry_date');
        $this->addIndexSafely('journal_entries', ['source_type', 'source_id'], 'idx_je_source');
        $this->addIndexSafely('journal_lines', ['account_id', 'entry_id'], 'idx_jl_acc_entry');
        $this->addIndexSafely('client_invoices', ['status', 'jatuh_tempo'], 'idx_ci_status_due');
        $this->addIndexSafely('vendor_bills', ['status', 'due_date'], 'idx_vb_status_due');
        $this->addIndexSafely('cash_bank_transactions', ['account_id', 'trx_date'], 'idx_cbt_acc_date');
    }

    protected function addIndexSafely(string $table, array $columns, string $indexName): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $col) {
            if (!Schema::hasColumn($table, $col)) {
                return;
            }
        }
        try {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
                $blueprint->index($columns, $indexName);
            });
        } catch (\Throwable $e) {
            // Index sudah ada di database
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $drops = [
            'journal_entries' => ['idx_je_entry_date', 'idx_je_source'],
            'journal_lines' => ['idx_jl_acc_entry'],
            'client_invoices' => ['idx_ci_status_due'],
            'vendor_bills' => ['idx_vb_status_due'],
            'cash_bank_transactions' => ['idx_cbt_acc_date'],
        ];

        foreach ($drops as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $indexName) {
                try {
                    Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                        $blueprint->dropIndex($indexName);
                    });
                } catch (\Throwable $e) {
                    // Ignore if missing
                }
            }
        }
    }
};
