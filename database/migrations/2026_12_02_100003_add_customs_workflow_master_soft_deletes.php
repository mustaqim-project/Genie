<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['ceisa_references', 'stage_prerequisites', 'shipment_stage_slas'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                    if ($tbl === 'stage_prerequisites' && !Schema::hasColumn($tbl, 'is_active')) {
                        $table->boolean('is_active')->default(true)->after('approver_role');
                    }
                    if (!Schema::hasColumn($tbl, 'deleted_at')) {
                        $table->softDeletes();
                    }
                });
            }
        }
    }

    public function down(): void
    {
        // Non-destructive additive soft-delete columns
    }
};
