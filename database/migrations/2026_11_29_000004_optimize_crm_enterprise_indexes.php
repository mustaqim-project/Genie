<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Enterprise Composite Indexes untuk optimasi modul CRM, Quotations, Sales Orders & Omnichannel.
     */
    public function up(): void
    {
        $this->addIndexSafely('clients', ['is_active', 'surat_kuasa_expired_at'], 'idx_clients_active_sk');
        $this->addIndexSafely('quotations', ['status', 'discount_approval_status'], 'idx_quo_status_disc');
        $this->addIndexSafely('quotations', ['client_id', 'status'], 'idx_quo_client_status');
        $this->addIndexSafely('sales_orders', ['status', 'order_date'], 'idx_so_status_date');
        $this->addIndexSafely('crm_conversations', ['last_message_at'], 'idx_crm_conv_last_msg');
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
            // Index sudah ada
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $drops = [
            'clients' => ['idx_clients_active_sk'],
            'quotations' => ['idx_quo_status_disc', 'idx_quo_client_status'],
            'sales_orders' => ['idx_so_status_date'],
            'crm_conversations' => ['idx_crm_conv_last_msg'],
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
                    // Ignore
                }
            }
        }
    }
};
