<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('holidays')) {
            Schema::create('holidays', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->date('date')->unique();
                $table->string('name', 180);
                $table->string('kind', 40)->default('NATIONAL'); // NATIONAL, CUTI_BERSAMA, PORT_HOLIDAY, COMPANY
                $table->boolean('is_port_holiday')->default(false);
                $table->boolean('is_active')->default(true);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (Schema::hasTable('crm_templates')) {
            Schema::table('crm_templates', function (Blueprint $table) {
                if (!Schema::hasColumn('crm_templates', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('meta_status');
                }
                if (!Schema::hasColumn('crm_templates', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        foreach (['email_automation_rules', 'import_sources', 'leave_balances', 'employment_contracts'] as $tbl) {
            if (Schema::hasTable($tbl) && !Schema::hasColumn($tbl, 'deleted_at')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->softDeletes();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
