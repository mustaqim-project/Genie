<?php

namespace Tests\Feature;

use App\Mail\DemurrageAlertMail;
use App\Models\CeisaApiLog;
use App\Models\Client;
use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\Employee;
use App\Models\InspectionPhoto;
use App\Models\LeaveRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentPic;
use App\Models\Todo;
use App\Models\User;
use App\Services\Tracking\LiveRadarTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrafficRadarAndDemurrageM4Test extends TestCase
{
    use RefreshDatabase;

    private function makeRoleUser(string $roleCode, array $permCodes, array $userAttrs = []): User
    {
        $role = Role::firstOrCreate(
            ['code' => $roleCode],
            ['name' => $roleCode, 'description' => "Test {$roleCode}"]
        );

        $permIds = [];
        foreach ($permCodes as $code) {
            $perm = Permission::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'module' => 'Traffic']
            );
            $permIds[] = $perm->id;
        }
        $role->permissions()->syncWithoutDetaching($permIds);

        $user = User::factory()->create(array_merge(['is_active' => true], $userAttrs));
        $user->roles()->sync([$role->id]);
        $user->load('roles.permissions');

        return $user;
    }

    private function makeClient(array $attrs = []): Client
    {
        return Client::create(array_merge([
            'code' => 'CLI-M4-' . strtoupper(Str::random(5)),
            'name' => 'PT M4 Test Client',
            'npwp' => '01.234.567.8-901.000',
            'nib' => '912000123456789',
            'email' => 'm4client@example.test',
            'phone' => '6281234567890',
            'surat_kuasa_expired_at' => now()->addDays(90)->toDateString(),
            'is_active' => true,
        ], $attrs));
    }

    public function test_gate_out_persists_all_four_fields_and_logs_tps_manifest_in_live_mode(): void
    {
        Config::set('ceisa.api.mock_mode', false);
        Config::set('ceisa.api.tps_url', 'https://apis-gw.beacukai.go.id/v1/openapi/tps-online');
        Config::set('ceisa.api.auth_url', 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login');
        Config::set('ceisa.api.username', 'test_user');
        Config::set('ceisa.api.password', 'test_pass');

        Http::fake([
            'apis-gw.beacukai.go.id/v1/openapi-auth/user/login*' => Http::response([
                'item' => ['access_token' => 'tok', 'refresh_token' => 'ref', 'expires_in' => 300],
            ], 200),
            'apis-gw.beacukai.go.id/v1/openapi/tps-online/*' => Http::response([
                'status' => 'success',
                'data' => ['status_gate' => 'GATE_OUT', 'tgl_gate_out' => '2026-11-29 10:15:00'],
            ], 200),
        ]);

        $trf = $this->makeRoleUser('R-TRF', ['traffic.view', 'traffic.manage', 'traffic.process', 'traffic.gateout']);
        $client = $this->makeClient();
        $shipment = Shipment::create([
            'project_no' => 'SHP-M4-GO-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M4-GO-01',
            'nomor_kontainer' => 'MSKU9070323',
            'status_tahap' => 'SPPB_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-M4-01',
            'created_by_user_id' => $trf->id,
        ]);

        $res = $this->actingAs($trf)->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 9090 M4X',
            'driver_name' => 'Rahmat Hidayat',
            'surat_jalan_number' => 'SJ-M4-0001',
            'gate_out_at' => '2026-11-29 08:45:00',
        ]);

        $res->assertStatus(302);
        $fresh = $shipment->fresh();
        $this->assertSame('GATE_OUT', $fresh->status_tahap);
        $this->assertSame('B 9090 M4X', $fresh->truck_plate_number);
        $this->assertSame('Rahmat Hidayat', $fresh->driver_name);
        $this->assertSame('SJ-M4-0001', $fresh->surat_jalan_number);
        $this->assertSame('2026-11-29 08:45:00', (string) $fresh->gate_out_at);

        $this->assertTrue(CeisaApiLog::where('endpoint', 'like', '%tps-online%')->exists());
    }

    public function test_r_fld_behandle_json_upload_and_unassigned_404_isolation(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $fld = $this->makeRoleUser('R-FLD', ['traffic.view', 'traffic.behandle', 'traffic.gateout']);
        $doc = $this->makeRoleUser('R-DOC', ['document.view']);
        $client = $this->makeClient();

        $assigned = Shipment::create([
            'project_no' => 'SHP-M4-FLD-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-FLD-01',
            'status_tahap' => 'INSPECTION_CUSTOMS',
            'customs_channel' => 'MERAH',
            'created_by_user_id' => $doc->id,
        ]);
        ShipmentPic::create(['shipment_id' => $assigned->id, 'process_code' => 'hold', 'user_id' => $fld->id]);

        $unassigned = Shipment::create([
            'project_no' => 'SHP-M4-FLD-02',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-FLD-02',
            'status_tahap' => 'INSPECTION_CUSTOMS',
            'customs_channel' => 'MERAH',
            'created_by_user_id' => $doc->id,
        ]);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file = UploadedFile::fake()->createWithContent('offline_retry.png', $png);

        $okRes = $this->actingAs($fld)->postJson("/core/traffic/{$assigned->id}/inspection-photos", [
            'stage' => 'BEFORE_UNLOAD',
            'photos' => [$file],
        ]);
        $okRes->assertStatus(200)->assertJsonPath('success', true);
        $photo = InspectionPhoto::where('shipment_id', $assigned->id)->firstOrFail();
        Storage::disk('private')->assertExists($photo->file_path);

        // Unassigned shipment blocked by client_access global scope
        $file2 = UploadedFile::fake()->createWithContent('unassigned.png', $png);
        $blockedRes = $this->actingAs($fld)->postJson("/core/traffic/{$unassigned->id}/inspection-photos", [
            'stage' => 'BEFORE_UNLOAD',
            'photos' => [$file2],
        ]);
        $this->assertContains($blockedRes->status(), [403, 404]);
    }

    public function test_live_radar_fallback_is_honest_estimated_and_always_records_shipment_event(): void
    {
        Http::fake([
            'api.adsb.lol/*' => fn () => throw new ConnectionException('Timeout'),
            'opensky-network.org/*' => fn () => throw new ConnectionException('Timeout'),
            'nominatim.openstreetmap.org/*' => Http::response([['lat' => '-6.1038', 'lon' => '106.8825', 'address' => ['country' => 'Indonesia']]], 200),
            'www.marineregions.org/*' => Http::response([['placeType' => 'Sea', 'preferredGazetteerName' => 'Java Sea']], 200),
        ]);

        $client = $this->makeClient();
        $airShipment = Shipment::create([
            'project_no' => 'SHP-M4-AIR-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => '126-11223344',
            'nama_kapal' => 'Garuda Cargo',
            'voyage_no' => 'GA881',
            'pelabuhan_muat' => 'SIN',
            'pelabuhan_bongkar' => 'CGK',
            'eta_date' => now()->addHours(4),
            'status_tahap' => 'DO_PROCESSING',
        ]);

        $service = app(LiveRadarTrackingService::class);
        $airResult = $service->detectArrival($airShipment);

        $this->assertTrue($airResult['is_estimated']);
        $this->assertStringContainsString('Estimated', $airResult['source']);
        $this->assertNull($airResult['position']['altitude_m']);
        $this->assertNull($airResult['position']['speed_kmh']);
        $this->assertDatabaseHas('shipment_events', [
            'shipment_id' => $airShipment->id,
            'process_code' => 'RADAR_AIR_ESTIMATE',
        ]);
    }

    public function test_live_adsb_lol_and_multi_provider_ais_calculate_real_position_and_eta(): void
    {
        Http::fake([
            'api.adsb.lol/v2/callsign/CTV966' => Http::response([
                'ac' => [
                    [
                        'flight' => 'CTV966  ',
                        'lat' => -5.9339,
                        'lon' => 106.3215,
                        'alt_baro' => 19100,
                        'gs' => 380.0,
                        'track' => 120.0,
                    ],
                ],
            ], 200),
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-6.1256', 'lon' => '106.6559', 'address' => ['city' => 'Tangerang', 'country' => 'Indonesia']],
            ], 200),
            'www.marineregions.org/*' => Http::response([
                ['placeType' => 'Sea', 'preferredGazetteerName' => 'Java Sea'],
            ], 200),
            'api.datalastic.com/*' => Http::response([
                'data' => [
                    'lat' => -3.5000,
                    'lon' => 105.5000,
                    'speed' => 18.5,
                    'nav_status' => 'Under way using engine',
                    'eta_UTC' => now()->addHours(14)->toIso8601String(),
                ],
            ], 200),
        ]);

        $client = $this->makeClient();
        $airShipment = Shipment::create([
            'project_no' => 'SHP-LIVE-AIR-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => '126-99887766',
            'nama_kapal' => 'Citilink Cargo',
            'voyage_no' => 'QG-966',
            'pelabuhan_muat' => 'SIN',
            'pelabuhan_bongkar' => 'CGK',
            'status_tahap' => 'DO_PROCESSING',
        ]);

        $service = app(LiveRadarTrackingService::class);
        $airRes = $service->detectArrival($airShipment);

        $this->assertFalse($airRes['is_estimated']);
        $this->assertStringContainsString('adsb.lol', $airRes['source']);
        $this->assertEquals(-5.9339, $airRes['position']['lat']);
        $this->assertNotNull($airRes['position']['altitude_m']);
        $this->assertGreaterThan(500, $airRes['position']['speed_kmh']);

        // Sea Vessel via Datalastic AIS + IMO extraction
        Config::set('services.radar.ais_provider', 'datalastic');
        Config::set('services.radar.ais_api_url', 'https://api.datalastic.com/api/v0/vessel_pro');
        Config::set('services.radar.ais_api_key', 'test-datalastic-key');

        $seaShipment = Shipment::create([
            'project_no' => 'SHP-LIVE-SEA-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-LIVE-SEA-01',
            'nama_kapal' => 'MV WAN HAI 315 IMO 9811000',
            'voyage_no' => '042N',
            'nomor_kontainer' => 'WHSU5219482',
            'pelabuhan_muat' => 'SGSIN',
            'pelabuhan_bongkar' => 'IDTPP',
            'status_tahap' => 'DO_PROCESSING',
        ]);

        $seaRes = $service->detectArrival($seaShipment);
        $this->assertFalse($seaRes['is_estimated']);
        $this->assertStringContainsString('Datalastic', $seaRes['source']);
        $this->assertEquals(-3.5, $seaRes['position']['lat']);
        $this->assertEquals(18.5, $seaRes['position']['speed_knots']);
        $this->assertNotNull($seaShipment->fresh()->eta_date);

        // MCP TrafficTrackContainersTool returns real shipment container & radar telemetry (no dummy timestamps/containers)
        $toolRes = app(\App\Domain\Mcp\Tools\TrafficTrackContainersTool::class)->execute(['shipment_id' => $seaShipment->id]);
        $this->assertTrue($toolRes['success']);
        $this->assertSame(1, $toolRes['total_containers']);
        $this->assertSame('WHSU5219482', $toolRes['containers'][0]['container_no']);
        $this->assertNull($toolRes['containers'][0]['gate_out_terminal']);
        $this->assertFalse($toolRes['is_estimated']);

        // Free AISStream.io WebSocket JSON parser verification
        $aisParsed = $service->parseAisStreamMessage([
            'MessageType' => 'PositionReport',
            'MetaData' => [
                'MMSI' => 525019201,
                'ShipName' => 'MV WAN HAI 315',
            ],
            'Message' => [
                'PositionReport' => [
                    'Latitude' => -5.8211,
                    'Longitude' => 106.4123,
                    'Sog' => 17.4,
                    'NavigationalStatus' => 0,
                ],
            ],
        ], '525019201', 'WAN HAI 315');

        $this->assertNotNull($aisParsed);
        $this->assertEquals(-5.8211, $aisParsed['lat']);
        $this->assertEquals(17.4, $aisParsed['speed_knots']);
        $this->assertStringContainsString('AISStream.io', $aisParsed['source']);
    }

    public function test_demurrage_alerts_exclude_do_released_and_deduplicate_per_day(): void
    {
        Mail::fake();
        Config::set('services.meta.token', 'test-token');
        Config::set('services.meta.phone_number_id', '1234567890');
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]], 200),
        ]);

        $this->makeRoleUser('R-MGR', ['dashboard.view'], ['email' => 'mgr@m4.test']);
        $client = $this->makeClient(['phone' => '628111222333', 'email' => 'cli@m4.test']);

        $active = Shipment::create([
            'project_no' => 'SHP-DEM-ACT-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-DEM-ACT-01',
            'nomor_kontainer' => 'MSKU9070323',
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'free_time_expired_at' => now()->addDays(2)->addHours(2),
        ]);

        Shipment::create([
            'project_no' => 'SHP-DEM-REL-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-DEM-REL-01',
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'DO_RELEASED',
            'free_time_expired_at' => now()->addDay()->addHours(2),
        ]);

        $this->artisan('shipment:check-demurrage')->assertExitCode(0);
        $this->assertSame(1, Todo::where('shipment_id', $active->id)->count());
        $this->assertSame(1, count(Mail::sent(DemurrageAlertMail::class)));
        $this->assertSame(1, Http::recorded()->count());
        $this->assertSame(1, CrmConversation::count());
        $this->assertSame(1, CrmMessage::where('direction', 'OUTBOUND')->count());

        // Second same-day run must not send duplicate alerts or create duplicate todos
        $this->artisan('shipment:check-demurrage')->assertExitCode(0);
        $this->assertSame(1, Todo::where('shipment_id', $active->id)->count());
        $this->assertSame(1, count(Mail::sent(DemurrageAlertMail::class)));
        $this->assertSame(1, Http::recorded()->count());
    }

    public function test_auto_assign_pics_fallback_when_all_candidates_on_leave(): void
    {
        $docOnLeave = $this->makeRoleUser('R-DOC', ['document.view', 'document.edit']);
        $emp = Employee::create([
            'nik' => 'PATS-M4-01',
            'user_id' => $docOnLeave->id,
            'full_name' => 'Single Doc Officer',
            'position' => 'Staff Dokumen',
            'team' => 'DOCUMENT',
            'start_date' => now()->subYear()->toDateString(),
            'status' => 'ACTIVE',
            'base_salary' => 7000000,
        ]);
        LeaveRequest::create([
            'employee_id' => $emp->id,
            'kind' => 'TAHUNAN',
            'from_date' => now()->subDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(),
            'status' => 'APPROVED',
        ]);

        $client = $this->makeClient();
        $shipment = Shipment::create([
            'project_no' => 'SHP-M4-FALLBACK',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-FALLBACK-01',
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        $mgr = $this->makeRoleUser('R-MGR', ['document.view', 'document.approve']);
        $this->actingAs($mgr)->post('/core/tracking/auto-assign-all')->assertStatus(302);

        // Falls back cleanly when zero non-leave candidates exist
        $this->assertDatabaseHas('shipment_pic', [
            'shipment_id' => $shipment->id,
            'process_code' => 'doc',
            'user_id' => $docOnLeave->id,
        ]);
    }
}
