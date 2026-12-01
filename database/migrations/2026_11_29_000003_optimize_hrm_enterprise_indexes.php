<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Enterprise Composite Indexes untuk optimasi query HRM, Absensi & Payroll skala besar.
     */
    public function up(): void
    {
        $this->addIndexSafely('attendance_logs', ['employee_id', 'kind', 'at'], 'idx_att_emp_kind_at');
        $this->addIndexSafely('attendance_logs', ['at'], 'idx_att_at');
        $this->addIndexSafely('leave_requests', ['employee_id', 'status'], 'idx_leave_emp_status');
        $this->addIndexSafely('overtime_requests', ['employee_id', 'status'], 'idx_ot_emp_status');
        $this->addIndexSafely('employee_schedules', ['employee_id', 'work_date'], 'idx_sched_emp_date');
        $this->addIndexSafely('payslips', ['run_id', 'employee_id'], 'idx_payslip_run_emp');
        $this->addIndexSafely('cash_advances', ['employee_id', 'status'], 'idx_ca_emp_status');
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
        $drops = [
            'attendance_logs' => ['idx_att_emp_kind_at', 'idx_att_at'],
            'leave_requests' => ['idx_leave_emp_status'],
            'overtime_requests' => ['idx_ot_emp_status'],
            'employee_schedules' => ['idx_sched_emp_date'],
            'payslips' => ['idx_payslip_run_emp'],
            'cash_advances' => ['idx_ca_emp_status'],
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
