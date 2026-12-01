<?php

namespace Tests\Feature\E2E\Tier2;

use App\Models\AttendanceLog;
use App\Models\BiometricConsent;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\E2E\E2ETestCase;

class R1HrmSecurityBoundaryTest extends E2ETestCase
{
    public function test_t2_r1_6_01_non_hr_idor_blocked_on_all_four_hrm_endpoints(): void
    {
        $this->seedRolesAndPermissions();

        $attackerUser = $this->actingAsRole('R-DOC');
        $this->createEmployeeForUser($attackerUser);

        $victimUser = $this->createUserWithRole('R-FLD');
        $victimEmployee = $this->createEmployeeForUser($victimUser);

        $fromDate = now()->addDays(4)->toDateString();
        $toDate = now()->addDays(5)->toDateString();

        $this->post(route('hrm.attendance.clock'), [
            'employee_id' => $victimEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
        ])->assertStatus(403);

        $this->post(route('hrm.attendance.consent'), [
            'employee_id' => $victimEmployee->id,
            'agree' => '1',
        ])->assertStatus(403);

        $this->post(route('hrm.leaves.store'), [
            'employee_id' => $victimEmployee->id,
            'kind' => 'TAHUNAN',
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ])->assertStatus(403);

        $this->post(route('hrm.overtime.store'), [
            'employee_id' => $victimEmployee->id,
            'work_date' => now()->toDateString(),
            'hours' => 2.0,
        ])->assertStatus(403);

        $this->assertSame(0, AttendanceLog::where('employee_id', $victimEmployee->id)->count());
        $this->assertSame(0, BiometricConsent::where('employee_id', $victimEmployee->id)->count());
        $this->assertSame(0, LeaveRequest::where('employee_id', $victimEmployee->id)->count());
        $this->assertSame(0, OvertimeRequest::where('employee_id', $victimEmployee->id)->count());
    }

