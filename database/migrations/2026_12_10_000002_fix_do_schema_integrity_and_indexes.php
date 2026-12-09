<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipments')) {
            Schema::table('shipments', function (Blueprint $table) {
                if (!Schema::hasColumn('shipments', 'do_requested_at')) {
                    $table->timestamp('do_requested_at')->nullable()->after('status_do');
                }
            });

            foreach ([
                ['status_do', 'idx_shipments_status_do'],
                ['do_expired_at', 'idx_shipments_do_expired_at'],
            ] as [$col, $indexName]) {
                if (Schema::hasColumn('shipments', $col)) {
                    try {
                        Schema::table('shipments', function (Blueprint $table) use ($col, $indexName) {
                            $table->index($col, $indexName);
                        });
                    } catch (\Throwable) {
                    }
                }
            }
        }

        if (Schema::hasTable('do_documents') && Schema::hasColumn('do_documents', 'do_extension_id')) {
            try {
                Schema::table('do_documents', function (Blueprint $table) {
                    $table->index('do_extension_id', 'idx_do_documents_extension_id');
                });
            } catch (\Throwable) {
            }
        }

        if (Schema::hasTable('do_payment_requests') && Schema::hasColumn('do_payment_requests', 'do_extension_id')) {
            try {
                Schema::table('do_payment_requests', function (Blueprint $table) {
                    $table->index('do_extension_id', 'idx_do_payment_requests_extension_id');
                });
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('do_payment_requests')) {
            try {
                Schema::table('do_payment_requests', function (Blueprint $table) {
                    $table->dropIndex('idx_do_payment_requests_extension_id');
                });
            } catch (\Throwable) {
            }
        }

        if (Schema::hasTable('do_documents')) {
            try {
                Schema::table('do_documents', function (Blueprint $table) {
                    $table->dropIndex('idx_do_documents_extension_id');
                });
            } catch (\Throwable) {
            }
        }

        if (Schema::hasTable('shipments')) {
            foreach (['idx_shipments_status_do', 'idx_shipments_do_expired_at'] as $indexName) {
                try {
                    Schema::table('shipments', function (Blueprint $table) use ($indexName) {
                        $table->dropIndex($indexName);
                    });
                } catch (\Throwable) {
                }
            }

            if (Schema::hasColumn('shipments', 'do_requested_at')) {
                Schema::table('shipments', function (Blueprint $table) {
                    $table->dropColumn('do_requested_at');
                });
            }
        }
    }
};
