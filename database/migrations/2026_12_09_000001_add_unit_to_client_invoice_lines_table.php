<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('client_invoice_lines') && !Schema::hasColumn('client_invoice_lines', 'unit')) {
            Schema::table('client_invoice_lines', function (Blueprint $table) {
                $table->string('unit', 30)->nullable()->after('qty');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('client_invoice_lines') && Schema::hasColumn('client_invoice_lines', 'unit')) {
            Schema::table('client_invoice_lines', function (Blueprint $table) {
                $table->dropColumn('unit');
            });
        }
    }
};
