<?php

namespace Tests\Feature\E2E\Tier1;

use App\Models\AccountingPeriod;
use App\Models\Employee;
use App\Models\InspectionPhoto;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LeaveRequest;
use App\Models\Quotation;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\Todo;
use App\Models\TodoChecklist;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\Feature\E2E\E2ETestCase;

/**
 * E2E Tier 1 (Happy-Path) - R2.7, R2.8, R2.9:
 * Port Operations (Gate-Out & Offline Behandle), Live Radar & Demurrage Alerts,
 * Division Reports, Sales Visit JS, 10 Back-Office UI Forms & Modular Document Views.
 */
class R2PortRadarUiTest extends E2ETestCase
{
    // =========================================================================
    // Feature 24 - R2.7: Gate-Out Persistence & Offline Behandle (FR-TRF-02)
    // =========================================================================

    /**
     * @testdox T1-R2.7-01: R-TRF executes gate-out and all 4 fields persist on shipments
     */
    public function test_t1_r2_7_01_r_trf_executes_gate_out_and_persists_all_four_fields(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-TRF');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'SPPB_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-E2E-2026-0088',
            'do_expired_at' => now()->addDays(5),
        ]);

        $response = $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 9123 TXZ',
            'driver_name' => 'Budi Santoso',
            'surat_jalan_number' => 'SJ-2026-0088',
            'gate_out_at' => '2026-11-27 14:30:00',
        ]);

        $this->assertContains($response->getStatusCode(), [200, 302]);
        $response->assertSessionHasNoErrors();

        $this->assertTrue(
            Schema::hasColumns('shipments', [
                'truck_plate_number',
                'driver_name',
                'surat_jalan_number',
                'gate_out_at',
            ]),
            'shipments table must define all 4 Gate-Out columns (truck_plate_number, driver_name, surat_jalan_number, gate_out_at).'
        );

        $this->assertDatabaseHas('shipments', [
            'id' => $shipment->id,
            'truck_plate_number' => 'B 9123 TXZ',
            'driver_name' => 'Budi Santoso',
            'surat_jalan_number' => 'SJ-2026-0088',
            'status_tahap' => 'GATE_OUT',
        ]);

        $fresh = $shipment->fresh();
        $this->assertNotNull($fresh->gate_out_at);
        $this->assertSame('2026-11-27 14:30:00', (string) $fresh->gate_out_at);
    }

    /**
     * @testdox T1-R2.7-02: R-FLD uploads all 4 behandle inspection photo stages cleanly
     */
    public function test_t1_r2_7_02_r_fld_uploads_all_four_behandle_inspection_photo_stages(): void
    {
        $this->seedRolesAndPermissions();
        $fldUser = $this->actingAsRole('R-FLD');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'INSPECTION_CUSTOMS',
            'customs_channel' => 'MERAH',
            'spjm_received' => true,
        ]);
        $this->assignShipmentPic($shipment, $fldUser, 'hold');

        $stages = ['BEFORE_UNLOAD', 'UNLOADING', 'GOODS_INSPECTION', 'RESEALING'];

        foreach ($stages as $index => $stage) {
            $response = $this->post("/core/traffic/{$shipment->id}/inspection-photos", [
                'stage' => $stage,
                'old_seal_number' => 'SEAL-OLD-001',
                'seal_number' => 'SEAL-BC-9988',
                'caption' => "Dokumentasi tahap " . ($index + 1),
                'photos' => [
                    $this->makeFakeImageUpload("behandle_stage_{$index}.png"),
                ],
            ]);

            $this->assertNotSame(403, $response->getStatusCode(), "R-FLD must be authorized to upload behandle photo stage {$stage}.");
            $this->assertContains($response->getStatusCode(), [200, 302]);
            $response->assertSessionHasNoErrors();
        }

        $photos = InspectionPhoto::where('shipment_id', $shipment->id)->get();
        $this->assertCount(4, $photos);

        foreach ($photos as $photo) {
            Storage::disk('private')->assertExists($photo->file_path);

            $viewResponse = $this->get("/core/traffic/{$shipment->id}/inspection-photos/{$photo->id}");
            $viewResponse->assertStatus(200);
        }
    }

    /**
     * @testdox T1-R2.7-03: Surat Jalan PDF renders persisted driver, truck plate, and surat jalan number
     */
    public function test_t1_r2_7_03_surat_jalan_pdf_renders_persisted_driver_and_truck_plate(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-TRF');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'SPPB_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-E2E-SJ-001',
            'do_expired_at' => now()->addDays(5),
        ]);

        $gateOutResponse = $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 9123 TXZ',
            'driver_name' => 'Budi Santoso',
            'surat_jalan_number' => 'SJ-2026-0088',
            'gate_out_at' => '2026-11-27 14:30:00',
        ]);
        $this->assertContains($gateOutResponse->getStatusCode(), [200, 302]);

        $pdfResponse = $this->get("/print/shipments/{$shipment->id}/surat-jalan?download=1");
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsStringIgnoringCase(
            'application/pdf',
            (string) $pdfResponse->headers->get('Content-Type')
        );

        $rawPdf = $pdfResponse->getContent();
        $this->assertStringStartsWith('%PDF', (string) $rawPdf);

        $parser = new Parser();
        $parsedText = $parser->parseContent((string) $rawPdf)->getText();
        $this->assertStringContainsString('B 9123 TXZ', $parsedText);
        $this->assertStringContainsString('Budi Santoso', $parsedText);
        $this->assertStringContainsString('SJ-2026-0088', $parsedText);
    }

    /**
     * @testdox T1-R2.7-04: Service Worker exists/served and Traffic UI wires IndexedDB offline retry queue
     */
    public function test_t1_r2_7_04_service_worker_and_traffic_ui_wire_indexeddb_offline_queue(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-FLD');

        $swPath = public_path('sw.js');
        $this->assertFileExists($swPath, 'public/sw.js Service Worker must exist for FR-TRF-02 offline behandle.');

        $swContent = (string) file_get_contents($swPath);
        $this->assertNotEmpty(trim($swContent));
        $this->assertMatchesRegularExpression('/(self\.addEventListener|install|fetch|sync)/i', $swContent);

        // Verify Traffic index renders and offline queue / SW hooks are wired in view or bundled JS
        $response = $this->get('/core/traffic');
        $response->assertStatus(200);

        $trafficHtml = (string) $response->getContent();
        $appJs = file_exists(resource_path('js/app.js')) ? (string) file_get_contents(resource_path('js/app.js')) : '';
        $combinedClientAssets = $trafficHtml . "\n" . $appJs;

        $this->assertStringContainsString('serviceWorker', $combinedClientAssets, 'Traffic UI / app.js must register Service Worker.');
        $this->assertMatchesRegularExpression('/indexedDB/i', $combinedClientAssets, 'Traffic UI / app.js must wire IndexedDB offline retry queue.');
    }

    /**
     * @testdox T1-R2.7-05: R-TRF records port operation costs
     */
    public function test_t1_r2_7_05_r_trf_records_port_operation_costs(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-TRF');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'SPPB_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-LOLO-01',
        ]);

        $response = $this->post("/core/traffic/{$shipment->id}/operation-costs", [
            'cost_category' => 'LOLO',
            'vendor_name' => 'PT Pelindo Terminal Petikemas',
            'invoice_number' => 'INV-LOLO-2026-088',
            'amount' => 1250000,
            'notes' => 'Lift On/Off',
        ]);

        $this->assertContains($response->getStatusCode(), [200, 302]);
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shipment_operation_costs', [
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'amount' => 1250000,
        ]);
    }

    // =========================================================================
    // Feature 25 - R2.8: Live Radar, ShipmentEvent & Demurrage Alerts
    // =========================================================================

    /**
     * @testdox T1-R2.8-01: Live aircraft radar detection persists ShipmentEvent and returns Live Telemetry
     */
    public function test_t1_r2_8_01_live_aircraft_radar_detection_persists_shipment_event_and_live_telemetry(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeAllExternalApis();
        $this->actingAsRole('R-TRF');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'DO_PROCESSING',
            'nomor_bl_awb' => '126-88123456',
            'nama_kapal' => 'Garuda Indonesia Cargo',
            'voyage_no' => 'GA881',
            'pelabuhan_muat' => 'SIN',
            'pelabuhan_bongkar' => 'CGK',
            'eta_date' => now()->addHours(4),
        ]);

        $response = $this->postJson("/core/traffic/{$shipment->id}/live-detect");
        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.mode', 'AIR');

        $source = (string) $response->json('data.source');
        $this->assertMatchesRegularExpression('/(Live Telemetry|OpenSky)/i', $source);

        $this->assertDatabaseHas('shipment_events', [
            'shipment_id' => $shipment->id,
        ]);

        $event = DB::table('shipment_events')
            ->where('shipment_id', $shipment->id)
            ->latest('created_at')
            ->first();
        $this->assertNotNull($event);
        $this->assertNotEmpty($event->process_code);
        $this->assertNotEmpty($event->note);
    }

    /**
     * @testdox T1-R2.8-02: Sea vessel ETA estimation labels source honestly as Estimated and persists ShipmentEvent
     */
    public function test_t1_r2_8_02_sea_vessel_eta_estimation_labels_source_as_estimated_and_persists_event(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeAllExternalApis();
        $this->actingAsRole('R-TRF');

        $shipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'DO_PROCESSING',
            'nomor_bl_awb' => 'COSU-SEA-991100',
            'nama_kapal' => 'MV COSCO PRIOK',
            'voyage_no' => 'V.2611E',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'eta_date' => now()->addDays(2),
            'actual_arrival_date' => null,
        ]);

        $response = $this->postJson("/core/traffic/{$shipment->id}/live-detect");
        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.mode', 'SEA');

        $source = (string) $response->json('data.source');
        $this->assertStringContainsStringIgnoringCase('Estimated', $source);
        $this->assertStringNotContainsStringIgnoringCase('Global Marine AIS', $source);

        $this->assertDatabaseHas('shipment_events', [
            'shipment_id' => $shipment->id,
        ]);

        $event = DB::table('shipment_events')
            ->where('shipment_id', $shipment->id)
            ->latest('created_at')
            ->first();
        $this->assertNotNull($event);
        $this->assertNotEmpty($event->process_code);
        $this->assertNotEmpty($event->note);
    }

    /**
     * @testdox T1-R2.8-03: Tracking Cockpit calculates real on_leave and computed sla_rate
     */
    public function test_t1_r2_8_03_tracking_cockpit_shows_true_on_leave_and_computed_sla_rate(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-MGR');

        $officerA = $this->createUserWithRole('R-DOC', ['name' => 'Officer Cuti E2E']);
        $empA = $this->createEmployeeForUser($officerA, ['full_name' => 'Officer Cuti E2E']);
        LeaveRequest::create([
            'employee_id' => $empA->id,
            'kind' => 'TAHUNAN',
            'from_date' => now()->subDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(),
            'status' => 'APPROVED',
        ]);

        $officerB = $this->createUserWithRole('R-DOC', ['name' => 'Officer SLA E2E']);
        $this->createEmployeeForUser($officerB, ['full_name' => 'Officer SLA E2E']);

        $lateShipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'DOC_COLLECTING',
        ]);
        DB::table('shipments')->where('id', $lateShipment->id)->update([
            'updated_at' => now()->subHours(12),
        ]);
        $this->assignShipmentPic($lateShipment, $officerB, 'doc');

        $onTimeShipment = $this->createRealisticShipment(null, null, [
            'status_tahap' => 'DOC_COLLECTING',
        ]);
        $this->assignShipmentPic($onTimeShipment, $officerB, 'doc');

        $response = $this->get('/core/tracking?mode=matrix');
        $response->assertStatus(200);

        $workloads = $response->viewData('workloads');
        $this->assertNotNull($workloads);

        $entryA = collect($workloads)->first(fn ($w) => $w['user']->id === $officerA->id);
        $entryB = collect($workloads)->first(fn ($w) => $w['user']->id === $officerB->id);

        $this->assertNotNull($entryA);
        $this->assertTrue((bool) $entryA['on_leave'], 'Officer A with active APPROVED LeaveRequest must be marked on_leave=true.');

        $this->assertNotNull($entryB);
        $this->assertEquals(50, (int) round((float) $entryB['sla_rate']), 'Officer B with 1 late and 1 on-time shipment must have computed 50% sla_rate, not hardcoded 95.');
    }

    /**
     * @testdox T1-R2.8-04: shipment:check-demurrage sends H-3, H-2, H-1 alerts via WA & Email + creates To-Do
     */
    public function test_t1_r2_8_04_check_demurrage_sends_h3_h2_h1_alerts_via_wa_and_email_and_creates_todo(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeMetaWaba();
        $this->fakeMailAndNotifications();

        $this->createUserWithRole('R-MGR', ['email' => 'mgr.e2e@agungtrans.co.id']);
        $client = $this->createEligibleClient(90, [
            'phone' => '6281234567890',
            'email' => 'importir.demurrage@e2e.test',
        ]);

        $shipH3 = $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'free_time_expired_at' => now()->addDays(3)->addHours(2),
        ]);
        $shipH2 = $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'free_time_expired_at' => now()->addDays(2)->addHours(2),
        ]);
        $shipH1 = $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'free_time_expired_at' => now()->addDays(1)->addHours(2),
        ]);

        $this->artisan('shipment:check-demurrage')->assertExitCode(0);

        $this->assertSame(
            3,
            Todo::whereIn('shipment_id', [$shipH3->id, $shipH2->id, $shipH1->id])->count(),
            'Demurrage check must create To-Do escalation tasks for H-3, H-2, H-1 shipments.'
        );

        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com'));

        $sentEmails = count(Mail::sent(\Illuminate\Mail\Mailable::class))
            + count(Mail::queued(\Illuminate\Mail\Mailable::class));
        $this->assertGreaterThanOrEqual(
            1,
            $sentEmails,
            'Demurrage check must dispatch real email alerts to manager/client.'
        );
    }

    /**
     * @testdox T1-R2.8-05: tracking:sync-live-eta --shipment updates ETA and persists ShipmentEvent
     */
    public function test_t1_r2_8_05_sync_live_eta_command_updates_eta_and_logs_event(): void
    {
        $this->seedRolesAndPermissions();
        $this->fakeAllExternalApis();

        $shipment = $this->createRealisticShipment(null, null, [
            'project_no' => 'SHP-202611-0001',
            'status_tahap' => 'DOC_COLLECTING',
            'nomor_bl_awb' => '126-77654321',
            'nama_kapal' => 'Garuda Indonesia Cargo',
            'voyage_no' => 'GA881',
            'pelabuhan_muat' => 'SIN',
            'pelabuhan_bongkar' => 'CGK',
            'eta_date' => null,
            'actual_arrival_date' => null,
        ]);

        $this->artisan('tracking:sync-live-eta', ['--shipment' => 'SHP-202611-0001'])
            ->assertExitCode(0);

        $this->assertNotNull($shipment->fresh()->eta_date);
        $this->assertDatabaseHas('shipment_events', [
            'shipment_id' => $shipment->id,
        ]);
    }

    // =========================================================================
    // Feature 26 - R2.9: Division Reports, Sales Visit JS, 10 Back-Office Views & Modular Document Views
    // =========================================================================

    /**
     * @testdox T1-R2.9-01: Division Report and exports render accurate KPIs from valid columns
     */
    public function test_t1_r2_9_01_division_report_and_export_render_accurate_kpis_from_valid_columns(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();
        $owner = $this->actingAsRole('R-OWN');

        $client = $this->createEligibleClient(90);
        Quotation::create([
            'quotation_no' => 'QUO-E2E-DIV-001',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Handling PPJK', 'amount' => 15000000]],
            'subtotal_idr' => 15000000,
            'ppn_idr' => 165000,
            'total_idr' => 15165000,
            'status' => 'ACCEPTED',
            'created_by_user_id' => $owner->id,
        ]);

        $shipment = $this->createRealisticShipment($client, null, [
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'GATE_OUT',
            'customs_channel' => 'HIJAU',
            'sppb_received' => true,
            'trucking_vendor_name' => 'PT Logistik E2E',
            'created_by_user_id' => $owner->id,
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'vendor_name' => 'Pelindo',
            'amount' => 1250000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $owner->id,
        ]);

        $indexRes = $this->get('/reports/division');
        $indexRes->assertStatus(200);
        $indexRes->assertSee('100');

        foreach (['marketing', 'document', 'traffic', 'finance'] as $division) {
            $exportRes = $this->get("/reports/division/export?division={$division}");
            $exportRes->assertStatus(200);
            $content = $exportRes->streamedContent();
            $this->assertNotEmpty($content);
        }
    }

    /**
     * @testdox T1-R2.9-02: Sales Visits page defines openCheckOutModal() and check-out persists result
     */
    public function test_t1_r2_9_02_sales_visits_page_defines_open_check_out_modal_and_check_out_succeeds(): void
    {
        $this->seedRolesAndPermissions();
        $am = $this->actingAsRole('R-AM');
        $client = $this->createEligibleClient(90);

        $indexRes = $this->get('/crm/sales-visits');
        $indexRes->assertStatus(200);
        $indexRes->assertSee('function openCheckOutModal', false);

        $checkInRes = $this->post('/crm/sales-visits/check-in', [
            'client_id' => $client->id,
            'latitude' => -6.1038,
            'longitude' => 106.8825,
            'notes' => 'Kunjungan awal E2E',
        ]);
        $this->assertContains($checkInRes->getStatusCode(), [200, 302]);
        $checkInRes->assertSessionHasNoErrors();

        $visit = SalesVisit::where('sales_user_id', $am->id)->where('client_id', $client->id)->firstOrFail();

        $checkOutRes = $this->post("/crm/sales-visits/{$visit->id}/check-out", [
            'result_status' => 'INTERESTED',
            'notes' => 'Klien tertarik penawaran PPJK.',
        ]);
        $this->assertContains($checkOutRes->getStatusCode(), [200, 302]);
        $checkOutRes->assertSessionHasNoErrors();

        $fresh = $visit->fresh();
        $this->assertNotNull($fresh->check_out_time);
        $this->assertSame('INTERESTED', $fresh->result_status);
        $this->assertSame('Klien tertarik penawaran PPJK.', $fresh->notes);
    }

    /**
     * @testdox T1-R2.9-03: Accounting and Traffic UI pages render all 5 back-office form bindings
     */
    public function test_t1_r2_9_03_accounting_and_traffic_ui_pages_render_all_five_back_office_forms(): void
    {
        $this->seedRolesAndPermissions();
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');

        $coaAsset = DB::table('chart_of_accounts')->where('code', '1-1130')->first();
        $coaRev = DB::table('chart_of_accounts')->where('code', '4-1100')->first();
        $entry = JournalEntry::create([
            'source_type' => 'MANUAL',
            'source_id' => (string) Str::uuid(),
            'entry_date' => now()->toDateString(),
            'memo' => 'Seed Entry E2E R2.9',
            'posted_by_id' => $finUser->id,
        ]);
        JournalLine::create(['entry_id' => $entry->id, 'account_id' => $coaAsset->id, 'debit' => 100000, 'credit' => 0]);
        JournalLine::create(['entry_id' => $entry->id, 'account_id' => $coaRev->id, 'debit' => 0, 'credit' => 100000]);

        $this->createAccountingPeriod(now()->subMonth()->format('Y-m'), true);

        $accRes = $this->get('/accounting?tab=gl');
        $accRes->assertStatus(200);
        $accHtml = (string) $accRes->getContent();

        $this->assertStringContainsString('/accounting/manual-entry', $accHtml);
        $this->assertStringContainsString('/accounting/reverse', $accHtml);
        $this->assertStringContainsString('/accounting/close-period', $accHtml);
        $this->assertStringContainsString('/accounting/reopen-period', $accHtml);

        $this->actingAsRole('R-TRF');
        $this->createRealisticShipment(null, null, [
            'status_tahap' => 'DO_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-TRF-UI-01',
        ]);

        $trfRes = $this->get('/core/traffic');
        $trfRes->assertStatus(200);
        $trfHtml = (string) $trfRes->getContent();
        $this->assertStringContainsString('/customs-status', $trfHtml);
    }

    /**
     * @testdox T1-R2.9-04: Quotation and To-Do UI pages render 5 forms and submitting toggle-checklist & delegate updates DB
     */
    public function test_t1_r2_9_04_quotation_and_todo_ui_pages_render_five_forms_and_submit_todo_actions(): void
    {
        $this->seedRolesAndPermissions();
        $owner = $this->actingAsRole('R-OWN');
        $docStaff = $this->createUserWithRole('R-DOC', ['name' => 'Staff Delegate E2E']);
        $client = $this->createEligibleClient(90);

        Quotation::create([
            'quotation_no' => 'QUO-E2E-UI-001',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'SGSIN',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'PPJK', 'amount' => 5000000]],
            'subtotal_idr' => 5000000,
            'ppn_idr' => 55000,
            'total_idr' => 5055000,
            'status' => 'DRAFT',
            'discount_approval_status' => 'PENDING_APPROVAL',
            'created_by_user_id' => $owner->id,
        ]);

        $quoRes = $this->get('/crm/quotations');
        $quoRes->assertStatus(200);
        $quoHtml = (string) $quoRes->getContent();
        $this->assertStringContainsString('/approve-discount', $quoHtml);
        $this->assertStringContainsString('/convert-to-so', $quoHtml);
        $this->assertStringContainsString('/convert-to-project', $quoHtml);

        $todo = Todo::create([
            'title' => 'Verifikasi BL E2E UI',
            'priority' => 'HIGH',
            'status' => 'TODO',
            'assigned_to_user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'category' => 'OPERATIONAL',
        ]);
        $checklist = TodoChecklist::create([
            'todo_id' => $todo->id,
            'item_text' => 'Cek nomor kontainer ISO 6346',
            'is_completed' => false,
        ]);

        $todoRes = $this->get('/todos');
        $todoRes->assertStatus(200);
        $todoHtml = (string) $todoRes->getContent();
        $this->assertStringContainsString('/toggle-checklist', $todoHtml);
        $this->assertStringContainsString('/delegate', $todoHtml);

        $toggleRes = $this->postJson("/todos/{$checklist->id}/toggle-checklist");
        $toggleRes->assertStatus(200)->assertJson(['success' => true, 'is_completed' => true]);
        $this->assertTrue((bool) $checklist->fresh()->is_completed);

        $delegateRes = $this->post("/todos/{$todo->id}/delegate", [
            'assigned_to_user_id' => $docStaff->id,
            'reason' => 'Alih tugas tim dokumen',
        ]);
        $this->assertContains($delegateRes->getStatusCode(), [200, 302]);
        $this->assertSame($docStaff->id, $todo->fresh()->assigned_to_user_id);
    }

    /**
     * @testdox T1-R2.9-05: Modularized document_index and document_show render cleanly with tabular-nums and lazy modal hooks
     */
    public function test_t1_r2_9_05_modularized_document_index_and_show_render_with_tabular_nums_and_lazy_modals(): void
    {
        $this->seedRolesAndPermissions();
        $this->actingAsRole('R-DOC');

        $shipment = $this->createRealisticShipment();

        $indexRes = $this->get('/core/document');
        $indexRes->assertStatus(200);
        $indexHtml = (string) $indexRes->getContent();
        $this->assertStringContainsString('tabular-nums', $indexHtml);
        $this->assertStringContainsString('font-mono', $indexHtml);

        $showRes = $this->get("/core/document/{$shipment->id}");
        $showRes->assertStatus(200);
        $showHtml = (string) $showRes->getContent();
        $this->assertStringContainsString('tabular-nums', $showHtml);
        $this->assertStringContainsString('font-mono', $showHtml);

        // FR-UI-01: Decomposed modular views + lazy-loading AJAX modals
        $indexSource = (string) file_get_contents(resource_path('views/core/document_index.blade.php'));
        $showSource = (string) file_get_contents(resource_path('views/core/document_show.blade.php'));

        $this->assertLessThan(
            100 * 1024,
            strlen($indexSource),
            'document_index.blade.php must be decomposed below 100 KB per FR-UI-01.'
        );
        $this->assertLessThan(
            100 * 1024,
            strlen($showSource),
            'document_show.blade.php must be decomposed below 100 KB per FR-UI-01.'
        );
        $this->assertMatchesRegularExpression('/(@include|<x-)/', $indexSource);
        $this->assertMatchesRegularExpression('/(@include|<x-)/', $showSource);
    }
}
