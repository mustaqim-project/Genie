<?php

namespace Tests\Feature\E2E\Tier2;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesVisit;
use App\Models\ShipmentPic;
use App\Models\Todo;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\E2E\E2ETestCase;

/**
 * E2E Tier 2 (Boundary, Corner & Negative) — R2.7, R2.8, R2.9:
 * Gate-Out & Behandle Boundaries, Demurrage Dedup & Timeout Resilience,
 * Geofencing 200m, Discount Approval >10% & Empty Report Boundaries.
 */
class R2PortRadarUiBoundaryTest extends E2ETestCase
{
    // =========================================================================
    // Feature 24 — R2.7 Boundaries
    // =========================================================================

    /**
     * @testdox T2-R2.7-01: Gate-Out missing required truck_plate_number or surat_jalan_number rejected (422)
     */
    public function test_t2_r2_7_01_gate_out_missing_required_fields_rejected_422(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-TRF');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'SPPB_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-BVA-001',
        ]);

        $response = $this->postJson("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => '',
            'driver_name' => 'Budi Santoso',
            'surat_jalan_number' => '',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['truck_plate_number', 'surat_jalan_number']);

        $this->assertSame('SPPB_RELEASED', $shipment->fresh()->status_tahap);
    }

    /**
     * @testdox T2-R2.7-02: R-FLD allowed traffic.behandle inspection-photos but blocked (403) from operation-costs
     */
    public function test_t2_r2_7_02_r_fld_allowed_behandle_photos_but_blocked_from_operation_costs(): void
    {
        $this->seedRolesAndPermissions();
        $fldUser = $this->actingAsRole('R-FLD');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'INSPECTION_CUSTOMS',
            'customs_channel' => 'MERAH',
        ]);
        $this->assignShipmentPic($shipment, $fldUser, 'hold');

        $photoResponse = $this->post("/core/traffic/{$shipment->id}/inspection-photos", [
            'stage' => 'BEFORE_UNLOAD',
            'photos' => [$this->makeFakeImageUpload('behandle_valid.png')],
        ]);
        $this->assertNotSame(403, $photoResponse->getStatusCode(), 'R-FLD must be permitted to upload behandle photos.');
        $this->assertContains($photoResponse->getStatusCode(), [200, 302]);

        $costResponse = $this->post("/core/traffic/{$shipment->id}/operation-costs", [
            'cost_category' => 'LOLO',
            'amount' => 500000,
        ]);
        $costResponse->assertStatus(403);
    }

    /**
     * @testdox T2-R2.7-03: Non-image file (.php) rejected on inspection-photos upload (422)
     */
    public function test_t2_r2_7_03_non_image_file_rejected_on_inspection_photos_upload(): void
    {
        $this->seedRolesAndPermissions();
        $fldUser = $this->actingAsRole('R-FLD');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'INSPECTION_CUSTOMS',
            'customs_channel' => 'MERAH',
        ]);
        $this->assignShipmentPic($shipment, $fldUser, 'hold');

        $maliciousFile = UploadedFile::fake()->createWithContent('shell.php', '<?php system($_GET["c"]); ?>');

        $response = $this->post("/core/traffic/{$shipment->id}/inspection-photos", [
            'stage' => 'BEFORE_UNLOAD',
            'photos' => [$maliciousFile],
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertDatabaseCount('inspection_photos', 0);
    }

    /**
     * @testdox T2-R2.7-04: R-CS and R-DO blocked (403) from gate-out and inspection-photos
     */
    public function test_t2_r2_7_04_r_cs_and_r_do_blocked_from_gate_out_and_inspection_photos(): void
    {
        $this->seedRolesAndPermissions();

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'SPPB_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-RBAC-001',
        ]);

        $csUser = $this->actingAsRole('R-CS');
        $this->assignShipmentPic($shipment, $csUser, 'hold');

        $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 1111 XYZ',
            'driver_name' => 'Test',
            'surat_jalan_number' => 'SJ-01',
        ])->assertStatus(403);

        $this->post("/core/traffic/{$shipment->id}/inspection-photos", [
            'stage' => 'BEFORE_UNLOAD',
            'photos' => [$this->makeFakeImageUpload('cs.png')],
        ])->assertStatus(403);

        $doUser = $this->actingAsRole('R-DO');
        $this->assignShipmentPic($shipment, $doUser, 'do');

        $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 2222 XYZ',
            'driver_name' => 'Test',
            'surat_jalan_number' => 'SJ-02',
        ])->assertStatus(403);
    }

    /**
     * @testdox T2-R2.7-05: R-FLD cannot upload behandle photos to unassigned shipment (403/404)
     */
    public function test_t2_r2_7_05_r_fld_cannot_upload_behandle_photos_to_unassigned_shipment(): void
    {
        $this->seedRolesAndPermissions();

        $docUser = $this->createUserWithRole('R-DOC');
        $unassignedShipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'INSPECTION_CUSTOMS',
            'customs_channel' => 'MERAH',
            'created_by_user_id' => $docUser->id,
        ]);

        $this->actingAsRole('R-FLD');

        $response = $this->post("/core/traffic/{$unassignedShipment->id}/inspection-photos", [
            'stage' => 'BEFORE_UNLOAD',
            'photos' => [$this->makeFakeImageUpload('unassigned.png')],
        ]);

        $this->assertContains($response->getStatusCode(), [403, 404]);
        $this->assertDatabaseCount('inspection_photos', 0);
    }

    // =========================================================================
    // Feature 25 — R2.8 Boundaries
    // =========================================================================

    /**
     * @testdox T2-R2.8-01: Re-running shipment:check-demurrage same day sends zero duplicate alerts
     */
    public function test_t2_r2_8_01_rerunning_check_demurrage_same_day_does_not_send_duplicate_alerts(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeMetaWaba();
        $this->fakeMailAndNotifications();

        $this->createUserWithRole('R-MGR', ['email' => 'mgr.dedup@agungtrans.co.id']);
        $client = $this->createEligibleClient(90, [
            'phone' => '6281234567890',
            'email' => 'client.dedup@e2e.test',
        ]);

        $shipment = $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'free_time_expired_at' => now()->addDays(2)->addHours(2),
        ]);

        $this->artisan('shipment:check-demurrage')->assertExitCode(0);
        $firstTodoCount = Todo::where('shipment_id', $shipment->id)->count();
        $firstHttpCount = Http::recorded()->count();
        $firstMailCount = count(Mail::sent(\Illuminate\Mail\Mailable::class));

        $this->assertGreaterThanOrEqual(1, $firstHttpCount, 'First run must dispatch WA alert so deduplication is genuinely tested.');

        $this->artisan('shipment:check-demurrage')->assertExitCode(0);

        $this->assertSame($firstTodoCount, Todo::where('shipment_id', $shipment->id)->count());
        $this->assertSame($firstHttpCount, Http::recorded()->count(), 'Second same-day run must send 0 duplicate WhatsApp alerts.');
        $this->assertSame($firstMailCount, count(Mail::sent(\Illuminate\Mail\Mailable::class)), 'Second same-day run must send 0 duplicate Email alerts.');
    }

    /**
     * @testdox T2-R2.8-02: shipment:check-demurrage --dry-run creates zero To-Dos or outbound alerts
     */
    public function test_t2_r2_8_02_check_demurrage_dry_run_creates_zero_todos_or_outbound_alerts(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeMetaWaba();
        $this->fakeMailAndNotifications();

        $this->createUserWithRole('R-MGR');
        $client = $this->createEligibleClient(90, [
            'phone' => '6281234567890',
            'email' => 'dryrun@e2e.test',
        ]);

        $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'free_time_expired_at' => now()->addDay()->addHours(2),
        ]);

        $this->artisan('shipment:check-demurrage', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame(0, Todo::count());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    /**
     * @testdox T2-R2.8-03: External OpenSky/Nominatim timeout handled gracefully without 500 error
     */
    public function test_t2_r2_8_03_external_opensky_nominatim_timeout_handled_gracefully_without_500(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-TRF');

        $this->registerHttpFakes([
            'opensky-network.org/*' => fn () => throw new ConnectionException('OpenSky timed out'),
            'nominatim.openstreetmap.org/*' => fn () => throw new ConnectionException('Nominatim timed out'),
            'www.marineregions.org/*' => fn () => throw new ConnectionException('MarineRegions timed out'),
        ]);

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'DO_PROCESSING',
            'nomor_bl_awb' => '126-99887766',
            'nama_kapal' => 'Garuda Indonesia Cargo',
            'voyage_no' => 'GA881',
            'pelabuhan_muat' => 'SIN',
            'pelabuhan_bongkar' => 'CGK',
        ]);

        $response = $this->postJson("/core/traffic/{$shipment->id}/live-detect");

        $this->assertLessThan(500, $response->getStatusCode());
        $response->assertStatus(200)->assertJsonPath('success', true);
    }

    /**
     * @testdox T2-R2.8-04: Shipment with DO_RELEASED or free_time_expired_at > 3 days ignored by demurrage alert
     */
    public function test_t2_r2_8_04_demurrage_ignores_released_do_and_free_time_over_three_days(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeMetaWaba();
        $this->fakeMailAndNotifications();

        $this->createUserWithRole('R-MGR');
        $client = $this->createEligibleClient(90, [
            'phone' => '6281234567890',
            'email' => 'ignored@e2e.test',
        ]);

        $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'free_time_expired_at' => now()->addDays(5),
        ]);

        $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DO_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-REL-999',
            'free_time_expired_at' => now()->addDay()->addHours(2),
        ]);

        $this->artisan('shipment:check-demurrage')->assertExitCode(0);

        $this->assertSame(0, Todo::count());
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    /**
     * @testdox T2-R2.8-05: POST /core/tracking/auto-assign-all skips officers currently on_leave
     */
    public function test_t2_r2_8_05_auto_assign_all_skips_officers_currently_on_leave(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-MGR');

        $officerOnLeave = $this->createUserWithRole('R-DOC', ['name' => 'Doc On Leave']);
        $empOnLeave = $this->createEmployeeForUser($officerOnLeave, ['full_name' => 'Doc On Leave']);
        LeaveRequest::create([
            'employee_id' => $empOnLeave->id,
            'kind' => 'TAHUNAN',
            'from_date' => now()->subDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(),
            'status' => 'APPROVED',
        ]);

        $activeOfficer = $this->createUserWithRole('R-DOC', ['name' => 'Doc Active']);
        $this->createEmployeeForUser($activeOfficer, ['full_name' => 'Doc Active']);

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        $response = $this->post('/core/tracking/auto-assign-all');
        $this->assertContains($response->getStatusCode(), [200, 302]);

        $this->assertFalse(
            ShipmentPic::where('shipment_id', $shipment->id)->where('user_id', $officerOnLeave->id)->exists(),
            'auto-assign-all must NOT assign shipments to an officer currently on approved leave.'
        );
        $this->assertTrue(
            ShipmentPic::where('shipment_id', $shipment->id)->where('user_id', $activeOfficer->id)->exists(),
            'auto-assign-all must assign the shipment to the active non-leave officer.'
        );
    }

    // =========================================================================
    // Feature 26 — R2.9 Boundaries
    // =========================================================================

    /**
     * @testdox T2-R2.9-01: Sales Visit check-in >200m outside client coordinates flags is_out_of_radius and requires reason
     */
    public function test_t2_r2_9_01_sales_visit_check_in_outside_200m_flags_out_of_radius_and_requires_reason(): void
    {
        $this->seedRolesAndPermissions();
        $am = $this->actingAsRole('R-AM');

        $this->assertTrue(
            Schema::hasColumns('clients', ['latitude', 'longitude']),
            'clients table must store client coordinates (latitude, longitude) to enforce 200m geofence.'
        );

        $client = $this->createEligibleClient(90);
        DB::table('clients')->where('id', $client->id)->update([
            'latitude' => -6.2088,
            'longitude' => 106.8456,
        ]);

        // ~5 km away without out_of_radius_reason -> rejected
        $missingReasonRes = $this->post('/crm/sales-visits/check-in', [
            'client_id' => $client->id,
            'latitude' => -6.2538,
            'longitude' => 106.8456,
        ]);
        $this->assertSame(0, SalesVisit::where('client_id', $client->id)->count());
        $missingReasonRes->assertSessionHas('error');

        // ~5 km away WITH out_of_radius_reason -> saved with is_out_of_radius = true
        $withReasonRes = $this->post('/crm/sales-visits/check-in', [
            'client_id' => $client->id,
            'latitude' => -6.2538,
            'longitude' => 106.8456,
            'out_of_radius_reason' => 'Pertemuan di kantor cabang klien',
        ]);
        $this->assertContains($withReasonRes->getStatusCode(), [200, 302]);

        $visit = SalesVisit::where('sales_user_id', $am->id)->where('client_id', $client->id)->firstOrFail();
        $this->assertTrue((bool) $visit->is_out_of_radius);
        $this->assertGreaterThan(200.0, (float) $visit->distance_meters);
    }

    /**
     * @testdox T2-R2.9-02: Quotation with >10% discount enters PENDING_APPROVAL and blocks convert-to-so until approve-discount
     */
    public function test_t2_r2_9_02_quotation_over_10_pct_discount_enters_pending_approval_and_blocks_convert_to_so(): void
    {
        $this->seedRolesAndPermissions();
        $client = $this->createEligibleClient(90);
        $this->actingAsRole('R-AM');

        $storeRes = $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'lines' => [
                [
                    'description' => 'Handling Clearance 40HC',
                    'quantity' => 1,
                    'unit' => 'CONTAINER',
                    'unit_price_idr' => 10000000,
                    'discount_percent' => 15,
                ],
            ],
        ]);
        $this->assertContains($storeRes->getStatusCode(), [200, 302]);

        $quotation = Quotation::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->assertSame('PENDING_APPROVAL', $quotation->discount_approval_status);

        // Attempt convert-to-so before Owner approval -> must be blocked
        $blockedRes = $this->post("/crm/quotations/{$quotation->id}/convert-to-so");
        $this->assertSame(0, SalesOrder::where('quotation_id', $quotation->id)->count());
        $blockedRes->assertSessionHas('error');

        // R-OWN approves discount
        $this->actingAsRole('R-OWN');
        $approveRes = $this->post("/crm/quotations/{$quotation->id}/approve-discount", [
            'action' => 'APPROVE',
            'notes' => 'Approved by Director',
        ]);
        $this->assertContains($approveRes->getStatusCode(), [200, 302]);
        $this->assertSame('APPROVED', $quotation->fresh()->discount_approval_status);

        // Now convert-to-so succeeds
        $convertRes = $this->post("/crm/quotations/{$quotation->id}/convert-to-so");
        $this->assertContains($convertRes->getStatusCode(), [200, 302]);
        $this->assertSame(1, SalesOrder::where('quotation_id', $quotation->id)->count());
    }

    /**
     * @testdox T2-R2.9-03: R-AM blocked (403) from approving >10% quotation discount
     */
    public function test_t2_r2_9_03_r_am_blocked_from_approving_quotation_discount_over_10_pct(): void
    {
        $this->seedRolesAndPermissions();
        $client = $this->createEligibleClient(90);
        $am = $this->actingAsRole('R-AM');

        $quotation = Quotation::create([
            'quotation_no' => 'QUO-E2E-DISC-403',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'SGSIN',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'PPJK', 'amount' => 10000000]],
            'subtotal_idr' => 8000000,
            'ppn_idr' => 88000,
            'total_idr' => 8088000,
            'status' => 'DRAFT',
            'discount_approval_status' => 'PENDING_APPROVAL',
            'created_by_user_id' => $am->id,
        ]);

        $response = $this->post("/crm/quotations/{$quotation->id}/approve-discount", [
            'action' => 'APPROVE',
        ]);

        $response->assertStatus(403);
        $this->assertSame('PENDING_APPROVAL', $quotation->fresh()->discount_approval_status);
    }

    /**
     * @testdox T2-R2.9-04: Division Report with empty future date range renders cleanly (200, zero division-by-zero)
     */
    public function test_t2_r2_9_04_division_report_with_empty_date_range_renders_zero_metrics_200(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();
        $this->actingAsRole('R-OWN');

        $res = $this->get('/reports/division?start_date=2099-01-01&end_date=2099-01-31');
        $res->assertStatus(200);

        $exportRes = $this->get('/reports/division/export?division=marketing&date_from=2099-01-01&date_to=2099-01-31');
        $exportRes->assertStatus(200);
    }

    /**
     * @testdox T2-R2.9-05: Delegating To-Do to non-existent user ID rejected (422)
     */
    public function test_t2_r2_9_05_delegating_todo_to_non_existent_user_id_rejected_422(): void
    {
        $this->seedRolesAndPermissions();
        $doc = $this->actingAsRole('R-DOC');

        $todo = Todo::create([
            'title' => 'Delegation BVA Test',
            'priority' => 'MEDIUM',
            'status' => 'TODO',
            'assigned_to_user_id' => $doc->id,
            'created_by_user_id' => $doc->id,
            'category' => 'OPERATIONAL',
        ]);

        $response = $this->postJson("/todos/{$todo->id}/delegate", [
            'assigned_to_user_id' => '00000000-0000-0000-0000-000000000000',
            'reason' => 'Invalid user test',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['assigned_to_user_id']);
        $this->assertSame($doc->id, $todo->fresh()->assigned_to_user_id);
    }
}
