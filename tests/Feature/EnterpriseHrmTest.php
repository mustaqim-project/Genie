<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\User;
use App\Services\Hrm\EnterpriseHrmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnterpriseHrmTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_hrm_dashboard_includes_workforce_analytics_and_monthly_recap(): void
    {
        $response = $this->actingAs($this->admin)->get(route('hrm.index'));

        $response->assertStatus(200);
        $response->assertViewHas(['workforceAnalytics', 'monthlyRecap', 'recapYear', 'recapMonth']);
        $response->assertSee('Analitik &amp; Rekap Bulanan', false);
    }

    public function test_store_employee_auto_assigns_field_work_mode_for_sales_team(): void
    {
        $this->actingAs($this->admin)->post(route('hrm.employees.store'), [
            'nik' => 'EMP-ENT-SLS-01',
            'full_name' => 'Raka Pratama',
            'position' => 'Sales Executive',
            'team' => 'SALES',
            'start_date' => now()->toDateString(),
            'base_salary' => 8500000,
            'contract_kind' => 'PKWT',
        ])->assertRedirect(route('hrm.index', ['tab' => 'employees']));

        $this->assertDatabaseHas('employees', [
            'nik' => 'EMP-ENT-SLS-01',
            'team' => 'SALES',
            'work_mode' => 'FIELD',
        ]);
    }

    public function test_enterprise_batch_payroll_generation_and_monthly_recap_export(): void
    {
        $emp = Employee::create([
            'nik' => 'EMP-ENT-PAY-01',
            'full_name' => 'Dewi Lestari',
            'position' => 'Account Executive',
            'team' => 'FIELD',
            'work_mode' => 'FIELD',
            'status' => 'ACTIVE',
            'base_salary' => 10000000,
        ]);

        $monthStart = now()->startOfMonth();

        AttendanceLog::create([
            'employee_id' => $emp->id,
            'kind' => 'CLOCK_IN',
            'at' => $monthStart->copy()->setTime(9, 0),
            'lat' => -6.2000,
            'lng' => 106.8167,
            'valid' => true,
            'is_geofenced' => false,
            'attendance_mode' => 'FIELD',
        ]);

        OvertimeRequest::create([
            'employee_id' => $emp->id,
            'work_date' => $monthStart->toDateString(),
            'hours' => 3.5,
            'reason' => 'Follow-up klien pelabuhan',
            'status' => 'APPROVED',
        ]);

        LeaveRequest::create([
            'employee_id' => $emp->id,
            'kind' => 'TAHUNAN',
            'from_date' => $monthStart->toDateString(),
            'to_date' => $monthStart->copy()->addDay()->toDateString(),
            'status' => 'APPROVED',
        ]);

        // 1. Monthly recap service
        $recap = app(EnterpriseHrmService::class)->getMonthlyAttendanceRecap(now()->year, now()->month);
        $empRecap = $recap->firstWhere('employee_id', $emp->id);

        $this->assertNotNull($empRecap);
        $this->assertEquals(1, $empRecap['present_days']);
        $this->assertEquals(1, $empRecap['field_days']);
        $this->assertEquals(3.5, $empRecap['overtime_hours']);
        $this->assertEquals(2, $empRecap['leave_days']);

        // 2. Batch payroll generation
        $period = now()->addMonth()->format('Y-m');
        $this->actingAs($this->admin)
            ->post(route('hrm.payroll.generate'), ['period' => $period])
            ->assertRedirect(route('hrm.index', ['tab' => 'payroll']));

        $run = PayrollRun::where('period', $period)->firstOrFail();
        $slip = Payslip::where('run_id', $run->id)->where('employee_id', $emp->id)->firstOrFail();
        $this->assertGreaterThan(0, (float) $slip->net);
        $this->assertGreaterThan(0, PayslipLine::where('payslip_id', $slip->id)->count());

        // 3. Streaming exports
        $this->actingAs($this->admin)->get(route('hrm.employees.export'))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('hrm.attendance.export'))->assertStatus(200);
        $recapExport = $this->actingAs($this->admin)->get(route('hrm.attendance.monthly-recap.export'));
        $recapExport->assertStatus(200);
        $this->assertStringContainsString('text/csv', $recapExport->headers->get('Content-Type'));
    }
}
