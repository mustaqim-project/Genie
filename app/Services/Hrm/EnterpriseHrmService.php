<?php

namespace App\Services\Hrm;

use App\Models\AttendanceLog;
use App\Models\BiometricConsent;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EnterpriseHrmService
{
    /**
     * Analitik SDM Skala Enterprise: distribusi tim, mode kerja (kantor vs lapangan), kepatuhan biometrik UU PDP, kontrak.
     */
    public function getWorkforceAnalytics(): array
    {
        $totalActive = Employee::active()->count();

        $byTeam = Employee::active()
            ->select('team', DB::raw('COUNT(*) as total'))
            ->groupBy('team')
            ->orderByDesc('total')
            ->get();

        $byWorkMode = Employee::active()
            ->select('work_mode', DB::raw('COUNT(*) as total'))
            ->groupBy('work_mode')
            ->pluck('total', 'work_mode')
            ->toArray();

        $consentedCount = BiometricConsent::whereNull('revoked_at')
            ->where(function ($q) {
                $q->whereNull('retention_until')->orWhere('retention_until', '>=', now()->toDateString());
            })
            ->distinct('employee_id')
            ->count('employee_id');

        $consentCompliancePct = $totalActive > 0 ? min(100, round(($consentedCount / $totalActive) * 100, 1)) : 100.0;
        $expiringContractsCount = EmploymentContract::expiringSoon(30)->count();

        return [
            'total_active' => $totalActive,
            'by_team' => $byTeam,
            'by_work_mode' => [
                'OFFICE' => (int) ($byWorkMode['OFFICE'] ?? 0),
                'FIELD' => (int) ($byWorkMode['FIELD'] ?? 0),
                'HYBRID' => (int) ($byWorkMode['HYBRID'] ?? 0),
            ],
            'consented_count' => $consentedCount,
            'consent_compliance_pct' => $consentCompliancePct,
            'expiring_contracts_count' => $expiringContractsCount,
        ];
    }

    /**
     * Rekapitulasi Kehadiran, Lapangan, Lembur & Cuti Bulanan per Pegawai (Batch Query tanpa N+1).
     */
    public function getMonthlyAttendanceRecap(int $year, int $month): Collection
    {
        $cutOff = app(HrmPolicyCalculator::class)->getCutOffDateRange($year, $month);
        $start = $cutOff['start'];
        $end = $cutOff['end'];

        $employees = Employee::active()
            ->select(['id', 'nik', 'full_name', 'team', 'work_mode', 'position'])
            ->orderBy('full_name')
            ->get();

        $clockIns = AttendanceLog::where('kind', 'CLOCK_IN')
            ->whereBetween('at', [$start, $end])
            ->get(['employee_id', 'at', 'valid', 'attendance_mode', 'work_location_mode', 'late_minutes', 'late_fine_idr', 'saturday_incentive_idr']);

        $clockInsByEmp = $clockIns->groupBy('employee_id');

        $overtimeByEmp = OvertimeRequest::where('status', 'APPROVED')
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->select('employee_id', DB::raw('COALESCE(SUM(hours), 0) as total_hours'))
            ->groupBy('employee_id')
            ->pluck('total_hours', 'employee_id');

        $leavesByEmp = LeaveRequest::where('status', 'APPROVED')
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('from_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhereBetween('to_date', [$start->toDateString(), $end->toDateString()]);
            })
            ->get(['employee_id', 'from_date', 'to_date'])
            ->groupBy('employee_id');

        return $employees->map(function (Employee $emp) use ($clockInsByEmp, $overtimeByEmp, $leavesByEmp) {
            $logs = $clockInsByEmp->get($emp->id, collect());
            $presentDays = $logs->groupBy(fn ($l) => $l->at->toDateString())->count();
            $validDays = $logs->where('valid', true)->groupBy(fn ($l) => $l->at->toDateString())->count();
            $fieldDays = $logs->whereIn('attendance_mode', ['FIELD', 'CLIENT_SITE'])
                ->groupBy(fn ($l) => $l->at->toDateString())
                ->count();

            $leaveDays = 0;
            foreach ($leavesByEmp->get($emp->id, collect()) as $lv) {
                if ($lv->from_date && $lv->to_date) {
                    $leaveDays += Carbon::parse($lv->from_date)->diffInDays(Carbon::parse($lv->to_date)) + 1;
                }
            }

            return [
                'employee_id' => $emp->id,
                'nik' => $emp->nik,
                'full_name' => $emp->full_name,
                'team' => $emp->team ?? '-',
                'work_mode' => $emp->work_mode ?? 'OFFICE',
                'present_days' => $presentDays,
                'valid_days' => $validDays,
                'invalid_days' => max(0, $presentDays - $validDays),
                'field_days' => $fieldDays,
                'overtime_hours' => round((float) ($overtimeByEmp->get($emp->id) ?? 0), 1),
                'leave_days' => $leaveDays,
            ];
        });
    }
}
