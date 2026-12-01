<?php

namespace Tests\Feature\E2E\Tier1;

use App\Models\AttendanceLog;
use App\Models\BiometricConsent;
use App\Models\CashAdvance;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\ShipmentPic;
use App\Models\WorkLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\E2E\E2ETestCase;

class R1HrmSecurityTest extends E2ETestCase
{
    public function test_t1_r1_6_01_employee_signs_biometric_consent_and_registers_face_to_private_path(): void
    {
        $this->seedRolesAndPermissions();
        $docUser = $this->actingAsRole('R-DOC');
        $employee = $this->createEmployeeForUser($docUser);

        $selfieDataUri = 'data:image/png;base64,' . base64_encode($this->makeFakePngBytes());
        $descriptor = array_fill(0, 128, 0.25);

        $response = $this->post(route('hrm.portal.face-register'), [
            'consent_agreed' => '1',
            'face_photo' => $selfieDataUri,
            'face_descriptor' => json_encode($descriptor),
        ]);

        $response->assertRedirect(route('hrm.portal', ['tab' => 'profile']))
            ->assertSessionHas('success');

        $employee->refresh();

        $this->assertNotNull($employee->photo_url);
        $this->assertStringStartsWith('biometrics/', $employee->photo_url);
        $this->assertStringNotContainsString('private/biometrics/', $employee->photo_url);
        Storage::disk('private')->assertExists($employee->photo_url);
        Storage::disk('public')->assertMissing($employee->photo_url);

        $rawFaceData = DB::table('employees')->where('id', $employee->id)->value('face_data');
        $this->assertNotEmpty($rawFaceData);
        $this->assertNotEquals(json_encode($descriptor), $rawFaceData);

        $consent = BiometricConsent::where('employee_id', $employee->id)->first();
        $this->assertNotNull($consent);
        $this->assertNotNull($consent->consent_at);
        $this->assertNull($consent->revoked_at);

        // Owner can stream their own biometric photo via private media route
        $this->get(route('private.biometric', $employee->id))->assertStatus(200);

        // R-HR can also stream employee biometric photo
        $this->actingAsRole('R-HR');
        $this->get(route('private.biometric', $employee->id))->assertStatus(200);
    }

    public function test_t1_r1_6_02_employee_clocks_in_within_geofence_with_active_consent_and_selfie(): void
    {
        $this->seedRolesAndPermissions();
        $docUser = $this->actingAsRole('R-DOC');
        $employee = $this->createEmployeeForUser($docUser);

        $descriptor = array_fill(0, 128, 0.4);
        $employee->update(['face_data' => json_encode($descriptor)]);

        BiometricConsent::create([
            'employee_id' => $employee->id,
            'consent_at' => now()->subDay(),
            'revoked_at' => null,
            'retention_until' => now()->addYears(2)->toDateString(),
        ]);

        $location = WorkLocation::create([
            'name' => 'Kantor Pusat E2E',
            'lat' => -6.2297,
            'lng' => 106.8294,
            'radius_m' => 200,
            'valid_from' => now()->subDay()->toDateString(),
            'is_active' => true,
        ]);

        $selfieDataUri = 'data:image/png;base64,' . base64_encode($this->makeFakePngBytes());

        $response = $this->post(route('hrm.portal.clock-in'), [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'location_id' => $location->id,
            'face_photo' => $selfieDataUri,
            'face_descriptor' => json_encode($descriptor),
        ]);

        $response->assertRedirect(route('hrm.portal', ['tab' => 'attendance']))
            ->assertSessionHas('success');

        $log = AttendanceLog::where('employee_id', $employee->id)
            ->where('kind', 'CLOCK_IN')
            ->latest('created_at')
            ->firstOrFail();

        $this->assertTrue((bool) $log->is_geofenced);
        $this->assertTrue((bool) $log->valid);
        $this->assertGreaterThanOrEqual(0.75, (float) $log->face_match);
        $this->assertNotEmpty($log->photo_url);

        Storage::disk('private')->assertExists('attendances/' . $log->photo_url);
        Storage::disk('public')->assertMissing('attendances/' . $log->photo_url);

        $this->get(route('private.attendance-photo', $log->id))->assertStatus(200);
    }

