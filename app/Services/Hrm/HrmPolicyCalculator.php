<?php

namespace App\Services\Hrm;

use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\SystemSetting;
use Carbon\Carbon;

class HrmPolicyCalculator
{
    public function isHolidayOrSunday(Carbon $date): bool
    {
        return $date->isSunday() || Holiday::isHoliday($date);
    }
    /**
     * Hitung keterlambatan (dispensasi + kelipatan 10 menit) & insentif Sabtu (WFO only).
     * Hari kerja: Senin–Sabtu (Sabtu sampai pukul hrm_saturday_end_time, misal 12:00).
     *
     * @return array{work_location_mode: string, late_minutes: int, late_fine_idr: float, is_saturday_incentive: bool, saturday_incentive_idr: float}
     */
    public function evaluateClockInRules(
        Employee $employee,
        Carbon $clockInAt,
        string $workLocationMode = 'WFO',
        ?string $shiftStartTime = null
    ): array {
        $graceMinutes = (int) SystemSetting::get('hrm_grace_period_minutes', 15);
        $finePer10Min = (int) SystemSetting::get('hrm_late_fine_per_10m_idr', 5000);
        $saturdayIncentiveRate = (int) SystemSetting::get('hrm_saturday_incentive_idr', 50000);

        $mode = strtoupper(trim($workLocationMode)) === 'WFH' ? 'WFH' : 'WFO';

        if (!$shiftStartTime) {
            $sched = EmployeeSchedule::with('shift')
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $clockInAt->toDateString())
                ->first();
            $shiftStartTime = $sched?->shift?->start_time ?: '08:00';
        }

        $shiftStart = Carbon::parse($clockInAt->toDateString() . ' ' . $shiftStartTime, $clockInAt->timezone);
        $diffMinutes = $clockInAt->gt($shiftStart)
            ? (int) $shiftStart->diffInMinutes($clockInAt)
            : 0;

        $lateMinutes = 0;
        $lateFine = 0.0;
        if ($diffMinutes > $graceMinutes) {
            $excessMinutes = $diffMinutes - $graceMinutes;
            $lateMinutes = $excessMinutes;
            $steps = (int) ceil($excessMinutes / 10);
            $lateFine = (float) ($steps * $finePer10Min);
        }

        // Sabtu: setiap karyawan WFO (masuk kantor) menerima insentif Rp50.000; WFH tidak menerima insentif kantor.
        $isSaturdayWfo = $clockInAt->isSaturday() && $mode === 'WFO';
        $saturdayIncentive = $isSaturdayWfo ? (float) $saturdayIncentiveRate : 0.0;

        return [
            'work_location_mode' => $mode,
            'late_minutes' => $lateMinutes,
            'late_fine_idr' => $lateFine,
            'is_saturday_incentive' => $isSaturdayWfo,
            'saturday_incentive_idr' => $saturdayIncentive,
        ];
    }

    /**
     * Hitung rentang cut-off absensi bulanan (default tanggal 25: bulan lalu tgl 26 s/d bulan berjalan tgl 25).
     *
     * @return array{start: Carbon, end: Carbon, cutoff_day: int}
     */
    public function getCutOffDateRange(int $year, int $month): array
    {
        $cutoffDay = max(1, min(28, (int) SystemSetting::get('hrm_cutoff_day', 25)));
        $end = Carbon::create($year, $month, $cutoffDay)->endOfDay();
        $start = Carbon::create($year, $month, $cutoffDay)->subMonthNoOverflow()->addDay()->startOfDay();

        return [
            'start' => $start,
            'end' => $end,
            'cutoff_day' => $cutoffDay,
        ];
    }

    /**
     * Hitung upah lembur otomatis: Rp10.000/jam + uang makan Rp15.000 jika > 2 jam.
     *
     * @return array{incentive_idr: float, meal_idr: float, total_idr: float}
     */
    public function calculateOvertimePay(float $hours): array
    {
        $hourly = (int) SystemSetting::get('hrm_overtime_hourly_idr', 10000);
        $mealAllowance = (int) SystemSetting::get('hrm_overtime_meal_idr', 15000);

        $incentive = round(max(0.0, $hours) * $hourly, 2);
        $meal = $hours > 2.0 ? (float) $mealAllowance : 0.0;

        return [
            'incentive_idr' => $incentive,
            'meal_idr' => $meal,
            'total_idr' => $incentive + $meal,
        ];
    }
}
