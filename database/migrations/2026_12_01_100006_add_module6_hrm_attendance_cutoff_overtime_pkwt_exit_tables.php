<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attendance_logs')) {
            Schema::table('attendance_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('attendance_logs', 'work_location_mode')) {
                    $table->string('work_location_mode', 20)->default('WFO')->after('attendance_mode');
                }
                if (!Schema::hasColumn('attendance_logs', 'late_minutes')) {
                    $table->unsignedInteger('late_minutes')->default(0)->after('work_location_mode');
                }
                if (!Schema::hasColumn('attendance_logs', 'late_fine_idr')) {
                    $table->decimal('late_fine_idr', 14, 2)->default(0)->after('late_minutes');
                }
                if (!Schema::hasColumn('attendance_logs', 'is_saturday_incentive')) {
                    $table->boolean('is_saturday_incentive')->default(false)->after('late_fine_idr');
                }
                if (!Schema::hasColumn('attendance_logs', 'saturday_incentive_idr')) {
                    $table->decimal('saturday_incentive_idr', 14, 2)->default(0)->after('is_saturday_incentive');
                }
            });
        }

        if (Schema::hasTable('overtime_requests')) {
            Schema::table('overtime_requests', function (Blueprint $table) {
                if (!Schema::hasColumn('overtime_requests', 'start_time')) {
                    $table->string('start_time', 10)->nullable()->after('hours');
                }
                if (!Schema::hasColumn('overtime_requests', 'end_time')) {
                    $table->string('end_time', 10)->nullable()->after('start_time');
                }
                if (!Schema::hasColumn('overtime_requests', 'notes')) {
                    $table->string('notes', 500)->nullable()->after('end_time');
                }
                if (!Schema::hasColumn('overtime_requests', 'computed_incentive_idr')) {
                    $table->decimal('computed_incentive_idr', 14, 2)->default(0)->after('notes');
                }
                if (!Schema::hasColumn('overtime_requests', 'computed_meal_idr')) {
                    $table->decimal('computed_meal_idr', 14, 2)->default(0)->after('computed_incentive_idr');
                }
            });
        }

        if (Schema::hasTable('payroll_runs')) {
            Schema::table('payroll_runs', function (Blueprint $table) {
                if (!Schema::hasColumn('payroll_runs', 'requested_to_finance_at')) {
                    $table->timestamp('requested_to_finance_at')->nullable()->after('status');
                }
                if (!Schema::hasColumn('payroll_runs', 'paid_recap_at')) {
                    $table->timestamp('paid_recap_at')->nullable()->after('requested_to_finance_at');
                }
                if (!Schema::hasColumn('payroll_runs', 'disbursed_proof_path')) {
                    $table->string('disbursed_proof_path', 255)->nullable()->after('paid_recap_at');
                }
            });
        }

        if (!Schema::hasTable('exit_clearances')) {
            Schema::create('exit_clearances', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('employee_id')->index();
                $table->date('resignation_date');
                $table->date('last_working_date');
                $table->string('reason', 255);
                $table->json('checklist_json')->nullable();
                $table->string('status', 30)->default('OPEN')->index();
                $table->uuid('cleared_by_user_id')->nullable();
                $table->timestamp('cleared_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exit_clearances');

        if (Schema::hasTable('payroll_runs')) {
            foreach (['requested_to_finance_at', 'paid_recap_at', 'disbursed_proof_path'] as $col) {
                if (Schema::hasColumn('payroll_runs', $col)) {
                    Schema::table('payroll_runs', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }
        if (Schema::hasTable('overtime_requests')) {
            foreach (['start_time', 'end_time', 'notes', 'computed_incentive_idr', 'computed_meal_idr'] as $col) {
                if (Schema::hasColumn('overtime_requests', $col)) {
                    Schema::table('overtime_requests', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }
        if (Schema::hasTable('attendance_logs')) {
            foreach (['work_location_mode', 'late_minutes', 'late_fine_idr', 'is_saturday_incentive', 'saturday_incentive_idr'] as $col) {
                if (Schema::hasColumn('attendance_logs', $col)) {
                    Schema::table('attendance_logs', fn (Blueprint $table) => $table->dropColumn($col));
                }
            }
        }
    }
};
