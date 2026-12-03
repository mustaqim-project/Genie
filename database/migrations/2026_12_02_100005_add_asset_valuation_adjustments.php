<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assets') && !Schema::hasColumn('assets', 'valuation_adjustment_idr')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->decimal('valuation_adjustment_idr', 18, 2)->default(0)->after('salvage_value');
            });
        }

        if (!Schema::hasTable('asset_valuation_logs')) {
            Schema::create('asset_valuation_logs', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('asset_id')->constrained('assets')->cascadeOnDelete();
                $table->date('valuation_date');
                $table->string('direction', 10); // UP | DOWN
                $table->string('valuation_mode', 20)->default('DELTA'); // DELTA | APPRAISAL
                $table->decimal('book_value_before_idr', 18, 2)->default(0);
                $table->decimal('adjustment_amount_idr', 18, 2)->default(0);
                $table->decimal('book_value_after_idr', 18, 2)->default(0);
                $table->uuid('counter_coa_id')->nullable();
                $table->uuid('journal_entry_id')->nullable();
                $table->string('reason', 255);
                $table->string('appraisal_ref', 120)->nullable();
                $table->text('notes')->nullable();
                $table->uuid('created_by_user_id')->nullable();
                $table->softDeletes();
                $table->timestamps();

                $table->index(['asset_id', 'valuation_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_valuation_logs');

        if (Schema::hasTable('assets') && Schema::hasColumn('assets', 'valuation_adjustment_idr')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->dropColumn('valuation_adjustment_idr');
            });
        }
    }
};
