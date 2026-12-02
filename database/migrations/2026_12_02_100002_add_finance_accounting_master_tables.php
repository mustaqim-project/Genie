<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chart_of_accounts')) {
            Schema::table('chart_of_accounts', function (Blueprint $table) {
                if (!Schema::hasColumn('chart_of_accounts', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('parent_id');
                }
                if (!Schema::hasColumn('chart_of_accounts', 'description')) {
                    $table->string('description', 255)->nullable()->after('is_active');
                }
                if (!Schema::hasColumn('chart_of_accounts', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        if (Schema::hasTable('cash_bank_accounts')) {
            Schema::table('cash_bank_accounts', function (Blueprint $table) {
                if (!Schema::hasColumn('cash_bank_accounts', 'coa_account_id')) {
                    $table->foreignUuid('coa_account_id')->nullable()->after('currency_id')->constrained('chart_of_accounts')->nullOnDelete();
                }
                if (!Schema::hasColumn('cash_bank_accounts', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('coa_account_id');
                }
                if (!Schema::hasColumn('cash_bank_accounts', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        if (!Schema::hasTable('master_cost_items')) {
            Schema::create('master_cost_items', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('code', 40)->unique();
                $table->string('name', 180);
                $table->string('category', 50)->default('JASA_PPJK');
                $table->foreignUuid('account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
                $table->string('default_unit', 30)->default('SHIPMENT');
                $table->decimal('default_price_idr', 18, 2)->default(0);
                $table->boolean('is_taxable_ppn')->default(true);
                $table->boolean('is_reimbursable')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('description')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        foreach (['company_deeds', 'shareholders', 'annual_budgets'] as $tbl) {
            if (Schema::hasTable($tbl) && !Schema::hasColumn($tbl, 'deleted_at')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->softDeletes();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('master_cost_items');
    }
};
