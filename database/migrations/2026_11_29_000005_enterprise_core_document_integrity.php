<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Enterprise Core Business: Integritas Dokumen (SHA-256), Anti-Duplikasi & Indeks Performa.
     */
    public function up(): void
    {
        if (Schema::hasTable('shipment_documents') && !Schema::hasColumn('shipment_documents', 'file_hash')) {
            Schema::table('shipment_documents', function (Blueprint $table) {
                $table->string('file_hash', 64)->nullable()->index()->after('file_size_kb');
            });
        }

        $this->addIndexSafely('shipments', ['nomor_bl_awb', 'deleted_at'], 'idx_shp_bl_deleted');
        $this->addIndexSafely('shipments', ['status_tahap', 'type'], 'idx_shp_stage_type');
        $this->addIndexSafely('shipment_items', ['shipment_id', 'kode_hs'], 'idx_shp_items_hs');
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
        if (Schema::hasTable('shipment_documents') && Schema::hasColumn('shipment_documents', 'file_hash')) {
            Schema::table('shipment_documents', function (Blueprint $table) {
                $table->dropColumn('file_hash');
            });
        }

        $drops = [
            'shipments' => ['idx_shp_bl_deleted', 'idx_shp_stage_type'],
            'shipment_items' => ['idx_shp_items_hs'],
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