    public function test_t1_r1_6_03_employee_submits_leave_and_hr_approves_deducting_balance_and_transferring_pic(): void
    {
        $this->seedRolesAndPermissions();
        $docUser = $this->actingAsRole('R-DOC');
        $employee = $this->createEmployeeForUser($docUser); // creates 12.0 TAHUNAN balance

        $backupUser = $this->createUserWithRole('R-DOC');
        $shipment = $this->createRealisticShipment(null, null, ['created_by_user_id' => $docUser->id]);
        $pic = ShipmentPic::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'P04',
            'user_id' => $docUser->id,
            'backup_id' => $backupUser->id,
        ]);

        $fromDate = now()->addDays(5)->toDateString();
        $toDate = now()->addDays(6)->toDateString(); // 2 calendar days

        $this->post(route('hrm.portal.leaves.store'), [
            'kind' => 'TAHUNAN',
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ])->assertRedirect(route('hrm.portal', ['tab' => 'history']));

        $leave = LeaveRequest::where('employee_id', $employee->id)->latest('created_at')->firstOrFail();
        $this->assertSame('PENDING', $leave->status);

        $hrUser = $this->actingAsRole('R-HR');
        $this->post(route('hrm.leaves.approve', $leave->id))
            ->assertRedirect(route('hrm.index', ['tab' => 'leaves']))
            ->assertSessionHas('success');

        $leave->refresh();
        $this->assertSame('APPROVED', $leave->status);
        $this->assertSame($hrUser->id, $leave->approver_id);

        $targetYear = (int) now()->addDays(5)->year;
        $balance = LeaveBalance::where('employee_id', $employee->id)
            ->where('year', $targetYear)
            ->where('kind', 'TAHUNAN')
            ->firstOrFail();
        $this->assertSame(10.0, (float) $balance->balance);

        // BR-06: Active ShipmentPic reassigned to backup officer
        $this->assertSame($backupUser->id, $pic->fresh()->user_id);
    }

    public function test_t1_r1_6_04_employee_submits_cash_advance_pending_approval_and_hr_approves_to_active(): void
    {
        $this->seedRolesAndPermissions();
        $docUser = $this->actingAsRole('R-DOC');
        $employee = $this->createEmployeeForUser($docUser);

        $this->post(route('hrm.portal.cash-advances.store'), [
            'amount' => 1500000,
            'installments' => 3,
        ])->assertRedirect(route('hrm.portal', ['tab' => 'history']))
            ->assertSessionHas('success');

        $loan = CashAdvance::where('employee_id', $employee->id)->latest('created_at')->firstOrFail();
        $this->assertSame('PENDING_APPROVAL', $loan->status);
        $this->assertSame(1500000.0, (float) $loan->amount);
        $this->assertSame(1500000.0, (float) $loan->balance);

        $this->actingAsRole('R-HR');
        $this->post(route('hrm.loans.approve', $loan->id))
            ->assertRedirect(route('hrm.index', ['tab' => 'loans']))
            ->assertSessionHas('success');

        $this->assertSame('ACTIVE', $loan->fresh()->status);
    }

    public function test_t1_r1_6_05_hr_submits_attendance_and_overtime_on_behalf_of_another_employee(): void
    {
        $this->seedRolesAndPermissions();
        $targetUser = $this->createUserWithRole('R-FLD');
        $targetEmployee = $this->createEmployeeForUser($targetUser);

        $this->actingAsRole('R-HR');

        $this->post(route('hrm.attendance.consent'), [
            'employee_id' => $targetEmployee->id,
            'agree' => '1',
        ])->assertRedirect(route('hrm.index', ['tab' => 'attendance']));

        $this->post(route('hrm.attendance.clock'), [
            'employee_id' => $targetEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
        ])->assertRedirect(route('hrm.index', ['tab' => 'attendance']));

        $this->post(route('hrm.overtime.store'), [
            'employee_id' => $targetEmployee->id,
            'work_date' => now()->toDateString(),
            'hours' => 3.5,
        ])->assertRedirect(route('hrm.index', ['tab' => 'overtime']));

        $this->assertDatabaseHas('biometric_consents', ['employee_id' => $targetEmployee->id]);
        $this->assertDatabaseHas('attendance_logs', ['employee_id' => $targetEmployee->id, 'kind' => 'CLOCK_IN']);
        $this->assertDatabaseHas('overtime_requests', [
            'employee_id' => $targetEmployee->id,
            'hours' => 3.5,
            'status' => 'PENDING',
        ]);
    }
}
