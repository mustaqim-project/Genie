<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('client_invoices') || !Schema::hasColumn('client_invoices', 'status')) {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE client_invoices MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'UNPAID'");
        } else {
            Schema::table('client_invoices', function (Blueprint $table) {
                $table->string('status', 30)->default('UNPAID')->change();
            });
        }
    }

    public function down(): void
    {
        // Pertahankan VARCHAR(30) agar data berstatus DRAFT/VOID tetap aman saat rollback.
    }
};
