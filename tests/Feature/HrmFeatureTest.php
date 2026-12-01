<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AttendanceLog;
use App\Models\BiometricConsent;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Shipment;
use App\Models\ShipmentPic;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrmFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $hrUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@agungtrans.co.id')->first();
        $this->hrUser = User::where('email', 'hr@agungtrans.co.id')->first();
    }

    public function test_hrm_dashboard_renders_successfully(): void
    {
        $response = $this->actingAs($this->admin)->get(route('hrm.index'));
        $response->assertStatus(200);
        $response->assertViewHas(['employees', 'metrics', 'workLocations', 'payrollRuns', 'assets']);
    }

    public function test_store_employee_creates_contract_and_leave_balance(): void
    {
        $payload = [
            'nik' => 'PATS-TEST-9999',
            'full_name' => 'Kusuma Wardani',
            'email' => 'kusuma.test@agungtrans.co.id',
            'position' => 'Staff Operasional Pabean',
            'team' => 'DOCUMENT',
            'start_date' => '2026-10-01',
            'base_salary' => 8500000,
            'contract_kind' => 'PKWT',
            'contract_end_date' => '2027-09-30',
        ];

        $response = $this->actingAs($this->admin)->post(route('hrm.employees.store'), $payload);
        $response->assertRedirect(route('hrm.index', ['tab' => 'employees']));

        $this->assertDatabaseHas('employees', ['nik' => 'PATS-TEST-9999', 'full_name' => 'Kusuma Wardani']);
        $employee = Employee::where('nik', 'PATS-TEST-9999')->first();

        $this->assertNotNull($employee->user);
        $this->assertEquals('kusuma.test@agungtrans.co.id', $employee->user->email);
        $this->assertDatabaseHas('employment_contracts', ['employee_id' => $employee->id, 'kind' => 'PKWT']);
        $this->assertDatabaseHas('leave_balances', ['employee_id' => $employee->id, 'balance' => 12.0]);
    }

    public function test_clock_attendance_requires_uu_pdp_consent(): void
    {
        $employee = Employee::first();
        BiometricConsent::where('employee_id', $employee->id)->delete();

        $clockPayload = [
            'employee_id' => $employee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_match' => 0.98,
        ];

        $response = $this->actingAs($this->admin)->post(route('hrm.attendance.clock'), $clockPayload);
        $response->assertSessionHas('error');

        $this->actingAs($this->admin)->post(route('hrm.attendance.consent'), [
            'employee_id' => $employee->id,
            'agree' => '1',
        ]);

        $this->assertTrue($employee->fresh()->hasValidBiometricConsent());

        $response2 = $this->actingAs($this->admin)->post(route('hrm.attendance.clock'), $clockPayload);
        $response2->assertRedirect(route('hrm.index', ['tab' => 'attendance']));
        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id,
            'kind' => 'CLOCK_IN',
            'valid' => true,
        ]);
    }

    public function test_leave_approval_triggers_forwarder_backup_pic_reassignment(): void
    {
        $docEmployee = Employee::where('team', 'DOCUMENT')->first();
        $this->assertNotNull($docEmployee->user_id);

        $backupUser = User::where('email', 'do.staff@agungtrans.co.id')->first();
        $shipment = Shipment::first();

        $pic = ShipmentPic::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'P01',
            'user_id' => $docEmployee->user_id,
            'backup_id' => $backupUser->id,
        ]);

        $leaveRequest = LeaveRequest::create([
            'employee_id' => $docEmployee->id,
            'kind' => 'TAHUNAN',
            'from_date' => '2026-10-25',
            'to_date' => '2026-10-26',
            'status' => 'PENDING',
        ]);

        $initialBalance = LeaveBalance::where('employee_id', $docEmployee->id)->first()->balance;

        $response = $this->actingAs($this->admin)->post(route('hrm.leaves.approve', $leaveRequest->id));
        $response->assertRedirect(route('hrm.index', ['tab' => 'leaves']));

        $newBalance = LeaveBalance::where('employee_id', $docEmployee->id)->first()->balance;
        $this->assertEquals($initialBalance - 2, $newBalance);

        $this->assertEquals($backupUser->id, $pic->fresh()->user_id);
    }

    public function test_payroll_run_generation_and_disbursement(): void
    {
        $period = '2026-11';
        $response = $this->actingAs($this->admin)->post(route('hrm.payroll.generate'), ['period' => $period]);
        $response->assertRedirect(route('hrm.index', ['tab' => 'payroll']));

        $this->assertDatabaseHas('payroll_runs', ['period' => $period, 'status' => 'DRAFT']);
        $payrollRun = PayrollRun::where('period', $period)->first();

        $this->assertGreaterThan(0, $payrollRun->payslips()->count());
        $this->assertGreaterThan(0, $payrollRun->total_gross);
        $this->assertGreaterThan(0, $payrollRun->total_net);

        $this->actingAs($this->admin)->post(route('hrm.payroll.approve', $payrollRun->id));
        $this->assertEquals('APPROVED', $payrollRun->fresh()->status);

        $this->actingAs($this->admin)->post(route('hrm.payroll.disburse', $payrollRun->id));
        $this->assertEquals('DISBURSED', $payrollRun->fresh()->status);
    }

    public function test_asset_creation_assignment_and_return(): void
    {
        $assetData = [
            'code' => 'AST-NEW-099',
            'name' => 'MacBook Pro M3 Max (IT Lead)',
            'purchase_value' => 38000000,
        ];

        $this->actingAs($this->admin)->post(route('hrm.assets.store'), $assetData);
        $this->assertDatabaseHas('assets', ['code' => 'AST-NEW-099', 'status' => 'AVAILABLE']);

        $asset = Asset::where('code', 'AST-NEW-099')->first();
        $employee = Employee::first();

        $this->actingAs($this->admin)->post(route('hrm.assets.assign', $asset->id), [
            'employee_id' => $employee->id,
            'assigned_at' => now()->toDateString(),
        ]);

        $this->assertEquals('ASSIGNED', $asset->fresh()->status);
        $assignment = AssetAssignment::where('asset_id', $asset->id)->first();
        $this->assertNotNull($assignment);

        $this->actingAs($this->admin)->post(route('hrm.assets.return', $assignment->id));
        $this->assertEquals('AVAILABLE', $asset->fresh()->status);
        $this->assertNotNull($assignment->fresh()->returned_at);
    }

    public function test_payroll_wizard_store_and_show_renders_with_approver_relation(): void
    {
        $employees = Employee::active()->get();
        $this->assertGreaterThan(0, $employees->count());

        $empPayload = [];
        foreach ($employees as $emp) {
            $empPayload[$emp->id] = [
                'base_salary' => (float) $emp->base_salary,
                'allowance_meal' => 1200000,
                'allowance_transport' => 800000,
                'allowance_customs' => 0,
                'overtime_pay' => 0,
                'deduct_kasbon' => 0,
            ];
        }

        $response = $this->actingAs($this->admin)->post(route('hrm.payrolls.store'), [
            'month' => 12,
            'year' => 2026,
            'include_thr' => 0,
            'employees' => $empPayload,
        ]);

        $payrollRun = PayrollRun::where('period', '2026-12')->firstOrFail();
        $response->assertRedirect(route('hrm.payrolls.show', $payrollRun->id));

        $showResponse = $this->actingAs($this->admin)->get(route('hrm.payrolls.show', $payrollRun->id));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('Batch Penggajian 2026-12');
        $this->assertTrue($payrollRun->fresh()->approver()->getModel() instanceof User);
    }

    public function test_hrm_locations_tab_renders_interactive_maps_and_supports_create_and_edit(): void
    {
        $page = $this->actingAs($this->admin)->get(route('hrm.index', ['tab' => 'locations']));
        $page->assertStatus(200);
        $page->assertSee('locationsOverviewMap', false);
        $page->assertSee('locationPickerMap', false);
        $page->assertSee('Gunakan GPS Saya', false);

        $createRes = $this->actingAs($this->admin)->post(route('hrm.locations.store'), [
            'name' => 'Depo Kontainer Cilincing',
            'address' => 'Jl. Cakung Cilincing Raya No. 88',
            'lat' => -6.121234,
            'lng' => 106.941234,
            'radius_m' => 250,
            'is_active' => 1,
        ]);
        $createRes->assertRedirect(route('hrm.index', ['tab' => 'locations']));

        $location = WorkLocation::where('name', 'Depo Kontainer Cilincing')->firstOrFail();
        $this->assertEqualsWithDelta(-6.121234, (float) $location->lat, 0.0001);
        $this->assertTrue((bool) $location->is_active);

        $editRes = $this->actingAs($this->admin)->put(route('hrm.locations.update', $location->id), [
            'name' => 'Depo Kontainer Cilincing Baru',
            'address' => 'Kawasan Berikat Nusantara Marunda',
            'lat' => -6.115555,
            'lng' => 106.955555,
            'radius_m' => 450,
            'is_active' => 0,
        ]);
        $editRes->assertRedirect(route('hrm.index', ['tab' => 'locations']));

        $location->refresh();
        $this->assertSame('Depo Kontainer Cilincing Baru', $location->name);
        $this->assertSame('Kawasan Berikat Nusantara Marunda', $location->address);
        $this->assertEqualsWithDelta(-6.115555, (float) $location->lat, 0.0001);
        $this->assertSame(450, (int) $location->radius_m);
        $this->assertFalse((bool) $location->is_active);
    }

    public function test_edit_employee_and_toggle_attendance_location_policy_office_vs_anywhere(): void
    {
        $page = $this->actingAs($this->admin)->get(route('hrm.index', ['tab' => 'employees']));
        $page->assertStatus(200);
        $page->assertSee('showEditEmployeeModal', false);
        $page->assertSee('Set Semua: Bebas Lokasi', false);
        $page->assertSee('Set Semua: Lokasi Kantor', false);

        $emp = Employee::where('team', 'DOCUMENT')->firstOrFail();

        // 1. Edit data pegawai + ubah kebijakan lokasi absen ke ANYWHERE (Bebas Lokasi)
        $updateRes = $this->actingAs($this->admin)->put(route('hrm.employees.update', $emp->id), [
            'nik' => $emp->nik,
            'full_name' => 'Dewi Anggraini Updated',
            'email' => $emp->user?->email,
            'phone' => '081288899900',
            'team' => 'DOCUMENT',
            'position' => 'Senior Customs Specialist',
            'work_mode' => 'ANYWHERE',
            'base_salary' => 9250000,
            'bank_name' => 'MANDIRI',
            'bank_account_number' => '137000123456',
            'tax_ptkp_status' => 'K/1',
            'status' => 'ACTIVE',
        ]);
        $updateRes->assertRedirect(route('hrm.index', ['tab' => 'employees']));

        $emp->refresh();
        $this->assertSame('Dewi Anggraini Updated', $emp->full_name);
        $this->assertSame('ANYWHERE', $emp->work_mode);
        $this->assertTrue($emp->isFieldWorker());
        $this->assertSame('Bebas Lokasi (Dimana Saja)', $emp->attendance_location_label);
        $this->assertEquals(9250000.0, (float) $emp->base_salary);

        // 2. Uji Clock-In di portal karyawan jauh dari kantor -> valid = true saat mode ANYWHERE
        WorkLocation::create([
            'name' => 'Kantor Pusat ATS',
            'lat' => -6.2297,
            'lng' => 106.8294,
            'radius_m' => 150,
            'is_active' => true,
        ]);
        BiometricConsent::updateOrCreate(
            ['employee_id' => $emp->id],
            ['consent_at' => now(), 'revoked_at' => null, 'retention_until' => now()->addYear()->toDateString()]
        );

        $this->actingAs($emp->user)->post(route('hrm.portal.clock-in'), [
            'lat' => -7.2575, // Surabaya (jauh di luar kantor Jakarta)
            'lng' => 112.7521,
        ])->assertRedirect(route('hrm.portal', ['tab' => 'attendance']));

        $anywhereLog = AttendanceLog::where('employee_id', $emp->id)->latest('at')->firstOrFail();
        $this->assertTrue((bool) $anywhereLog->valid);
        $this->assertFalse((bool) $anywhereLog->is_geofenced);

        // 3. Toggle cepat ke OFFICE (Lokasi Kantor) -> isFieldWorker menjadi false
        $this->actingAs($this->admin)->post(route('hrm.employees.attendance-mode', $emp->id), [
            'work_mode' => 'OFFICE',
        ])->assertRedirect(route('hrm.index', ['tab' => 'employees']));

        $emp->refresh();
        $this->assertSame('OFFICE', $emp->work_mode);
        $this->assertFalse($emp->isFieldWorker());
        $this->assertSame('Lokasi Kantor (Geofence)', $emp->attendance_location_label);

        // 4. Bulk update ke ANYWHERE mengubah seluruh pegawai aktif
        $this->actingAs($this->admin)->post(route('hrm.employees.bulk-attendance-mode'), [
            'work_mode' => 'ANYWHERE',
        ])->assertRedirect(route('hrm.index', ['tab' => 'employees']));

        $this->assertSame('ANYWHERE', $emp->fresh()->work_mode);
    }
}