    public function test_t2_r1_6_02_reject_zero_consent_on_face_register_and_block_clock_in_without_consent(): void
    {
        $this->seedRolesAndPermissions();
        $docUser = $this->actingAsRole('R-DOC');
        $employee = $this->createEmployeeForUser($docUser);

        $selfieDataUri = 'data:image/png;base64,' . base64_encode($this->makeFakePngBytes());

        // 1. consent_agreed='0' rejected with 422 on face-register
        $this->postJson(route('hrm.portal.face-register'), [
            'consent_agreed' => '0',
            'face_photo' => $selfieDataUri,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['consent_agreed']);

        // 2. agree='0' rejected with 422 on hrm.attendance.consent
        $this->postJson(route('hrm.attendance.consent'), [
            'employee_id' => $employee->id,
            'agree' => '0',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['agree']);

        $this->assertSame(0, BiometricConsent::where('employee_id', $employee->id)->count());

        // 3. Clock-in without consent blocked (403 JSON / error flash redirect)
        $this->postJson(route('hrm.portal.clock-in'), [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_photo' => $selfieDataUri,
        ])->assertStatus(403)
            ->assertJsonPath('require_consent', true);

        // 4. Revoked consent also blocks clock-in
        BiometricConsent::create([
            'employee_id' => $employee->id,
            'consent_at' => now()->subDays(10),
            'revoked_at' => now()->subDay(),
            'retention_until' => now()->addYear()->toDateString(),
        ]);

        $this->postJson(route('hrm.portal.clock-in'), [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_photo' => $selfieDataUri,
        ])->assertStatus(403)
            ->assertJsonPath('require_consent', true);

        $this->assertSame(0, AttendanceLog::where('employee_id', $employee->id)->count());
    }

    public function test_t2_r1_6_03_spoofed_face_match_input_is_ignored_when_server_verification_fails(): void
    {
        $this->seedRolesAndPermissions();
        $docUser = $this->actingAsRole('R-DOC');
        $employee = $this->createEmployeeForUser($docUser);

        $enrolledVector = array_fill(0, 128, 0.5);
        $employee->update(['face_data' => json_encode($enrolledVector)]);

        BiometricConsent::create([
            'employee_id' => $employee->id,
            'consent_at' => now()->subDay(),
            'revoked_at' => null,
            'retention_until' => now()->addYear()->toDateString(),
        ]);

        // 1. Spoofed face_match=0.99 without live biometric data -> server records 0.0 and valid=false
        $this->post(route('hrm.attendance.clock'), [
            'employee_id' => $employee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_match' => 0.99,
        ])->assertRedirect();

        $adminClockLog = AttendanceLog::where('employee_id', $employee->id)->latest('created_at')->firstOrFail();
        $this->assertSame(0.0, (float) $adminClockLog->face_match);
        $this->assertFalse((bool) $adminClockLog->valid);

        // 2. Spoofed face_match=0.99 with mismatched 128-D vector -> server recomputes cosine similarity < 0.75 & valid=false
        $mismatchedVector = array_map(fn (int $i) => $i % 2 === 0 ? 1.0 : -1.0, range(0, 127));
        $this->postJson(route('hrm.portal.clock-in'), [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_match' => 0.99,
            'face_descriptor' => json_encode($mismatchedVector),
        ])->assertStatus(200);

        $portalLog = AttendanceLog::where('employee_id', $employee->id)
            ->where('notes', 'Clock-In Mandiri via Portal Staf')
            ->latest('created_at')
            ->firstOrFail();

        $this->assertFalse((bool) $portalLog->valid);
        $this->assertLessThan(0.75, (float) $portalLog->face_match);
        $this->assertNotEquals(0.99, (float) $portalLog->face_match);
    }

    public function test_t2_r1_6_04_approve_leave_rejected_when_balance_insufficient_or_missing(): void
    {
        $this->seedRolesAndPermissions();

        $empUser = $this->createUserWithRole('R-DOC');
        $employee = $this->createEmployeeForUser($empUser, ['with_leave_balance' => false]);

        $start = now()->addDays(7)->startOfDay();
        $targetYear = (int) $start->year;

        // 1. Missing LeaveBalance row -> 422 rejection, leave remains PENDING
        $leaveNoBalance = LeaveRequest::create([
            'employee_id' => $employee->id,
            'kind' => 'TAHUNAN',
            'from_date' => $start->toDateString(),
            'to_date' => $start->copy()->addDay()->toDateString(),
            'status' => 'PENDING',
        ]);

        $this->actingAsRole('R-HR');
        $this->postJson(route('hrm.leaves.approve', $leaveNoBalance->id))
            ->assertStatus(422);

        $this->assertSame('PENDING', $leaveNoBalance->fresh()->status);

        // 2. Insufficient LeaveBalance (balance = 1.0, requested = 3 days) -> 422, balance remains 1.0
        $balance = LeaveBalance::create([
            'employee_id' => $employee->id,
            'year' => $targetYear,
            'kind' => 'TAHUNAN',
            'balance' => 1.0,
        ]);

        $leave3Days = LeaveRequest::create([
            'employee_id' => $employee->id,
            'kind' => 'TAHUNAN',
            'from_date' => $start->toDateString(),
            'to_date' => $start->copy()->addDays(2)->toDateString(), // 3 days
            'status' => 'PENDING',
        ]);

        $this->postJson(route('hrm.leaves.approve', $leave3Days->id))
            ->assertStatus(422);

        $this->assertSame('PENDING', $leave3Days->fresh()->status);
        $this->assertSame(1.0, (float) $balance->fresh()->balance);
    }

    public function test_t2_r1_6_05_cross_employee_biometric_photo_and_direct_public_url_blocked(): void
    {
        $this->seedRolesAndPermissions();

        // Victim employee registers face & attendance photo on private disk
        $victimUser = $this->createUserWithRole('R-FLD');
        $victimEmployee = $this->createEmployeeForUser($victimUser);

        $biometricFilename = 'face_' . $victimEmployee->id . '.png';
        $attendanceFilename = 'att_' . $victimEmployee->id . '.png';
        Storage::disk('private')->put('biometrics/' . $biometricFilename, $this->makeFakePngBytes());
        Storage::disk('private')->put('attendances/' . $attendanceFilename, $this->makeFakePngBytes());

        $victimEmployee->update(['photo_url' => 'biometrics/' . $biometricFilename]);
        $attendanceLog = AttendanceLog::create([
            'employee_id' => $victimEmployee->id,
            'kind' => 'CLOCK_IN',
            'at' => now(),
            'lat' => -6.2297,
            'lng' => 106.8294,
            'photo_url' => $attendanceFilename,
            'valid' => true,
        ]);

        // Unauthenticated guest blocked
        $this->getJson(route('private.biometric', $victimEmployee->id))->assertStatus(401);
        $this->get(route('private.biometric', $victimEmployee->id))->assertRedirect(route('login'));

        // Another non-HR employee (R-DOC) blocked with 403 on biometric & attendance photos
        $otherUser = $this->actingAsRole('R-DOC');
        $this->createEmployeeForUser($otherUser);

        $this->get(route('private.biometric', $victimEmployee->id))->assertStatus(403);
        $this->get(route('private.attendance-photo', $attendanceLog->id))->assertStatus(403);

        // Direct public URL access blocked (404 on /uploads/*, 403/404 on unsigned /storage/*)
        $this->get('/uploads/attendances/' . $attendanceFilename)->assertStatus(404);
        $storageRes = $this->get('/storage/biometrics/' . $biometricFilename);
        $this->assertContains($storageRes->status(), [403, 404]);
    }
}
