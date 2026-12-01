<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assets') && !Schema::hasColumn('assets', 'depreciation_method')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->string('depreciation_method', 30)->default('STRAIGHT_LINE')->after('useful_life_years');
            });
        }

        if (!Schema::hasTable('asset_depreciation_logs')) {
            Schema::create('asset_depreciation_logs', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('asset_id')->index();
                $table->string('period_ym', 7)->index();
                $table->string('method', 30)->default('STRAIGHT_LINE');
                $table->decimal('depreciation_amount_idr', 18, 2)->default(0);
                $table->decimal('accumulated_depreciation_idr', 18, 2)->default(0);
                $table->decimal('book_value_after_idr', 18, 2)->default(0);
                $table->uuid('journal_entry_id')->nullable();
                $table->uuid('created_by_user_id')->nullable();
                $table->timestamps();

                $table->unique(['asset_id', 'period_ym']);
            });
        }

        if (!Schema::hasTable('company_deeds')) {
            Schema::create('company_deeds', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('deed_number', 80);
                $table->string('deed_title', 180);
                $table->date('deed_date');
                $table->string('notary_name', 160);
                $table->string('notary_city', 120)->nullable();
                $table->string('sk_kemenkumham_no', 120)->nullable();
                $table->decimal('authorized_capital_idr', 20, 2)->default(0);
                $table->decimal('paid_up_capital_idr', 20, 2)->default(0);
                $table->text('summary')->nullable();
                $table->string('document_path', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('shareholders')) {
            Schema::create('shareholders', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('deed_id')->nullable()->index();
                $table->string('shareholder_name', 160);
                $table->string('identity_no', 80)->nullable();
                $table->string('role_title', 100)->nullable();
                $table->unsignedInteger('share_count')->default(0);
                $table->decimal('nominal_per_share_idr', 18, 2)->default(0);
                $table->decimal('ownership_pct', 6, 2)->default(0);
                $table->decimal('total_capital_idr', 20, 2)->default(0);
                $table->date('effective_date');
                $table->boolean('is_active')->default(true)->index();
                $table->string('notes', 500)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('annual_budgets')) {
            Schema::create('annual_budgets', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedSmallInteger('budget_year')->index();
                $table->string('division', 80);
                $table->string('cost_center_name', 160);
                $table->decimal('planned_amount_idr', 18, 2)->default(0);
                $table->decimal('realized_amount_idr', 18, 2)->default(0);
                $table->string('status', 30)->default('ACTIVE');
                $table->string('notes', 500)->nullable();
                $table->uuid('created_by_user_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_budgets');
        Schema::dropIfExists('shareholders');
        Schema::dropIfExists('company_deeds');
        Schema::dropIfExists('asset_depreciation_logs');

        if (Schema::hasTable('assets') && Schema::hasColumn('assets', 'depreciation_method')) {
            Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('depreciation_method'));
        }
    }
};
