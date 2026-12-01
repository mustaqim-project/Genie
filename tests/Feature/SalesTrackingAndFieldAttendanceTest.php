<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\BiometricConsent;
use App\Models\Client;
use App\Models\Employee;
use App\Models\SalesmanLocationPing;
use App\Models\SalesTarget;
use App\Models\SalesVisit;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesTrackingAndFieldAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_field_worker_can_clock_in_from_field_and_records_route_ping(): void
    {
        WorkLocation::create([
            'name' => 'Kantor Pusat Jakarta',
            'lat' => -6.1754,
            'lng' => 106.8272,
            'radius_m' => 100,
            'is_active' => true,
        ]);

        $fieldEmployee = Employee::create([
            'nik' => 'EMP-FIELD-001',
            'user_id' => $this->admin->id,
            'full_name' => 'Budi Sales Lapangan',
            'position' => 'Account Executive',
            'team' => 'SALES',
            'work_mode' => 'FIELD',
            'status' => 'ACTIVE',
        ]);

        BiometricConsent::create([
            'employee_id' => $fieldEmployee->id,
            'consent_at' => now(),
            'retention_until' => now()->addYears(2)->toDateString(),
        ]);

        // Koordinat jauh dari kantor pusat (Surabaya)
        $response = $this->actingAs($this->admin)->post(route('hrm.attendance.clock'), [
            'employee_id' => $fieldEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -7.2575,
            'lng' => 112.7521,
            'accuracy_m' => 12,
        ]);

        $response->assertRedirect(route('hrm.index', ['tab' => 'attendance']));

        $log = AttendanceLog::where('employee_id', $fieldEmployee->id)->firstOrFail();
        $this->assertTrue($log->valid);
        $this->assertFalse($log->is_geofenced);
        $this->assertEquals('FIELD', $log->attendance_mode);
        $this->assertEquals(12, $log->accuracy_m);

        // Otomatis tercatat di jejak rute harian salesman
        $this->assertDatabaseHas('salesman_location_pings', [
            'sales_user_id' => $this->admin->id,
            'employee_id' => $fieldEmployee->id,
            'activity_type' => 'CLOCK_IN',
        ]);
    }

    public function test_office_worker_outside_geofence_is_marked_invalid(): void
    {
        WorkLocation::create([
            'name' => 'Kantor Pusat Jakarta',
            'lat' => -6.1754,
            'lng' => 106.8272,
            'radius_m' => 100,
            'is_active' => true,
        ]);

        $officeEmployee = Employee::create([
            'nik' => 'EMP-OFF-001',
            'full_name' => 'Siti Finance Kantor',
            'position' => 'Staff Finance',
            'team' => 'FINANCE',
            'work_mode' => 'OFFICE',
            'status' => 'ACTIVE',
        ]);

        BiometricConsent::create([
            'employee_id' => $officeEmployee->id,
            'consent_at' => now(),
            'retention_until' => now()->addYears(2)->toDateString(),
        ]);

        $this->actingAs($this->admin)->post(route('hrm.attendance.clock'), [
            'employee_id' => $officeEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -7.2575,
            'lng' => 112.7521,
        ]);

        $log = AttendanceLog::where('employee_id', $officeEmployee->id)->firstOrFail();
        $this->assertFalse($log->valid);
        $this->assertFalse($log->is_geofenced);
        $this->assertEquals('OFFICE', $log->attendance_mode);
    }

    public function test_enterprise_sales_tracking_dashboard_ping_route_target_and_export(): void
    {
        $client = Client::create([
            'code' => 'CL-TRK-01',
            'name' => 'PT Nusantara Logistik',
            'latitude' => -6.1800,
            'longitude' => 106.8300,
            'is_active' => true,
        ]);

        // 1. Dashboard renders
        $this->actingAs($this->admin)
            ->get(route('crm.sales-tracking.index'))
            ->assertStatus(200)
            ->assertSee('Salesman Tracking Enterprise');

        // 2. Real-time GPS ping
        $this->actingAs($this->admin)
            ->postJson(route('crm.sales-tracking.ping'), [
                'latitude' => -6.1755,
                'longitude' => 106.8275,
                'accuracy_m' => 10,
                'speed_kmh' => 32.5,
                'battery_level' => 84,
                'activity_type' => 'MOVING',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('salesman_location_pings', [
            'sales_user_id' => $this->admin->id,
            'battery_level' => 84,
            'activity_type' => 'MOVING',
        ]);

        // 3. Live data API
        $this->actingAs($this->admin)
            ->getJson(route('crm.sales-tracking.live-data'))
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        // 4. Sales visit check-in & check-out
        $this->actingAs($this->admin)
            ->post(route('crm.sales-visits.check-in'), [
                'client_id' => $client->id,
                'latitude' => -6.1800,
                'longitude' => 106.8300,
                'notes' => 'Presentasi layanan ekspor',
            ])
            ->assertRedirect(route('crm.sales-visits.index'));

        $visit = SalesVisit::where('client_id', $client->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('crm.sales-visits.check-out', $visit->id), [
                'result_status' => 'DEAL_CLOSE',
                'deal_value_idr' => 75000000,
                'notes' => 'Deal kontrak 10 kontainer',
                'latitude' => -6.1801,
                'longitude' => 106.8301,
            ]);

        $visit->refresh();
        $this->assertEquals('DEAL_CLOSE', $visit->result_status);
        $this->assertEquals(75000000.0, (float) $visit->deal_value_idr);

        // 5. Daily route data API
        $this->actingAs($this->admin)
            ->getJson(route('crm.sales-tracking.route-data', [
                'sales_user_id' => $this->admin->id,
                'date' => now()->toDateString(),
            ]))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('route.total_visits', 1);

        // 6. Store monthly sales target
        $this->actingAs($this->admin)
            ->post(route('crm.sales-tracking.targets.store'), [
                'sales_user_id' => $this->admin->id,
                'period_year' => now()->year,
                'period_month' => now()->month,
                'target_revenue_idr' => 200000000,
                'target_visits' => 25,
                'target_deals' => 5,
                'target_new_clients' => 4,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('sales_targets', [
            'sales_user_id' => $this->admin->id,
            'target_visits' => 25,
            'target_deals' => 5,
        ]);

        // 7. Export CSV report
        $exportRes = $this->actingAs($this->admin)
            ->get(route('crm.sales-tracking.reports.export'));
        $exportRes->assertStatus(200);
        $this->assertStringContainsString('text/csv', $exportRes->headers->get('Content-Type'));
    }
}
