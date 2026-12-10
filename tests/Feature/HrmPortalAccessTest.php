<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HrmPortalAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_every_authenticated_user_regardless_of_role_can_access_their_own_hrm_portal_and_sees_sidebar_link(): void
    {
        $roleCodes = ['R-TRF', 'R-FIN', 'R-DO', 'R-FLD', 'R-DOC', 'R-CS', 'R-AM', 'R-HR', 'R-OWN'];

        foreach ($roleCodes as $code) {
            $role = Role::where('code', $code)->first();
            $this->assertNotNull($role, "Role {$code} should exist.");

            $user = User::create([
                'name' => "User {$code}",
                'email' => strtolower($code) . '.portal@agungtrans.co.id',
                'password' => Hash::make('atrans2018'),
                'job_title' => "Staff {$code}",
                'department' => $code,
                'is_active' => true,
            ]);
            $user->roles()->sync([$role->id]);

            $response = $this->actingAs($user)->get(route('hrm.portal'));
            $response->assertStatus(200);
            $response->assertSee('>Absen</span>', false);
            $response->assertSee(e($user->name), false);

            $emp = Employee::where('user_id', $user->id)->first();
            $this->assertNotNull($emp, "Personal Employee record should exist for {$code}");
            $this->assertSame($user->id, $emp->user_id);
        }
    }

    public function test_hrm_portal_data_and_payslips_are_strictly_isolated_per_user(): void
    {
        $trfRole = Role::where('code', 'R-TRF')->firstOrFail();
        $finRole = Role::where('code', 'R-FIN')->firstOrFail();

        $userA = User::create([
            'name' => 'Baron Staff Traffic',
            'email' => 'baron.test@agungtrans.co.id',
            'password' => Hash::make('atrans2018'),
            'is_active' => true,
        ]);
        $userA->roles()->sync([$trfRole->id]);

        $userB = User::create([
            'name' => 'Mayang Staff Finance',
            'email' => 'mayang.test@agungtrans.co.id',
            'password' => Hash::make('atrans2018'),
            'is_active' => true,
        ]);
        $userB->roles()->sync([$finRole->id]);

        // Visit /hrm/portal so both get their isolated Employee profiles
        $this->actingAs($userA)->get(route('hrm.portal'))->assertStatus(200);
        $this->actingAs($userB)->get(route('hrm.portal'))->assertStatus(200);

        $empA = Employee::where('user_id', $userA->id)->firstOrFail();
        $empB = Employee::where('user_id', $userB->id)->firstOrFail();
        $this->assertNotSame($empA->id, $empB->id);

        // User B submits a personal leave request & has a payslip
        $this->actingAs($userB)->post(route('hrm.portal.leaves.store'), [
            'kind' => 'TAHUNAN',
            'from_date' => now()->addDays(2)->toDateString(),
            'to_date' => now()->addDays(3)->toDateString(),
        ])->assertRedirect(route('hrm.portal', ['tab' => 'history']));

        $this->assertDatabaseHas('leave_requests', [
            'employee_id' => $empB->id,
            'kind' => 'TAHUNAN',
        ]);

        $run = PayrollRun::create([
            'period' => now()->format('Y-m'),
            'status' => 'PAID',
        ]);
        $slipB = Payslip::create([
            'run_id' => $run->id,
            'employee_id' => $empB->id,
            'gross' => 8000000,
            'deductions' => 200000,
            'net' => 7800000,
        ]);

        // User A cannot see User B's payslip (403)
        $this->actingAs($userA)->get(route('hrm.portal.payslips.show', $slipB->id))->assertStatus(403);

        // User B can open their own payslip (200)
        $this->actingAs($userB)->get(route('hrm.portal.payslips.show', $slipB->id))->assertStatus(200);

        // User A's portal does not contain User B's leave request
        $this->assertSame(0, LeaveRequest::where('employee_id', $empA->id)->count());
        $portalResA = $this->actingAs($userA)->get(route('hrm.portal'));
        $portalResA->assertDontSee('Mayang Staff Finance');
    }

    public function test_hrm_portal_face_register_verify_and_clock_in_flow_with_128d_descriptor(): void
    {
        $trfRole = Role::where('code', 'R-TRF')->firstOrFail();
        $user = User::create([
            'name' => 'Face Portal Tester',
            'email' => 'face.portal.tester@agungtrans.co.id',
            'password' => Hash::make('atrans2018'),
            'is_active' => true,
        ]);
        $user->roles()->sync([$trfRole->id]);

        // Render portal page and verify mirrored camera viewport & AI script
        $page = $this->actingAs($user)->get(route('hrm.portal'));
        $page->assertStatus(200);
        $page->assertSee('genie-searchable-select.js', false);
        $page->assertSee('camera-mirror', false);
        $page->assertSee('camera-viewport', false);
        $page->assertSee('@vladmandic/face-api@1.7.14', false);
        $page->assertSee('Skor Wajah', false);

        $descriptor = array_map(fn (int $i): float => round(sin($i + 1) * 0.1, 6), range(0, 127));
        $fakePhoto = 'data:image/jpeg;base64,' . base64_encode(str_repeat('FACEJPEGDATA', 16));

        // Register face with 128-D descriptor
        $regResp = $this->actingAs($user)->postJson(route('hrm.portal.face-register'), [
            'face_photo' => $fakePhoto,
            'face_descriptor' => json_encode($descriptor),
            'consent_agreed' => '1',
        ]);
        $regResp->assertStatus(200)
            ->assertJson([
                'success' => true,
                'has_descriptor' => true,
            ]);

        // Real-time face verification returns high score & verified=true
        $verifyResp = $this->actingAs($user)->postJson(route('hrm.portal.face-verify'), [
            'face_photo' => $fakePhoto,
            'face_descriptor' => json_encode($descriptor),
        ]);
        $verifyResp->assertStatus(200)
            ->assertJson([
                'success' => true,
                'verified' => true,
                'needs_upgrade' => false,
                'threshold_percent' => 65,
            ]);
        $this->assertGreaterThanOrEqual(65.0, (float) $verifyResp->json('score_percent'));

        // Clock-in with 128-D descriptor records face_match >= 0.65 & valid=true
        $clockInResp = $this->actingAs($user)->postJson(route('hrm.portal.clock-in'), [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_photo' => $fakePhoto,
            'face_descriptor' => json_encode($descriptor),
        ]);
        $clockInResp->assertStatus(200)
            ->assertJson([
                'success' => true,
                'face_verified' => true,
            ]);
        $this->assertGreaterThanOrEqual(0.65, (float) $clockInResp->json('face_match'));
        $this->assertTrue((bool) $clockInResp->json('log.valid'));
    }
}
